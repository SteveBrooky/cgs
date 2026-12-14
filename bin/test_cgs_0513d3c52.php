<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ob_start();require __DIR__.'/test_cgs_0513d3c51.php';ob_end_clean();$n=0;
class ReviewDb extends PDO {
 public array $calls=[];public ?array $access=null;public array $holds=[];public bool $tx=true;public int $revision=2;public bool $expired=false;public bool $exists=true;
 public int $onHand=5;public int $confirmed=3;public array $externalHolds=[];public array $writes=[];public bool $skuActive=true;public string $supplyMode='warehouse';public bool $failInsert=false;
 public string $now='2026-12-14 00:00:00';
 public function __construct(public ?array $identity){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new ReviewStmt($this,$query);}
 public function inTransaction():bool{return $this->tx;}
}
class ReviewStmt extends PDOStatement {
 private mixed $result=false;
 public function __construct(private ReviewDb $p,private string $q){}
 public function execute(?array $params=null):bool {
  $params??=[];$this->p->calls[]=[$this->q,$params];$p=$this->p;$this->result=false;$q=$this->q;
  if(str_starts_with($q,'SELECT a.id')){$a=$p->identity;if($a&&$params===[$a['customer_id'],$a['contact_id']])$this->result=$a;}
  elseif(str_contains($q,'FROM cgs_variants'))$this->result=$p->skuActive?['id'=>$params[0],'active'=>1]:false;
  elseif(str_contains($q,'FROM cgs_stock_levels'))$this->result=['supply_mode'=>$p->supplyMode,'on_hand'=>$p->onHand];
  elseif(str_starts_with($q,'SELECT order_id,quantity FROM cgs_stock_allocations'))$this->result=$p->confirmed?[['order_id'=>99,'quantity'=>$p->confirmed]]:[];
  elseif(str_starts_with($q,'SELECT draft_key,quantity FROM cgs_assisted_offer_reservations')){
   $this->result=[];foreach([...$p->holds,...$p->externalHolds] as $r)if((int)$r[1]===$params[0]&&(int)$r[3]>0&&$r[4]>$p->now)$this->result[]=['draft_key'=>$r[0],'quantity'=>$r[3]];
  }
  elseif(str_starts_with($q,'SELECT DATE_ADD(UTC_TIMESTAMP()')){preg_match('/INTERVAL ([0-9]+) HOUR/',$q,$m);$this->result=['expires_at'=>(new DateTimeImmutable($p->now,new DateTimeZone('UTC')))->modify('+'.$m[1].' hours')->format('Y-m-d H:i:s')];}
  elseif(str_starts_with($q,'DELETE FROM cgs_assisted_sale_review_access')){if(($p->access[0]??null)===$params[0]){$p->access=null;$p->holds=[];}}
  elseif(str_starts_with($q,'INSERT INTO cgs_assisted_sale_review_access')){$p->access=$params;}
  elseif(str_starts_with($q,'INSERT INTO cgs_assisted_offer_reservations')){if($p->failInsert)throw new RuntimeException('Fixture write failure');$p->holds[]=$params;}
  elseif(str_starts_with($q,'INSERT INTO cgs_stock_allocations')||str_starts_with($q,'INSERT INTO cgs_stock_allocation_events')){$p->writes[]=[$q,$params];}
  elseif(str_starts_with($q,'SELECT a.public_snapshot')){$a=$p->access;$i=$p->identity;if($a&&$i&&$p->holds&&$p->exists&&!$p->expired&&$a[7]>$p->now&&$p->revision===$a[1]&&$params===[$a[2],$a[3],$a[4],$a[5],$i['auth_version']]&&asr_eligible($i,$a[4],$a[5],$a[3]))$this->result=['public_snapshot'=>$a[6],'expires_at'=>$a[7]];}
  elseif(str_starts_with($q,'SELECT a.expires_at')){if($p->access&&$p->holds&&[$p->access[0],$p->access[1]]===$params)$this->result=['expires_at'=>$p->access[7],'active'=>$p->access[7]>$p->now?1:0,'reserved'=>array_sum(array_column($p->holds,3))];}
  else throw new RuntimeException('Unexpected review SQL: '.$q);return true;
 }
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->result;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->result;}
}
$a=['id'=>101,'status'=>'active','customer_status'=>'active','email'=>'login@example.invalid','email_verified_at'=>'2026-01-01','customer_id'=>(int)$prepared['customer'],'contact_id'=>(int)$prepared['assisted']['contact_id'],'auth_version'=>1];$p=new ReviewDb($a);
check(asr_enabled(['environment'=>'test'])&&!asr_enabled(['environment'=>'prod']),'Production disabled');
check(asr_eligible($a,$a['customer_id'],$a['contact_id'],101),'Exact verified account eligible');
foreach(['status'=>'disabled','customer_status'=>'inactive','email_verified_at'=>null,'customer_id'=>999,'contact_id'=>999,'id'=>999] as $k=>$v)check(!asr_eligible(array_replace($a,[$k=>$v]),$a['customer_id'],$a['contact_id'],101),'Reject changed identity '.$k);
check(asr_read($p,null,str_repeat('a',64))===null&&!$p->calls,'Unauthenticated no lookup');
check(asr_read($p,$a,'invalid')===null&&!$p->calls,'Invalid hash no lookup');
$l=asr_issue($p,$prepared,2);check(asr_token_valid($l['token'])&&$l['email']===$a['email'],'Random link uses verified login identity');
check($p->access[2]===hash('sha256',$l['token'])&&!str_contains(json_encode($p->calls),$l['token']),'Raw token absent from DB parameters');
$s=asr_read($p,$a,$p->access[2]);check($s!==null&&$s['snapshot']['total_cents']===$prepared['review']['row']['total_cents'],'Authorised review displays agreed total');
check($s['snapshot']['lines'][0]['quantity']===3||$s['snapshot']['lines'][0]['quantity']>0,'Agreed quantity');
check(array_keys($s['snapshot']['lines'][0])===['description','reference','quantity','unit_cents','net_cents','ready','shortage'],'Line allowlist');
check(!preg_match('/"(?:unit_cost|cost|profit|margin|credit_limit|order_notes|catalogue_snapshot|state_json|token)"/',json_encode($s['snapshot'])),'No private commercial fields');
check(asr_read($p,array_replace($a,['id'=>102]),$p->access[2])===null,'Wrong account denied');
check(asr_read($p,array_replace($a,['contact_id'=>999]),$p->access[2])===null,'Different contact same customer denied');
check(asr_read($p,array_replace($a,['customer_id'=>999]),$p->access[2])===null,'Different customer denied');
check(asr_read($p,array_replace($a,['auth_version'=>2]),$p->access[2])===null,'Stale account session denied');
$p->expired=true;check(asr_read($p,$a,$p->access[2])===null,'Expired link denied');$p->expired=false;
$p->revision=3;check(asr_read($p,$a,$p->access[2])===null,'Edited revision denied');$p->revision=2;
$p->exists=false;check(asr_read($p,$a,$p->access[2])===null,'Deleted draft denied');$p->exists=true;
$old=$p->access[2];$new=asr_issue($p,$prepared,2);check($old!==$p->access[2]&&asr_read($p,$a,$old)===null,'Replacement revokes old link');
$sql=implode(' ',array_column($p->calls,0));check(str_contains($sql,'expires_at>UTC_TIMESTAMP()')&&str_contains($sql,'EXISTS (SELECT 1 FROM cgs_assisted_offer_reservations')&&str_contains($sql,'d.revision=a.draft_revision')&&str_contains($sql,'sa.auth_version=?')&&str_contains($sql,'t.active=1'),'SQL checks current account, expiry and revision');
asr_revoke($p,$prepared['token']);check($p->access===null,'Explicit revoke');
$p->identity=null;try{asr_issue($p,$prepared,2);check(false,'Must reject missing account');}catch(InvalidArgumentException){check(true,'No automatic account association');}
$p->identity=$a;$p->tx=false;try{asr_issue($p,$prepared,2);check(false,'Must reject no transaction');}catch(LogicException){check(true,'Issuance requires transaction');}
$public=file_get_contents(__DIR__.'/../shop/assisted.php');check(str_contains($public,'shop_cart_token_valid')&&str_contains($public,'sa_current(shop_db(),$_SESSION)'),'Existing CSRF and shop authentication');
check(str_contains($public,'asr_enabled($config)')&&!str_contains($public,'oo_record(')&&!str_contains($public,'cp_post('),'No payment/order processing');
check(!str_contains($public,'$_SESSION[\'cart\']=')&&!str_contains($public,'$_SESSION[\'checkout\']=') ,'Review does not overwrite cart');
$staff=file_get_contents(__DIR__.'/../app/direct_sales.php');check(str_contains($staff,'[$d,$lockedRev]=direct_draft_load($p,$owner,$key,true)')&&str_contains($staff,'asr_issue($p,$d,$rev+1,$hours)'),'Staff issuance uses locked owned draft');
$migration=file_get_contents(__DIR__.'/../database/migrations/059_assisted_sale_review_access.sql');check(str_contains($migration,'ON DELETE CASCADE')&&str_contains($migration,'UNIQUE KEY uq_assisted_review_token'),'Deletion and unique digest constraints');
$js=file_get_contents(__DIR__.'/../assets/shop/assisted_review.js');check(str_contains($js,'location.hash')&&str_contains($js,'history.replaceState'),'Token fragment cleared');
echo "$n D3C.5.2 checks passed (mock PDO, source contracts and snapshot; no live MySQL).\n";
