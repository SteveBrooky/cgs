<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
ob_start();require __DIR__.'/test_cgs_0513d3c2.php';ob_end_clean();$n=0;
$draft=$s['direct_sale'];$key=$draft['token'];$rows=[$key=>draft_fixture_row($draft)];
$prepare=['operation'=>'assisted_prepare','token'=>$key,'revision'=>'1','review_token'=>$draft['review']['token'],'confirm_action'=>'1'];
$out=draft_worker($rows,$prepare);$prepared=json_decode($out['drafts'][$key]['state_json'],true);check(($prepared['assisted']['status']??'')==='prepared','Assisted sale saved');check($prepared['assisted']['recipient_email']==='contact@example.invalid','Nominated contact email captured');check(!array_filter($out['queries'],fn($q)=>preg_match('/^(INSERT|UPDATE|DELETE) /i',$q[0])&&!str_contains($q[0],'cgs_direct_sale_drafts')),'Preparation has no commercial writes');
check($out['drafts'][$key]['revision']===2,'Preparation increments revision');
$wrong=draft_worker($out['drafts'],array_replace($prepare,['operation'=>'confirm','revision'=>'2']));check(isset($wrong['session']['sq_error'])&&$wrong['drafts']===$out['drafts'],'Prepared sale cannot be confirmed directly');
$wrong=draft_worker($rows,$prepare,5,43);check(isset($wrong['session']['sq_error'])&&$wrong['drafts']===$rows,'Other staff cannot prepare sale');
$wrong=draft_worker($rows,$prepare,6);check(isset($wrong['session']['sq_error'])&&empty(json_decode($wrong['drafts'][$key]['state_json'],true)['assisted']),'Changed stock prevents preparation');
$edit=draft_worker($out['drafts'],['operation'=>'assisted_edit','token'=>$key,'revision'=>'2']);$edited=json_decode($edit['drafts'][$key]['state_json'],true);check(!isset($edited['assisted'],$edited['review']),'Returning to editing invalidates review');
$fixture->drafts=$out['drafts'];$_GET=[];ob_start();direct_render($fixture,['id'=>42]);$home=ob_get_clean();check(str_contains($home,'Assisted sales and offers')&&str_contains($home,'View prepared sale'),'Prepared register');check(str_contains($home,'name="discard_confirm"')&&str_contains($home,'name="revision" value="2"'),'Home discard has confirmation and revision');
$_GET=['draft'=>$key];ob_start();direct_render($fixture,['id'=>42]);$h=ob_get_clean();check(str_contains($h,'<button>Edit</button>')&&!str_contains($h,'Confirm direct sale · Open Delivery'),'Prepared view read only');
check(direct_available($fixture,7)===2,'Physical stock less allocation');check(str_contains(direct_stock_indicator(2,3),'direct-stock-low'),'Shortage amber');check(str_contains(direct_stock_indicator(0,3),'direct-stock-none'),'Zero red');check(str_contains(direct_stock_indicator(4,3),'direct-stock-enough'),'Sufficient green');
$bad=$draft;$bad['review']['input']['contact_id']='1';$r=$draft['review']['row'];$snap=json_decode($r['order_snapshot'],true);$snap['confirmed_customer']['contact']['email']='';$r['order_snapshot']=json_encode($snap);try{direct_assisted_prepare($bad,$r);check(false,'Missing email rejected');}catch(InvalidArgumentException){check(true,'Missing email rejected');}
echo "$n D3C.5.1 checks passed (mock PDO).\n";
