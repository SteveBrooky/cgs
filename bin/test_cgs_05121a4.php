<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/shop_accounts.php';
require __DIR__.'/../app/shop_checkout.php';
require __DIR__.'/../app/shop_cart.php';
function e($s):string{return htmlspecialchars((string)$s,ENT_QUOTES);}
function shop_url($p):string{return '/shop/?page='.$p;}
$n=0;function ck(bool $v,string $m):void{global $n;if(!$v)throw new RuntimeException($m);$n++;}
session_start();$before=session_id();$_SESSION=['cart'=>[['id'=>1]],'account_link'=>['code'=>'secret'],'email_change_link'=>['code'=>'secret']];
sa_start_authenticated_session($_SESSION,12,4);
ck(session_id()!==$before,'session ID renewed');ck($_SESSION['account_id']===12&&$_SESSION['account_version']===4,'identity stored');ck(!isset($_SESSION['account_link'],$_SESSION['email_change_link']),'tokens removed');ck($_SESSION['cart']===[['id'=>1]],'cart retained');session_destroy();
$guest=['name'=>'Steve','email'=>'steve@example.com','organisation'=>'','phone'=>''];$addr=['recipient'=>'Steve','line1'=>'1 Golf Road','city'=>'Carterton','postcode'=>'5713'];$d=['guest'=>$guest,'addresses'=>['billing'=>$addr,'delivery'=>$addr,'instructions'=>'']];
foreach(['addresses','prepared'] as $step){$_GET['step']=$step;ob_start();co_render(null,$d,[],['items_ready'=>true,'total'=>100],str_repeat('a',64),'',[]);$html=ob_get_clean();ck(preg_match('~class="checkout-actions"[^>]*>.*?(?:Confirm addresses|Edit addresses)</(?:button|a)>.*?value="register_from_addresses"[^>]*>Create an account</button>~s',$html)===1,'actions share row: '.$step);}
$src=file_get_contents(__DIR__.'/../app/shop_accounts.php');ck(str_contains($src,"sa_start_authenticated_session(\$session,(int)\$a['id'],(int)\$a['auth_version']+1)"),'verification uses incremented version');ck(str_contains($src,"Password changed. Sign in with your new password."),'recovery unchanged');
$src=file_get_contents(__DIR__.'/../shop/index.php');ck(str_contains($src,"in_array(\$flow,['signin','verify'],true)&&!\$failed")&&str_contains($src,'co_resume_registration($_SESSION,sa_current'),'verified registration returns to checkout');
echo "$n A4 checks passed (session, rendered HTML and source checks; no live DB).\n";
