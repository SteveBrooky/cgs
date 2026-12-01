<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/price_review.php';require __DIR__.'/../app/commercial_pricing.php';
function check($n,$ok){echo "$n: ".($ok?'PASS':'FAIL').PHP_EOL;if(!$ok)exit(1);}
$m=['business:0'=>['retail_target'=>'40.00','trade_target'=>'25.00'],'category:2'=>['retail_target'=>'45.00','trade_target'=>null],'product:3'=>['retail_target'=>null,'trade_target'=>'20.00']];
check('No default imposed',cp_targets([],2,3)===['retail'=>null,'trade'=>null]);
check('Business fallback',cp_targets($m,0,0)===['retail'=>'40.00','trade'=>'25.00']);
check('Independent inheritance',cp_targets($m,2,3)===['retail'=>'45.00','trade'=>'20.00']);
check('Blank target inherits',cp_target('')===null);check('Zero target',cp_target('0')==='0.00');check('Valid maximum',cp_target('99.99')==='99.99');
foreach(['100','-1','1.234','NaN'] as $v){$ok=false;try{cp_target($v);}catch(InvalidArgumentException $e){$ok=true;}check('Reject '.$v,$ok);}
$r=['kind'=>'sku','id'=>1,'event_id'=>null,'old_landed'=>'8.77','cost'=>'8.77','retail'=>'12.00','trade'=>null,'targets'=>['retail'=>'40.00','trade'=>'25.00'],'ready'=>true];
check('Below target',cp_exception($r));$r['targets']=['retail'=>'20.00','trade'=>'20.00'];check('Trade fallback margin',!cp_exception($r));$r['trade']='8.00';check('Below cost',cp_exception($r));$t=cp_token($r);$r['cost']='9.00';check('Stale cost',$t!==cp_token($r));$t=cp_token($r);$r['targets']['trade']='25.00';check('Stale target',$t!==cp_token($r));$t=cp_token($r);$r['event_id']=2;check('New supplier event',$t!==cp_token($r));
