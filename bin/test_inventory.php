<?php
declare(strict_types=1);
require __DIR__.'/../app/inventory.php';
$n=0;$fails=0;
function check(string $label,bool $ok):void{global $n,$fails;$n++;if(!$ok){$fails++;echo "FAIL $label\n";}}
function reject(mixed $v,int $min=0):bool{try{iv_integer($v,$min);return false;}catch(InvalidArgumentException){return true;}}
check('zero',iv_integer('0')===0);check('whole decimal',iv_integer('18.000')===18);check('negative',reject('-1'));check('fraction',reject('1.5'));check('array',reject([]));check('too large',reject('2147483648'));check('zero demand',reject('0',1));check('empty',reject(''));
$sku=['kind'=>'sku','catalogue_id'=>'4','quantity'=>'18.000'];$bundle=['kind'=>'bundle','quantity'=>'2.000','catalogue_snapshot'=>json_encode(['parts'=>[['variant_id'=>4,'quantity'=>3],['variant_id'=>5,'quantity'=>2]]])];
check('single sku',iv_demand([$sku])['qty']===[4=>18]);check('bundle archived parts',iv_demand([$bundle])['qty']===[4=>6,5=>4]);check('combine demand',iv_demand([$sku,$bundle])['qty']===[4=>24,5=>4]);check('repeat sku',iv_demand([$sku,$sku])['qty']===[4=>36]);check('heading ignored',iv_demand([['kind'=>'heading']])===['qty'=>[],'review'=>[]]);check('comment ignored',iv_demand([['kind'=>'comment']])===['qty'=>[],'review'=>[]]);check('custom review',count(iv_demand([['kind'=>'custom']])['review'])===1);check('service review',count(iv_demand([['kind'=>'service']])['review'])===1);check('requirements review',count(iv_demand([$sku+['requirements'=>'Embroidery']])['review'])===1);check('invalid bundle reviewed',count(iv_demand([array_replace($bundle,['catalogue_snapshot'=>'{}'])])['review'])===1);check('bad JSON reviewed',count(iv_demand([array_replace($bundle,['catalogue_snapshot'=>'{'])])['review'])===1);check('fraction reviewed',count(iv_demand([array_replace($sku,['quantity'=>'1.5'])])['review'])===1);check('missing sku reviewed',count(iv_demand([array_replace($sku,['catalogue_id'=>null])])['review'])===1);check('bad bundle no partial demand',iv_demand([array_replace($bundle,['catalogue_snapshot'=>['parts'=>[['variant_id'=>4,'quantity'=>1],['variant_id'=>0,'quantity'=>1]]]])])['qty']===[]);
$l=['supply_mode'=>'warehouse','on_hand'=>30];check('remaining',iv_availability($l,10,8)['available']===12);check('shortage',iv_availability($l,20,15)['shortage']===5);check('no negative available',iv_availability($l,20,15)['available']===0);check('exact match',iv_availability($l,20,10)['shortage']===0);check('unknown distinct',iv_availability(null,1,1)['shortage']===null);check('supplier',iv_availability(['supply_mode'=>'supplier','on_hand'=>0],1,1)['status']==='Supplier order required');check('custom',iv_availability(['supply_mode'=>'custom','on_hand'=>0],1,1)['status']==='Custom production required');check('zero stock',iv_availability(['supply_mode'=>'warehouse','on_hand'=>0],2,0)['shortage']===2);
$l=['supply_mode'=>'warehouse','on_hand'=>5];
check('confirmed shortage urgent',iv_availability($l,9,0)['severity']==='urgent');
check('confirmed shortage four',iv_availability($l,9,0)['required']===4);
check('confirmed plus recorded separated',iv_availability($l,9,5)['potential']===5);
check('recorded does not inflate immediate requirement',iv_availability($l,9,5)['required']===4);
check('potential only amber',iv_availability(['supply_mode'=>'warehouse','on_hand'=>10],9,5)['severity']==='warning');
check('potential only four',iv_availability(['supply_mode'=>'warehouse','on_hand'=>10],9,5)['potential']===4);
check('supplier confirmed urgent',iv_availability(['supply_mode'=>'supplier','on_hand'=>0],9,2)['severity']==='urgent');
check('supplier recorded warning',iv_availability(['supply_mode'=>'supplier','on_hand'=>0],0,2)['severity']==='warning');
check('supplier no demand',iv_availability(['supply_mode'=>'supplier','on_hand'=>0],0,0)['severity']==='ok');
check('custom confirmed requirement',iv_availability(['supply_mode'=>'custom','on_hand'=>0],9,2)['required']===9);
check('unconfigured confirmed urgent',iv_availability(null,9,0)['severity']==='urgent');
check('unconfigured recorded warning',iv_availability(null,0,9)['severity']==='warning');
function e($value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
foreach([[5,9,0,'urgent'],[10,9,5,'warning'],[20,9,5,'ok']] as [$stock,$c,$r,$severity]){
 $html=iv_status(iv_availability(['supply_mode'=>'warehouse','on_hand'=>$stock],$c,$r));
 check('status CSS class '.$severity,str_contains($html,'iv-status--'.$severity)&&!str_contains($html,'style='));
}
$css=file_get_contents(__DIR__.'/../assets/inventory.css');
foreach(['urgent','warning','ok'] as $severity)check('stylesheet defines '.$severity,str_contains($css,'.iv-status--'.$severity));
check('external stylesheet loaded',str_contains(file_get_contents(__DIR__.'/../index.php'),'/assets/inventory.css?v='));
check('source retains search and pagination',cgs_source_query(['page'=>'inventory','tab'=>'stock','q'=>'green & red','p'=>'3'])==='page=inventory&tab=stock&q=green%20%26%20red&p=3');
check('external source rejected',cgs_source_query(['page'=>'https://example.com'])==='');
check('unknown parameters dropped',cgs_source_query(['page'=>'sales','order'=>'9','url'=>'https://example.com','order_pdf'=>'9'])==='page=sales&order=9');
check('array filter ignored',cgs_source_query(['page'=>'sales','q'=>['x']])==='page=sales');
$_GET=['page'=>'procurement','tab'=>'requirements'];
check('source link captures originating workspace',cgs_source_link('/cgs/index.php?page=sales&order=9')==='/cgs/index.php?page=sales&order=9&source=page%3Dprocurement%26tab%3Drequirements');
$_GET=['page'=>'sales','order'=>'9','source'=>'page=procurement&tab=requirements'];
check('source retained on detail navigation',cgs_keep_source('/cgs/index.php?page=sales&order=9&amend=1')==='/cgs/index.php?page=sales&order=9&amend=1&source=page%3Dprocurement%26tab%3Drequirements');
check('nested source retained',str_contains(cgs_source_query($_GET),'source=page%3Dprocurement'));
$config=['base_url'=>'/cgs'];$_GET=[];$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_REFERER']='http://localhost:8888/cgs/index.php?page=inventory&sku=4&source=page%3Dprocurement%26tab%3Drequirements';
check('source survives same application form save',cgs_source_value()==='page=procurement&tab=requirements');
$_SERVER['HTTP_REFERER']='http://localhost:8888/cgs_test/index.php?source=page%3Dprocurement';check('other application path ignored',cgs_source_value()==='');
check('sales order assessment alignment class',str_contains($css,'.iv-order-numbers')&&str_contains(file_get_contents(__DIR__.'/../app/inventory.php'),'class="iv-order-numbers"'));
echo "$n tests, $fails failures\n";exit($fails?1:0);
