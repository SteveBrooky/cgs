<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/shop_catalogue.php';
require __DIR__.'/../app/shop_product.php';
require __DIR__.'/../app/security.php';
$n=0;function ck(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
foreach(['1','4294967295'] as $x)ck(shop_detail_id($x)===(int)$x,'valid id');
foreach(['0','-1','1.2','1 OR 1=1','4294967296','0001',['1'],null] as $x)ck(shop_detail_id($x)===0,'invalid id');
foreach(['1','9999'] as $x)ck(shop_detail_quantity($x)===(int)$x,'valid qty');
foreach(['0','10000','-1','2.5','1e2',['1'],null] as $x)ck(shop_detail_quantity($x)===0,'invalid qty');
$r=['id'=>2,'name'=>'Red flag','variant_options'=>'{"Colour":"Red","Attachment":"Tube-Lock"}','supply_mode'=>'warehouse','on_hand'=>20,'reserved'=>12];
ck(shop_detail_options($r)==='Colour: Red · Attachment: Tube-Lock','options');
ck(shop_detail_options(array_replace($r,['variant_options'=>'invalid']))==='Red flag','invalid options fallback');
ck(shop_detail_select([$r],0)===$r,'default option');ck(shop_detail_select([$r],2)===$r,'exact option');ck(shop_detail_select([$r],3)===null,'unrelated option');ck(shop_detail_select([],0)===null,'empty options');
ck(shop_detail_free($r)===8,'free stock');ck(shop_detail_free(array_replace($r,['reserved'=>25]))===0,'overreserved');
ck(str_contains(shop_detail_availability([$r],8),'currently available'),'available');ck(str_contains(shop_detail_availability([$r],9),'backorder'),'short');
ck(str_contains(shop_detail_availability([array_replace($r,['supply_mode'=>'supplier'])],1),'Supplier'),'supplier');
ck(str_contains(shop_detail_availability([array_replace($r,['supply_mode'=>'custom'])],1),'Custom'),'custom');
ck(shop_detail_availability([array_replace($r,['supply_mode'=>null])],1)==='Availability on enquiry','unconfigured');
ck(shop_detail_availability([],1)==='Availability on enquiry','empty set');
ck(str_contains(shop_detail_availability([$r+['part_quantity'=>4]],2),'currently available'),'bundle sufficient');
ck(str_contains(shop_detail_availability([$r+['part_quantity'=>4]],3),'backorder'),'bundle insufficient');
ck(str_contains(shop_detail_availability([$r,array_replace($r,['reserved'=>20])],1),'backorder'),'all components required');
ck(shop_detail_price('20.00',3)===['unit'=>'$23.00 incl. GST','ex'=>'$20.00 ex GST','total'=>'$69.00 incl. GST'],'GST');
ck(shop_detail_price('0.01',10)['total']==='$0.12 incl. GST','extended rounding');
ck(shop_detail_price('0',1)['unit']==='Price on enquiry','no price');
foreach(['id','variant','qty','kind'] as $k)ck(!cgs_shop_query_valid([$k=>['1']]),'reject array '.$k);
ck(!cgs_shop_query_valid(['qty'=>'10000']),'quantity length');
ck(cgs_shop_query_valid(['page'=>'detail','kind'=>'product','id'=>'1','variant'=>'2','qty'=>'3']),'valid detail route');
echo "$n product detail checks passed. No database writes performed.\n";
