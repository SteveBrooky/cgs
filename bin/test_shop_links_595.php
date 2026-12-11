<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/shop_accounts.php';
$n=0;function ck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function rejected(callable $fn):void{try{$fn();}catch(InvalidArgumentException){ck(true,'rejected');return;}ck(false,'must reject');}
class LinkPDO extends PDO {
 public array $calls=[]; public array $rows=['person@example.com']; public int $attempts=1;
 public function __construct(){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new LinkStatement($this,$query);}
}
class LinkStatement extends PDOStatement {
 public function __construct(private LinkPDO $p,private string $sql){}
 public function execute(?array $params=null):bool{$this->p->calls[]=[$this->sql,$params];return true;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->p->rows;}
 public function fetchColumn(int $column=0):mixed{return $this->p->attempts;}
 public function rowCount():int{return 0;}
}
$code=str_repeat('a',48);$p=new LinkPDO;
foreach(['verify','reset'] as $flow){
 $p->calls=[];$link=sa_link_context($p,$flow,$code);ck($link===['purpose'=>$flow,'email'=>'person@example.com','code'=>$code],'link binds to account and purpose');
 [$sql,$params]=$p->calls[0];ck($params===[hash('sha256',$code)],'only digest in lookup');ck(str_starts_with($sql,'SELECT'),'lookup does not consume token');
 ck(str_contains($sql,$flow==='verify'?"status='pending'":"status='active'"),'eligible account status');
 ck(str_contains($sql,$flow==='verify'?'verification_expires>NOW()':'reset_expires>NOW()'),'database expiry check');
 ck(str_contains($sql,$flow==='verify'?'verification_hash=?':'reset_hash=?'),'purpose specific hash');
 ck(sa_link_for_flow(['account_link'=>$link],$flow)===$link,'session link valid');
 ck(sa_link_for_flow(['account_link'=>$link],$flow==='verify'?'reset':'verify')===null,'no cross-purpose reuse');
}
$p->calls=[];ck(sa_link_context($p,'activate',$code)===null,'unsupported purpose');ck(sa_link_context($p,'reset','bad')===null,'bad token');ck(!$p->calls,'invalid input no lookup');
$p->rows=[];ck(sa_link_context($p,'reset',$code)===null,'expired or missing token');$p->rows=['a@example.com','b@example.com'];ck(sa_link_context($p,'reset',$code)===null,'ambiguous token rejected');
$p->rows=['person@example.com'];$session=['cart'=>[['qty'=>2]]];sa_link_open($p,['purpose'=>'reset','code'=>$code],$session);ck(sa_link_for_flow($session,'reset')!==null,'POST stores validated link');ck($session['cart']===[['qty'=>2]],'cart preserved');
rejected(function()use($p,$code){$empty=[];sa_post($p,['action'=>'reset','email'=>'person@example.com','code'=>$code,'password'=>'password12345','confirm'=>'password12345'],$empty);});
rejected(function()use($p,&$session){sa_post($p,['action'=>'reset','password'=>'short','confirm'=>'short'],$session);});ck(isset($session['account_link']),'password validation preserves context');
$p->calls=[];rejected(function()use($p,&$session){sa_post($p,['action'=>'reset','email'=>'attacker@example.com','code'=>str_repeat('b',48),'password'=>'password12345','confirm'=>'password12345'],$session);});
[$sql,$params]=end($p->calls);ck(str_contains($sql,'reset_hash=NULL')&&str_contains($sql,'auth_version=auth_version+1')&&str_contains($sql,'reset_expires>NOW()'),'atomic reset consumes token and invalidates sessions');ck($params[1]==='person@example.com'&&$params[2]===hash('sha256',$code),'ignore browser supplied identity and code');ck(!isset($session['account_link']),'failed token clears context');
$session=['account_link'=>['purpose'=>'reset','email'=>'person@example.com','code'=>$code]];rejected(function()use($p,&$session){sa_link_open($p,['purpose'=>'reset','code'=>'bad'],$session);});ck(!isset($session['account_link']),'invalid link clears previous context');
$session=[];$p->attempts=99;rejected(function()use($p,$code,&$session){sa_link_open($p,['purpose'=>'reset','code'=>$code],$session);});ck(!isset($session['account_link']),'rate limit does not establish context');
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}function shop_url(string $p):string{return '/shop/?page='.$p;}
foreach(['verify','reset'] as $flow){$_GET=['flow'=>$flow];ob_start();sa_public_render(null,str_repeat('f',64),'',false,[],true);$html=ob_get_clean();ck(str_contains($html,'data-account-password'),'password form shown');ck(!str_contains($html,'name="email"')&&!str_contains($html,'Code from email'),'no visible email or code');ck(!str_contains($html,$code),'token not rendered');ob_start();sa_public_render(null,str_repeat('f',64),'',false,[],false);$html=ob_get_clean();ck(!str_contains($html,'data-account-password'),'no password form before validation');}
$js=file_get_contents(__DIR__.'/../assets/shop/account.js');ck(str_contains($js,'history.replaceState')&&str_contains($js,'linkForm.requestSubmit()'),'fragment removed and submitted');
$front=file_get_contents(__DIR__.'/../shop/index.php');ck(strpos($front,'shop_cart_token_valid($_POST')<strpos($front,'sa_link_open(shop_db()'),'CSRF check before opening link');ck(str_contains($front,'account.js?v=0.5.9.5'),'cache bust old script');
echo "$n secure account link checks passed (PDO doubles and rendered HTML, no database writes).\n";
