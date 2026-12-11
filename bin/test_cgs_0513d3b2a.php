<?php
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../app/shop_checkout.php';
require_once __DIR__.'/../app/shop_cart.php';
require_once __DIR__.'/../app/shop_online_order.php';
require_once __DIR__.'/../app/inventory.php';
$n=0;function ck($v){global $n;if(!$v)throw new RuntimeException('Check failed: '.($n+1));$n++;}
$q=['lines'=>[['kind'=>'product','id'=>1,'variant'=>2,'qty'=>5,'unit'=>3000,'order_cost'=>1000,'order_parts'=>[['variant_id'=>2,'quantity'=>1]],'name'=>'Flag','variant_name'=>'Red','sku'=>'RED'],['kind'=>'bundle','id'=>3,'variant'=>0,'qty'=>2,'unit'=>4500,'order_cost'=>2000,'order_parts'=>[['variant_id'=>2,'quantity'=>3]],'name'=>'Set','variant_name'=>'','sku'=>'SET']], 'delivery'=>['ex'=>27000,'freight'=>3000,'charges'=>[1500,1500],'gst'=>4050,'total'=>31050]];
[$lines,$t]=oo_lines($q);ck(count($lines)===4);ck($t['total']===31050);ck($t['cost']===9000);ck(iv_demand($lines)['qty']===[2=>11]);ck($lines[2]['catalogue_snapshot']['classification']==='extra');ck($lines[0]['unit_price']==='30.00');ck($lines[1]['kind']==='bundle');
foreach(['bad_total','missing_parts','bad_cost'] as $case){$v=$q;if($case==='bad_total')$v['delivery']['total']++;elseif($case==='missing_parts')unset($v['lines'][0]['order_parts']);else $v['lines'][0]['order_cost']=-1;try{oo_lines($v);ck(false);}catch(InvalidArgumentException $e){ck(true);}}
$s=['cart'=>[1],'checkout'=>[1],'payment_active_key'=>'old','payment_secret'=>'old','payment_retries'=>[1],'account_id'=>10,'account_version'=>2,'cart_token'=>'old'];oo_finish_session($s,['checkout_key'=>'key'],5);ck($s['cart']===[]);ck(!isset($s['checkout'],$s['payment_secret'],$s['payment_active_key'],$s['payment_retries']));ck($s['account_id']===10&&$s['account_version']===2);ck($s['completed_purchase']===['key'=>'key','id'=>5]);ck(strlen($s['cart_token'])===64&&$s['cart_token']!=='old');
echo "$n D3B.2A checks passed (pure PHP; no live database).\n";
