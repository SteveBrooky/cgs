<?php
declare(strict_types=1);
// An authorisation is immutable. The session stores only a server-generated key;
// the payment row and immutable snapshot are the source of truth.
function cl_authorised(?array $row):bool {
 return in_array($row['status']??null,['simulated_authorised','account_authorised'],true);
}
function cl_track(array &$session,string $key):void {
 $session['payment_active_key']=$key;
}
function cl_lookup(PDO $p,array $session):?array {
 $key=$session['payment_active_key']??null;
 if(!is_string($key)||!preg_match('/\A[a-f0-9]{64}\z/',$key))return null;
 $row=cp_row($p,$key);
 return cl_authorised($row)?$row:null;
}
function cl_snapshot(PDO $p,array $row):array {
 $s=$p->prepare('SELECT snapshot_json FROM cgs_payment_checkout_snapshots WHERE payment_id=?');$s->execute([$row['id']]);
 $raw=$s->fetchColumn();if(!is_string($raw))throw new RuntimeException('Authorised checkout snapshot missing');
 $q=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
 // MySQL JSON may reorder object keys; the original request hash is not a
 // hash of the database's serialized JSON. The FK binds this server-written snapshot.
 if(!is_array($q)||!is_string($q['identity']??null)||ph_validate_quote($q['delivery'])!==(int)$row['amount_cents'])throw new RuntimeException('Authorised checkout snapshot mismatch');
 return $q;
}
function cl_can_review(array $q,?array $a):bool {
 return ($q['identity']??null)===co_identity($a);
}
function cl_render(array $q,array $row,?array $a,?int $orderId=null,string $token='',string $notice=''):void {
 $review=cl_can_review($q,$a);
 $simulated=$row['status']==='simulated_authorised';
 ?><section class="wrap section inner checkout"><div class="purchase-review">
 <?php if(!$review): ?>
 <h1>Purchase review</h1><p>Sign in with the original account to review this purchase. Contact CGS if you need assistance.</p><a class="btn secondary" href="<?=e(shop_url('account'))?>">My account</a>
 <?php else: ?>
 <header class="purchase-review-heading">
 <span class="purchase-success-icon" aria-hidden="true">&#10003;</span>
 <h1><?=$simulated?'Payment successful':'Order placed on account'?></h1>
 <span class="purchase-review-badge"><?=$simulated?'SIMULATED PAYMENT':'ACCOUNT AUTHORISATION'?></span>
 <p><?=$simulated?'No money received. No actual payment was taken.':'Purchase on approved account. No payment received.'?></p>
 </header>
 <dl class="purchase-review-meta"><?php if($orderId):?><dt>Order reference</dt><dd><?=e('SO-'.str_pad((string)$orderId,5,'0',STR_PAD_LEFT))?></dd><?php endif;?><dt>Payment reference</dt><dd><?=e($row['reference'])?></dd><dt>Payment status</dt><dd class="purchase-authorised">Authorised</dd><dt>Delivery arrangement</dt><dd><?=e($q['delivery']['label'])?></dd></dl>
 <div class="purchase-review-details"><h2>Customer details</h2><p><?=e($q['contact']['name'])?> · <?=e($q['contact']['email'])?></p>
 <?php foreach(['delivery','billing'] as $kind):?><p><strong><?=e(ucfirst($kind))?>:</strong> <?=e(implode(', ',array_filter($q['addresses'][$kind])))?></p><?php endforeach;?>
 <h2>Items <small>(ex GST)</small></h2><ul class="purchase-review-items"><?php foreach($q['lines'] as $l):?><li><span class="purchase-item-description"><?=e($l['qty'])?> × <?=e($l['name'])?> <?=e($l['variant_name'])?></span><span class="purchase-item-amount"><?=e(shop_cart_money($l['qty']*$l['unit']))?></span></li><?php endforeach;?></ul></div>
 <dl class="delivery-totals purchase-review-totals"><div class="purchase-total-row"><dt>Products ex GST</dt><dd><?=e(shop_cart_money($q['delivery']['ex']-$q['delivery']['freight']))?></dd></div><?php foreach($q['delivery']['charges'] as $i=>$charge):?><div class="purchase-total-row"><dt>Delivery <?=count($q['delivery']['charges'])>1?$i+1:''?> ex GST</dt><dd><?=e(shop_cart_money($charge))?></dd></div><?php endforeach;?><div class="purchase-total-row"><dt>GST</dt><dd><?=e(shop_cart_money($q['delivery']['gst']))?></dd></div><div class="purchase-total-row purchase-total"><dt>Total incl. GST</dt><dd><?=e(shop_cart_money($q['delivery']['total']))?></dd></div></dl>
 <?php endif; ?>
 <footer class="purchase-review-lock"><svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg><div><strong>Checkout locked</strong><p>Your authorised purchase details have been retained and cannot be modified or resubmitted.</p><?php if($orderId):?><p>Your sales order has been recorded. Fulfilment is pending.</p><?php else:?><p>Order recording is pending. Do not pay again.</p><?php endif;?></div></footer>
 <?php if($review&&$orderId):?><div class="checkout-actions"><a class="btn primary" href="<?=e(shop_url('products'))?>">Continue shopping</a></div><?php elseif($review&&$token!==''&&$simulated):?><p><?=e($notice)?></p><form method="post" action="<?=e(shop_url('checkout'))?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><div class="checkout-actions"><button class="btn primary" name="action" value="complete_authorised">Retry order recording</button></div></form><?php endif;?>
 </div></section><?php
}
