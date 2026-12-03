<?php
declare(strict_types=1);
// Stage 4.7.1: read-only assessment. Never use this view as a dispatch authorisation.
function ff_payment(array $snapshot,array $customer):array {
 $terms=(string)($snapshot['payment']??'');
 if(($customer['status']??'')!=='active')return [false,'Customer inactive or missing'];
 if(!empty($customer['credit_on_hold']))return [false,'Credit hold'];
 $account=str_starts_with($terms,'Payment within ')||str_starts_with($terms,'Payment by ');
 if($account){
  if(($customer['payment_arrangement']??'')==='account'&&!empty($customer['credit_approved_at'])&&qd_payment($customer)===$terms)return [true,'Approved account – release control pending'];
  return [false,'Account approval or agreed terms require review'];
 }
 return [false,$terms===''?'Payment terms missing':'Payment confirmation required'];
}
function ff_stock_check(int $needed,?array $row):array {
 if(!$row||empty($row['active']))return [false,'Missing or inactive SKU'];
 if(($row['supply_mode']??null)!=='warehouse')return [false,'Warehouse stock not configured'];
 $reserved=(int)$row['reserved'];$total=(int)$row['total_reserved'];$physical=(int)$row['on_hand'];
 if($reserved<0||$reserved>$needed||$total<$reserved)return [false,'Allocation inconsistent'];
 if($physical<$total)return [false,'Physical stock does not cover reservations'];
 if($physical-$total<$needed-$reserved)return [false,'Insufficient unreserved physical stock'];
 return [true,$reserved===$needed?'Fully allocated':'Stock available – allocate on release'];
}
function ff_production(array $lines,array $stock):array {
 $review=[];
 foreach($lines as $l){$kind=$l['kind']??'';if(in_array($kind,['heading','comment'],true))continue;
  $snap=$l['catalogue_snapshot']??[];if(is_string($snap))$snap=json_decode($snap,true,512,JSON_THROW_ON_ERROR);
  $special=trim((string)($l['requirements']??''))!=='';
  if($kind==='service'&&($snap['classification']??'')==='extra'&&!$special)continue;
  if($special||in_array($kind,['custom','service'],true))$review[]=(string)($l['description']??'Special requirements');
 }
 foreach($stock as $row)if(isset($row['custom_min'],$row['custom_max'])||($row['supply_mode']??'')==='custom')$review[]=(string)($row['sku']??'SKU').' – production review';
 return array_values(array_unique($review));
}
function ff_assess(array $r,array $snapshot,array $customer,array $stock,?array $remaining=null,bool $productionDone=false):array {
 $lines=oa_offer($snapshot)['lines']??null;if(!is_array($lines)||!$lines)throw new InvalidArgumentException('Order lines missing');
 $d=iv_demand($remaining??$lines);$checks=[];$items=[];$needed=0;$reserved=0;
 $checks['Order']=[($r['status']??'')==='confirmed',($r['status']??'')==='confirmed'?'Confirmed':'Awaiting order confirmation'];
 $checks['Payment']=ff_payment($snapshot,$customer);
 $stockOk=(bool)$d['qty'];foreach($d['qty'] as $id=>$n){$row=$stock[$id]??null;$result=ff_stock_check($n,$row);$stockOk=$stockOk&&$result[0];$needed+=$n;$reserved+=min($n,(int)($row['reserved']??0));$items[]=['id'=>$id,'sku'=>$row['sku']??('SKU '.$id),'name'=>$row['name']??'','needed'=>$n,'reserved'=>(int)($row['reserved']??0),'on_hand'=>$row['on_hand']??null,'free'=>$row?max(0,(int)$row['on_hand']-(int)$row['total_reserved']):null,'result'=>$result];}
 foreach($stock as $id=>$row)if(!isset($d['qty'][$id])&&(int)($row['reserved']??0)>0)$stockOk=false;
 foreach($d['review'] as $v)if(str_starts_with($v['reason'],'Cannot determine'))$stockOk=false;
 $checks['Stock']=[$stockOk,$needed?number_format($reserved).' / '.number_format($needed).' allocated'.($stockOk?($reserved<$needed?' – balance available for release':''):' – review required'):'No identifiable physical demand – review required'];
 $production=ff_production($lines,$stock);$checks['Production']=[!$production||$productionDone,$production?($productionDone?'Manually confirmed complete':'Production / special requirements need review'):'No production requirement identified'];
 $c=$snapshot['confirmed_customer']??[];$contact=$c['contact']??[];$saved=$c['customer']??[];$address=$c['delivery']??[];
 $contactOk=trim((string)($contact['name']??''))!==''&&(bool)array_filter([$contact['email']??'', $contact['phone']??'', $contact['mobile']??'', $saved['email']??'', $saved['phone']??''],fn($v)=>trim((string)$v)!=='');
 $collection=($r['fulfilment']??'')==='collection';$delivery=($r['fulfilment']??'')==='delivery';
 $addressOk=$collection||($delivery&&trim((string)($address['line1']??''))!==''&&trim((string)($address['city']??''))!=='');
 $checks['Delivery details']=[$contactOk&&$addressOk,$contactOk&&$addressOk?($collection?'Collection contact recorded':'Delivery address and contact recorded'):'Contact or fulfilment details incomplete'];
 $blockers=array_keys(array_filter($checks,fn($v)=>!$v[0]));
 // Even a complete assessment cannot release goods in Stage 4.7.1.
 $status=$blockers?'Requires attention':'Checks complete – release pending';
 return compact('checks','items','production','blockers','status','needed','reserved','d');
}
function ff_stock(PDO $p,int $order,array $ids):array {
 $out=[];$alloc=cw_rows($p,'SELECT variant_id,quantity FROM cgs_stock_allocations WHERE order_id=?',[$order]);foreach($alloc as $a)$ids[]=(int)$a['variant_id'];$ids=array_values(array_unique($ids));
 foreach(array_chunk($ids,500) as $chunk){$marks=implode(',',array_fill(0,count($chunk),'?'));
  $sql="SELECT v.id,v.sku,v.name,v.active,s.supply_mode,s.on_hand,t.custom_min,t.custom_max,COALESCE(a.quantity,0) reserved,COALESCE((SELECT SUM(z.quantity) FROM cgs_stock_allocations z WHERE z.variant_id=v.id),0) total_reserved FROM cgs_variants v LEFT JOIN cgs_stock_levels s ON s.variant_id=v.id LEFT JOIN cgs_sku_lead_times t ON t.variant_id=v.id LEFT JOIN cgs_stock_allocations a ON a.variant_id=v.id AND a.order_id=? WHERE v.id IN ($marks)";
  foreach(cw_rows($p,$sql,array_merge([$order],$chunk)) as $v)$out[(int)$v['id']]=$v;
 }return $out;
}
function ff_load(PDO $p,array $r):array {
 $s=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);$lines=oa_offer($s)['lines']??[];$remaining=ds_remaining($lines,ds_sent($p,(int)$r['id']));$d=iv_demand($remaining);$stock=ff_stock($p,(int)$r['id'],array_keys($d['qty']));$c=sq_one($p,'SELECT status,payment_arrangement,credit_approved_at,credit_on_hold,credit_terms,deposit_percent,row_version FROM cgs_customers WHERE id=?',[$r['customer_id']]);$a=ra_apply(ff_assess($r,$s,$c?:[],$stock,$remaining,ds_production_ok($p,$r)),ra_state($r,$s,$c?:[],ra_events($p,(int)$r['id'])));if(!empty($r['dispatched_at'])){$a['status']='Fully dispatched';$a['authorised']=false;$a['blockers']=[];$a['checks']['Stock']=[true,'All physical goods dispatched'];}elseif(!empty($r['dispatch_started_at']))$a['status']='Partially dispatched · '.$a['status'];return [$s,$a];
}
function ff_link(array $args=[]):string{return url('delivery').($args?'&'.http_build_query($args,'','&',PHP_QUERY_RFC3986):'');}
function ff_indicator(array $v):string{return '<strong class="iv-status iv-status--'.($v[0]?'ok':'warning').'">'.e($v[1]).'</strong>';}
function ff_render(array $u):void {
 if(!allowed($u,['delivery','sales','operations'])){http_response_code(403);return;}$p=db();
 echo '<section class="panel"><h2>Fulfilment workspace</h2><p>Live order readiness for Sales, Operations and Delivery. Payment evidence and release authorisation are recorded here. Record full or partial dispatch and manual production completion.</p></section>';
 if(isset($_GET['order'])){
  $id=cu_int($_GET['order']);$r=sq_one($p,"SELECT o.*,c.name customer_name FROM cgs_sales_orders o JOIN cgs_customers c ON c.id=o.customer_id WHERE o.id=? AND o.status IN ('recorded','confirmed')",[$id]);echo '<p><a href="'.e(cgs_keep_source(ff_link())).'">Back to fulfilment register</a></p>';if(!$r){echo '<p>Open order not found.</p>';return;}[$s,$a]=ff_load($p,$r);$c=$s['confirmed_customer']??[];$oc=oc_state($r,$s,oc_events($p,$id));
  echo '<section class="panel"><h2>'.e(so_code($id).' · '.$r['customer_name']).'</h2><p>'.e($oc['complete']?'Operationally completed':$a['status']).'</p><p>Required: '.e(cgs_display_date($r['required_date'])?:'Not set').' · Promised: '.e(cgs_display_date($r['promised_date'])?:'Not agreed').'</p><dl class="df-breakdown">';foreach($a['checks'] as $k=>$v)echo '<dt>'.e($k).'</dt><dd>'.ff_indicator($v).'</dd>';echo '</dl><p>Agreed payment terms: '.e($s['payment']??'Unknown').'</p><p>Fulfilment: '.e(ucfirst($r['fulfilment'])).'</p><p>'.nl2br(e($r['fulfilment']==='collection'?'Customer collection':qd_address($c['delivery']??null))).'</p><p>Contact: '.e($c['contact']['name']??'').' · '.e(($c['contact']['phone']??'')?:($c['contact']['mobile']??'')?:($c['customer']['phone']??'')).' · '.e(($c['contact']['email']??'')?:($c['customer']['email']??'')).'</p>';
  echo '<p>Customer PO: '.e($r['customer_po']?:'Not supplied').'</p><p>Order notes: '.nl2br(e($r['order_notes']??'')).'</p>';if(allowed($u,['sales']))echo '<p><a href="'.e(cgs_source_link(sq_link(['order'=>$id]))).'">Open sales order</a></p>';echo '</section>';if(empty($r['dispatched_at']))ra_panel($u,$r,$a);ds_panel($p,$u,$r,$s,$a);dt_panel($p,$u,$r,$s);oc_panel($p,$u,$r,$s);echo '<section class="panel"><h2>Stock allocation</h2><div class="scroll"><table><thead><tr><th>SKU</th><th>Outstanding</th><th>Reserved</th><th>Physical stock</th><th>Unreserved stock</th><th>Assessment</th></tr></thead><tbody>';
  foreach($a['items'] as $v){$name=e($v['sku'].' — '.$v['name']);if(allowed($u,['operations','delivery','sales']))$name='<a href="'.e(cgs_source_link(iv_link(['sku'=>$v['id']]))).'">'.$name.'</a>';echo '<tr><td>'.$name.'</td><td>'.e($v['needed']).'</td><td>'.e($v['reserved']).'</td><td>'.e($v['on_hand']??'—').'</td><td>'.e($v['free']??'—').'</td><td>'.ff_indicator($v['result']).'</td></tr>';}
  if(!$a['items'])echo '<tr><td colspan="6">No identifiable physical stock demand.</td></tr>';echo '</tbody></table></div>';foreach($a['d']['review'] as $v)echo '<p>'.e($v['description'].' — '.$v['reason']).'</p>';echo '</section><section class="panel"><h2>Production requirements</h2><p>Artwork: '.(!empty($r['artwork_ready'])?'Approved / ready':'Not marked ready').' (not proof of production completion).</p>';foreach($a['production'] as $v)echo '<p>'.e($v).'</p>';foreach(oa_offer($s)['lines'] as $line)if(trim((string)($line['requirements']??''))!=='')echo '<p>'.e($line['description']??'Special requirements').': '.nl2br(e($line['requirements'])).'</p>'; if(!$a['production'])echo '<p>No production requirement identified.</p>';echo '</section>';
  if(!empty($r['dispatched_at']))return;echo '<section class="panel"><h2>Delivery forecast</h2>';try{$f=sd_assess($p,$r);echo '<p>Estimated dispatch / readiness: '.e(sd_format($f['dw'])).'</p><p>Estimated '.($f['collection']?'collection readiness':'delivery').': '.e(sd_format($f['w'])).'</p><p>Required date: '.sd_risk_html(sd_risk($f['w'],$r['required_date'])).' · Promised date: '.sd_risk_html(sd_risk($f['w'],$r['promised_date'])).'</p>';foreach($f['manual'] as $m)echo '<p>'.e($m).'</p>';}catch(Throwable $ex){error_log((string)$ex);echo '<p>Forecast unavailable; review required.</p>';}echo '<p>Forecast is not a reservation or release approval.</p></section>';return;
 }
 $q=is_string($_GET['q']??null)?substr(trim($_GET['q']),0,200):'';$filter=is_string($_GET['status']??null)?$_GET['status']:'active';$filters=['all'=>'All orders','active'=>'Operationally open','closed'=>'Operationally completed','invoice_pending'=>'Awaiting Xero invoice','invoiced'=>'Xero invoice recorded','dispatched'=>'Fully dispatched','partial'=>'Partially dispatched','attention'=>'Requires attention','complete'=>'Checks complete (including authorised)' ,'authorised'=>'Release authorised','recorded'=>'Awaiting confirmation','payment'=>'Payment review','stock'=>'Stock review','production'=>'Production review','delivery'=>'Delivery details review'];if(!isset($filters[$filter]))$filter='all';
 $rows=cw_rows($p,"SELECT o.*,c.name customer_name FROM cgs_sales_orders o JOIN cgs_customers c ON c.id=o.customer_id WHERE o.status IN ('recorded','confirmed') AND (c.name LIKE ? OR o.customer_po LIKE ? OR CONCAT('SO-',LPAD(o.id,GREATEST(5,LENGTH(o.id)),'0')) LIKE ?) ORDER BY o.status='confirmed' DESC,o.required_date IS NULL,o.required_date,o.id",array_fill(0,3,'%'.$q.'%'));
 $counts=['all'=>count($rows),'attention'=>0,'complete'=>0,'partial'=>0,'dispatched'=>0,'active'=>0,'closed'=>0,'invoice_pending'=>0,'invoiced'=>0];$visible=[];foreach($rows as $r){$oc=oc_state($r,json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR),oc_events($p,(int)$r['id']));try{[, $a]=ff_load($p,$r);}catch(Throwable $ex){error_log((string)$ex);$a=['status'=>'Assessment unavailable','blockers'=>['Assessment'],'checks'=>[]];}$counts[$oc['complete']?'closed':'active']++;if($oc['invoice_pending'])$counts['invoice_pending']++;if($oc['invoice'])$counts['invoiced']++;if($oc['complete'])$a['status']='Operationally completed';$a['invoice_label']=oc_invoice_label($oc);$key=$a['blockers']?'attention':'complete';if(empty($r['dispatched_at'])){$counts[$key]++;if(!empty($r['dispatch_started_at']))$counts['partial']++;}else $counts['dispatched']++;$match=match($filter){'all'=>true,'active'=>!$oc['complete'],'closed'=>(bool)$oc['complete'],'invoice_pending'=>$oc['invoice_pending'],'invoiced'=>(bool)$oc['invoice'],'dispatched'=>!empty($r['dispatched_at']),'partial'=>!empty($r['dispatch_started_at'])&&empty($r['dispatched_at']),'attention','complete'=>empty($r['dispatched_at'])&&$filter===$key,'authorised'=>!empty($a['authorised']),'recorded'=>$r['status']==='recorded','payment'=>in_array('Payment',$a['blockers'],true),'stock'=>in_array('Stock',$a['blockers'],true),'production'=>in_array('Production',$a['blockers'],true),'delivery'=>in_array('Delivery details',$a['blockers'],true),default=>false};if($match)$visible[]=[$r,$a];}
 $pg=filter_var($_GET['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]])?:1;$pg=min($pg,max(1,(int)ceil(count($visible)/50)));
 echo '<section class="panel"><div class="cu-grid">';foreach($counts as $k=>$n)echo '<p><a href="'.e(ff_link(['status'=>$k,'q'=>$q])).'">'.e($filters[$k]).'</a> · '.number_format($n).'</p>';echo '</div><form method="get" class="df-row"><input type="hidden" name="page" value="delivery"><label>Search order, customer or PO<input name="q" value="'.e($q).'"></label><label>Show<select name="status">';foreach($filters as $k=>$label)echo '<option value="'.e($k).'"'.($filter===$k?' selected':'').'>'.e($label).'</option>';echo '</select></label><button class="df-action">Search</button></form><div class="scroll"><table><thead><tr><th>Order / customer</th><th>Required / promised</th><th>Order</th><th>Payment</th><th>Stock</th><th>Production</th><th>Delivery details</th><th>Readiness</th><th>Xero handover</th></tr></thead><tbody>';
 foreach(array_slice($visible,($pg-1)*50,50) as [$r,$a]){echo '<tr><td><a href="'.e(cgs_source_link(ff_link(['order'=>$r['id']]))).'">'.e(so_code((int)$r['id'])).'</a><br>'.e($r['customer_name']).'<br>'.e(ucfirst($r['fulfilment'])).'</td><td>'.e(cgs_display_date($r['required_date'])?:'Not set').'<br>'.e(cgs_display_date($r['promised_date'])?:'Not agreed').'</td>';foreach(['Order','Payment','Stock','Production','Delivery details'] as $k)echo '<td>'.ff_indicator($a['checks'][$k]??[false,'Unavailable']).'</td>';echo '<td>'.e($a['status']).'</td><td>'.e($a['invoice_label']).'</td></tr>';}
 if(!$visible)echo '<tr><td colspan="9">No matching orders.</td></tr>';echo '</tbody></table></div><p>'.count($visible).' matching orders · Page '.$pg.'</p>';if($pg>1)echo '<a href="'.e(ff_link(['q'=>$q,'status'=>$filter,'p'=>$pg-1])).'">Previous</a> ';if($pg*50<count($visible))echo '<a href="'.e(ff_link(['q'=>$q,'status'=>$filter,'p'=>$pg+1])).'">Next</a>';echo '</section>';
}
