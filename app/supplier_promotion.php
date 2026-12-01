<?php
// Stage 2.2C: explicit selection, review and atomic promotion.
function sp_url(int $import=0,string $step='select'): string {return url('products').'&tab=supplier_promotion&import_id='.$import.'&step='.rawurlencode($step);}
function sp_query(PDO $p,string $sql,array $args=[]): PDOStatement {$s=$p->prepare($sql);$s->execute($args);return $s;}
function sp_sku(string $ref): string {
 $code=preg_replace('/[^A-Z0-9._-]+/','-',strtoupper(trim($ref)));
 if(!$code||strlen($code)>76)throw new InvalidArgumentException('Supplier reference needs a shorter or valid SKU.');
 return 'PAR-'.$code;
}
function sp_import(PDO $p,int $id): array {
 $r=sp_query($p,"SELECT i.*,s.name AS supplier FROM cgs_supplier_imports i JOIN cgs_suppliers s ON s.id=i.supplier_id WHERE i.id=? AND i.status='approved' AND i.id=(SELECT MAX(j.id) FROM cgs_supplier_imports j WHERE j.supplier_id=i.supplier_id AND j.status='approved')",[$id])->fetch();
 if(!$r)throw new InvalidArgumentException('Select an approved supplier import.');return $r;
}
function sp_rows(PDO $p,int $id,array $ids): array {
 if(!$ids||count($ids)>100)throw new InvalidArgumentException('Select between 1 and 100 rows.');
 $ids=array_values(array_unique($ids));$marks=implode(',',array_fill(0,count($ids),'?'));
 $r=sp_query($p,"SELECT * FROM cgs_supplier_import_rows WHERE import_id=? AND id IN ($marks) ORDER BY source_row",[$id,...$ids])->fetchAll();
 if(count($r)!==count($ids))throw new InvalidArgumentException('Some selected rows are no longer available.');return $r;
}
function sp_issue(PDO $p,array $i,array $r): string {
 if($r['issue']!=='')return $r['issue'];
 if(trim($r['supplier_ref'])===''||trim($r['purchase_unit'])==='')return 'Missing supplier reference or unit';
 if($r['price_status']!=='numeric'||$r['source_price']===null||(float)$r['source_price']<=0)return 'Requires confirmed positive supplier price';
 if((int)sp_query($p,'SELECT COUNT(*) FROM cgs_supplier_import_rows WHERE import_id=? AND supplier_ref=?',[$i['id'],$r['supplier_ref']])->fetchColumn()!==1)return 'Duplicate supplier reference';
 if(sp_query($p,'SELECT variant_id FROM cgs_supplier_promotions WHERE supplier_id=? AND supplier_ref=?',[$i['supplier_id'],$r['supplier_ref']])->fetchColumn()||sp_query($p,'SELECT id FROM cgs_variants WHERE supplier_id=? AND supplier_ref=?',[$i['supplier_id'],$r['supplier_ref']])->fetchColumn())return 'Already in CGS';
 try{$sku=sp_sku($r['supplier_ref']);}catch(InvalidArgumentException $e){return $e->getMessage();}
 if(sp_query($p,'SELECT id FROM cgs_variants WHERE sku=? UNION ALL SELECT id FROM cgs_bundles WHERE sku=?',[$sku,$sku])->fetchColumn())return 'Generated SKU already in use';
 return '';
}
function sp_images(PDO $p,int $row): array {return sp_query($p,'SELECT l.image_id FROM cgs_supplier_row_images l LEFT JOIN cgs_supplier_image_hidden h ON h.row_id=l.row_id AND h.image_id=l.image_id LEFT JOIN cgs_supplier_image_preferences p ON p.row_id=l.row_id WHERE l.row_id=? AND h.image_id IS NULL ORDER BY COALESCE(p.primary_image_id=l.image_id,0) DESC,l.image_id',[$row])->fetchAll(PDO::FETCH_COLUMN);}
function sp_money(mixed $v,string $name,bool $optional=false): mixed {
 $x=cat_value([$name,$optional?'moneyopt':'money'],$v);
 if($x!==null&&(float)$x>999999999.99)throw new InvalidArgumentException('Amount too large: '.$name);return $x;
}
function sp_post(array $u): never {
 if(!allowed($u,['operations'])){http_response_code(403);exit('Operations permission required.');}
 $p=db();$id=(int)($_POST['import_id']??0);$step='select';
 try{
 $i=sp_import($p,$id);
 if($_POST['action']==='sp_select'){
 $raw=$_POST['rows']??[];if(!is_array($raw)||count($raw)>100)throw new InvalidArgumentException('Select up to 100 rows.');
 $ids=[];foreach($raw as $v){if(!is_string($v)||!ctype_digit($v)||!(int)$v)throw new InvalidArgumentException('Invalid selection.');$ids[]=(int)$v;}
 $rows=sp_rows($p,$id,$ids);foreach($rows as $r)if($issue=sp_issue($p,$i,$r))throw new InvalidArgumentException($r['supplier_ref'].': '.$issue);
 $_SESSION['sp_selection']=['import'=>$id,'ids'=>$ids];$step='review';
 }else{
 $step='review';$selection=$_SESSION['sp_selection']??[];if(($selection['import']??0)!==$id)throw new InvalidArgumentException('Selection expired. Select items again.');
 if(($_POST['ack']??'')!=='1')throw new InvalidArgumentException('Confirm purchasing units and prices.');
 $p->exec("SET TRANSACTION ISOLATION LEVEL READ COMMITTED");$p->beginTransaction();sp_query($p,'SELECT id FROM cgs_suppliers WHERE id=? FOR UPDATE',[$i['supplier_id']])->fetchColumn();$p->query("SELECT id FROM cgs_exchange_rates WHERE currency='NZD' FOR UPDATE")->fetchColumn();
 $i=sp_import($p,$id);$rows=sp_rows($p,$id,$selection['ids']);
 $rate=sp_query($p,'SELECT rate FROM cgs_exchange_rates WHERE currency=?',[$i['currency']])->fetchColumn();if(!$rate||(float)$rate<=0)throw new InvalidArgumentException('Configure the '.$i['currency'].' exchange rate first.');
 $mode=$_POST['mode']??'';$product=(int)($_POST['product_id']??0);
 if($mode==='new'){
 $cat=(int)($_POST['category_id']??0);if(!sp_query($p,'SELECT id FROM cgs_categories WHERE id=? AND active=1',[$cat])->fetchColumn())throw new InvalidArgumentException('Choose an active category.');
 $name=cat_value(['Product name','text',150],$_POST['product_name']??'');$desc=cat_value(['Product description','memo'],$_POST['description']??'');
 sp_query($p,"INSERT INTO cgs_products(category_id,name,description,status) VALUES (?,?,?,'draft')",[$cat,$name,$desc]);$product=(int)$p->lastInsertId();
 }elseif($mode==='existing'){
 if(!sp_query($p,"SELECT id FROM cgs_products WHERE id=? AND status<>'discontinued' FOR UPDATE",[$product])->fetchColumn())throw new InvalidArgumentException('Choose an existing non-discontinued product.');
 }else throw new InvalidArgumentException('Choose new or existing product.');
 $bulkRetail=sp_money($_POST['bulk_retail']??'','Bulk retail',true);$bulkTrade=sp_money($_POST['bulk_trade']??'','Bulk trade',true);
 $bulkFreight=sp_money($_POST['bulk_freight']??'0','Bulk freight');$bulkOther=sp_money($_POST['bulk_other']??'0','Bulk other');
 foreach($rows as $r){
 if($issue=sp_issue($p,$i,$r))throw new InvalidArgumentException($r['supplier_ref'].': '.$issue);
 $rid=(int)$r['id'];$input=$_POST['item'][$rid]??[];if(!is_array($input))throw new InvalidArgumentException('Invalid variant input.');
 $sku=sp_sku($r['supplier_ref']);$name=cat_value(['Variant name','text',150],$input['name']??'');
 $retail=sp_money($input['retail']??'','Retail',true)??$bulkRetail;
 $trade=sp_money($input['trade']??'','Trade',true)??$bulkTrade;
 $freight=sp_money($input['freight']??'','Freight',true)??$bulkFreight;
 $other=sp_money($input['other']??'','Other costs',true)??$bulkOther;
 if($retail===null||(float)$retail<=0)throw new InvalidArgumentException('Enter positive retail price for '.$r['supplier_ref']);
 if($trade!==null&&(float)$trade<=0)throw new InvalidArgumentException('Trade price must be positive or blank.');
 // Compute using MySQL decimal arithmetic, matching the existing costing model.
 sp_query($p,'INSERT INTO cgs_variants(product_id,sku,name,supplier_id,supplier_ref,source_currency,source_cost,freight_nzd,other_nzd,cost,retail,trade,active) VALUES (?,?,?,?,?,?,?,?,?,ROUND(CAST(? AS DECIMAL(16,4))*CAST(? AS DECIMAL(12,6))+CAST(? AS DECIMAL(12,2))+CAST(? AS DECIMAL(12,2)),2),?,?,0)',[$product,$sku,$name,$i['supplier_id'],$r['supplier_ref'],$i['currency'],$r['source_price'],$freight,$other,$r['source_price'],$rate,$freight,$other,$retail,$trade]);
 $vid=(int)$p->lastInsertId();
 sp_query($p,'UPDATE cgs_variants SET variant_options=? WHERE id=?',[vo_parse($input['options']??vo_text(vo_suggest($name))),$vid]);
 sp_query($p,'INSERT INTO cgs_supplier_promotions(variant_id,supplier_id,supplier_ref,row_id,purchase_unit,promoted_by) VALUES (?,?,?,?,?,?)',[$vid,$i['supplier_id'],$r['supplier_ref'],$rid,$r['purchase_unit'],$u['id']]);
 if(($_POST['photos']??'')==='1')foreach(sp_images($p,$rid) as $order=>$image)sp_query($p,'INSERT INTO cgs_variant_supplier_images(variant_id,image_id,display_order) VALUES (?,?,?)',[$vid,$image,$order]);
 }
 audit((int)$u['id'],'supplier_products_promoted','Import '.$id.'; product '.$product.'; variants '.count($rows));$p->commit();unset($_SESSION['sp_selection']);
 $_SESSION['cat_notice']='Created '.count($rows).' inactive variants. Review them before activating. Product #'.$product.'.';header('Location: '.cat_link('variants'),true,303);exit;
 }
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!$ex instanceof InvalidArgumentException)error_log((string)$ex);$_SESSION['sp_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Promotion failed; no products were saved. Check PHP error log.';}
 header('Location: '.sp_url($id,$step),true,303);exit;
}
function sp_render(array $u): void {
 $p=db();$id=(int)($_GET['import_id']??0);$write=allowed($u,['operations']);
 echo '<section class="panel"><h2>Select supplier products</h2><p>Create inactive CGS variants from approved supplier catalogue rows. Prices apply to the entire supplier purchasing unit; packs and sets are not split.</p><a href="'.e(sc_link($id)).'">Back to supplier catalogue</a></section>';
 if(isset($_SESSION['sp_error'])){echo '<p class="error">'.e($_SESSION['sp_error']).'</p>';unset($_SESSION['sp_error']);}
 if(!$write){echo '<p>Operations permission is required to promote products.</p>';return;}
 try{$i=sp_import($p,$id);}catch(InvalidArgumentException $ex){echo '<p class="error">'.e($ex->getMessage()).'</p>';return;}
 if(($_GET['step']??'')==='review'){
 $sel=$_SESSION['sp_selection']??[];if(($sel['import']??0)!==$id){echo '<p>Selection expired. <a href="'.e(sp_url($id)).'">Select again</a>.</p>';return;}
 $rows=sp_rows($p,$id,$sel['ids']);$rate=sp_query($p,'SELECT rate FROM cgs_exchange_rates WHERE currency=?',[$i['currency']])->fetchColumn();
 if(!$rate){echo '<p class="error">Configure the '.e($i['currency']).' exchange rate before promotion. <a href="'.e(cat_link('rates')).'">Exchange rates</a></p>';return;}
 echo '<section class="panel"><h2>Review '.count($rows).' selected variants</h2><p>Rate: '.e($rate).' NZD per '.e($i['currency']).'. All selling prices and allowances are NZD excluding GST. Leave row prices blank to use the bulk values; blank trade at both levels uses retail.</p><form method="post" action="'.e(sp_url($id,'review')).'" id="sp-review" data-rate="'.e($rate).'"><input type="hidden" name="csrf" value="'.e(csrf()).'"><input type="hidden" name="import_id" value="'.$id.'"><input type="hidden" name="action" value="sp_commit"><div class="cat-fields"><label>Product destination<select name="mode" id="sp-mode"><option value="new">Create new draft product</option><option value="existing">Add to existing product</option></select></label><label>Existing product<select name="product_id"><option value="">Select</option>';
 foreach($p->query("SELECT id,name,status FROM cgs_products WHERE status<>'discontinued' ORDER BY name") as $r)echo '<option value="'.e($r['id']).'">'.e($r['name'].' ('.$r['status'].')').'</option>';
 echo '</select></label><label>Category for new product<select name="category_id"><option value="">Select</option>';foreach($p->query('SELECT id,name FROM cgs_categories WHERE active=1 ORDER BY name') as $r)echo '<option value="'.e($r['id']).'">'.e($r['name']).'</option>';
 echo '</select></label><label>New product name<input name="product_name" maxlength="150"></label><label>New product description<textarea name="description" rows="3"></textarea></label></div><h3>Bulk values (per purchasing unit)</h3><div class="cat-fields">';
 foreach(['retail'=>'Retail','trade'=>'Trade','freight'=>'Freight','other'=>'Other landed costs'] as $k=>$label)echo '<label>'.e($label).' NZD<input type="number" step="0.01" min="0" name="bulk_'.$k.'" value="'.(in_array($k,['freight','other'])?'0':'').'"></label>';
 echo '</div><div class="scroll"><table class="sp-table"><thead><tr><th>Photo / reference</th><th>Variant name</th><th>Unit / source cost</th><th>Freight</th><th>Other</th><th>Retail</th><th>Trade</th><th>Landed NZD</th><th>Retail / trade margin</th></tr></thead><tbody>';
 foreach($rows as $r){$rid=(int)$r['id'];$name=$r['description'];if(strlen($name)>150){$name=substr($name,0,150);while(!preg_match('//u',$name))$name=substr($name,0,-1);}echo '<tr data-source="'.e($r['source_price']).'"><td>'.si_links($rid).'<strong>'.e($r['supplier_ref']).'</strong><br><small>'.e(sp_sku($r['supplier_ref'])).'</small></td><td><input required maxlength="150" name="item['.$rid.'][name]" value="'.e($name).'"><label>Variant options<textarea name="item['.$rid.'][options]" rows="2" maxlength="2000" placeholder="Option=Value">'.e(vo_text(vo_suggest($name))).'</textarea></label></td><td>'.e($r['purchase_unit']).'<br>'.e($i['currency'].' '.$r['source_price']).'</td>';
 foreach(['freight','other','retail','trade'] as $k)echo '<td><input type="number" min="0" step="0.01" data-field="'.$k.'" name="item['.$rid.']['.$k.']" placeholder="Bulk"></td>';
 echo '<td data-landed>—</td><td data-margin>—</td></tr>';}
 echo '</tbody></table></div><label><input type="checkbox" name="photos" value="1" checked> Carry across currently visible supplier photographs, including manual links</label><label><input type="checkbox" name="ack" value="1" required> I confirm the purchasing units and selling prices. All new variants will be inactive.</label><button>Create CGS variants</button> <a href="'.e(sp_url($id)).'">Cancel / select again</a></form></section>';return;
 }
 $q=is_string($_GET['q']??null)?substr(trim($_GET['q']),0,200):'';$filter=$_GET['filter']??'all';
 $where='r.import_id=?';$args=[$id];if($q!==''){$where.=' AND (r.supplier_ref LIKE ? OR r.description LIKE ? OR r.section_name LIKE ?)';array_push($args,'%'.$q.'%','%'.$q.'%','%'.$q.'%');}
 $promoted='EXISTS(SELECT 1 FROM cgs_variants v WHERE v.supplier_id=? AND v.supplier_ref=r.supplier_ref) OR EXISTS(SELECT 1 FROM cgs_supplier_promotions m WHERE m.supplier_id=? AND m.supplier_ref=r.supplier_ref)';
 if(in_array($filter,['promoted','not_promoted'],true)){$where.=' AND '.($filter==='not_promoted'?'NOT ':'').'('.$promoted.')';array_push($args,$i['supplier_id'],$i['supplier_id']);}
 $total=(int)sp_query($p,'SELECT COUNT(*) FROM cgs_supplier_import_rows r WHERE '.$where,$args)->fetchColumn();$pg=max(1,min(max(1,(int)ceil($total/100)),(int)($_GET['p']??1)));$offset=($pg-1)*100;
 $rows=sp_query($p,'SELECT r.* FROM cgs_supplier_import_rows r WHERE '.$where.' ORDER BY r.source_row LIMIT 100 OFFSET '.$offset,$args)->fetchAll();
 echo '<section class="panel"><form method="get"><input type="hidden" name="page" value="products"><input type="hidden" name="tab" value="supplier_promotion"><input type="hidden" name="import_id" value="'.$id.'"><label>Search reference, description or section<input name="q" value="'.e($q).'"></label><label>Show<select name="filter">';foreach(['all'=>'All rows','promoted'=>'Already in CGS','not_promoted'=>'Not yet in CGS'] as $k=>$v)echo '<option value="'.$k.'"'.($filter===$k?' selected':'').'>'.e($v).'</option>';echo '</select></label><button>Search</button></form><p>'.$total.' matching rows · page '.$pg.'. Select up to 100 rows on this page; search first to group related variants.</p><form method="post" action="'.e(sp_url($id)).'"><input type="hidden" name="csrf" value="'.e(csrf()).'"><input type="hidden" name="action" value="sp_select"><input type="hidden" name="import_id" value="'.$id.'"><button type="button" class="secondary" id="sp-all">Select all eligible rows on page</button> <button>Review selected products</button><div class="scroll"><table><thead><tr><th>Select</th><th>Photo</th><th>Reference</th><th>Description</th><th>Unit</th><th>Source price</th><th>Eligibility</th></tr></thead><tbody>';
 foreach($rows as $r){$issue=sp_issue($p,$i,$r);echo '<tr><td>'.($issue?'—':'<input type="checkbox" class="sp-pick" name="rows[]" value="'.e($r['id']).'" aria-label="Select '.e($r['supplier_ref']).'">').'</td><td>'.si_links((int)$r['id']).'</td><td>'.e($r['supplier_ref']).'</td><td>'.e($r['description']).'</td><td>'.e($r['purchase_unit']).'</td><td>'.e($i['currency'].' '.($r['source_price']??$r['price_status'])).'</td><td>'.e($issue?:'Eligible').'</td></tr>';}
 echo '</tbody></table></div><button>Review selected products</button></form><p>';foreach([$pg-1=>'Previous',$pg+1=>'Next'] as $n=>$label)if($n>=1&&$n<=ceil($total/100))echo '<a href="'.e(sp_url($id).'&filter='.rawurlencode(is_string($filter)?$filter:'all').'&q='.rawurlencode($q).'&p='.$n).'">'.$label.'</a> ';echo '</p></section>';
}
