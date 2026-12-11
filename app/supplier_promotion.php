<?php
// Stage 5: select, configure, review and atomic promotion.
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
function sp_bulk_amount(array $input,string $key):mixed {
 $raw=$input['bulk_'.$key]??'';
 if($raw===''&&in_array($key,['freight','other'],true))$raw='0';
 return sp_money($raw,'Bulk '.$key,in_array($key,['retail','trade'],true));
}
// Retain only editable fields, scoped to the current user and selection.
function sp_draft_capture(array $post,array $selection,int $user): array {
 $values=[];
 foreach(['mode','product_id','category_id','product_name','description','bulk_retail','bulk_trade','bulk_freight','bulk_other'] as $key){if(is_string($post[$key]??null))$values[$key]=$post[$key];}
 foreach(['photos','ack'] as $key)$values[$key]=($post[$key]??'')==='1'?'1':'0';
 foreach($selection['ids'] as $rid)foreach(['name','description','options','freight','other','retail','trade'] as $key){$v=$post['item'][$rid][$key]??null;if(is_string($v))$values['item'][$rid][$key]=$v;}
 return ['user'=>$user,'selection'=>$selection,'values'=>$values];
}
function sp_draft_values(array $draft,array $selection,int $user): array {
 return ($draft['user']??null)===$user && ($draft['selection']??null)===$selection ? $draft['values'] : [];
}
function sp_ids(mixed $raw): array {
 if(!is_array($raw)||count($raw)>100)throw new InvalidArgumentException('Select up to 100 rows.');
 $ids=[];foreach($raw as $v){if(!is_string($v)||!ctype_digit($v)||!(int)$v)throw new InvalidArgumentException('Invalid selection.');$ids[]=(int)$v;}
 return array_values(array_unique($ids));
}
function sp_merge_ids(array $old,array $visible,array $picked): array {
 if(array_diff($picked,$visible))throw new InvalidArgumentException('Invalid page selection.');
 $ids=array_values(array_unique(array_merge(array_diff($old,$visible),$picked)));sort($ids);
 if(count($ids)>100)throw new InvalidArgumentException('Select up to 100 rows in total.');return $ids;
}
function sp_name(string $name): string { $name=substr($name,0,150);while(!preg_match('//u',$name))$name=substr($name,0,-1);return $name; }
function sp_current(int $id,int $uid): array {
 $s=$_SESSION['sp_selection']??[];return ($s['import']??0)===$id&&($s['user']??0)===$uid?$s:['import'=>$id,'user'=>$uid,'ids'=>[]];
}
function sp_plan(PDO $p,array $i,array $rows,array $input): array {
 $rate=sp_query($p,'SELECT rate FROM cgs_exchange_rates WHERE currency=?',[$i['currency']])->fetchColumn();if(!$rate||(float)$rate<=0)throw new InvalidArgumentException('Configure the '.$i['currency'].' exchange rate first.');
 $mode=$input['mode']??'';$product=0;$cat=0;$name='';$desc='';
 if(in_array($mode,['new','individual'],true)){
  $cat=(int)($input['category_id']??0);if(!sp_query($p,'SELECT id FROM cgs_categories WHERE id=? AND active=1',[$cat])->fetchColumn())throw new InvalidArgumentException('Choose an active category.');
  if($mode==='new'){$name=cat_value(['Product name','text',150],$input['product_name']??'');$desc=cat_value(['Product description','memo'],$input['description']??'');}
 }elseif($mode==='existing'){
  $product=(int)($input['product_id']??0);$name=sp_query($p,"SELECT name FROM cgs_products WHERE id=? AND status<>'discontinued'",[$product])->fetchColumn();if($name===false)throw new InvalidArgumentException('Choose an existing non-discontinued product.');
 }else throw new InvalidArgumentException('Choose a product destination.');
 $bulk=[];foreach(['retail','trade','freight','other'] as $k)$bulk[$k]=sp_bulk_amount($input,$k);
 $items=[];foreach($rows as $r){
  if($issue=sp_issue($p,$i,$r))throw new InvalidArgumentException($r['supplier_ref'].': '.$issue);
  $rid=(int)$r['id'];$v=$input['item'][$rid]??[];$n=cat_value(['Variant name','text',150],$v['name']??'');$amount=[];
  foreach($bulk as $k=>$b)$amount[$k]=sp_money($v[$k]??'',$k,true)??$b;
  if($amount['retail']===null||(float)$amount['retail']<=0)throw new InvalidArgumentException('Enter positive retail price for '.$r['supplier_ref']);
  if($amount['trade']!==null&&(float)$amount['trade']<=0)throw new InvalidArgumentException('Trade price must be positive or blank.');
  $cost=sp_query($p,'SELECT ROUND(CAST(? AS DECIMAL(16,4))*CAST(? AS DECIMAL(12,6))+CAST(? AS DECIMAL(12,2))+CAST(? AS DECIMAL(12,2)),2)',[$r['source_price'],$rate,$amount['freight'],$amount['other']])->fetchColumn();
  if((float)$cost>999999999.99)throw new InvalidArgumentException('Estimated cost too large for '.$r['supplier_ref']);
  $items[]=['rid'=>$rid,'ref'=>$r['supplier_ref'],'sku'=>sp_sku($r['supplier_ref']),'name'=>$n,'description'=>$mode==='individual'?cat_value(['Product description','memo'],$v['description']??$r['description']):'','options'=>vo_parse($v['options']??''),'source'=>$r['source_price'],'unit'=>$r['purchase_unit'],'cost'=>$cost,'photos'=>($input['photos']??'')==='1'?sp_images($p,$rid):[]]+$amount;
 }
 return ['mode'=>$mode,'product'=>$product,'category'=>$cat,'name'=>$name,'description'=>$desc,'rate'=>$rate,'currency'=>$i['currency'],'items'=>$items];
}
function sp_post(array $u): never {
 if(!allowed($u,['operations'])){http_response_code(403);exit('Operations permission required.');}
 $p=db();$id=(int)($_POST['import_id']??0);$uid=(int)$u['id'];$action=$_POST['action']??(isset($_POST['remove_id'])?'sp_remove':(isset($_POST['target_page'])?'sp_pick_update':''));$step='select';$suffix='';$sel=sp_current($id,$uid);
 try{
  $i=sp_import($p,$id);
  if(in_array($action,['sp_select','sp_pick_update','sp_clear'],true)){
   $old=sp_draft_values($_SESSION['sp_draft']??[],$sel,$uid);
   $visible=sp_ids($_POST['visible']??[]);$picked=sp_ids($_POST['rows']??[]);
   $ids=$action==='sp_clear'?[]:sp_merge_ids($sel['ids'],$visible,$picked);
   if($ids){$rows=sp_rows($p,$id,$ids);foreach($rows as $r)if($issue=sp_issue($p,$i,$r))throw new InvalidArgumentException($r['supplier_ref'].': '.$issue);}
   $sel['ids']=$ids;$_SESSION['sp_selection']=$sel;$_SESSION['sp_draft']=sp_draft_capture($old?:['photos'=>'1'],$sel,$uid);unset($_SESSION['sp_preview']);
   $q=is_string($_POST['q']??null)?substr(trim($_POST['q']),0,200):'';$filter=is_string($_POST['filter']??null)?$_POST['filter']:'all';$pg=max(1,(int)($_POST['target_page']??($action==='sp_select'?($_POST['current_page']??1):1)));$suffix='&q='.rawurlencode($q).'&filter='.rawurlencode($filter).'&p='.$pg;$_SESSION['sp_select_return']=['import'=>$id,'user'=>$uid,'suffix'=>$suffix];
   if($action==='sp_select'){if(!$ids)throw new InvalidArgumentException('Select at least one supplier item.');$step='configure';$suffix='';}
  }elseif(in_array($action,['sp_preview','sp_config_back','sp_remove','sp_commit'],true)){
   $step='configure';if(!$sel['ids'])throw new InvalidArgumentException('Selection expired. Select items again.');
   if($action!=='sp_commit'){
    $draft=sp_draft_capture($_POST,$sel,$uid);$_SESSION['sp_draft']=$draft;unset($_SESSION['sp_preview']);
    if($action==='sp_config_back'){$step='select';$back=$_SESSION['sp_select_return']??[];if(($back['import']??0)===$id&&($back['user']??0)===$uid)$suffix=$back['suffix'];}
    elseif($action==='sp_remove'){$remove=(int)($_POST['remove_id']??0);$sel['ids']=array_values(array_diff($sel['ids'],[$remove]));$_SESSION['sp_selection']=$sel;$_SESSION['sp_draft']=sp_draft_capture($draft['values'],$sel,$uid);if(!$sel['ids'])$step='select';}
    else{$plan=sp_plan($p,$i,sp_rows($p,$id,$sel['ids']),$draft['values']);$_SESSION['sp_preview']=['selection'=>$sel,'plan'=>$plan,'nonce'=>bin2hex(random_bytes(24))];$step='review';}
   }else{
    $preview=$_SESSION['sp_preview']??[];
    if(($preview['selection']??null)!==$sel||!is_string($_POST['preview_nonce']??null)||!hash_equals($preview['nonce']??'',$_POST['preview_nonce']))throw new InvalidArgumentException('Review the current configuration before confirming.');
    if(($_POST['ack']??'')!=='1'){$step='review';throw new InvalidArgumentException('Confirm purchasing units and prices.');}
    $p->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$p->beginTransaction();sp_query($p,'SELECT id FROM cgs_suppliers WHERE id=? FOR UPDATE',[$i['supplier_id']])->fetchColumn();$p->query("SELECT id FROM cgs_exchange_rates WHERE currency='NZD' FOR UPDATE")->fetchColumn();
    $i=sp_import($p,$id);sp_query($p,'SELECT id FROM cgs_exchange_rates WHERE currency=? FOR UPDATE',[$i['currency']])->fetchColumn();
    if($preview['plan']['mode']==='existing')sp_query($p,"SELECT id FROM cgs_products WHERE id=? AND status<>'discontinued' FOR UPDATE",[$preview['plan']['product']])->fetchColumn();
    else sp_query($p,'SELECT id FROM cgs_categories WHERE id=? AND active=1 FOR UPDATE',[$preview['plan']['category']])->fetchColumn();
    $plan=sp_plan($p,$i,sp_rows($p,$id,$sel['ids']),sp_draft_values($_SESSION['sp_draft']??[],$sel,$uid));
    if($plan!==$preview['plan']){unset($_SESSION['sp_preview']);throw new InvalidArgumentException('Catalogue, price or destination changed. Review the current details again.');}
    $product=$plan['product'];$created=0;
    if($plan['mode']==='new'){sp_query($p,"INSERT INTO cgs_products(category_id,name,description,status) VALUES (?,?,?,'draft')",[$plan['category'],$plan['name'],$plan['description']]);$product=(int)$p->lastInsertId();$created++;}
    foreach($plan['items'] as $r){
     if($plan['mode']==='individual'){sp_query($p,"INSERT INTO cgs_products(category_id,name,description,status) VALUES (?,?,?,'draft')",[$plan['category'],$r['name'],$r['description']]);$product=(int)$p->lastInsertId();$created++;}
     sp_query($p,'INSERT INTO cgs_variants(product_id,sku,name,supplier_id,supplier_ref,source_currency,source_cost,freight_nzd,other_nzd,cost,retail,trade,active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,0)',[$product,$r['sku'],$r['name'],$i['supplier_id'],$r['ref'],$i['currency'],$r['source'],$r['freight'],$r['other'],$r['cost'],$r['retail'],$r['trade']]);
     $vid=(int)$p->lastInsertId();sp_query($p,'UPDATE cgs_variants SET variant_options=? WHERE id=?',[$r['options'],$vid]);
     sp_query($p,'INSERT INTO cgs_supplier_promotions(variant_id,supplier_id,supplier_ref,row_id,purchase_unit,promoted_by) VALUES (?,?,?,?,?,?)',[$vid,$i['supplier_id'],$r['ref'],$r['rid'],$r['unit'],$uid]);
     foreach($r['photos'] as $order=>$image)sp_query($p,'INSERT INTO cgs_variant_supplier_images(variant_id,image_id,display_order) VALUES (?,?,?)',[$vid,$image,$order]);
    }
    audit($uid,'supplier_products_promoted','Import '.$id.'; new products '.$created.'; variants '.count($plan['items']));$p->commit();unset($_SESSION['sp_selection'],$_SESSION['sp_draft'],$_SESSION['sp_preview'],$_SESSION['sp_select_return']);
    $_SESSION['cat_notice']='Created '.$created.' draft products and '.count($plan['items']).' inactive variants. Review before activating.';header('Location: '.cat_link('variants'),true,303);exit;
   }
  }else throw new InvalidArgumentException('Invalid promotion action.');
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!$ex instanceof InvalidArgumentException)error_log((string)$ex);$_SESSION['sp_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Promotion failed; no products were saved. Check PHP error log.';}
 header('Location: '.sp_url($id,$step).$suffix,true,303);exit;
}
function sp_form(int $id,string $step): void {echo '<form method="post" action="'.e(sp_url($id,$step)).'" id="sp-'.$step.'"><input type="hidden" name="csrf" value="'.e(csrf()).'"><input type="hidden" name="import_id" value="'.$id.'">';}
function sp_promotion_render(array $u): void {
 $p=db();$id=(int)($_GET['import_id']??0);$uid=(int)$u['id'];$step=$_GET['step']??'select';if(!in_array($step,['select','configure','review'],true))$step='select';
 echo '<section class="panel"><h2>Add from catalogue</h2><div class="sp-steps">';foreach(['select'=>'1. Select','configure'=>'2. Configure','review'=>'3. Review'] as $k=>$label)echo '<span class="'.($step===$k?'sp-current':'').'">'.e($label).'</span>';echo '</div><p>Choose supplier items, configure prices and grouping, then confirm. Products and variants are created as draft / inactive.</p><a href="'.e(sc_link($id)).'">Back to supplier catalogue</a></section>';
 if(isset($_SESSION['sp_error'])){echo '<p class="error">'.e($_SESSION['sp_error']).'</p>';unset($_SESSION['sp_error']);}
 if(!allowed($u,['operations'])){echo '<p>Operations permission is required to promote products.</p>';return;}
 try{$i=sp_import($p,$id);}catch(InvalidArgumentException $ex){echo '<p class="error">'.e($ex->getMessage()).'</p>';return;}
 $sel=sp_current($id,$uid);$draft=sp_draft_values($_SESSION['sp_draft']??[],$sel,$uid);
 if($step!=='select'&&!$sel['ids']){echo '<p>Selection expired. <a href="'.e(sp_url($id)).'">Select items again</a>.</p>';return;}
 if($step==='review'){
  $preview=$_SESSION['sp_preview']??[];if(($preview['selection']??null)!==$sel){echo '<p><a href="'.e(sp_url($id,'configure')).'">Configure your items before reviewing.</a></p>';return;}$plan=$preview['plan'];
  echo '<section class="panel"><h2>Review '.count($plan['items']).' selected items</h2><p>'.e(match($plan['mode']){'individual'=>'Create '.count($plan['items']).' separate draft products','new'=>'Create one draft product: '.$plan['name'],default=>'Add variants to '.$plan['name']}).'. All new SKUs will be inactive.</p><p>Exchange rate: '.e($plan['rate']).' NZD per '.e($plan['currency']).'. Prices exclude GST.</p><div class="scroll"><table><thead><tr><th>Photo / SKU</th><th>Description / options</th><th>Unit</th><th>Est. cost</th><th>Retail</th><th>Trade</th><th>Margin / markup</th></tr></thead><tbody>';
  foreach($plan['items'] as $r){$cost=(float)$r['cost'];$ret=(float)$r['retail'];$trade=(float)($r['trade']??$r['retail']);$pct=static fn($a,$b)=>$b>0?number_format(100*$a/$b,1).'%':'—';echo '<tr><td>'.si_links($r['rid']).e($r['sku']).'<br><small>'.count($r['photos']).' photo(s) to carry</small></td><td>'.e($r['name']).($r['description']!==''?'<br><small>'.e($r['description']).'</small>':'').'<br><small>'.e(vo_text(json_decode($r['options'],true))).'</small></td><td>'.e($r['unit']).'</td><td>'.cat_price($cost).'</td><td>'.cat_price($ret).'</td><td>'.cat_price($trade).($r['trade']===null?' (retail fallback)':'').'</td><td>Retail: '.e($pct($ret-$cost,$ret).' / '.$pct($ret-$cost,$cost)).'<br>Trade: '.e($pct($trade-$cost,$trade).' / '.$pct($trade-$cost,$cost)).'</td></tr>';}
  echo '</tbody></table></div>';sp_form($id,'review');echo '<input type="hidden" name="preview_nonce" value="'.e($preview['nonce']).'"><label class="sp-check"><input type="checkbox" name="ack" value="1" required> I confirm the purchasing units and selling prices. All new variants will be inactive.</label><div class="sp-actions"><a class="secondary" href="'.e(sp_url($id,'configure')).'">Back to configuration</a><button name="action" value="sp_commit">Confirm and add '.count($plan['items']).' SKUs to range</button></div></form></section>';return;
 }
 if($step==='configure'){
  $rows=sp_rows($p,$id,$sel['ids']);$rate=sp_query($p,'SELECT rate FROM cgs_exchange_rates WHERE currency=?',[$i['currency']])->fetchColumn();if(!$rate){echo '<p class="error">Configure the exchange rate first. <a href="'.e(cat_link('rates')).'">Exchange rates</a></p>';return;}
  $v=static fn($k,$default='')=>e($draft[$k]??$default);$selected=static fn($k,$value,$default='')=>($draft[$k]??$default)===$value?' selected':'';
  echo '<section class="panel"><h2>Configure '.count($rows).' selected items</h2><p>All prices and allowances are NZD excluding GST. Rate: '.e($rate).' NZD per '.e($i['currency']).'. Blank row values inherit bulk values; blank trade uses retail.</p>';sp_form($id,'configure');echo '<div class="sp-actions"><button name="action" value="sp_preview">Review selected items</button></div><div id="sp-calculator" data-rate="'.e($rate).'"><h3>Product destination</h3><div class="cat-fields"><label>How to add items<select name="mode" id="sp-mode"><option value="individual"'.$selected('mode','individual','individual').'>Create separate products</option><option value="new"'.$selected('mode','new').'>Create one product with variants</option><option value="existing"'.$selected('mode','existing').'>Add variants to existing product</option></select></label><label>Find existing product<input id="sp-product-search" placeholder="Type product name or ID"></label><label>Existing product<select name="product_id" id="sp-product"><option value="">Select</option>';
  foreach($p->query("SELECT id,name,status FROM cgs_products WHERE status<>'discontinued' ORDER BY name,id") as $r)echo '<option value="'.e($r['id']).'"'.$selected('product_id',(string)$r['id']).'>'.e($r['name'].' (#'.$r['id'].', '.$r['status'].')').'</option>';
  echo '</select></label><label>Category for new products<select name="category_id"><option value="">Select</option>';foreach($p->query('SELECT id,name FROM cgs_categories WHERE active=1 ORDER BY name') as $r)echo '<option value="'.e($r['id']).'"'.$selected('category_id',(string)$r['id']).'>'.e($r['name']).'</option>';
  echo '</select></label><label>Grouped product name<input name="product_name" maxlength="150" value="'.$v('product_name',sp_name($rows[0]['description'])).'"></label><label>Grouped product description<textarea name="description" rows="2">'.$v('description').'</textarea></label></div><h3>Bulk prices and allowances</h3><div class="cat-fields">';
  foreach(['retail'=>'Retail','trade'=>'Trade','freight'=>'Freight','other'=>'Other landed costs'] as $k=>$label)echo '<label>'.e($label).' NZD<input type="number" step="0.01" min="0" name="bulk_'.$k.'" '.(in_array($k,['freight','other'],true)?'placeholder="0" ':'').'value="'.$v('bulk_'.$k,'').'"></label>';
  echo '</div><p>Bulk values apply to selected items with blank individual fields only.</p><div class="sp-cards">';
  foreach($rows as $r){$rid=(int)$r['id'];$name=sp_name($r['description']);echo '<article class="sp-card" data-source="'.e($r['source_price']).'"><div class="sp-card-head"><div>'.si_links($rid).'</div><div><strong>'.e($r['supplier_ref']).'</strong> · '.e(sp_sku($r['supplier_ref'])).'<p>'.e($r['purchase_unit'].' · '.$i['currency'].' '.$r['source_price']).'</p><p class="sp-original">Supplier description: '.e($r['description']).'</p></div><button type="submit" class="secondary sp-remove" name="remove_id" value="'.$rid.'" formaction="'.e(sp_url($id,'configure').'&remove=1').'" formnovalidate>Remove</button></div><label>Product / variant name (150 bytes max)<textarea required maxlength="150" rows="2" name="item['.$rid.'][name]">'.e($draft['item'][$rid]['name']??$name).'</textarea></label><label class="sp-individual-description">Product description (individual products)<textarea rows="3" maxlength="10000" name="item['.$rid.'][description]">'.e($draft['item'][$rid]['description']??$r['description']).'</textarea></label><label>Variant options (optional)<textarea class="sp-options" name="item['.$rid.'][options]" rows="2" maxlength="2000" placeholder="Depth=4 inch">'.e($draft['item'][$rid]['options']??vo_text(vo_suggest($name))).'</textarea></label><small>One Option=Value per line, e.g. Colour=White. Grouped items should describe their actual differences.</small><div class="sp-prices">';
   foreach(['freight'=>'Freight','other'=>'Other costs','retail'=>'Retail ex GST','trade'=>'Trade ex GST'] as $k=>$label)echo '<label>'.e($label).'<input type="number" min="0" step="0.01" data-field="'.$k.'" name="item['.$rid.']['.$k.']" placeholder="Bulk" value="'.e($draft['item'][$rid][$k]??'').'"></label>';
   echo '</div><div class="sp-metrics"><div>Estimated cost NZD <strong data-landed>—</strong></div><div>Retail margin / markup <strong data-retail>—</strong></div><div>Trade margin / markup <strong data-trade>—</strong></div></div></article>';}
  echo '</div></div><label class="sp-check"><input type="checkbox" name="photos" value="1"'.(($draft['photos']??'1')==='1'?' checked':'').'> Carry across currently visible supplier photographs, including manual links</label><div class="sp-actions"><button class="secondary" name="action" value="sp_config_back" formnovalidate>Back to selection</button><button name="action" value="sp_preview">Review selected items</button></div></form></section>';return;
 }
 $q=is_string($_GET['q']??null)?substr(trim($_GET['q']),0,200):'';$filter=$_GET['filter']??'all';$where='r.import_id=?';$args=[$id];if($q!==''){$where.=' AND (r.supplier_ref LIKE ? OR r.description LIKE ? OR r.section_name LIKE ?)';array_push($args,'%'.$q.'%','%'.$q.'%','%'.$q.'%');}
 $promoted='EXISTS(SELECT 1 FROM cgs_variants v WHERE v.supplier_id=? AND v.supplier_ref=r.supplier_ref) OR EXISTS(SELECT 1 FROM cgs_supplier_promotions m WHERE m.supplier_id=? AND m.supplier_ref=r.supplier_ref)';
 if(in_array($filter,['promoted','not_promoted'],true)){$where.=' AND '.($filter==='not_promoted'?'NOT ':'').'('.$promoted.')';array_push($args,$i['supplier_id'],$i['supplier_id']);}
 $total=(int)sp_query($p,'SELECT COUNT(*) FROM cgs_supplier_import_rows r WHERE '.$where,$args)->fetchColumn();$pg=max(1,min(max(1,(int)ceil($total/100)),(int)($_GET['p']??1)));$offset=($pg-1)*100;$rows=sp_query($p,'SELECT r.* FROM cgs_supplier_import_rows r WHERE '.$where.' ORDER BY r.source_row LIMIT 100 OFFSET '.$offset,$args)->fetchAll();
 echo '<section class="panel"><h2>Select supplier items</h2>';sp_form($id,'select');echo '<input type="hidden" name="current_page" value="'.$pg.'"><div class="cat-fields"><label>Search reference, description or section<input name="q" value="'.e($q).'"></label><label>Show<select name="filter">';foreach(['all'=>'All rows','promoted'=>'Already in CGS','not_promoted'=>'Not yet in CGS'] as $k=>$v)echo '<option value="'.$k.'"'.($filter===$k?' selected':'').'>'.e($v).'</option>';echo '</select></label></div><div class="sp-actions"><button name="action" value="sp_pick_update">Search / save selection</button><button type="button" class="secondary" id="sp-all">Select / deselect eligible rows on page</button><button class="secondary" name="action" value="sp_clear">Clear all selections</button></div><p>'.$total.' matching rows · page '.$pg.' · up to 100 selected across pages.</p><p id="sp-count" data-offpage="0">'.count($sel['ids']).' selected</p><button name="action" value="sp_select">Configure selected items</button><div class="scroll"><table><thead><tr><th>Select</th><th>Photo</th><th>Reference</th><th>Description</th><th>Unit</th><th>Source price</th><th>NZD before allowances</th><th>Eligibility</th></tr></thead><tbody>';
 $baseRate=sp_query($p,'SELECT rate FROM cgs_exchange_rates WHERE currency=?',[$i['currency']])->fetchColumn();$shown=[];foreach($rows as $r){$rid=(int)$r['id'];$issue=sp_issue($p,$i,$r);$shown[]=$rid;echo '<tr><td><input type="hidden" name="visible[]" value="'.$rid.'">'.($issue?'—':'<input type="checkbox" class="sp-pick" name="rows[]" value="'.$rid.'"'.(in_array($rid,$sel['ids'],true)?' checked':'').' aria-label="Select '.e($r['supplier_ref']).'">').'</td><td>'.si_links($rid).'</td><td>'.e($r['supplier_ref']).'</td><td>'.e($r['description']).'</td><td>'.e($r['purchase_unit']).'</td><td>'.e($i['currency'].' '.($r['source_price']??$r['price_status'])).'</td><td>'.($baseRate&&$r['price_status']==='numeric'&&$r['source_price']!==null?cat_price((float)$baseRate*(float)$r['source_price']):'—').'</td><td>'.e($issue?:'Eligible').'</td></tr>';}
 echo '</tbody></table></div><input type="hidden" id="sp-offpage" value="'.count(array_diff($sel['ids'],$shown)).'"><div class="sp-actions"><button name="action" value="sp_select">Configure selected items</button>';foreach([$pg-1=>'Previous',$pg+1=>'Next'] as $n=>$label)if($n>=1&&$n<=ceil($total/100))echo '<button class="secondary sp-page" name="target_page" value="'.$n.'" formaction="'.e(sp_url($id).'&paginate=1').'">'.$label.'</button>';echo '</div></form></section>';
}
