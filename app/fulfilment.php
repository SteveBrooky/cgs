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
// Online orders retain the customer's delivery choice in their authorised snapshot.
function ff_delivery_policy(array $r,array $s):string {
 if(($r['sales_source']??'')==='direct'&&isset($s['direct_delivery'])){
  $key=$s['direct_delivery']['key']??null;
  return ($r['fulfilment']??'')==='collection'?'collection':(in_array($key,['complete','split'],true)?$key:($key==='collection'?'complete':'unknown'));
 }
 if(($r['sales_source']??'')!=='online')return 'legacy';
 $key=$s['online_checkout']['delivery_key']??null;
 return in_array($key,['complete','split','collection'],true)?$key:'unknown';
}
// Determine whole shippable lines, sharing SKU capacity between SKU and bundle lines.
function ff_split_plan(array $lines,array $stock,array $demand):array {
 $capacity=[];
 foreach($demand as $id=>$n){$row=$stock[$id]??null;if(!$row||empty($row['active'])||($row['supply_mode']??'')!=='warehouse'){$capacity[$id]=0;continue;}
  $own=(int)$row['reserved'];$total=(int)$row['total_reserved'];$physical=(int)$row['on_hand'];
  if($own<0||$own>$n||$total<$own||$physical<$total)return [];
  $capacity[$id]=min($n,$physical-$total+$own);
 }
 $selected=[];foreach($lines as $i=>$l){if(!in_array($l['kind']??'',['sku','bundle'],true))continue;
  $one=$l;$one['quantity']=1;$parts=iv_demand([$one]);if(!$parts['qty'])return [];
  $n=(int)$l['quantity'];foreach($parts['qty'] as $id=>$q)$n=min($n,intdiv($capacity[$id]??0,$q));
  if($n>0){$selected[$i]=$n;foreach($parts['qty'] as $id=>$q)$capacity[$id]-=$n*$q;}
 }return $selected;
}
function ff_dispatch_policy_check(string $policy,bool $started,array $remaining,array $selected,array $plan):void {
 if($policy==='legacy')return;
 if($policy==='unknown')throw new InvalidArgumentException('Agreed delivery preference requires review.');
 if($policy!=='split'||$started){if(!ds_complete($remaining,$selected))throw new InvalidArgumentException('The agreed delivery arrangement requires all remaining goods in this dispatch.');return;}
 $actual=array_map(fn($l)=>(int)$l['quantity'],$selected);ksort($actual);ksort($plan);
 if(!$plan||$actual!==$plan)throw new InvalidArgumentException('Dispatch the full currently ready first shipment shown. Reload if stock has changed.');
}
function ff_assess(array $r,array $snapshot,array $customer,array $stock,?array $remaining=null,bool $productionDone=false):array {
 $lines=oa_offer($snapshot)['lines']??null;if(!is_array($lines)||!$lines)throw new InvalidArgumentException('Order lines missing');
 $d=iv_demand($remaining??$lines);$checks=[];$items=[];$needed=0;$reserved=0;
 $checks['Order']=[($r['status']??'')==='confirmed',($r['status']??'')==='confirmed'?'Confirmed':'Awaiting order confirmation'];
 $checks['Payment']=ff_payment($snapshot,$customer);
 $stockOk=(bool)$d['qty'];foreach($d['qty'] as $id=>$n){$row=$stock[$id]??null;$result=ff_stock_check($n,$row);$stockOk=$stockOk&&$result[0];$needed+=$n;$reserved+=min($n,(int)($row['reserved']??0));$items[]=['id'=>$id,'sku'=>$row['sku']??('SKU '.$id),'name'=>$row['name']??'','needed'=>$n,'reserved'=>(int)($row['reserved']??0),'on_hand'=>$row['on_hand']??null,'free'=>$row?max(0,(int)$row['on_hand']-(int)$row['total_reserved']):null,'result'=>$result,'mode'=>$row['supply_mode']??null,'active'=>!empty($row['active'])];}
 foreach($stock as $id=>$row)if(!isset($d['qty'][$id])&&(int)($row['reserved']??0)>0)$stockOk=false;
 foreach($d['review'] as $v)if(str_starts_with($v['reason'],'Cannot determine'))$stockOk=false;
 $checks['Stock']=[$stockOk,$needed?number_format($reserved).' / '.number_format($needed).' allocated'.($stockOk?($reserved<$needed?' – balance available for release':''):' – review required'):'No identifiable physical demand – review required'];
 $policy=ff_delivery_policy($r,$snapshot);$started=!empty($r['dispatch_started_at']);$dispatchPlan=[];$releaseAllocated=$needed===$reserved;
 if($policy==='unknown'){$checks['Stock']=[false,'Agreed delivery preference requires review'];}
 if($policy==='split'&&!$started){
  $dispatchPlan=ff_split_plan($remaining??$lines,$stock,$d['qty']);$chosen=[];foreach($dispatchPlan as $i=>$n){$l=($remaining??$lines)[$i];$l['quantity']=$n;$chosen[$i]=$l;}
  $target=iv_demand($chosen)['qty'];$ok=(bool)$target;$releaseAllocated=true;
  foreach($items as &$item){$id=$item['id'];$row=$stock[$id]??null;$want=max($item['reserved'],$target[$id]??0);$item['release_qty']=$want;
   if($want>0&&!ff_stock_check($want,$row)[0])$ok=false;
   if($item['reserved']<($target[$id]??0))$releaseAllocated=false;
  }unset($item);
  foreach($stock as $id=>$row)if(!isset($d['qty'][$id])&&(int)$row['reserved']>0)$ok=false;
  foreach($d['review'] as $v)if(str_starts_with($v['reason'],'Cannot determine'))$ok=false;
  $checks['Stock']=[$ok,$ok?number_format(array_sum($dispatchPlan)).' order units ready for first shipment – '.$reserved.' / '.$needed.' component units allocated':'No safe first shipment ready – review stock'];
 }
 $production=ff_production($lines,$stock);$checks['Production']=[!$production||$productionDone,$production?($productionDone?'Manually confirmed complete':'Production / special requirements need review'):'No production requirement identified'];
 $c=$snapshot['confirmed_customer']??[];$contact=$c['contact']??[];$saved=$c['customer']??[];$address=$c['delivery']??[];
 $contactOk=trim((string)($contact['name']??''))!==''&&(bool)array_filter([$contact['email']??'', $contact['phone']??'', $contact['mobile']??'', $saved['email']??'', $saved['phone']??''],fn($v)=>trim((string)$v)!=='');
 $collection=($r['fulfilment']??'')==='collection';$delivery=($r['fulfilment']??'')==='delivery';
 $addressOk=$collection||($delivery&&trim((string)($address['line1']??''))!==''&&trim((string)($address['city']??''))!=='');
 $checks['Delivery details']=[$contactOk&&$addressOk,$contactOk&&$addressOk?($collection?'Collection contact recorded':'Delivery address and contact recorded'):'Contact or fulfilment details incomplete'];
 $blockers=array_keys(array_filter($checks,fn($v)=>!$v[0]));
 // Even a complete assessment cannot release goods in Stage 4.7.1.
 $status=$blockers?'Requires attention':'Checks complete – release pending';
 return compact('checks','items','production','blockers','status','needed','reserved','d','policy','dispatchPlan','releaseAllocated');
}
function ff_stock(PDO $p,int $order,array $ids):array {
 $out=[];$alloc=cw_rows($p,'SELECT variant_id,quantity FROM cgs_stock_allocations WHERE order_id=?',[$order]);foreach($alloc as $a)$ids[]=(int)$a['variant_id'];$ids=array_values(array_unique($ids));
 foreach(array_chunk($ids,500) as $chunk){$marks=implode(',',array_fill(0,count($chunk),'?'));
  $sql="SELECT v.id,v.sku,v.name,v.active,s.supply_mode,s.on_hand,t.custom_min,t.custom_max,COALESCE(a.quantity,0) reserved,(COALESCE((SELECT SUM(z.quantity) FROM cgs_stock_allocations z WHERE z.variant_id=v.id),0)+COALESCE((SELECT SUM(offer_stock.quantity) FROM cgs_assisted_offer_reservations offer_stock WHERE offer_stock.variant_id=v.id AND offer_stock.expires_at>UTC_TIMESTAMP()),0)) total_reserved FROM cgs_variants v LEFT JOIN cgs_stock_levels s ON s.variant_id=v.id LEFT JOIN cgs_sku_lead_times t ON t.variant_id=v.id LEFT JOIN cgs_stock_allocations a ON a.variant_id=v.id AND a.order_id=? WHERE v.id IN ($marks)";
  foreach(cw_rows($p,$sql,array_merge([$order],$chunk)) as $v)$out[(int)$v['id']]=$v;
 }return $out;
}
function ff_load(PDO $p,array $r):array {
 global $config; $simulationPayment=($r['sales_source']??'')==='online'&&!empty($r['payment_id'])?sq_one($p,'SELECT id,method,status,currency,amount_cents,reference FROM cgs_payment_requests WHERE id=?',[$r['payment_id']]):null;
 $s=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);$lines=oa_offer($s)['lines']??[];$remaining=ds_remaining($lines,ds_sent($p,(int)$r['id']));$d=iv_demand($remaining);$stock=ff_stock($p,(int)$r['id'],array_keys($d['qty']));$c=sq_one($p,'SELECT status,payment_arrangement,credit_approved_at,credit_on_hold,credit_terms,deposit_percent,row_version FROM cgs_customers WHERE id=?',[$r['customer_id']]);$a=ra_apply(ff_assess($r,$s,$c?:[],$stock,$remaining,ds_production_ok($p,$r)),ra_state($r,$s,$c?:[],ra_events($p,(int)$r['id']),$simulationPayment,$config??[]));if(!empty($r['dispatched_at'])){$a['status']='Fully dispatched';$a['authorised']=false;$a['blockers']=[];$a['checks']['Stock']=[true,'All physical goods dispatched'];}elseif(!empty($r['dispatch_started_at']))$a['status']='Partially dispatched · '.$a['status'];return [$s,$a];
}
function ff_link(array $args=[]):string{return url('delivery').($args?'&'.http_build_query($args,'','&',PHP_QUERY_RFC3986):'');}
function ff_indicator(array $v):string{return '<strong class="iv-status iv-status--'.($v[0]?'ok':'warning').'">'.e($v[1]).'</strong>';}
// Read-only operational queues; incoming purchase orders are not reservations.
function ff_supply_requirements(array $r,array $a,array $demand,array $incoming,array $alloc):array {
 if(($r['status']??'')!=='confirmed'||!empty($r['dispatched_at'])||!empty($demand['incomplete']))return [];
 $requirements=[];
 foreach($a['items']??[] as $item){
  if(empty($item['active'])||!in_array($item['mode'],['warehouse','supplier'],true))continue;
  $id=$item['id'];$own=(int)$item['reserved'];$free=$item['mode']==='warehouse'?(int)$item['free']:0;
  if($own<0||$own>$item['needed']||($item['mode']==='warehouse'&&($item['on_hand']===null||(int)$item['on_hand']<$own)))continue;
  $key=fn($o)=>[$o['status']==='confirmed'?0:1,$o['date']??$o['required_date']??'9999-12-31',(int)$o['id']];$prior=0;
  foreach($demand['orders'][$id]??[] as $o)if((int)$o['id']!==(int)$r['id']&&$key($o)<$key($r))$prior+=max(0,(int)$o['qty']-($alloc[$id][(int)$o['id']]??0));
  $need=max(0,(int)$item['needed']-$own-max(0,$free-$prior));
  if(!$need)continue;
  $covered=max(0,($incoming[$id]??0)-max(0,$prior-$free));
  $requirements[$id]=['id'=>$id,'sku'=>$item['sku']??(string)$id,'name'=>$item['name']??'','needed'=>$need,'incoming'=>min($need,$covered),'purchase'=>max(0,$need-$covered)];
 }
 return $requirements;
}
function ff_supply_queue(array $r,array $a,array $demand,array $incoming,array $alloc):string {
 $requirements=ff_supply_requirements($r,$a,$demand,$incoming,$alloc);foreach($requirements as $v)if($v['purchase']>0)return 'purchase_stock';return $requirements?'waiting_stock':'';
}
function ff_purchase_requirements(PDO $p,array $r,array $a):array {
 $d=iv_open_demand($p);if($d['incomplete'])throw new InvalidArgumentException('Some order demand is unresolved. Review inventory before preparing purchases.');
 $alloc=[];foreach($p->query('SELECT variant_id,order_id,quantity FROM cgs_stock_allocations') as $v)$alloc[(int)$v['variant_id']][(int)$v['order_id']]=(int)$v['quantity'];
 return ff_supply_requirements($r,$a,$d,iv_incoming($p),$alloc);
}
function ff_purchase_panel(PDO $p,array $u,array $r,array $a):void {
 if(!allowed($u,['operations']))return;
 $id=(int)$r['id'];$problem=null;$requirements=[];
 try{$requirements=ff_purchase_requirements($p,$r,$a);}catch(InvalidArgumentException $ex){$problem=$ex->getMessage();}
 $needsPurchase=(bool)array_filter($requirements,fn($v)=>$v['purchase']>0);
 $open=($needsPurchase||$problem!==null)&&($a['focus']??'ff-stock')==='ff-stock';
 echo '<section class="panel" id="ff-purchase"><details class="ff-panel"'.($open?' open':'').'><summary>Stock purchasing requirements <span class="ff-summary-status">'.e($problem!==null?'Review required':($needsPurchase?'Purchase required':'No uncovered purchase requirement')).'</span></summary>';
 foreach(cw_rows($p,'SELECT id,status FROM cgs_purchase_orders WHERE source_sales_order_id=? OR id IN (SELECT purchase_order_id FROM cgs_purchase_order_sales_links WHERE sales_order_id=?) ORDER BY id DESC',[$id,$id]) as $po)echo '<p>Linked purchase order: <a href="'.e(cgs_source_link(po_link(['id'=>$po['id']]))).'">'.e(po_code((int)$po['id'])).'</a> · '.e($po['status']).'</p>';
 if($problem!==null){echo '<p>'.e($problem).'</p></details></section>';return;}
 $groups=[];foreach($requirements as $v){if(!$v['purchase'])continue;$supplier=sq_one($p,'SELECT s.id,s.name,s.purchasing_currency FROM cgs_variants v JOIN cgs_suppliers s ON s.id=v.supplier_id WHERE v.id=? AND v.active=1',[$v['id']]);if(!$supplier){echo '<p>'.e($v['sku']).': configure supplier before purchasing.</p>';continue;}$groups[$supplier['id']]['supplier']=$supplier;$groups[$supplier['id']]['items'][]=$v;}
 foreach($groups as $sid=>$g){echo '<h3>'.e($g['supplier']['name'].' · '.$g['supplier']['purchasing_currency']).'</h3><table><thead><tr><th>SKU</th><th>Uncovered by stock</th><th>Incoming coverage</th><th>To purchase</th></tr></thead><tbody>';foreach($g['items'] as $v)echo '<tr><td>'.e($v['sku'].' — '.$v['name']).'</td><td>'.e($v['needed']).'</td><td>'.e($v['incoming']).'</td><td>'.e($v['purchase']).'</td></tr>';echo '</tbody></table>';
 $drafts=po_overlapping_drafts($p,(int)$sid,array_column($g['items'],'id'));if($drafts){echo '<p>Existing drafts contain these SKUs. Review before creating another purchase:</p>';foreach($drafts as $draft)echo '<p><a href="'.e(cgs_source_link(po_link(['id'=>$draft]))).'">'.e(po_code($draft)).'</a></p>';continue;}
 echo '<form method="post" action="'.e(cgs_source_link(po_link())).'"><input type="hidden" name="csrf" value="'.e(csrf()).'"><input type="hidden" name="action" value="po_create"><input type="hidden" name="source_sales_order_id" value="'.$id.'"><input type="hidden" name="supplier_id" value="'.(int)$sid.'"><button>Prepare purchase order</button></form>';}
 if(!$groups)echo '<p>No uncovered supplier purchase requirements identified.</p>';echo '<p><a href="'.e(cgs_source_link(pc_link(['tab'=>'requirements']))).'">View consolidated purchasing requirements</a></p><p>Drafts do not count as incoming stock. Review quantities, costs and purchasing controls before issuing.</p></details></section>';
}
function ff_ready_release(array $r,array $a):bool{return ($r['status']??'')==='confirmed'&&empty($r['dispatched_at'])&&isset($a['release'],$a['blockers'])&&empty($a['authorised'])&&empty($a['blockers']);}
function ff_ready_dispatch(array $r,array $a):bool{return ($r['status']??'')==='confirmed'&&empty($r['dispatched_at'])&&!empty($a['authorised'])&&empty($a['blockers']);}
function ff_workflow(array $r,array $a,array $oc):array {
 $checks=$a['checks']??[];$done=!empty($oc['complete']);$sent=!empty($r['dispatched_at']);$confirmed=($r['status']??'')==='confirmed';$ready=ff_ready_dispatch($r,$a);
 $steps=[['Order confirmed',$confirmed,''],['Payment clearance',$sent||!empty($checks['Payment'][0]),'ff-payments'],['Stock and production ready',$sent||(!empty($checks['Stock'][0])&&!empty($checks['Production'][0])),empty($checks['Stock'][0])?'ff-stock':(empty($checks['Production'][0])?'ff-dispatch':'ff-stock')],['Authorise release',$sent||$ready,'ff-release'],['Dispatch goods',$sent,'ff-dispatch'],['Delivery documentation & tracking',null,'dispatch-tracking'],['Complete order',$done,'order-completion']];
 if($done){
  if(!empty($oc['invoice_pending']))$next=['Record Xero invoice','Operational work is complete. Record the verified invoice reference.','order-completion'];
  elseif(!empty($a['release']['account'])&&(int)($a['release']['paid']??0)<(int)($r['total_cents']??0))$next=['Await customer payment','Operational work is complete. Record payment when received.',''];
  else $next=['Order operationally completed','No further operational action required. Review historical details if needed.',''];
 }
 elseif($sent)$next=['Complete order','All goods dispatched. Review delivery tracking and complete the order when appropriate.','order-completion'];
 elseif(!$confirmed)$next=['Confirm order','Open the sales order to confirm it.','ff-sales-order'];
 elseif(in_array('Release hold',$a['blockers']??[],true))$next=['Review release hold','Lift the hold only when the reason has been resolved.','ff-release'];
 elseif(empty($checks['Payment'][0]))$next=['Review payment clearance',$checks['Payment'][1]??'Payment assessment unavailable.','ff-payments'];
 elseif(empty($checks['Stock'][0]))$next=['Review stock availability',$checks['Stock'][1]??'Stock assessment unavailable.','ff-stock'];
 elseif(empty($checks['Production'][0]))$next=['Confirm production readiness',$checks['Production'][1]??'Production review required.','ff-dispatch'];
 elseif(empty($checks['Delivery details'][0]))$next=['Review delivery details',$checks['Delivery details'][1]??'Review sales order details.','ff-sales-order'];
 elseif($ready)$next=['Dispatch goods','Release is authorised for the current shipment. Record dispatch only when goods leave.','ff-dispatch'];
 elseif(ff_ready_release($r,$a))$next=['Authorise release','Review the release controls and authorise the current shipment.','ff-release'];
 else $next=['Review readiness','Resolve outstanding checks before release.','ff-stock'];
 return [$steps,$next];
}
function ff_workflow_html(array $r,array $a,array $oc,array $u):void {
 [$steps,$next]=ff_workflow($r,$a,$oc);echo '<div class="ff-guide"><h3>Order fulfilment progress</h3><ol class="ff-steps">';
 foreach($steps as [$label,$done,$target]){if(($target==='dispatch-tracking'&&empty($r['dispatch_started_at']))||(!empty($r['dispatched_at'])&&in_array($target,['ff-payments','ff-release'],true)&&empty($a['release']['account'])))$target='';$state=$done===null?'Review':($done?'Complete':($target==='ff-dispatch'&&!empty($r['dispatch_started_at'])?'Partially dispatched':'Pending'));echo '<li class="'.($done?'ff-step-done':'').'">'.($target?'<a href="#'.e($target).'">'.e($label).'</a>':e($label)).'<small>'.e($state).'</small></li>';}
 echo '</ol><div class="ff-next"><strong>Next action: '.e($next[0]).'</strong><p>'.e($next[1]).'</p>';if(($next[2]==='ff-sales-order'||$next[2]==='ff-release'||$next[2]==='ff-payments')&&!allowed($u,['sales']))echo '<p>Sales access required to perform this action.</p>';elseif($next[0]==='Dispatch goods'&&!allowed($u,['delivery','operations']))echo '<p>Delivery or Operations access required to record dispatch.</p>';elseif($next[2]!=='')echo '<a class="ff-next-link" href="#'.e($next[2]).'">Open relevant controls</a>';echo '</div></div>';
}
function ff_render(array $u):void {
 if(!allowed($u,['delivery','sales','operations'])){http_response_code(403);return;}$p=db();
 echo '<section class="panel"><h2>Fulfilment workspace</h2><p>Live order readiness for Sales, Operations and Delivery. Payment evidence and release authorisation are recorded here. Record full or partial dispatch and manual production completion.</p></section>';
 if(isset($_GET['order'])){
  $id=cu_int($_GET['order']);$r=sq_one($p,"SELECT o.*,c.name customer_name FROM cgs_sales_orders o JOIN cgs_customers c ON c.id=o.customer_id WHERE o.id=? AND o.status IN ('recorded','confirmed')",[$id]);echo '<p><a href="'.e(cgs_keep_source(ff_link())).'">Back to fulfilment register</a></p>';if(!$r){echo '<p>Open order not found.</p>';return;}[$s,$a]=ff_load($p,$r);$c=$s['confirmed_customer']??[];$oc=oc_state($r,$s,oc_events($p,$id));[, $next]=ff_workflow($r,$a,$oc);$a['focus']=$next[2];
  echo '<section class="panel"><h2>'.e(so_code($id).' · '.$r['customer_name']).'</h2><p>'.e($oc['complete']?'Operationally completed':$a['status']).'</p><p>Required: '.e(cgs_display_date($r['required_date'])?:'Not set').' · Promised: '.e(cgs_display_date($r['promised_date'])?:'Not agreed').'</p><dl class="df-breakdown">';foreach($a['checks'] as $k=>$v)echo '<dt>'.e($k).'</dt><dd>'.ff_indicator($v).'</dd>';echo '</dl><p>Agreed payment terms: '.e($s['payment']??'Unknown').'</p><p>Fulfilment: '.e(ucfirst($r['fulfilment'])).'</p><p>'.nl2br(e($r['fulfilment']==='collection'?'Customer collection':qd_address($c['delivery']??null))).'</p><p>Contact: '.e($c['contact']['name']??'').' · '.e(($c['contact']['phone']??'')?:($c['contact']['mobile']??'')?:($c['customer']['phone']??'')).' · '.e(($c['contact']['email']??'')?:($c['customer']['email']??'')).'</p>';
  if(($r['sales_source']??'')==='direct'&&isset($s['direct_payment_method'])&&function_exists('direct_payment_label')){try{echo '<p>Agreed payment method: <strong>'.e(direct_payment_label($s['direct_payment_method'])).'</strong> (payment status is assessed separately).</p>';}catch(InvalidArgumentException $ex){echo '<p>Agreed payment method: review required.</p>';}}
  ff_workflow_html($r,$a,$oc,$u);foreach(['ra_notice','ds_notice','oc_notice','dt_notice'] as $key)if(isset($_SESSION[$key])){echo '<p class="notice">'.e($_SESSION[$key]).'</p>';unset($_SESSION[$key]);}echo '<p>Customer PO: '.e($r['customer_po']?:'Not supplied').'</p><p>Order notes: '.nl2br(e($r['order_notes']??'')).'</p>';if(allowed($u,['sales']))echo '<p id="ff-sales-order"><a href="'.e(cgs_source_link(sq_link(['order'=>$id]))).'">Open sales order</a></p>';echo '</section>';if(empty($r['dispatched_at'])||!empty($a['release']['account']))ra_panel($u,$r,$a);ff_purchase_panel($p,$u,$r,$a);ds_panel($p,$u,$r,$s,$a);dt_panel($p,$u,$r,$s);oc_panel($p,$u,$r,$s,$a['release']??null,$a['focus']);echo '<section class="panel" id="ff-stock"><details class="ff-panel"'.($a['focus']==='ff-stock'?' open':'').'><summary>Stock allocation</summary><div class="scroll"><table><thead><tr><th>SKU</th><th>Outstanding</th><th>Reserved</th><th>Physical stock</th><th>Unreserved stock</th><th>Assessment</th></tr></thead><tbody>';
  foreach($a['items'] as $v){$name=e($v['sku'].' — '.$v['name']);if(allowed($u,['operations','delivery','sales']))$name='<a href="'.e(cgs_source_link(iv_link(['sku'=>$v['id']]))).'">'.$name.'</a>';echo '<tr><td>'.$name.'</td><td>'.e($v['needed']).'</td><td>'.e($v['reserved']).'</td><td>'.e($v['on_hand']??'—').'</td><td>'.e($v['free']??'—').'</td><td>'.ff_indicator($v['result']).'</td></tr>';}
  if(!$a['items'])echo '<tr><td colspan="6">No identifiable physical stock demand.</td></tr>';echo '</tbody></table></div>';foreach($a['d']['review'] as $v)echo '<p>'.e($v['description'].' — '.$v['reason']).'</p>';echo '</details></section><section class="panel"><details class="ff-panel"><summary>Production requirements</summary><p>Artwork: '.(!empty($r['artwork_ready'])?'Approved / ready':'Not marked ready').' (not proof of production completion).</p>';foreach($a['production'] as $v)echo '<p>'.e($v).'</p>';foreach(oa_offer($s)['lines'] as $line)if(trim((string)($line['requirements']??''))!=='')echo '<p>'.e($line['description']??'Special requirements').': '.nl2br(e($line['requirements'])).'</p>'; if(!$a['production'])echo '<p>No production requirement identified.</p>';echo '</details></section>';
  if(!empty($r['dispatched_at']))return;echo '<section class="panel"><details class="ff-panel"><summary>Delivery forecast</summary>';try{$f=sd_assess($p,$r);echo '<p>Estimated dispatch / readiness: '.e(sd_format($f['dw'])).'</p><p>Estimated '.($f['collection']?'collection readiness':'delivery').': '.e(sd_format($f['w'])).'</p><p>Required date: '.sd_risk_html(sd_risk($f['w'],$r['required_date'])).' · Promised date: '.sd_risk_html(sd_risk($f['w'],$r['promised_date'])).'</p>';foreach($f['manual'] as $m)echo '<p>'.e($m).'</p>';}catch(Throwable $ex){error_log((string)$ex);echo '<p>Forecast unavailable; review required.</p>';}echo '<p>Forecast is not a reservation or release approval.</p></details></section>';return;
 }
 $q=is_string($_GET['q']??null)?substr(trim($_GET['q']),0,200):'';$filter=is_string($_GET['status']??null)?$_GET['status']:'active';$filters=['ready_release'=>'Ready for release','ready_dispatch'=>'Ready for dispatch','waiting_stock'=>'Awaiting incoming stock','purchase_stock'=>'Stock purchase required','all'=>'All orders','active'=>'Operationally open','closed'=>'Operationally completed','invoice_pending'=>'Awaiting Xero invoice','invoiced'=>'Xero invoice recorded','dispatched'=>'Fully dispatched','partial'=>'Partially dispatched','attention'=>'Requires attention','complete'=>'Checks complete (including authorised)' ,'authorised'=>'Release authorised','recorded'=>'Awaiting confirmation','payment'=>'Payment review','stock'=>'Stock review','production'=>'Production review','delivery'=>'Delivery details review'];if(!isset($filters[$filter]))$filter='all';
 $rows=cw_rows($p,"SELECT o.*,c.name customer_name FROM cgs_sales_orders o JOIN cgs_customers c ON c.id=o.customer_id WHERE o.status IN ('recorded','confirmed') AND (c.name LIKE ? OR o.customer_po LIKE ? OR CONCAT('SO-',LPAD(o.id,GREATEST(5,LENGTH(o.id)),'0')) LIKE ?) ORDER BY o.status='confirmed' DESC,o.required_date IS NULL,o.required_date,o.id",array_fill(0,3,'%'.$q.'%'));
 $demand=iv_open_demand($p);$incoming=iv_incoming($p);$alloc=[];foreach($p->query('SELECT variant_id,order_id,quantity FROM cgs_stock_allocations') as $v)$alloc[(int)$v['variant_id']][(int)$v['order_id']]=(int)$v['quantity'];
 $counts=['ready_release'=>0,'ready_dispatch'=>0,'waiting_stock'=>0,'purchase_stock'=>0,'all'=>count($rows),'attention'=>0,'complete'=>0,'partial'=>0,'dispatched'=>0,'active'=>0,'closed'=>0,'invoice_pending'=>0,'invoiced'=>0];$visible=[];foreach($rows as $r){$oc=oc_state($r,json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR),oc_events($p,(int)$r['id']));try{[, $a]=ff_load($p,$r);}catch(Throwable $ex){error_log((string)$ex);$a=['status'=>'Assessment unavailable','blockers'=>['Assessment'],'checks'=>[]];}$counts[$oc['complete']?'closed':'active']++;if($oc['invoice_pending'])$counts['invoice_pending']++;if($oc['invoice'])$counts['invoiced']++;if($oc['complete'])$a['status']='Operationally completed';$a['invoice_label']=oc_invoice_label($oc);$key=$a['blockers']?'attention':'complete';if(empty($r['dispatched_at'])){$counts[$key]++;if(!empty($r['dispatch_started_at']))$counts['partial']++;}else $counts['dispatched']++;$supply=ff_supply_queue($r,$a,$demand,$incoming,$alloc);$ready=ff_ready_dispatch($r,$a);$release=ff_ready_release($r,$a);if($release)$counts['ready_release']++;if($supply)$counts[$supply]++;if($ready)$counts['ready_dispatch']++;$a['supply_queue']=$supply;$match=match($filter){'ready_release'=>$release,'ready_dispatch'=>$ready,'waiting_stock','purchase_stock'=>$supply===$filter,'all'=>true,'active'=>!$oc['complete'],'closed'=>(bool)$oc['complete'],'invoice_pending'=>$oc['invoice_pending'],'invoiced'=>(bool)$oc['invoice'],'dispatched'=>!empty($r['dispatched_at']),'partial'=>!empty($r['dispatch_started_at'])&&empty($r['dispatched_at']),'attention','complete'=>empty($r['dispatched_at'])&&$filter===$key,'authorised'=>!empty($a['authorised']),'recorded'=>$r['status']==='recorded','payment'=>in_array('Payment',$a['blockers'],true),'stock'=>in_array('Stock',$a['blockers'],true),'production'=>in_array('Production',$a['blockers'],true),'delivery'=>in_array('Delivery details',$a['blockers'],true),default=>false};if($match)$visible[]=[$r,$a];}
 $pg=filter_var($_GET['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]])?:1;$pg=min($pg,max(1,(int)ceil(count($visible)/50)));
 echo '<section class="panel"><p>Ready for release: stock available or allocated and all release checks satisfied. Ready for dispatch: current release authorised. Stock queues use outstanding issued purchase orders and order priority; they are planning estimates, not reservations. Split orders can appear in both dispatch and stock queues.</p>'.(!empty($demand['incomplete'])?'<p class="error">Stock queues unavailable: some order demand could not be assessed. Review inventory before relying on the stock queue counts.</p>':'').'<div class="ff-queues">';foreach(array_slice($counts,0,4,true) as $k=>$n)echo '<a class="ff-queue'.($filter===$k?' ff-queue-active':'').'" href="'.e(ff_link(['status'=>$k,'q'=>$q])).'"><strong>'.number_format($n).'</strong><span>'.e($filters[$k]).'</span></a>';echo '</div><div class="cu-grid">';foreach(array_slice($counts,4,null,true) as $k=>$n)echo '<p><a href="'.e(ff_link(['status'=>$k,'q'=>$q])).'">'.e($filters[$k]).'</a> · '.number_format($n).'</p>';echo '</div><form method="get" class="df-row"><input type="hidden" name="page" value="delivery"><label>Search order, customer or PO<input name="q" value="'.e($q).'"></label><label>Show<select name="status">';foreach($filters as $k=>$label)echo '<option value="'.e($k).'"'.($filter===$k?' selected':'').'>'.e($label).'</option>';echo '</select></label><button class="df-action">Search</button></form><div class="scroll"><table><thead><tr><th>Order / customer</th><th>Required / promised</th><th>Order</th><th>Payment</th><th>Stock</th><th>Production</th><th>Delivery details</th><th>Readiness</th><th>Xero handover</th></tr></thead><tbody>';
 foreach(array_slice($visible,($pg-1)*50,50) as [$r,$a]){echo '<tr><td><a href="'.e(cgs_source_link(ff_link(['order'=>$r['id']]))).'">'.e(so_code((int)$r['id'])).'</a><br>'.e($r['customer_name']).'<br>'.e(ucfirst($r['fulfilment'])).'</td><td>'.e(cgs_display_date($r['required_date'])?:'Not set').'<br>'.e(cgs_display_date($r['promised_date'])?:'Not agreed').'</td>';foreach(['Order','Payment','Stock','Production','Delivery details'] as $k)echo '<td>'.ff_indicator($a['checks'][$k]??[false,'Unavailable']).'</td>';echo '<td>'.e($a['status']).(!empty($a['supply_queue'])?'<br><small>'.e($filters[$a['supply_queue']]).'</small>':'').(($a['supply_queue']??'')==='purchase_stock'&&allowed($u,['operations'])?'<br><a href="'.e(cgs_source_link(ff_link(['order'=>$r['id']])).'#ff-purchase').'">Prepare purchase order</a>':'').'</td><td>'.e($a['invoice_label']).'</td></tr>';}
 if(!$visible)echo '<tr><td colspan="9">No matching orders.</td></tr>';echo '</tbody></table></div><p>'.count($visible).' matching orders · Page '.$pg.'</p>';if($pg>1)echo '<a href="'.e(ff_link(['q'=>$q,'status'=>$filter,'p'=>$pg-1])).'">Previous</a> ';if($pg*50<count($visible))echo '<a href="'.e(ff_link(['q'=>$q,'status'=>$filter,'p'=>$pg+1])).'">Next</a>';echo '</section>';
}
