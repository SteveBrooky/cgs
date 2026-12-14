<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../app/shop_checkout.php';
require_once __DIR__.'/../app/shop_online_order.php';
require_once __DIR__.'/../app/release_authorisation.php';
require_once __DIR__.'/../app/fulfilment.php';
require_once __DIR__.'/../app/customers.php';
if(in_array('--db',$argv,true))require_once __DIR__.'/../app/bootstrap.php';
else {function e(mixed $x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}}
$n=0;function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException('FAIL: '.$label);$n++;echo "PASS: $label\n";}
// Exercise the actual reservation service using a controlled in-memory PDO double.
class AllocationStmt extends PDOStatement {
 public function __construct(private AllocationDb $p,private string $sql){}
 private mixed $data=null;
 public function execute(?array $params=null):bool {
  $params??=[];$this->p->calls[]=[$this->sql,$params];
  if(str_contains($this->sql,'SELECT id,active FROM cgs_variants'))$this->data=['id'=>$params[0],'active'=>1];
  elseif(str_contains($this->sql,'SELECT * FROM cgs_stock_levels'))$this->data=['supply_mode'=>'warehouse','on_hand'=>5];
  elseif(str_contains($this->sql,'FROM cgs_assisted_offer_reservations'))$this->data=[];
  elseif(str_contains($this->sql,'SELECT order_id,quantity FROM cgs_stock_allocations'))$this->data=[['order_id'=>99,'quantity'=>3]];
  elseif(str_starts_with($this->sql,'INSERT INTO cgs_stock_allocations')||str_starts_with($this->sql,'INSERT INTO cgs_stock_allocation_events')){$this->p->writes[]=[$this->sql,$params];}
  else throw new RuntimeException('Unexpected SQL: '.$this->sql);
  return true;
 }
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->data;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->data;}
}
class AllocationDb extends PDO {
 public array $calls=[],$writes=[]; public bool $transaction=true;
 public function __construct(){}
 public function inTransaction():bool{return $this->transaction;}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new AllocationStmt($this,$query);}
}
$sku=['kind'=>'sku','catalogue_id'=>7,'quantity'=>4,'description'=>'Flag','unit_price'=>'20.00','unit_cost'=>'10.00','discount_percent'=>'0'];
$freight=['kind'=>'service','reference'=>'FREIGHT','description'=>'Delivery','quantity'=>1,'unit_price'=>'10.00','unit_cost'=>'0.00','discount_percent'=>'0','catalogue_snapshot'=>['classification'=>'extra','basis'=>'per_order'],'requirements'=>''];
check(iv_demand([$sku,$freight])===['qty'=>[7=>4],'review'=>[]],'Freight is not a production requirement');
$special=$freight;$special['requirements']='Special handling';check(count(iv_demand([$special])['review'])===1,'Special requirements retained');
$ordinary=$freight;$ordinary['reference']='EMBROIDERY';check(count(iv_demand([$ordinary])['review'])===1,'Other service review retained');
$lines=[$sku,$freight];$terms=['title'=>'Online purchase','show_line_prices'=>1,'gst_percent'=>'15','discount_percent'=>'0','terms'=>'','customer_notes'=>''];
$company=qd_company_input(['legal_name'=>'Coherent Golf Supplies','trading_name'=>'Coherent Golf Supplies']);
$t=ql_commercial_totals($lines,'15','0');
$snapshot=['commercial_order'=>['order_terms'=>$terms,'lines'=>$lines,'company'=>$company,'totals'=>$t],'confirmed_customer'=>['customer'=>['name'=>'Test customer'],'contact'=>['name'=>'Test purchaser'],'billing'=>['line1'=>'Test road'],'delivery'=>['line1'=>'Test road']],'payment'=>'Simulated payment authorised — no money received.','online_checkout'=>[]];
$r=['id'=>1,'sales_source'=>'online','status'=>'confirmed','payment_id'=>2,'row_version'=>2,'order_snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR),'customer_po'=>'','required_date'=>null,'fulfilment'=>'delivery','net_cents'=>$t['net'],'gst_cents'=>$t['tax'],'total_cents'=>$t['total']];
$p=new AllocationDb();$a=ia_confirm_online($p,$r,null);
check($a===[['sku'=>7,'needed'=>4,'reserved'=>2,'unallocated'=>2]],'Reserve free stock only; retain shortage');
check(count($p->writes)===2,'Allocation and audit event written');
check($p->writes[0][1]===[1,7,2,null],'System reservation uses no fictitious user');
check($p->writes[1][1]===[1,7,0,2,null,'Automatic reservation on online order confirmation'],'System audit event retains quantity change');
check(count(array_filter($p->calls,fn($call)=>str_contains($call[0],'FOR UPDATE')))===4,'SKU, level and both reservation ledgers locked');
$p=new AllocationDb();$a=ia_confirm_online($p,$r,42);check($p->writes[0][1][3]===42&&$p->writes[1][1][4]===42,'Staff confirmation still attributes actual actor');
$p=new AllocationDb();$p->transaction=false;try{ia_confirm_online($p,$r,null);check(false,'Require transaction');}catch(InvalidArgumentException){check(!$p->writes,'Require transaction');}
$p=new AllocationDb();$bad=$r;$bad['status']='recorded';try{ia_confirm_online($p,$bad,null);check(false,'Require confirmed order');}catch(InvalidArgumentException){check(!$p->writes,'Require confirmed order');}
$html=om_html($r,'2026-12-09');check(str_contains($html,'Source: Online')&&str_contains($html,'no money received')&&str_contains($html,'$103.50'),'Original confirmation HTML uses correct source and total');
$code=file_get_contents(__DIR__.'/../app/shop_online_order.php');check(str_contains($code,'oo_auto_confirm($p,$order);')&&strpos($code,'oo_auto_confirm($p,$order);')<strpos($code,'$p->commit();return $id;'),'Confirmation precedes order commit');
check(str_contains($code,'if($existing){$p->commit();return (int)$existing[\'id\'];}'),'Existing payment order returns without second allocation');
check(str_contains($code,'if($p->inTransaction())$p->rollBack();throw $e;'),'Failed confirmation rolls back order transaction');
$customer=['status'=>'active','credit_on_hold'=>0];$events=[['id'=>1,'event_type'=>'payment','order_key'=>ra_key($r),'paid_cents'=>$r['total_cents']]];
check(!ra_state($r,$snapshot,$customer,$events)['clear'],'Simulated order remains blocked for dispatch');
if(in_array('--db',$argv,true)){
 $pdo=db();foreach(['cgs_order_events'=>'actor_id','cgs_order_confirmations'=>'confirmed_by','cgs_stock_allocations'=>'updated_by','cgs_stock_allocation_events'=>'actor_id'] as $table=>$column){$cols=array_column($pdo->query('SHOW COLUMNS FROM '.$table)->fetchAll(),null,'Field');check(($cols[$column]['Null']??'')==='YES',$table.' permits system actor');}
 check(class_exists(\Dompdf\Dompdf::class)||is_file(dirname(__DIR__).'/vendor/autoload.php'),'Composer autoloader available');
 $pdf=om_pdf($r,'2026-12-09');check(str_starts_with($pdf,'%PDF-')&&strlen($pdf)>1000,'Actual confirmation PDF generation');
}
echo "$n D3B.2B.1a checks passed (mock allocation, no database writes).\n";
