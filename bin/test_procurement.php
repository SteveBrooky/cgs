<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/inventory.php';require __DIR__.'/../app/procurement.php';
$n=0;$fail=0;function check(bool $ok,string $label):void{global $n,$fail;$n++;if(!$ok)$fail++;echo "$label: ".($ok?'PASS':'FAIL').PHP_EOL;}
function rejects(callable $f):bool{try{$f();return false;}catch(InvalidArgumentException){return true;}}
check(pc_range([],'lead')===null,'Unknown remains null');
check(pc_range(['lead_min'=>'0','lead_max'=>'0'],'lead')===[0,0],'Zero valid');
check(pc_range(['lead_min'=>'15','lead_max'=>'20'],'lead')===[15,20],'Working day range');
foreach([['','5'],['3',''],['5','3'],['-1','3'],['1.5','3'],['0','731']] as [$a,$b])check(rejects(fn()=>pc_range(['lead_min'=>$a,'lead_max'=>$b],'lead')),'Invalid range rejected '.json_encode([$a,$b]));
$s=['lead_min'=>15,'lead_max'=>20];$v=['lead_min'=>25,'lead_max'=>30];
check(pc_effective($v,$s)===['range'=>[25,30],'source'=>'SKU override'],'SKU overrides supplier');
check(pc_effective(null,$s)===['range'=>[15,20],'source'=>'Supplier default'],'Supplier inherited');
check(pc_effective(['lead_min'=>0,'lead_max'=>0],$s)['range']===[0,0],'Zero override inherited correctly');
check(pc_effective(null,null)['range']===null,'Unknown not invented');
check(pc_days(null)==='Lead time to be confirmed','Unknown wording');
check(pc_days([1,2])==='1–2 working days','Range wording');
$w=['supply_mode'=>'warehouse','on_hand'=>5];
check(pc_requirement($w,true,true,9,0)===['type'=>'purchase','required'=>4,'potential'=>0],'Confirmed shortage');
check(pc_requirement($w,true,true,9,5)['potential']===5,'Additional potential separated');
check(pc_requirement($w,true,true,4,3)['potential']===2,'Recorded shortage only');
check(pc_requirement($w,true,true,4,0)['required']===0,'Covered stock');
check(pc_requirement($w,true,false,9,0)['type']==='review','Missing supplier review');
check(pc_requirement($w,false,true,9,0)['type']==='review','Inactive SKU review');
check(pc_requirement(null,true,true,9,0)['required']===null,'Unconfigured stock not assumed zero');
check(pc_requirement(['supply_mode'=>'supplier','on_hand'=>0],true,true,9,5)===['type'=>'purchase','required'=>9,'potential'=>5],'Supplier demand');
check(pc_requirement(['supply_mode'=>'custom','on_hand'=>0],true,true,9,5)['type']==='production','Production separate');
echo "$n tests, $fail failures\n";exit($fail?1:0);
