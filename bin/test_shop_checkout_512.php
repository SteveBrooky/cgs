<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/shop_accounts.php';
require __DIR__.'/../app/shop_checkout.php';
require __DIR__.'/../app/customer_commercial.php';
$n=0;function ck(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
function reject(callable $f,string $why):void{try{$f();}catch(InvalidArgumentException){ck(true,$why);return;}throw new RuntimeException($why);}
$g=['name'=>'Tom Brown','email'=>'TOM@example.com','confirm_email'=>'tom@example.com','phone'=>'','organisation'=>'Golf Club','customer_id'=>'99','credit_limit'=>'5000'];
$v=co_guest($g);ck($v===['name'=>'Tom Brown','email'=>'tom@example.com','phone'=>'','organisation'=>'Golf Club'],'guest fields whitelisted');
foreach(['name'=>'','email'=>'bad','confirm_email'=>'other@example.com','phone'=>[],'organisation'=>str_repeat('a',201)] as $k=>$bad)reject(fn()=>co_guest(array_replace($g,[$k=>$bad])),'guest invalid '.$k);
$address=['delivery_choice'=>'new','delivery_recipient'=>'Tom Brown','delivery_line1'=>'23 Example Road','delivery_city'=>'Carterton','delivery_postcode'=>'5700','same_billing'=>'1','instructions'=>'Leave at office'];
$ad=co_addresses($address,[]);ck($ad['delivery']===$ad['billing']&&$ad['delivery']['country']==='New Zealand','same billing');ck($ad['instructions']==='Leave at office','instructions');
foreach(['delivery_recipient'=>'','delivery_line1'=>'','delivery_city'=>'','delivery_postcode'=>'123','delivery_choice'=>'99','same_billing'=>'2','instructions'=>str_repeat('x',501)] as $k=>$bad)reject(fn()=>co_addresses(array_replace($address,[$k=>$bad]),[]),'invalid address '.$k);
$row=['id'=>7,'recipient'=>'Other recipient','line1'=>'1 Road','city'=>'Masterton','postcode'=>'5810','billing'=>1,'delivery'=>0];
reject(fn()=>co_addresses(array_replace($address,['delivery_choice'=>'7']),[$row]),'wrong purpose');
$ad=co_addresses(array_replace($address,['same_billing'=>'0','billing_choice'=>'7']),[$row]);ck($ad['billing']['recipient']==='Other recipient','saved billing resolved');
reject(fn()=>co_addresses(array_replace($address,['same_billing'=>'0','billing_choice'=>'8']),[$row]),'unowned address denied');
$delivery=array_replace($row,['delivery'=>1]);$ad=co_addresses(array_replace($address,['delivery_choice'=>'7','delivery_line1'=>'tampered']),[$delivery]);ck($ad['delivery']['line1']==='1 Road','server saved address wins');
$session=['checkout'=>['identity'=>'guest','guest'=>$v],'checkout_form'=>['email'=>'private@example.com']];$a=['id'=>4,'auth_version'=>2,'customer_id'=>8,'contact_id'=>9,'name'=>'Mary','email'=>'mary@example.com','status'=>'active','customer_status'=>'active','email_verified_at'=>'2026-12-08'];
ck(co_draft($session,$a)===['identity'=>'account:4:2']&&!isset($session['checkout_form']),'no guest data leaked to login');ck(co_contact($a,[])['email']==='mary@example.com','registered verified email');ck(co_contact(array_replace($a,['customer_status'=>'hold']),[])===null,'inactive customer blocked');ck(co_draft($session,null)===['identity'=>'guest'],'no registered details leaked to guest');
$draft=co_form_draft($g+['password'=>'secret','cart_token'=>'secret']);ck(!isset($draft['password'],$draft['cart_token'],$draft['customer_id'],$draft['credit_limit']),'no secrets or entitlement in draft');ck(co_form_draft(['action'=>'addresses'])['same_billing']==='0','unchecked billing retained');
$pre=cc_validate('cc_payment',['payment_arrangement'=>'prepaid','credit_limit'=>'5000','credit_terms'=>'30','credit_on_hold'=>'1']);ck($pre['credit_limit']===null&&$pre['credit_terms']===null&&$pre['credit_on_hold']===0,'server ignores non-applicable fields');
$credit=cc_validate('cc_payment',['payment_arrangement'=>'account','credit_limit'=>'5000','credit_terms'=>'30']);ck($credit['credit_limit']==='5000.00'&&$credit['credit_terms']==='30','credit fields saved');
$front=file_get_contents(__DIR__.'/../shop/index.php');ck(str_contains($front,"if(!\$checkoutEnabled){http_response_code(403)"),'production POST denied');ck(str_contains($front,'Invalid or expired checkout form.'),'CSRF guard');ck(str_contains($front,'co_post(shop_db(),$_POST,$_SESSION,$account,shop_cart_summary'),'server cart summary');ck(str_contains($front,"shop_url('checkout').'&step='"),'post redirect');
$module=file_get_contents(__DIR__.'/../app/shop_checkout.php');ck(!preg_match('/\b(?:INSERT|UPDATE|DELETE)\s+(?:INTO|FROM|cgs_)/i',$module),'checkout module delegates address persistence; no inline database writes');
$sql=file_get_contents(__DIR__.'/../database/migrations/047_cash_sale_customer.sql');ck(str_contains($sql,'system_key VARCHAR(30) NULL UNIQUE'),'unique system key');ck(str_contains($sql,"'Cash Sale','cash_sale'"),'cash sale seed');ck(str_contains($sql,"pricing_entitlement='retail' AND payment_arrangement='prepaid'"),'cash rules');
foreach(['customers','customer_commercial'] as $f)ck(str_contains(file_get_contents(__DIR__.'/../app/'.$f.'.php'),'Cash Sale is a protected system customer.'),'staff guard '.$f);
ck(str_contains(file_get_contents(__DIR__.'/../app/customer_details.php'),'system_key IS NULL FOR UPDATE'),'no shared contact/address creation');
echo "$n checkout checks passed (unit and source checks, no live database).\n";
