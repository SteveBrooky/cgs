<?php
declare(strict_types=1);
// Checkout prepares a session draft and may save authenticated customer addresses. No order, payment or reservation is created.
function co_identity(?array $a): string {return $a?'account:'.(int)$a['id'].':'.(int)$a['auth_version']:'guest';}
function co_draft(array &$session,?array $a): array {
 $key=co_identity($a);$d=$session['checkout']??[];
 if(($d['identity']??null)!==$key){$d=['identity'=>$key];$session['checkout']=$d;unset($session['checkout_form'],$session['checkout_notice']);}
 return $d;
}
function co_guest(array $in): array {
 $name=sa_text($in['name']??null,150,true);$email=sa_email($in['email']??null);
 if($email!==sa_email($in['confirm_email']??null))throw new InvalidArgumentException('The email addresses must match.');
 return ['name'=>$name,'email'=>$email,'phone'=>sa_text($in['phone']??'',80),'organisation'=>sa_text($in['organisation']??'',200)];
}
function co_contact(?array $a,array $d): ?array {
 if($a){if(!sp_allowed($a))return null;return ['name'=>$a['name'],'email'=>$a['email'],'phone'=>$a['contact_phone']??'','organisation'=>$a['organisation']??''];}
 return $d['guest']??null;
}
function co_address(array $in,string $prefix): array {
 $v=[];foreach(['recipient'=>200,'line1'=>200,'line2'=>200,'suburb'=>100,'city'=>100,'region'=>100,'postcode'=>4] as $k=>$max){$v[$k]=sa_text($in[$prefix.$k]??'',$max,in_array($k,['recipient','line1','city','postcode'],true));}
 if(!preg_match('/^[0-9]{4}$/D',$v['postcode']))throw new InvalidArgumentException('Enter a four-digit NZ postcode.');
 return $v+['country'=>'New Zealand'];
}
function co_resolve_address(array $in,string $kind,array $rows): array {
 $choice=$in[$kind.'_choice']??'new';if($choice==='new')return co_address($in,$kind.'_');
 if(!is_string($choice)||!preg_match('/^[1-9][0-9]{0,17}$/D',$choice))throw new InvalidArgumentException('Choose a valid address.');
 foreach($rows as $r)if((string)$r['id']===$choice&&!empty($r[$kind])){
  $values=[];foreach(['recipient','line1','line2','suburb','city','region','postcode'] as $k)$values[$kind.'_'.$k]=(string)($r[$k]??'');
  return co_address($values,$kind.'_');
 }
 throw new InvalidArgumentException('That saved address is not available. Select another address.');
}
function co_addresses(array $in,array $rows): array {
 $delivery=co_resolve_address($in,'delivery',$rows);$same=$in['same_billing']??'0';if(!in_array($same,['0','1'],true))throw new InvalidArgumentException('Choose a billing address.');
 return ['delivery'=>$delivery,'billing'=>$same==='1'?$delivery:co_resolve_address($in,'billing',$rows),'instructions'=>sa_text($in['instructions']??'',500)];
}
require_once __DIR__.'/shop_checkout_addresses.php';
require_once __DIR__.'/shop_checkout_delivery.php';
require_once __DIR__.'/shop_checkout_payment.php';
function co_cash_id(PDO $p): int {
 $s=$p->query("SELECT id FROM cgs_customers WHERE system_key='cash_sale' AND status='active' AND pricing_entitlement='retail' AND payment_arrangement='prepaid'");$id=$s->fetchColumn();if(!$id)throw new RuntimeException('Cash Sale system customer missing. Apply migration 047.');return (int)$id;
}
function co_post(PDO $p,array $in,array &$session,?array $a,array $summary): string {
 $d=co_draft($session,$a);if(empty($summary['items_ready']))throw new InvalidArgumentException('Review your cart before continuing.');
 $action=$in['action']??null;
 if($action==='guest'||$action==='register_guest'){
  if($a)throw new InvalidArgumentException('You are already signed in.');
  $guest=co_guest($in);if(($d['guest']??null)!==$guest)unset($d['addresses'],$d['registration_resume'],$d['addresses_need_review'],$d['delivery_selection']);$d['guest']=$guest;$session['checkout']=$d;
  if($action==='register_guest'){if(!empty($d['addresses'])){$d['registration_resume']=['email'=>$guest['email'],'form'=>co_registration_form($d,[])];$session['checkout']=$d;}$session['checkout_return']=true;$session['account_draft']=$d['guest'];return 'register';}
  $session['checkout']['customer_id']=co_cash_id($p);return 'addresses';
 }
 if($action==='register_from_addresses'){
  if($a||empty($d['guest']))throw new InvalidArgumentException('Complete your guest details first.');
  $d['registration_resume']=['email'=>$d['guest']['email'],'form'=>co_registration_form($d,$in)];
  $session['checkout']=$d;$session['checkout_return']=true;$session['account_draft']=$d['guest'];return 'register';
 }
 if($action==='addresses'){
  if(!co_contact($a,$d))throw new InvalidArgumentException('Complete your customer details first.');
  $rows=$a?sad_rows($p,(int)$a['customer_id']):[];
  $previous=$d['addresses']??null;$d['customer_id']=$a?(int)$a['customer_id']:co_cash_id($p);$d['addresses']=$a?co_save_addresses($p,$in,$session,$a):co_addresses($in,$rows);if($previous!==$d['addresses'])unset($d['delivery_selection']);unset($d['registration_resume'],$d['addresses_need_review']);$session['checkout']=$d;return 'prepared';
 }
 if($action==='delivery'){
 if(!co_contact($a,$d)||empty($d['addresses'])||!empty($d['addresses_need_review']))throw new InvalidArgumentException('Confirm your addresses first.');
 $options=co_delivery_options($summary,sds_get($p),$d['addresses']['delivery']['postcode']);$key=$in['delivery_key']??null;if(!is_string($key)||!isset($options[$key]))throw new InvalidArgumentException('Choose an available delivery option.');
 $signature=co_delivery_signature($d,$summary,$options[$key]);$quoted=$in['delivery_quote'][$key]??null;if(!is_string($quoted)||!hash_equals($signature,$quoted))throw new InvalidArgumentException('Stock, prices or delivery charges changed. Review the current options and confirm again.');
 $d['delivery_selection']=['key'=>$key,'signature'=>$signature];$session['checkout']=$d;return 'delivery';
 }
 throw new InvalidArgumentException('Invalid checkout action.');
}
// Carry the guest's purchase-only addresses through registration in the same session.
// Never copy guest data to a different signed-in account; save only after authenticated confirmation.
function co_resume_registration(array &$session,?array $account):void {
 $d=$session['checkout']??[];$resume=$d['registration_resume']??null;
 unset($session['checkout_return'],$session['checkout'],$session['checkout_form'],$session['checkout_notice']);
 if(!is_array($resume)||($d['identity']??'')!=='guest'||!sp_allowed($account)||empty($account['email_verified_at'])||($resume['email']??null)!==strtolower(trim((string)$account['email'])))return;
 $session['checkout']=['identity'=>co_identity($account)];
 if(!empty($resume['form']))$session['checkout_form']=$resume['form'];
 $session['checkout_notice']='You are signed in. Review your checkout addresses and continue.';
}
function co_registration_form(array $d,array $in):array {
 // Address-stage submission takes precedence over previously confirmed addresses.
 if(array_key_exists('delivery_choice',$in))return co_form_draft(array_replace($in,['action'=>'addresses']));
 $a=$d['addresses']??[];if(!$a)return [];
 $out=['same_billing'=>$a['delivery']===$a['billing']?'1':'0','instructions'=>$a['instructions']??''];
 foreach(['delivery','billing'] as $kind){$out[$kind.'_choice']='new';foreach($a[$kind]??[] as $k=>$v)$out[$kind.'_'.$k]=$v;}
 return co_form_draft($out);
}
function co_default_instructions(array $rows): string {foreach($rows as $r)if(!empty($r['default_delivery']))return (string)($r['delivery_instructions']??'');foreach($rows as $r)if(!empty($r['delivery']))return (string)($r['delivery_instructions']??'');return '';}
function co_form_draft(array $in): array {
 $keys=['name'=>150,'email'=>254,'confirm_email'=>254,'phone'=>80,'organisation'=>200,'instructions'=>500,'same_billing'=>1];
 foreach(['delivery','billing'] as $kind)foreach(['save'=>1,'default'=>1,'choice'=>18,'recipient'=>200,'line1'=>200,'line2'=>200,'suburb'=>100,'city'=>100,'region'=>100,'postcode'=>4] as $k=>$max)$keys[$kind.'_'.$k]=$max;
 $out=[];foreach($keys as $k=>$max){$v=$in[$k]??null;if(is_string($v)&&strlen($v)<=$max&&preg_match('//u',$v)===1)$out[$k]=$v;}
 if(($in['action']??null)==='addresses'){$out['same_billing']??='0';if(($in['address_book']??null)==='1')foreach(['delivery','billing'] as $kind)$out[$kind.'_save']??='0';}return $out;
}
function co_input(string $key,string $label,array $v=[],int $max=200,bool $required=false,string $type='text'):void { ?><label><?=e($label)?><input type="<?=e($type)?>" name="<?=e($key)?>" maxlength="<?=$max?>" value="<?=e($v[$key]??'')?>" <?=$required?'required':''?>></label><?php }
function co_address_fields(string $kind,array $rows,array $draft,array $contact,bool $signed=false):void {
 $available=array_values(array_filter($rows,fn($r)=>!empty($r[$kind])));$default=$available?(string)$available[0]['id']:'new';foreach($available as $r)if($r['default_'.$kind]){$default=(string)$r['id'];break;}
 $choice=$draft[$kind.'_choice']??$default; if($choice!=='new'&&!in_array($choice,array_map(fn($r)=>(string)$r['id'],$available),true))$choice='new';
 ?><fieldset class="checkout-address" data-address-group><legend><?=e(ucfirst($kind))?> address</legend><label>Choose address<select name="<?=e($kind)?>_choice" data-address-choice><?php foreach($available as $r):?><option data-instructions="<?=e($r['delivery_instructions']??'')?>" value="<?=e($r['id'])?>" <?=((string)$r['id']===$choice)?'selected':''?>><?=e($r['label'].' — '.$r['line1'].', '.$r['city'].($r['default_'.$kind]?' (default)':''))?></option><?php endforeach;?><option value="new" <?=$choice==='new'?'selected':''?>>+ Add a new address</option></select></label><div data-address-preview><?php foreach($available as $r):?><div data-saved-address="<?=e($r['id'])?>" <?=$choice===(string)$r['id']?'':'hidden'?>><?=e(implode(', ',array_filter(array_map(fn($k)=>$r[$k]??'', ['recipient','line1','line2','suburb','city','region','postcode']))))?> · New Zealand</div><?php endforeach;?></div><div data-address-manual><?php
 $draft+=[$kind.'_recipient'=>$contact['name']];foreach(['recipient'=>'Recipient','line1'=>'Street address','line2'=>'Address line 2 (optional)','suburb'=>'Suburb (optional)','city'=>'Town / city','region'=>'Region (optional)','postcode'=>'Postcode'] as $k=>$label)co_input($kind.'_'.$k,$label,$draft,$k==='postcode'?4:($k==='recipient'||str_starts_with($k,'line')?200:100));
 ?><p class="fine">New Zealand only.</p><?php if($signed):?><label class="checkout-check"><input type="checkbox" name="<?=$kind?>_save" value="1" <?=($draft[$kind.'_save']??'1')==='1'?'checked':''?>> Save to my address book</label><label class="checkout-check"><input type="checkbox" name="<?=$kind?>_default" value="1" <?=($draft[$kind.'_default']??'0')==='1'?'checked':''?>> Make this my default <?=$kind?> address</label><?php endif;?></div></fieldset><?php
}
// Keep confirmed address snapshots for review after a cart edit, but never carry them to an empty cart.
function co_cart_changed(array &$session):void {
 if(empty($session['cart'])){unset($session['checkout'],$session['checkout_form'],$session['checkout_notice'],$session['checkout_return']);return;}
 if(isset($session['checkout']['addresses']))$session['checkout']['addresses_need_review']=true;
 unset($session['checkout']['registration_resume']);
}
// Determine the reachable stage on the server, independent of requested URL.
function co_stage(?array $a,?array $contact,array $d,array $summary,mixed $requested):string {
 if(empty($summary['items_ready']))return 'cart';
 if(!$contact)return 'details';
 if(!$a&&$requested==='details')return 'details';
 if(!empty($d['addresses'])&&empty($d['addresses_need_review'])&&($requested==='delivery'||(($requested===null||$requested==='')&&isset($d['delivery_selection']))))return 'delivery';
 if(!empty($d['addresses'])&&empty($d['addresses_need_review'])&&($requested==='prepared'||$requested===null||$requested===''))return 'prepared';
 return 'addresses';
}
function co_progress(?array $a,?array $contact,array $d,array $summary,string $stage,string $url,bool $paymentReady=false):void {
 $ready=!empty($summary['items_ready']);
 $steps=[['cart','Cart',shop_url('cart'),true],['details','Customer details',$url.'&step=details',$ready&&$contact&&!$a],['addresses','Addresses',$url.'&step=addresses',$ready&&$contact],['prepared','Confirm addresses',$url.'&step=prepared',$ready&&$contact&&!empty($d['addresses'])&&empty($d['addresses_need_review'])],['delivery','Delivery',$url.'&step=delivery',$ready&&$contact&&!empty($d['addresses'])&&empty($d['addresses_need_review'])],['payment','Payment',$url.'&step=payment',$paymentReady]];
 ?><nav class="checkout-progress" aria-label="Checkout progress"><ol><?php foreach($steps as $i=>[$key,$label,$href,$link]):$current=$key===$stage;$complete=($key==='delivery'&&$paymentReady)||($key==='cart'&&$ready)||($key==='details'&&$contact)||(in_array($key,['addresses','prepared'],true)&&!empty($d['addresses'])&&empty($d['addresses_need_review'])&&($key==='addresses'||in_array($stage,['delivery','payment'],true)));?><li class="<?=$current?'current':($complete?'complete':'pending')?>" <?=$current?'aria-current="step"':''?>><?php if($link&&!$current):?><a href="<?=e($href)?>"><?php else:?><span><?php endif;?><b><?=($i+1)?></b> <?=e($label)?><?php if($link&&!$current):?></a><?php else:?></span><?php endif;?></li><?php endforeach;?></ol></nav><?php
}
function co_render(?array $a,array $d,array $rows,array $summary,string $token,string $notice,array $draft,array $deliverySettings=[],array $paymentContext=[]):void {
 $contact=co_contact($a,$d);$step=co_stage($a,$contact,$d,$summary,$_GET['step']??null);if(($paymentContext['quote']??null)&&($_GET['step']??null)==='payment')$step='payment';$url=shop_url('checkout');if(!$a&&$step!=='prepared')$draft+=($d['registration_resume']['form']??[]);
 ?><section class="wrap section inner checkout"><p class="eyebrow">CHECKOUT PREVIEW</p><h1>Checkout</h1><?php co_progress($a,$contact,$d,$summary,$step,$url,!empty($paymentContext['quote']));?><?php if($notice):?><p class="cart-notice" role="status"><?=e($notice)?></p><?php endif;?><?php if(empty($summary['items_ready'])):?><p><?=!empty($summary['restricted'])?'Some items do not permit backorders. Reduce quantities or remove those items before continuing.':'Your cart is empty or contains items requiring review.'?></p><a class="btn secondary" href="<?=e(shop_url('cart'))?>">Back to cart</a><?php return;endif;
 if(!empty($summary['backorder'])){echo '<p class="fine">Your cart includes backorders. Indicative quantities and supplier timing are shown in your cart. Stock is not reserved.</p>'; }
 if(!empty($d['addresses_need_review']))echo '<p class="fine">Your cart changed. Review and confirm your retained addresses before continuing.</p>';
 if($a&&!$contact){echo '<p>Your customer record is not eligible for online checkout. Contact CGS.</p>';return;}
 if($step==='payment'):cp_render($paymentContext['quote'],$paymentContext['methods'],$paymentContext['row'],$token,$url);elseif($step==='delivery'):co_delivery_render($d,$summary,$deliverySettings,$token,$url,!empty($paymentContext['quote'])); elseif(!$contact||(!$a&&$step==='details')):?>
 <div class="placeholder"><h2>Your details</h2><?php if(!$a):?><p class="checkout-signin">Already registered? <a class="text-link" href="<?=e(shop_url('account'))?>">Sign in</a> · <a class="text-link" href="<?=e(shop_url('account').'&flow=register')?>">Create an account</a></p><?php endif;?><h3>Continue as a guest</h3><p class="fine">No account is required. Fields marked * are required.</p><form class="checkout-guest" method="post" action="<?=e($url)?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><?php $v=$draft+($d['guest']??[]);$v+=['confirm_email'=>$d['guest']['email']??''];?><div class="checkout-fields"><?php co_input('name','Full name *',$v,150,true);co_input('email','Email address *',$v,254,true,'email');co_input('confirm_email','Confirm email address *',$v,254,true,'email');co_input('phone','Telephone (optional)',$v,80);co_input('organisation','Club / organisation (optional)',$v,200);?></div><?php ?><p class="fine">Order confirmation and progress updates will be sent to this address when purchasing is enabled.</p><div class="checkout-actions"><button class="btn primary" name="action" value="guest">Continue to addresses</button><button class="btn secondary" name="action" value="register_guest">Create an account instead</button><a class="btn secondary" href="<?=e(shop_url('cart'))?>">Back to cart</a></div></form></div>
 <?php elseif($step==='prepared'&&!empty($d['addresses'])):?><div class="placeholder"><h2>Customer and delivery details ready</h2><p><?=e($a?$contact['organisation']:'Cash Sale')?> · <?=e($contact['name'])?> · <?=e($contact['email'])?></p><?php foreach(['delivery','billing'] as $kind):$v=$d['addresses'][$kind];?><h3><?=e(ucfirst($kind))?> address</h3><p><?=e(implode(', ',array_filter($v)))?></p><?php endforeach;?><p><?=e($d['addresses']['instructions'])?></p><p>Products incl. GST: <strong><?=e(shop_cart_money($summary['total']))?></strong> — delivery not yet calculated.</p><p>Continue to delivery options to calculate your order total. No order has been placed and no payment taken.</p><form class="checkout-actions" method="post" action="<?=e($url)?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><a class="btn primary" href="<?=e($url.'&step=delivery')?>">Continue to delivery</a><a class="btn secondary" href="<?=e($url.'&step=addresses')?>">Edit addresses</a><?php if(!$a):?><button class="btn secondary" name="action" value="register_from_addresses">Create an account</button><?php endif;?><a class="btn secondary" href="<?=e(shop_url('cart'))?>">Back to cart</a></form></div>
 <?php else:?><div class="placeholder"><h2>Billing and delivery</h2><p><?=e($contact['name'])?> · <?=e($contact['email'])?><?php if(!$a):?> · <a href="<?=e($url.'&step=details')?>">Edit guest details</a><?php endif;?></p><form method="post" action="<?=e($url)?>" data-checkout-addresses><?php if($a):?><input type="hidden" name="address_book" value="1"><?php endif;?><input type="hidden" name="cart_token" value="<?=e($token)?>"><?php foreach(['delivery','billing'] as $kind){foreach($d['addresses'][$kind]??[] as $k=>$v)$draft[$kind.'_'.$k]??=$v;if(isset($d['addresses'][$kind])){foreach($rows as $r)if(!empty($r[$kind])&&co_address_equal($r,$d['addresses'][$kind])){$draft[$kind.'_choice']??=(string)$r['id'];break;}$draft[$kind.'_choice']??='new';if($a&&$draft[$kind.'_choice']==='new')$draft[$kind.'_save']??='0';}}co_address_fields('delivery',$rows,$draft,$contact,$a!==null);?><label>Delivery instructions (optional)<textarea name="instructions" maxlength="500" rows="2"><?=e($draft['instructions']??$d['addresses']['instructions']??co_default_instructions($rows))?></textarea></label><label class="checkout-check"><input type="checkbox" name="same_billing" value="1" data-same-billing <?=($draft['same_billing']??(isset($d['addresses'])?($d['addresses']['billing']===$d['addresses']['delivery']?'1':'0'):(array_filter($rows,fn($r)=>!empty($r['default_billing'])&&empty($r['default_delivery']))?'0':'1')))==='1'?'checked':''?>> Billing address is the same as delivery</label><div data-billing-fields><?php co_address_fields('billing',$rows,$draft,$contact,$a!==null);?></div><div class="checkout-actions"><button class="btn primary" name="action" value="addresses">Confirm addresses</button><?php if(!$a):?><button class="btn secondary" name="action" value="register_from_addresses" formnovalidate>Create an account</button><?php endif;?><a class="btn secondary" href="<?=e(shop_url('cart'))?>">Back to cart</a></div></form></div><?php endif;?></section><?php
}
