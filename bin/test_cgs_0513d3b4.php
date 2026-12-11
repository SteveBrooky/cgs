<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
foreach(['shop_product','shop_cart','shop_accounts','shop_checkout','shop_online_order','shop_saved_cart'] as $f)require_once __DIR__.'/../app/'.$f.'.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES);}
$n=0;function ck(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException('FAIL: '.$name);$n++;echo "PASS: $name\n";}
class CartDB extends PDO {
 public array $rows=[],$payments=[],$orders=[],$snapshots=[];private bool $tx=false;private array $backup=[];
 public function __construct(){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new CartStmt($this,$query);}
 public function beginTransaction():bool{$this->backup=$this->rows;$this->tx=true;return true;}
 public function commit():bool{$this->tx=false;return true;}
 public function rollBack():bool{$this->rows=$this->backup;$this->tx=false;return true;}
 public function inTransaction():bool{return $this->tx;}
}
class CartStmt extends PDOStatement {
 private mixed $result=false;
 public function __construct(private CartDB $db,private string $sql){}
 public function execute(?array $params=null):bool{
  $a=$params??[];$d=$this->db;$q=$this->sql;
  if(str_contains($q,'GET_LOCK')||str_contains($q,'RELEASE_LOCK'))$this->result=1;
  elseif(str_starts_with($q,'SELECT * FROM cgs_shop_saved_carts'))$this->result=$d->rows[$a[0]]??false;
  elseif(str_starts_with($q,'INSERT INTO cgs_shop_saved_carts')){$d->rows[$a[0]]=['cart_key'=>$a[0],'account_id'=>$a[1],'cart_json'=>$a[2],'preview_json'=>$a[3],'payment_key'=>$a[4],'revision'=>1+($d->rows[$a[0]]['revision']??0),'updated_at'=>'2026-12-10 20:00:00'];}
  elseif(str_contains($q,'cgs_payment_requests'))$this->result=$d->payments[$a[0]]??false;
  elseif(str_contains($q,'cgs_sales_orders'))$this->result=$d->orders[$a[0]]??false;
  elseif(str_contains($q,'snapshot_json'))$this->result=$d->snapshots[$a[0]]??false;
  else throw new RuntimeException('Unexpected SQL '.$q);return true;
 }
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->result;}
 public function fetchColumn(int $column=0):mixed{return $this->result;}
}
$db=new CartDB();$g=hash('sha256','guest:example');$a=pc_account_key(5);$b=pc_account_key(6);$acct=['id'=>5,'auth_version'=>1];
$line=['kind'=>'product','id'=>1,'variant'=>2,'qty'=>3];$key=shop_cart_key('product',1,2);$cart=[$key=>$line];$lookup=static fn($l,$q)=>null;
ck(pc_token(str_repeat('a',64))&&!pc_token('bad'),'Opaque token validation');ck($a!==$b&&$g!==$a,'Separate account/guest keys');
ck(pc_normalise([$line])===$cart,'Canonical line shape');try{pc_normalise([$line,$line]);ck(false,'duplicate');}catch(RuntimeException $e){ck(true,'Duplicate line rejected');}
ck(pc_merge($cart,$cart)[$key]['qty']===6,'Merge sums quantities');$huge=$cart;$huge[$key]['qty']=9999;try{pc_merge($huge,$cart);ck(false,'limit');}catch(InvalidArgumentException $e){ck(true,'Merge quantity limit');}
ck(pc_changes([$key=>['unit'=>100,'stock'=>'available','available'=>3]],[$key=>['unit'=>200,'stock'=>'backorder','available'=>1]])!=='','Price and availability change detected');
$s=['cart'=>$cart];pc_attach($db,$g,null,$s,null,$lookup);ck(pc_read($db,$g,null)['lines']===$cart,'Adopt existing guest cart');
$s2=['cart'=>[]];pc_attach($db,$g,null,$s2,null,$lookup);ck($s2['cart']===$cart,'Guest recovered in new session');
ck(!pc_login($db,$g,$acct,$s2,$lookup),'First login transfers guest cart without prompt');ck(pc_read($db,$a,5)['lines']===$cart&&pc_read($db,$g,null)['lines']===[],'Guest transfer clears anonymous copy');
$new=['cart'=>[]];pc_attach($db,$a,5,$new,$acct,$lookup);ck(!empty($new['pc_prompt'])&&$new['cart']===$cart,'Account recovery prompts on another device');
$other=['cart'=>[]];pc_attach($db,$b,6,$other,['id'=>6,'auth_version'=>1],$lookup);ck(!$other['cart'],'Different login cannot see account cart');
pc_write($db,$g,null,$cart,pc_preview($cart,$lookup),null);pc_choose($db,$a,5,$g,$new,'saved_merge',$lookup);ck($new['cart'][$key]['qty']===6&&empty($new['pc_prompt']),'Merge recovery');
ck(pc_read($db,$g,null)['lines']===[],'Merge consumes guest copy');
$stale=$s2;$stale['cart_token']='old';pc_attach($db,$a,5,$stale,$acct,$lookup);ck($stale['cart'][$key]['qty']===6&&$stale['cart_token']!=='old','Stale session refreshed and token rotated');
pc_choose($db,$a,5,$g,$stale,'saved_new',$lookup);ck($stale['cart']===[]&&pc_read($db,$a,5)['lines']===[],'Start new clears old account cart');
$payment=str_repeat('f',64);$q=['identity'=>'account:5:1','delivery'=>['ex'=>100,'freight'=>0,'charges'=>[0],'gst'=>15,'total'=>115]];
$db->payments[$payment]=['id'=>10,'status'=>'simulated_authorised','checkout_key'=>$payment,'amount_cents'=>115];$db->snapshots[10]=json_encode($q);
pc_write($db,$a,5,$cart,pc_preview($cart,$lookup),$payment);$s3=['cart'=>[]];$state=pc_attach($db,$a,5,$s3,$acct,$lookup);ck(!$state['blocked']&&$s3['payment_active_key']===$payment&&empty($s3['pc_prompt']),'Authorised account cart locked on recovery');
$db->orders[10]=['id'=>22];$s4=['cart'=>[]];pc_attach($db,$a,5,$s4,$acct,$lookup);ck($s4['cart']===[]&&$s4['completed_purchase']['id']===22&&pc_read($db,$a,5)['payment_key']===null,'Committed purchase clears saved cart after interruption');
unset($db->orders[10]);pc_write($db,$g,null,$cart,pc_preview($cart,$lookup),$payment);$guestNew=['cart'=>[]];$state=pc_attach($db,$g,null,$guestNew,null,$lookup);ck($state['blocked']&&$guestNew['cart']===[],'Lost guest session blocks paid cart without exposing snapshot');
$pending=str_repeat('d',64);$db->payments[$pending]=['id'=>11,'status'=>'pending','checkout_key'=>$pending];
$paySession=['cart'=>$cart,'payment_active_key'=>$pending];pc_save($db,$a,5,$paySession,$lookup);ck(pc_read($db,$a,5)['payment_key']===$pending,'Pending payment pointer saved');
$view=['cart'=>$cart];pc_save($db,$a,5,$view,$lookup);ck(pc_read($db,$a,5)['payment_key']===$pending,'Unchanged cart does not erase pending pointer');
$paySession['cart']=[];unset($paySession['payment_active_key']);$paySession['completed_purchase']=['id'=>33];pc_save($db,$a,5,$paySession,$lookup);ck(pc_read($db,$a,5)['lines']===[]&&pc_read($db,$a,5)['payment_key']===null,'Successful checkout clears persistent cart and pointer');
ob_start();pc_render($cart,$cart,'token','/shop/?page=cart',['preview'=>[],'updated_at'=>'2026-12-10'],'');$html=ob_get_clean();ck(str_contains($html,'Continue previous cart')&&str_contains($html,'Merge both carts')&&str_contains($html,'Use current guest cart instead')&&str_contains($html,'10/12/2026'),'Recovery choices and NZ date rendered');
echo "$n persistent cart checks passed (mock PDO and rendered HTML; no live database).\n";
