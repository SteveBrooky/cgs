<?php
require_once __DIR__.'/display_date.php';
require_once __DIR__.'/supplier_updates.php';
function sc_link(int $id=0): string {return url('products').'&tab=supplier_catalogue'.($id?'&import_id='.$id:'');}
function sc_review(array $user): never {
 if(!allowed($user,['operations'])){http_response_code(403);exit('Operations permission required.');}
 $id=filter_var($_POST['import_id']??null,FILTER_VALIDATE_INT);$decision=$_POST['decision']??'';
 if(!$id||!in_array($decision,['approved','rejected'],true)||($_POST['ack']??'')!=='1'){http_response_code(400);exit('Invalid review or confirmation missing.');}
 $p=db();try{$p->exec("SET TRANSACTION ISOLATION LEVEL READ COMMITTED");$p->beginTransaction();
 $s=$p->prepare('SELECT supplier_id FROM cgs_supplier_imports WHERE id=?');$s->execute([$id]);$supplier=$s->fetchColumn();if(!$supplier)throw new RuntimeException('Import not found.');
 $s=$p->prepare('SELECT id FROM cgs_suppliers WHERE id=? FOR UPDATE');$s->execute([$supplier]);$s->fetchColumn();
 $s=$p->prepare('SELECT status FROM cgs_supplier_imports WHERE id=? FOR UPDATE');$s->execute([$id]);if($s->fetchColumn()!=='pending')throw new RuntimeException('Import has already been reviewed.');
 $old=su_current($p,(int)$supplier);
 if($decision==='approved'){
  if($old>=$id)throw new RuntimeException('Cannot approve an older snapshot.');
  if((int)($_POST['baseline']??0)!==$old)throw new RuntimeException('Baseline changed; review again.');
  if($old){
   if(!su_query($p,'SELECT COUNT(*) FROM cgs_supplier_images WHERE import_id=?',[$id])->fetchColumn())throw new RuntimeException('Attach photographs to the new snapshot before approval.');
   $p->query("SELECT id FROM cgs_exchange_rates WHERE currency='NZD' FOR UPDATE")->fetchColumn();
   // Lock variants against catalogue edits before recomputing the plan.
   su_query($p,'SELECT id FROM cgs_variants WHERE supplier_id=? FOR UPDATE',[$supplier])->fetchAll();
   $i=su_query($p,'SELECT * FROM cgs_supplier_imports WHERE id=?',[$id])->fetch();
   [$changes,$plan]=su_plan($p,$i,$old);
   if(!hash_equals(su_token($changes,$plan), (string)($_POST['plan_token']??'')))throw new RuntimeException('Costs or comparison changed; review again.');
   su_carry_images($p,$old,(int)$id,$changes);
   foreach($plan as $x){$v=$x['variant'];$n=$x['new'];$reason=$x['reason'];
    if($reason===''){
     su_query($p,'UPDATE cgs_variants SET source_cost=?,cost=? WHERE id=?',[$n['source_price'],$x['cost'],$v['id']]);
     su_query($p,'UPDATE cgs_supplier_promotions SET row_id=? WHERE variant_id=?',[$n['id'],$v['id']]);
    }
    su_query($p,'INSERT INTO cgs_supplier_update_events(import_id,variant_id,old_source,new_source,old_landed,new_landed,decision) VALUES (?,?,?,?,?,?,?)',[$id,$v['id'],$v['source_cost'],$n['source_price']??null,$v['cost'],$x['cost'],$reason?:'Applied']);
   }
  }
 }
 $p->prepare('UPDATE cgs_supplier_imports SET status=?,reviewed_at=NOW(),reviewed_by=? WHERE id=?')->execute([$decision,$user['id'],$id]);audit((int)$user['id'],'supplier_import_'.$decision,'Import '.$id);$p->commit();$_SESSION['sc_message']='Import '.$decision.'. Selling prices, CGS photographs and product statuses preserved.';
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();error_log((string)$ex);$_SESSION['sc_message']='Review not applied. '.($ex instanceof RuntimeException && !$ex instanceof PDOException?$ex->getMessage():'Check PHP error log.');}
 header('Location: '.sc_link($id),true,303);exit;
}
function sc_render(array $user): void {
 $p=db();$write=allowed($user,['operations']);
 echo '<section class="panel"><h2>Supplier catalogue</h2><p>Independent PARSETT price lists. Stage 2.2D: compare full snapshots, review exceptions and update linked purchase costs. Selling prices are preserved.</p><a href="'.e(cat_link('products')).'">Return to products</a></section>';
 if(isset($_SESSION['sc_message'])){echo '<p class="notice">'.e($_SESSION['sc_message']).'</p>';unset($_SESSION['sc_message']);}
 $imports=$p->query('SELECT i.*,s.name AS supplier FROM cgs_supplier_imports i JOIN cgs_suppliers s ON s.id=i.supplier_id ORDER BY i.id DESC')->fetchAll();
 echo '<section class="panel"><h2>Import history</h2><div class="scroll"><table><thead><tr><th>Import</th><th>Supplier / file</th><th>Created</th><th>Status</th></tr></thead><tbody>';
 foreach($imports as $i)echo '<tr><td><a href="'.e(sc_link((int)$i['id'])).'">#'.e($i['id']).'</a></td><td>'.e($i['supplier'].' / '.$i['filename']).'</td><td>'.e(cgs_display_date($i['created_at'])).'</td><td>'.e($i['status']).((int)$i['id']===su_current($p,(int)$i['supplier_id'])?' · Current':'').'</td></tr>';
 echo '</tbody></table></div>';if(!$imports)echo '<p>No imports yet. Stage a workbook using the Terminal command in the installation guide.</p>';echo '</section>';
 $id=filter_var($_GET['import_id']??0,FILTER_VALIDATE_INT);if(!$id)return;
 $s=$p->prepare('SELECT * FROM cgs_supplier_imports WHERE id=?');$s->execute([$id]);$i=$s->fetch();if(!$i){echo '<p>Import not found.</p>';return;}
 $s=$p->prepare("SELECT COUNT(*) AS total,SUM(price_status='numeric') AS priced,SUM(price_status='quote') AS quoted,SUM(price_status IN ('missing','invalid')) AS unpriced,SUM(issue<>'') AS exceptions FROM cgs_supplier_import_rows WHERE import_id=?");$s->execute([$id]);$stats=$s->fetch();
 echo '<section class="panel"><h2>Import #'.e($id).' — '.e($i['status']).'</h2><p>'.e($i['filename']).' · '.e($i['currency']).' per supplier purchasing unit</p><div class="grid">';foreach($stats as $k=>$v)echo '<div><strong>'.e($v??0).'</strong> '.e(ucfirst($k)).'</div>';echo '</div><p>Rows with exceptions remain visible but must not be used for automatic costing. Quote and missing prices are not zero.</p></section>';
 if($write&&$i['status']==='approved'&&$id===su_current($p,(int)$i['supplier_id']))echo '<section class="panel"><a href="'.e(sp_url((int)$id)).'">Select and promote products to CGS</a></section>';
 [$baseline,$planToken]=su_render($p,$i); $isCurrent=$id===su_current($p,(int)$i['supplier_id']); su_history($p,(int)$id);
 $filter=$_GET['filter']??'all';$q=trim(is_string($_GET['q']??null)?$_GET['q']:'');if(strlen($q)>200)$q=substr($q,0,200);
 $where='import_id=?';$params=[$id];if($filter==='exceptions')$where.=" AND issue<>''";elseif($filter==='quote')$where.=" AND price_status='quote'";
 if(in_array($filter,['with_images','without_images','manual_images'],true)){ $exists="EXISTS(SELECT 1 FROM cgs_supplier_row_images l LEFT JOIN cgs_supplier_image_hidden h ON h.row_id=l.row_id AND h.image_id=l.image_id WHERE l.row_id=cgs_supplier_import_rows.id AND h.image_id IS NULL".($filter==='manual_images'?" AND l.association='manual'":'').')';$where.=' AND '.($filter==='without_images'?'NOT ':'').$exists;}
 if($q!==''){$where.=' AND (supplier_ref LIKE ? OR description LIKE ? OR section_name LIKE ?)';array_push($params,'%'.$q.'%','%'.$q.'%','%'.$q.'%');}
 $s=$p->prepare('SELECT COUNT(*) FROM cgs_supplier_import_rows WHERE '.$where);$s->execute($params);$total=(int)$s->fetchColumn();$pg=max(1,min((int)ceil($total/100), (int)($_GET['p']??1)));$offset=($pg-1)*100;
 $s=$p->prepare('SELECT * FROM cgs_supplier_import_rows WHERE '.$where.' ORDER BY source_row LIMIT 100 OFFSET '.$offset);$s->execute($params);
 echo '<section class="panel"><form method="get"><input type="hidden" name="page" value="products"><input type="hidden" name="tab" value="supplier_catalogue"><input type="hidden" name="import_id" value="'.e($id).'"><label>Search reference, description or section<input name="q" value="'.e($q).'"></label><label>Show<select name="filter">';foreach(['all'=>'All rows','exceptions'=>'Exceptions','quote'=>'Quotation required','with_images'=>'With images','without_images'=>'Without images','manual_images'=>'Manual image links'] as $k=>$v)echo '<option value="'.$k.'"'.($filter===$k?' selected':'').'>'.e($v).'</option>';echo '</select></label><button>Search</button></form><p>'.e($total).' matching rows · page '.e($pg).'</p><div class="scroll"><table><thead><tr><th>Photo</th><th>Row / section</th><th>Reference</th><th>Description</th><th>Unit</th><th>USD price / source cell</th><th>Review issue</th></tr></thead><tbody>';
 foreach($s as $r){echo '<tr><td>'.si_links((int)$r['id']).($write&&$i['status']==='approved'&&$isCurrent?'<p><a href="'.e(sim_url((int)$r['id'])).'">Manage images</a></p>':'').'</td><td>'.e($r['source_row'].' / '.$r['page_label'].' '.$r['section_name']).'</td><td>'.e($r['supplier_ref']).'</td><td>'.e($r['description']).'</td><td>'.e($r['purchase_unit']).'</td><td>'.e($r['source_price']??$r['price_status']).' ('.e($r['price_cell']).')</td><td>'.e($r['issue']).'</td></tr>';}
 echo '</tbody></table></div><p>';foreach([$pg-1=>'Previous',$pg+1=>'Next'] as $n=>$label)if($n>=1&&$n<=ceil($total/100))echo '<a href="'.e(sc_link($id).'&filter='.rawurlencode(is_string($filter)?$filter:'all').'&q='.rawurlencode($q).'&p='.$n).'">'.$label.'</a> &nbsp;';echo '</p></section>';
 si_unassigned((int)$id);
 if($write&&$i['status']==='pending')echo '<section class="panel"><h2>Review decision</h2><p>Approve the supplier snapshot only, including flagged rows for later resolution. This does not approve the exceptions for costing or activate any products. For subsequent snapshots, approved safe linked costs are updated; exceptions remain unchanged.</p><form method="post" action="'.e(sc_link($id)).'"><input type="hidden" name="csrf" value="'.e(csrf()).'"><input type="hidden" name="action" value="sc_review"><input type="hidden" name="import_id" value="'.e($id).'"><input type="hidden" name="baseline" value="'.e($baseline).'"><input type="hidden" name="plan_token" value="'.e($planToken).'"><label><input type="checkbox" name="ack" value="1" required> I have reviewed the snapshot and exceptions.</label><button name="decision" value="approved">Approve supplier snapshot</button> <button class="secondary" name="decision" value="rejected">Reject snapshot</button></form></section>';
}
