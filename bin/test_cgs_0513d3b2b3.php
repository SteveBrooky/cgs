<?php
declare(strict_types=1);
foreach(['inventory','order_amendment','quotation_document','quotation_lines','fulfilment','release_authorisation','dispatch'] as $f)require_once __DIR__.'/../app/'.$f.'.php';
$n=0;function ck(bool $b,string $m):void{global $n;if(!$b)throw new RuntimeException($m);++$n;echo "PASS: $m\n";}function rejects(callable $f,string $m):void{try{$f();}catch(InvalidArgumentException){ck(true,$m);return;}ck(false,$m);}
$r=['id'=>1,'sales_source'=>'online','status'=>'confirmed','fulfilment'=>'delivery','row_version'=>1,'total_cents'=>10000,'order_snapshot'=>'{}'];
$c=['status'=>'active','payment_arrangement'=>'account','credit_approved_at'=>'2026-12-01','credit_terms'=>'30','row_version'=>1];
$lines=[['kind'=>'sku','catalogue_id'=>1,'quantity'=>5],['kind'=>'bundle','quantity'=>2,'catalogue_snapshot'=>['parts'=>[['variant_id'=>1,'quantity'=>2],['variant_id'=>2,'quantity'=>1]]]]];
$s=['payment'=>qd_payment($c),'confirmed_customer'=>['contact'=>['name'=>'A','phone'=>'1'],'delivery'=>['line1'=>'A','city'=>'B']],'accepted_offer'=>['lines'=>$lines],'online_checkout'=>['delivery_key'=>'split']];
$stock=[1=>['active'=>1,'supply_mode'=>'warehouse','on_hand'=>8,'reserved'=>5,'total_reserved'=>6],2=>['active'=>1,'supply_mode'=>'warehouse','on_hand'=>1,'reserved'=>1,'total_reserved'=>1]];
$a=ff_assess($r,$s,$c,$stock);ck($a['checks']['Stock'][0],'Split first shipment can release despite shortage');ck($a['dispatchPlan']===[0=>5,1=>1],'Whole bundle and shared SKU capacity');ck(!$a['releaseAllocated'],'First shipment requires extra allocation');ck($a['items'][0]['release_qty']===7,'Allocate only required ready stock');
$stock[1]['reserved']=7;$stock[1]['total_reserved']=8;$a=ff_assess($r,$s,$c,$stock);ck($a['releaseAllocated'],'First shipment fully allocated');
$sel=ds_selection($lines,[0=>5,1=>1])[0];ff_dispatch_policy_check('split',false,$lines,$sel,$a['dispatchPlan']);ck(true,'First shipment accepted');rejects(fn()=>ff_dispatch_policy_check('split',false,$lines,ds_selection($lines,[0=>4])[0],$a['dispatchPlan']),'Reduced first shipment rejected');
foreach(['complete','collection','unknown'] as $policy){$x=$s;$x['online_checkout']['delivery_key']=$policy;ck(!ff_assess($r,$x,$c,$stock)['checks']['Stock'][0],$policy.' blocks shortage');rejects(fn()=>ff_dispatch_policy_check($policy,false,$lines,$sel,[]),$policy.' rejects partial dispatch');}
$left=ds_remaining($lines,[0=>5,1=>1]);$r2=$r+['dispatch_started_at'=>'2026-12-10 12:00:00'];$after=[1=>['active'=>1,'supply_mode'=>'warehouse','on_hand'=>1,'reserved'=>0,'total_reserved'=>1],2=>['active'=>1,'supply_mode'=>'warehouse','on_hand'=>0,'reserved'=>0,'total_reserved'=>0]];
ck(!ff_assess($r2,$s,$c,$after,$left)['checks']['Stock'][0],'Second shipment waits for entire balance');$after[1]['on_hand']=3;$after[2]['on_hand']=1;ck(ff_assess($r2,$s,$c,$after,$left)['checks']['Stock'][0],'Second shipment ready after replenishment');$final=ds_selection($left,[1=>1])[0];ff_dispatch_policy_check('split',true,$left,$final,[]);ck(ds_complete($left,$final),'Final shipment completes order');
ck(ra_state($r,$s,$c,[])['approvalKey']!==ra_state($r2,$s,$c,[])['approvalKey'],'Second shipment requires fresh approval');
ff_dispatch_policy_check('legacy',false,$lines,$sel,[]);ck(true,'Legacy staff partial dispatch unchanged');
$x=$stock;$x[1]['on_hand']=7;ck(!ff_assess($r,$s,$c,$x)['checks']['Stock'][0],'Inconsistent reservations blocked');
$x=$stock;$x[2]['on_hand']=0;ck(!ff_assess($r,$s,$c,$x)['checks']['Stock'][0],'Inconsistent bundle reservations blocked');
$x=[1=>['active'=>1,'supply_mode'=>'warehouse','on_hand'=>20,'reserved'=>0,'total_reserved'=>0],2=>['active'=>1,'supply_mode'=>'warehouse','on_hand'=>2,'reserved'=>0,'total_reserved'=>0]];$a=ff_assess($r,$s,$c,$x);ck($a['dispatchPlan']===[0=>5,1=>2],'All stock ready: one shipment allowed');
$all=ds_selection($lines,[0=>5,1=>2])[0];ff_dispatch_policy_check('split',false,$lines,$all,$a['dispatchPlan']);ck(true,'Consolidated shipment accepted with original freight');
echo "$n split delivery checks passed (no live database).\n";
