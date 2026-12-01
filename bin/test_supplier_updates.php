<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../app/supplier_updates.php';
function row($ref,$price='3.20',$unit='PC',$status='numeric',$issue='',$desc='Flag') {return ['supplier_ref'=>$ref,'source_price'=>$price,'purchase_unit'=>$unit,'price_status'=>$status,'issue'=>$issue,'description'=>$desc,'section_name'=>'Flags'];}
$old=[row('A'),row('B'),row('C'),row('D'),row('E'),row('F'),row('G'),row('H')];
$new=[row('a','3.60'),row('B','3.00'),row('C','3.20','SET'),row('D',null,'PC','quote'),row('F'),row('F'),row('G','3.20','PC','numeric','','New desc'),row('H'),row('I')];
$expected=['A'=>'Price increase','B'=>'Price decrease','C'=>'Unit changed','D'=>'Price / data review','E'=>'Missing from new list','F'=>'Ambiguous reference','G'=>'Description / section changed','H'=>'Unchanged','I'=>'New'];
$result=su_compare($old,$new);foreach($expected as $k=>$v){if(($result[$k]['state']??null)!==$v)throw new RuntimeException('Failed: '.$k);echo "$k: $v — PASS\n";}
if(su_valid(row('X',null,'PC','missing'))||su_valid(row('X','0'))||su_valid(row('X','3.20','PC','numeric','Duplicate supplier reference')))throw new RuntimeException('Invalid price accepted');
echo "Invalid-price safeguards — PASS\n";
