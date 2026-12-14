<?php
declare(strict_types=1);
// Test actual POST transitions and panel rendering with mock PDO only; no live data.
if(PHP_SAPI!=='cli')exit;
ob_start();require __DIR__.'/test_cgs_0513d3c1a.php';ob_end_clean();$n=0;
function url(string $page='dashboard'):string{return '/index.php?page='.rawurlencode($page);}
function csrf():string{return 'fixture-csrf';}
function allowed(array $u,array $roles):bool{return in_array('sales',$u['roles']??[],true);}
function db():PDO{global $fixture;return $fixture;}
class GuidedStmt extends PDOStatement{
 private array $rows=[];private int $affected=0;
 public function __construct(private GuidedDb $p,private string $sql){}
 public function execute(?array $params=null):bool{$q=$this->sql;$params??=[];$this->p->queries[]=[$q,$params];$v=['id'=>7,'sku'=>'TEST','name'=>'Red','parent_name'=>'Flag','retail'=>'20.00','trade'=>'18.00','cost'=>'10.00'];
 $address=['id'=>2,'label'=>'Office','line1'=>'Road','city'=>'Town','postcode'=>'5810','billing'=>1,'delivery'=>1];$contact=['id'=>1,'name'=>'Contact','email'=>'contact@example.invalid','is_primary'=>1];
 if(str_contains($q,'cgs_direct_sale_drafts')){
  $this->rows=[];$this->affected=0;
  if(str_starts_with($q,'INSERT')){[$key,$owner,$cid,$json]=$params;$this->p->drafts[$key]=['draft_key'=>$key,'owner_id'=>$owner,'customer_id'=>$cid,'state_json'=>$json,'revision'=>1,'updated_at'=>'2026-12-12 12:00:00','name'=>$this->p->customer['name']];$this->affected=1;}
  elseif(str_starts_with($q,'UPDATE')){[$json,$key,$owner,$rev]=$params;$r=$this->p->drafts[$key]??null;if($r&&$r['owner_id']===$owner&&$r['revision']===$rev){$this->p->drafts[$key]['state_json']=$json;$this->p->drafts[$key]['revision']++;$this->affected=1;}}
  elseif(str_starts_with($q,'DELETE')){[$key,$owner,$rev]=$params;$r=$this->p->drafts[$key]??null;if($r&&$r['owner_id']===$owner&&$r['revision']===$rev){unset($this->p->drafts[$key]);$this->affected=1;}}
  elseif(str_contains($q,'JOIN cgs_customers')){$this->rows=array_values(array_filter($this->p->drafts,fn($r)=>$r['owner_id']===$params[0]));}
  else{[$key,$owner]=$params;$r=$this->p->drafts[$key]??null;if($r&&$r['owner_id']===$owner)$this->rows=[$r];}
  return true;
 }
 $this->rows=match(true){
 str_contains($q,'system_key=\'cash_sale\'')=>[['id'=>9]],
 str_contains($q,'SELECT id,name,status FROM cgs_customers')=>[$this->p->customer,['id'=>8,'name'=>'Pending','status'=>'prospect']],
 str_contains($q,'FROM cgs_customers')=>[$this->p->customer],
 str_contains($q,'cgs_customer_contacts')=>[$contact],str_contains($q,'cgs_customer_addresses')=>[$address],
 str_contains($q,'SELECT DISTINCT c.id,c.name')=>[['id'=>1,'name'=>'Flags']],
 str_contains($q,'SELECT p.id,p.name FROM')=>[['id'=>1,'name'=>'Flag']],
 str_contains($q,'FROM cgs_variants')=>[$v],
 str_contains($q,'FROM cgs_sales_orders')=>[],
 str_contains($q,'FROM cgs_company_settings')=>[qd_company_input(['legal_name'=>'Coherent Golf Supplies','trading_name'=>'Coherent Golf Supplies'])],
 str_contains($q,'FROM cgs_stock_levels')=>[['supply_mode'=>'warehouse','on_hand'=>$this->p->onHand]],
 str_contains($q,'cgs_assisted_offer_reservations')||str_starts_with($q,'DELETE FROM cgs_assisted_sale_review_access')=>[],
 str_contains($q,'FROM cgs_stock_allocations')=>[['order_id'=>99,'quantity'=>3]],
 str_contains($q,'FROM cgs_shop_delivery_settings')=>[$this->p->settings],
 default=>throw new RuntimeException('Unexpected SQL: '.$q)};return true;}
 public function rowCount():int{return $this->affected;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[0]??false;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
class GuidedDb extends PDO{
 public array $queries=[];public array $drafts=[];public bool $tx=false;public int $onHand=5;
 public array $settings=['courier_enabled'=>1,'flat_ex_cents'=>1000,'free_ex_cents'=>null,'postcode_rates'=>'58 = 12.00'];
 public function __construct(public array $customer){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new GuidedStmt($this,$query);}
 public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{$s=$this->prepare($query);$s->execute();return $s;}
 public function beginTransaction():bool{$this->tx=true;return true;}
 public function commit():bool{$this->tx=false;return true;}
 public function rollBack():bool{$this->tx=false;return true;}
 public function inTransaction():bool{return $this->tx;}
}
$fixture=new GuidedDb($c);
if(($argv[1]??'')==='worker'){
 $payload=json_decode(base64_decode($argv[2],true),true,512,JSON_THROW_ON_ERROR);$_SESSION=$payload['session'];$_POST=$payload['post'];$fixture->onHand=$payload['onHand'];$fixture->drafts=$payload['drafts']??[];
 register_shutdown_function(function(){global $fixture;echo json_encode(['session'=>$_SESSION,'transaction'=>$fixture->tx,'queries'=>$fixture->queries,'drafts'=>$fixture->drafts],JSON_THROW_ON_ERROR);});
 direct_post(['id'=>$payload['owner']??42,'roles'=>$payload['roles']]);
}
function draft_fixture_row(array $d,int $owner=42,int $revision=1):array{return ['draft_key'=>$d['token'],'owner_id'=>$owner,'customer_id'=>$d['customer'],'state_json'=>direct_draft_json($d),'revision'=>$revision,'updated_at'=>'2026-12-12 12:00:00','name'=>'Fixture customer'];}
function draft_worker(array $drafts,array $post,int $stock=5,int $owner=42,array $roles=['sales']):array{
 $arg=base64_encode(json_encode(['session'=>[],'post'=>$post,'onHand'=>$stock,'roles'=>$roles,'owner'=>$owner,'drafts'=>$drafts],JSON_THROW_ON_ERROR));
 $output=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' worker '.escapeshellarg($arg));
 return json_decode((string)$output,true,512,JSON_THROW_ON_ERROR);
}
function submit(array $session,array $post,int $stock=5,array $roles=['sales']):array{
 $d=$session['direct_sale']??null;$drafts=$d?[$d['token']=>draft_fixture_row($d)]:[];$post+=['token'=>$d['token']??'','revision'=>'1'];$out=draft_worker($drafts,$post,$stock,42,$roles);check(!$out['transaction'],'POST leaves no open transaction');
 check(!array_filter($out['queries'],fn($q)=>preg_match('/^(INSERT|UPDATE|DELETE) /i',$q[0])&&!str_contains($q[0],'cgs_direct_sale_drafts')),'No order/payment writes during preparation');$result=$out['session'];if($out['drafts'])$result['direct_sale']=json_decode(reset($out['drafts'])['state_json'],true,512,JSON_THROW_ON_ERROR);return $result;
}
function html(array $state,array $get=[]):string{global $fixture;$_SESSION=[];$d=$state['direct_sale']??null;$fixture->drafts=$d?[$d['token']=>draft_fixture_row($d)]:[];$_GET=$get+($d?['draft'=>$d['token']]:['new_sale'=>'1']);ob_start();direct_render($fixture,['id'=>42]);return ob_get_clean();}
function panel_check(string $html,int $stage):void{
 check(substr_count($html,'<details')===5&&substr_count($html,'</details>')===5,'Five balanced panels at stage '.$stage);
 check(substr_count($html,'<form ')===substr_count($html,'</form>'),'Balanced forms at stage '.$stage);
 check(preg_match('/<details class="panel direct-panel" open><summary>'. $stage .'\./',$html)===1,'Correct expanded panel '.$stage);
 check(substr_count($html,' direct-complete')===$stage-1,'Completed panel count at stage '.$stage);
}
$h=html([]);panel_check($h,1);check(str_contains($h,'data-direct-picker')&&str_contains($h,'Cash Sale')&&!str_contains($h,'>Pending<'),'Active customer type-ahead and cash option');
$s=submit([],['operation'=>'start','customer'=>'1']);check($s['direct_sale']['stage']===2,'Customer advances to products');$h=html($s,['product'=>'1','item_q'=>'']);panel_check($h,2);check(str_contains($h,'quantities[7]'),'Shared product filtering shows SKU input');
$s=submit($s,['operation'=>'bulk','quantities'=>['7'=>'4','8'=>'2','9'=>'']]);check($s['direct_sale']['items']===[7=>'4',8=>'2'],'Multiple SKU quantities captured');
$s=submit($s,['operation'=>'item','sku'=>'8','quantity'=>'0']);check($s['direct_sale']['items']===[7=>'4'],'Remove selected SKU');$h=html($s);check(str_contains($h,'direct-item-row')&&str_contains($h,'Update (0 removes)'),'Selected item row uses compact inline update layout');
$bad=submit($s,['operation'=>'bulk','quantities'=>['7'=>'1.5']]);check(isset($bad['sq_error'])&&$bad['direct_sale']['items']===$s['direct_sale']['items'],'Decimal quantity rejected atomically');
$bad=submit($s,['operation'=>'freight','freight'=>'10']);check(isset($bad['sq_error']),'Cannot skip delivery');
$s=submit($s,['operation'=>'products']);check($s['direct_sale']['stage']===3,'Products advance to stock and delivery');panel_check(html($s),3);
$in=['channel'=>'Phone','fulfilment'=>'delivery','delivery_choice'=>'split','contact_id'=>'1','billing_address_id'=>'2','delivery_address_id'=>'2'];
$s=submit($s,['operation'=>'delivery']+$in);check($s['direct_sale']['stage']===4,'Delivery advances to freight');$h=html($s);panel_check($h,4);check(str_contains($h,'24.00'),'Split freight uses two configured regional charges');
$bad=submit($s,['operation'=>'freight','freight'=>'-1']);check(isset($bad['sq_error'])&&!isset($bad['direct_sale']['freight']),'Negative freight rejected');
$s=submit($s,['operation'=>'freight','freight'=>'15']);check($s['direct_sale']['stage']===5,'Manual freight advances to review');panel_check(html($s),5);
$s=submit($s,['operation'=>'review','method'=>'account']);check(isset($s['direct_sale']['review']),'Account review created');$h=html($s);check(str_contains($h,'Confirm direct sale')&&str_contains($h,'100.05'),'Final total includes GST and overridden freight');check(str_contains($h,'direct-review-grand')&&str_contains($h,'Total ex GST'),'Review totals align in table footer');
$bad=submit($s,['operation'=>'confirm','review_token'=>'wrong','confirm_action'=>'1']);check(isset($bad['sq_error']),'Stale review token rejected');
$bad=submit($s,['operation'=>'review','method'=>'prepay'],6);check($bad['direct_sale']['stage']===3&&!isset($bad['direct_sale']['review'],$bad['direct_sale']['freight'],$bad['direct_sale']['delivery']),'Stock changes invalidate downstream review');
$edit=submit($s,['operation'=>'item','sku'=>'7','quantity'=>'3']);check($edit['direct_sale']['stage']===2&&!isset($edit['direct_sale']['review'],$edit['direct_sale']['freight'],$edit['direct_sale']['delivery']),'Product edit invalidates downstream panels');
$collection=submit($s,['operation'=>'delivery']+array_replace($in,['fulfilment'=>'collection']));check($collection['direct_sale']['stage']===4&&!isset($collection['direct_sale']['review']),'Delivery edit clears review');check(str_contains(html($collection),'readonly'),'Collection displays fixed zero freight');
$bad=submit($collection,['operation'=>'freight','freight'=>'1']);check(isset($bad['sq_error'])&&!isset($bad['direct_sale']['freight']),'Collection rejects non-zero freight');
$snap=json_decode($s['direct_sale']['delivery']['order_snapshot'],true);$settings=$fixture->settings;$settings['free_ex_cents']=3600;check(direct_freight_suggestion($snap,$settings)===0,'Free threshold applies per shipment');$settings['free_ex_cents']=4000;check(direct_freight_suggestion($snap,$settings)===2400,'Split threshold not applied to combined goods');$settings['courier_enabled']=0;check(direct_freight_suggestion($snap,$settings)===null,'No configured courier suggestion requires manual charge');
check(direct_input($in+['method'=>'account','freight'=>'99','csrf'=>'secret'])===$in,'Stage input excludes payment, freight and CSRF');
echo "$n D3C.2 guided workspace checks passed (mock PDO, HTML and subprocess POSTs; no live database).\n";
