<?php
if(PHP_SAPI!=='cli')exit;
foreach(['shop_accounts','shop_checkout','shop_cart'] as $f)require_once __DIR__.'/../app/'.$f.'.php';
function e($s):string{return htmlspecialchars((string)$s,ENT_QUOTES);}
function shop_url($p):string{return '/shop/?page='.$p;}
$n=0;function ck($v){global $n;if(!$v)throw new RuntimeException('Check failed: '.($n+1));$n++;}
$q=['identity'=>'guest','contact'=>['name'=>'Test','email'=>'test@example.com'],'addresses'=>['delivery'=>['postcode'=>'5713'],'billing'=>['postcode'=>'5713']],'lines'=>[],'delivery'=>['label'=>'Courier','ex'=>10000,'freight'=>1000,'charges'=>[1000],'gst'=>1500,'total'=>11500]];
function rendered($q,$row,$methods){ob_start();cp_render($q,$methods,$row,'token','/shop/?page=checkout');return ob_get_clean();}
foreach(['harness','account'] as $m){$row=['reference'=>'abc','method'=>$m,'status'=>'pending'];$html=rendered($q,$row,['harness']);foreach(['payment_change_method','payment_back_cart','payment_back_delivery'] as $action)ck(str_contains($html,'value="'.$action.'"'));ck(substr_count($html,'form="payment-navigation"')===3);ck(str_contains($html,'id="payment-navigation" method="post"'));ck(str_contains($html,'name="quote_hash" value="'.cp_hash($q).'"'));}
foreach(['simulated_authorised','declined','cancelled'] as $status){$html=rendered($q,['reference'=>'abc','method'=>'harness','status'=>$status],['harness']);ck(!str_contains($html,'payment_change_method'));ck(!str_contains($html,'payment-navigation'));}
$html=rendered($q,null,['harness']);ck(str_contains($html,'value="payment_start"'));ck(!str_contains($html,'value="account"'));
$s=['payment_secret'=>str_repeat('a',64)];$key=cp_key($s,$q);$s['payment_retries'][cp_hash($q)]=1;ck(cp_key($s,$q)!==$key);
echo "$n D2.3 checks passed (rendered HTML and key generation; no live database).\n";
