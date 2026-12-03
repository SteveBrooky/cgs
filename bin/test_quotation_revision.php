<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/sales.php';
require __DIR__.'/../app/quotation_pdf.php';
require __DIR__.'/../app/quotation_revision.php';
$n=0;$fail=0;
function check(bool $ok,string $name):void{global $n,$fail;$n++;if(!$ok)$fail++;echo $name,': ',($ok?'PASS':'FAIL'),PHP_EOL;}
function rejects(callable $f):bool{try{$f();return false;}catch(InvalidArgumentException){return true;}}
$r1=['id'=>12,'quote_root_id'=>null,'revision'=>1,'status'=>'issued','required_date'=>'2026-12-01'];
$r2=['id'=>27,'quote_root_id'=>12,'previous_issue_id'=>12,'revision'=>2,'status'=>'draft'];
$r3=['id'=>28,'quote_root_id'=>12,'previous_issue_id'=>12,'revision'=>3,'status'=>'draft'];
check(qr_root($r1)===12,'Original root');
check(qr_root($r2)===12,'Revision root');
check(sq_reference($r1)==='Q-00012','Original reference');
check(sq_reference($r2)==='Q-00012','Stable revision reference');
check(qd_pdf_filename($r1)==='CGS-Q00012-R01.pdf','Original filename');
check(qd_pdf_filename($r2)==='CGS-Q00012-R02.pdf','Revision filename');
check(qr_plan([$r1],$r1)===2,'First revision');
check(rejects(fn()=>qr_plan([$r1,$r2],$r1)),'Duplicate draft blocked');
check(rejects(fn()=>qr_plan([$r2],$r2)),'Draft not a source');
$c2=array_replace($r2,['status'=>'cancelled']);
check(qr_plan([$r1,$c2],$r1)===3,'Cancelled revision number not reused');
$i2=array_replace($r2,['status'=>'issued']);$s1=array_replace($r1,['status'=>'superseded']);
check(qr_plan([$s1,$i2],$i2)===3,'Second issued revision can be revised');
check(rejects(fn()=>qr_plan([$s1,$i2],$s1)),'Superseded source blocked');
check(rejects(fn()=>qr_plan([$r1,$i2],$r1)),'Conflicting issued records blocked');
check(qr_predecessor($r1,[$r1])===null,'Original issue has no predecessor');
check(qr_predecessor($r2,[$r1,$r2])===12,'Replacement targets original issue');
check(qr_predecessor($r3,[$r1,$c2,$r3])===12,'Replacement skips cancelled revision');
check(rejects(fn()=>qr_predecessor($r2,[$s1,$r2])),'No current issued predecessor blocked');
check(rejects(fn()=>qr_predecessor($r2,[$r1,$r2,$r3])),'Multiple drafts blocked');
check(rejects(fn()=>qr_predecessor($r2,[$r1,$i2])),'Non-draft replacement blocked');
check(rejects(fn()=>qr_predecessor($r2,[$r1,$r2,array_replace($r3,['status'=>'accepted'])])),'Later acceptance blocks replacement');
check(qr_dates($r1,'2026-12-02')===['2026-12-02','2027-01-01',null],'Revision dates reset and past delivery cleared');
check(qr_dates(array_replace($r1,['required_date'=>'2026-12-05']),'2026-12-02')[2]==='2026-12-05','Future delivery retained');
check(qr_dates([], '2026-12-02')[2]===null,'Missing delivery stays blank');
echo "$n tests, $fail failures\n";exit($fail?1:0);
