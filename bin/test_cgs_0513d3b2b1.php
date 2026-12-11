<?php
declare(strict_types=1);
foreach(['stock_allocation','inventory','order_amendment','quotation_document','quotation_lines','fulfilment','release_authorisation','customers','sales'] as $f)require_once __DIR__.'/../app/'.$f.'.php';
$n=0;function ck(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException('FAIL: '.$name);$n++;}
$l=['supply_mode'=>'warehouse','on_hand'=>5];
foreach([[3,true,$l,0,3],[8,true,$l,0,5],[8,true,$l,3,2],[8,true,$l,5,0],[8,true,$l,8,0],[8,false,$l,0,0],[8,true,null,0,0],[8,true,['supply_mode'=>'supplier','on_hand'=>5],0,0],[8,true,['supply_mode'=>'custom','on_hand'=>5],0,0],[0,true,$l,0,0]] as [$d,$a,$lev,$o,$x])ck(ia_online_target($d,$a,$lev,$o)===$x,'allocation target');
try{ia_online_target(4,true,$l,-1);ck(false,'negative reservation');}catch(InvalidArgumentException){ck(true,'negative reservation');}
$d=iv_demand([['kind'=>'sku','catalogue_id'=>3,'quantity'=>2],['kind'=>'bundle','quantity'=>2,'catalogue_snapshot'=>['parts'=>[['variant_id'=>3,'quantity'=>2],['variant_id'=>4,'quantity'=>1]]]]]);ck($d['qty']===[3=>6,4=>2],'aggregate bundle demand');
$r=['id'=>1,'sales_source'=>'online','status'=>'confirmed','row_version'=>1,'total_cents'=>10000,'order_snapshot'=>'{}'];$s=['payment'=>'Simulated payment authorised — no money received.','online_checkout'=>[]];$c=['status'=>'active','credit_on_hold'=>0];$events=[['id'=>1,'event_type'=>'payment','order_key'=>ra_key($r),'paid_cents'=>10000]];ck(!ra_state($r,$s,$c,$events)['clear'],'simulation cannot release');ck(ra_state($r,$s,$c,$events)['label']==='Simulated payment — release blocked','clear staff message');
// Confirm only via staff transaction; lock and insert path requires live MySQL acceptance.
$om=file_get_contents(__DIR__.'/../app/order_management.php');ck(str_contains($om,"ia_confirm_online(\$p,\$confirmed,(int)\$u['id'])"),'confirmation hook');
echo "$n D3B.2B.1 checks passed (pure PHP; no live database).\n";
