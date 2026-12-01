<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/price_review.php';
function test($name,$ok){echo $name.': '.($ok?'PASS':'FAIL').PHP_EOL;if(!$ok)exit(1);}
test('Retail margin preservation',pr_suggest(12,7.92,8.77)==='13.29');
test('Trade margin preservation',pr_suggest(10,7.92,8.77)==='11.08');
test('Price decrease',pr_suggest(12,8,6)==='9.00');
test('Zero original cost',pr_suggest(12,0,8)===null);
test('Zero selling price',pr_suggest(0,8,9)===null);
test('Margin calculation',abs(pr_margin(12,7.92)-34)<0.00001);
test('Decimal shorthand',pr_money('.5')==='0.50');
test('Trade fallback',pr_money('',true)===null);
test('Zero explicit price',pr_money('0',true)==='0.00');
foreach(['-1','1.234','1e2','10000000000','NaN',''] as $bad){$ok=false;try{pr_money($bad);}catch(InvalidArgumentException $e){$ok=true;}test('Reject '.var_export($bad,true),$ok);}
$r=['event_id'=>1,'variant_id'=>1,'cost'=>'8.77','retail'=>'12.00','trade'=>null,'reviewed_at'=>null];$token=pr_token($r);$r['cost']='8.78';test('Stale cost token',$token!==pr_token($r));
