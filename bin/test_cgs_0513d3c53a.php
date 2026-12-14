<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/display_date.php';
$n=0;function verify53a(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);echo 'PASS: '.$label.PHP_EOL;$n++;}
$root=dirname(__DIR__);$page=file_get_contents($root.'/shop/assisted.php');$css=file_get_contents($root.'/assets/shop/shop.css');$installer=file_get_contents($root.'/bin/install_web_security.php');
verify53a(cgs_display_date('2026-12-14 12:00:00')==='14/12/2026 12:00:00','NZ date format preserves server clock');
verify53a(str_contains($page,'class="assisted-sheet"')&&str_contains($css,'.assisted-sheet{width:100%'),'Full-width sheet');
verify53a(str_contains($css,'.assisted-table-scroll{overflow-x:auto')&&str_contains($css,'text-align:right'),'Scrollable numeric table');
verify53a(str_contains($page,'class="assisted-totals"')&&str_contains($css,'margin:24px 0 24px auto'),'Right-aligned totals');
verify53a(str_contains($page,'class="assisted-addresses"')&&str_contains($css,'repeat(auto-fit'),'Responsive address layout');
verify53a(str_contains($page,"if(trim(\$s[\$key])==='')continue;")&&str_contains($page,"if(trim(\$s['customer_po'])!=='')")&&str_contains($page,"if(!empty(\$s['required_date']))"),'Optional details suppressed');
verify53a(str_contains($page,'Agreed available stock is held')&&str_contains($page,'payment are not available'),'Offer reservation and payment boundary displayed');
preg_match('/^RewriteRule !\^(.*)\$ - \[F,END\]$/m',$installer,$m);$pattern='~^'.$m[1].'$~D';
foreach(['','index.php','shop/','shop/index.php','shop/assisted.php','assets/shop/shop.css'] as $path)verify53a(preg_match($pattern,$path)===1,'Allow '.$path);
foreach(['app/bootstrap.php','shop/other.php','bin/migrate.php','config/local.php','database/migrations/059_assisted_sale_review_access.sql','assets/a.php','shop/assisted.php.bak'] as $path)verify53a(preg_match($pattern,$path)===0,'Deny '.$path);
verify53a(str_contains(file_get_contents($root.'/index.php'),'Release 0.5.13-D3C.5.3b'),'Release label');
echo "$n D3C.5.3a checks passed (source contracts and allowlist regex; no live browser/database).\n";
