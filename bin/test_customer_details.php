<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../app/customers.php';require __DIR__.'/../app/customer_details.php';
$c=['name'=>'Club manager','active'=>'1','is_primary'=>'1'];$a=['label'=>'Clubhouse','line1'=>'1 Example Road','city'=>'Carterton','postcode'=>'0591','active'=>'1','billing'=>'1','delivery'=>'1','default_billing'=>'1','default_delivery'=>'1'];
function reject(string $k,array $v):bool{try{cd_validate($k,$v);return false;}catch(InvalidArgumentException $e){return true;}}
$tests=[
'Primary contact'=>fn()=>cd_validate('contact',$c)['is_primary']===1,
'Inactive clears primary'=>fn()=>cd_validate('contact',array_replace($c,['active'=>'0']))['is_primary']===0,
'Name required'=>fn()=>reject('contact',array_replace($c,['name'=>''])),
'Email optional'=>fn()=>cd_validate('contact',$c)['email']===null,
'Invalid email'=>fn()=>reject('contact',$c+['email'=>'bad']),
'Invalid flag'=>fn()=>reject('contact',array_replace($c,['active'=>'2'])),
'Both address purposes'=>fn()=>cd_validate('address',$a)['default_delivery']===1&&cd_validate('address',$a)['default_billing']===1,
'Leading zero postcode'=>fn()=>cd_validate('address',$a)['postcode']==='0591',
'Invalid postcode'=>fn()=>reject('address',array_replace($a,['postcode'=>'123'])),
'Blank postcode'=>fn()=>cd_validate('address',array_replace($a,['postcode'=>'']))['postcode']===null,
'No purpose'=>fn()=>reject('address',array_replace($a,['billing'=>'0','delivery'=>'0'])),
'Wrong default purpose'=>fn()=>reject('address',array_replace($a,['billing'=>'0'])),
'Inactive clears defaults'=>fn()=>cd_validate('address',array_replace($a,['active'=>'0']))['default_billing']===0&&cd_validate('address',array_replace($a,['active'=>'0']))['default_delivery']===0,
'City required'=>fn()=>reject('address',array_replace($a,['city'=>''])),
'Street required'=>fn()=>reject('address',array_replace($a,['line1'=>''])),
'Unknown type'=>fn()=>reject('unknown',[]),
];$fail=0;foreach($tests as $label=>$fn){try{$ok=$fn();}catch(Throwable $e){$ok=false;}echo $label.' — '.($ok?'PASS':'FAIL').PHP_EOL;$fail+=!$ok;}echo count($tests).' tests, '.$fail.' failures'.PHP_EOL;exit($fail?1:0);
