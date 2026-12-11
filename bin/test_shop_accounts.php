<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/shop_accounts.php';require __DIR__.'/../app/shop_catalogue.php';require __DIR__.'/../app/shop_product.php';
$n=0;function ck(bool $v,string $m):void{global $n;if(!$v)throw new RuntimeException($m);$n++;}
function reject(callable $f):void{try{$f();}catch(InvalidArgumentException){ck(true,'rejected');return;}ck(false,'expected rejection');}
ck(sa_email('  Test@Example.com  ')==='test@example.com','canonical email');foreach([null,[], 'a@b', str_repeat('x',255).'@a.co.nz'] as $v)reject(fn()=>sa_email($v));
ck(sa_text(' Golf Club ',150,true)==='Golf Club','trim');foreach([[],null,'',"a\0b",str_repeat('a',151),"\xff"] as $v)reject(fn()=>sa_text($v,150,true));
foreach([str_repeat('x',12),str_repeat('x',72)] as $pw)ck(sa_password($pw),'valid password');foreach([null,[],str_repeat('x',11),str_repeat('x',73),"password12345\0"] as $pw)ck(!sa_password($pw),'invalid password');
ck(sa_code_valid(str_repeat('a',48)),'valid code');foreach([null,[],str_repeat('a',47),str_repeat('g',48)] as $v)ck(!sa_code_valid($v),'invalid code');
ck(sa_enabled(['environment'=>'test']),'test');ck(sa_enabled(['environment'=>'dev']),'dev');ck(!sa_enabled(['environment'=>'prod']),'production closed');ck(!sa_enabled([]),'unknown closed');
$a=['customer_id'=>1,'email_verified_at'=>'2026-12-06','contact_id'=>1,'contact_credit_allowed'=>0,'contact_is_primary'=>1,'credit_limit'=>'5000.00','status'=>'active','customer_status'=>'active','pricing_entitlement'=>'trade','payment_arrangement'=>'account','credit_approved_at'=>'2026-12-06','credit_terms'=>'30','credit_on_hold'=>0];
ck(sa_trade($a)&&sa_credit($a),'both approved');ck(!sa_trade(null)&&!sa_credit(null),'anonymous');
ck(!sa_trade(array_replace($a,['pricing_entitlement'=>'retail']))&&sa_credit(array_replace($a,['pricing_entitlement'=>'retail'])),'credit not trade');
ck(sa_trade(array_replace($a,['payment_arrangement'=>'prepaid']))&&!sa_credit(array_replace($a,['payment_arrangement'=>'prepaid'])),'trade prepaid');
ck(sa_trade(array_replace($a,['credit_on_hold'=>1]))&&!sa_credit(array_replace($a,['credit_on_hold'=>1])),'hold prevents credit independently');
foreach(['pending','invited','disabled'] as $status)ck(!sa_trade(array_replace($a,['status'=>$status]))&&!sa_credit(array_replace($a,['status'=>$status])),'inactive online identity');
foreach(['inactive','hold',null] as $status)ck(!sa_trade(array_replace($a,['customer_status'=>$status]))&&!sa_credit(array_replace($a,['customer_status'=>$status])),'inactive customer');
ck(!sa_credit(array_replace($a,['credit_approved_at'=>null])),'approval required');ck(!sa_credit(array_replace($a,['credit_terms'=>null])),'terms required');
ck(!sa_trade(array_replace($a,['contact_id'=>null]))&&!sa_credit(array_replace($a,['contact_id'=>null])),'unlinked account');
ck(sa_trade(array_replace($a,['contact_is_primary'=>0]))&&!sa_credit(array_replace($a,['contact_is_primary'=>0])),'only primary contact for now');
ck(!sa_credit(array_replace($a,['credit_limit'=>'0.00'])),'positive credit limit required');
ck(sa_credit(array_replace($a,['contact_credit_allowed'=>0])),'no separate contact opt-in for primary');
// Capture real catalogue and detail prepared SQL and parameter binding without a database driver.
class CapturePDO extends PDO {public array $calls=[];public function __construct(){} public function prepare(string $query,array $options=[]):PDOStatement|false{return new CaptureStatement($this,$query);} }
class CaptureStatement extends PDOStatement {public function __construct(private CapturePDO $p,private string $sql){} public function execute(?array $params=null):bool{$this->p->calls[]=[$this->sql,$params];return true;} public function fetchColumn(int $column=0):mixed{return 0;} public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return [];}public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return false;}}
foreach([false,true] as $trade){$p=new CapturePDO;shop_catalogue_rows($p,'solid flags','1',1,$trade);foreach($p->calls as [$sql,$params]){ck(substr_count($sql,'?')===count($params),'catalogue parameters');ck(str_contains($sql,'v.trade')===$trade,'trade variant projection');ck(str_contains($sql,'b.trade')===$trade,'trade bundle projection');}}
$p=new CapturePDO;shop_detail($p,'bundle',1,0,1,false);ck(!str_contains($p->calls[0][0],'b.trade'),'public bundle query');shop_detail($p,'bundle',1,0,1,true);ck(str_contains($p->calls[1][0],'b.trade'),'trade bundle query');
// Exercise actual registration master creation with a recording PDO double.
class MasterPDO extends PDO {public array $calls=[];private int $id=100;public function __construct(){}public function prepare(string $query,array $options=[]):PDOStatement|false{return new MasterStatement($this,$query);}public function lastInsertId(?string $name=null):string|false{return (string)++$this->id;}}
class MasterStatement extends PDOStatement {public function __construct(private MasterPDO $p,private string $sql){}public function execute(?array $params=null):bool{$this->p->calls[]=[$this->sql,$params];return true;}public function fetchColumn(int $column=0):mixed{return 1;}}
foreach(['','Existing Golf Club'] as $org){$p=new MasterPDO;$ids=sa_create_master($p,['name'=>'New Person','organisation'=>$org,'phone'=>''],'new@example.com');ck($ids===[101,102],'new independent customer and contact');ck(count($p->calls)===4,'no existing customer lookup');ck(str_contains($p->calls[1][0],"'retail','prepaid'"),'explicit retail prepaid defaults');ck($p->calls[1][1][1]===($org?:'New Person'),'organisation optional');ck($p->calls[2][1][0]===101,'contact linked to newly created customer');}
echo "$n shop account checks passed. No database writes performed.\n";
