<?php
require __DIR__.'/../app/catalogue.php';
$n=0;
function check_sku($ok){global $n;if(!$ok)throw new RuntimeException('Failed check '.($n+1));$n++;}
$r=['active'=>1,'retail'=>95];$p=['status'=>'active','category_active'=>1];
check_sku(cat_sku_visibility($r,$p)[0]==='live');
check_sku(cat_sku_visibility(['active'=>0]+$r,$p)[0]==='off');
check_sku(cat_sku_visibility($r,['status'=>'draft']+$p)[0]==='off');
check_sku(cat_sku_visibility($r,['category_active'=>0]+$p)[0]==='off');
check_sku(cat_sku_visibility([],null)[0]==='pending');
check_sku(str_contains(cat_sku_visibility(['retail'=>0]+$r,$p)[1],'enquiry'));
$groups=['sku','name','product_id','active','retail','trade','supplier_id','supplier_ref','source_currency','source_cost','freight_nzd','other_nzd','weight_kg','dimensions'];$keys=array_keys(catalogue_defs()['variants'][2]);sort($groups);sort($keys);check_sku($groups===$keys);
echo "$n SKU checks passed (no database).\n";
