<?php
declare(strict_types=1);
require_once __DIR__.'/../app/inventory.php';
require_once __DIR__.'/../app/order_amendment.php';
require_once __DIR__.'/../app/quotation_document.php';
require_once __DIR__.'/../app/quotation_lines.php';
require_once __DIR__.'/../app/fulfilment.php';
require_once __DIR__.'/../app/release_authorisation.php';
$n=0;function ck(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException('FAIL: '.$label);$n++;echo "PASS: $label\n";}
function reject(callable $fn,string $label):void{try{$fn();}catch(InvalidArgumentException){ck(true,$label);return;}ck(false,$label);}
$lines=[['kind'=>'heading'],['kind'=>'sku','catalogue_id'=>1,'quantity'=>10,'description'=>'Flags'],['kind'=>'bundle','quantity'=>3,'description'=>'Sets','catalogue_snapshot'=>['parts'=>[['variant_id'=>1,'quantity'=>2],['variant_id'=>2,'quantity'=>1]]]],['kind'=>'service','quantity'=>1,'description'=>'Embroidery']];
$r=ds_remaining($lines,[]);ck($r===$lines,'Original order retained');
[$sel,$q]=ds_selection($r,[1=>'4',2=>'1']);ck($q===[1=>6,2=>1],'Partial dispatch expands whole bundle components');ck(!ds_complete($r,$sel),'Partial is not complete');
$left=ds_remaining($lines,[1=>4,2=>1]);ck($left[1]['quantity']===6&&$left[2]['quantity']===2,'Outstanding line quantities');ck(iv_demand($left)['qty']===[1=>10,2=>2],'Outstanding inventory demand');
[$sel2,$q2]=ds_selection($left,[1=>'6',2=>'2']);ck($q2===[1=>10,2=>2],'Second dispatch remaining demand');ck(ds_complete($left,$sel2),'Second dispatch completes order');ck(iv_demand(ds_remaining($lines,[1=>10,2=>3]))['qty']===[],'Completed demand zero');
ck(ds_stock_after(6,16,20,30)===[24,10],'Stock and own reservation reduced together');ck(ds_stock_after(10,10,14,24)===[14,0],'Other reservation protected on final dispatch');
reject(fn()=>ds_stock_after(7,6,10,20),'Cannot consume another order reservation');reject(fn()=>ds_stock_after(2,3,12,10),'Cannot dispatch against inconsistent stock');reject(fn()=>ds_stock_after(0,3,5,10),'Zero stock movement refused');
reject(fn()=>ds_selection($left,[1=>'7']),'Over-dispatch rejected');reject(fn()=>ds_selection($left,[1=>'0',2=>'0']),'Empty dispatch rejected');reject(fn()=>ds_selection($left,[2=>'0.5']),'Fractional bundle rejected');reject(fn()=>ds_selection($left,[3=>'1']),'Service cannot decrement warehouse stock');reject(fn()=>ds_selection($left,[99=>'1']),'Unknown line rejected');reject(fn()=>ds_remaining($lines,[1=>11]),'Corrupt history rejected');reject(fn()=>ds_remaining($lines,[99=>1]),'Unknown historical line rejected');
$r=['id'=>1,'status'=>'confirmed','row_version'=>1,'total_cents'=>10000,'order_snapshot'=>'{}'];$a=['release'=>['approvalKey'=>'a','last'=>2]];ck(ds_token($r,$a,1)!==ds_token($r,$a,2),'Repeat dispatch token becomes stale');ck(ds_token($r,$a,1)!==ds_token($r,['release'=>['approvalKey'=>'b','last'=>2]],1),'Customer change invalidates token');ck(ds_token($r,$a,1)!==ds_token($r,['release'=>['approvalKey'=>'a','last'=>3]],1),'Release change invalidates token');ck(ds_status($r)==='Confirmed','Initial order status');ck(ds_status($r+['dispatch_started_at'=>'2026-12-03'])==='Partially dispatched','Partial status');ck(ds_status($r+['dispatched_at'=>'2026-12-03'])==='Fully dispatched','Full status');ck(ds_code(12)==='DS-00012','Dispatch reference');
echo "$n dispatch checks passed. No database writes performed.\n";
