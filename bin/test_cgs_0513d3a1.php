<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../app/shop_accounts.php';
require_once __DIR__.'/../app/shop_checkout_payment.php';
class NoWritePDO extends PDO { public function __construct(){} public function prepare(string $query,array $options=[]):PDOStatement|false{throw new RuntimeException('Sign-out must not write or read payment records');}}
function ck(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('Check failed: '.($n+1));$n++;}
$n=0;session_start();$db=new NoWritePDO();$q=['identity'=>'account:2:1','lines'=>[['qty'=>1]]];
$_SESSION=['account_id'=>2,'account_version'=>1,'cart'=>[['qty'=>1]],'checkout'=>['identity'=>'account:2:1'],'checkout_return'=>true,'checkout_form'=>['x'=>1],'checkout_notice'=>'old','payment_active_key'=>str_repeat('a',64),'payment_secret'=>str_repeat('b',64),'payment_retries'=>[cp_hash($q)=>2],'cart_token'=>'keep'];
$oldKey=cp_key($_SESSION,$q);$oldSession=session_id();ck(sa_post($db,['action'=>'signout'],$_SESSION)==='Signed out.');ck(session_id()!==$oldSession);foreach(['account_id','account_version','checkout','checkout_return','checkout_form','checkout_notice','payment_active_key','payment_secret','payment_retries'] as $k)ck(!array_key_exists($k,$_SESSION));ck($_SESSION['cart']===[]);ck($_SESSION['cart_token']==='keep');ck(cl_lookup($db,$_SESSION)===null);
$_SESSION['account_id']=2;$_SESSION['account_version']=1;$_SESSION['payment_secret']=bin2hex(random_bytes(32));ck(cp_key($_SESSION,$q)!==$oldKey);ck(cl_lookup($db,$_SESSION)===null);session_destroy();echo "$n D3A.1 checks passed (CLI session; no live database).\n";
