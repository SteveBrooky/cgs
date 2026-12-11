<?php
if(PHP_SAPI!=='cli')exit;
foreach(['shop_accounts','shop_checkout','shop_cart','shop_online_order'] as $f)require_once __DIR__.'/../app/'.$f.'.php';
function e($s):string{return htmlspecialchars((string)$s,ENT_QUOTES);}
function shop_url($p):string{return '/shop/?page='.$p;}
$n=0;function ck($v){global $n;if(!$v)throw new RuntimeException('Check failed: '.($n+1));$n++;}
function order($terms,$amount,$status='confirmed'){return ['status'=>$status,'total_cents'=>$amount,'order_snapshot'=>json_encode(['payment'=>$terms])];}
$terms='Payment within 30 days of invoice.';
ck(sc_account_terms($terms));ck(sc_account_terms('Payment by the 20th of the following month.'));ck(!sc_account_terms('Payment with order.'));
ck(sc_commitments([order($terms,12000),order($terms,30000,'recorded'),order($terms,99999,'cancelled'),order('Simulated payment authorised — no money received.',10000)])===42000);
ck(sc_available(50000,42000)===8000);ck(sc_available(100,200)===0);
$a=['status'=>'active','customer_status'=>'active','email_verified_at'=>'yes','customer_id'=>2,'contact_id'=>3,'contact_is_primary'=>1,'credit_approved_at'=>'yes','credit_terms'=>'30','credit_limit'=>'500.00','payment_arrangement'=>'account'];
ck(sc_eligible($a,8000,42000));ck(!sc_eligible($a,8001,42000));ck(!sc_eligible(null,100,0));$a['credit_on_hold']=1;ck(!sc_eligible($a,100,0));$a['credit_on_hold']=0;ck(!sc_eligible($a,0,0));ck(!sc_eligible($a,1,50000));
ck(qd_payment(['status'=>'active','credit_approved_at'=>'yes','payment_arrangement'=>'account','credit_terms'=>'30'])===$terms);
try{sc_commitments([['status'=>'confirmed','total_cents'=>100,'order_snapshot'=>'{}']]);ck(false);}catch(RuntimeException $e){ck(true);}
$code=file_get_contents(__DIR__.'/../app/shop_online_order.php');ck(strpos($code,'sc_exposure($p,$cid,true)')<strpos($code,"SET status='account_authorised'"));ck(strpos($code,"SET status='account_authorised'")<strpos($code,'oo_auto_confirm($p,$order)'));ck(str_contains($code,'$p->rollBack()'));
echo "$n D3B.2B.2 checks passed (pure PHP and source checks; no live database).\n";
