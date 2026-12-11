<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/shop_accounts.php';
$n=0;function ck(bool $v,string $m):void{global $n;if(!$v)throw new RuntimeException($m);$n++;}
function reject(callable $f):void{try{$f();}catch(InvalidArgumentException){ck(true,'rejected');return;}ck(false,'expected rejection');}
class AddressPDO extends PDO {
 public array $calls=[],$row=[],$rows=[];public bool $tx=false,$committed=false,$rolled=false;public mixed $version=3;public int $count=0;
 public function __construct(){}public function beginTransaction():bool{return $this->tx=true;}public function inTransaction():bool{return $this->tx;}public function commit():bool{$this->tx=false;return $this->committed=true;}public function rollBack():bool{$this->tx=false;return $this->rolled=true;}public function prepare(string $query,array $options=[]):PDOStatement|false{return new AddressStatement($this,$query);}public function lastInsertId(?string $name=null):string|false{return '21';}
}
class AddressStatement extends PDOStatement {public function __construct(private AddressPDO $p,private string $sql){}public function execute(?array $params=null):bool{$this->p->calls[]=[$this->sql,$params];return true;}public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->p->row?:false;}public function fetchColumn(int $column=0):mixed{return str_contains($this->sql,'COUNT(*)')?$this->p->count:(str_contains($this->sql,'row_version')?$this->p->version:10);}public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->p->rows;}}
$a=['id'=>7,'auth_version'=>3,'status'=>'active','customer_status'=>'active','email_verified_at'=>'2026-12-06','customer_id'=>10,'contact_id'=>20];
$post=['action'=>'address_save','address_id'=>'0','row_version'=>'0','label'=>' Club office ','line1'=>'12 Example Rd','city'=>'Masterton','postcode'=>'0581','billing'=>'1','delivery'=>'1','default_billing'=>'1','default_delivery'=>'1','delivery_instructions'=>'Rear entrance','customer_id'=>'999','active'=>'0'];
$v=sad_values($post);ck($v['label']==='Club office','trim');ck($v['postcode']==='0581','leading zero');ck($v['default_billing']===1&&$v['default_delivery']===1,'both defaults');ck(!isset($v['customer_id'],$v['active']),'no injected fields');ck($v['delivery_instructions']==='Rear entrance','instructions');
foreach(['label'=>'','line1'=>'','city'=>'','postcode'=>'123','billing'=>'2','delivery'=>[],'delivery_instructions'=>str_repeat('a',501)] as $k=>$bad)reject(fn()=>sad_values(array_replace($post,[$k=>$bad])));
reject(fn()=>sad_values(array_replace($post,['billing'=>'0'])));reject(fn()=>sad_values(array_replace($post,['delivery'=>'0'])));reject(fn()=>sad_values(array_replace($post,['billing'=>'0','delivery'=>'0','default_billing'=>'0','default_delivery'=>'0'])));
foreach(['-1','00','1e3',[],null,'9999999999999999999'] as $bad)reject(fn()=>sad_id($bad));ck(sad_id('0',true)===0,'new ID');
$session=['account_id'=>7,'account_version'=>3,'cart'=>[1]];$p=new AddressPDO;$p->row=$a;ck(sad_save($p,$post,$session)==='Address saved.','create');ck($p->committed,'commit');ck($p->calls[1][1]===[10],'parent lock');ck($p->calls[3][1]===[10,0]&&$p->calls[4][1]===[10,0],'defaults scoped');ck($p->calls[5][1][0]===10,'insert own customer');ck($session['cart']===[1],'cart preserved');
$p=new AddressPDO;$p->row=$a;$edit=array_replace($post,['address_id'=>'21','row_version'=>'3']);sad_save($p,$edit,$session);ck($p->calls[2][1]===[21,10],'ownership lock');ck(array_slice($p->calls[5][1],-2)===[21,10],'update scoped');
foreach([false,4] as $version){$p=new AddressPDO;$p->row=$a;$p->version=$version;reject(function()use($p,$edit,&$session){sad_save($p,$edit,$session);});ck($p->rolled&&count($p->calls)===3,'stale or foreign rejected');}
$p=new AddressPDO;$p->row=$a;$p->count=50;reject(function()use($p,$post,&$session){sad_save($p,$post,$session);});ck($p->rolled&&count($p->calls)===3,'cap');
$p=new AddressPDO;$p->row=$a;$remove=['action'=>'address_remove','address_id'=>'21','row_version'=>'3','confirm_remove'=>'1'];sad_save($p,$remove,$session);ck(str_contains($p->calls[3][0],'SET active=0,default_billing=0,default_delivery=0'),'soft remove');ck($p->calls[3][1]===[21,10],'remove ownership');
reject(function()use($p,$remove,&$session){sad_save($p,array_replace($remove,['confirm_remove'=>'0']),$session);});
$p=new AddressPDO;$p->row=$a;$empty=[];reject(function()use($p,$post,&$empty){sad_save($p,$post,$empty);});ck($p->rolled&&!$p->calls,'anonymous denied');
$p=new AddressPDO;$p->row=array_replace($a,['customer_status'=>'hold']);reject(function()use($p,$post,&$session){sad_save($p,$post,$session);});ck($p->rolled&&count($p->calls)===1,'held customer denied');
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}function shop_url(string $page):string{return '/shop/?page='.$page;}
$p=new AddressPDO;$p->rows=[array_replace($v,['id'=>21,'row_version'=>3,'label'=>'<script>'])];$_GET=[];ob_start();sad_render($p,$a,'token');$html=ob_get_clean();ck(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>'),'escaping');ck($p->calls[0][1]===[10],'list owned');ck(str_contains($html,'Default billing')&&str_contains($html,'Default delivery'),'defaults visible');
$_GET=['address'=>'21'];ob_start();sad_render($p,$a,'token',['address_id'=>'21','row_version'=>'3','label'=>'Draft']);$html=ob_get_clean();ck(str_contains($html,'value="Draft"'),'draft retained');ck(!str_contains($html,'name="customer_id"'),'no customer id');
$_GET=['address'=>'999'];ob_start();sad_render($p,$a,'token');$html=ob_get_clean();ck(str_contains($html,'Address not found.')&&!str_contains($html,'value="999"'),'foreign edit unavailable');
$_GET=['address'=>'bad'];ob_start();sad_render($p,$a,'token');$html=ob_get_clean();ck(str_contains($html,'Address not found.'),'invalid URL handled');
$front=file_get_contents(__DIR__.'/../shop/index.php');ck(strpos($front,'shop_cart_token_valid($_POST')<strpos($front,'sa_post(shop_db()'),'CSRF before writes');
echo "$n saved address checks passed (PDO doubles and HTML, no live database writes).\n";
