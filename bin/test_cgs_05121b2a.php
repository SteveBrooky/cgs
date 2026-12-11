<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/shop_accounts.php';
require __DIR__.'/../app/shop_checkout.php';
require __DIR__.'/../app/shop_cart.php';
function e($s):string{return htmlspecialchars((string)$s,ENT_QUOTES);}
function shop_url($p):string{return '/shop/?page='.$p;}
$n=0;function ck(bool $v,string $m):void{global $n;if(!$v)throw new RuntimeException($m);$n++;}
$a=['id'=>4,'auth_version'=>2,'customer_id'=>8,'contact_id'=>9,'name'=>'Mary','email'=>'mary@example.com','status'=>'active','customer_status'=>'active','email_verified_at'=>'2026-12-08'];
$r=['id'=>7,'label'=>'Home','recipient'=>'Mary','line1'=>'1 Road','city'=>'Masterton','postcode'=>'5810','billing'=>1,'delivery'=>1,'default_billing'=>1,'default_delivery'=>1,'delivery_instructions'=>'Reception'];
$r2=array_replace($r,['id'=>9,'label'=>'Club','line1'=>'2 Road','default_billing'=>0,'default_delivery'=>0]);
ck(co_address_equal($r,array_replace($r,['line1'=>' 1 ROAD ','line2'=>''])),'normalised duplicate');
ck(!co_address_equal($r,$r2),'different address');
ck(!co_address_equal($r,array_replace($r,['recipient'=>'Other'])),'different recipient');
ck(co_default_instructions([$r2,$r])==='Reception','default instructions');
$d=co_addresses(['delivery_choice'=>'7','same_billing'=>'1','instructions'=>'Reception'],[$r]);ck($d['billing']===$d['delivery'],'shared address snapshot');
try{co_addresses(['delivery_choice'=>'999','same_billing'=>'1'],[$r]);throw new RuntimeException('unowned ID accepted');}catch(InvalidArgumentException){$n++;}
function renderFields(array $rows,array $draft,bool $signed):string{ob_start();co_address_fields('delivery',$rows,$draft,['name'=>'Mary'],$signed);return ob_get_clean();}
$html=renderFields([$r2,$r],[],true);
ck(str_contains($html,'value="7" selected'),'default selected');
ck(strpos($html,'value="new"')>strpos($html,'value="7"'),'new option last');
ck(str_contains($html,'data-saved-address="7"'),'preview');
ck(str_contains($html,'name="delivery_save" value="1" checked'),'save default checked');
ck(str_contains($html,'name="delivery_default"'),'default control');
$html=renderFields([],[],true);ck(str_contains($html,'value="new" selected'),'no saved addresses');
$html=renderFields([],[],false);ck(!str_contains($html,'name="delivery_save"'),'guest cannot save');
$html=renderFields([$r],['delivery_choice'=>'99'],true);ck(str_contains($html,'value="new" selected'),'stale choice falls back');
$draft=co_form_draft(['action'=>'addresses','address_book'=>'1','delivery_choice'=>'new','delivery_default'=>'1']);ck($draft['delivery_save']==='0'&&$draft['delivery_default']==='1','unchecked retained');
$draft=co_form_draft(['action'=>'addresses','delivery_choice'=>'new']);ck(!isset($draft['delivery_save']),'guest registration retains default save behaviour');
$_GET=[];ob_start();co_render($a,['addresses'=>$d],[$r],['items_ready'=>true,'total'=>100],'token','',[]);$html=ob_get_clean();ck(str_contains($html,'Customer and delivery details ready'),'confirmed checkout resumes');ck(str_contains($html,'step=addresses'),'edit navigation');
$_GET=['step'=>'addresses'];ob_start();co_render($a,['addresses'=>$d],[$r],['items_ready'=>true,'total'=>100],'token','',[]);$html=ob_get_clean();ck(str_contains($html,'value="7" selected'),'confirmed saved selection restored');
echo "$n B2A checks passed (unit/rendered HTML only; live MySQL acceptance required).\n";
