<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/shop_catalogue.php';
require __DIR__.'/../app/shop_product.php';
require __DIR__.'/../app/shop_cart.php';
require __DIR__.'/../app/shop_accounts.php';
require __DIR__.'/../app/shop_commercial.php';
$n=0;function ck(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
$a=['customer_id'=>1,'contact_id'=>2,'email_verified_at'=>'2026-12-06','status'=>'active','customer_status'=>'active','pricing_entitlement'=>'trade','payment_arrangement'=>'account','contact_is_primary'=>1,'credit_approved_at'=>'2026-12-06','credit_terms'=>'30','credit_limit'=>'100.00','credit_on_hold'=>0];
ck(sa_trade($a)&&sa_credit($a),'eligible');
foreach(['customer_id'=>null,'contact_id'=>null,'email_verified_at'=>null,'status'=>'disabled','customer_status'=>'hold'] as $k=>$v){$b=array_replace($a,[$k=>$v]);ck(!sa_trade($b)&&!sa_credit($b),'no entitlement '.$k);}
foreach(['credit_terms'=>'invalid','credit_limit'=>'0.00','credit_approved_at'=>null,'contact_is_primary'=>0,'credit_on_hold'=>1,'payment_arrangement'=>'prepaid'] as $k=>$v){$b=array_replace($a,[$k=>$v]);ck(sa_trade($b)&&!sa_credit($b),'trade independent '.$k);}
ck(!sa_trade(null)&&!sa_credit(null),'guest');
ck(!sa_trade(array_replace($a,['pricing_entitlement'=>'retail']))&&sa_credit(array_replace($a,['pricing_entitlement'=>'retail'])),'retail credit');
$r=['id'=>5,'retail'=>'20.00','supply_mode'=>'warehouse','on_hand'=>10,'reserved'=>2];
$other=array_replace($r,['id'=>6,'on_hand'=>100]);
$lookup=static fn(array $l,int $q):?array=>match($l['kind']){'product'=>['selected'=>$r],'bundle'=>['selected'=>['retail'=>'30.00'],'parts'=>[$r+['part_quantity'=>2],$other+['part_quantity'=>1]]],default=>null};
$line=['kind'=>'product','id'=>1,'variant'=>5,'qty'=>4];$bundle=['kind'=>'bundle','id'=>2,'variant'=>0,'qty'=>2];
$c=shop_cart_summary([$line,$bundle],$lookup);ck($c['items_ready']&&!$c['backorder']&&!$c['enquiry'],'total demand exactly free');ck($c['rows'][0]['stock_status']==='warehouse'&&$c['rows'][1]['stock_status']==='warehouse','both available');ck($c['ex']===14000&&$c['total']===16100,'GST and total');
$c=shop_cart_summary([array_replace($line,['qty'=>5]),$bundle],$lookup);ck($c['backorder']&&$c['items_ready'],'shared demand backorder permitted');ck($c['rows'][0]['stock_status']==='warehouse'&&$c['rows'][1]['stock_status']==='backorder','shared demand allocated once');
$c=shop_cart_summary([$bundle,array_replace($bundle,['id'=>3,'qty'=>3])],$lookup);ck($c['backorder']&&$c['rows'][1]['stock_status']==='backorder','two bundles share component');
foreach(['supplier'=>'backorder','custom'=>'custom',null=>'enquiry'] as $mode=>$expected){$s=$mode===''?null:$mode;$c=shop_cart_summary([$line],static fn()=>['selected'=>array_replace($r,['supply_mode'=>$s])]);ck($c['rows'][0]['stock_status']===$expected,'mode '.$mode);ck($c['items_ready']===($expected==='backorder'),'ready '.$mode);}
$c=shop_cart_summary([$bundle],static fn()=>['selected'=>['retail'=>'30.00'],'parts'=>[]]);ck($c['enquiry']&&!$c['items_ready'],'empty bundle');
$c=shop_cart_summary([$line],static fn()=>null);ck($c['blocked']&&!$c['items_ready'],'inactive');
$c=shop_cart_summary([$line],static fn()=>['selected'=>array_replace($r,['retail'=>'0.00'])]);ck($c['blocked']&&!$c['items_ready'],'zero price');
ck(!shop_cart_summary([],$lookup)['items_ready'],'empty cart');
$c=shop_cart_summary([$line],$lookup);ck($c['total']===9200,'GST inclusive subtotal');ck(shop_credit_preview($a,$c)==='balance_required','not approved merely under limit');ck(shop_credit_preview(array_replace($a,['credit_limit'=>'92.00']),$c)==='balance_required','exact limit');ck(shop_credit_preview(array_replace($a,['credit_limit'=>'91.99']),$c)==='over_limit','one cent over limit');ck(shop_credit_preview(null,$c)==='prepaid','guest prepaid');ck(shop_credit_preview(array_replace($a,['credit_on_hold'=>1]),$c)==='hold','hold message');ck(shop_credit_preview(array_replace($a,['payment_arrangement'=>'deposit']),$c)==='deposit_enquiry','deposit manual');ck(shop_credit_preview($a,shop_cart_summary([],$lookup))==='review_items','empty');ck(shop_credit_preview($a,shop_cart_summary([$line],static fn()=>null))==='review_items','unavailable');
ck(str_contains(shop_credit_message('balance_required'),'available credit'),'explicit balance caveat');
// Inspect actual prepared SQL for price projections and parameter binding, without live DB.
class CommercialPDO extends PDO{public array $queries=[];public function __construct(){}public function prepare(string $query,array $options=[]):PDOStatement|false{$this->queries[]=$query;return new CommercialStatement;}}
class CommercialStatement extends PDOStatement{public function __construct(){}public function execute(?array $params=null):bool{return true;}public function fetchColumn(int $column=0):mixed{return 0;}public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return [];}public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return false;}}
foreach([false,true] as $trade){$p=new CommercialPDO;shop_catalogue_rows($p,'','',1,$trade);foreach($p->queries as $q){ck(str_contains($q,'v.trade IS NOT NULL')===$trade,'variant fallback');ck(str_contains($q,'b.trade IS NOT NULL')===$trade,'bundle fallback');}$p=new CommercialPDO;shop_detail($p,'bundle',1,0,1,$trade);ck(str_contains($p->queries[0],'b.trade IS NOT NULL')===$trade,'bundle detail fallback');}
$source=file_get_contents(__DIR__.'/../app/shop_product.php');ck(str_contains($source,'v.trade IS NOT NULL'),'variant detail fallback');
$source=file_get_contents(__DIR__.'/../shop/index.php');ck(str_contains($source,'shop_credit_preview($account,$cartSummary)'),'server-side cart preview');ck(str_contains($source,'$tradePricing=sa_trade($account)'),'session derived price');ck(str_contains($source,'Checkout unavailable'),'checkout remains gated');
echo "$n commercial checks passed (unit and SQL/source checks; no live database).\n";
