<?php
declare(strict_types=1);
require __DIR__.'/../app/quotation_lines.php';
require __DIR__.'/../app/sales.php';
require __DIR__.'/../app/quotation_document.php';
function e(mixed $x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page='dashboard'):string{return '/cgs_test/index.php?page='.$page;}
$n=0;$fail=0;function check(bool $ok,string $name):void{global $n,$fail;$n++;if(!$ok)$fail++;echo $name,': ',($ok?'PASS':'FAIL'),PHP_EOL;}
$c=['name'=>'Example <Golf> Club','payment_arrangement'=>'account','credit_approved_at'=>'2026-01-01','credit_on_hold'=>0,'status'=>'active','credit_terms'=>'20th','credit_limit'=>888888];
$q=['id'=>12,'title'=>'Flags','revision'=>1,'quote_date'=>'2026-01-01','valid_until'=>'2026-02-01','customer_reference'=>'PO1','required_date'=>null,'customer_snapshot'=>json_encode(['customer'=>$c,'billing'=>['line1'=>'12 Example Rd','city'=>'Carterton','postcode'=>'5713'],'contact'=>['name'=>'A Person'],'delivery'=>null]),'gst_percent'=>'15','discount_percent'=>'10','show_line_prices'=>1,'show_acceptance'=>1,'customer_notes'=>'Public note','internal_notes'=>'PRIVATE_INTERNAL_123'];
$s=qd_company_input(['legal_name'=>'Coherent Golf Services Limited','trading_name'=>'Coherent Golf Supplies','email'=>'test@example.com','quotation_terms'=>'Approved example terms']);
$rows=[['kind'=>'heading','description'=>'Flags heading'],['kind'=>'sku','description'=>'Green flag','reference'=>'FLAG','quantity'=>'2','unit_price'=>'100','discount_percent'=>'10','unit_cost'=>'73.41','requirements'=>'PRIVATE_REQUIREMENTS_123','catalogue_snapshot'=>'PRIVATE_SNAPSHOT_123'],['kind'=>'comment','description'=>'Public comment']];
function render_doc(array $q,array $rows,array $s):string{ob_start();qd_render($q,$rows,$s,'/cgs_test');return ob_get_clean();}
$html=render_doc($q,$rows,$s);
foreach(['DRAFT · NOT ISSUED','Example &lt;Golf&gt; Club','Q-00012','Rev 1','Flags heading','Public comment','Public note','Approved example terms','$200.00','$180.00','$162.00','$24.30','$186.30','20th of the following month','Acceptance section (specimen only)','12 Example Rd','cgs-black.png'] as $v)check(str_contains($html,$v),'Contains '.$v);
foreach(['PRIVATE_INTERNAL_123','PRIVATE_REQUIREMENTS_123','PRIVATE_SNAPSHOT_123','73.41','888888','Gross profit','Gross margin'] as $v)check(!str_contains($html,$v),'Excludes '.$v);
$q['show_line_prices']=0;$q['show_acceptance']=0;$html=render_doc($q,$rows,$s);
foreach(['$100.00','$180.00','$200.00','Unit ex GST','Acceptance section (specimen only)'] as $v)check(!str_contains($html,$v),'Hidden '.$v);
check(str_contains($html,'$186.30'),'Package total preserved');check(str_contains($html,'Green flag'),'Package item retained');
$c['credit_on_hold']=1;check(qd_payment($c)==='Payment with order.','Held account falls back to prepaid');check(qd_payment(['payment_arrangement'=>'deposit','deposit_percent'=>'25.00'])==='25% deposit; balance payable as agreed.','Deposit terms');
try{qd_company_input(['legal_name'=>'','trading_name'=>'CGS']);check(false,'Required name');}catch(InvalidArgumentException){check(true,'Required name');}
try{qd_company_input(['legal_name'=>'CGS Ltd','trading_name'=>'CGS','email'=>'bad']);check(false,'Invalid email');}catch(InvalidArgumentException){check(true,'Invalid email');}
$q['show_line_prices']=1;$q['show_acceptance']=1;
$choices=[['id'=>10,'default_billing'=>0],['id'=>20,'default_billing'=>1]];
check(sq_preferred_selection($choices,'default_billing',null)===20,'Prefer designated default');
check(sq_preferred_selection($choices,'default_billing',10)===10,'Preserve saved selection');
check(sq_preferred_selection([$choices[0]],'default_billing',null)===10,'Fallback to available address');
check(sq_preferred_selection([],'default_billing',null)===null,'No eligible addresses');
check(sq_preferred_selection([['id'=>30,'is_primary'=>0]],'is_primary',null)===30,'Fallback contact');
$pdfHtml=qd_pdf_html($q,$rows,$s);
check(qd_pdf_filename($q)==='CGS-Q00012-R01.pdf','PDF filename');
foreach(['data:image/png;base64,','DRAFT · NOT ISSUED','Green flag','$186.30','Acceptance section (specimen only)','12 Example Rd','20th of the following month'] as $v)check(str_contains($pdfHtml,$v),'PDF contains '.$v);
foreach(['<script','class="qd-tools"','<link','PRIVATE_INTERNAL_123','PRIVATE_REQUIREMENTS_123','PRIVATE_SNAPSHOT_123','73.41','888888','Gross margin'] as $v)check(!str_contains($pdfHtml,$v),'PDF excludes '.$v);
$q['show_line_prices']=0;$q['show_acceptance']=0;$hidden=qd_pdf_html($q,$rows,$s);
foreach(['$100.00','$180.00','$200.00','Unit ex GST','Acceptance section (specimen only)'] as $v)check(!str_contains($hidden,$v),'PDF hides '.$v);
check(str_contains($hidden,'$186.30'),'PDF package total preserved');
$q['show_line_prices']=1;$q['show_acceptance']=1;
if(in_array('--pdf', $argv??[], true)){
 try { $bytes=qd_pdf_bytes($q,$rows,$s);check(str_starts_with($bytes,'%PDF-')&&strlen($bytes)>1000,'Native PDF generated');
 $many=[];for($i=1;$i<=60;$i++){$r=$rows[1];$r['description']='Test line '.sprintf('%02d',$i).' — Green flag';$many[]=$r;}
 $bytes=qd_pdf_bytes($q,$many,$s);check(str_starts_with($bytes,'%PDF-')&&strlen($bytes)>1000,'Native multipage fixture generated');
 }catch(Throwable $ex){check(false,'Native PDF: '.$ex->getMessage());}
}
echo "$n tests, $fail failures\n";exit($fail?1:0);
