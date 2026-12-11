<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../app/shop_delivery_settings.php';
$n=0;function ck(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('Failed check '.($n+1));$n++;}
function bad(callable $fn):void{try{$fn();}catch(InvalidArgumentException $e){ck(true);return;}ck(false);}
ck(sds_cents('')===null);ck(sds_cents('0')===0);ck(sds_cents('12.5')===1250);bad(fn()=>sds_cents('-1'));bad(fn()=>sds_cents('1.234'));bad(fn()=>sds_rates("58=12\n58=15"));bad(fn()=>sds_rates('abc=10'));bad(fn()=>sds_config(['courier'=>1]));bad(fn()=>sds_config(['free'=>'0']));
$s=sds_config(['courier'=>1,'split'=>1,'flat'=>'15','free'=>'100','rates'=>"58=12\n5810=9\n01=5"]);
ck(sds_courier_charge($s,'5810',5000)===900);ck(sds_courier_charge($s,'5899',5000)===1200);ck(sds_courier_charge($s,'0110',5000)===500);ck(sds_courier_charge($s,'9999',5000)===1500);ck(sds_courier_charge($s,'5810',10000)===0);ck(sds_courier_charge($s,'5810',9999)===900);ck(sds_courier_charge($s,'5810',5000)+sds_courier_charge($s,'5810',5000)===1800);ck(sds_courier_charge($s,'581',5000)===null);
$s['flat_ex_cents']=null;ck(sds_courier_charge($s,'9999',20000)===null);$s['courier_enabled']=0;ck(sds_courier_charge($s,'5810',5000)===null);ck(sds_amount(0)==='0.00');ck(sds_amount(null)==='');echo "$n C1 checks passed (no live database).\n";
