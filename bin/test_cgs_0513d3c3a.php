<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
ob_start();require __DIR__.'/test_cgs_0513d3c3.php';ob_end_clean();$n=0;
require_once __DIR__.'/../app/dispatch.php';
require_once __DIR__.'/../app/order_completion.php';
$cash=array_replace($fixture->customer,['system_key'=>'cash_sale','payment_arrangement'=>'prepay','credit_approved_at'=>null]);
$baseCash=['cash_name'=>'Purchaser','cash_phone'=>'123','billing_address_id'=>'none','delivery_address_id'=>'new','cash_delivery_line1'=>'10 Road','cash_delivery_city'=>'Town','cash_delivery_postcode'=>'5810'];
foreach(['collection','delivery'] as $mode){
 [$contact,$bill,$del]=direct_addresses($p,$cash,$baseCash,$mode);
 check($bill===null&&$contact['name']==='Purchaser'&&($mode==='collection'?$del===null:$del['line1']==='10 Road'),'Cash Sale '.$mode.' accepts omitted billing');
 check(direct_address_default([],'billing',true,$mode)==='none','Optional billing default for '.$mode);
 $h=address_html(['fulfilment'=>$mode],[],true);check(str_contains($h,'value="none" selected')&&str_contains($h,'Billing address (optional)'),'Optional billing choice rendered for '.$mode);
 $row=direct_build(new DirectDb($cash),['customer'=>1,'items'=>[7=>'4']],$baseCash+['fulfilment'=>$mode,'method'=>'eftpos','channel'=>'Walk-in','freight'=>'0']);
 $snap=json_decode($row['order_snapshot'],true,512,JSON_THROW_ON_ERROR);check($snap['confirmed_customer']['billing']===null,'Null billing survives complete commercial snapshot: '.$mode);
 check(qd_address($snap['confirmed_customer']['billing'])==='','Optional billing safe for document rendering');
 check(ff_assess($row+['id'=>1,'status'=>'confirmed','sales_source'=>'direct'],$snap,$cash,[])['checks']['Delivery details'][0],'Fulfilment details valid without billing: '.$mode);
}
[$contact,$bill,$del]=direct_addresses($p,$cash,array_replace($baseCash,['billing_address_id'=>'new','cash_billing_line1'=>'8 Bill Road','cash_billing_city'=>'Town']),'delivery');check($bill['line1']==='8 Bill Road','Cash customer can supply separate billing address');
[$contact,$bill,$del]=direct_addresses($p,$cash,array_replace($baseCash,['billing_address_id'=>'same']),'delivery');check($bill===$del,'Cash customer can still use delivery for billing');
rejects(fn()=>direct_addresses($p,$cash,array_replace($baseCash,['billing_address_id'=>'new']),'collection'),'Explicit manual billing requires complete address');
rejects(fn()=>direct_addresses($p,$cash,array_replace($baseCash,['cash_delivery_city'=>'']),'delivery'),'Cash delivery still requires complete delivery address');
rejects(fn()=>direct_addresses($p,$cash,$baseCash+['save_billing'=>'1'],'collection'),'Cash master saving remains prohibited');
rejects(fn()=>direct_addresses($p,$customer,array_replace($base,['billing_address_id'=>'none']),'delivery'),'Registered customer cannot bypass billing');
rejects(fn()=>direct_addresses($p,$cash,array_replace($baseCash,['delivery_address_id'=>'none']),'delivery'),'No-address choice cannot be used for delivery');
$blank=['cash_billing_line1'=>'','cash_delivery_line1'=>''];$old=['billing'=>null,'delivery'=>null];
check(oa_order_addresses($p,['sales_source'=>'direct','customer_id'=>1],$cash,$old,$blank,'collection')===$old,'Direct Cash Sale amendment accepts absent billing');
rejects(fn()=>oa_order_addresses($p,['sales_source'=>'quotation','customer_id'=>1],$cash,$old,$blank,'collection'),'Quotation order billing rule unchanged');
rejects(fn()=>oa_cash_addresses($old,array_replace($blank,['cash_billing_line1'=>'Partial']),'collection',true),'Partial optional billing cannot be saved');
check(so_register_filter(null)==='active'&&so_register_filter(['all'])==='active'&&so_register_filter('bad')==='active','Missing or invalid filter safely defaults to open register');
foreach(so_register_filters() as $key=>$label)check(so_register_filter($key)===$key,'Recognised filter: '.$label);
check(so_register_predicate('active')==='r.operational_complete=0'&&so_register_predicate('all')==='1=1'&&so_register_predicate('completed')==='r.operational_complete=1','Active, all and completed conditions distinct');
$states=[['status'=>'recorded','dispatch_started_at'=>null,'dispatched_at'=>null,'operational_complete'=>0,'expected'=>'Recorded'],['status'=>'confirmed','dispatch_started_at'=>null,'dispatched_at'=>null,'operational_complete'=>0,'expected'=>'Confirmed'],['status'=>'confirmed','dispatch_started_at'=>'2026-12-12','dispatched_at'=>null,'operational_complete'=>0,'expected'=>'Partially dispatched'],['status'=>'confirmed','dispatch_started_at'=>'2026-12-12','dispatched_at'=>'2026-12-12','operational_complete'=>0,'expected'=>'Fully dispatched'],['status'=>'confirmed','dispatch_started_at'=>'2026-12-12','dispatched_at'=>'2026-12-12','operational_complete'=>1,'expected'=>'Fully completed'],['status'=>'cancelled','dispatch_started_at'=>null,'dispatched_at'=>null,'operational_complete'=>0,'expected'=>'Cancelled']];
foreach($states as $state)check(so_register_status($state)===$state['expected'],'Register status: '.$state['expected']);
class RegisterStmt extends PDOStatement{
 public function __construct(private RegisterDb $p,private string $sql){}
 public function execute(?array $params=null):bool{$this->p->last=[$this->sql,$params];return true;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->p->rows;}
}
class RegisterDb extends PDO{
 public array $last=[];public function __construct(public array $rows){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new RegisterStmt($this,$query);}
}
$row=['id'=>51,'name'=>'Cash Sale','purchaser_name'=>'A & B','sales_source'=>'direct','created_at'=>'2026-12-12','status'=>'confirmed','fulfilment'=>'collection','total_cents'=>2300,'operational_complete'=>0];
$db=new RegisterDb(array_fill(0,51,$row));
so_register_rows($db,"O'Reilly",'completed',2);[$sql,$params]=$db->last;
check(str_contains($sql,"ev.event_type IN ('complete','reopen') ORDER BY ev.id DESC LIMIT 1")&&str_contains($sql,"o.status='confirmed' AND o.dispatched_at IS NOT NULL"),'Completion requires full dispatch and latest close/reopen event');
check(str_contains($sql,'WHERE (r.operational_complete=1) AND (')&&str_contains($sql,'ORDER BY r.id DESC LIMIT 51 OFFSET 50'),'Filter and search precede reverse-order pagination');
check($params===array_fill(0,4,"%O'Reilly%")&&!str_contains($sql,"O'Reilly"),'Search is parameter bound');
$_GET=['page'=>'sales','tab'=>'orders','status'=>'confirmed','q'=>'A & B','p'=>'2'];ob_start();so_render($db);$h=ob_get_clean();
check(substr_count($h,'SO-00051')===50,'Page renders 50 rows, with extra row used for next link');
check(str_contains($h,'name="status" value="confirmed"')&&str_contains($h,'A &amp; B'),'Search retains selected filter and escapes text');
check(str_contains($h,'status=confirmed&amp;p=3')&&str_contains($h,'status=confirmed&amp;p=1'),'Pagination retains search and filter');
check(str_contains($h,'source=page%3Dsales%26tab%3Dorders%26q%3DA%2520%2526%2520B%26p%3D2%26status%3Dconfirmed'),'Order link retains originating filter, search and page');
check(str_contains($h,'aria-current="true"')&&str_contains($h,'Include fully completed'),'Active filter and all-orders option rendered');
$_GET=['page'=>'sales','tab'=>'orders'];$db->rows=[];ob_start();so_render($db);$h=ob_get_clean();check(str_contains($h,'name="status" value="active"')&&str_contains($h,'No orders found.'),'Default view excludes completed, handles empty results');
// Optional external harness can exercise the real emitted SQL against synthetic rows.
if(getenv('CGS_REGISTER_SQL_EXPORT')){foreach(so_register_filters() as $k=>$label){so_register_rows($db,'',$k,1);$queries[$k]=$db->last[0];}file_put_contents(getenv('CGS_REGISTER_SQL_EXPORT'),json_encode($queries,JSON_THROW_ON_ERROR));}
echo "$n D3C.3a checks passed (mock PDO, HTML, validation and existing workflow helpers; no live database).\n";
