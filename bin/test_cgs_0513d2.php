<?php
if(PHP_SAPI!=='cli')exit;
foreach(['shop_accounts','shop_checkout','shop_cart'] as $f)require_once __DIR__.'/../app/'.$f.'.php';
function e($s):string{return htmlspecialchars((string)$s,ENT_QUOTES);}
function shop_url($p):string{return '/shop/?page='.$p;}
$n=0;function ck($v){global $n;if(!$v)throw new RuntimeException('Check failed: '.($n+1));$n++;}
$s=['items_ready'=>true,'ex'=>24000,'total'=>27600,'rows'=>[['kind'=>'product','id'=>1,'variant'=>2,'qty'=>8,'unit'=>3000,'stock'=>['available'=>5,'backorder'=>3]]]];
$c=['courier_enabled'=>1,'collection_enabled'=>1,'split_enabled'=>1,'flat_ex_cents'=>1500,'free_ex_cents'=>null,'postcode_rates'=>''];
$d=['identity'=>'guest','customer_id'=>1,'guest'=>['name'=>'Steve','email'=>'steve@example.com'],'addresses'=>['delivery'=>['postcode'=>'5713'],'billing'=>['postcode'=>'5713']]];
$o=co_delivery_options($s,$c,'5713');$d['delivery_selection']=['key'=>'split','signature'=>co_delivery_signature($d,$s,$o['split'])];$q=cp_quote(null,$d,$s,$c);ck($q['delivery']['total']===31050);ck($q['lines'][0]['qty']===8);ck(cp_quote(null,[], $s,$c)===null);$t=$d;$t['addresses_need_review']=true;ck(cp_quote(null,$t,$s,$c)===null);$t=$c;$t['flat_ex_cents']=1800;ck(cp_quote(null,$d,$s,$t)===null);
$h=['environment'=>'test','payment_mode'=>'harness'];ck(cp_methods($h,null,$q)===['harness']);ck(cp_methods(['environment'=>'prod','payment_mode'=>'harness'],null,$q)===[]);ck(cp_methods(['environment'=>'test'],null,$q)===[]);
$a=['status'=>'active','customer_status'=>'active','email_verified_at'=>'yes','customer_id'=>2,'contact_id'=>3,'contact_is_primary'=>1,'credit_approved_at'=>'yes','credit_terms'=>'30','credit_limit'=>'500.00','payment_arrangement'=>'account'];ck(cp_methods($h,$a,$q)===['harness','account']);ck(cp_methods(['environment'=>'test'],$a,$q)===['account']);$a['credit_on_hold']=1;ck(cp_methods($h,$a,$q)===['harness']);unset($a['credit_on_hold']);$a['credit_limit']='300.00';ck(cp_methods($h,$a,$q)===['harness']);
$session=['payment_secret'=>str_repeat('a',64)];$key=cp_key($session,$q);ck($key===cp_key($session,$q));$session['payment_retries'][cp_hash($q)]=1;ck($key!==cp_key($session,$q));$q2=$q;$q2['contact']['name']='Someone else';ck(cp_hash($q2)!==cp_hash($q));
foreach([null,['reference'=>'abc','method'=>'harness','status'=>'pending'],['reference'=>'abc','method'=>'harness','status'=>'simulated_authorised'],['reference'=>'abc','method'=>'harness','status'=>'declined'],['reference'=>'abc','method'=>'account','status'=>'pending']] as $i=>$row){ob_start();cp_render($q,['harness','account'],$row,'token','/shop');$html=ob_get_clean();ck(str_contains($html,['Continue','Simulate success','No money received','Try again','No order authorised'][$i]));}
ob_start();cp_render($q,['harness'],['reference'=>'abc','method'=>'account','status'=>'pending'],'token','/shop');$html=ob_get_clean();ck(str_contains($html,'Account purchasing is no longer available'));ck(str_contains($html,'value="payment_cancel"'));ck(!str_contains($html,'value="payment_start"'));
$a['credit_limit']='500.00';$a['credit_on_hold']='1';ck(cp_methods($h,$a,$q)===['harness']);$a['credit_on_hold']='0';ck(cp_methods($h,$a,$q)===['harness','account']);
echo "$n D2 checks passed (pure PHP/rendered HTML; no live database).\n";
