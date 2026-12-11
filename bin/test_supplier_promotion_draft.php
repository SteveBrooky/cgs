<?php
require __DIR__.'/../app/supplier_promotion.php';
$n=0;
function check($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);$n++;}
$sel=['import'=>1,'ids'=>[3,4]];
$post=['mode'=>'existing','product_id'=>'15','category_id'=>'2','product_name'=>'Flags & poles','description'=>"Line 1\nLine 2",'bulk_retail'=>'20.50','bulk_trade'=>'','bulk_freight'=>'0','bulk_other'=>'1.25','ack'=>'1','item'=>[3=>['name'=>'Red','options'=>'Colour=Red','retail'=>'0','trade'=>'','freight'=>'2','other'=>''],4=>['name'=>'','options'=>'','retail'=>'25'],999=>['name'=>'not selected']],'csrf'=>'secret'];
$d=sp_draft_capture($post,$sel,7);$v=sp_draft_values($d,$sel,7);
foreach(['mode','product_id','category_id','product_name','description','bulk_retail','bulk_trade','bulk_freight','bulk_other','ack'] as $k)check($v[$k]===$post[$k],$k);
check($v['photos']==='0','unchecked photos');check($v['item'][3]==$post['item'][3],'row values');check($v['item'][4]===$post['item'][4],'empty inputs');check(!isset($v['item'][999]),'unselected row');check(!isset($v['csrf']),'exclude CSRF');check(sp_draft_values($d,$sel,8)===[],'user scope');check(sp_draft_values($d,['import'=>2,'ids'=>[3,4]],7)===[],'import scope');check(sp_draft_values($d,['import'=>1,'ids'=>[3]],7)===[],'selection scope');
$next=sp_draft_capture(['photos'=>'1','item'=>[3=>['name'=>['bad']]]],$sel,7);check($next['values']['photos']==='1','checked photos');check($next['values']['ack']==='0','unchecked acknowledgement');check(!isset($next['values']['item'][3]['name']),'reject non-scalar');echo "$n supplier promotion draft checks passed. No database writes performed.\n";
