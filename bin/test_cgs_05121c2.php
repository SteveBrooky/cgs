<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
foreach(['shop_accounts','shop_checkout','shop_cart'] as $f)require_once __DIR__.'/../app/'.$f.'.php';
function e($s):string{return htmlspecialchars((string)$s,ENT_QUOTES);}
function shop_url($p):string{return '/shop/?page='.$p;}
$n=0;function ck(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
$s=['items_ready'=>true,'ex'=>24000,'total'=>27600,'rows'=>[['kind'=>'product','id'=>1,'variant'=>2,'qty'=>8,'unit'=>3000,'stock'=>['available'=>5,'backorder'=>3]]]];
$c=['courier_enabled'=>1,'collection_enabled'=>1,'split_enabled'=>1,'flat_ex_cents'=>1500,'free_ex_cents'=>null,'postcode_rates'=>''];
$o=co_delivery_options($s,$c,'5713');ck(array_keys($o)===['complete','split','collection'],'options');ck($o['complete']['total']===29325,'complete total');ck($o['split']['total']===31050,'split total');ck($o['collection']['total']===27600,'collection total');
$c['free_ex_cents']=20000;$o=co_delivery_options($s,$c,'5713');ck($o['complete']['freight']===0&&$o['split']['freight']===3000,'per shipment threshold');$c['free_ex_cents']=12000;$o=co_delivery_options($s,$c,'5713');ck($o['split']['charges']===[0,1500],'one shipment qualifies');
$c['free_ex_cents']=null;$c['postcode_rates']="57 = 12\n5713 = 9";$o=co_delivery_options($s,$c,'5713');ck($o['split']['charges']===[900,900],'postcode precedence');
$c['split_enabled']=0;ck(!isset(co_delivery_options($s,$c,'5713')['split']),'disabled split');$c['split_enabled']=1;$c['courier_enabled']=0;ck(array_keys(co_delivery_options($s,$c,'5713'))===['collection'],'collection only');$c['collection_enabled']=0;ck(co_delivery_options($s,$c,'5713')===[],'no settings offered');$c['courier_enabled']=1;$c['flat_ex_cents']=null;ck(co_delivery_options($s,$c,'9999')===[],'no postcode coverage');
$c['flat_ex_cents']=0;ck(co_delivery_options($s,$c,'9999')['complete']['freight']===0,'explicit zero');
$t=$s;$t['rows'][0]['stock']=['available'=>8,'backorder'=>0];ck(!isset(co_delivery_options($t,$c,'5713')['split']),'all available');$t['rows'][0]['stock']=['available'=>0,'backorder'=>8];ck(!isset(co_delivery_options($t,$c,'5713')['split']),'all backorder');$t['items_ready']=false;ck(co_delivery_options($t,$c,'5713')===[],'blocked');
$g=['name'=>'Steve','email'=>'steve@example.com','organisation'=>''];$d=['identity'=>'guest','guest'=>$g,'addresses'=>['delivery'=>['postcode'=>'5713'],'billing'=>['postcode'=>'5713'],'instructions'=>'']];
ck(co_stage(null,$g,$d,$s,'delivery')==='delivery','delivery reachable');ck(co_stage(null,$g,[],$s,'delivery')==='addresses','no skipping address');$d['addresses_need_review']=true;ck(co_stage(null,$g,$d,$s,'delivery')==='addresses','review required');unset($d['addresses_need_review']);
$o=co_delivery_options($s,$c,'5713');$d['delivery_selection']=['key'=>'split','signature'=>co_delivery_signature($d,$s,$o['split'])];ck(co_stage(null,$g,$d,$s,null)==='delivery','resume');
ob_start();co_delivery_render($d,$s,$c,'token','/shop');$html=ob_get_clean();ck(str_contains($html,'delivery confirmed'),'confirmed render');$c['postcode_rates']='5713 = 10';ob_start();co_delivery_render($d,$s,$c,'token','/shop');$html=ob_get_clean();ck(str_contains($html,'Confirm your delivery option again'),'changed rates invalidate');
echo "$n C2 checks passed (no live database).\n";
