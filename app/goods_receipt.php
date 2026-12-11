<?php
declare(strict_types=1);
function gr_code(int $id):string{return sprintf('GR-%05d',$id);}
function gr_received(PDO $p,int $id):array{
 $s=$p->prepare('SELECT l.variant_id,SUM(l.accepted_qty) qty FROM cgs_goods_receipt_lines l JOIN cgs_goods_receipts h ON h.id=l.receipt_id WHERE h.purchase_order_id=? GROUP BY l.variant_id');$s->execute([$id]);$out=[];foreach($s as $r)$out[(int)$r['variant_id']]=(int)$r['qty'];return $out;
}
function gr_remaining(array $lines,array $received):array{
 $out=[];foreach($lines as $l){$id=(int)$l['variant_id'];$n=(int)$l['quantity']-($received[$id]??0);if($n<0)throw new LogicException('Receipt exceeds purchase quantity.');if($n>0){$l['quantity']=$n;$out[]=$l;}}return $out;
}
function gr_plan(array $lines,array $received,array $input):array{
 $out=[];$known=[];$full=($input['receipt_mode']??'')==='full';
 if(!$full&&($input['receipt_mode']??'')!=='partial')throw new InvalidArgumentException('Select a receipt mode.');
 foreach(['accepted','damaged','missing'] as $k)if(isset($input[$k])&&!is_array($input[$k]))throw new InvalidArgumentException('Invalid receipt quantities.');
 foreach($lines as $l){$id=(int)$l['variant_id'];if(isset($known[$id]))throw new LogicException('Duplicate purchase SKU.');$known[$id]=true;$remaining=(int)$l['quantity']-($received[$id]??0);
  $a=$full?$remaining:iv_integer(($input['accepted'][$id]??'')===''?0:$input['accepted'][$id]);$d=iv_integer(($input['damaged'][$id]??'')===''?0:$input['damaged'][$id]);$m=iv_integer(($input['missing'][$id]??'')===''?0:$input['missing'][$id]);
  if($remaining<0||$a+$d+$m>$remaining||($full&&($d||$m)))throw new InvalidArgumentException('Receipt quantities exceed outstanding units for '.$l['sku'].'. Use partial receipt for discrepancies.');
  if($a||$d||$m)$out[$id]=['line'=>$l,'remaining'=>$remaining,'accepted'=>$a,'damaged'=>$d,'missing'=>$m];
 }
 foreach(['accepted','damaged','missing'] as $k)foreach(($input[$k]??[]) as $id=>$n)if(!isset($known[$id]))throw new InvalidArgumentException('Unknown receipt SKU.');
 if(!$out)throw new InvalidArgumentException('Enter at least one accepted, damaged or missing unit.');ksort($out,SORT_NUMERIC);return $out;
}
/** Called inside the existing PO transaction, supplier and PO row locks. */
function gr_commit(PDO $p,array $u,array $r,array $input):int{
 if(!$p->inTransaction())throw new LogicException('Receipt requires an active transaction.');
 if($r['status']!=='issued')throw new InvalidArgumentException('Only outstanding issued purchase orders can be received.');
 if(($input['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm the physical receipt.');
 $date=po_date($input['receipt_date']??'',true);if($date>date('Y-m-d'))throw new InvalidArgumentException('Receipt date cannot be in the future.');
 $notes=qd_text($input['receipt_notes']??'',2000);$ref=qd_text($input['delivery_reference']??'',120);
 if($ref!==''&&sq_one($p,'SELECT id FROM cgs_goods_receipts WHERE purchase_order_id=? AND supplier_reference=?',[$r['id'],$ref]))throw new InvalidArgumentException('This supplier delivery reference has already been received against this purchase order.');
 $received=gr_received($p,(int)$r['id']);$lines=po_lines($r);$plan=gr_plan($lines,$received,$input);
 $levels=[];foreach($plan as $id=>$v){if(!$v['accepted'])continue;
  if(!sq_one($p,'SELECT id FROM cgs_variants WHERE id=? FOR UPDATE',[$id]))throw new InvalidArgumentException('Receipt SKU not found.');
  $old=sq_one($p,'SELECT * FROM cgs_stock_levels WHERE variant_id=? FOR UPDATE',[$id]);
  if(!$old||$old['supply_mode']!=='warehouse')throw new InvalidArgumentException('Configure '.$v['line']['sku'].' as warehouse stock before accepting goods.');
  if((int)$old['on_hand']+$v['accepted']>2147483647)throw new InvalidArgumentException('Stock count exceeds supported limit.');$levels[$id]=$old;
 }
 $p->prepare('INSERT INTO cgs_goods_receipts(purchase_order_id,receipt_date,supplier_reference,notes,created_by) VALUES (?,?,?,?,?)')->execute([$r['id'],$date,$ref===''?null:$ref,$notes,$u['id']]);$receipt=(int)$p->lastInsertId();
 foreach($plan as $id=>$v){$l=$v['line'];$a=$v['accepted'];$p->prepare('INSERT INTO cgs_goods_receipt_lines(receipt_id,variant_id,ordered_qty,outstanding_before,accepted_qty,damaged_qty,missing_qty,sku,description) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$receipt,$id,$l['quantity'],$v['remaining'],$a,$v['damaged'],$v['missing'],$l['sku'],$l['description']]);
  if(!$a)continue;$old=$levels[$id];$new=(int)$old['on_hand']+$a;
  $p->prepare('UPDATE cgs_stock_levels SET on_hand=?,updated_by=?,row_version=row_version+1 WHERE variant_id=?')->execute([$new,$u['id'],$id]);
  $p->prepare('INSERT INTO cgs_stock_events(variant_id,actor_id,previous_count,new_count,previous_mode,new_mode,reason) VALUES (?,?,?,?,?,?,?)')->execute([$id,$u['id'],$old['on_hand'],$new,'warehouse','warehouse',gr_code($receipt).' / '.po_code((int)$r['id'])]);$received[$id]=($received[$id]??0)+$a;
 }
 $status=gr_remaining($lines,$received)?'issued':'received';$p->prepare('UPDATE cgs_purchase_orders SET status=?,updated_by=?,row_version=row_version+1 WHERE id=?')->execute([$status,$u['id'],$r['id']]);
 audit((int)$u['id'],'goods_receipt',gr_code($receipt).' / '.po_code((int)$r['id']));return $receipt;
}
function gr_status(PDO $p,array $r):string{
 if($r['status']==='received')return 'Fully received';if($r['status']==='issued'&&array_sum(gr_received($p,(int)$r['id']))>0)return 'Partially received';return ucfirst($r['status']);
}
function gr_render(PDO $p,array $r):void{
 $received=gr_received($p,(int)$r['id']);$lines=po_lines($r);$out=gr_remaining($lines,$received);?>
 <section class="panel scroll" id="goods-receipts"><h2>Goods receipts</h2><p>Only accepted goods increase physical stock and reduce incoming quantities. Damaged or missing units remain outstanding for supplier resolution. No customer allocations are made automatically.</p><?php if($r['status']==='cancelled'):?><p>Unreceived quantities on this cancelled order are no longer incoming stock. Accepted receipts remain in stock and history.</p><?php endif;?>
 <table class="po-table"><thead><tr><th>SKU / description</th><th class="po-num">Ordered</th><th class="po-num">Accepted to date</th><th class="po-num"><?=$r['status']==='cancelled'?'Cancelled balance':'Outstanding'?></th></tr></thead><tbody><?php foreach($lines as $l):$n=$received[$l['variant_id']]??0;?><tr><td><?=e($l['sku'].' · '.$l['description'])?></td><td class="po-num"><?=e($l['quantity'])?></td><td class="po-num"><?=e($n)?></td><td class="po-num"><?=e((int)$l['quantity']-$n)?></td></tr><?php endforeach;?></tbody></table>
 <?php if($r['status']==='issued'&&$out):?><form method="post" action="<?=e(po_link(['id'=>$r['id']]))?>"><?php po_hidden($r,'po_receive');?>
 <div class="cu-grid"><label>Receipt date<input type="date" name="receipt_date" required max="<?=e(date('Y-m-d'))?>" value="<?=e(date('Y-m-d'))?>"></label><label>Supplier delivery reference (unique per PO, optional)<input name="delivery_reference" maxlength="120"></label></div>
 <label>Receipt mode<select name="receipt_mode"><option value="partial">Partial / enter quantities below</option><option value="full">Receive all outstanding (no discrepancies)</option></select></label><p>For full receipt, accepted quantities below are ignored. Accepted SKUs must be configured as warehouse stock in Inventory.</p>
 <table class="po-table"><thead><tr><th>SKU</th><th>Outstanding</th><th>Accepted now</th><th>Damaged</th><th>Missing</th></tr></thead><tbody><?php foreach($out as $l):$id=(int)$l['variant_id'];?><tr><td><?=e($l['sku'])?></td><td><?=e($l['quantity'])?></td><?php foreach(['accepted','damaged','missing'] as $k):?><td><input aria-label="<?=e($l['sku'].' '.$k)?>" type="number" min="0" max="<?=e($l['quantity'])?>" step="1" name="<?=$k?>[<?=$id?>]" placeholder="0"></td><?php endforeach;?></tr><?php endforeach;?></tbody></table>
 <label>Receipt notes<textarea name="receipt_notes" maxlength="2000"></textarea></label><label class="po-check"><input type="checkbox" name="confirm" value="1" required> Confirm goods physically checked and quantities correct</label><button>Post goods receipt</button></form><?php endif;?>
 <h3>Receipt history</h3><?php $rows=cw_rows($p,'SELECT h.*,u.name FROM cgs_goods_receipts h JOIN users u ON u.id=h.created_by WHERE h.purchase_order_id=? ORDER BY h.id DESC',[$r['id']]);if(!$rows)echo '<p>No goods receipts recorded.</p>';foreach($rows as $h):?><details><summary><?=e(gr_code((int)$h['id']).' · '.cgs_display_date($h['receipt_date']).' · '.$h['name'])?></summary><p>Supplier reference: <?=e($h['supplier_reference']?:'—')?> · Posted <?=e(cgs_display_date($h['created_at']))?></p><p><?=e($h['notes'])?></p><table class="po-table"><thead><tr><th>SKU</th><th>Outstanding before</th><th>Accepted</th><th>Damaged</th><th>Missing</th></tr></thead><tbody><?php foreach(cw_rows($p,'SELECT * FROM cgs_goods_receipt_lines WHERE receipt_id=? ORDER BY variant_id',[$h['id']]) as $l):?><tr><?php foreach(['sku','outstanding_before','accepted_qty','damaged_qty','missing_qty'] as $k):?><td><?=e($l[$k])?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></details><?php endforeach;?></section><?php
}
