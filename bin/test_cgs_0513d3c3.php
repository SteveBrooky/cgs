<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
// No database connection: exercise the existing guided POST worker and controlled PDO fixtures.
ob_start();require __DIR__.'/test_cgs_0513d3c2.php';ob_end_clean();$n=0;
$existing=['id'=>2,'customer_id'=>1,'label'=>'Club','recipient'=>'Dylan','line1'=>'23 Example Road','city'=>'Town','postcode'=>'5810','active'=>1,'billing'=>0,'delivery'=>1,'default_delivery'=>1];
$billing=array_replace($existing,['id'=>3,'label'=>'Office','billing'=>1,'delivery'=>0,'default_billing'=>1,'line1'=>'1 Office Road']);
check(direct_address_default([$existing],'billing',false,'delivery')==='same','Delivery-only customer defaults to explicit same-address option');
check(direct_address_default([],'delivery',false,'delivery')==='new','No delivery address opens manual entry');
check(direct_address_default([],'billing',false,'collection')==='new','Collection with no billing address opens manual entry');
check(direct_address_default([$existing,$billing],'billing',false,'delivery')==='3','Existing default billing retained');
function address_html(array $old,array $addresses,bool $cash=false):string{ob_start();direct_address_form($old,$addresses,[['id'=>1,'name'=>'Dylan']],$cash);return ob_get_clean();}
$h=address_html([],[$existing]);check(str_contains($h,'value="same" selected')&&str_contains($h,'Enter a different address'),'Delivery-only address presents same and alternate choices');
$h=address_html([],[]);check(str_contains($h,'data-address-entry="delivery"')&&str_contains($h,'name="address_delivery_line1"'),'Manual delivery inputs rendered');
$h=address_html([],[],true);check(str_contains($h,'name="cash_delivery_line1"')&&!str_contains($h,'name="save_delivery"')&&!str_contains($h,'name="save_same_billing"'),'Cash Sale never offers customer address saving');
$h=address_html(['address_form'=>'1','delivery_address_id'=>'new','address_delivery_line1'=>'Unsaved Road','billing_address_id'=>'same'],[]);check(str_contains($h,'value="Unsaved Road"')&&preg_match('/name="save_delivery" value="1"\s*>/',$h)===1,'Manual data and unticked save preference retained');
// Reuse the guided worker to verify panel transitions; it asserts no writes on preparation.
$stage3=$s;$stage3['direct_sale']['stage']=3;unset($stage3['direct_sale']['delivery'],$stage3['direct_sale']['freight'],$stage3['direct_sale']['review']);
$base=['operation'=>'delivery','channel'=>'Phone','fulfilment'=>'delivery','delivery_choice'=>'complete','contact_id'=>'1','billing_address_id'=>'same','delivery_address_id'=>'2','address_form'=>'1'];
$ss=submit($stage3,$base+['save_same_billing'=>'1']);check($ss['direct_sale']['stage']===4,'Stored delivery reused as billing without master record writes');
$snapshot=json_decode($ss['direct_sale']['delivery']['order_snapshot'],true);check($snapshot['confirmed_customer']['billing']===$snapshot['confirmed_customer']['delivery'],'Both address snapshots identical when reuse selected');
$manual=array_replace($base,['delivery_address_id'=>'new','address_delivery_line1'=>'3 New Road','address_delivery_city'=>'New Town','address_delivery_postcode'=>'5810','save_delivery'=>'1']);
$ss=submit($stage3,$manual);check($ss['direct_sale']['stage']===4,'New address with same billing progresses to freight');
$snapshot=json_decode($ss['direct_sale']['delivery']['order_snapshot'],true);check($snapshot['confirmed_customer']['billing']['line1']==='3 New Road'&&direct_freight_suggestion($snapshot,$fixture->settings)===1200,'New delivery address copied to billing and rated by postcode');
$withInstructions=submit($stage3,$manual+['address_delivery_instructions'=>'Leave at office','order_notes'=>'Call first']);check($withInstructions['direct_sale']['delivery']['order_notes']==="Call first\nDelivery instructions: Leave at office",'Delivery instructions reach order handover notes');
$bad=submit($stage3,array_replace($manual,['address_delivery_city'=>'']));check($bad['direct_sale']['stage']===3&&str_contains($bad['sq_error'],'delivery address'),'Missing town identifies delivery address');
$bad=submit($stage3,array_replace($manual,['address_delivery_postcode'=>'99999']));check(str_contains($bad['sq_error'],'postcode'),'Invalid NZ postcode blocked');
$bad=submit($stage3,array_replace($base,['billing_address_id'=>'0']));check(str_contains($bad['sq_error'],'billing address'),'Missing billing error identifies field');
$bad=submit($stage3,array_replace($base,['fulfilment'=>'collection']));check(str_contains($bad['sq_error'],'For collection'),'Forged use-delivery choice blocked for collection');
$ss=submit($stage3,array_replace($base,['fulfilment'=>'collection','billing_address_id'=>'new','address_billing_line1'=>'4 Billing Road','address_billing_city'=>'Town']));check($ss['direct_sale']['stage']===4&&json_decode($ss['direct_sale']['delivery']['order_snapshot'],true)['confirmed_customer']['delivery']===null,'Collection accepts billing-only entry');
$ss=submit($stage3,$manual);$ss=submit($ss,['operation'=>'freight','freight'=>'12']);
foreach(['cash','eftpos','card','bank_transfer','prepay','account'] as $method){$review=submit($ss,['operation'=>'review','method'=>$method]);check(isset($review['direct_sale']['review']),'Payment review accepts '.$method);$row=$review['direct_sale']['review']['row'];$snap=json_decode($row['order_snapshot'],true);check($snap['direct_payment_method']===$method,'Payment preference retained: '.$method);$order=$row+['id'=>99,'sales_source'=>'direct','status'=>'confirmed','row_version'=>2];$state=ra_state($order,$snap,$fixture->customer,[]);check($state['paid']===0&&$state['clear']===($method==='account'),'No funds recorded; account exception only: '.$method);if($method!=='account')check(ff_workflow($order,['checks'=>['Payment'=>[false,'Payment outstanding']],'release'=>$state,'blockers'=>['Payment'],'authorised'=>false],[])[1][2]==='ff-payments','Unpaid handover focuses payment controls: '.$method);}
// Confirming a master record change is separately tested using a strict PDO fixture.
class AddressStmt extends PDOStatement{
 private ?array $row=null;
 public function __construct(private AddressDb $p,private string $sql){}
 public function execute(?array $params=null):bool{
  $params??=[];$this->p->queries[]=[$this->sql,$params];$q=$this->sql;
  if(str_contains($q,'cgs_customer_contacts')){$this->row=$params===[1,1]?['id'=>1,'name'=>'Dylan','email'=>'a@example.invalid']:null;}
  elseif(str_starts_with($q,'SELECT * FROM cgs_customer_addresses')){$this->row=null;foreach($this->p->addresses as $a)if((int)$a['customer_id']===$params[0]&&(int)$a['id']===$params[1]&&$a['active']&&(str_contains($q,'billing=1')?$a['billing']:$a['delivery']))$this->row=$a;}
  elseif(str_starts_with($q,'SELECT id FROM cgs_customer_addresses')){$this->row=$this->p->duplicate?['id'=>17]:null;}
  elseif(str_starts_with($q,'INSERT INTO cgs_customer_addresses')||str_starts_with($q,'UPDATE cgs_customer_addresses')){$this->p->writes[]=[$q,$params];}
  else throw new RuntimeException('Unexpected SQL: '.$q);return true;
 }
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->row??false;}
}
class AddressDb extends PDO{
 public array $queries=[],$writes=[];public bool $duplicate=false,$tx=true;
 public function __construct(public array $addresses){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new AddressStmt($this,$query);}
 public function inTransaction():bool{return $this->tx;}
 public function lastInsertId(?string $name=null):string|false{return '18';}
}
$addressAudits=[];function audit(?int $id,string $event,?string $detail=null):void{global $addressAudits;$addressAudits[]=[$id,$event,$detail];}
$p=new AddressDb([$existing,$billing,array_replace($existing,['id'=>4,'customer_id'=>2]),array_replace($existing,['id'=>5,'active'=>0])]);
$customer=$fixture->customer;
[$contact,$b,$d]=direct_addresses($p,$customer,$base,'delivery');check($b===$d&&$d['id']===2,'Validated delivery-only address can supply billing');
rejects(fn()=>direct_addresses($p,$customer,array_replace($base,['billing_address_id'=>'2']),'delivery'),'Stored billing selection must be billing enabled');
rejects(fn()=>direct_addresses($p,$customer,array_replace($base,['delivery_address_id'=>'4']),'delivery'),'Other customer address rejected');
rejects(fn()=>direct_addresses($p,$customer,array_replace($base,['delivery_address_id'=>'5']),'delivery'),'Inactive address rejected');
check(direct_address_save_plan($base,'delivery')===[],'Reuse for sale only does not modify customer');
check(direct_address_save_plan($base+['save_same_billing'=>'1'],'delivery')===[['kind'=>'enable_billing','id'=>2]],'Explicit opt-in enables billing for stored delivery address');
check(direct_address_save_plan($manual,'delivery')===[['kind'=>'delivery','billing'=>1,'delivery'=>1]],'New shared address saved once with both purposes');
check(direct_address_save_plan(array_replace($manual,['save_delivery'=>'0']),'delivery')===[],'New one-off address not saved');
$saveRow=['customer_id'=>1,'fulfilment'=>'delivery','order_snapshot'=>json_encode(['confirmed_customer'=>['customer'=>$customer]])];
direct_save_addresses($p,$saveRow,$base,42);check(!$p->writes,'No writes for sale-only reuse');
direct_save_addresses($p,$saveRow,$base+['save_same_billing'=>'1'],42);check(count($p->writes)===1&&$p->writes[0][1]===[1,2]&&str_contains($p->writes[0][0],'SET billing=1,row_version=row_version+1')&&!str_contains($p->writes[0][0],'default_billing'),'Explicit saved reuse only enables billing on correct customer');
$p->writes=[];direct_save_addresses($p,$saveRow,$manual,42);check(count($p->writes)===1&&str_starts_with($p->writes[0][0],'INSERT INTO cgs_customer_addresses'),'New address inserted exactly once');
$insert=$p->writes[0];$cols=explode(',',explode(')',explode('(', $insert[0],2)[1],2)[0]);$v=array_combine($cols,$insert[1]);check($v['billing']===1&&$v['delivery']===1&&$v['default_billing']===0&&$v['default_delivery']===0,'Both purposes enabled; no default overwritten');check($v['customer_id']===1&&$v['postcode']==='5810'&&$v['line1']==='3 New Road','Customer and address data correctly bound');
check(count($addressAudits)===2&&$addressAudits[1]===[42,'customer_address_saved','CGS-00001:18'],'Address saves audited to actual staff actor');
$p->writes=[];direct_save_addresses($p,$saveRow,$manual+['address_delivery_instructions'=>'Leave at office'],42);$insert=$p->writes[0];$cols=explode(',',explode(')',explode('(', $insert[0],2)[1],2)[0]);check(array_combine($cols,$insert[1])['delivery_instructions']==='Leave at office','Opted-in address instructions are saved with new address');
$p->writes=[];$p->duplicate=true;direct_save_addresses($p,$saveRow,$manual,42);check(!$p->writes,'Identical active address with same purposes is not duplicated');
$p->tx=false;try{direct_save_addresses($p,$saveRow,$manual,42);check(false,'Must require transaction');}catch(LogicException $ex){check(true,'Address persistence requires order transaction');}$p->tx=true;
$cash=array_replace($customer,['system_key'=>'cash_sale']);$cashIn=['cash_name'=>'Purchaser','cash_phone'=>'123','delivery_address_id'=>'new','billing_address_id'=>'same','cash_delivery_line1'=>'10 Road','cash_delivery_city'=>'Town'];
[$contact,$b,$d]=direct_addresses($p,$cash,$cashIn,'delivery');check($b===$d&&$contact['name']==='Purchaser','Cash Sale same-address option works');
rejects(fn()=>direct_addresses($p,$cash,$cashIn+['save_delivery'=>'1'],'delivery'),'Forged Cash Sale save rejected');
rejects(fn()=>direct_addresses($p,$cash,array_replace($cashIn,['delivery_address_id'=>'2']),'delivery'),'Cash Sale cannot select saved customer address');
$p->writes=[];direct_save_addresses($p,array_replace($saveRow,['order_snapshot'=>json_encode(['confirmed_customer'=>['customer'=>$cash]])]),$manual,42);check(!$p->writes,'Cash Sale master record never written');
// Payment verification remains an explicit separately authorised action.
foreach(['cash'=>'cash_verified','eftpos'=>'eftpos_verified','card'=>'card_verified','bank_transfer'=>'bank'] as $intent=>$method){
 $r=['id'=>1,'row_version'=>2,'sales_source'=>'direct','status'=>'confirmed','total_cents'=>10000,'order_snapshot'=>json_encode(['payment'=>'Payment with order.','direct_payment_method'=>$intent])];
 $snap=json_decode($r['order_snapshot'],true);$state=ra_state($r,$snap,$customer,[]);$a=['release'=>$state,'blockers'=>['Payment'],'authorised'=>false];
 check(ra_preferred_payment_method($r)===$method,'Delivery suggests verification method: '.$method);
 $in=['event'=>'payment','order_key'=>$state['key'],'approval_key'=>$state['approvalKey'],'last_event'=>'0','confirm_action'=>'1','paid'=>'100.00','payment_date'=>'2026-12-12','method'=>$method,'reference'=>'TEST-1'];
 check(ra_validate($r,$a,$in,'2026-12-12')[4]===$method,'Explicit verification accepts '.$method);
 rejects(fn()=>ra_validate($r,$a,array_replace($in,['confirm_action'=>'0']),'2026-12-12'),'Cannot record without verification confirmation: '.$method);
}
check(ra_preferred_payment_method(['sales_source'=>'online','order_snapshot'=>'{}'])==='bank','Existing non-direct payment default preserved');
echo "$n D3C.3 address, payment and handover checks passed (mock PDO, HTML and subprocess POSTs; no live database).\n";
