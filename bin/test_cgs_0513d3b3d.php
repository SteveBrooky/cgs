<?php
require_once __DIR__.'/../app/purchase_order.php';
$n=0;function ck(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);++$n;echo "PASS: $label\n";}
$a=[['variant_id'=>1,'quantity'=>100,'unit_cost'=>'12.50','instructions'=>'Keep']];$b=[['variant_id'=>1,'quantity'=>150,'unit_cost'=>'13.50'],['variant_id'=>2,'quantity'=>20,'unit_cost'=>'3.00']];$m=po_merge_targets($a,$b);
ck(count($m)===2,'New SKU added');ck($m[0]['quantity']===150,'Existing quantity increased to target, not added');ck($m[0]['unit_cost']==='12.50'&&$m[0]['instructions']==='Keep','Existing negotiated terms preserved');ck(po_merge_targets($m,$b)===$m,'Repeated merge idempotent');ck(po_merge_targets($m,$a)===$m,'Higher existing quantity retained');
try{po_merge_targets(array_map(fn($i)=>['variant_id'=>$i,'quantity'=>1],range(1,100)),[['variant_id'=>101,'quantity'=>1]]);ck(false,'Limit');}catch(InvalidArgumentException){ck(true,'100 line limit');}
ck(cgs_display_date('2026-12-03 23:18:48')==='03/12/2026 23:18:48','Local completion date');ck(!pa_permitted('10000',4275000),'Authority still enforced');
foreach(['purchase_order','procurement','fulfilment','order_completion'] as $f)ck(is_file(__DIR__.'/../app/'.$f.'.php'),$f.' included in source');echo "$n checks passed (no live database).\n";
