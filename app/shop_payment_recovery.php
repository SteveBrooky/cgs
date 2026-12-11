<?php
declare(strict_types=1);
// Recovery is scoped to the server-owned cart and current authenticated identity.
// Never accept payment keys or order IDs from browser input.
function pr_latest(PDO $p,array $account):?array {
 $s=$p->prepare("SELECT r.*,o.id AS order_id FROM cgs_sales_orders o JOIN cgs_payment_requests r ON r.id=o.payment_id JOIN cgs_payment_checkout_snapshots x ON x.payment_id=r.id WHERE o.customer_id=? AND o.sales_source='online' AND r.status IN ('simulated_authorised','account_authorised') AND JSON_UNQUOTE(JSON_EXTRACT(x.snapshot_json,'$.identity'))=? ORDER BY o.id DESC LIMIT 1");
 $s->execute([(int)$account['customer_id'],co_identity($account)]);$r=$s->fetch(PDO::FETCH_ASSOC);if(!$r)return null;
 $q=cl_snapshot($p,$r);if(!cl_can_review($q,$account)||(int)($q['customer_id']??0)!==(int)$account['customer_id'])throw new RuntimeException('Purchase owner mismatch.');
 return ['quote'=>$q,'payment'=>$r,'id'=>(int)$r['order_id']];
}
function pr_pending(PDO $p,array $row,?array $account):bool {
 if(($row['status']??null)!=='pending'||!in_array($row['method']??null,['harness','account'],true))return false;
 $q=cl_snapshot($p,$row);
 return cl_can_review($q,$account)&&(!$account||(int)($q['customer_id']??0)===(int)$account['customer_id']);
}
function pr_restart(PDO $p,string $key,?int $id,array &$session,?array $account,callable $lookup):void {
 $saved=pc_read($p,$key,$id);$payment=$saved['payment_key']??null;
 if(!$payment||($session['pc_pending_recovery']??null)!==$payment)throw new InvalidArgumentException('There is no interrupted payment to restart.');
 $p->beginTransaction();try{
  $s=$p->prepare('SELECT * FROM cgs_payment_requests WHERE checkout_key=? FOR UPDATE');$s->execute([$payment]);$row=$s->fetch(PDO::FETCH_ASSOC);
  if(!$row||!pr_pending($p,$row,$account))throw new InvalidArgumentException('The payment status has changed. Review your purchase before continuing.');
  $s=$p->prepare("UPDATE cgs_payment_requests SET status='cancelled' WHERE id=? AND status='pending'");$s->execute([$row['id']]);if($s->rowCount()!==1)throw new InvalidArgumentException('Payment status changed.');
  $p->prepare("INSERT INTO cgs_payment_events(payment_id,status) VALUES(?,'cancelled')")->execute([$row['id']]);
  $updated=pc_write($p,$key,$id,$saved['lines'],pc_preview($saved['lines'],$lookup),null);$p->commit();
 }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 pc_reset_checkout($session);unset($session['pc_pending_recovery'],$session['pc_prompt']);$session['cart']=$updated['lines'];pc_mark($session,$key,$updated);
 $session['cart_notice']='Previous unfinished payment cancelled. Review your cart and confirm checkout again.';
}
function pr_render_pending(string $token,string $notice):void {?>
 <div class="placeholder"><h2>Interrupted checkout</h2><p>Your previous payment attempt was not authorised. You can cancel that attempt and continue with your saved cart. Current prices, availability, credit and delivery will be checked again.</p><?php if($notice!==''):?><p role="status"><?=e($notice)?></p><?php endif;?><form method="post" action="<?=e(shop_url('cart'))?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><button class="btn primary" name="action" value="restart_payment">Cancel unfinished payment and continue</button></form></div>
 <?php }
