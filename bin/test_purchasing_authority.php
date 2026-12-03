<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/inventory.php';require __DIR__.'/../app/purchase_order.php';require __DIR__.'/../app/quotation_document.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$n=0;$fail=0;function ck(bool $ok,string $label):void{global $n,$fail;$n++;if(!$ok)$fail++;echo "$label: ".($ok?'PASS':'FAIL').PHP_EOL;}
function bad(callable $f):bool{try{$f();return false;}catch(InvalidArgumentException){return true;}}
foreach([[null,100,false],['0.00',0,false],['1000.00',100000,true],['1000.00',100001,false],['1000.00',99999,true],['1.25',125,true],['1.25',126,false],['100.00',-1,false]] as [$limit,$total,$expected])ck(pa_permitted($limit,$total)===$expected,'Authority '.json_encode([$limit,$total]));
$ls=[['variant_id'=>5,'sku'=>'A','reference'=>'REF','description'=>'Flags','quantity'=>10,'unit_cost'=>'8.5000','instructions'=>'']];$r=['id'=>7,'lines'=>json_encode($ls),'freight'=>'10.00','other_cost'=>'0.00','freight_status'=>'confirmed','notes'=>'','exchange_rate'=>'1.600000','currency'=>'USD','supplier_snapshot'=>json_encode(['name'=>'Supplier','email'=>'']),'order_date'=>'2026-12-03','expected_date'=>null,'supplier_reference'=>'','status'=>'issued','issued_pdf'=>"%PDF-\xff"];
$in=['quantity'=>['6'],'unit_cost'=>['9.00'],'instructions'=>['Pack'],'freight'=>'12.00','other_cost'=>'1.00','freight_status'=>'confirmed','notes'=>'Agreed'];
$new=pam_propose($r,$in);ck(po_lines($new)[0]['quantity']===6,'Quantity revised');ck(po_lines($new)[0]['unit_cost']==='9.0000','Price revised');ck(po_total(po_lines($new),$new['freight'],$new['other_cost'],$new['exchange_rate'])['nzd']===10720,'Full revised NZD total');ck(po_lines($r)[0]['quantity']===10,'Original untouched');ck(!isset(json_decode(pam_snapshot($r),true)['issued_pdf']),'Binary omitted from snapshot');ck(pam_other_incoming([5=>15,8=>2],$ls)===[5=>5,8=>2],'Remove only original commitment');ck(bad(fn()=>pam_other_incoming([5=>9],$ls)),'Reject inconsistent incoming');ck(bad(fn()=>pam_propose($r,['remove'=>[0=>1]]+$in)),'Reject removal of all lines');ck(bad(fn()=>pam_propose($r,['quantity'=>['1.5']]+$in)),'Reject fractional quantity');ck(bad(fn()=>pam_propose($r,['freight_status'=>'unknown']+$in)),'Reject unknown freight');
$company=['trading_name'=>'CGS','legal_name'=>'CGS Ltd','address'=>'NZ','email'=>'','phone'=>'','gst_number'=>''];$h=po_html($new+['revision_no'=>2,'amended_at'=>'2026-12-03 13:00:00'],$company,'');ck(str_contains($h,'Revision 2')&&str_contains($h,'Supersedes earlier versions'),'Revised document clearly identified');ck(!str_contains(po_html($r,$company,''),'Supersedes earlier versions'),'Original document not labelled revision');
ck(prc_line_warnings(11,['minimum_qty'=>1,'pack_size'=>1],90,['maximum_stock'=>100])===['Above preferred maximum stock 100'],'Maximum stock warning independently verified');ck(prc_line_warnings(10,['minimum_qty'=>1,'pack_size'=>1],90,['maximum_stock'=>100])===[],'Maximum exactly reached allowed');
ck(pa_parse_limit('10,000.00')==='10000.00','Grouped limit accepted');
ck(pa_parse_limit('10000')==='10000.00','Ungrouped limit accepted');
ck(pa_format_limit('10000.00')==='10,000.00','Grouped limit displayed');
ck(bad(fn()=>pa_parse_limit('1,00.00')),'Malformed grouping rejected');
ck(bad(fn()=>pa_parse_limit('1,000.001')),'Excess precision rejected');
ck(bad(fn()=>pa_parse_limit('-100')),'Negative limit rejected');
echo "$n tests, $fail failures\n";exit($fail?1:0);
