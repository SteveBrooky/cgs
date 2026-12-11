<?php
declare(strict_types=1);
require_once __DIR__.'/../app/release_authorisation.php';
class Fixture extends PDO {public function __construct(){}}
function db():PDO{return new Fixture();}
function cw_rows(PDO $p,string $sql,array $args=[]):array{return [];}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function ql_money(int $c):string{return '$'.number_format($c/100,2);}
function allowed(array $u,array $roles):bool{return !empty($u['sales']);}
function csrf():string{return 'token';}
function ff_link(array $a=[]):string{return '/index.php?page=delivery&'.http_build_query($a);}
$n=0;function ck(bool $b,string $m):void{global $n;if(!$b)throw new RuntimeException($m);$n++;echo "PASS: $m\n";}
function render(array $state=[],array $assessment=[],array $order=[],bool $sales=true):string{
$r=array_replace(['id'=>1,'status'=>'confirmed','total_cents'=>10000,'dispatched_at'=>null],$order);
$a=array_replace(['release'=>array_replace(['paid'=>0,'key'=>'k','approvalKey'=>'a','last'=>0,'held'=>false,'account'=>true,'simulated'=>false,'label'=>'Approved account'],$state),'status'=>'Checks complete – release pending','blockers'=>[],'authorised'=>false,'reserved'=>1,'needed'=>1],$assessment);
ob_start();ra_panel(['sales'=>$sales],$r,$a);return ob_get_clean();}
$_SESSION=[];$h=render();ck(strpos($h,'Payments received')<strpos($h,'Release authorisation &amp; hold'),'Payment before release');ck(str_contains($h,'class="ff-panel" open><summary>Release'),'Release expanded');ck(str_contains($h,'class="ff-panel"><summary>Payments'),'Payment collapsed');ck(strpos($h,'<button>Authorise release')<strpos($h,'<button>Place release hold'),'Authorise first');ck(substr_count($h,'<details')===substr_count($h,'</details>'),'Balanced details');ck(substr_count($h,'<form ')===substr_count($h,'</form>'),'Balanced forms');ck(str_contains($h,'<summary>Payment &amp; release audit history'),'Separate audit');
$h=render(['held'=>true],['blockers'=>['Release hold']]);ck(str_contains($h,'<button>Lift release hold')&&!str_contains($h,'<button>Authorise release'),'Held order cannot authorise');$h=render([],['blockers'=>['Stock']]);ck(str_contains($h,'Release blocked: Stock')&&!str_contains($h,'<button>Authorise release'),'Blockers visible');$h=render([],['authorised'=>true]);ck(str_contains($h,'Proceed to Dispatch')&&!str_contains($h,'<button>Authorise release'),'Already authorised');$h=render([],[],['dispatched_at'=>'2026-12-10']);ck(str_contains($h,'<button>Record payment')&&!str_contains($h,'<button>Authorise release')&&!str_contains($h,'<button>Place release hold'),'Post-dispatch account payment retained');$h=render([],[],[],false);ck(!str_contains($h,'<form '),'Role restrictions preserved');$h=render(['simulated'=>true,'label'=>'Simulated payment']);ck(!str_contains($h,'<button>Record payment')&&str_contains($h,'No real funds received'),'Simulation distinct');$_SESSION['ra_error']='Example error';$h=render();ck(str_contains($h,'class="ff-panel" open><summary>Payments')&&str_contains($h,'Example error'),'Feedback visible');
$_SESSION=[];$h=render(['paid'=>10000],['focus'=>'ff-release']);ck(str_contains($h,'class="ff-panel"><summary>Payments')&&str_contains($h,'Paid in full')&&str_contains($h,'class="ff-panel" open><summary>Release'),'Full payment closes payment panel and opens release');
$h=render(['paid'=>10000],['focus'=>'ff-dispatch','authorised'=>true]);ck(str_contains($h,'class="ff-panel"><summary>Payments')&&str_contains($h,'class="ff-panel"><summary>Release'),'Authorised order closes both previous panels');
$h=render(['paid'=>1000],['focus'=>'ff-payments']);ck(str_contains($h,'class="ff-panel" open><summary>Payments'),'Outstanding payment opens payment panel');
$_SESSION['ra_error']='Payment reference already recorded';$_SESSION['ra_error_event']='payment';$h=render(['paid'=>10000],['focus'=>'ff-release']);ck(str_contains($h,'class="ff-panel" open><summary>Payments')&&strpos($h,'Payment reference already recorded')<strpos($h,'Release authorisation &amp; hold'),'Payment error stays visible in payment panel');
$_SESSION['ra_error']='Release hold reason required';$_SESSION['ra_error_event']='hold';$h=render(['paid'=>10000],['focus'=>'ff-dispatch']);ck(str_contains($h,'class="ff-panel"><summary>Payments')&&str_contains($h,'class="ff-panel" open><summary>Release')&&strpos($h,'Release hold reason required')>strpos($h,'Release authorisation &amp; hold'),'Release error opens release rather than payment');
$h=render(['paid'=>10000],['focus'=>''],['dispatched_at'=>'2026-12-11']);ck(str_contains($h,'class="ff-panel"><summary>Payments')&&str_contains($h,'class="ff-panel"><summary>Release')&&str_contains($h,'Correct verified total'),'Completed panels collapsed but corrections retained');
echo "$n combined panel rendering checks passed (no live database).\n";
