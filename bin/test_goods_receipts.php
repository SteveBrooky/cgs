<?php
declare(strict_types=1);
require_once __DIR__.'/../app/inventory.php';
require_once __DIR__.'/../app/delivery_forecast.php';
$n=0;
function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException('FAIL: '.$name);$n++;echo 'PASS: '.$name.PHP_EOL;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException $e){check(true,$name);return;}check(false,$name);}
$lines=[['variant_id'=>2,'quantity'=>10,'sku'=>'FLAG-A','description'=>'Flag A'],['variant_id'=>7,'quantity'=>5,'sku'=>'FLAG-B','description'=>'Flag B']];
$p=gr_plan($lines,[],['receipt_mode'=>'full']);check($p[2]['accepted']===10&&$p[7]['accepted']===5,'Full receipt of all lines');
$p=gr_plan($lines,[2=>4],['receipt_mode'=>'full']);check($p[2]['accepted']===6&&$p[7]['accepted']===5,'Full receipt of remaining quantities only');
$p=gr_plan($lines,[],['receipt_mode'=>'partial','accepted'=>[2=>3]]);check(count($p)===1&&$p[2]['accepted']===3,'Single partial line');
$p=gr_plan($lines,[2=>3],['receipt_mode'=>'partial','accepted'=>[2=>4,7=>2],'damaged'=>[2=>1],'missing'=>[7=>1]]);check($p[2]['accepted']===4&&$p[2]['damaged']===1&&$p[7]['missing']===1,'Multi-line receipt with discrepancies');
$p=gr_plan($lines,[],['receipt_mode'=>'partial','damaged'=>[2=>2],'missing'=>[7=>1]]);check($p[2]['accepted']===0&&$p[7]['accepted']===0,'Discrepancy-only receipt');
check(array_column(gr_remaining($lines,[2=>4,7=>2]),'quantity')===[6,3],'Incoming stock reflects accepted units only');
check(gr_remaining($lines,[2=>10,7=>5])===[],'All lines complete');
check(array_column(gr_remaining($lines,[2=>10]),'variant_id')===[7],'Completed lines excluded from incoming');
reject(fn()=>gr_plan($lines,[2=>9],['receipt_mode'=>'partial','accepted'=>[2=>2]]),'Reject cumulative over-receipt');
reject(fn()=>gr_plan($lines,[],['receipt_mode'=>'partial','accepted'=>[2=>9],'damaged'=>[2=>2]]),'Reject combined over-receipt');
reject(fn()=>gr_plan($lines,[],['receipt_mode'=>'partial','accepted'=>[2=>-1]]),'Reject negative quantity');
reject(fn()=>gr_plan($lines,[],['receipt_mode'=>'partial','accepted'=>[2=>'1.5']]),'Reject fractional quantity');
reject(fn()=>gr_plan($lines,[],['receipt_mode'=>'partial','accepted'=>[99=>1]]),'Reject unknown SKU');
reject(fn()=>gr_plan($lines,[],['receipt_mode'=>'partial']),'Reject empty receipt');
reject(fn()=>gr_plan($lines,[],['receipt_mode'=>'full','damaged'=>[2=>1]]),'Reject full mode with discrepancies');
reject(fn()=>gr_plan($lines,[],['receipt_mode'=>'unknown']),'Reject invalid receipt mode');
reject(fn()=>gr_plan($lines,[],['receipt_mode'=>'partial','accepted'=>'bad']),'Reject malformed quantity array');
check(iv_availability(['supply_mode'=>'warehouse','on_hand'=>4],10,0,6)['required']===0,'Received and incoming quantities cover demand without duplication');
$x=['today'=>'2026-12-03','quantity'=>10,'demand'=>0,'reserved'=>0,'mode'=>'warehouse','stock'=>0,'incoming'=>[['id'=>1,'expected_date'=>'2026-12-10','quantity'=>10]],'lead'=>[5,5],'warehouse'=>[0,0],'transit'=>[0,0]];
$a=df_forecast($x);check($a['stock_qty']===0&&$a['incoming_qty']===10&&$a['dispatch'][0]==='2026-12-10','Forecast before receipt');
$x['stock']=4;$x['incoming'][0]['quantity']=6;$a=df_forecast($x);check($a['stock_qty']===4&&$a['incoming_qty']===6&&$a['dispatch'][0]==='2026-12-10','Forecast after partial receipt');
$x['stock']=10;$x['incoming']=[];$a=df_forecast($x);check($a['stock_qty']===10&&$a['incoming_qty']===0&&$a['dispatch'][0]==='2026-12-03','Forecast after final receipt');
check(gr_code(42)==='GR-00042','Receipt reference format');
echo "$n goods receipt checks passed. No database writes performed.".PHP_EOL;
