<?php
// Snapshot comparison uses references, never worksheet positions.
function su_query(PDO $p,string $sql,array $args=[]): PDOStatement {$s=$p->prepare($sql);$s->execute($args);return $s;}
function su_current(PDO $p,int $supplier): int {return (int)su_query($p,"SELECT COALESCE(MAX(id),0) FROM cgs_supplier_imports WHERE supplier_id=? AND status='approved'",[$supplier])->fetchColumn();}
function su_groups(array $rows): array {$out=[];foreach($rows as $r){$k=mb_strtoupper(trim($r['supplier_ref']));if($k!=='')$out[$k][]=$r;}return $out;}
function su_valid(array $r): bool {return $r['issue']===''&&$r['price_status']==='numeric'&&$r['source_price']!==null&&(float)$r['source_price']>0&&trim($r['purchase_unit'])!=='';}
function su_compare(array $old,array $new): array {
 $a=su_groups($old);$b=su_groups($new);$out=[];
 foreach(array_unique(array_merge(array_keys($a),array_keys($b))) as $k){$x=$a[$k]??[];$y=$b[$k]??[];$o=count($x)===1?$x[0]:null;$n=count($y)===1?$y[0]:null;
 if(count($x)>1||count($y)>1)$state='Ambiguous reference';
 elseif(!$n)$state='Missing from new list';elseif(!$o)$state='New';
 elseif($o['purchase_unit']!==$n['purchase_unit'])$state='Unit changed';
 elseif(!su_valid($n)||!su_valid($o))$state='Price / data review';
 elseif((float)$n['source_price']>(float)$o['source_price'])$state='Price increase';
 elseif((float)$n['source_price']<(float)$o['source_price'])$state='Price decrease';
 elseif($o['description']!==$n['description']||$o['section_name']!==$n['section_name'])$state='Description / section changed';else $state='Unchanged';
 $out[$k]=['old'=>$o,'new'=>$n,'state'=>$state];}
 return $out;
}
function su_rows(PDO $p,int $id): array {return su_query($p,'SELECT * FROM cgs_supplier_import_rows WHERE import_id=? ORDER BY source_row',[$id])->fetchAll();}
function su_plan(PDO $p,array $i,int $previous): array {
 $changes=su_compare(su_rows($p,$previous),su_rows($p,(int)$i['id']));
 $variants=su_query($p,'SELECT v.*,pr.supplier_ref AS linked_ref,pr.purchase_unit AS linked_unit,pr.row_id AS linked_row,old.source_price AS linked_price,oi.currency AS linked_currency FROM cgs_supplier_promotions pr JOIN cgs_variants v ON v.id=pr.variant_id JOIN cgs_supplier_import_rows old ON old.id=pr.row_id JOIN cgs_supplier_imports oi ON oi.id=old.import_id WHERE pr.supplier_id=? ORDER BY v.id',[$i['supplier_id']])->fetchAll();
 $rate=su_query($p,'SELECT rate FROM cgs_exchange_rates WHERE currency=?',[$i['currency']])->fetchColumn();$plan=[];
 foreach($variants as $v){$k=mb_strtoupper(trim($v['linked_ref']));$c=$changes[$k]??null;$n=$c['new']??null;$o=$c['old']??null;$reason='';
 if(!$n||!$o||!su_valid($n)||!su_valid($o))$reason='Missing, ambiguous or unconfirmed supplier data';
 elseif($o['purchase_unit']!==$n['purchase_unit']||$v['linked_unit']!==$n['purchase_unit'])$reason='Purchasing unit changed';
 elseif((int)$v['supplier_id']!==(int)$i['supplier_id']||$v['supplier_ref']!==$v['linked_ref']||$v['source_currency']!==$i['currency']||$v['linked_currency']!==$i['currency'])$reason='CGS supplier or currency changed';
 elseif((float)$v['source_cost']!==(float)$v['linked_price'])$reason='CGS source cost manually changed';
 elseif(!$rate||(float)$rate<=0)$reason='Exchange rate missing';
 $newcost=$reason===''?round((float)$n['source_price']*(float)$rate+(float)$v['freight_nzd']+(float)$v['other_nzd'],2):null;
 if($newcost!==null&&$newcost>9999999999.99){$reason='Cost exceeds supported range';$newcost=null;}
 $plan[]=['variant'=>$v,'new'=>$n,'reason'=>$reason,'cost'=>$newcost];}
 return [$changes,$plan];
}
// Copy manual links and preferences only for unique references with unchanged units.
// Existing image files are reused; the new snapshot receives a distinct metadata record.
function su_carry_images(PDO $p,int $old,int $new,array $changes): int {
 $count=0;$imageMap=[];
 foreach($changes as $c){$a=$c['old'];$b=$c['new'];if(!$a||!$b||$a['purchase_unit']!==$b['purchase_unit'])continue;
 $links=su_query($p,"SELECT i.*,l.association,h.image_id AS hidden, pref.primary_image_id FROM cgs_supplier_row_images l JOIN cgs_supplier_images i ON i.id=l.image_id LEFT JOIN cgs_supplier_image_hidden h ON h.row_id=l.row_id AND h.image_id=l.image_id LEFT JOIN cgs_supplier_image_preferences pref ON pref.row_id=l.row_id WHERE l.row_id=? AND (l.association='manual' OR h.image_id IS NOT NULL OR pref.primary_image_id=i.id)",[$a['id']])->fetchAll();
 foreach($links as $im){$rid=(int)$b['id'];$oldImage=(int)$im['id'];
 $matching=su_query($p,"SELECT i.id FROM cgs_supplier_row_images l JOIN cgs_supplier_images i ON i.id=l.image_id WHERE l.row_id=? AND i.file_hash=? AND l.association<>'manual'",[$rid,$im['file_hash']])->fetchAll(PDO::FETCH_COLUMN);
 if($im['hidden']){foreach($matching as $iid)su_query($p,'INSERT IGNORE INTO cgs_supplier_image_hidden(row_id,image_id) VALUES (?,?)',[$rid,$iid]);continue;}
 // If the preferred/manual file is already linked, use it; otherwise carry the original file forward.
 if($matching&&$im['association']!=='manual')$iid=(int)$matching[0];else{
 if(!isset($imageMap[$oldImage])){su_query($p,'INSERT INTO cgs_supplier_images(import_id,file_hash,extension,anchor_cell,merge_range) VALUES (?,?,?,?,?)',[$new,$im['file_hash'],$im['extension'],'OLD'.$oldImage,'']);$imageMap[$oldImage]=(int)$p->lastInsertId();}
 $iid=$imageMap[$oldImage];su_query($p,"INSERT IGNORE INTO cgs_supplier_row_images(row_id,image_id,association) VALUES (?,?,'manual')",[$rid,$iid]);$count++;
 if($im['association']==='manual')foreach($matching as $mid)su_query($p,'INSERT IGNORE INTO cgs_supplier_image_hidden(row_id,image_id) VALUES (?,?)',[$rid,$mid]);}
 if((int)$im['primary_image_id']===$oldImage)su_query($p,'INSERT INTO cgs_supplier_image_preferences(row_id,primary_image_id) VALUES (?,?) ON DUPLICATE KEY UPDATE primary_image_id=VALUES(primary_image_id)',[$rid,$iid]);
 }}return $count;
}
function su_render(PDO $p,array $i): array {
 $old=su_current($p,(int)$i['supplier_id']);if(!$old||$i['status']!=='pending')return [$old,''];
 [$changes,$plan]=su_plan($p,$i,$old);$counts=array_count_values(array_column($changes,'state'));
 echo '<section class="panel"><h2>Compare with approved import #'.e($old).'</h2><p>Counts are unique nonblank references. Blank references remain in the exception report. Approval updates safe linked costs only; selling prices and CGS photographs are retained.</p><div class="grid">';foreach($counts as $k=>$v)echo '<div><strong>'.e($v).'</strong> '.e($k).'</div>';echo '</div><h3>CGS impact</h3><div class="scroll"><table><thead><tr><th>SKU</th><th>Current source cost</th><th>New source cost</th><th>Current landed</th><th>Proposed landed</th><th>Retail margin now / proposed</th><th>Trade margin now / proposed</th><th>Decision</th></tr></thead><tbody>';
 foreach($plan as $x){$v=$x['variant'];$n=$x['new'];$cost=$x['cost'];echo '<tr><td>'.e($v['sku']).'</td><td>'.e($v['source_cost']).'</td><td>'.e($n['source_price']??'—').'</td><td>'.cat_price($v['cost']).'</td><td>'.($cost===null?'—':cat_price($cost)).'</td><td>'.e(cat_margin($v['retail'],$v['cost']).' / '.($cost===null?'—':cat_margin($v['retail'],$cost))).'</td><td>'.e(cat_margin($v['trade']??$v['retail'],$v['cost']).' / '.($cost===null?'—':cat_margin($v['trade']??$v['retail'],$cost))).'</td><td>'.e($x['reason']?:'Update / retain link').'</td></tr>';}
 echo '</tbody></table></div>';su_bundle_impact($p,$plan);echo '<h3>Supplier changes</h3><div class="scroll"><table><thead><tr><th>Ref-No</th><th>Change</th><th>Old price / unit</th><th>New price / unit</th><th>Description</th></tr></thead><tbody>';
 foreach($changes as $k=>$x){if($x['state']==='Unchanged')continue;$a=$x['old'];$b=$x['new'];echo '<tr><td>'.e($k).'</td><td>'.e($x['state']).'</td><td>'.e(($a['source_price']??$a['price_status']??'—').' '.($a['purchase_unit']??'')).'</td><td>'.e(($b['source_price']??$b['price_status']??'—').' '.($b['purchase_unit']??'')).'</td><td>'.e($b['description']??$a['description']??'').'</td></tr>';}
 echo '</tbody></table></div><p>Images must be attached before a repeat approval. Manual image choices for unique references with unchanged units are carried forward; unmatched choices remain on historical snapshots.</p></section>';
 return [$old,su_token($changes,$plan)];
}
function su_token(array $changes,array $plan): string {return hash('sha256',serialize([$changes,$plan]));}
function su_review_token(PDO $p,array $i): string {$old=su_current($p,(int)$i['supplier_id']);if(!$old)return '';return su_token(...su_plan($p,$i,$old));}
function su_history(PDO $p,int $id): void {
 $rows=su_query($p,'SELECT h.*,v.sku FROM cgs_supplier_update_events h JOIN cgs_variants v ON v.id=h.variant_id WHERE h.import_id=? ORDER BY h.id',[$id])->fetchAll();if(!$rows)return;
 echo '<section class="panel"><h2>Recorded cost decisions</h2><div class="scroll"><table><thead><tr><th>SKU</th><th>Previous source</th><th>Supplier source</th><th>Previous landed</th><th>New landed</th><th>Decision</th></tr></thead><tbody>';
 foreach($rows as $r)echo '<tr><td>'.e($r['sku']).'</td><td>'.e($r['old_source']).'</td><td>'.e($r['new_source']??'—').'</td><td>'.e($r['old_landed']).'</td><td>'.e($r['new_landed']??'—').'</td><td>'.e($r['decision']).'</td></tr>';echo '</tbody></table></div></section>';
}

