<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/customers.php';
require __DIR__.'/../app/sales.php';
require __DIR__.'/../app/quotation_outcome.php';
$n=0;$fail=0;
function check(bool $ok,string $name):void{global $n,$fail;$n++;if(!$ok)$fail++;echo "$name: ".($ok?'PASS':'FAIL').PHP_EOL;}
function rejects(callable $f):bool{try{$f();return false;}catch(InvalidArgumentException){return true;}}
$q=['id'=>1,'status'=>'issued','valid_until'=>'2026-12-31','row_version'=>2];$issue=['issued_at'=>'2026-12-01 10:00:00'];$today='2026-12-02';$base=['outcome'=>'accepted','outcome_date'=>$today,'contact_name'=>'Club manager','evidence_method'=>'email','outcome_notes'=>'Email received','confirm_outcome'=>'1'];
$v=fn(array $in=[],array $quote=[],string $date='2026-12-02')=>qo_validate(array_replace($q,$quote),$issue,array_replace($base,$in),$date);
check($v()===['accepted',$today,'Club manager','email','Email received'],'Valid acceptance');
check($v(['outcome'=>'declined'])[0]==='declined','Decline');
check($v(['outcome'=>'withdrawn','evidence_method'=>'internal','contact_name'=>''])[0]==='withdrawn','Withdrawal');
check(rejects(fn()=>$v(['outcome'=>'expired'])),'Expiry cannot be manually recorded');
check(rejects(fn()=>$v(['confirm_outcome'=>'0'])),'Confirmation required');
check(rejects(fn()=>$v(['contact_name'=>''])),'Acceptance contact required');
check($v(['outcome_notes'=>'  '])[4]==='','Acceptance notes optional');
check($v(['outcome'=>'declined','outcome_notes'=>'','contact_name'=>''])[4]==='','Decline notes optional');
check(rejects(fn()=>$v(['outcome'=>'withdrawn','outcome_notes'=>'  '])),'Withdrawal reason required');
check(rejects(fn()=>$v(['evidence_method'=>'internal'])),'Internal method cannot confirm acceptance');
check(rejects(fn()=>$v(['evidence_method'=>'invalid'])),'Invalid method');
check(rejects(fn()=>$v(['outcome_date'=>'2026-11-30'])),'Before issue blocked');
check(rejects(fn()=>$v(['outcome_date'=>'2026-12-03'])),'Future date blocked');
check(rejects(fn()=>$v(['outcome_date'=>'2026-02-30'])),'Invalid calendar date blocked');
check(rejects(fn()=>$v([],['status'=>'superseded'])),'Superseded blocked');
check(rejects(fn()=>$v([],['status'=>'accepted'])),'Repeated acceptance blocked');
check(rejects(fn()=>$v([],['valid_until'=>'2026-12-01'])),'Expired acceptance blocked');
check($v([],['valid_until'=>$today])[0]==='accepted','Acceptance on validity date');
check($v(['outcome'=>'declined'],['valid_until'=>'2026-12-01'])[0]==='declined','Expired decline allowed');
check(qo_status($q,$today)==='issued','Current offer');
check(qo_status($q,'2027-01-01')==='expired','Expired automatically');
check(qo_status($q,'2026-12-31')==='issued','Validity inclusive');
check(qo_status(array_replace($q,['status'=>'accepted']),'2027-01-01')==='accepted','Acceptance remains after expiry date');
check(qo_plan($q,[$q],null)===[],'No draft to cancel');
$d=['id'=>2,'status'=>'draft','row_version'=>1];
check(rejects(fn()=>qo_plan($q,[$q,$d],null)),'Draft cancellation acknowledgement required');
check(qo_plan($q,[$q,$d],'1')===[2],'Acknowledged draft cancellation');
check(rejects(fn()=>qo_plan($q,[$q,array_replace($d,['status'=>'issued'])],'1')),'Multiple issued blocked');
check(rejects(fn()=>qo_plan($q,[$q,array_replace($d,['status'=>'accepted'])],'1')),'Existing acceptance blocks outcome');
check(qo_draft_token([$q,$d])!==qo_draft_token([$q,array_replace($d,['row_version'=>2])]),'Draft edits invalidate review');
check(qo_draft_token([$q,$d])!==qo_draft_token([$q]),'Draft removal invalidates review');
check(sq_register_status('expired',true)==='expired','Expired filter');
check(sq_register_status('withdrawn',true)==='withdrawn','Withdrawn filter');
check(sq_register_status(null,true)==='draft','Register default preserved');
echo "$n tests, $fail failures\n";exit($fail?1:0);
