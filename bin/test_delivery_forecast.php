<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/inventory.php';require __DIR__.'/../app/procurement.php';
$n=0;$fail=0;function check(bool $ok,string $label):void{global $n,$fail;$n++;if(!$ok)$fail++;echo "$label: ".($ok?'PASS':'FAIL').PHP_EOL;}
$x=['today'=>'2026-12-04','closed'=>['2026-12-07'],'quantity'=>9,'demand'=>0,'reserved'=>0,'mode'=>'warehouse','stock'=>5,'incoming'=>[],'lead'=>[2,3],'warehouse'=>[1,2],'transit'=>[1,2],'custom'=>false,'artwork_ready'=>false,'custom_days'=>null,'incomplete'=>0];
function f(array $changes=[]):array{global $x;return df_forecast(array_replace($x,$changes));}
check(df_add('2026-12-04',1,['2026-12-07'])==='2026-12-08','Weekend and closure skipped');
check(df_add('2026-12-05',0,[])==='2026-12-07','Zero duration on weekend');
check(df_calendar("2026-12-07\n2026-12-07, 2026-12-25")===['2026-12-07','2026-12-25'],'Closure deduplication');
try{df_calendar('2026-02-30');check(false,'Invalid closure');}catch(InvalidArgumentException){check(true,'Invalid closure');}
check(f()['stock_qty']===5 && f()['new_qty']===4,'Partial warehouse supply');
check(f()['dispatch']===['2026-12-10','2026-12-14'],'Supplier plus processing');
check(f()['delivery']===['2026-12-11','2026-12-16'],'Transit added');
check(f(['quantity'=>5,'lead'=>null])['dispatch']===['2026-12-08','2026-12-09'],'In-stock no supplier lead needed');
check(f(['demand'=>5])['stock_qty']===0,'Existing demand consumes stock');
check(f(['reserved'=>5])['stock_qty']===0,'Reservation safety');
check(f(['demand'=>5,'reserved'=>5])['new_qty']===9,'No double-count reservation');
$r=[['id'=>1,'expected_date'=>'2026-12-09','quantity'=>4]];
check(f(['incoming'=>$r])['incoming_qty']===4,'Dated incoming used');
check(f(['incoming'=>$r])['new_qty']===0,'No unnecessary new procurement');
check(f(['incoming'=>$r,'demand'=>4])['incoming_qty']===4&&f(['incoming'=>$r,'demand'=>4])['new_qty']===4,'Competing demand consumes supply');
check(f(['incoming'=>[['id'=>1,'expected_date'=>null,'quantity'=>4]]])['dispatch']===null,'Unknown incoming date');
check(f(['incoming'=>[['id'=>1,'expected_date'=>'2026-12-03','quantity'=>4]]])['dispatch']===null,'Overdue incoming not promised');
check(f(['lead'=>null])['delivery']===null,'Unknown supplier duration');
check(f(['warehouse'=>null])['dispatch']===null,'Unknown warehouse duration');
check(f(['transit'=>null])['dispatch']!==null&&f(['transit'=>null])['delivery']===null,'Unknown transit preserves dispatch');
check(f(['custom'=>true,'custom_days'=>[2,3]])['dispatch']===null,'Artwork not approved');
check(f(['custom'=>true,'custom_days'=>[2,3],'artwork_ready'=>true])['dispatch']===['2026-12-14','2026-12-17'],'Customisation added');
check(f(['mode'=>'custom'])['dispatch']===null,'Custom supply manual');
check(f(['mode'=>'supplier'])['stock_qty']===0,'Supplier mode not physical stock');
check(f(['incomplete'=>1])['dispatch']===null,'Incomplete open demand prevents promise');
$holiday=['2026-12-25','2026-12-28','2027-01-01','2027-01-04'];
check(df_add('2026-12-03',19,$holiday)==='2027-01-05','19 working days across year end');
check(df_add('2026-12-03',25,$holiday)==='2027-01-13','25 working days across year end');
check(f(['today'=>'2026-12-03','closed'=>$holiday,'quantity'=>150,'stock'=>0,'lead'=>[19,25]])['dispatch']===['2027-01-06','2027-01-15'],'150 units year-end dispatch range');
require __DIR__.'/../app/sales_delivery.php';
$incoming=[['id'=>8,'expected_date'=>'2027-01-10','quantity'=>75],['id'=>9,'expected_date'=>'2027-01-20','quantity'=>150]];
$base=['today'=>'2026-12-03','closed'=>[],'stock'=>36,'demand'=>27,'incoming'=>$incoming,'warehouse'=>[1,3],'transit'=>[1,3],'lead'=>[19,25]];
foreach([10=>[1,0],84=>[75,0],85=>[75,1],150=>[75,66],235=>[75,150]] as $quantity=>$used){$f=f($base+['quantity'=>$quantity]);check(array_column($f['supply_rows'],'used')===$used,'F2 quantity '.$quantity.' per-PO allocation');check($f['stock_qty']+$f['incoming_qty']+$f['new_qty']+$f['unconfirmed_qty']===$quantity,'F2 quantity '.$quantity.' reconciles');}
$f=f($base+['quantity'=>150]);check($f['dispatch']===['2027-01-21','2027-01-25']&&$f['delivery']===['2027-01-22','2027-01-28'],'Actual F2 forecast dates unchanged');
check(array_column($f['supply_rows'],'balance')===[0,84],'F2 remaining PO quantities');
$f=f(['quantity'=>8,'stock'=>0,'demand'=>3,'incoming'=>[['id'=>1,'expected_date'=>'2026-12-09','quantity'=>10]]]);check($f['supply_rows'][0]['available']===7&&$f['supply_rows'][0]['prior']===3&&$f['supply_rows'][0]['used']===7&&$f['new_qty']===1,'Existing demand reduces PO availability');
$f=f(['quantity'=>5,'stock'=>0,'incoming'=>[['id'=>1,'expected_date'=>null,'quantity'=>10]]]);check($f['supply_rows'][0]['available']===null&&$f['supply_rows'][0]['used']===0&&$f['unconfirmed_qty']===5,'Unknown arrivals not shown as dated supply');
$orders=[['id'=>1,'status'=>'confirmed','date'=>'2026-12-10','qty'=>10],['id'=>2,'status'=>'confirmed','date'=>'2026-12-12','qty'=>10],['id'=>3,'status'=>'recorded','date'=>'2026-12-01','qty'=>10]];
$ctx=df_order_context($orders,[1=>2,2=>3,3=>1],$orders[1],10);check($ctx===['stock'=>7,'demand'=>8,'reserved'=>0,'own_reserved'=>3],'Priority excludes own demand and protects other reservations');
$f=f(array_replace($ctx,['quantity'=>10,'incoming'=>[['id'=>1,'expected_date'=>'2026-12-09','quantity'=>15]]]));check($f['stock_qty']===3&&$f['supply_rows'][0]['prior']===4&&$f['supply_rows'][0]['used']===7,'Own reservations protected against earlier unreserved demand');
$ctx1=df_order_context($orders,[],$orders[0],0);$ctx2=df_order_context($orders,[],$orders[1],0);$r=[['id'=>1,'expected_date'=>'2026-12-09','quantity'=>15]];
$f1=f(array_replace($ctx1,['quantity'=>10,'incoming'=>$r]));$f2=f(array_replace($ctx2,['quantity'=>10,'incoming'=>$r]));check($f1['incoming_qty']===10&&$f2['incoming_qty']===5,'Two orders do not reuse same incoming units');
check(df_order_context($orders,[],$orders[2],0)['demand']===20,'Confirmed orders before recorded order');
check(sd_window([['2027-01-01','2027-01-05'],['2027-01-04','2027-01-06']])===['2027-01-04','2027-01-06'],'Whole order latest component date');
check(sd_window([['2027-01-01','2027-01-05'],null])===null,'Unknown component prevents complete forecast');
check(sd_risk(['2027-01-04','2027-01-06'],'2027-01-04')==='At risk','Promise overlaps forecast');
check(sd_risk(['2027-01-04','2027-01-06'],'2027-01-03')==='Late forecast','Promise precedes forecast');
check(sd_risk(['2027-01-04','2027-01-06'],'2027-01-06')==='On track','Promise covers forecast');
check(sd_risk(null,'2027-01-06')==='To be confirmed','Unknown forecast risk');
echo "$n tests, $fail failures\n";exit($fail?1:0);
