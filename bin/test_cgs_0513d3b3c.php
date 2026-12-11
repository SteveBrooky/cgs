<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/fulfilment.php';
$n=0;function ck(bool $ok,string $msg):void{global $n;if(!$ok)throw new RuntimeException($msg);++$n;echo "PASS: $msg\n";}
$r=['id'=>2,'status'=>'confirmed','required_date'=>'2026-12-15'];$i=['id'=>1,'sku'=>'TEST','active'=>true,'mode'=>'warehouse','reserved'=>150,'free'=>0,'needed'=>250,'on_hand'=>150];$a=['items'=>[$i]];$d=['orders'=>[],'incomplete'=>0];
ck(ff_supply_requirements($r,$a,$d,[],[])[1]['purchase']===100,'150 reserved of 250 leaves 100');
ck(ff_supply_requirements($r,$a,$d,[1=>40],[])[1]['purchase']===60,'Issued incoming deducted');
ck(ff_supply_requirements($r,$a,$d,[1=>100],[])[1]['purchase']===0,'No uncovered shortage');
ck(ff_supply_requirements($r,$a,['incomplete'=>1],[],[])===[],'Incomplete demand blocks preparation');
ck(ff_supply_requirements(array_replace($r,['status'=>'recorded']),$a,$d,[],[])===[],'Unconfirmed order excluded');
ck(ff_supply_requirements($r+['dispatched_at'=>'2026-12-10'],$a,$d,[],[])===[],'Dispatched excluded');
$d['orders'][1]=[['id'=>1,'status'=>'confirmed','date'=>'2026-12-14','qty'=>50]];
ck(ff_supply_requirements($r,$a,$d,[1=>80],[])[1]['purchase']===70,'Earlier demand consumes incoming');
ck(ff_supply_requirements($r,$a,$d,[1=>80],[1=>[1=>50]])[1]['purchase']===20,'Earlier reservations not double counted');
ck(ff_supply_requirements($r,['items'=>[array_replace($i,['mode'=>'custom'])]],$d,[],[])===[],'Custom production excluded');
ck(ff_supply_requirements($r,['items'=>[array_replace($i,['active'=>false])]],$d,[],[])===[],'Inactive SKU excluded');
ck(ff_supply_requirements($r,['items'=>[array_replace($i,['needed'=>100,'reserved'=>0,'on_hand'=>0])]],['orders'=>[]],[],[])[1]['purchase']===100,'Remaining demand after partial dispatch');
echo "$n checks passed (pure PHP, no live database).\n";
