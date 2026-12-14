<?php
declare(strict_types=1);
require_once __DIR__.'/display_date.php';
require_once __DIR__.'/assisted_offer_stock.php';
function ia_validate(string $status,bool $active,?array $level,int $demand,int $other,int $new):void {
 if($status!=='confirmed')throw new InvalidArgumentException('Only confirmed orders can reserve stock.');
 if($new<0||$new>$demand)throw new InvalidArgumentException('Allocation cannot exceed order demand.');
 if($new===0)return;
 if(!$active||!$level||$level['supply_mode']!=='warehouse')throw new InvalidArgumentException('Only active warehouse SKUs can be allocated.');
 if($new+$other>(int)$level['on_hand'])throw new InvalidArgumentException('Insufficient unreserved physical stock.');
}
function ia_rows(PDO $p,int $id,bool $lock=false):array {
 // Callers performing writes hold the same SKU lock before reading either ledger.
 $rows=cw_rows($p,'SELECT order_id,quantity FROM cgs_stock_allocations WHERE variant_id=? ORDER BY order_id'.($lock?' FOR UPDATE':''),[$id]);
 foreach(ia_offer_rows($p,$id,$lock) as $offer)$rows[]=['order_id'=>null,'quantity'=>(int)$offer['quantity'],'offer_key'=>$offer['draft_key']];
 return $rows;
}
function ia_total(array $rows):int{return array_sum(array_map(fn($r)=>(int)$r['quantity'],$rows));}
function ia_event(PDO $p,int $order,int $sku,int $old,int $new,?int $actor,string $reason):void {
 $p->prepare('INSERT INTO cgs_stock_allocation_events(order_id,variant_id,previous_qty,new_qty,actor_id,reason) VALUES (?,?,?,?,?,?)')->execute([$order,$sku,$old,$new,$actor,$reason]);
}
function ia_post(array $u):never {
 if(!allowed($u,['operations'])){http_response_code(403);exit('Access denied.');}$p=db();$id=0;
 try{$id=iv_integer($_POST['variant_id']??null,1);$order=iv_integer($_POST['order_id']??null,1);$new=iv_integer($_POST['quantity']??null);$expected=iv_integer($_POST['previous_qty']??null);$reason=cu_text($_POST,'reason',500);
 $p->beginTransaction();$r=sq_one($p,'SELECT * FROM cgs_sales_orders WHERE id=? FOR UPDATE',[$order]);if(!$r||!empty($r['dispatched_at']))throw new InvalidArgumentException('Order not open for allocation.');
 $v=sq_one($p,'SELECT id,active FROM cgs_variants WHERE id=? FOR UPDATE',[$id]);if(!$v)throw new InvalidArgumentException('SKU not found.');$level=sq_one($p,'SELECT * FROM cgs_stock_levels WHERE variant_id=? FOR UPDATE',[$id]);
 $s=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);$d=ds_demand($p,$order,oa_offer($s)['lines']);$demand=$d['qty'][$id]??0;$rows=ia_rows($p,$id,true);$old=0;foreach($rows as $row)if((int)$row['order_id']===$order)$old=(int)$row['quantity'];
 if($expected!==$old)throw new InvalidArgumentException('Allocation changed. Reload and review.');if($old===$new)throw new InvalidArgumentException('No allocation change.');
 ia_validate($r['status'],(bool)$v['active'],$level,$demand,ia_total($rows)-$old,$new);
 if($new===0)$p->prepare('DELETE FROM cgs_stock_allocations WHERE order_id=? AND variant_id=?')->execute([$order,$id]);
 elseif($old)$p->prepare('UPDATE cgs_stock_allocations SET quantity=?,updated_by=? WHERE order_id=? AND variant_id=?')->execute([$new,$u['id'],$order,$id]);
 else $p->prepare('INSERT INTO cgs_stock_allocations(order_id,variant_id,quantity,updated_by) VALUES (?,?,?,?)')->execute([$order,$id,$new,$u['id']]);
 ia_event($p,$order,$id,$old,$new,(int)$u['id'],$reason);$p->commit();$_SESSION['iv_notice']='Allocation saved. Physical stock unchanged.';
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!($ex instanceof InvalidArgumentException))error_log((string)$ex);$_SESSION['iv_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Allocation failed. No changes committed.';}
 header('Location: '.cgs_keep_source(iv_link($id?['sku'=>$id]:[])));exit;
}
// Caller holds the order lock; all allocation writers lock order then SKU.
function ia_cancel(PDO $p,int $order,int $actor):int {
 $rows=cw_rows($p,'SELECT variant_id,quantity FROM cgs_stock_allocations WHERE order_id=? ORDER BY variant_id',[$order]);$released=0;
 foreach($rows as $r){$id=(int)$r['variant_id'];sq_one($p,'SELECT id FROM cgs_variants WHERE id=? FOR UPDATE',[$id]);$qty=(int)$r['quantity'];ia_event($p,$order,$id,$qty,0,$actor,'Order cancelled');$p->prepare('DELETE FROM cgs_stock_allocations WHERE order_id=? AND variant_id=?')->execute([$order,$id]);$released+=$qty;}return $released;
}
function ia_panel(PDO $p,array $u,array $v,array $orders):void {
 $id=(int)$v['id'];$rows=ia_rows($p,$id);$map=[];$offers=0;foreach($rows as $r){if($r['order_id']===null)$offers+=(int)$r['quantity'];else $map[(int)$r['order_id']]=(int)$r['quantity'];}$reserved=ia_total($rows);$free=max(0,(int)($v['on_hand']??0)-$reserved);
 ?><section class="panel scroll"><h2>Stock allocation</h2><p>Confirmed order allocations: <strong><?=$reserved-$offers?></strong> · Active offer reservations: <strong><?=$offers?></strong> · Unreserved physical stock: <strong><?=$free?></strong>. Allocation does not deduct stock or authorise dispatch.</p><table class="ia-numbers"><thead><tr><th>Confirmed order</th><th>Required date</th><th>Demand</th><th>Reserved</th><th>Unallocated</th><?php if(allowed($u,['operations'])):?><th>Change allocation</th><?php endif;?></tr></thead><tbody><?php foreach($orders as $o):if($o['status']!=='confirmed')continue;$old=$map[$o['id']]??0;?><tr><td><?=iv_order_reference($u,$o)?></td><td><?=e(cgs_display_date($o['date']??'Not set'))?></td><td><?=$o['qty']?></td><td><?=$old?></td><td><?=max(0,$o['qty']-$old)?></td><?php if(allowed($u,['operations'])):?><td><?php if($old||($v['active']&&$v['supply_mode']==='warehouse')):?><form method="post" action="<?=e(iv_link())?>"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="ia_save"><input type="hidden" name="variant_id" value="<?=$id?>"><input type="hidden" name="order_id" value="<?=$o['id']?>"><input type="hidden" name="previous_qty" value="<?=$old?>"><label>New reserved quantity<input type="number" name="quantity" min="0" max="<?=min($o['qty'],$free+$old)?>" value="<?=$old?>" required></label><label>Additional notes (optional)<input name="reason" maxlength="500"></label><button>Save allocation</button></form><?php else:?>Not eligible for warehouse allocation<?php endif;?></td><?php endif;?></tr><?php endforeach;?></tbody></table><p>Set quantity to zero to release a reservation. Orders are shown by required date; online purchases reserve automatically; Operations can adjust confirmed-order allocations. Offer reservations must be withdrawn or amended through Sales.</p></section><?php
 if(allowed($u,['operations','delivery'])):?><section class="panel scroll"><h2>Allocation history</h2><table><thead><tr><th>Date</th><th>Order</th><th>Previous</th><th>New</th><th>Actor</th><th>Reason</th></tr></thead><tbody><?php foreach(cw_rows($p,"SELECT ev.*,COALESCE(u.name,'System – Online purchase') name FROM cgs_stock_allocation_events ev LEFT JOIN users u ON u.id=ev.actor_id WHERE variant_id=? ORDER BY ev.id DESC LIMIT 100",[$id]) as $ev):?><tr><td><?=e(cgs_display_date($ev['created_at']))?></td><td><?=e(so_code((int)$ev['order_id']))?></td><td><?=e($ev['previous_qty'])?></td><td><?=e($ev['new_qty'])?></td><td><?=e($ev['name'])?></td><td><?=e($ev['reason'])?></td></tr><?php endforeach;?></tbody></table></section><?php endif;
}

