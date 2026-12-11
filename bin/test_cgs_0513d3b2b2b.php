<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
foreach(['inventory','order_amendment','quotation_document','quotation_lines','fulfilment','release_authorisation','customers','sales','shop_credit'] as $f)require_once __DIR__.'/../app/'.$f.'.php';
$n=0;function ck(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException('FAIL: '.$name);$n++;echo "PASS: $name\n";}
function rejects(callable $fn,string $name):void{try{$fn();}catch(InvalidArgumentException $e){ck(true,$name);return;}ck(false,$name);}
$terms='Payment within 30 days of invoice.';
$r=['id'=>1,'row_version'=>2,'status'=>'confirmed','total_cents'=>121900,'order_snapshot'=>json_encode(['payment'=>$terms])];
$paid=fn($c)=>array_replace($r,['paid_cents'=>$c]);
ck(sc_commitments([$r])===121900,'Unpaid account');
ck(sc_commitments([$paid(50000)])===71900,'Partial payment restores credit');
ck(sc_available(500000,sc_commitments([$paid(50000)]))===428100,'Available credit after partial payment');
ck(sc_commitments([$paid(121900)])===0,'Full payment restores credit');
ck(sc_commitments([$paid(0)])===121900,'Correction to zero restores exposure');
ck(sc_commitments([$paid(200000),$r])===121900,'Excess payment cannot offset another order');
ck(sc_commitments([array_replace($r,['status'=>'cancelled'])])===0,'Cancelled orders excluded');
ck(sc_commitments([array_replace($r,['order_snapshot'=>json_encode(['payment'=>'Simulated payment authorised — no money received.'])])])===0,'Simulated order excluded');
$c=['status'=>'active','payment_arrangement'=>'account','credit_approved_at'=>'2026-01-01','credit_terms'=>'30','credit_on_hold'=>0,'row_version'=>1];
$s=['payment'=>$terms];$event=['id'=>1,'event_type'=>'payment','order_key'=>ra_key($r),'paid_cents'=>50000,'reference'=>'BANK-1'];
$next=array_replace($r,['row_version'=>3,'dispatched_at'=>'2026-12-10']);
$state=ra_state($next,$s,$c,[$event]);
ck($state['paid']===50000,'Account verified amount survives dispatch/version change');
$in=['event'=>'payment','order_key'=>$state['key'],'approval_key'=>$state['approvalKey'],'last_event'=>'1','confirm_action'=>'1','notes'=>'Verified funds','paid'=>'719.00','payment_date'=>'2026-12-10','method'=>'bank','reference'=>'BANK-2','payment_entry'=>'additional'];
$a=['release'=>$state,'blockers'=>[],'authorised'=>false];
ck(ra_validate($next,$a,$in,'2026-12-10')[2]===121900,'Record remaining balance after dispatch');
rejects(fn()=>ra_validate($next,$a,array_replace($in,['reference'=>'BANK-1']),'2026-12-10'),'Reject repeat latest reference');
rejects(fn()=>ra_validate($next,$a,array_replace($in,['event'=>'authorise']),'2026-12-10'),'Cannot authorise release after dispatch');
rejects(fn()=>ra_validate($next,$a,array_replace($in,['last_event'=>'0']),'2026-12-10'),'Reject stale payment submission');
ck(ra_validate($next,$a,array_replace($in,['payment_entry'=>'total','paid'=>'0']),'2026-12-10')[2]===0,'Correct cumulative amount to zero after dispatch');
$correction=array_replace($event,['id'=>2,'paid_cents'=>0]);ck(ra_state($next,$s,$c,[$event,$correction])['paid']===0,'Latest cumulative total replaces previous');
$source=file_get_contents(__DIR__.'/../app/shop_credit.php');ck(str_contains($source,"event_type='payment' ORDER BY id DESC LIMIT 1"),'Latest payment event selected');
$source=file_get_contents(__DIR__.'/../app/fulfilment.php');ck(str_contains($source,"||!empty(\$a['release']['account']))ra_panel"),'Payment panel available after account dispatch');
echo "$n D3B.2B.2b checks passed (pure PHP and source checks; no live database).\n";