function su_bundle_impact(PDO $p,array $plan): void {
 $proposed=[];foreach($plan as $x)if($x['cost']!==null)$proposed[(int)$x['variant']['id']]=$x['cost'];
 if(!$proposed)return;
 $parts=su_query($p,'SELECT b.id,b.name,b.sku,b.retail,b.trade,x.variant_id,x.quantity,v.cost FROM cgs_bundles b JOIN cgs_bundle_parts x ON x.bundle_id=b.id JOIN cgs_variants v ON v.id=x.variant_id ORDER BY b.id')->fetchAll();
 $bundles=[];foreach($parts as $r){$id=(int)$r['id'];$vid=(int)$r['variant_id'];if(!isset($bundles[$id]))$bundles[$id]=['r'=>$r,'old'=>0,'new'=>0,'affected'=>false];$b=&$bundles[$id];$b['old']+=(int)$r['quantity']*(float)$r['cost'];$b['new']+=(int)$r['quantity']*($proposed[$vid]??(float)$r['cost']);if(isset($proposed[$vid])&&(float)$r['cost']!==$proposed[$vid])$b['affected']=true;unset($b);}
 echo '<h3>Bundle cost and margin impact</h3><div class="scroll"><table><thead><tr><th>Bundle</th><th>Old landed</th><th>Proposed landed</th><th>Retail margin now / proposed</th><th>Trade margin now / proposed</th></tr></thead><tbody>';
 foreach($bundles as $b){if(!$b['affected'])continue;$r=$b['r'];echo '<tr><td>'.e($r['sku'].' — '.$r['name']).'</td><td>'.cat_price($b['old']).'</td><td>'.cat_price($b['new']).'</td><td>'.e(cat_margin($r['retail'],$b['old']).' / '.cat_margin($r['retail'],$b['new'])).'</td><td>'.e(cat_margin($r['trade']??$r['retail'],$b['old']).' / '.cat_margin($r['trade']??$r['retail'],$b['new'])).'</td></tr>';}
 echo '</tbody></table></div>';
}