// Automatic allocation at system or staff confirmation of an online order. Caller owns
// the order lock and transaction; follow the existing order -> SKU lock order.
function ia_online_target(int $demand,bool $active,?array $level,int $other):int {
 if($demand<0||$other<0)throw new InvalidArgumentException('Invalid stock demand or reservation.');
 if(!$active||!$level||$level['supply_mode']!=='warehouse')return 0;
 return min($demand,max(0,(int)$level['on_hand']-$other));
}
function ia_confirm_online(PDO $p,array $r,?int $actor):array {
 if(!in_array($r['sales_source']??'',['online','direct'],true)||(($r['sales_source']??'')==='direct'&&$actor===null)||$r['status']!=='confirmed'||!$p->inTransaction()||($actor!==null&&$actor<1))throw new InvalidArgumentException('Online confirmation transaction required.');
 $s=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);
 $d=iv_demand(oa_offer($s)['lines']);
 foreach($d['review'] as $review)if(str_starts_with($review['reason'],'Cannot determine'))throw new InvalidArgumentException('Resolve incomplete stock demand before confirmation.');
 $result=[];
 foreach($d['qty'] as $id=>$needed){
  $v=sq_one($p,'SELECT id,active FROM cgs_variants WHERE id=? FOR UPDATE',[$id]);
  if(!$v){$result[]=['sku'=>$id,'needed'=>$needed,'reserved'=>0,'unallocated'=>$needed];continue;}
  $level=sq_one($p,'SELECT * FROM cgs_stock_levels WHERE variant_id=? FOR UPDATE',[$id]);
  $rows=ia_rows($p,(int)$id,true);$old=0;
  foreach($rows as $row)if((int)$row['order_id']===(int)$r['id'])$old=(int)$row['quantity'];
  $other=ia_total($rows)-$old;
  if($old!==0)throw new InvalidArgumentException('Unexpected existing reservation on recorded order. Review before confirming.');
  $new=ia_online_target($needed,!empty($v['active']),$level,$other);
  if($new>0){
   ia_validate('confirmed',!empty($v['active']),$level,$needed,$other,$new);
   $p->prepare('INSERT INTO cgs_stock_allocations(order_id,variant_id,quantity,updated_by) VALUES (?,?,?,?)')->execute([$r['id'],$id,$new,$actor]);
   ia_event($p,(int)$r['id'],(int)$id,0,$new,$actor,'Automatic reservation on '.$r['sales_source'].' order confirmation');
  }
  $result[]=['sku'=>$id,'needed'=>$needed,'reserved'=>$new,'unallocated'=>$needed-$new];
 }
 return $result;
}
