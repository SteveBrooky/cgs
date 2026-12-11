<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
foreach(['customers','sales','sales_order','order_amendment'] as $f)require_once __DIR__.'/../app/'.$f.'.php';
function e(mixed $x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$n=0;function ck(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException('FAIL: '.$label);$n++;echo "PASS: $label\n";}
function rejects(callable $f):bool{try{$f();return false;}catch(InvalidArgumentException){return true;}}
$old=['customer'=>['name'=>'Cash Sale','system_key'=>'cash_sale'],'contact'=>['name'=>'Jane Example'],'billing'=>['line1'=>'1 Golf Rd','city'=>'Carterton'],'delivery'=>['line1'=>'2 Golf Rd','city'=>'Carterton']];
$in=['cash_billing_line1'=>'1 Golf Rd','cash_billing_city'=>'Carterton','cash_delivery_line1'=>'3 Golf Rd','cash_delivery_city'=>'Masterton'];
$new=oa_cash_addresses($old,$in,'delivery');
ck($new['delivery']['line1']==='3 Golf Rd','Revised delivery address');
ck($old['delivery']['line1']==='2 Golf Rd','Original snapshot unchanged');
ck($new['contact']===$old['contact']&&$new['customer']===$old['customer'],'Purchaser and customer retained');
ck(so_address_key($old['billing'])===so_address_key($new['billing']),'Unchanged billing recognised');
ck(so_address_key($old['delivery'])!==so_address_key($new['delivery']),'Address change recognised');
ck(oa_cash_addresses($old,$in,'collection')['delivery']===null,'Collection removes delivery address');
ck(rejects(fn()=>oa_cash_addresses($old,[],'delivery')),'Missing amendment fields rejected');
ck(rejects(fn()=>oa_cash_addresses($old,array_replace($in,['cash_billing_city'=>'']),'delivery')),'Incomplete billing rejected');
ck(rejects(fn()=>oa_cash_addresses($old,array_replace($in,['cash_delivery_line1'=>[]]),'delivery')),'Malformed address rejected');
ck(sq_register_customer_name('Cash Sale','Jane Example')==='Cash Sale — Jane Example','Purchaser label');
ck(sq_register_customer_name('Club',null)==='Club','Ordinary customer label unchanged');
ob_start();sq_cash_address_fields($old);$html=ob_get_clean();ck(str_contains($html,'name="cash_delivery_line1"')&&str_contains($html,'value="2 Golf Rd"'),'Existing delivery address loaded');
echo "$n checks passed\n";
