<?php
declare(strict_types=1);
require_once __DIR__.'/../app/fulfilment.php';require_once __DIR__.'/../app/release_authorisation.php';
$n=0;function ck($v,$label){global $n;if(!$v)throw new RuntimeException($label);$n++;}
$r=['id'=>1,'payment_id'=>9,'sales_source'=>'online','total_cents'=>1000,'order_snapshot'=>'{}','row_version'=>1];$s=['payment'=>'Simulated payment authorised — no money received.','online_checkout'=>[],'payment_reference'=>'abc'];$c=['status'=>'active','credit_on_hold'=>0];$p=['id'=>9,'method'=>'harness','status'=>'simulated_authorised','currency'=>'NZD','amount_cents'=>1000,'reference'=>'abc'];$cfg=['environment'=>'test','payment_mode'=>'harness'];
$state=ra_state($r,$s,$c,[],$p,$cfg);ck($state['clear'],'test clears');ck($state['paid']===0,'not paid');ck(ra_state($r,$s,$c,[],$p,array_replace($cfg,['environment'=>'dev']))['clear'],'dev clears');
foreach(['prod','unknown'] as $env)ck(!ra_state($r,$s,$c,[],$p,array_replace($cfg,['environment'=>$env]))['clear'],'environment blocked');
ck(!ra_state($r,$s,$c,[],$p,array_replace($cfg,['payment_mode'=>'disabled']))['clear'],'disabled');
foreach(['id'=>8,'method'=>'account','status'=>'pending','currency'=>'USD','amount_cents'=>999,'reference'=>'wrong'] as $k=>$v)ck(!ra_state($r,$s,$c,[],array_replace($p,[$k=>$v]),$cfg)['clear'],'bad '.$k);
ck(!ra_state($r,$s,$c,[],null,$cfg)['clear'],'missing payment');ck(!ra_state($r,$s,array_replace($c,['status'=>'inactive']),[],$p,$cfg)['clear'],'inactive');
$a=['checks'=>['Stock'=>[true,'OK']],'needed'=>1,'reserved'=>1];ck(!ra_apply($a,$state)['authorised'],'staff release still required');$auth=['id'=>1,'event_type'=>'authorise','order_key'=>$state['approvalKey']];ck(ra_apply($a,ra_state($r,$s,$c,[$auth],$p,$cfg))['authorised'],'staff release works');$hold=['id'=>2,'event_type'=>'hold','order_key'=>$state['key']];ck(!ra_apply($a,ra_state($r,$s,$c,[$auth,$hold],$p,$cfg))['authorised'],'hold blocks');
echo "$n checks passed (no live database).\n";
