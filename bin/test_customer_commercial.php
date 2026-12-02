<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../app/customer_commercial.php';
function rejects(array $v,string $a='cc_payment'):bool{try{cc_validate($a,$v);return false;}catch(InvalidArgumentException){return true;}}
$a=['payment_arrangement'=>'account','credit_limit'=>'5000','credit_terms'=>'20th'];
$d=['payment_arrangement'=>'deposit','deposit_percent'=>'50'];
$tests=[
 'Trade entitlement'=>fn()=>cc_validate('cc_pricing',['pricing_entitlement'=>'trade'])===['pricing_entitlement'=>'trade'],
 'Retail entitlement'=>fn()=>cc_validate('cc_pricing',['pricing_entitlement'=>'retail'])===['pricing_entitlement'=>'retail'],
 'Reject pricing override'=>fn()=>rejects(['pricing_entitlement'=>'negotiated'],'cc_pricing'),
 'Account amount'=>fn()=>cc_validate('cc_payment',$a)['credit_limit']==='5000.00',
 'Account terms'=>fn()=>cc_validate('cc_payment',$a)['credit_terms']==='20th',
 'Hold'=>fn()=>cc_validate('cc_payment',$a+['credit_on_hold'=>'1'])['credit_on_hold']===1,
 'Invalid hold'=>fn()=>rejects($a+['credit_on_hold'=>'2']),
 'Zero limit'=>fn()=>rejects(array_replace($a,['credit_limit'=>'0'])),
 'Negative limit'=>fn()=>rejects(array_replace($a,['credit_limit'=>'-1'])),
 'Excess precision'=>fn()=>rejects(array_replace($a,['credit_limit'=>'1.001'])),
 'Excess size'=>fn()=>rejects(array_replace($a,['credit_limit'=>'10000000000'])),
 'Invalid terms'=>fn()=>rejects(array_replace($a,['credit_terms'=>'90'])),
 'Deposit'=>fn()=>cc_validate('cc_payment',$d)['deposit_percent']==='50.00',
 'Full deposit rejected'=>fn()=>rejects(array_replace($d,['deposit_percent'=>'100'])),
 'Zero deposit rejected'=>fn()=>rejects(array_replace($d,['deposit_percent'=>'0'])),
 'Deposit clears credit'=>fn()=>cc_validate('cc_payment',$d+$a)['credit_limit']===null,
 'Prepaid clears terms'=>fn()=>cc_validate('cc_payment',array_replace($a,['payment_arrangement'=>'prepaid']))['credit_terms']===null,
 'Unknown payment rejected'=>fn()=>rejects(['payment_arrangement'=>'other']),
 'Account unapproved'=>fn()=>cc_payment_label(['payment_arrangement'=>'account','credit_approved_at'=>null])==='Account not approved',
 'Account active'=>fn()=>cc_payment_label(['payment_arrangement'=>'account','credit_approved_at'=>'2026-12-02','status'=>'active'])==='Approved account',
 'Customer hold'=>fn()=>cc_payment_label(['payment_arrangement'=>'account','credit_approved_at'=>'2026-12-02','status'=>'hold'])==='Credit on hold',
 'Independent credit hold'=>fn()=>cc_payment_label(['payment_arrangement'=>'account','credit_approved_at'=>'2026-12-02','status'=>'active','credit_on_hold'=>1])==='Credit on hold',
];$fail=0;foreach($tests as $name=>$test){$ok=$test();echo $name.': '.($ok?'PASS':'FAIL').PHP_EOL;$fail+=!$ok;}echo count($tests).' tests, '.$fail.' failures'.PHP_EOL;exit($fail?1:0);
