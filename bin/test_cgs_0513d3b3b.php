<?php
declare(strict_types=1);
require __DIR__.'/../app/fulfilment.php';
$n=0;function ck(bool $ok,string $msg):void{global $n;if(!$ok)throw new RuntimeException($msg);++$n;echo "PASS: $msg\n";}
$r=['id'=>2,'status'=>'confirmed','required_date'=>'2026-12-15'];$a=['authorised'=>false,'blockers'=>[],'release'=>[],'checks'=>array_fill_keys(['Order','Payment','Stock','Production','Delivery details'],[true,'OK'])];
ck(ff_ready_release($r,$a)&&!ff_ready_dispatch($r,$a),'Awaiting release only');
$b=array_replace($a,['authorised'=>true]);ck(!ff_ready_release($r,$b)&&ff_ready_dispatch($r,$b),'Authorised dispatch only');
foreach(['Payment','Stock','Production','Delivery details','Release hold'] as $block){$b=array_replace($a,['blockers'=>[$block]]);ck(!ff_ready_release($r,$b)&&!ff_ready_dispatch($r,$b),$block.' prevents both queues');}
ck(!ff_ready_release(array_replace($r,['status'=>'recorded']),$a),'Recorded excluded');ck(!ff_ready_release($r+['dispatched_at'=>'2026-12-10'],$a),'Dispatched excluded');ck(!ff_ready_release($r,['blockers'=>[]]),'Missing assessment excluded');
$item=['id'=>1,'active'=>true,'mode'=>'warehouse','reserved'=>150,'free'=>0,'needed'=>250,'on_hand'=>150];$a['items']=[$item];$d=['orders'=>[],'incomplete'=>0];
ck(ff_supply_queue($r,$a,$d,[1=>100],[])==='waiting_stock','Incoming covers shortage');ck(ff_supply_queue($r,$a,$d,[1=>99],[])==='purchase_stock','Shortfall requires purchase');ck(ff_ready_release($r,$a)&&ff_supply_queue($r,$a,$d,[],[])==='purchase_stock','Split may occupy both queues');
$d['orders'][1]=[['id'=>1,'status'=>'confirmed','date'=>'2026-12-14','qty'=>100]];ck(ff_supply_queue($r,$a,$d,[1=>100],[])==='purchase_stock','Earlier unallocated demand consumes incoming');ck(ff_supply_queue($r,$a,$d,[1=>200],[])==='waiting_stock','Incoming covers earlier demand and this order');
ck(ff_supply_queue($r,$a,['incomplete'=>1],[],[])==='','Incomplete demand avoids unreliable queue');
ck(ff_workflow($r,$a,[])[1][0]==='Authorise release','Next action release');ck(ff_workflow($r,array_replace($a,['authorised'=>true]),[])[1][0]==='Dispatch goods','Next action dispatch');ck(ff_workflow($r,$a,['complete'=>true])[1][0]==='Order operationally completed','Completed workflow');
ck(ff_workflow($r,array_replace($a,['blockers'=>['Release hold']]),[])[1][0]==='Review release hold','Hold next action');echo "$n checks passed (no live database).\n";
