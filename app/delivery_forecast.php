<?php
declare(strict_types=1);
// Forecast for additional demand, not a reservation or a delivery commitment.
function df_date(string $s): DateTimeImmutable {
 if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$s)||!checkdate((int)substr($s,5,2),(int)substr($s,8,2),(int)substr($s,0,4)))throw new InvalidArgumentException('Enter a valid date.');
 return new DateTimeImmutable($s,new DateTimeZone('Pacific/Auckland'));
}
function df_calendar(string $raw):array {
 $dates=preg_split('/[\s,]+/',trim($raw),-1,PREG_SPLIT_NO_EMPTY);if(count($dates)>2000)throw new InvalidArgumentException('Too many closure dates.');
 foreach($dates as $d)df_date($d);$dates=array_values(array_unique($dates));sort($dates);return $dates;
}
function df_workday(DateTimeImmutable $d,array $closed):bool{return (int)$d->format('N')<=5&&!in_array($d->format('Y-m-d'),$closed,true);}
function df_add(string $date,int $days,array $closed):string {
 $d=df_date($date);if($days<0||$days>3000)throw new InvalidArgumentException('Invalid duration.');
 while(!df_workday($d,$closed))$d=$d->modify('+1 day');while($days>0){$d=$d->modify('+1 day');if(df_workday($d,$closed))$days--;}return $d->format('Y-m-d');
}
function df_shift(?array $window,?array $days,array $closed):?array {return $window===null||$days===null?null:[df_add($window[0],$days[0],$closed),df_add($window[1],$days[1],$closed)];}
function df_forecast(array $x):array {
 $today=$x['today'];$closed=$x['closed']??[];$qty=iv_integer($x['quantity'],1);$ahead=max(0,(int)$x['demand'],(int)$x['reserved']);$mode=$x['mode'];$stock=$mode==='warehouse'?max(0,(int)$x['stock']):0;
 $own=min($qty,$stock,max(0,(int)($x['own_reserved']??0)));$free=$stock-$own;$available=$own+max(0,$free-$ahead);$fromStock=min($qty,$available);$prior=max(0,$ahead-$free);$need=$prior+$qty-$fromStock;$result=['available'=>$available,'stock_qty'=>$fromStock,'incoming_qty'=>0,'new_qty'=>0,'unconfirmed_qty'=>0,'dispatch'=>null,'delivery'=>null,'reason'=>'','purchase_ids'=>[],'supply_rows'=>[]];
 if(!in_array($mode,['warehouse','supplier'],true)||!empty($x['incomplete'])){$result['unconfirmed_qty']=$qty-$fromStock;$result['reason']='Supply configuration or existing demand requires manual review.';return $result;}
 $window=[$today,$today];$unknown=0;$rows=$x['incoming'];usort($rows,fn($a,$b)=>[$a['expected_date']??'9999-99-99',(int)$a['id']]<=>[$b['expected_date']??'9999-99-99',(int)$b['id']]);
 foreach($rows as $r){$n=(int)$r['quantity'];$dated=!empty($r['expected_date'])&&$r['expected_date']>=$today;
  if(!$dated){$unknown+=$n;$result['supply_rows'][]=$r+['available'=>null,'used'=>0,'balance'=>null,'prior'=>null];continue;}
  $previous=min($prior,$n);$prior-=$previous;$avail=$n-$previous;$customer=min($avail,max(0,$qty-$fromStock-$result['incoming_qty']));$need-=$previous+$customer;
  $result['supply_rows'][]=$r+['available'=>$avail,'used'=>$customer,'balance'=>$avail-$customer,'prior'=>$previous];
  if($customer){$result['incoming_qty']+=$customer;$result['purchase_ids'][]=$r['id'];$window=[max($window[0],$r['expected_date']),max($window[1],$r['expected_date'])];}
 }
 if($qty>$fromStock+$result['incoming_qty']&&$unknown){$result['unconfirmed_qty']=$qty-$fromStock-$result['incoming_qty'];$result['reason']='Incoming stock has an overdue or unconfirmed arrival date.';return $result;}
 if($qty>$fromStock+$result['incoming_qty']){$result['new_qty']=min($qty-$fromStock-$result['incoming_qty'],$need);$lead=$x['lead'];if($lead===null){$result['reason']='Supplier lead time to be confirmed.';return $result;}$new=df_shift([$today,$today],$lead,$closed);$window=[max($window[0],$new[0]),max($window[1],$new[1])];}
 if(!empty($x['custom'])){if(empty($x['artwork_ready'])||$x['custom_days']===null){$result['reason']='Customisation or artwork approval time to be confirmed.';return $result;}$window=df_shift($window,$x['custom_days'],$closed);}
 $result['dispatch']=df_shift($window,$x['warehouse'],$closed);$result['delivery']=df_shift($result['dispatch'],$x['transit'],$closed);if($result['dispatch']===null)$result['reason']='Warehouse processing time to be confirmed.';elseif($result['delivery']===null)$result['reason']='Delivery transit time to be confirmed.';return $result;
}
function df_sku(PDO $p,int $id,int $qty,bool $custom,bool $ready,?array $order=null,?array $demandData=null):array {
 $v=sq_one($p,'SELECT v.id,v.sku,v.name,v.active,v.supplier_id,st.supply_mode,st.on_hand FROM cgs_variants v LEFT JOIN cgs_stock_levels st ON st.variant_id=v.id WHERE v.id=?',[$id]);if(!$v||!$v['active'])throw new InvalidArgumentException('Select an active SKU.');
 $d=$demandData??iv_open_demand($p);$t=$d['totals'][$id]??[];$g=sq_one($p,'SELECT * FROM cgs_procurement_settings WHERE id=1',[]);$sku=sq_one($p,'SELECT * FROM cgs_sku_lead_times WHERE variant_id=?',[$id]);$supplier=sq_one($p,'SELECT * FROM cgs_supplier_lead_times WHERE supplier_id=?',[$v['supplier_id']]);$st=$p->prepare('SELECT COALESCE(SUM(quantity),0) FROM cgs_stock_allocations WHERE variant_id=?');$st->execute([$id]);
 $closed=df_calendar((string)($g['closure_dates']??''));$x=['today'=>(new DateTimeImmutable('now',new DateTimeZone('Pacific/Auckland')))->format('Y-m-d'),'closed'=>$closed,'quantity'=>$qty,'demand'=>($t['confirmed']??0)+($t['recorded']??0),'reserved'=>(int)$st->fetchColumn(),'mode'=>$v['supply_mode'],'stock'=>max(0,(int)($v['on_hand']??0)-ia_offer_total($p,$id)),'incoming'=>iv_incoming_details($p,$id),'lead'=>$v['supplier_id']?pc_effective($sku?:null,$supplier?:null)['range']:null,'warehouse'=>pc_saved_range($g?:null,'warehouse'),'transit'=>pc_saved_range($g?:null,'transit'),'custom'=>$custom||pc_saved_range($sku?:null,'custom')!==null,'artwork_ready'=>$ready,'custom_days'=>pc_saved_range($sku?:null,'custom'),'incomplete'=>$d['incomplete']];if($order!==null){if(ds_production_ok($p,$order))$x['custom']=false;$alloc=$p->prepare('SELECT order_id,quantity FROM cgs_stock_allocations WHERE variant_id=?');$alloc->execute([$id]);$by=[];foreach($alloc as $row)$by[(int)$row['order_id']]=(int)$row['quantity'];$ctx=df_order_context($d['orders'][$id]??[],$by,$order,(int)$x['stock']);$x=array_replace($x,$ctx);if($order['fulfilment']==='collection')$x['transit']=[0,0];}return [$v,df_forecast($x),$x];
}
function df_render(PDO $p):void {
 $g=sq_one($p,'SELECT * FROM cgs_procurement_settings WHERE id=1',[]);?>

 <section class="panel df-panel"><h2>Forecast additional SKU demand</h2><p>Existing confirmed and recorded demand takes priority. This enquiry does not reserve stock.</p><form method="get" class="df-row"><input type="hidden" name="page" value="procurement"><input type="hidden" name="tab" value="forecast"><?php if(cgs_source_value()!==''):?><input type="hidden" name="source" value="<?=e(cgs_source_value())?>"><?php endif;?><label>SKU search<input name="q" value="<?=e(is_string($_GET['q']??null)?$_GET['q']:'')?>"></label><button class="df-action">Search</button></form><?php
 $q=is_string($_GET['q']??null)?trim($_GET['q']):'';$id=iv_integer(($_GET['sku']??'')?:'0');if($q!==''){$s=$p->prepare('SELECT id,sku,name FROM cgs_variants WHERE active=1 AND (sku LIKE ? OR name LIKE ?) ORDER BY sku LIMIT 50');$s->execute(['%'.$q.'%','%'.$q.'%']);foreach($s as $v)echo '<p><a href="'.e(cgs_keep_source(pc_link(['tab'=>'forecast','sku'=>$v['id'],'q'=>$q]))).'">'.e($v['sku'].' — '.$v['name']).'</a></p>';}
 if($id){$qty=iv_integer(($_GET['qty']??'')?:'1',1);if($qty>1000000)throw new InvalidArgumentException('Quantity exceeds 1,000,000.');$custom=isset($_GET['custom']);$ready=isset($_GET['ready']);[$v,$f,$x]=df_sku($p,$id,$qty,$custom,$ready);?> <h3><?=e($v['sku'].' — '.$v['name'])?></h3><form method="get" class="df-row"><input type="hidden" name="page" value="procurement"><input type="hidden" name="tab" value="forecast"><?php if(cgs_source_value()!==''):?><input type="hidden" name="source" value="<?=e(cgs_source_value())?>"><?php endif;?><input type="hidden" name="sku" value="<?=$id?>"><label>Additional quantity<input type="number" name="qty" min="1" max="1000000" step="1" value="<?=$qty?>"></label><label class="po-check"><input type="checkbox" name="custom" <?=$custom?'checked':''?>> Requires customisation</label><label class="po-check"><input type="checkbox" name="ready" <?=$ready?'checked':''?>> Artwork approved / ready</label><button class="df-action">Calculate forecast</button></form><p>Available after existing demand: <?=number_format($f['available'])?> · From stock: <?=number_format($f['stock_qty'])?> · From dated incoming: <?=number_format($f['incoming_qty'])?> · New purchasing: <?=number_format($f['new_qty'])?> · Supply to confirm: <?=number_format($f['unconfirmed_qty'])?></p><?php foreach(['dispatch'=>'Estimated dispatch','delivery'=>'Estimated delivery'] as $k=>$label){echo '<p><strong>'.e($label).': </strong>'.e($f[$k]?cgs_display_date($f[$k][0]).' – '.cgs_display_date($f[$k][1]):'To be confirmed').'</p>';}if($f['reason'])echo '<p class="iv-status iv-status--warning">'.e($f['reason']).'</p>';df_breakdown($x,$f);echo '<p>Calendar closures: '.count($x['closed']).'. Verify coverage for the forecast period. No stock is reserved.</p>'; }?></section>
 <section class="panel"><h2>Delivery forecasting calendar</h2><p>Weekends are excluded. Maintain NZ public holidays and other closure dates below. Supplier and transit durations currently use the same calendar; dates are estimates, not commitments.</p><?php pc_form('calendar',1);?><label>Closure dates (YYYY-MM-DD, one per line)<textarea name="closure_dates" rows="4"><?=e($g['closure_dates']??'')?></textarea></label><button>Save calendar</button></form></section>
<?php
}

