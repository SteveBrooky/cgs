<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
foreach(['shop_accounts','shop_checkout','shop_cart','catalogue','supplier_promotion'] as $f)require_once __DIR__.'/../app/'.$f.'.php';
function e($s):string{return htmlspecialchars((string)$s,ENT_QUOTES);}
function shop_url($p):string{return '/shop/?page='.$p;}
$n=0;function ck(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
$g=['name'=>'Steve','email'=>'steve@example.com','phone'=>'','organisation'=>''];
$address=co_addresses(['delivery_choice'=>'new','delivery_recipient'=>'Steve','delivery_line1'=>'12 Road','delivery_city'=>'Carterton','delivery_postcode'=>'5713','same_billing'=>'1'],[]);
$d=['identity'=>'guest','guest'=>$g,'addresses'=>$address];$ready=['items_ready'=>true,'total'=>100];
ck(co_stage(null,null,[],$ready,'prepared')==='details','no guest skip');
ck(co_stage(null,$g,[],$ready,'prepared')==='addresses','no address skip');
ck(co_stage(null,$g,$d,$ready,null)==='prepared','resume confirmed');
ck(co_stage(null,$g,$d,$ready,'details')==='details','back to details');
ck(co_stage(null,$g,$d,$ready,'addresses')==='addresses','back to addresses');
ck(co_stage(null,$g,$d,$ready,['bad'])==='addresses','invalid step safe');
ck(co_stage(null,$g,$d,['items_ready'=>false],'prepared')==='cart','cart blocked');
$a=['id'=>1,'auth_version'=>1,'customer_id'=>2,'contact_id'=>3,'name'=>'Steve','email'=>'steve@example.com','status'=>'active','customer_status'=>'active','email_verified_at'=>'2026-12-09'];
ck(co_stage($a,$g,[],$ready,'details')==='addresses','account no redundant guest step');
$_GET=[];ob_start();co_render(null,$d,[],$ready,'token','',[]);$html=ob_get_clean();
ck(str_contains($html,'aria-label="Checkout progress"'),'progress nav');
ck(substr_count($html,'aria-current="step"')===1,'single current step');
ck(str_contains($html,'step=details')&&str_contains($html,'step=addresses'),'completed links');
ck(!str_contains($html,'step=payment')&&str_contains($html,'step=delivery'),'C2 delivery reachable; payment unavailable');
$s=['cart'=>[['id'=>1]],'checkout'=>$d];co_cart_changed($s);
ck($s['checkout']['addresses']===$address,'cart change retains address');
ck(co_stage(null,$g,$s['checkout'],$ready,'prepared')==='addresses','cart change requires review');
$_GET=['step'=>'prepared'];ob_start();co_render(null,$s['checkout'],[],$ready,'token','',[]);$html=ob_get_clean();
ck(str_contains($html,'12 Road')&&str_contains($html,'Your cart changed'),'retained fields and message');
$s['cart']=[];co_cart_changed($s);ck(!isset($s['checkout']),'empty cart clears details');
ck(sp_bulk_amount(['bulk_freight'=>''],'freight')==='0','blank freight zero');
ck(sp_bulk_amount([],'other')==='0','missing other zero');
ck(sp_bulk_amount(['bulk_other'=>'0'],'other')==='0','explicit zero retained');
ck(sp_bulk_amount(['bulk_freight'=>'12.50'],'freight')==='12.50','nonzero retained');
ck(sp_bulk_amount(['bulk_retail'=>''],'retail')===null,'blank price not zero');
try{sp_bulk_amount(['bulk_other'=>'-1'],'other');throw new RuntimeException('negative accepted');}catch(InvalidArgumentException){$n++;}
ck(str_contains(file_get_contents(__DIR__.'/../app/inventory.php'),'value="<?=e($r[\'on_hand\']??\'\')?>"'),'actual stock zero not removed');
echo "$n B2B checks passed (no live database).\n";
