<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/quotation_lines.php';
require __DIR__.'/../app/sales.php';
require __DIR__.'/../app/quotation_document.php';
require __DIR__.'/../app/quotation_issue.php';
function e(mixed $x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page='dashboard'):string{return '/cgs_test/index.php?page='.$page;}
$n=0;$fail=0;
function check(bool $ok,string $name):void{global $n,$fail;$n++;if(!$ok)$fail++;echo $name,': ',($ok?'PASS':'FAIL'),PHP_EOL;}
function rejected(callable $fn):bool{try{$fn();return false;}catch(InvalidArgumentException){return true;}}
$c=['id'=>1,'name'=>'Test Golf Club','email'=>'club@example.com','status'=>'active','pricing_entitlement'=>'trade','payment_arrangement'=>'prepaid'];
$q=['id'=>12,'title'=>'Flags','status'=>'draft','revision'=>1,'quote_date'=>'2026-01-01','valid_until'=>'2026-02-01','customer_reference'=>'PO1','required_date'=>null,'customer_snapshot'=>json_encode(['customer'=>$c,'billing'=>['line1'=>'12 Example Rd'],'contact'=>['name'=>'A Person'],'delivery'=>['line1'=>'Warehouse']]),'gst_percent'=>'15','discount_percent'=>'0','show_line_prices'=>1,'show_acceptance'=>1,'customer_notes'=>'Public note','internal_notes'=>'PRIVATE_INTERNAL'];
$s=qd_company_input(['legal_name'=>'CGS Ltd','trading_name'=>'CGS','email'=>'test@example.com','address'=>'Test company address','gst_number'=>'TEST-GST','quotation_terms'=>'Example terms']);
$rows=[['kind'=>'sku','description'=>'Green flag','reference'=>'FLAG','quantity'=>'2','unit_price'=>'100','discount_percent'=>'10','unit_cost'=>'73.41','requirements'=>'PRIVATE_REQUIREMENTS','catalogue_snapshot'=>'PRIVATE_SNAPSHOT']];
$review=fn($q,$r,$s,$c)=>qi_review($q,$r,$s,$c,'2026-01-05');
$ok=$review($q,$rows,$s,$c);check(!$ok['errors']&&!$ok['warnings'],'Ready draft');check($ok['totals']['total']===20700,'Issue totals include GST');
check((bool)$review(array_replace($q,['status'=>'issued']),$rows,$s,$c)['errors'],'Issued quote cannot be issued again');
check((bool)$review(array_replace($q,['valid_until'=>'2026-01-04']),$rows,$s,$c)['errors'],'Expired draft rejected');
check((bool)$review(array_replace($q,['quote_date'=>'2026-01-06']),$rows,$s,$c)['errors'],'Future quote date rejected');
check((bool)$review($q,$rows,$s,array_replace($c,['status'=>'hold']))['errors'],'Customer on hold rejected');
check((bool)$review($q,$rows,$s,array_replace($c,['payment_arrangement'=>'account']))['errors'],'Changed terms rejected');
check((bool)$review($q,$rows,$s,array_replace($c,['pricing_entitlement'=>'retail']))['errors'],'Changed pricing entitlement rejected');
foreach(['legal_name','trading_name','address','quotation_terms','gst_number'] as $k)check((bool)$review($q,$rows,array_replace($s,[$k=>'']),$c)['errors'],'Missing '.$k.' blocks');
check((bool)$review($q,$rows,array_replace($s,['email'=>'','phone'=>'']),$c)['errors'],'Missing company contact blocks');
check((bool)$review($q,[['kind'=>'comment']],$s,$c)['errors'],'Text-only quotation blocked');
check((bool)$review(array_replace($q,['discount_percent'=>'100']),$rows,$s,$c)['errors'],'Zero total blocked');
$missing=array_replace($q,['customer_snapshot'=>json_encode(['customer'=>$c,'billing'=>null,'contact'=>null,'delivery'=>null])]);$r=$review($missing,$rows,$s,$c);check(!$r['errors']&&count($r['warnings'])===3,'Optional addresses and contact warnings');
$sales=['roles'=>['sales']];$admin=['roles'=>['system_admin']];$confirm=['confirm_issue'=>'1'];
check(qi_authorize($ok,$sales,$confirm)===null,'Sales may issue profitable quote');
check(rejected(fn()=>qi_authorize($ok,$sales,[])),'Confirmation required');
check(rejected(fn()=>qi_authorize($r+[], $sales,[])),'Warnings still require confirmation');
check(rejected(fn()=>qi_authorize(array_replace($ok,['errors'=>['Blocked']]),$admin,$confirm)),'Readiness blockers cannot be overridden');
$loss=$review($q,[array_replace($rows[0],['unit_cost'=>'150'])],$s,$c);check($loss['totals']['profit']<0,'Loss recognised');
check(rejected(fn()=>qi_authorize($loss,$sales,$confirm+['confirm_warnings'=>'1','confirm_loss'=>'1','loss_reason'=>'Approved'])),'Sales cannot authorise loss');
check(rejected(fn()=>qi_authorize($loss,$admin,$confirm)),'Admin loss acknowledgement required');
check(rejected(fn()=>qi_authorize($loss,$admin,$confirm+['confirm_warnings'=>'1','confirm_loss'=>'1','loss_reason'=>''])),'Loss reason required');
check(qi_authorize($loss,$admin,$confirm+['confirm_warnings'=>'1','confirm_loss'=>'1','loss_reason'=>'Approved'])==='Approved','Admin may authorise loss with reason');
check(rejected(fn()=>qi_authorize($r,$sales,$confirm)),'Warnings require separate acknowledgement');
check(qi_authorize($r,$sales,$confirm+['confirm_warnings'=>'1'])===null,'Missing addresses allowed after acknowledgement');
check(rejected(fn()=>qi_authorize($loss,$admin,$confirm+['confirm_loss'=>'1','loss_reason'=>'Approved'])),'Loss warning acknowledgement required separately');
$noContact=array_replace($c,['email'=>'','phone'=>'']);
$noContactQuote=array_replace($q,['customer_snapshot'=>json_encode(['customer'=>$noContact,'contact'=>null])]);
check((bool)$review($noContactQuote,$rows,$s,$noContact)['errors'],'Missing customer and contact communication details blocks');
$mobileQuote=array_replace($noContactQuote,['customer_snapshot'=>json_encode(['customer'=>$noContact,'contact'=>['name'=>'Manager','mobile'=>'0211234567']])]);
check(!$review($mobileQuote,$rows,$s,$noContact)['errors'],'Selected contact mobile satisfies requirement');
check((bool)$review($q,$rows,$s,array_replace($c,['email'=>'new@example.com']))['errors'],'Changed customer email requires resaving');
$issued=array_replace($q,['status'=>'issued','issued_at'=>'2026-01-05 12:00:00']);$html=qd_pdf_html($issued,$rows,$s);
foreach(['ISSUED','Issued: 05/01/2026','Customer acceptance','Issued quotation','$207.00'] as $v)check(str_contains($html,$v),'Issued PDF HTML contains '.$v);
foreach(['DRAFT · NOT ISSUED','Draft preview','specimen only','PRIVATE_INTERNAL','PRIVATE_REQUIREMENTS','PRIVATE_SNAPSHOT','73.41'] as $v)check(!str_contains($html,$v),'Issued PDF HTML excludes '.$v);
check(str_contains(qd_pdf_html($q,$rows,$s),'DRAFT · NOT ISSUED'),'Draft watermark retained');
if(in_array('--pdf',$argv,true)){try{$bytes=qd_pdf_bytes($issued,$rows,$s);check(str_starts_with($bytes,'%PDF-')&&strlen($bytes)>1000,'Issued native PDF generated');}catch(Throwable $ex){check(false,'Native PDF: '.$ex->getMessage());}}
echo "$n tests, $fail failures\n";exit($fail?1:0);