function df_breakdown(array $x,array $f):void {
 $effective=max(0,(int)$x['demand'],(int)$x['reserved']);
 $rows=['Forecast as at'=>cgs_display_date($x['today']),'Physical stock'=>number_format((int)$x['stock']),'Existing demand (confirmed and recorded)'=>number_format((int)$x['demand']),'Reserved stock'=>number_format((int)$x['reserved']),'Existing demand allowed for'=>number_format($effective),'Supplier lead time (new purchasing)'=>($f['new_qty']?pc_days($x['lead']):'Not required'),'Customisation'=>($x['custom']?pc_days($x['custom_days']):'Not required'),'Warehouse processing'=>pc_days($x['warehouse']),'Delivery transit (not included in dispatch)'=>pc_days($x['transit'])];
 if($f['new_qty']&&$x['lead']!==null){$a=df_shift([$x['today'],$x['today']],$x['lead'],$x['closed']);$rows['New purchase estimated warehouse arrival']=cgs_display_date($a[0]).' – '.cgs_display_date($a[1]);}
 echo '<h3>Forecast calculation</h3><p>Supplier lead times and processing durations are working days. Weekends and configured closure dates are excluded.</p><dl class="df-breakdown">';foreach($rows as $label=>$value)echo '<dt>'.e($label).'</dt><dd>'.e($value).'</dd>';echo '</dl>';
 df_supply_table($x,$f);
}
function df_supply_table(array $x,array $f):void {
 echo '<h3>Forecast supply breakdown</h3><div class="scroll"><table class="df-supply"><thead><tr><th>Supply source</th><th>Expected arrival</th><th>Outstanding qty</th><th>Available qty</th><th>Forecast qty</th><th>Balance</th></tr></thead><tbody>';
 $num=fn($v)=>$v===null?'—':number_format($v);
 echo '<tr><td>'.(isset($x['own_reserved'])?'Warehouse (less other reservations)':'Warehouse stock').'</td><td>Available now</td><td>'.$num($x['stock']).'</td><td>'.$num($f['available']).'</td><td>'.$num($f['stock_qty']).'</td><td>'.$num($f['available']-$f['stock_qty']).'</td></tr>';
 foreach($f['supply_rows'] as $r){$name=e(po_code($r['id']));$u=current_user();if($u&&allowed($u,['operations']))$name='<a href="'.e(cgs_source_link(po_link(['id'=>$r['id']]))).'">'.$name.'</a>';echo '<tr><td>'.$name.'</td><td>'.e($r['expected_date']?cgs_display_date($r['expected_date']):'To be confirmed').'</td><td>'.$num($r['quantity']).'</td><td>'.$num($r['available']).'</td><td>'.$num($r['used']).'</td><td>'.$num($r['balance']).'</td></tr>';}
 foreach(['new_qty'=>'New purchasing','unconfirmed_qty'=>'Supply to confirm'] as $key=>$label)if($f[$key]){$arrival='To be confirmed';if($key==='new_qty'&&$x['lead']!==null){$range=df_shift([$x['today'],$x['today']],$x['lead'],$x['closed']);$arrival=cgs_display_date($range[0]).' – '.cgs_display_date($range[1]);}echo '<tr><td>'.e($label).'</td><td>'.e($arrival).'</td><td>—</td><td>—</td><td>'.$num($f[$key]).'</td><td>—</td></tr>';}
 echo '<tr><th colspan="4">Total forecast quantity</th><th class="df-total-qty">'.$num($f['stock_qty']+$f['incoming_qty']+$f['new_qty']+$f['unconfirmed_qty']).'</th><td>—</td></tr></tbody></table></div><p>Forecast only; no stock is reserved. Undated or overdue supply is not treated as available on a confirmed date.</p>';
}
// Existing order priority: confirmed first, then required date, then order ID. Protect all reservations.
function df_order_context(array $orders,array $alloc,array $order,int $stock):array {
 $key=fn($r)=>[$r['status']==='confirmed'?0:1,$r['date']??$r['required_date']??'9999-12-31',(int)$r['id']];$own=(int)$order['id'];$prior=0;
 foreach($orders as $r)if((int)$r['id']!==$own&&$key($r)<$key($order))$prior+=max(0,(int)$r['qty']-($alloc[(int)$r['id']]??0));
 $ownReserved=$alloc[$own]??0;$other=max(0,array_sum($alloc)-$ownReserved);
 return ['stock'=>max(0,$stock-$other),'demand'=>$prior,'reserved'=>0,'own_reserved'=>$ownReserved];
}
