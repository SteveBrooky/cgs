<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../app/customers.php';
require_once __DIR__.'/../app/sales.php';
require_once __DIR__.'/../app/quotation_lines.php';
require_once __DIR__.'/../app/quotation_document.php';
require_once __DIR__.'/../app/sales_order.php';
require_once __DIR__.'/../app/order_management.php';
require_once __DIR__.'/../app/order_amendment.php';
require_once __DIR__.'/../app/inventory.php';
require_once __DIR__.'/../app/stock_allocation.php';
require_once __DIR__.'/../app/customer_workspace.php';
require_once __DIR__.'/../app/direct_sales.php';
require_once __DIR__.'/../app/release_authorisation.php';
require_once __DIR__.'/../app/fulfilment.php';
function e(mixed $x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$n=0;function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException('FAIL: '.$label);$n++;echo "PASS: $label\n";}
function rejects(callable $fn,string $label):void{try{$fn();}catch(InvalidArgumentException){check(true,$label);return;}check(false,$label);}
$c=['id'=>1,'name'=>'Test club','email'=>'club@example.invalid','phone'=>'123','status'=>'active','pricing_entitlement'=>'trade','payment_arrangement'=>'account','credit_approved_at'=>'2026-12-01','credit_on_hold'=>0,'credit_limit'=>'5000.00','credit_terms'=>'30','system_key'=>null];
check(direct_terms($c,'prepay',100,0)==='Payment with order.','Prepayment does not imply receipt');
check(direct_terms($c,'account',10000,490000)==='Payment within 30 days of invoice.','Account order at remaining credit limit permitted');
rejects(fn()=>direct_terms($c,'account',10001,490000),'Credit limit exceeded by one cent');
rejects(fn()=>direct_terms(array_replace($c,['credit_on_hold'=>1]),'account',100,0),'Credit hold blocks account');
rejects(fn()=>direct_terms(array_replace($c,['system_key'=>'cash_sale']),'account',100,0),'Cash Sale cannot purchase on account');
rejects(fn()=>direct_terms(array_replace($c,['status'=>'inactive']),'prepay',100,0),'Inactive customer blocked');
rejects(fn()=>direct_terms($c,'invalid',100,0),'Invalid payment method blocked');
class DirectStmt extends PDOStatement{
 private mixed $result=null;public function __construct(private DirectDb $p,private string $sql){}
 public function execute(?array $params=null):bool{$params??=[];$this->p->queries[]=[$this->sql,$params];$q=$this->sql;
 if(str_contains($q,'SELECT * FROM cgs_customers'))$this->result=$this->p->customer;
 elseif(str_contains($q,'cgs_customer_contacts'))$this->result=['name'=>'Contact','email'=>'contact@example.invalid'];
 elseif(str_contains($q,'cgs_customer_addresses'))$this->result=['line1'=>'Road','city'=>'Town'];
 elseif(str_contains($q,'SELECT v.*,p.name parent_name'))$this->result=['sku'=>'TEST','name'=>'Red','parent_name'=>'Flag','retail'=>'20.00','trade'=>'18.00','cost'=>'10.00'];
 elseif(str_contains($q,'SELECT id,status,total_cents,order_snapshot'))$this->result=[];
 elseif(str_contains($q,'SELECT * FROM cgs_company_settings'))$this->result=qd_company_input(['legal_name'=>'Coherent Golf Supplies','trading_name'=>'Coherent Golf Supplies']);
 elseif(str_contains($q,'SELECT id,active FROM cgs_variants'))$this->result=['id'=>$params[0],'active'=>1];
 elseif(str_contains($q,'SELECT * FROM cgs_stock_levels'))$this->result=['supply_mode'=>'warehouse','on_hand'=>5];
 elseif(str_contains($q,'FROM cgs_assisted_offer_reservations'))$this->result=[];
 elseif(str_contains($q,'SELECT order_id,quantity FROM cgs_stock_allocations'))$this->result=[['order_id'=>99,'quantity'=>3]];
 elseif(str_starts_with($q,'INSERT INTO cgs_stock_allocations')||str_starts_with($q,'INSERT INTO cgs_stock_allocation_events'))$this->p->writes[]=[$q,$params];
 else throw new RuntimeException('Unexpected SQL: '.$q);return true;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->result;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->result;}
}
class DirectDb extends PDO{public array $queries=[],$writes=[];public function __construct(public array $customer){}public function inTransaction():bool{return true;}public function prepare(string $query,array $options=[]):PDOStatement|false{return new DirectStmt($this,$query);}}
$p=new DirectDb($c);$d=['customer'=>1,'items'=>[7=>'4']];$in=['fulfilment'=>'delivery','contact_id'=>'1','billing_address_id'=>'2','delivery_address_id'=>'3','freight'=>'10.00','method'=>'account','channel'=>'Phone'];
$r=direct_build($p,$d,$in);$s=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);
check($r['net_cents']===8200&&$r['gst_cents']===1230&&$r['total_cents']===9430,'Trade pricing and freight GST reconcile');
check($s['payment']==='Payment within 30 days of invoice.','Account terms snapshot');
check(iv_demand($s['commercial_order']['lines'])===['qty'=>[7=>4],'review'=>[]],'Stock demand excludes freight');
check($s['confirmed_customer']['contact']['name']==='Contact','Customer contact snapshot');
check(count(array_filter($p->queries,fn($q)=>str_contains($q[0],'FOR UPDATE')))>=5,'Customer, catalogue, address and credit reads locked');
rejects(fn()=>direct_build($p,$d,array_replace($in,['fulfilment'=>'collection'])),'Collection freight blocked');
rejects(fn()=>direct_build($p,['customer'=>1,'items'=>[]],$in),'Empty order rejected');
$order=$r+['id'=>1,'sales_source'=>'direct','status'=>'confirmed','row_version'=>2];
$a=ia_confirm_online($p,$order,42);check($a===[['sku'=>7,'needed'=>4,'reserved'=>2,'unallocated'=>2]],'Reserve available stock only');
check($p->writes[0][1]===[1,7,2,42]&&$p->writes[1][1][4]===42,'Actual staff actor attributed');
rejects(fn()=>ia_confirm_online($p,$order,null),'Direct order requires staff actor');
check(str_contains(om_html($order,'2026-12-11'),'Source: Direct sale'),'Confirmation HTML identifies direct sale');
$pre=direct_build($p,$d,array_replace($in,['method'=>'prepay']));$ps=json_decode($pre['order_snapshot'],true);check(!ra_state($pre+['id'=>2,'sales_source'=>'direct','status'=>'confirmed','row_version'=>2],$ps,$c,[])['clear'],'Unpaid direct sale cannot release');
check(ra_state($order,$s,$c,[])['clear'],'Account direct sale clears payment requirement only');
check($s['direct_delivery']['review_stock'][7]['ready']===2&&$s['direct_delivery']['review_stock'][7]['shortage']===2,'Pre-confirmation assessment deducts other reservations');
check(ff_delivery_policy($order,$s)==='complete','Direct order defaults to complete delivery');
$split=direct_build($p,$d,array_replace($in,['delivery_choice'=>'split']));$ss=json_decode($split['order_snapshot'],true);check(ff_delivery_policy($order,$ss)==='split','Direct split preference saved and enforced');
check(str_contains(om_html($split+['id'=>1,'sales_source'=>'direct'],'2026-12-11'),'Deliver available goods first'),'Agreed split arrangement appears in confirmation HTML');
rejects(fn()=>direct_build($p,['customer'=>1,'items'=>[7=>'2']],array_replace($in,['delivery_choice'=>'split'])),'Split rejected when all units available');
rejects(fn()=>direct_delivery_choice('delivery','split',[['ready'=>0,'shortage'=>3]]),'Split rejected when nothing available');
check(direct_delivery_choice('collection','split',[['ready'=>2,'shortage'=>2]])==='collection','Collection waits for complete order');
check(ff_delivery_policy($order,[])==='legacy','Existing direct orders retain previous rules');
$base=['checks'=>['Payment'=>[true,'Paid'],'Stock'=>[true,'Available'],'Production'=>[true,'Ready'],'Delivery details'=>[true,'Complete']],'release'=>['account'=>false,'paid'=>9430],'blockers'=>[],'authorised'=>false];
check(ff_workflow($order,$base,[])[1][2]==='ff-release','Payment cleared focuses release');
$base['authorised']=true;check(ff_workflow($order,$base,[])[1][2]==='ff-dispatch','Authorised focuses dispatch');
check(ff_workflow($order+['dispatched_at'=>'2026-12-11'],$base,[])[1][2]==='order-completion','Fully dispatched focuses completion');
check(ff_workflow($order+['dispatched_at'=>'2026-12-11'],$base,['complete'=>true])[1][2]==='','Completed order has no active panel');
$stock=[7=>['active'=>1,'supply_mode'=>'warehouse','on_hand'=>5,'reserved'=>2,'total_reserved'=>5]];
check(!ff_assess($order,$s,$c,$stock)['checks']['Stock'][0],'Direct complete delivery blocks short stock');
$sa=ff_assess($order,$ss,$c,$stock);check($sa['checks']['Stock'][0]&&$sa['dispatchPlan']===[0=>2],'Direct split delivery releases available two units only');
echo "$n combined direct sale and workflow checks passed (mock PDO and HTML; no live database).\n";
