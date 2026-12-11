<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../app/payment_hub.php';
$n=0;function ck($v){global $n;if(!$v)throw new RuntimeException('Check failed: '.($n+1));$n++;}
foreach(['prod','review','dev','test','unknown'] as $env){ck(ph_mode(['environment'=>$env,'payment_mode'=>'harness'])===(in_array($env,['dev','test'])?'harness':'disabled'));ck(ph_mode(['environment'=>$env,'payment_mode'=>'stripe'])==='disabled');ck(ph_mode(['environment'=>$env])==='disabled');}
ck(ph_validate_quote(['ex'=>27000,'gst'=>4050,'total'=>31050])===31050);
foreach([['ex'=>100,'gst'=>15,'total'=>114],['ex'=>100,'gst'=>0,'total'=>100],['ex'=>0,'gst'=>0,'total'=>0],['ex'=>'100','gst'=>15,'total'=>115]] as $q){try{ph_validate_quote($q);ck(false);}catch(InvalidArgumentException $e){ck(true);}}
foreach(['success'=>'simulated_authorised','failed'=>'declined','cancelled'=>'cancelled'] as $k=>$v)ck(ph_harness_status($k)===$v);
try{ph_harness_status('paid');ck(false);}catch(InvalidArgumentException $e){ck(true);}
echo "$n D1 checks passed (pure PHP; no database).\n";
