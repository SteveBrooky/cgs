<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/shop_product.php';require __DIR__.'/../app/shop_cart.php';
$n=0;function ck(bool $ok,string $msg):void{global $n;if(!$ok)throw new RuntimeException($msg);$n++;}
function rejects(callable $f,string $msg):void{try{$f();}catch(InvalidArgumentException $e){ck(true,$msg);return;}ck(false,$msg);}
$lookup=static fn(array $l,int $q):?array=>($l['kind']==='product'&&$l['id']===1&&$l['variant']===2)||($l['kind']==='bundle'&&$l['id']===2)?['selected'=>['retail'=>'20.00','id'=>2,'supply_mode'=>'warehouse','on_hand'=>100,'reserved'=>0],'parts'=>[['id'=>2,'supply_mode'=>'warehouse','on_hand'=>100,'reserved'=>0,'part_quantity'=>1]]]:null;
$p=['kind'=>'product','id'=>'1','variant'=>'2','qty'=>'3','price'=>'0.01'];$key='product:1:2';
$c=shop_cart_change([],'add',$p,$lookup);ck($c[$key]['qty']===3,'add');ck(!isset($c[$key]['price']),'ignore client price');
$c=shop_cart_change($c,'add',$p,$lookup);ck($c[$key]['qty']===6,'merge');
$c=shop_cart_change($c,'update',$p,$lookup);ck($c[$key]['qty']===3,'update');
$s=shop_cart_summary($c,$lookup);ck($s['ex']===6000,'database price');ck($s['gst']===900,'gst');ck($s['total']===6900,'gross');ck($s['count']===3,'count');ck(!$s['blocked'],'available');
$s=shop_cart_summary($c,static fn()=>['selected'=>['retail'=>'21.00']]);ck($s['ex']===6300,'reprice');
$s=shop_cart_summary($c,static fn()=>null);ck($s['blocked']&&$s['total']===0&&count($s['rows'])===1,'inactive retained');
$s=shop_cart_summary($c,static fn()=>['selected'=>['retail'=>'0.00']]);ck($s['blocked'],'unpriced retained');
ck(shop_cart_change($c,'remove',$p,$lookup)===[],'remove');ck(shop_cart_change($c,'clear',[],$lookup)===[],'clear');
$b=['kind'=>'bundle','id'=>'2','qty'=>'2'];$bc=shop_cart_change($c,'add',$b,$lookup);ck(isset($bc['bundle:2:0']),'bundle');ck(shop_cart_summary($bc,$lookup)['count']===5,'mixed count');
foreach(['0','-1','2.5','1e3','10000',[],null] as $bad)rejects(fn()=>shop_cart_change($c,'add',array_replace($p,['qty'=>$bad]),$lookup),'bad quantity');
foreach([['kind'=>'service'],['id'=>'0'],['variant'=>'3'],['variant'=>[]],['id'=>['1']],['kind'=>[]],['kind'=>'bundle','variant'=>'2']] as $bad)rejects(fn()=>shop_cart_change($c,'add',array_replace($p,$bad),$lookup),'bad identity');
rejects(fn()=>shop_cart_change($c,'add',array_replace($p,['qty'=>'9999']),$lookup),'merged limit');
rejects(fn()=>shop_cart_change([],'update',$p,$lookup),'missing update');
rejects(fn()=>shop_cart_change([],'add',$p,static fn()=>null),'inactive');
rejects(fn()=>shop_cart_change([],'add',$p,static fn()=>['selected'=>['retail'=>'0.00']]),'zero price');
rejects(fn()=>shop_cart_change(array_fill(0,50,[]),'add',$p,$lookup),'line limit');
rejects(fn()=>shop_cart_change($c,'bad',$p,$lookup),'bad action');
$t=str_repeat('a',64);ck(shop_cart_token_valid($t,$t),'token');foreach([null,[],str_repeat('b',64),'a'] as $bad)ck(!shop_cart_token_valid($bad,$t),'bad token');
ck(shop_cart_gst(3)===0&&shop_cart_gst(4)===1,'rounding');ck(shop_cart_price_cents('0.01')===1,'one cent');ck(shop_cart_price_cents('20.1')===2010,'decimal');ck(shop_cart_price_cents('1e3')===0,'invalid price');ck(shop_cart_money(123456)==='$1,234.56','money');
echo "$n shopping cart checks passed. No database writes performed.\n";
