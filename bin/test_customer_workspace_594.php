<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/customers.php';
require __DIR__.'/../app/shop_accounts.php';
$n=0;
function ck(bool $ok,string $msg):void{global $n;if(!$ok)throw new RuntimeException($msg);$n++;}
function allowed(array $u,array $roles):bool{return in_array('system_admin',$u['roles'],true)||(bool)array_intersect($roles,$u['roles']);}
function e(mixed $x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$modules=require __DIR__.'/../app/modules.php';
ck(!isset($modules['shop_accounts']),'duplicate menu removed');
ck($modules['settings'][1]===['system_admin'],'settings admin only');
ck($modules['customers'][1]===['sales'],'sales customer access preserved');
ck(cu_commercial_filters('','','')===[[],[]],'all filters');
foreach(['retail','trade'] as $v)ck(cu_commercial_filters($v,'','')===[['c.pricing_entitlement=?'],[$v]],'pricing independently');
foreach(['prepaid','account','deposit'] as $v)ck(cu_commercial_filters('',$v,'')===[['c.payment_arrangement=?'],[$v]],'payment independently');
[$w,$a]=cu_commercial_filters('trade','account','yes');ck($a===['trade','account']&&count($w)===3,'combined filters');ck(str_contains($w[2],'ct.customer_id=a.customer_id'),'same customer and contact');
[$w,$a]=cu_commercial_filters('','approved','');ck(str_contains($w[0],'credit_approved_at IS NOT NULL')&&str_contains($w[0],'credit_on_hold=0')&&str_contains($w[0],'credit_limit>0')&&str_contains($w[0],"c.status='active'"),'approved credit conditions');
[$w,$a]=cu_commercial_filters('','credit_hold','');ck(str_contains($w[0],'credit_on_hold=1')&&str_contains($w[0],"c.status<>'active'"),'held credit conditions');
ck(cu_commercial_filters('','','no')[0]===['NOT '.cu_online_exists()],'unregistered');
ck(cu_commercial_filters("trade' OR 1=1",'invalid','invalid')===[[],[]],'unknown values do not enter SQL');
class ContactPDO extends PDO{public array $calls=[];public function __construct(){} public function prepare(string $query,array $options=[]):PDOStatement|false{return new ContactStatement($this,$query);}}
class ContactStatement extends PDOStatement{public function __construct(private ContactPDO $p,private string $sql){}public function execute(?array $params=null):bool{$this->p->calls[]=[$this->sql,$params];return true;}public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return [['id'=>4,'contact_id'=>12,'email'=>'test@example.com','status'=>'active','email_verified_at'=>'2026-12-07'],['id'=>5,'contact_id'=>13,'email'=>'other@example.com','status'=>'disabled','email_verified_at'=>'2026-12-07']];}}
$p=new ContactPDO;$a=sa_contact_accounts($p,7);ck(array_keys($a)===[12,13],'contact mapping');ck($a[13]['status']==='disabled','disabled registration visible');ck($p->calls[0][1]===[7]&&str_contains($p->calls[0][0],'t.customer_id=a.customer_id'),'scoped query');ck(!str_contains($p->calls[0][0],'password_hash'),'no secrets retrieved');
ob_start();sa_email_diagnostics(['roles'=>['sales']]);sa_unlinked_security_render(['roles'=>['sales']]);ck(ob_get_clean()==='','non-admin diagnostics rejected before database access');
ob_start();cu_filter_select('pricing','Pricing','trade',['retail'=>'Retail','trade'=>'Trade']);$html=ob_get_clean();ck(str_contains($html,'value="trade" selected'),'filter selected state rendered');
// Source-level wiring checks complement, not replace, live browser and database tests.
$index=file_get_contents(__DIR__.'/../index.php');$contacts=file_get_contents(__DIR__.'/../app/customer_details.php');$accounts=file_get_contents(__DIR__.'/../app/shop_accounts.php');$workspace=file_get_contents(__DIR__.'/../app/customer_workspace.php');$register=file_get_contents(__DIR__.'/../app/customers.php');
ck(!str_contains($index,"\$page==='shop_accounts'"),'old route removed');ck(str_contains($index,'sa_email_diagnostics($user)'),'diagnostics wired');ck(str_contains($index,'check_csrf();'),'front controller CSRF');ck(str_contains($accounts,'customer_id=? AND contact_id=?'),'suspension scoped');ck(str_contains($accounts,'auth_version=auth_version+1'),'suspension invalidates sessions');ck(str_contains($contacts,"allowed(\$user,['system_admin'])"),'admin-only contact controls');ck(str_contains($workspace,"sq_link(['new'=>1,'customer'=>\$cid])"),'quotation shortcut');ck(str_contains($register,"'pricing'=>\$pricing,'payment'=>\$payment,'online'=>\$online"),'pagination preserves filters');
echo "$n customer workspace checks passed (unit and source wiring; no database writes).\n";
