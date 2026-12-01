<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/customers.php';
$base=['name'=>'Example Golf Club','customer_type_id'=>'1','email'=>'','phone'=>'','nzbn'=>'','status'=>'active'];
$fail=0;$count=0;
function ct(string $label,callable $test):void{global $fail,$count;$count++;try{$ok=$test()===true;}catch(Throwable $e){$ok=false;}echo $label.' — '.($ok?'PASS':'FAIL').PHP_EOL;if(!$ok)$fail++;}
function rejected(array $v):bool{try{cu_validate($v);return false;}catch(InvalidArgumentException $e){return true;}}
ct('Automatic code',fn()=>cu_code(1)==='CGS-00001');
ct('Large code not truncated',fn()=>cu_code(100000)==='CGS-100000');
ct('Minimal customer',fn()=>cu_validate($base)===[1,'Example Golf Club',null,null,null,'active']);
ct('Valid email',fn()=>cu_validate(array_replace($base,['email'=>'club@example.com']))[2]==='club@example.com');
ct('Invalid email',fn()=>rejected(array_replace($base,['email'=>'not email'])));
ct('Blank name',fn()=>rejected(array_replace($base,['name'=>'  '])));
ct('Unicode name',fn()=>cu_validate(array_replace($base,['name'=>'Te Māra Golf']))[1]==='Te Māra Golf');
ct('Overlong name',fn()=>rejected(array_replace($base,['name'=>str_repeat('ā',201)])));
ct('NZBN format accepted',fn()=>cu_validate(array_replace($base,['nzbn'=>'9429000000000']))[4]==='9429000000000');
ct('NZBN bad length',fn()=>rejected(array_replace($base,['nzbn'=>'123'])));
ct('NZBN non digits',fn()=>rejected(array_replace($base,['nzbn'=>'942900000000x'])));
ct('Inactive customer',fn()=>cu_validate(array_replace($base,['status'=>'inactive']))[5]==='inactive');
ct('Hold customer',fn()=>cu_validate(array_replace($base,['status'=>'hold']))[5]==='hold');
ct('Invalid status',fn()=>rejected(array_replace($base,['status'=>'deleted'])));
ct('Invalid type',fn()=>rejected(array_replace($base,['customer_type_id'=>'0'])));
ct('Array input rejected',fn()=>rejected(array_replace($base,['name'=>['bad']])));
ct('Control characters rejected',fn()=>rejected(array_replace($base,['name'=>"Bad\nName"])));
ct('Whitespace trimmed',fn()=>cu_validate(array_replace($base,['name'=>'  Club  ']))[1]==='Club');
ct('Phone preserved',fn()=>cu_validate(array_replace($base,['phone'=>'+64 6 123 4567']))[3]==='+64 6 123 4567');
ct('Commercial values cannot be changed through validator',fn()=>cu_validate($base+['pricing_entitlement'=>'trade','payment_arrangement'=>'account'])===cu_validate($base));
echo "$count tests, $fail failures\n";exit($fail?1:0);
