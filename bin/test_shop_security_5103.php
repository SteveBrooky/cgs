<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/shop_accounts.php';
session_start();
$n=0;function ck(bool $v,string $m):void{global $n;if(!$v)throw new RuntimeException($m);$n++;}
function reject(callable $f):void{try{$f();}catch(InvalidArgumentException){ck(true,'rejected');return;}ck(false,'expected rejection');}
class SecurityPDO extends PDO {
 public array $calls=[];public bool $tx=false,$committed=false,$rolled=false,$duplicate=false;public int $attempts=1,$affected=1;public array $row=[],$links=[];public string $hash='';
 public function __construct(){}public function beginTransaction():bool{return $this->tx=true;}public function inTransaction():bool{return $this->tx;}public function commit():bool{$this->tx=false;return $this->committed=true;}public function rollBack():bool{$this->tx=false;return $this->rolled=true;}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new SecurityStatement($this,$query);}
}
class SecurityStatement extends PDOStatement {
 public function __construct(private SecurityPDO $p,private string $sql){}
 public function execute(?array $params=null):bool{$this->p->calls[]=[$this->sql,$params];if($this->p->duplicate&&str_starts_with($this->sql,'UPDATE cgs_shop_accounts SET email=pending_email'))throw new PDOException('Duplicate',23000);return true;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->p->row?:false;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->p->links;}
 public function fetchColumn(int $column=0):mixed{if(str_contains($this->sql,'SELECT attempts'))return $this->p->attempts;if(str_contains($this->sql,'SELECT password_hash'))return $this->p->hash;if(str_contains($this->sql,'SELECT id FROM'))return $this->p->duplicate?99:false;return false;}
 public function rowCount():int{return $this->p->affected;}
}
function writes(SecurityPDO $p):array{return array_values(array_filter($p->calls,fn($c)=>str_starts_with($c[0],'UPDATE cgs_shop_accounts')));}
$old='old-password-123';$new='new-password-456';$hash=password_hash($old,PASSWORD_DEFAULT);$code=str_repeat('a',48);
$a=['id'=>7,'auth_version'=>3,'status'=>'active','customer_status'=>'active','email_verified_at'=>'2026-12-06','customer_id'=>10,'contact_id'=>20,'contact_is_primary'=>1,'pricing_entitlement'=>'retail','payment_arrangement'=>'prepaid','credit_approved_at'=>null,'credit_limit'=>0,'credit_on_hold'=>0,'organisation'=>'Original','name'=>'Original Name','email'=>'old@example.com'];
$session=['account_id'=>7,'account_version'=>3,'cart'=>[['qty'=>2]]];$link=['id'=>7,'email'=>'old@example.com','pending_email'=>'new@example.com','password_hash'=>$hash,'auth_version'=>3];
function makeP():SecurityPDO{global $a,$link,$hash;$p=new SecurityPDO;$p->row=$a;$p->links=[$link];$p->hash=$hash;return $p;}
ck(ss_password_ok($old,$hash),'correct password');ck(!ss_password_ok('incorrect-password',$hash),'wrong password');ck(!ss_password_ok([],$hash),'invalid type');
ck(sp_can_rename($a),'retail rename');foreach(['credit_limit'=>100,'credit_on_hold'=>1,'pricing_entitlement'=>'trade','payment_arrangement'=>'account','credit_approved_at'=>'2026-12-01','contact_is_primary'=>0] as $k=>$v)ck(!sp_can_rename(array_replace($a,[$k=>$v])),'protected name '.$k);
$dir=sys_get_temp_dir().'/cgs-security-'.bin2hex(random_bytes(8));mkdir($dir,0700);
foreach(['CGS_ENVIRONMENT'=>'test','CGS_EMAIL_MODE'=>'redirect','CGS_EMAIL_OVERRIDE'=>'test@example.com','CGS_EMAIL_FROM'=>'cgs@example.com','CGS_PUBLIC_ORIGIN'=>'http://localhost:8888','CGS_EMAIL_TRANSPORT'=>'outbox','CGS_EMAIL_OUTBOX'=>$dir] as $k=>$v)putenv("$k=$v");
$config=['environment'=>'test','base_url'=>'/cgs_test'];$_SERVER['DOCUMENT_ROOT']=__DIR__.'/..';
try{
 $p=makeP();$s=$session;reject(fn()=>ss_change_password($p,['current_password'=>'wrong-password','password'=>$new,'confirm'=>$new],$s));ck($p->rolled&&!writes($p),'wrong password rolls back');
 $p=makeP();$s=$session;reject(fn()=>ss_change_password($p,['current_password'=>$old,'password'=>$new,'confirm'=>'mismatch-password'],$s));ck(!writes($p),'mismatch no update');
 $p=makeP();$s=$session;reject(fn()=>ss_change_password($p,['current_password'=>$old,'password'=>$old,'confirm'=>$old],$s));ck($p->rolled&&!writes($p),'same password rejected');
 $p=makeP();$s=[];reject(fn()=>ss_change_password($p,['current_password'=>$old,'password'=>$new,'confirm'=>$new],$s));ck(!$p->calls,'anonymous no query');
 $p=makeP();$s=$session;$p->attempts=99;reject(fn()=>ss_change_password($p,['current_password'=>$old,'password'=>$new,'confirm'=>$new],$s));ck(!writes($p),'rate limit no update');
 $p=makeP();$s=$session;ss_change_password($p,['current_password'=>$old,'password'=>$new,'confirm'=>$new,'id'=>99],$s);[$sql,$params]=writes($p)[0];ck(password_verify($new,$params[0])&&$params[1]===7,'hash and scoped identity');ck(str_contains($sql,'auth_version=auth_version+1')&&str_contains($sql,'reset_hash=NULL')&&str_contains($sql,'email_change_hash=NULL'),'invalidate sessions and tokens');ck($p->committed&&!isset($s['account_id'])&&$s['cart']===$session['cart'],'commit and sign out preserving cart');ck(count(glob($dir.'/*.txt'))===1,'password notice generated');
 $p=makeP();$s=$session;ss_request_email($p,['current_password'=>$old,'new_email'=>'NEW@example.com'],$s);[$sql,$params]=writes($p)[0];ck($params[0]==='new@example.com'&&$params[2]===7,'new email canonical and scoped');ck(str_contains($sql,'pending_email=?')&&!str_contains($sql,'SET email='),'old login stays active');ck(strlen($params[1])===64&&str_contains($sql,'INTERVAL 30 MINUTE'),'digest and expiry');ck($p->committed&&isset($s['account_id']),'request does not sign out');ck(count(glob($dir.'/*.txt'))===3,'old and new notices');
 $files=glob($dir.'/*.txt');$body=implode("\n",array_map('file_get_contents',$files));ck(preg_match('/flow=email_change#code=([a-f0-9]{48})/',$body,$m)===1&&hash('sha256',$m[1])===$params[1],'email link matches stored digest');ck(!str_contains($body,$old)&&!str_contains($body,$new),'password not mailed');
 $p=makeP();$p->duplicate=true;$s=$session;reject(fn()=>ss_request_email($p,['current_password'=>$old,'new_email'=>'taken@example.com'],$s));ck(!writes($p),'duplicate request rejected');
 $p=makeP();$p->affected=0;$s=$session;reject(fn()=>ss_request_email($p,['current_password'=>$old,'new_email'=>'new@example.com'],$s));ck($p->rolled,'cooldown rolls back');
 $p=makeP();$s=[];ss_open_email($p,['code'=>$code],$s);ck($s['email_change_link']===['id'=>7,'code'=>$code],'context stored in session');ck(ss_email_ready($p,$s),'valid link');ck(!writes($p),'opening does not consume link');
 $p=makeP();$s=['account_id'=>99];reject(fn()=>ss_open_email($p,['code'=>$code],$s));ck(!isset($s['email_change_link']),'other account rejected');
 $p=makeP();$p->links=[];$s=[];reject(fn()=>ss_open_email($p,['code'=>$code],$s));ck(!isset($s['email_change_link']),'expired link rejected');
 $p=makeP();$s=[];reject(fn()=>ss_confirm_email($p,['current_password'=>$old,'code'=>$code],$s));ck(!$p->calls,'cannot bypass session link');
 $p=makeP();$s=['email_change_link'=>['id'=>7,'code'=>$code]];reject(fn()=>ss_confirm_email($p,['current_password'=>'wrong-password'],$s));ck($p->rolled&&!writes($p),'confirmation requires password');
 $p=makeP();$p->duplicate=true;$s=['email_change_link'=>['id'=>7,'code'=>$code]];reject(fn()=>ss_confirm_email($p,['current_password'=>$old],$s));ck($p->rolled&&!$p->committed,'duplicate race rolls back');
 $p=makeP();$s=$session+['email_change_link'=>['id'=>7,'code'=>$code]];ss_confirm_email($p,['current_password'=>$old,'new_email'=>'attacker@example.com'],$s);[$sql,$params]=writes($p)[0];ck($params===[7,hash('sha256',$code)],'uses server-side pending email');ck(str_contains($sql,'email=pending_email')&&str_contains($sql,'email_change_hash=NULL')&&str_contains($sql,'auth_version=auth_version+1'),'atomic switch and invalidate');ck($p->committed&&!isset($s['account_id'],$s['email_change_link'])&&$s['cart']===$session['cart'],'confirmation signs out');ck(count(glob($dir.'/*.txt'))===5,'completion notices both addresses');
 $p=makeP();$p->links=[];$s=['email_change_link'=>['id'=>7,'code'=>$code]];reject(fn()=>ss_confirm_email($p,['current_password'=>$old],$s));ck(!writes($p),'expired or replay rejected');
}finally{foreach(glob($dir.'/*.txt') as $f)unlink($f);rmdir($dir);}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}function shop_url(string $p):string{return '/shop/?page='.$p;}
ob_start();ss_render($a,'csrf');$html=ob_get_clean();ck(str_contains($html,'change_password')&&str_contains($html,'request_email'),'security forms');ck(substr_count($html,'name="cart_token"')===2&&substr_count($html,'password-eye')===4,'CSRF and password eyes');
ob_start();ss_render_link('csrf',true);$html=ob_get_clean();ck(str_contains($html,'confirm_email')&&str_contains($html,'current_password')&&!str_contains($html,$code),'confirmation has no rendered secret');
$_GET=['flow'=>'details'];ob_start();sp_render($a+['contact_version'=>1,'customer_version'=>1],'csrf');$html=ob_get_clean();ck(str_contains($html,'name="customer_name"'),'retail editable name');
ob_start();sp_render(array_replace($a,['pricing_entitlement'=>'trade'])+['contact_version'=>1,'customer_version'=>1],'csrf');$html=ob_get_clean();ck(!str_contains($html,'name="customer_name"')&&str_contains($html,'readonly'),'commercial readonly name');
$front=file_get_contents(__DIR__.'/../shop/index.php');ck(strpos($front,'shop_cart_token_valid($_POST')<strpos($front,'sa_post(shop_db()'),'CSRF before actions');ck(str_contains($front,'ss_email_ready(shop_db(),$_SESSION)'),'link revalidated');
echo "$n security checks passed (PDO doubles, HTML and private test outbox, no live database or mail).\n";
