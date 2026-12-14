<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
ob_start();require __DIR__.'/test_cgs_0513d3c51.php';ob_end_clean();$n=0;
check(str_contains($home,'class="direct-draft-actions"'),'Home action row');
check(str_contains($home,'type="hidden" name="discard_confirm" value="0"')&&!str_contains($home,'type="checkbox"'),'Home discard starts unconfirmed');
check(str_contains($home,'disabled>Discard draft'),'Discard disabled until script initialises');
check(str_contains($h,'class="direct-prepared-actions"')&&str_contains($h,'<button>Edit</button>'),'Prepared actions');
check(str_contains($h,'class="direct-return-link"')&&str_contains($h,'Return to sales in progress'),'Return link');
$no=draft_worker($out['drafts'],['operation'=>'discard','token'=>$key,'revision'=>'2','discard_confirm'=>'0']);check($no['drafts']===$out['drafts'],'Unconfirmed discard rejected');
$yes=draft_worker($out['drafts'],['operation'=>'discard','token'=>$key,'revision'=>'2','discard_confirm'=>'1']);check(!$yes['drafts'],'Confirmed prepared draft removed');
$fixture->drafts=$rows;$_GET=['draft'=>$key];ob_start();direct_render($fixture,['id'=>42]);$product=ob_get_clean();check(str_contains($product,'cu-grid direct-product-filters'),'Scoped product filter layout');
echo "$n D3C.5.1a checks passed (mock PDO).\n";
