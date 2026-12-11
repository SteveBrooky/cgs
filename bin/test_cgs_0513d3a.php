<?php
if(PHP_SAPI!=='cli')exit;
foreach(['shop_accounts','shop_checkout','shop_cart'] as $f)require_once __DIR__.'/../app/'.$f.'.php';
function e($s):string{return htmlspecialchars((string)$s,ENT_QUOTES);}
function shop_url($p):string{return '/shop/?page='.$p;}
$n=0;function ck($v){global $n;if(!$v)throw new RuntimeException('Check failed: '.($n+1));$n++;}
class LockStmt extends PDOStatement {
 public function __construct(private mixed $value){}
 public function execute(?array $params=null):bool{return true;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->value;}
 public function fetchColumn(int $column=0):mixed{return $this->value;}
}
class LockDb extends PDO {
 public function __construct(public array $row,public string $json){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new LockStmt(str_contains($query,'snapshot_json')?$this->json:$this->row);}
}
$q=['identity'=>'guest','contact'=>['name'=>'Test purchaser','email'=>'test@example.com'],'addresses'=>['delivery'=>['postcode'=>'5713'],'billing'=>['postcode'=>'5713']],'lines'=>[['qty'=>2,'name'=>'Flag','variant_name'=>'Red','unit'=>4500]],'delivery'=>['label'=>'Courier','ex'=>10000,'freight'=>1000,'charges'=>[1000],'gst'=>1500,'total'=>11500]];
$row=['id'=>1,'reference'=>'abc','method'=>'harness','status'=>'simulated_authorised','amount_cents'=>11500];
$db=new LockDb($row,json_encode($q));$s=[];ck(cl_lookup($db,$s)===null);cl_track($s,str_repeat('a',64));ck(cl_lookup($db,$s)===$row);ck(cl_snapshot($db,$row)===$q);
foreach(['pending','declined','cancelled'] as $status){$db->row['status']=$status;ck(cl_lookup($db,$s)===null);}
$db->row['status']='account_authorised';ck(cl_lookup($db,$s)!==null);ck(!cl_authorised(null));ck(cl_authorised($row));
$bad=$row;$bad['amount_cents']=1;try{cl_snapshot($db,$bad);ck(false);}catch(RuntimeException $e){ck(true);}
$reordered=$q;ksort($reordered);$db->json=json_encode($reordered);ck(cl_snapshot($db,$row)===$reordered);
function renderLock($q,$row,$a){ob_start();cl_render($q,$row,$a);return ob_get_clean();}
$html=renderLock($q,$row,null);foreach(['Checkout locked','No money received','Test purchaser','$115.00','Do not pay again'] as $text)ck(str_contains($html,$text));foreach(['Back to cart','Back to delivery','<form','payment_start','Continue shopping'] as $text)ck(!str_contains($html,$text));
$q['identity']='account:2:1';$html=renderLock($q,$row,['id'=>3,'auth_version'=>1]);ck(!str_contains($html,'Test purchaser'));ck(!str_contains($html,'abc'));ck(cl_can_review($q,['id'=>2,'auth_version'=>1]));ck(!cl_can_review($q,null));
echo "$n D3A checks passed (mock PDO and rendered HTML; no live database).\n";
