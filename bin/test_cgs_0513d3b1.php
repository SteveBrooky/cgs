<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
foreach(['customers','sales','quotation_lines','quotation_document','sales_order','order_management','order_amendment'] as $f)require __DIR__.'/../app/'.$f.'.php';
if(in_array('--db',$argv,true)){require_once __DIR__.'/../app/bootstrap.php';}else{function e(mixed $x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}}
$n=0;function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);++$n;echo "PASS: $label\n";}
$lines=[['kind'=>'sku','description'=>'Green flag','quantity'=>'2','unit_price'=>'100','unit_cost'=>'73.41','discount_percent'=>'0']];
$terms=['title'=>'Online purchase','show_line_prices'=>1,'gst_percent'=>'15','discount_percent'=>'0','customer_notes'=>'Customer note','terms'=>'Online agreed terms'];
$company=qd_company_input(['legal_name'=>'Coherent Golf Supplies','trading_name'=>'Coherent Golf Supplies','quotation_terms'=>'Quotation only terms']);
$a=['order_terms'=>$terms,'company'=>$company,'lines'=>$lines,'totals'=>ql_commercial_totals($lines,'15','0')];
$s=['commercial_order'=>$a,'confirmed_customer'=>['customer'=>['name'=>'Example club'],'contact'=>['name'=>'Manager'],'billing'=>['line1'=>'1 Golf Road','city'=>'Carterton'],'delivery'=>['line1'=>'2 Golf Road','city'=>'Carterton']],'payment'=>'Simulated authorisation'];
check(so_source_label([])==='Quotation','Legacy label');
check(so_source_label(['sales_source'=>'online'])==='Online','Online label');
check(so_source_label(['sales_source'=>'direct'])==='Direct sale','Direct label');
check(oa_offer(['accepted_offer'=>['lines'=>$lines]])===['lines'=>$lines],'Legacy archive');
check(oa_offer($s)===$a,'Neutral commercial archive');
check(so_order_terms(['quotation'=>$terms])===$terms,'Legacy quotation terms');
check(so_order_terms($a)===$terms,'Neutral terms');
check(oa_totals($a)['total']===23000,'Neutral totals');
$amended=$a;$amended['lines'][0]['quantity']='1';$amended['totals']=oa_totals($amended);$s['current_order']=$amended;
check(oa_offer($s)===$amended,'Current amendment takes precedence');
check(so_original_commercial($s)===$a,'Original archive retained');
$r=['id'=>1,'sales_source'=>'online','quotation_id'=>null,'order_snapshot'=>json_encode($s),'customer_po'=>'','required_date'=>null,'fulfilment'=>'delivery','net_cents'=>10000,'gst_cents'=>1500,'total_cents'=>11500];
$html=om_html($r,'2026-12-09');
check(str_contains($html,'Source: Online'),'Online order document source');
check(!str_contains($html,'Quotation:'),'No fake quotation number');
check(str_contains($html,'Online agreed terms'),'Order-specific terms');
check(!str_contains($html,'Quotation only terms'),'No quotation terms substituted');
check(str_contains($html,'$115.00'),'Amended total');
check(!str_contains($html,'73.41'),'No confidential cost');
$r['sales_source']='direct';$html=om_html($r,'2026-12-09');check(str_contains($html,'Source: Direct sale'),'Direct order document');
if(in_array('--db',$argv,true)){
 $p=db();$cols=$p->query('SHOW COLUMNS FROM cgs_sales_orders')->fetchAll(PDO::FETCH_ASSOC);$cols=array_column($cols,null,'Field');
 check(($cols['quotation_id']['Null']??'')==='YES','Nullable quotation');
 check(($cols['created_by']['Null']??'')==='YES','Nullable staff actor');
 check(($cols['sales_source']['Default']??'')==='quotation','Legacy source default');
 check(isset($cols['payment_id']),'Payment link column');
 check((int)$p->query("SELECT COUNT(*) FROM cgs_sales_orders WHERE NOT ((sales_source='quotation' AND quotation_id IS NOT NULL AND created_by IS NOT NULL) OR (sales_source='online' AND quotation_id IS NULL AND created_by IS NULL AND payment_id IS NOT NULL) OR (sales_source='direct' AND quotation_id IS NULL AND created_by IS NOT NULL))")->fetchColumn()===0,'Existing source integrity');
}
echo "$n D3B.1 checks passed.\n";
