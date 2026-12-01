<?php
function sim_url(int $row): string {return url('products').'&tab=supplier_images&row_id='.$row;}
function sim_row(int $row, bool $lock=false): array {
 $s=db()->prepare('SELECT r.*,i.status,i.supplier_id FROM cgs_supplier_import_rows r JOIN cgs_supplier_imports i ON i.id=r.import_id WHERE r.id=?'.($lock?' FOR UPDATE':''));$s->execute([$row]);return $s->fetch()?:[];
}
function sim_post(array $user): never {
 if(!allowed($user,['operations'])){http_response_code(403);exit('Operations permission required.');}
 $row=(int)($_POST['row_id']??0);$image=(int)($_POST['image_id']??0);$op=$_POST['op']??'';$p=db();
 try{$p->exec("SET TRANSACTION ISOLATION LEVEL READ COMMITTED");$p->beginTransaction();$r=sim_row($row);if(!$r)throw new RuntimeException('Row not found.');su_query($p,'SELECT id FROM cgs_suppliers WHERE id=? FOR UPDATE',[$r['supplier_id']])->fetchColumn();$r=sim_row($row,true);if(!$r||$r['status']!=='approved'||(int)$r['import_id']!==su_current($p,(int)$r['supplier_id']))throw new RuntimeException('Only approved supplier rows can be edited.');
 if($op==='restore'){
  $p->prepare('DELETE FROM cgs_supplier_image_hidden WHERE row_id=?')->execute([$row]);
  $p->prepare('DELETE FROM cgs_supplier_row_images WHERE row_id=? AND association=\'manual\'')->execute([$row]);
  $p->prepare('DELETE FROM cgs_supplier_image_preferences WHERE row_id=?')->execute([$row]);
 }else{
  $s=$p->prepare('SELECT id FROM cgs_supplier_images WHERE id=? AND import_id=?');$s->execute([$image,$r['import_id']]);if(!$s->fetchColumn())throw new RuntimeException('Image is not in this supplier snapshot.');
  $s=$p->prepare('SELECT association FROM cgs_supplier_row_images WHERE row_id=? AND image_id=?');$s->execute([$row,$image]);$association=$s->fetchColumn();
  if($op==='link'){
   if(!$association)$p->prepare("INSERT INTO cgs_supplier_row_images(row_id,image_id,association) VALUES (?,?,'manual')")->execute([$row,$image]);
   $p->prepare('DELETE FROM cgs_supplier_image_hidden WHERE row_id=? AND image_id=?')->execute([$row,$image]);
  }elseif($op==='remove'&&$association){
   $p->prepare('DELETE FROM cgs_supplier_image_preferences WHERE row_id=? AND primary_image_id=?')->execute([$row,$image]);
   if($association==='manual')$p->prepare('DELETE FROM cgs_supplier_row_images WHERE row_id=? AND image_id=?')->execute([$row,$image]);
   else $p->prepare('INSERT INTO cgs_supplier_image_hidden(row_id,image_id) VALUES (?,?) ON DUPLICATE KEY UPDATE image_id=VALUES(image_id)')->execute([$row,$image]);
  }elseif($op==='primary'&&$association){
   $s=$p->prepare('SELECT 1 FROM cgs_supplier_image_hidden WHERE row_id=? AND image_id=?');$s->execute([$row,$image]);if($s->fetchColumn())throw new RuntimeException('Link image before selecting it.');
   $p->prepare('INSERT INTO cgs_supplier_image_preferences(row_id,primary_image_id) VALUES (?,?) ON DUPLICATE KEY UPDATE primary_image_id=VALUES(primary_image_id)')->execute([$row,$image]);
  }else throw new RuntimeException('Invalid image action.');
 }
 audit((int)$user['id'],'supplier_image_'.$op,'Row '.$row.' image '.$image);$p->commit();$_SESSION['sim_message']='Image changes saved.';
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();error_log((string)$ex);$_SESSION['sim_message']='Image change not saved. Check the approved import and PHP error log.';}
 header('Location: '.sim_url($row),true,303);exit;
}
function sim_form(int $row,int $image,string $op,string $label): string {
 return '<form method="post" class="sim-action" action="'.e(sim_url($row)).'"><input type="hidden" name="csrf" value="'.e(csrf()).'"><input type="hidden" name="action" value="sim_change"><input type="hidden" name="row_id" value="'.$row.'"><input type="hidden" name="image_id" value="'.$image.'"><button name="op" value="'.e($op).'" class="secondary">'.e($label).'</button></form>';
}
function sim_thumb(array $im): string {$u=url('products').'&supplier_image='.(int)$im['id'];return '<a href="'.e($u).'" target="_blank" rel="noopener"><img class="supplier-thumb" loading="lazy" src="'.e($u.'&thumb=1').'" alt="Supplier image '.e($im['anchor_cell']).'"></a>';}
function sim_render(array $user): void {
 if(!allowed($user,['operations'])){echo '<p>Operations permission required.</p>';return;}
 $row=(int)($_GET['row_id']??0);$r=sim_row($row);if(!$r||$r['status']!=='approved'||(int)$r['import_id']!==su_current(db(),(int)$r['supplier_id'])){echo '<p>Select a row in an approved import.</p>';return;}
 $p=db();$import=(int)$r['import_id'];echo '<section class="panel"><a href="'.e(sc_link($import).'&q='.rawurlencode($r['supplier_ref'])).'">Back to supplier catalogue</a><h2>Manage images · '.e($r['supplier_ref']).'</h2><p>'.e($r['description']).' · worksheet row '.e($r['source_row']).'</p>';
 if(isset($_SESSION['sim_message'])){echo '<p class="notice">'.e($_SESSION['sim_message']).'</p>';unset($_SESSION['sim_message']);}
 $s=$p->prepare('SELECT i.*,l.association,h.image_id AS hidden,p.primary_image_id FROM cgs_supplier_row_images l JOIN cgs_supplier_images i ON i.id=l.image_id LEFT JOIN cgs_supplier_image_hidden h ON h.row_id=l.row_id AND h.image_id=l.image_id LEFT JOIN cgs_supplier_image_preferences p ON p.row_id=l.row_id WHERE l.row_id=? ORDER BY h.image_id IS NOT NULL, COALESCE(p.primary_image_id=i.id,0) DESC,i.id');$s->execute([$row]);$links=$s->fetchAll();echo '<h3>Current and hidden links</h3><div class="sim-grid">';foreach($links as $im){$id=(int)$im['id'];echo '<div class="sim-card">'.sim_thumb($im).'<p>'.e($im['association'].' · '.$im['anchor_cell']).($im['hidden']?' · Hidden':((int)$im['primary_image_id']===$id?' · Primary':'')).'</p>';if($im['hidden'])echo sim_form($row,$id,'link','Restore link');else echo sim_form($row,$id,'primary','Set primary').sim_form($row,$id,'remove','Remove link');echo '</div>';}echo '</div>';if(!$links)echo '<p>No images linked yet.</p>';echo '<p>Restore automatic associations removes all manual links, restores hidden automatic links and clears the primary selection.</p>'.sim_form($row,0,'restore','Restore automatic associations').'</section>';
 $q=trim(is_string($_GET['q']??null)?$_GET['q']:'');$q=substr($q,0,200);$only=($_GET['unassigned']??'')==='1';$where='i.import_id=?';$args=[$import];if($q!==''){$where.=' AND (i.anchor_cell LIKE ? OR EXISTS(SELECT 1 FROM cgs_supplier_row_images l JOIN cgs_supplier_import_rows r ON r.id=l.row_id WHERE l.image_id=i.id AND (r.supplier_ref LIKE ? OR r.description LIKE ?)))';array_push($args,'%'.$q.'%','%'.$q.'%','%'.$q.'%');}if($only)$where.=' AND NOT EXISTS(SELECT 1 FROM cgs_supplier_row_images l LEFT JOIN cgs_supplier_image_hidden h ON h.row_id=l.row_id AND h.image_id=l.image_id WHERE l.image_id=i.id AND h.image_id IS NULL)';
 $s=$p->prepare('SELECT COUNT(*) FROM cgs_supplier_images i WHERE '.$where);$s->execute($args);$total=(int)$s->fetchColumn();$pg=max(1,min(max(1,(int)ceil($total/48)),(int)($_GET['p']??1)));$offset=($pg-1)*48;
 $s=$p->prepare('SELECT i.*, (SELECT GROUP_CONCAT(DISTINCT r.supplier_ref ORDER BY r.supplier_ref SEPARATOR ", ") FROM cgs_supplier_row_images l JOIN cgs_supplier_import_rows r ON r.id=l.row_id WHERE l.image_id=i.id) AS refs FROM cgs_supplier_images i WHERE '.$where.' ORDER BY i.id LIMIT 48 OFFSET '.$offset);$s->execute($args);
 echo '<section class="panel"><h2>Supplier image library</h2><form method="get"><input type="hidden" name="page" value="products"><input type="hidden" name="tab" value="supplier_images"><input type="hidden" name="row_id" value="'.$row.'"><label>Search by Ref-No, description or image cell<input name="q" value="'.e($q).'"></label><label><input type="checkbox" name="unassigned" value="1"'.($only?' checked':'').'> Unassigned only</label><button>Search</button></form><p>'.$total.' image placements · page '.$pg.'</p><div class="sim-grid">';foreach($s as $im){echo '<div class="sim-card">'.sim_thumb($im).'<p>'.e($im['anchor_cell']).' · '.e($im['refs']??'Unassigned').'</p>'.sim_form($row,(int)$im['id'],'link','Link this image').'</div>';}echo '</div><p>';foreach([$pg-1=>'Previous',$pg+1=>'Next'] as $n=>$label)if($n>=1&&$n<=ceil($total/48))echo '<a href="'.e(sim_url($row).'&q='.rawurlencode($q).'&unassigned='.($only?'1':'0').'&p='.$n).'">'.$label.'</a> &nbsp;';echo '</p></section>';
}
