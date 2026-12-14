<?php
declare(strict_types=1);
require_once __DIR__.'/display_date.php';
require_once __DIR__.'/goods_receipt.php';
require_once __DIR__.'/dispatch.php';
function iv_integer(mixed $value,int $min=0):int {
 if(!is_int($value)&&!is_string($value))throw new InvalidArgumentException('Enter a whole number.');
 if(!preg_match('/^[0-9]{1,10}(?:\.0+)?$/D',(string)$value)||(float)$value>2147483647||(float)$value<$min)throw new InvalidArgumentException('Enter a valid whole number.');
 return (int)$value;
}
function iv_demand(array $lines):array {
 $qty=[];$review=[];
 foreach($lines as $l){$kind=$l['kind']??'';if(in_array($kind,['heading','comment'],true))continue;
  if($kind==='service'&&($l['reference']??'')==='FREIGHT'&&trim((string)($l['requirements']??''))===''){
   $snap=$l['catalogue_snapshot']??[];if(is_string($snap))$snap=json_decode($snap,true);if(($snap['classification']??'')==='extra')continue;
  }
  if($kind==='service'||$kind==='custom'){$review[]=['description'=>$l['description']??$kind,'reason'=>$kind==='custom'?'Custom item: assess purchasing / production manually.':'Service or charge: review any production requirements.'];continue;}
  try{$n=iv_integer($l['quantity']??null,1);$parts=[];
   if($kind==='sku'){$parts[]=['variant_id'=>$l['catalogue_id']??null,'quantity'=>1];}
   elseif($kind==='bundle'){$snap=$l['catalogue_snapshot']??null;if(is_string($snap))$snap=json_decode($snap,true,512,JSON_THROW_ON_ERROR);$parts=$snap['parts']??[];if(!is_array($parts)||!$parts)throw new InvalidArgumentException('Missing bundle components.');}
   else throw new InvalidArgumentException('Unknown line kind.');
   $local=[];foreach($parts as $part){$id=iv_integer($part['variant_id']??null,1);$units=iv_integer($part['quantity']??null,1);$local[$id]=($local[$id]??0)+$units*$n;}
   foreach($local as $id=>$amount)$qty[$id]=($qty[$id]??0)+$amount;
   if(trim((string)($l['requirements']??''))!=='')$review[]=['description'=>$l['description']??$kind,'reason'=>'Special requirements: review before fulfilment.'];
  }catch(InvalidArgumentException|JsonException $ex){$review[]=['description'=>$l['description']??$kind,'reason'=>'Cannot determine stock demand: '.$ex->getMessage()];}
 }ksort($qty);return ['qty'=>$qty,'review'=>$review];
}
/** Read order quantities and accepted receipts in one SQL snapshot. */
function iv_outstanding_orders(PDO $p):array {
 $orders=[];$sql="SELECT o.id,o.expected_date,o.`lines`,g.variant_id,g.qty FROM cgs_purchase_orders o LEFT JOIN (SELECT h.purchase_order_id,l.variant_id,SUM(l.accepted_qty) qty FROM cgs_goods_receipts h JOIN cgs_goods_receipt_lines l ON l.receipt_id=h.id GROUP BY h.purchase_order_id,l.variant_id) g ON g.purchase_order_id=o.id WHERE o.status='issued' ORDER BY o.expected_date IS NULL,o.expected_date,o.id";
 foreach($p->query($sql) as $r){$id=(int)$r['id'];if(!isset($orders[$id]))$orders[$id]=['id'=>$id,'expected_date'=>$r['expected_date'],'lines'=>json_decode($r['lines'],true,512,JSON_THROW_ON_ERROR),'received'=>[]];if($r['variant_id']!==null)$orders[$id]['received'][(int)$r['variant_id']]=(int)$r['qty'];}
 foreach($orders as &$r){$r['lines']=gr_remaining($r['lines'],$r['received']);unset($r['received']);}unset($r);return $orders;
}
function iv_incoming(PDO $p):array {
 $totals=[];foreach(iv_outstanding_orders($p) as $r)foreach($r['lines'] as $l){$id=iv_integer($l['variant_id'],1);$totals[$id]=($totals[$id]??0)+iv_integer($l['quantity'],1);}return $totals;
}
function iv_incoming_details(PDO $p,int $variant):array {
 $out=[];foreach(iv_outstanding_orders($p) as $r){$qty=0;foreach($r['lines'] as $l)if(iv_integer($l['variant_id'],1)===$variant)$qty+=iv_integer($l['quantity'],1);if($qty>0)$out[]=['id'=>$r['id'],'expected_date'=>$r['expected_date'],'quantity'=>$qty];}return $out;
}
function iv_availability(?array $level,int $confirmed,int $recorded,int $incoming=0):array {
 $a=iv_availability_gross($level,$confirmed,$recorded);if(!$level||!in_array($level['supply_mode'],['warehouse','supplier'],true)||$incoming<=0)return $a;
 $gross=$a['required'];$a['required']=max(0,$gross-$incoming);$a['potential']=max(0,$a['potential']-max(0,$incoming-$gross));$a['incoming']=$incoming;
 if($a['required']>0){$a['status'].=' (incoming '.$incoming.')';}elseif($gross>0){$a['severity']='warning';$a['status']='Awaiting stock — '.min($gross,$incoming).' units';}elseif($recorded>0&&$a['potential']===0){$a['severity']='ok';$a['status']='Incoming stock covers potential demand';}return $a;
}
function iv_availability_gross(?array $level,int $confirmed,int $recorded):array {
 $a=['available'=>null,'shortage'=>null,'required'=>null,'potential'=>null,'severity'=>'ok','status'=>'Not configured'];
 if(!$level){$a['severity']=$confirmed?'urgent':($recorded?'warning':'ok');$a['status']=$confirmed?'Inventory configuration required':($recorded?'Potential demand — configure SKU':'Not configured');return $a;}
 $mode=$level['supply_mode'];
 if($mode!=='warehouse'){
  $a['required']=$confirmed;$a['potential']=$recorded;$a['severity']=$confirmed?($mode==='supplier'?'urgent':'warning'):($recorded?'warning':'ok');
  $a['status']=$confirmed?($mode==='supplier'?'Supplier order required':'Custom production required'):($recorded?($mode==='supplier'?'Potential supplier demand':'Potential production demand'):'No open demand');return $a;
 }
 $count=(int)$level['on_hand'];$required=max(0,$confirmed-$count);$shortage=max(0,$confirmed+$recorded-$count);$potential=$shortage-$required;
 return ['available'=>max(0,$count-$confirmed-$recorded),'shortage'=>$shortage,'required'=>$required,'potential'=>$potential,'severity'=>$required?'urgent':($potential?'warning':'ok'),'status'=>$required?'Order required':($potential?'Potential backorder':'Stock covers open demand')];
}
function iv_status(array $a):string {
 $severity=['urgent'=>'urgent','warning'=>'warning','ok'=>'ok'][$a['severity']];
 return '<strong class="iv-status iv-status--'.$severity.'">'.e($a['status']).($a['required']>0?' — '.e($a['required']).' units':'').'</strong>';
}
function iv_open_demand(PDO $p):array {
 $totals=[];$incomplete=0;$orders=[];$reviews=[];
 $st=$p->query("SELECT id,status,required_date,order_snapshot FROM cgs_sales_orders WHERE dispatched_at IS NULL AND status IN ('recorded','confirmed') ORDER BY required_date IS NULL,required_date,id");
 while($r=$st->fetch(PDO::FETCH_ASSOC)){
  $o=['id'=>(int)$r['id'],'status'=>$r['status'],'date'=>$r['required_date']];
  try{$s=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);if(!isset(oa_offer($s)['lines'])||!is_array(oa_offer($s)['lines']))throw new InvalidArgumentException('Missing lines');$d=ds_demand($p,(int)$r['id'],oa_offer($s)['lines']);foreach($d['qty'] as $id=>$n){$totals[$id][$r['status']]=($totals[$id][$r['status']]??0)+$n;$orders[$id][]=$o+['qty'=>$n];}foreach($d['review'] as $v){$reviews[]=$o+$v;}foreach($d['review'] as $v)if(str_starts_with($v['reason'],'Cannot determine')){$incomplete++;break;}}
  catch(JsonException|InvalidArgumentException $ex){$incomplete++;$reviews[]=$o+['description'=>'Order snapshot','reason'=>'Cannot determine stock demand. Review order.'];}
 }
 return ['totals'=>$totals,'incomplete'=>$incomplete,'orders'=>$orders,'reviews'=>$reviews];
}
// Internal return navigation. Only known workspace routes and scalar filters are accepted.
function cgs_source_query(array $params,int $depth=0):string {
 $page=$params['page']??'';
 if(!is_string($page)||!in_array($page,['inventory','procurement','sales','products','customers','delivery'],true))return '';
 $out=['page'=>$page];
 foreach(['tab','q','p','status','customer','sku','order','view','edit','supplier','new','amend','amend_review','id','qty','custom','ready'] as $key){
  if(isset($params[$key])&&is_scalar($params[$key])&&strlen((string)$params[$key])<=200)$out[$key]=(string)$params[$key];
 }
 if($depth<2&&isset($params['source'])&&is_string($params['source'])&&strlen($params['source'])<=2500){parse_str($params['source'],$parent);$prior=cgs_source_query($parent,$depth+1);if($prior!=='')$out['source']=$prior;}
 return http_build_query($out,'','&',PHP_QUERY_RFC3986);
}
function cgs_source_link(string $target):string {
 $source=cgs_source_query($_GET);return $source===''?$target:$target.'&source='.rawurlencode($source);
}
function cgs_source_value():string {
 $raw=$_GET['source']??null;
 // Preserve the originating screen on same-record POST/redirect operations.
 if($raw===null&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
  global $config;$ref=parse_url($_SERVER['HTTP_REFERER']??'');
  if(is_array($ref)&&($ref['path']??'')===$config['base_url'].'/index.php'){parse_str($ref['query']??'',$q);$raw=$q['source']??null;}
 }
 if(!is_string($raw)||strlen($raw)>2500)return '';parse_str($raw,$params);return cgs_source_query($params);
}
function cgs_keep_source(string $target):string {
 $source=cgs_source_value();return $source===''?$target:$target.'&source='.rawurlencode($source);
}
function cgs_source_button(array $user,array $modules):void {
 $source=cgs_source_value();if($source==='')return;parse_str($source,$params);$page=$params['page'];
 if(!isset($modules[$page])||!allowed($user,$modules[$page][1]))return;
 global $config;echo '<div class="iv-nav cgs-source-nav"><a class="iv-nav-button" href="'.e($config['base_url'].'/index.php?'.$source).'">&larr; Back to source · '.e($modules[$page][0]).'</a></div>';
}
function iv_order_reference(array $u,array $o):string {
 $label=e(so_code((int)$o['id']));return allowed($u,['sales'])?'<a href="'.e(cgs_source_link(sq_link(['order'=>$o['id']]))).'">'.$label.'</a>':$label;
}
function iv_alerts(PDO $p,array $u,array $d):void {
 $incoming=iv_incoming($p);$items=[];$counts=['urgent'=>0,'warning'=>0];
 foreach($d['totals'] as $id=>$t){$v=sq_one($p,'SELECT v.id,v.sku,v.active,v.name,p.name product_name,s.supply_mode,s.on_hand FROM cgs_variants v JOIN cgs_products p ON p.id=v.product_id LEFT JOIN cgs_stock_levels s ON s.variant_id=v.id WHERE v.id=?',[$id]);$c=$t['confirmed']??0;$r=$t['recorded']??0;$a=iv_availability(ia_planning_stock($p,(int)$id,!empty($v['supply_mode'])?$v:null),$c,$r,$incoming[$id]??0);
  if(empty($v['active'])){$a['severity']=$c?'urgent':'warning';$a['status']='Inactive or missing SKU — review required';}
  if($a['severity']==='ok')continue;$counts[$a['severity']]++;$items[]=['id'=>$id,'v'=>$v,'c'=>$c,'r'=>$r,'a'=>$a];
 }
 usort($items,fn($x,$y)=>($x['a']['severity']==='urgent'?0:1)<=>($y['a']['severity']==='urgent'?0:1) ?: $x['id']<=>$y['id']);
 ?> <section class="panel"><h2>Inventory alerts</h2><p>Active offer holds are unavailable to other sales until expiry. Required quantities for actual orders deduct issued incoming stock; offer backorders are not purchase demand. Select a SKU to manage reservations.</p><div class="cu-grid"><p><strong class="iv-status iv-status--urgent">Urgent SKU alerts: <?=$counts['urgent']?></strong></p><p><strong class="iv-status iv-status--warning">Other supply alerts: <?=$counts['warning']?></strong></p></div><div class="scroll"><table class="iv-alert-numbers"><thead><tr><th>SKU / product</th><th>On hand</th><th>Confirmed</th><th>Recorded</th><th>Reserved</th><th>Required now</th><th>Additional potential</th><th>Action / affected orders</th></tr></thead><tbody><?php foreach($items as $item):$v=$item['v'];$a=$item['a'];?><tr><td><a href="<?=e(cgs_source_link(iv_link(['sku'=>$item['id']])))?>"><?=e($v['sku']??('Missing SKU '.$item['id']))?></a><br><?=e(($v['product_name']??'').' — '.($v['name']??''))?></td><td><?=e($v['on_hand']??'—')?></td><td><?=$item['c']?></td><td><?=$item['r']?></td><td><?=ia_total(ia_rows($p,$item['id']))?></td><td><?=e($a['required']??'—')?></td><td><?=e($a['potential']??'—')?></td><td><?=iv_status($a)?><details><summary>Affected orders (<?=count($d['orders'][$item['id']])?>)</summary><?php foreach($d['orders'][$item['id']] as $o):?><div><?=iv_order_reference($u,$o)?> · <?=e(ucfirst($o['status']))?> · <?=$o['qty']?> units · Required <?=e(cgs_display_date($o['date']??'Not set'))?></div><?php endforeach;?></details></td></tr><?php endforeach;if(!$items):?><tr><td colspan="8">No SKU supply alerts.</td></tr><?php endif;?></tbody></table></div></section>
 <?php if($d['reviews']):?><section class="panel scroll"><h2>Manual order review</h2><p>Review custom work, service requirements and unresolved demand. These are review tasks, not automatically calculated purchase quantities.</p><table><thead><tr><th>Order</th><th>Status</th><th>Item</th><th>Action</th></tr></thead><tbody><?php foreach($d['reviews'] as $o):?><tr><td><?=iv_order_reference($u,$o)?></td><td><?=e(ucfirst($o['status']))?></td><td><?=e($o['description'])?></td><td><?=e($o['reason'])?></td></tr><?php endforeach;?></tbody></table></section><?php endif;
}
function iv_link(array $params=[]):string{return url('inventory').($params?'&'.http_build_query($params):'');}
function iv_post(array $u):never {
 if(!allowed($u,['operations'])){http_response_code(403);exit('Access denied.');}$p=db();$id=0;
 try{$id=iv_integer($_POST['variant_id']??null,1);$version=iv_integer($_POST['row_version']??null);$count=iv_integer($_POST['on_hand']??null);$mode=$_POST['supply_mode']??null;if(!in_array($mode,['warehouse','supplier','custom'],true))throw new InvalidArgumentException('Select a supply mode.');if($mode!=='warehouse'&&$count!==0)throw new InvalidArgumentException('Non-warehouse items must have zero stock.');$allow=$_POST['allow_backorders']??null;if(!in_array($allow,['0','1'],true))throw new InvalidArgumentException('Select a backorder policy.');$allow=(int)$allow;$reason=cu_text($_POST,'reason',500);$p->beginTransaction();if(!sq_one($p,'SELECT id FROM cgs_variants WHERE id=? FOR UPDATE',[$id]))throw new InvalidArgumentException('SKU not found.');$old=sq_one($p,'SELECT * FROM cgs_stock_levels WHERE variant_id=? FOR UPDATE',[$id]);if((int)($old['row_version']??0)!==$version)throw new InvalidArgumentException('Stock changed. Reload and review before saving.');
  $reserved=ia_total(ia_rows($p,$id,true));if($count<$reserved||($reserved&&$mode!=='warehouse'))throw new InvalidArgumentException('Release or reassign reservations before reducing stock below reserved quantity or changing supply mode.');
 if($old&&$count===(int)$old['on_hand']&&$mode===$old['supply_mode']&&$allow===(int)$old['allow_backorders'])throw new InvalidArgumentException('No stock changes to save.');
 if($old)$p->prepare('UPDATE cgs_stock_levels SET supply_mode=?,on_hand=?,allow_backorders=?,updated_by=?,row_version=row_version+1 WHERE variant_id=?')->execute([$mode,$count,$allow,$u['id'],$id]);else $p->prepare('INSERT INTO cgs_stock_levels(variant_id,supply_mode,on_hand,allow_backorders,updated_by) VALUES (?,?,?,?,?)')->execute([$id,$mode,$count,$allow,$u['id']]);
 if($old&&(int)$old['allow_backorders']!==$allow){$prefix='Online backorders: '.($old['allow_backorders']?'Yes':'No').' → '.($allow?'Yes':'No').'. ';if(preg_match_all('/./us',$prefix.$reason)>500)throw new InvalidArgumentException('Shorten the notes to allow the policy change to be recorded.');$reason=$prefix.$reason;}$p->prepare('INSERT INTO cgs_stock_events(variant_id,actor_id,previous_count,new_count,previous_mode,new_mode,reason) VALUES (?,?,?,?,?,?,?)')->execute([$id,$u['id'],$old['on_hand']??null,$count,$old['supply_mode']??null,$mode,$reason]);$p->commit();$_SESSION['iv_notice']='Stock count, supply mode and online backorder policy saved.';
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!($ex instanceof InvalidArgumentException))error_log((string)$ex);$_SESSION['iv_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Stock update failed. No changes committed.';}
 header('Location: '.cgs_keep_source(iv_link($id?['sku'=>$id]:[])));exit;
}
function iv_render(array $u):void {
 $p=db();foreach(['iv_notice'=>'notice','iv_error'=>'error'] as $key=>$class){if(isset($_SESSION[$key])){echo '<p class="'.$class.'">'.e($_SESSION[$key]).'</p>';unset($_SESSION[$key]);}}
 $d=iv_open_demand($p);$incoming=iv_incoming($p);$totals=$d['totals'];if($d['incomplete'])echo '<p class="error">Some open orders have unresolved stock demand. Figures may be incomplete.</p>';
 $stockTab=isset($_GET['sku'])||($_GET['tab']??'')==='stock';
 echo '<div class="iv-nav" role="navigation" aria-label="Inventory workspace"><a class="iv-nav-button'.(!$stockTab?' is-active':'').'"'.(!$stockTab?' aria-current="page"':'').' href="'.e(iv_link()).'">Inventory alerts</a><a class="iv-nav-button'.($stockTab?' is-active':'').'"'.($stockTab?' aria-current="page"':'').' href="'.e(iv_link(['tab'=>'stock'])).'">Stock register</a></div>';
 if(!isset($_GET['sku'])&&($_GET['tab']??'')!=='stock'){iv_alerts($p,$u,$d);return;}
 if(isset($_GET['sku'])){$id=iv_integer($_GET['sku'],1);$r=sq_one($p,'SELECT v.id,v.sku,v.name,v.active,p.name product_name,s.supply_mode,s.on_hand,s.row_version,s.allow_backorders FROM cgs_variants v JOIN cgs_products p ON p.id=v.product_id LEFT JOIN cgs_stock_levels s ON s.variant_id=v.id WHERE v.id=?',[$id]);if(!$r){echo '<p>SKU not found.</p>';return;}$counts=$totals[$id]??[];$a=iv_availability(ia_planning_stock($p,(int)$r['id'],$r['supply_mode']?$r:null),$counts['confirmed']??0,$counts['recorded']??0,$incoming[$id]??0);if(!$r['active']&&array_sum($counts)>0){$a['severity']=!empty($counts['confirmed'])?'urgent':'warning';$a['status']='Inactive SKU — review required';}?>
 <div class="iv-nav"><a class="iv-nav-button" href="<?=e(iv_link(['tab'=>'stock']))?>">Return to stock register</a><?php if(allowed($u,['operations'])):?><a class="iv-nav-button" href="<?=e(cgs_source_link(url('procurement').'&tab=controls&sku='.$id))?>">Purchasing controls</a> <a class="iv-nav-button" href="<?=e(cgs_source_link(url('procurement').'&tab=forecast&sku='.$id))?>">Delivery forecast</a><?php endif;?></div><section class="panel"><h2><?=e($r['sku'].' · '.$r['product_name'].' — '.$r['name'])?></h2><p><strong>SKU status: <?=$r['active']?'Active':'Inactive'?></strong><?php if(allowed($u,['operations'])):?> · <a href="<?=e(cat_link('variants',$id))?>">Edit SKU and online store status</a><?php endif;?></p><p>Physical stock: <?=e($r['on_hand']??'Not counted')?> · Confirmed demand: <?=e($counts['confirmed']??0)?> · Recorded demand: <?=e($counts['recorded']??0)?> · <?=iv_status($a)?></p><?php if(allowed($u,['operations'])):?><form method="post" action="<?=e(iv_link())?>"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="iv_save"><input type="hidden" name="variant_id" value="<?=$id?>"><input type="hidden" name="row_version" value="<?=e($r['row_version']??0)?>"><div class="cu-grid"><label>Supply mode<select name="supply_mode" required><option value="">Select mode</option><?php foreach(['warehouse'=>'Warehouse stock','supplier'=>'Order from supplier','custom'=>'Custom production'] as $k=>$v):?><option value="<?=$k?>" <?=$r['supply_mode']===$k?'selected':''?>><?=e($v)?></option><?php endforeach;?></select></label><label>Allow online backorders<select name="allow_backorders"><option value="1" <?=((int)($r['allow_backorders']??1)===1?'selected':'')?>>Yes</option><option value="0" <?=((int)($r['allow_backorders']??1)===0?'selected':'')?>>No</option></select><small>Applies to public shop shortages, not staff orders.</small></label><label>Actual physical count<input name="on_hand" type="number" placeholder="0" min="0" max="2147483647" step="1" required value="<?=e($r['on_hand']??'')?>"></label></div><label>Additional notes (optional)<input name="reason" maxlength="500"></label><button>Save stock settings</button></form><?php endif;?></section>
 <section class="panel scroll"><h2>Incoming purchase orders</h2><p>Issued stock only; not available for reservation until receipt.</p><table class="iv-incoming-numbers"><thead><tr><th>Purchase order</th><th>Expected warehouse arrival</th><th>On order</th></tr></thead><tbody><?php $incomingRows=iv_incoming_details($p,$id);foreach($incomingRows as $ir):?><tr><td><?php if(allowed($u,['operations'])):?><a href="<?=e(cgs_source_link(url('procurement').'&tab=orders&id='.$ir['id']))?>"><?=e(sprintf('PO-%05d',$ir['id']))?></a><?php else:?><?=e(sprintf('PO-%05d',$ir['id']))?><?php endif;?></td><td><?=e(cgs_display_date($ir['expected_date']??'To be confirmed'))?></td><td><?=$ir['quantity']?></td></tr><?php endforeach;if(!$incomingRows):?><tr><td colspan="3">No issued purchase orders.</td></tr><?php endif;?></tbody></table></section>
 <?php ia_panel($p,$u,$r,$d['orders'][$id]??[]);if(allowed($u,['operations','delivery'])):?><section class="panel scroll"><h2>Stock count history</h2><table class="iv-history-numbers"><thead><tr><th>Date</th><th>Staff</th><th>Previous</th><th>New</th><th>Mode</th><th>Reason</th></tr></thead><tbody><?php foreach(cw_rows($p,'SELECT s.*,u.name FROM cgs_stock_events s JOIN users u ON u.id=s.actor_id WHERE variant_id=? ORDER BY s.id DESC LIMIT 100',[$id]) as $ev):?><tr><td><?=e(cgs_display_date($ev['created_at']))?></td><td><?=e($ev['name'])?></td><td><?=e($ev['previous_count']??'Not counted')?></td><td><?=e($ev['new_count'])?></td><td><?=e($ev['new_mode'])?></td><td><?=e($ev['reason'])?></td></tr><?php endforeach;?></tbody></table></section><?php endif;return;}
 $q=is_string($_GET['q']??null)?substr($_GET['q'],0,200):'';$pg=max(1,min(100000,cu_int($_GET['p']??'1')));$offset=($pg-1)*50;$like='%'.$q.'%';$rows=cw_rows($p,"SELECT v.id,v.sku,v.name,v.active,p.name product_name,s.supply_mode,s.on_hand FROM cgs_variants v JOIN cgs_products p ON p.id=v.product_id LEFT JOIN cgs_stock_levels s ON s.variant_id=v.id WHERE (v.sku LIKE ? OR v.name LIKE ? OR p.name LIKE ?) ORDER BY v.sku,v.id LIMIT 51 OFFSET $offset",[$like,$like,$like]);?>
 <section class="panel"><h2>Stock availability</h2><p>Single NZ warehouse. Counts are physical stock. Reserved includes confirmed allocations and active offers. Offer holds reduce stock available to other orders. Recorded and confirmed orders are open demand; cancelled orders are excluded. Dispatch deducts stock and outstanding demand together. Confirmed shortages require action; recorded shortages are potential demand. Purchase requirements deduct issued incoming stock without deducting reservations twice.</p><form method="get" class="cu-grid sq-register-filters"><input type="hidden" name="page" value="inventory"><input type="hidden" name="tab" value="stock"><label>Search SKU or product<input name="q" value="<?=e($q)?>"></label><button>Search</button></form><div class="scroll"><table class="iv-stock-numbers"><thead><tr><th>SKU / product</th><th>Supply mode</th><th>On hand</th><th>Confirmed demand</th><th>Recorded demand</th><th>Remaining</th><th>Reserved</th><th>Unreserved</th><th>On order</th><th>Required now</th><th>Additional potential</th><th>Assessment</th></tr></thead><tbody><?php foreach(array_slice($rows,0,50) as $r):$t=$totals[$r['id']]??[];$c=$t['confirmed']??0;$n=$t['recorded']??0;$a=iv_availability(ia_planning_stock($p,(int)$r['id'],$r['supply_mode']?$r:null),$c,$n,$incoming[$r['id']]??0);if(!$r['active']&&($c+$n)>0){$a['severity']=$c?'urgent':'warning';$a['status']='Inactive SKU — review required';}?><tr><td><a href="<?=e(cgs_source_link(iv_link(['sku'=>$r['id']])))?>"><?=e($r['sku'])?></a><br><?=e($r['product_name'].' — '.$r['name'])?><?=$r['active']?'':' (inactive)'?></td><td><?=e($r['supply_mode']??'Not configured')?></td><td><?=e($r['on_hand']??'—')?></td><td><?=$c?></td><td><?=$n?></td><td><?=e($a['available']??'—')?></td><?php $reserved=ia_total(ia_rows($p,(int)$r['id']));?><td><?=$reserved?></td><td><?=e($r['on_hand']===null?'—':max(0,(int)$r['on_hand']-$reserved))?></td><td><?php $ordered=$incoming[$r['id']]??0; if($ordered>0):?><a href="<?=e(cgs_source_link(iv_link(['sku'=>$r['id']])))?>" title="View incoming purchase orders"><?=$ordered?></a><?php else:?>0<?php endif;?></td><td><?=e($a['required']??'—')?></td><td><?=e($a['potential']??'—')?></td><td><?=iv_status($a)?></td></tr><?php endforeach;if(!$rows):?><tr><td colspan="12">No matching SKUs.</td></tr><?php endif;?></tbody></table></div><?php if($pg>1):?><a href="<?=e(iv_link(['tab'=>'stock','q'=>$q,'p'=>$pg-1]))?>">Previous</a> <?php endif;if(count($rows)>50):?><a href="<?=e(iv_link(['tab'=>'stock','q'=>$q,'p'=>$pg+1]))?>">Next</a><?php endif;?></section><?php
}
function iv_order_panel(PDO $p,array $r):void {
 if($r['status']==='cancelled'||!empty($r['dispatched_at']))return;$s=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);$d=ds_demand($p,(int)$r['id'],oa_offer($s)['lines']);$all=iv_open_demand($p);$incoming=iv_incoming($p);?>
 <section class="panel scroll"><h2>Stock &amp; supply assessment</h2><p>Outstanding demand from the accepted order, including original bundle components. Active offer holds reduce stock available to actual orders. Required quantities are across all open orders for this SKU, not allocated to this particular order. Reservations are shown separately; no delivery promise is made. <a href="<?=e(iv_link())?>">View inventory alerts</a>.</p><?php if($all['incomplete']):?><p class="error">Some open orders have unresolved stock demand; totals may be incomplete.</p><?php endif;?><table class="iv-order-numbers"><thead><tr><th>SKU</th><th>This order</th><th>Reserved for order</th><th>Unallocated</th><th>On hand</th><th>Confirmed demand</th><th>Recorded demand</th><th>Required now (all orders)</th><th>Additional potential</th><th>Assessment</th></tr></thead><tbody><?php foreach($d['qty'] as $id=>$n):$v=sq_one($p,'SELECT v.sku,v.active,s.supply_mode,s.on_hand FROM cgs_variants v LEFT JOIN cgs_stock_levels s ON s.variant_id=v.id WHERE v.id=?',[$id]);$t=$all['totals'][$id]??[];$c=$t['confirmed']??0;$rec=$t['recorded']??0;$a=iv_availability(ia_planning_stock($p,(int)$id,!empty($v['supply_mode'])?$v:null),$c,$rec,$incoming[$id]??0);if(empty($v['active'])){$a['severity']=$c?'urgent':'warning';$a['status']='Inactive or missing SKU — review required';}?><tr><td><a href="<?=e(cgs_source_link(iv_link(['sku'=>$id])))?>"><?=e($v['sku']??('Missing SKU '.$id))?></a></td><td><?=$n?></td><?php $allocation=sq_one($p,'SELECT quantity FROM cgs_stock_allocations WHERE order_id=? AND variant_id=?',[$r['id'],$id]);$reserved=(int)($allocation['quantity']??0);?><td><?=$reserved?></td><td><?=max(0,$n-$reserved)?></td><td><?=e($v['on_hand']??'—')?></td><td><?=$c?></td><td><?=$rec?></td><td><?=e($a['required']??'—')?></td><td><?=e($a['potential']??'—')?></td><td><?=iv_status($a)?></td></tr><?php endforeach;if(!$d['qty']):?><tr><td colspan="10">No identifiable stock SKU demand.</td></tr><?php endif;?></tbody></table><?php if($d['review']):?><h3>Manual review</h3><ul><?php foreach($d['review'] as $v):?><li><?=e($v['description'].' — '.$v['reason'])?></li><?php endforeach;?></ul><?php endif;?></section><?php
}
