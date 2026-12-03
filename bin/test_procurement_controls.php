<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/inventory.php';require __DIR__.'/../app/purchase_order.php';
$n=0;$fail=0;function check(bool $ok,string $label):void{global $n,$fail;$n++;if(!$ok)$fail++;echo "$label: ".($ok?'PASS':'FAIL').PHP_EOL;}
function rejects(callable $f):bool{try{$f();return false;}catch(InvalidArgumentException){return true;}}
$w=['supply_mode'=>'warehouse','on_hand'=>12];$c=['reorder_point'=>20,'target_stock'=>50,'maximum_stock'=>100];
check(prc_replen($w,8,5,$c)===['projected'=>9,'replenishment'=>41],'Projected stock and target');
check(prc_replen($w,0,0,$c)['replenishment']===38,'Replenish without customer demand');
check(prc_replen($w,0,8,$c)['replenishment']===0,'At threshold no reorder');
check(prc_replen($w,30,0,$c)['replenishment']===68,'Shortage already included in target quantity');
check(prc_replen($w,0,0,null)['replenishment']===0,'Unconfigured controls preserve demand only');
check(prc_replen(['supply_mode'=>'supplier','on_hand'=>0],8,0,$c)['replenishment']===0,'Supplier-only SKU not replenished');
check(prc_replen(null,8,0,$c)['projected']===null,'Unconfigured stock not assumed');
check(prc_effective(null,null)===['minimum_qty'=>1,'pack_size'=>1],'No limits default');
check(prc_effective(['minimum_qty'=>3],['minimum_qty'=>10,'pack_size'=>5])===['minimum_qty'=>3,'pack_size'=>5],'Independent overrides');
check(prc_suggest(4,['minimum_qty'=>10,'pack_size'=>6])===12,'Minimum rounded to pack');
check(prc_suggest(41,['minimum_qty'=>10,'pack_size'=>5])===45,'Replenishment rounded to pack');
check(prc_suggest(0,['minimum_qty'=>10,'pack_size'=>5])===0,'No unsolicited purchase');
check(count(prc_line_warnings(3,['minimum_qty'=>10,'pack_size'=>5],99,$c))===3,'All line exceptions');
check(prc_line_warnings(10,['minimum_qty'=>10,'pack_size'=>5],90,$c)===[],'Exact thresholds allowed');
check(prc_line_warnings(10,['minimum_qty'=>1,'pack_size'=>1],null,$c)===[],'No warehouse maximum for nonwarehouse');
check(prc_values([],true)['reorder_point']===null,'Blank optional limits');
check(prc_values(['reorder_point'=>'0','target_stock'=>'0'],true)['target_stock']===0,'Zero stock thresholds valid');
foreach([['reorder_point'=>'10'],['reorder_point'=>'10','target_stock'=>'9'],['reorder_point'=>'10','target_stock'=>'20','maximum_stock'=>'19'],['pack_size'=>'0'],['minimum_qty'=>'1.5'],['minimum_qty'=>'1000001']] as $v)check(rejects(fn()=>prc_values($v,true)),'Reject invalid '.json_encode($v));
check(prc_values(['minimum_value'=>'250.00'],false)['minimum_value']==='250.00','Supplier minimum money');
check(rejects(fn()=>prc_values(['minimum_value'=>'-1'],false)),'Negative money rejected');
check(count(prc_value_warnings(['currency'=>'USD'],['currency'=>'USD','minimum_value'=>'250.00'],24999))===1,'Below minimum subtotal');
check(prc_value_warnings(['currency'=>'USD'],['currency'=>'USD','minimum_value'=>'250.00'],25000)===[],'Exact minimum subtotal');
check(count(prc_value_warnings(['currency'=>'NZD'],['currency'=>'USD','minimum_value'=>'250.00'],25000))===1,'Currency mismatch warning');
echo "$n tests, $fail failures\n";exit($fail?1:0);
