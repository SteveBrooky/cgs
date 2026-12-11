<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(in_array('--db',$argv,true))require __DIR__.'/../app/bootstrap.php';
foreach(['customers','sales','sales_order','order_management','order_amendment','inventory','shop_accounts','shop_checkout'] as $f)require_once __DIR__.'/../app/'.$f.'.php';
$n=0;function ck(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException('FAIL: '.$why);$n++;echo "PASS: $why\n";}
function rejects(callable $f):bool{try{$f();return false;}catch(InvalidArgumentException){return true;}}
class A3NoDatabase extends PDO{public function __construct(){}}
$p=new A3NoDatabase();
$guest=['name'=>'Steve','email'=>'steve@example.com','phone'=>'','organisation'=>''];
$address=['delivery_choice'=>'new','delivery_recipient'=>'Steve','delivery_line1'=>'12 Golf Road','delivery_city'=>'Carterton','delivery_postcode'=>'5713','same_billing'=>'1','instructions'=>'At reception'];
$a=['id'=>7,'auth_version'=>2,'customer_id'=>8,'contact_id'=>9,'name'=>'Steve','email'=>'steve@example.com','status'=>'active','customer_status'=>'active','email_verified_at'=>'2026-12-09'];
$base=['checkout'=>['identity'=>'guest','guest'=>$guest,'customer_id'=>3],'cart'=>[['id'=>1]]];
$s=$base;ck(co_post($p,$address+['action'=>'register_from_addresses','password'=>'secret'],$s,null,['items_ready'=>true])==='register','Registration available at address step');
ck($s['account_draft']===$guest&&$s['checkout_return']===true,'Guest details prefilled and checkout return set');
ck($s['checkout']['registration_resume']['form']==$address,'Address form retained without password');
$pending=$s;co_resume_registration($s,$a);ck($s['checkout']===['identity'=>'account:7:2']&&$s['checkout_form']==$address,'Same verified account resumes with address form');ck($s['cart']===$base['cart'],'Cart retained');
$s=$pending;co_resume_registration($s,array_replace($a,['email'=>'someone@example.com']));ck(!isset($s['checkout'],$s['checkout_form']),'Different account cannot receive guest data');
$s=$pending;co_resume_registration($s,array_replace($a,['email_verified_at'=>null]));ck(!isset($s['checkout'],$s['checkout_form']),'Unverified account cannot receive guest data');
$s=$pending;co_resume_registration($s,null);ck(!isset($s['checkout'],$s['checkout_form']),'No authenticated account: no data transfer');
$s=$base;$s['checkout']['addresses']=co_addresses($address,[]);ck(co_post($p,['action'=>'register_from_addresses'],$s,null,['items_ready'=>true])==='register','Registration available after address confirmation');ck($s['checkout']['registration_resume']['form']['delivery_line1']==='12 Golf Road'&&$s['checkout']['registration_resume']['form']['same_billing']==='1','Confirmed addresses retained');
$s=$base;ck(rejects(fn()=>co_post($p,['action'=>'register_from_addresses'],$s,$a,['items_ready'=>true])),'Signed-in shopper cannot restart guest registration');
$s=['checkout'=>['identity'=>'guest']];ck(rejects(fn()=>co_post($p,['action'=>'register_from_addresses'],$s,null,['items_ready'=>true])),'Missing guest details rejected');
$s=$base;ck(rejects(fn()=>co_post($p,['action'=>'register_from_addresses'],$s,null,['items_ready'=>false])),'Invalid cart blocked');
$s=$base;co_post($p,['action'=>'register_from_addresses','delivery_choice'=>'new','delivery_line1'=>'Incomplete'],$s,null,['items_ready'=>true]);ck($s['checkout']['registration_resume']['form']['delivery_line1']==='Incomplete','Incomplete address can be carried to registration without validation bypass');
$r=['status'=>'recorded','required_date'=>null,'dispatch_started_at'=>null];$in=['operation'=>'amend','confirm_action'=>'1'];ck(om_validate($r,$in,'2026-12-09')[0]==='amend','Recorded administrative amendment permitted');ck(rejects(fn()=>om_validate(array_replace($r,['dispatch_started_at'=>'2026-12-09']),$in,'2026-12-09')),'Dispatch locks administrative amendment');ck(rejects(fn()=>om_validate(array_replace($r,['status'=>'confirmed']),$in,'2026-12-09')),'Confirmed order uses commercial amendment workflow');
$old=['customer'=>['name'=>'Cash Sale'],'contact'=>['name'=>'Steve'],'billing'=>['line1'=>'1 Golf Road','city'=>'Carterton'],'delivery'=>['line1'=>'2 Golf Road','city'=>'Carterton']];
$cash=['system_key'=>'cash_sale'];$in=['cash_billing_line1'=>'1 Golf Road','cash_billing_city'=>'Carterton','cash_delivery_line1'=>'3 Golf Road','cash_delivery_city'=>'Masterton'];
$new=oa_order_addresses($p,$r,$cash,$old,$in,'delivery');ck($new['delivery']['line1']==='3 Golf Road'&&$old['delivery']['line1']==='2 Golf Road','Cash Sale edits isolated to new snapshot');ck(oa_address_changed($old,$new,'delivery','delivery'),'Changed delivery detected');ck(!oa_address_changed($old,$old,'delivery','delivery'),'Unchanged address detected');ck(oa_order_addresses($p,$r,$cash,$old,$in,'collection')['delivery']===null,'Collection clears delivery address');ck(rejects(fn()=>oa_order_addresses($p,$r,$cash,$old,$in,'invalid')),'Invalid fulfilment rejected');ck(oa_order_addresses($p,$r,[],$old,[],'delivery')===$old,'Regular customer can retain saved addresses');ck(oa_order_addresses($p,$r,[],$old,[],'collection')['delivery']===null,'Regular customer collection supported');
foreach(['sales.php','sales_order.php'] as $f){$src=file_get_contents(__DIR__.'/../app/'.$f);ck(substr_count($src,'COLLATE utf8mb4_unicode_ci LIKE ?')===2,'Both customer and purchaser names use case-insensitive search: '.$f);}
if(in_array('--db',$argv,true)){
 if(!in_array($config['environment'],['test','dev'],true))throw new RuntimeException('DB smoke test restricted to local environments.');
 $s=db()->prepare("SELECT CONVERT(JSON_UNQUOTE(JSON_EXTRACT(?, '$.contact.name')) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ? AS matched");foreach(['ste','STE','tev','Steve','Set'] as $term){$s->execute([json_encode(['contact'=>['name'=>'Steve']]),'%'.$term.'%']);ck((bool)$s->fetchColumn()===($term!=='Set'),'MySQL JSON search: '.$term);}
 // Execute each register's customer/purchaser predicate against actual tables without data changes.
 foreach([['cgs_quotations','q','customer_snapshot','$.contact.name'],['cgs_sales_orders','o','order_snapshot','$.confirmed_customer.contact.name']] as [$table,$alias,$col,$path]){
 $s=db()->prepare("SELECT COUNT(*) FROM $table $alias JOIN cgs_customers c ON c.id=$alias.customer_id WHERE CONVERT(c.name USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ? OR CONVERT((CASE WHEN c.system_key='cash_sale' THEN JSON_UNQUOTE(JSON_EXTRACT($alias.$col,'$path')) ELSE NULL END) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ?");$s->execute(['%ste%','%ste%']);ck(is_numeric($s->fetchColumn()),'Live register predicate executes: '.$table);}
}
echo "$n checks passed\n";
