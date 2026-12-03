<?php
declare(strict_types=1);
// Read-only alerts, derived from the same assessment as each sales order.
function dr_status(?array $w,?string $required,?string $promised):string {
 if(!$w)return 'To be confirmed';
 $states=[sd_risk($w,$required),sd_risk($w,$promised)];
 foreach(['Late forecast','At risk','On track'] as $s)if(in_array($s,$states,true))return $s;
 return 'No date set';
}
function dr_po_state(?string $date,string $today):string {
 return !$date?'Arrival unconfirmed':($date<$today?'Supplier overdue':'Expected');
}
function dr_dependencies(array $results,string $today):array {
 $out=[];
 foreach($results as [$v,$f,$x])foreach($f['supply_rows'] as $row){
  $state=dr_po_state($row['expected_date'],$today);$used=(int)$row['used'];
  // Unknown/overdue stock cannot be allocated to a dated forecast. Show as potential only.
  $possible=!$used&&$state!=='Expected'&&$f['unconfirmed_qty']>0;
  if(!$used&&!$possible)continue;
  $out[]=['id'=>(int)$row['id'],'sku'=>$v['sku'],'date'=>$row['expected_date'],'state'=>$state,'used'=>$used,'outstanding'=>(int)$row['quantity'],'possible'=>$possible];
 }
 return $out;
}
function dr_render(PDO $p,array $u):void {
 if(!allowed($u,['sales','operations'])){http_response_code(403);return;}
 $today=(new DateTimeImmutable('now',new DateTimeZone('Pacific/Auckland')))->format('Y-m-d');
 $global=iv_open_demand($p);$rows=[];$counts=array_fill_keys(['Late forecast','At risk','To be confirmed','On track','No date set'],0);
 $orders=$p->query("SELECT o.*,c.name customer_name FROM cgs_sales_orders o JOIN cgs_customers c ON c.id=o.customer_id WHERE o.dispatched_at IS NULL AND o.status IN ('confirmed','recorded') ORDER BY o.status='confirmed' DESC,o.required_date IS NULL,o.required_date,o.id")->fetchAll(PDO::FETCH_ASSOC);
 foreach($orders as $r){try{$a=sd_assess($p,$r,$global);$w=$a['w'];$deps=dr_dependencies($a['results'],$today);$failed=false;}catch(Throwable $ex){error_log((string)$ex);$w=null;$deps=[];$failed=true;}
  $status=dr_status($w,$r['required_date'],$r['promised_date']);$counts[$status]++;$rows[]=compact('r','w','deps','status','failed');}
 $filter=is_string($_GET['status']??null)?$_GET['status']:'action';if(!in_array($filter,array_merge(['action','all'],array_keys($counts)),true))$filter='action';
 $rank=['Late forecast'=>0,'At risk'=>1,'To be confirmed'=>2,'No date set'=>3,'On track'=>4];usort($rows,fn($a,$b)=>$rank[$a['status']]<=>$rank[$b['status']]);
 $page=($_GET['page']??'')==='procurement'?'procurement':'sales';
 echo '<section class="panel"><h2>Delivery risk alerts</h2><p>Live forecasts as at '.e(cgs_display_date($today)).'. Complete-order delivery or collection readiness. Forecasts do not reserve incoming stock or alter commitments.</p><div class="cu-grid">';foreach($counts as $k=>$n)echo '<p>'.sd_risk_html($k).' · '.number_format($n).'</p>';echo '</div><form method="get" class="df-row"><input type="hidden" name="page" value="'.e($page).'"><input type="hidden" name="tab" value="delivery_alerts"><label>Show<select name="status">';foreach(['action'=>'Requires attention','all'=>'All open orders']+array_combine(array_keys($counts),array_keys($counts)) as $k=>$label)echo '<option value="'.e($k).'"'.($filter===$k?' selected':'').'>'.e($label).'</option>';echo '</select></label><button class="df-action">Apply filter</button></form></section>';
 echo '<section class="panel scroll"><h2>Customer delivery assessments</h2><table class="dr-table"><thead><tr><th>Order / customer</th><th>Required</th><th>Promised</th><th>Forecast</th><th>Required assessment</th><th>Promised assessment</th><th>Overall</th></tr></thead><tbody>'; $shown=0;
 foreach($rows as $item){extract($item);if($filter==='action'&&$status==='On track'||!in_array($filter,['all','action'],true)&&$status!==$filter)continue;$shown++;$label=iv_order_reference($u,$r);echo '<tr><td>'.$label.'<br>'.e($r['customer_name']).'<br><small>'.e(ucfirst($r['status']).' · '.$r['fulfilment']).'</small></td><td>'.e(cgs_display_date($r['required_date'])?:'—').'</td><td>'.e(cgs_display_date($r['promised_date'])?:'—').'</td><td>'.e(sd_format($w)).($failed?'<br>Assessment unavailable; see log.':'').'</td><td>'.sd_risk_html(sd_risk($w,$r['required_date'])).'</td><td>'.sd_risk_html(sd_risk($w,$r['promised_date'])).'</td><td>'.sd_risk_html($status).'</td></tr>';
 if($deps){echo '<tr><td colspan="7"><details><summary>Supplier supply dependencies ('.count($deps).')</summary><table class="dr-table df-supply"><thead><tr><th>Purchase order</th><th>SKU</th><th>Expected arrival</th><th>Outstanding qty</th><th>Forecast qty</th><th>Assessment</th></tr></thead><tbody>';foreach($deps as $d){$ref=e(po_code($d['id']));if(allowed($u,['operations']))$ref='<a href="'.e(cgs_source_link(po_link(['id'=>$d['id']]))).'">'.$ref.'</a>';echo '<tr><td>'.$ref.'</td><td>'.e($d['sku']).'</td><td>'.e(cgs_display_date($d['date'])?:'To be confirmed').'</td><td>'.number_format($d['outstanding']).'</td><td>'.($d['possible']?'—':number_format($d['used'])).'</td><td>'.e($d['possible']?'Possible dependency · '.$d['state']:$d['state']).'</td></tr>';}echo '</tbody></table></details></td></tr>';}}
 if(!$shown)echo '<tr><td colspan="7">No orders match this filter.</td></tr>';echo '</tbody></table></section>';
 echo '<section class="panel scroll"><h2>Supplier arrival exceptions</h2><p>All issued purchase orders with overdue or missing arrival dates, including warehouse replenishment. Possible customer dependencies are not allocations.</p><table class="dr-table"><thead><tr><th>Purchase order</th><th>Supplier</th><th>Expected arrival</th><th>Assessment</th><th>Potentially affected orders</th></tr></thead><tbody>';$n=0;
 foreach($p->query("SELECT p.id,p.expected_date,s.name supplier_name FROM cgs_purchase_orders p JOIN cgs_suppliers s ON s.id=p.supplier_id WHERE p.status='issued' ORDER BY p.expected_date IS NULL,p.expected_date,p.id") as $po){$state=dr_po_state($po['expected_date'],$today);if($state==='Expected')continue;$n++;$ref=e(po_code((int)$po['id']));if(allowed($u,['operations']))$ref='<a href="'.e(cgs_source_link(po_link(['id'=>$po['id']]))).'">'.$ref.'</a>';$affected=[];foreach($rows as $row)foreach($row['deps'] as $dep)if($dep['id']===(int)$po['id']){$affected[$row['r']['id']]=iv_order_reference($u,$row['r']);}echo '<tr><td>'.$ref.'</td><td>'.e($po['supplier_name']).'</td><td>'.e(cgs_display_date($po['expected_date'])?:'To be confirmed').'</td><td><strong class="iv-status iv-status--warning">'.e($state).'</strong></td><td>'.($affected?implode(' · ',$affected):'None identified').'</td></tr>';}
 if(!$n)echo '<tr><td colspan="5">No supplier arrival exceptions.</td></tr>';echo '</tbody></table></section>';
}
