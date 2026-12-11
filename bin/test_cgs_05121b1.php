<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/shop_product.php';require __DIR__.'/../app/shop_cart.php';
$n=0;function ck(bool $b,string $msg):void{global $n;if(!$b)throw new RuntimeException($msg);$n++;}
$r=['id'=>1,'retail'=>'10.00','supply_mode'=>'warehouse','on_hand'=>5,'reserved'=>2,'allow_backorders'=>1,'lead_min'=>15,'lead_max'=>20,'supplier_min'=>30,'supplier_max'=>40];
$a=shop_stock_assessment([$r],5);ck($a['available']===3&&$a['backorder']===2&&$a['status']==='backorder','partial');ck($a['lead']===[15,20],'SKU override');ck(str_contains(shop_stock_description($a),'15–20 working days'),'lead display');
$a=shop_stock_assessment([array_replace($r,['on_hand'=>0,'reserved'=>0])],5);ck($a['available']===0&&$a['backorder']===5,'full backorder');
$a=shop_stock_assessment([$r],3);ck($a['available']===3&&$a['backorder']===0&&$a['status']==='warehouse','exact stock');
$no=array_replace($r,['allow_backorders'=>0]);$a=shop_stock_assessment([$no],4);ck($a['status']==='restricted'&&$a['available']===3&&$a['shortage']===1&&$a['backorder']===0,'restricted shortage');ck(shop_stock_status([$no],3)==='warehouse','restricted but in stock');
ck(shop_stock_assessment([array_replace($r,['lead_min'=>null,'lead_max'=>null])],5)['lead']===[30,40],'supplier fallback');ck(shop_stock_assessment([array_replace($r,['lead_min'=>null,'lead_max'=>null,'supplier_min'=>null])],5)['lead']===null,'unknown lead');ck(shop_stock_assessment([array_replace($r,['lead_min'=>0,'lead_max'=>0])],5)['lead']===[0,0],'zero lead valid');
ck(shop_stock_status([array_replace($r,['supply_mode'=>'supplier'])],1)==='backorder','supplier');ck(shop_stock_status([array_replace($no,['supply_mode'=>'supplier'])],1)==='restricted','supplier restricted');ck(shop_stock_status([array_replace($r,['supply_mode'=>'custom'])],1)==='custom','custom');ck(shop_stock_status([array_replace($r,['supply_mode'=>null])],1)==='enquiry','unconfigured');
$a=shop_stock_assessment([$r+['part_quantity'=>2]],3);ck($a['available']===1&&$a['backorder']===2,'complete bundles');$a=shop_stock_assessment([$r,$r],2);ck($a['available']===1,'duplicate component demand');
$line=['kind'=>'product','id'=>1,'variant'=>1,'qty'=>2];$bundle=['kind'=>'bundle','id'=>2,'variant'=>0,'qty'=>2];$lookup=fn($l,$q)=>$l['kind']==='product'?['selected'=>$r]:['selected'=>['retail'=>'20.00'],'parts'=>[$r+['part_quantity'=>2]]];
$s=shop_cart_summary([$line,$bundle],$lookup);ck($s['items_ready']&&$s['backorder'],'shared allowed');ck($s['rows'][0]['stock']['available']===2&&$s['rows'][1]['stock']['available']===0,'no double count');ck($s['total']===6900,'price unchanged');
$lookupNo=fn($l,$q)=>$l['kind']==='product'?['selected'=>$no]:['selected'=>['retail'=>'20.00'],'parts'=>[$no+['part_quantity'=>1]]];$s=shop_cart_summary([$line,$bundle],$lookupNo);ck(!$s['items_ready']&&$s['restricted'],'shared restricted checkout gate');
$post=['kind'=>'product','id'=>'1','variant'=>'1','qty'=>'4'];try{shop_cart_change([],'add',$post,$lookupNo);ck(false,'must reject');}catch(InvalidArgumentException $e){ck(str_contains($e->getMessage(),'not permitted'),'server rejects restricted add');}
$c=shop_cart_change([],'add',$post,$lookup);ck($c['product:1:1']['qty']===4,'allows backorder add');$c=shop_cart_change($c,'update',array_replace($post,['qty'=>'3']),$lookupNo);ck($c['product:1:1']['qty']===3,'can reduce restricted quantity');
echo "$n B1 checks passed (no database writes).\n";
