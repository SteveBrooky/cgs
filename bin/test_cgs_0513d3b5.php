<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
foreach(['shop_product','shop_cart','shop_accounts','shop_checkout','shop_online_order','shop_saved_cart','shop_payment_recovery'] as $f)require_once __DIR__.'/../app/'.$f.'.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES);}
$n=0;function ck(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException('FAIL: '.$name);$n++;echo "PASS: $name\n";}
class CartDB extends PDO {
 public array $rows=[],$payments=[],$orders=[],$snapshots=[],$events=[]; public mixed $latest=false;private bool $tx=false;private array $backup=[];
 public function __construct(){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new CartStmt($this,$query);}
 public function beginTransaction():bool{$this->backup=$this->rows;$this->tx=true;return true;}
 public function commit():bool{$this->tx=false;return true;}
 public function rollBack():bool{$this->rows=$this->backup;$this->tx=false;return true;}
 public function inTransaction():bool{return $this->tx;}
}
class CartStmt extends PDOStatement {
 private mixed $result=false;private int $affected=0;
 public function __construct(private CartDB $db,private string $sql){}
 public function execute(?array $params=null):bool{
  $a=$params??[];$d=$this->db;$q=$this->sql;
  if(str_contains($q,'GET_LOCK')||str_contains($q,'RELEASE_LOCK'))$this->result=1;
  elseif(str_starts_with($q,'SELECT * FROM cgs_shop_saved_carts'))$this->result=$d->rows[$a[0]]??false;
  elseif(str_starts_with($q,'INSERT INTO cgs_shop_saved_carts')){$d->rows[$a[0]]=['cart_key'=>$a[0],'account_id'=>$a[1],'cart_json'=>$a[2],'preview_json'=>$a[3],'payment_key'=>$a[4],'revision'=>1+($d->rows[$a[0]]['revision']??0),'updated_at'=>'2026-12-10 20:00:00'];}
  elseif(str_contains($q,'JOIN cgs_payment_requests')){$this->result=$d->latest;}
  elseif(str_starts_with($q,'UPDATE cgs_payment_requests')){foreach($d->payments as &$r)if($r['id']===$a[0]&&$r['status']==='pending'){$r['status']='cancelled';$this->affected=1;}unset($r);}
  elseif(str_starts_with($q,'INSERT INTO cgs_payment_events')){$d->events[]=$a[0];}
  elseif(str_contains($q,'cgs_payment_requests'))$this->result=$d->payments[$a[0]]??false;
  elseif(str_contains($q,'cgs_sales_orders'))$this->result=$d->orders[$a[0]]??false;
  elseif(str_contains($q,'snapshot_json'))$this->result=$d->snapshots[$a[0]]??false;
  else throw new RuntimeException('Unexpected SQL '.$q);return true;
 }
 public function rowCount():int{return $this->affected;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->result;}
 public function fetchColumn(int $column=0):mixed{return $this->result;}
}
$db=new CartDB();$acct=['id'=>5,'auth_version'=>1,'customer_id'=>9];$key=pc_account_key(5);$guest=hash('sha256','guest:test');$payment=str_repeat('a',64);$line=['kind'=>'product','id'=>1,'variant'=>2,'qty'=>3];$cart=[shop_cart_key('product',1,2)=>$line];$lookup=static fn($l,$n)=>null;
$q=['identity'=>'account:5:1','customer_id'=>9,'delivery'=>['ex'=>100,'freight'=>0,'charges'=>[0],'gst'=>15,'total'=>115]];
$db->payments[$payment]=['id'=>10,'checkout_key'=>$payment,'status'=>'pending','method'=>'harness','amount_cents'=>115];$db->snapshots[10]=json_encode($q);
pc_write($db,$key,5,$cart,[], $payment);$s=['cart'=>[]];$state=pc_attach($db,$key,5,$s,$acct,$lookup);ck(!$state['blocked']&&$s['pc_pending_recovery']===$payment&&!isset($s['pc_prompt']),'Interrupted account payment takes priority over cart recovery');
ck(!pr_pending($db,$db->payments[$payment],['id'=>6,'auth_version'=>1,'customer_id'=>9]),'Other contact cannot recover attempt');
ck(!pr_pending($db,$db->payments[$payment],['id'=>5,'auth_version'=>2,'customer_id'=>9]),'Changed authentication version requires review');
ck(!pr_pending($db,$db->payments[$payment],['id'=>5,'auth_version'=>1,'customer_id'=>10]),'Changed customer association rejected');
pr_restart($db,$key,5,$s,$acct,$lookup);ck($db->payments[$payment]['status']==='cancelled'&&$db->events===[10],'Pending attempt cancelled and event recorded');ck($s['cart']===$cart&&!isset($s['pc_pending_recovery'])&&pc_read($db,$key,5)['payment_key']===null,'Cart preserved and payment pointer cleared');
try{pr_restart($db,$key,5,$s,$acct,$lookup);ck(false,'repeated restart');}catch(InvalidArgumentException $e){ck(true,'Repeated cancellation rejected');}
$db->payments[$payment]['status']='simulated_authorised';pc_write($db,$key,5,$cart,[],$payment);$s=['cart'=>[],'pc_pending_recovery'=>$payment];$state=pc_attach($db,$key,5,$s,$acct,$lookup);ck(!$state['blocked']&&$s['payment_active_key']===$payment&&!isset($s['pc_pending_recovery']),'Authorisation takes precedence over restart');
try{pr_restart($db,$key,5,$s,$acct,$lookup);ck(false,'paid restart');}catch(InvalidArgumentException $e){ck(true,'Authorised attempt cannot be cancelled by recovery');}
$db->orders[10]=['id'=>22];$s=['cart'=>[]];pc_attach($db,$key,5,$s,$acct,$lookup);ck($s['completed_purchase']['id']===22&&$s['cart']===[],'Recorded order recovered without duplicate cart');
$db->latest=$db->payments[$payment]+['order_id'=>22];$receipt=pr_latest($db,$acct);ck($receipt['id']===22&&$receipt['quote']===$q,'Latest confirmation from immutable snapshot');
try{pr_latest($db,['id'=>6,'auth_version'=>1,'customer_id'=>9]);ck(false,'wrong owner');}catch(RuntimeException $e){ck(true,'Receipt owner independently validated');}
$db->latest=false;ck(pr_latest($db,$acct)===null,'No receipt returns null');
$db->payments[$payment]['status']='pending';$db->snapshots[10]=json_encode(array_replace($q,['identity'=>'guest']));pc_write($db,$guest,null,$cart,[],$payment);$s=['cart'=>[]];$state=pc_attach($db,$guest,null,$s,null,$lookup);ck(!$state['blocked']&&isset($s['pc_pending_recovery']),'Guest pending attempt can restart without revealing personal details');
$db->payments[$payment]['status']='simulated_authorised';unset($db->orders[10]);$s=['cart'=>[]];$state=pc_attach($db,$guest,null,$s,null,$lookup);ck($state['blocked']&&!$s['cart'],'Lost guest session blocks authorised purchase');
function shop_url(string $page='home'):string{return '/shop/?page='.$page;}
ob_start();pr_render_pending(str_repeat('a',64),'');$html=ob_get_clean();ck(str_contains($html,'restart_payment')&&str_contains($html,'cart_token')&&!str_contains($html,'account:5:1'),'Pending form exposes no payment identifiers or personal details');
echo "$n payment recovery checks passed (mock PDO; no live database).\n";
