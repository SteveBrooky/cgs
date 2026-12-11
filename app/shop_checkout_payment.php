<?php
declare(strict_types=1);
require_once __DIR__.'/payment_hub.php';
require_once __DIR__.'/shop_checkout_lock.php';
require_once __DIR__.'/shop_credit.php';
// D2 is a development-only payment review. D3 must revalidate and consume authorisations atomically.
function cp_quote(?array $a,array $d,array $summary,array $settings): ?array {
 if(($d['identity']??null)!==co_identity($a)||!($contact=co_contact($a,$d))||empty($d['addresses'])||!empty($d['addresses_need_review']))return null;
 $key=$d['delivery_selection']['key']??'';$options=co_delivery_options($summary,$settings,$d['addresses']['delivery']['postcode']);
 if(!isset($options[$key])||($d['delivery_selection']['signature']??null)!==co_delivery_signature($d,$summary,$options[$key]))return null;
 $o=$options[$key];ph_validate_quote($o);
 $lines=[];foreach($summary['rows'] as $r){$line=array_intersect_key($r,array_flip(['kind','id','variant','qty','unit','subtotal','stock']));$line['name']=$r['detail']['product']['name']??'Product';$line['sku']=$r['detail']['selected']['sku']??'';$line['variant_name']=$r['detail']['selected']['name']??'';$parts=shop_cart_stock_rows($r,$r['detail']??[]);$cost=0;$valid=(bool)$parts;$saved=[];foreach($parts as $part){$n=(int)($part['part_quantity']??1);$id=(int)($part['id']??0);$raw=$part['order_cost']??null;if($raw===null||!preg_match('/^\d+(?:\.\d{1,2})?$/D',(string)$raw)||$n<1||$id<1){$valid=false;break;}$cost+=shop_cart_price_cents($raw)*$n;$saved[]=['variant_id'=>$id,'quantity'=>$n];}if($valid){$line['order_parts']=$saved;$line['order_cost']=$cost;}$lines[]=$line;}
 return ['identity'=>$d['identity'],'customer_id'=>$d['customer_id']??null,'contact'=>$contact,'addresses'=>$d['addresses'],'lines'=>$lines,'delivery_key'=>$key,'delivery'=>$o];
}
function cp_hash(array $q):string{return hash('sha256',json_encode($q,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
function cp_methods(array $config,?array $a,array $q,?PDO $p=null):array {
 if(!in_array($config['environment']??'', ['dev','test'],true))return [];
 $m=[];if(ph_mode($config)==='harness')$m[]='harness';
 if(sa_credit($a)&&sc_eligible($a,$q['delivery']['total'],$p?sc_exposure($p,(int)$a['customer_id']):0))$m[]='account';
 return $m;
}
function cp_key(array $session,array $q):string {
 return hash_hmac('sha256',cp_hash($q).':'.($session['payment_retries'][cp_hash($q)]??0),$session['payment_secret']);
}
function cp_row(PDO $p,string $key):?array {
 $s=$p->prepare('SELECT * FROM cgs_payment_requests WHERE checkout_key=?');$s->execute([$key]);return $s->fetch(PDO::FETCH_ASSOC)?:null;
}
function cp_post(PDO $p,array $config,array $in,array &$session,?array $a,array $summary):string {
 if(cl_lookup($p,$session))throw new InvalidArgumentException('Purchase already authorised. Review the locked checkout.');
 $d=co_draft($session,$a);$q=cp_quote($a,$d,$summary,sds_get($p));
 if(!$q||!is_string($in['quote_hash']??null)||!hash_equals(cp_hash($q),$in['quote_hash']))throw new InvalidArgumentException('Order details changed. Confirm delivery again before payment.');
 if(!isset($session['payment_secret']))throw new InvalidArgumentException('Refresh the payment screen.');
 $key=cp_key($session,$q);$row=cp_row($p,$key);$action=$in['action']??'';
 if(cl_authorised($row)){cl_track($session,$key);throw new InvalidArgumentException('Purchase already authorised. Review the locked checkout.');}
 if($action==='payment_retry'){
  if(!$row||!in_array($row['status'],['declined','cancelled'],true))throw new InvalidArgumentException('This attempt cannot be retried.');
  $session['payment_retries'][cp_hash($q)]=($session['payment_retries'][cp_hash($q)]??0)+1;return 'payment';
 }
 // Leaving an unfinished payment is an explicit POST, never a side effect of viewing a page.
 if(in_array($action,['payment_change_method','payment_back_delivery','payment_back_cart'],true)){
  if(!$row||$row['status']!=='pending'||($in['payment_method']??null)!==$row['method'])throw new InvalidArgumentException('This payment attempt is no longer pending. Review its current status.');
  $p->beginTransaction();try{
   $st=$p->prepare("UPDATE cgs_payment_requests SET status='cancelled' WHERE id=? AND status='pending'");$st->execute([$row['id']]);
   if($st->rowCount()!==1)throw new InvalidArgumentException('This payment attempt has already changed. Review its current status.');
   $p->prepare("INSERT INTO cgs_payment_events(payment_id,status) VALUES(?,'cancelled')")->execute([$row['id']]);
   $p->commit();
  }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
  $session['payment_retries'][cp_hash($q)]=($session['payment_retries'][cp_hash($q)]??0)+1;
  return match($action){'payment_back_cart'=>'cart','payment_back_delivery'=>'delivery',default=>'payment'};
 }
 $method=$in['payment_method']??'';if($action!=='payment_cancel'&&!in_array($method,cp_methods($config,$a,$q,$p),true))throw new InvalidArgumentException('That payment method is not available.');
 if($action==='payment_start'){
  if(in_array($method,['harness','account'],true)&&function_exists('oo_lines'))oo_lines($q); // validate order snapshot before authorising any new test payment
  // Create the request and immutable snapshot together; a repeated request cannot change method or amount.
  $p->beginTransaction();try{
   if($method==='account'){
    $fresh=sa_current($p,$session,true);
    if(!$fresh||co_identity($fresh)!==$q['identity']||!in_array('account',cp_methods($config,$fresh,$q),true))throw new InvalidArgumentException('Account purchasing is no longer available. Contact CGS or choose card payment.');
   }
   $s=$p->prepare('INSERT INTO cgs_payment_requests(reference,checkout_key,quote_hash,amount_cents,method) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id');$s->execute([bin2hex(random_bytes(16)),$key,cp_hash($q),ph_validate_quote($q['delivery']),$method]);
   $s=$p->prepare('SELECT * FROM cgs_payment_requests WHERE checkout_key=? FOR UPDATE');$s->execute([$key]);$r=$s->fetch(PDO::FETCH_ASSOC);
   if(!$r||$r['method']!==$method||$r['quote_hash']!==cp_hash($q)||(int)$r['amount_cents']!==$q['delivery']['total'])throw new InvalidArgumentException('An attempt already exists for this order.');
   $s=$p->prepare('SELECT payment_id FROM cgs_payment_checkout_snapshots WHERE payment_id=?');$s->execute([$r['id']]);if(!$s->fetchColumn()){
    $p->prepare('INSERT INTO cgs_payment_checkout_snapshots(payment_id,snapshot_json) VALUES(?,?)')->execute([$r['id'],json_encode($q,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    $p->prepare("INSERT INTO cgs_payment_events(payment_id,status) VALUES(?,'pending')")->execute([$r['id']]);
   }
   $p->commit();cl_track($session,$key);return 'payment';
  }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 }
 if($action==='payment_account_confirm'&&$row&&$row['method']==='account'&&$method==='account'&&$row['status']==='pending'){
  if($row['quote_hash']!==cp_hash($q)||(int)$row['amount_cents']!==$q['delivery']['total'])throw new InvalidArgumentException('Order details changed.');
  cl_track($session,$key);return 'account_confirm';
 }
 if($action==='payment_resolve'&&$row&&$row['method']==='harness'&&$method==='harness'&&$row['status']==='pending'){
  $outcome=$in['outcome']??'';if(!in_array($outcome,['success','failed','cancelled'],true))throw new InvalidArgumentException('Choose a simulated outcome.');
  if($outcome==='success'&&function_exists('oo_lines'))oo_lines($q);
  cl_track($session,$key);ph_resolve_harness($p,$config,$key,$row['reference'],$outcome);return 'payment';
 }
 if($action==='payment_cancel'&&$row&&$row['method']===$method&&$row['status']==='pending'){
  $p->beginTransaction();try{$s=$p->prepare("UPDATE cgs_payment_requests SET status='cancelled' WHERE id=? AND status='pending'");$s->execute([$row['id']]);if($s->rowCount())$p->prepare("INSERT INTO cgs_payment_events(payment_id,status) VALUES(?,'cancelled')")->execute([$row['id']]);$p->commit();return 'payment';}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 }
 throw new InvalidArgumentException('Payment attempt is not available.');
}
function cp_render(array $q,array $methods,?array $row,string $token,string $url):void {
 if(cl_authorised($row)){cl_render($q,$row,null);return;}
 $o=$q['delivery'];$actions='';?><div class="placeholder"><h2>Review and payment</h2><p>Development preview only. Successful simulated card payments create a test sales order and reserve available stock. No actual money is received.</p><p><?=e($q['contact']['name'])?> · <?=e($q['contact']['email'])?></p><?php foreach(['delivery','billing'] as $kind):?><p><strong><?=e(ucfirst($kind))?>:</strong> <?=e(implode(', ',array_filter($q['addresses'][$kind])))?></p><?php endforeach;?><p><?=e($o['label'])?></p><h3>Items</h3><ul><?php foreach($q['lines'] as $line):?><li><?=e($line['qty'])?> × <?=e($line['name'])?> <?=e($line['variant_name'])?> · <?=e(shop_cart_money($line['qty']*$line['unit']))?> ex GST</li><?php endforeach;?></ul><dl class="delivery-totals"><dt>Products ex GST</dt><dd><?=e(shop_cart_money($o['ex']-$o['freight']))?></dd><?php foreach($o['charges'] as $i=>$charge):?><dt>Delivery <?=count($o['charges'])>1?$i+1:''?> ex GST</dt><dd><?=e(shop_cart_money($charge))?></dd><?php endforeach;?><dt>GST</dt><dd><?=e(shop_cart_money($o['gst']))?></dd><dt><strong>Total incl. GST</strong></dt><dd><strong><?=e(shop_cart_money($o['total']))?></strong></dd></dl><form method="post" action="<?=e($url)?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><input type="hidden" name="quote_hash" value="<?=e(cp_hash($q))?>"><?php if(!$row):?><?php foreach($methods as $i=>$m):?><label class="delivery-choice"><input type="radio" name="payment_method" value="<?=e($m)?>" <?=$i===0?'checked':''?> required><span><?=$m==='harness'?'Simulated card payment (TEST ONLY)':'Purchase on approved account'?></span></label><?php endforeach;?><?php if($methods):?><?php ob_start(); ?><button class="btn primary" name="action" value="payment_start">Continue</button><?php $actions=ob_get_clean(); ?><?php else:?><p>No payment method currently available. Contact CGS.</p><?php endif;?><?php else:?><p>Payment reference: <?=e($row['reference'])?></p><input type="hidden" name="payment_method" value="<?=e($row['method'])?>"><?php if($row['status']==='pending'):?><?php if($row['method']==='harness'&&in_array('harness',$methods,true)):?><p>No card details required. Choose a test outcome.</p><input type="hidden" name="action" value="payment_resolve"><?php ob_start(); ?><button class="btn primary" name="outcome" value="success">Simulate success</button><button class="btn secondary" name="outcome" value="failed">Simulate decline</button><button class="btn secondary" name="outcome" value="cancelled">Simulate cancellation</button><?php $actions=ob_get_clean(); ?><?php elseif($row['method']==='account'):?><?php if(in_array('account',$methods,true)):?><p>Review your purchase on account. No order authorised until you confirm. Available credit will be checked again before recording your order.</p><?php else:?><p class="error">Account purchasing is no longer available (credit hold or changed credit eligibility). This pending request cannot proceed. Cancel it and choose another available payment method.</p><?php endif;?><?php ob_start(); ?><?php if(in_array('account',$methods,true)):?><button class="btn primary" name="action" value="payment_account_confirm">Place order on account</button><?php endif;?><button class="btn secondary" name="action" value="payment_cancel">Cancel request</button><?php $actions=ob_get_clean(); ?><?php else:?><p>Payment method no longer available.</p><?php ob_start(); ?><button class="btn secondary" name="action" value="payment_cancel">Cancel request</button><?php $actions=ob_get_clean(); ?><?php endif;?><?php elseif($row['status']==='simulated_authorised'):?><p>Simulated payment authorised. No money received.</p><?php elseif(in_array($row['status'],['declined','cancelled'],true)):?><p><?=e(ucfirst($row['status']))?> — your cart is retained.</p><?php ob_start(); ?><button class="btn primary" name="action" value="payment_retry">Try again / choose payment method</button><?php $actions=ob_get_clean(); ?><?php endif;?><?php endif;?><div class="checkout-actions"><?=$actions?><?php if($row&&$row['status']==='pending'):?><button type="submit" form="payment-navigation" class="btn secondary" name="action" value="payment_change_method">Change payment method</button><button type="submit" form="payment-navigation" class="btn secondary" name="action" value="payment_back_delivery">Back to delivery</button><button type="submit" form="payment-navigation" class="btn secondary" name="action" value="payment_back_cart">Back to cart</button><?php else:?><a class="btn secondary" href="<?=e($url.'&step=delivery')?>">Back to delivery</a><a class="btn secondary" href="<?=e(shop_url('cart'))?>">Back to cart</a><?php endif;?></div></form><?php if($row&&$row['status']==='pending'):?><form id="payment-navigation" method="post" action="<?=e($url)?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><input type="hidden" name="quote_hash" value="<?=e(cp_hash($q))?>"><input type="hidden" name="payment_method" value="<?=e($row['method'])?>"></form><?php endif;?></div><?php
}
