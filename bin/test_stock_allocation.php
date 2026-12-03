<?php
declare(strict_types=1);
require __DIR__.'/../app/customers.php';
require __DIR__.'/../app/stock_allocation.php';
require __DIR__.'/../app/inventory.php';
$n=0;$fail=0;
function check(string $name,bool $ok):void{global $n,$fail;$n++;if(!$ok){$fail++;echo "FAIL $name\n";}}
function permits(string $status,bool $active,?array $level,int $demand,int $other,int $new):bool{try{ia_validate($status,$active,$level,$demand,$other,$new);return true;}catch(InvalidArgumentException){return false;}}
$l=['supply_mode'=>'warehouse','on_hand'=>5];
check('partial allocation',permits('confirmed',true,$l,9,0,5));
check('over physical stock',!permits('confirmed',true,$l,9,0,6));
check('competing order',!permits('confirmed',true,$l,9,5,1));
check('remaining stock',permits('confirmed',true,$l,9,3,2));
check('over demand',!permits('confirmed',true,$l,2,0,3));
check('release',permits('confirmed',true,$l,9,5,0));
check('negative',!permits('confirmed',true,$l,9,0,-1));
check('recorded blocked',!permits('recorded',true,$l,9,0,1));
check('cancelled blocked',!permits('cancelled',true,$l,9,0,1));
check('inactive blocked',!permits('confirmed',false,$l,9,0,1));
check('inactive release',permits('confirmed',false,$l,9,0,0));
check('unconfigured blocked',!permits('confirmed',true,null,9,0,1));
check('supplier blocked',!permits('confirmed',true,['supply_mode'=>'supplier','on_hand'=>5],9,0,1));
check('custom blocked',!permits('confirmed',true,['supply_mode'=>'custom','on_hand'=>5],9,0,1));
check('sum',ia_total([['quantity'=>'3'],['quantity'=>2]])===5);
check('empty sum',ia_total([])===0);
check('gross shortage unchanged after reservation',iv_availability($l,9,0)['required']===4);
check('no double count',iv_availability($l,9,2)['potential']===2);
check('blank optional notes',cu_text(['reason'=>'  '],'reason',500)==='');
check('omitted optional notes',cu_text([],'reason',500)==='');
check('provided notes retained',cu_text(['reason'=>' Recount '],'reason',500)==='Recount');
try {cu_text(['reason'=>str_repeat('x',501)],'reason',500);check('notes length limit',false);}catch(InvalidArgumentException){check('notes length limit',true);}
foreach(['stock_allocation','inventory'] as $file){$src=file_get_contents(__DIR__.'/../app/'.$file.'.php');check($file.' optional form notes',str_contains($src,'Additional notes (optional)<input name="reason" maxlength="500">'));check($file.' optional server notes',str_contains($src,"cu_text(\$_POST,'reason',500)"));}
check('follow-up navigation button',str_contains(file_get_contents(__DIR__.'/../app/sales.php'),'<a class="cu-button" href="<?=e(cu_link([\'tab\'=>\'followups\']))?>">Customer follow-ups</a>'));
echo "$n tests, $fail failures\n";exit($fail?1:0);
