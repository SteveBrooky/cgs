<?php
require_once __DIR__.'/variant_options.php';
// Included only after foundation authentication. All SQL identifiers come from this fixed schema.
function catalogue_defs(): array {
 return [
 'rates'=>['Exchange rates','cgs_exchange_rates',['currency'=>['Currency code','currency'],'rate'=>['NZD per 1 source currency unit','rate']]],
 'categories'=>['Categories','cgs_categories',['name'=>['Name','text',120],'active'=>['Status','choice',[1=>'Active',0=>'Inactive']]]],
 'suppliers'=>['Suppliers','cgs_suppliers',['name'=>['Name','text',150],'kind'=>['Type','choice',['local'=>'NZ supplier','overseas'=>'Overseas supplier','service'=>'Service / printing']],'purchasing_currency'=>['Purchasing currency','currency'],'email'=>['Email','optional',190],'notes'=>['Notes','memo']]],
 'products'=>['Products','cgs_products',['category_id'=>['Category','ref','categories'],'name'=>['Product name','text',150],'description'=>['Description / specifications','memo'],'status'=>['Status','choice',['draft'=>'Draft','active'=>'Active','discontinued'=>'Discontinued']]]],
 'variants'=>['Variants / SKUs','cgs_variants',['product_id'=>['Parent product','ref','products'],'sku'=>['SKU','text',80],'name'=>['Variant (colour, attachment, size)','text',150],'supplier_id'=>['Supplier','refopt','suppliers'],'supplier_ref'=>['Supplier reference','optional',120],'source_currency'=>['Source currency (blank = supplier default)','currencyopt'],'source_cost'=>['Source unit cost (in source currency)','sourcecost'],'freight_nzd'=>['Freight per unit NZD','money'],'other_nzd'=>['Other import costs per unit NZD','money'],'retail'=>['Retail ex GST','money'],'trade'=>['Trade ex GST (blank = retail)','moneyopt'],'weight_kg'=>['Weight kg','weight'],'dimensions'=>['Dimensions','optional',120],'active'=>['Status','choice',[1=>'Active',0=>'Inactive']]]],
 'bundles'=>['Bundles','cgs_bundles',['sku'=>['Bundle code','text',80],'name'=>['Bundle name','text',150],'description'=>['Description','memo'],'retail'=>['Retail ex GST','money'],'trade'=>['Trade ex GST (blank = retail)','moneyopt'],'active'=>['Status','choice',[0=>'Draft / inactive',1=>'Active']]]],
 'parts'=>['Bundle components','cgs_bundle_parts',['bundle_id'=>['Bundle','ref','bundles'],'variant_id'=>['Physical SKU','ref','variants'],'quantity'=>['Units per bundle','integer']]],
 'services'=>['Services & charges','cgs_services',['name'=>['Service / charge name','text',150],'classification'=>['Classification','choice',['service'=>'Production service','extra'=>'Extras & Charges']],'supplier_id'=>['Supplier','refopt','suppliers'],'basis'=>['Pricing basis','choice',['per_unit'=>'Per item','per_order'=>'Per order / setup','quote'=>'Quotation required']],'source_currency'=>['Source currency (blank = supplier default)','currencyopt'],'source_cost'=>['Source service cost (in source currency)','sourcecost'],'retail'=>['Retail ex GST','money'],'trade'=>['Trade ex GST (blank = retail)','moneyopt'],'active'=>['Status','choice',[1=>'Active',0=>'Inactive']]]]
 ];
}
function cat_link(string $tab='products',int $id=0): string {return url('products').'&tab='.rawurlencode($tab).($id?'&edit='.$id:'');}
function cat_options(string $key): array { $d=catalogue_defs()[$key]; $name=$key==='variants'?"CONCAT(sku,' — ',name)":"name";return db()->query("SELECT id,$name AS label FROM {$d[1]} ORDER BY label")->fetchAll(PDO::FETCH_KEY_PAIR); }
function cat_value(array $f,mixed $v): mixed {
 if(!is_string($v))throw new InvalidArgumentException('Invalid field: '.$f[0]); $v=trim($v); $type=$f[1];
 // Accept decimal shorthand without relaxing precision or non-negative checks.
 if(in_array($type,['rate','sourcecost','money','moneyopt','weight'],true)&&str_starts_with($v,'.'))$v='0'.$v;
 if(in_array($type,['currency','currencyopt'],true)){if($type==='currencyopt'&&$v==='')return ''; $v=strtoupper($v);if(!preg_match('/^[A-Z]{3}$/D',$v))throw new InvalidArgumentException('Use a three-letter currency code.');return $v;}
 if($type==='rate'||$type==='sourcecost'){if(!preg_match($type==='rate'?'/^\d{1,6}(?:\.\d{1,6})?$/D':'/^\d{1,10}(?:\.\d{1,4})?$/D',$v)||($type==='rate'&&(float)$v<=0))throw new InvalidArgumentException('Enter a valid '.$f[0]);return $v;}
 if($type==='choice'){if(!array_key_exists($v,$f[2]))throw new InvalidArgumentException('Choose '.$f[0]);return $v;}
 if(in_array($type,['ref','refopt'],true)){if($v===''&&$type==='refopt')return null;if(!ctype_digit($v)||!array_key_exists((int)$v,cat_options($f[2])))throw new InvalidArgumentException('Choose '.$f[0]);return (int)$v;}
 if(in_array($type,['money','moneyopt','weight'],true)){if($type==='moneyopt'&&$v==='')return null;$digits=$type==='weight'?3:2;if(!preg_match('/^\d{1,9}(?:\.\d{1,'.$digits.'})?$/D',$v)||($type==='weight'&&(float)$v>9999999))throw new InvalidArgumentException('Enter a valid non-negative '.$f[0]);return $v;}
 if($type==='integer'){if(!ctype_digit($v)||(int)$v<1||(int)$v>100000)throw new InvalidArgumentException('Quantity must be 1–100000.');return (int)$v;}
 if($type==='optional'&&$f[0]==='Email'&&$v!==''&&!filter_var($v,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Enter a valid email address.');
 if(($type==='text'&&$v==='')||strlen($v)>($f[2]??10000))throw new InvalidArgumentException('Check '.$f[0].' length.');return $v;
}
function cat_handle(array $user): never {
 if(!allowed($user,['operations'])){http_response_code(403);exit('Operations permission required.');}
 $defs=catalogue_defs();$tab=$_POST['tab']??'';if(!is_string($tab)||!isset($defs[$tab])){http_response_code(400);exit('Invalid catalogue section.');} $d=$defs[$tab];$id=filter_var($_POST['id']??0,FILTER_VALIDATE_INT);$pdo=db();
 try{
 if($id===false||$id<0)throw new InvalidArgumentException('Invalid record.');
 $pdo->beginTransaction();
 // Serialize rate and catalogue cost changes against the permanent base-rate row.
 $pdo->query("SELECT id FROM cgs_exchange_rates WHERE currency='NZD' FOR UPDATE")->fetchColumn();
 if($id){$s=$pdo->prepare("SELECT * FROM {$d[1]} WHERE id=? FOR UPDATE");$s->execute([$id]);if(!($previous=$s->fetch()))throw new InvalidArgumentException('Record not found.');}
 if(($_POST['action']??'')==='cat_remove_part'){if($tab!=='parts'||!$id)throw new InvalidArgumentException('Only bundle components can be removed.');$pdo->prepare('DELETE FROM cgs_bundle_parts WHERE id=?')->execute([$id]);}
 else{
 $values=[];foreach($d[2] as $k=>$f)$values[$k]=cat_value($f,$_POST[$k]??'');
 if($tab==='variants')$values['variant_options']=vo_parse($_POST['variant_options']??'');
 if($tab==='variants'&&$id){$link=sp_query($pdo,'SELECT supplier_id,supplier_ref,variant_id FROM cgs_supplier_promotions WHERE variant_id=?',[$id])->fetch();if($link&&((int)$values['supplier_id']!==(int)$link['supplier_id']||$values['supplier_ref']!==$link['supplier_ref']))throw new InvalidArgumentException('Supplier identity of an imported variant is fixed.');}
 if($tab==='rates'){
 if($values['currency']==='NZD')throw new InvalidArgumentException('NZD is the fixed base currency.');
 if($id&&$previous['currency']!==$values['currency'])throw new InvalidArgumentException('Currency codes cannot be renamed. Add a new rate instead.');
 }
 if(in_array($tab,['variants','services'],true)){
 if($values['source_currency']===''){$q=$pdo->prepare('SELECT purchasing_currency FROM cgs_suppliers WHERE id=?');$q->execute([$values['supplier_id']]);$values['source_currency']=$q->fetchColumn()?:'NZD';}
 $q=$pdo->prepare('SELECT rate FROM cgs_exchange_rates WHERE currency=?');$q->execute([$values['source_currency']]);if(!$q->fetchColumn())throw new InvalidArgumentException('Add an exchange rate for '.$values['source_currency'].' before saving.');
 }
 $cols=array_keys($values);if($id){$sql="UPDATE {$d[1]} SET ".implode(',',array_map(fn($k)=>"$k=?",$cols)).' WHERE id=?';$pdo->prepare($sql)->execute([...array_values($values),$id]);}else{$sql="INSERT INTO {$d[1]} (".implode(',',$cols).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).')';$pdo->prepare($sql)->execute(array_values($values));$id=(int)$pdo->lastInsertId();}
 if($tab==='rates'){$pdo->prepare('INSERT INTO cgs_exchange_rate_history(currency,old_rate,new_rate,changed_by) VALUES (?,?,?,?)')->execute([$values['currency'],$previous['rate']??null,$values['rate'],$user['id']]);cat_recost($pdo,$values['currency']);}
 if(in_array($tab,['variants','services'],true))cat_recost($pdo,$values['source_currency'],$tab,$id);
 if($tab==='products'&&isset($_FILES['photo'])&&$_FILES['photo']['error']!==UPLOAD_ERR_NO_FILE){$f=$_FILES['photo'];if($f['error']!==UPLOAD_ERR_OK||$f['size']>2000000||!is_uploaded_file($f['tmp_name']))throw new InvalidArgumentException('Upload a picture under 2 MB.');$info=@getimagesize($f['tmp_name']);if(!$info||!in_array($info['mime'],['image/jpeg','image/png','image/webp'],true)||$info[0]*$info[1]>20000000)throw new InvalidArgumentException('Use JPEG, PNG or WebP under 20 megapixels.');$pdo->prepare('INSERT INTO cgs_product_images(product_id,mime,data) VALUES (?,?,?) ON DUPLICATE KEY UPDATE mime=VALUES(mime),data=VALUES(data)')->execute([$id,$info['mime'],file_get_contents($f['tmp_name'])]);}
 }
 audit((int)$user['id'],'catalogue_changed',"$tab #$id");$pdo->commit();$_SESSION['cat_notice']='Saved successfully.';
 }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();if(!$ex instanceof InvalidArgumentException)error_log((string)$ex);$_SESSION['cat_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to save. Check for duplicate codes or names and valid references.';}
 header('Location: '.cat_link($tab),true,303);exit;
}
function cat_recost(PDO $pdo,string $currency,?string $only=null,int $id=0): void {
 foreach(['variants','services'] as $tab){if($only!==null&&$only!==$tab)continue;
 $extra=$tab==='variants'?'+v.freight_nzd+v.other_nzd':'';
 $sql="UPDATE cgs_$tab v JOIN cgs_exchange_rates r ON r.currency=v.source_currency SET v.cost=ROUND(v.source_cost*r.rate$extra,2) WHERE v.source_currency=?".($only!==null?' AND v.id=?':'');
 $pdo->prepare($sql)->execute($only!==null?[$currency,$id]:[$currency]);}
}
function cat_margin($price,$cost): string {return (float)$price>0?number_format(100*((float)$price-(float)$cost)/(float)$price,1).'%':'—';}
function cat_cost_cells(array $r): string {return '<td>'.cat_price($r['cost']).'</td><td>'.cat_margin($r['retail'],$r['cost']).'</td><td>'.cat_margin($r['trade']??$r['retail'],$r['cost']).'</td>';}
function cat_image(array $user): never {if(!allowed($user,['sales','operations'])){http_response_code(403);exit;}$s=db()->prepare('SELECT mime,data FROM cgs_product_images WHERE product_id=?');$s->execute([(int)($_GET['id']??0)]);$r=$s->fetch();if(!$r){http_response_code(404);exit;}header('Content-Type: '.$r['mime']);echo $r['data'];exit;}
function cat_price(mixed $v): string {return '$'.number_format((float)$v,2);}
function cat_render(array $user): void {
 $defs=catalogue_defs();$tab=$_GET['tab']??'products';if(!is_string($tab)||(!isset($defs[$tab])&&$tab!=='preview'))$tab='products';$write=allowed($user,['operations']);
 echo '<div class="cat-tabs">';foreach($defs as $k=>$d)echo '<a class="'.($tab===$k?'selected':'').'" href="'.e(cat_link($k)).'">'.e($d[0]).'</a>';echo '<a href="'.e(cat_link('preview')).'">Shop preview</a></div>';
 foreach(['cat_notice'=>'notice','cat_error'=>'error'] as $k=>$cls)if(isset($_SESSION[$k])){echo '<p class="'.$cls.'">'.e($_SESSION[$k]).'</p>';unset($_SESSION[$k]);}
 if($tab==='preview'){cat_preview();return;}
 $d=$defs[$tab];$id=(int)($_GET['edit']??0);$row=[];if($id){$s=db()->prepare("SELECT * FROM {$d[1]} WHERE id=?");$s->execute([$id]);$row=$s->fetch()?:[];if(!$row){echo '<p class="error">Record not found.</p>';return;}}
 $options=[];foreach($d[2] as $k=>$f)if(in_array($f[1],['ref','refopt'],true))$options[$k]=cat_options($f[2]);
 if($tab==='variants')cat_edit_form($tab,$d,$row,$options,$write);
 echo ($tab==='variants'&&$id?'<details class="panel sku-section"><summary>SKU register</summary>':'<section class="panel"><h2>'.e($d[0]).'</h2>').'<p>Selling prices and landed costs are NZD excluding GST. Source costs use the selected currency. Sales can view; Operations can maintain.</p><div class="scroll"><table><thead><tr>';if($write&&$tab==='variants')echo '<th>Action</th>';foreach($d[2] as $k=>$f)echo '<th>'.e($f[0]).'</th>';if(in_array($tab,['variants','services','bundles'],true))echo '<th>Estimated cost NZD</th><th>Retail margin</th><th>Trade margin</th>';if($tab==='variants')echo '<th>Sale / purchase unit</th><th>Supplier photo</th>';if($tab==='variants'||$tab==='services')echo '<th>Rate</th><th>Converted cost NZD</th>';if($write&&$tab!=='variants')echo '<th>Action</th>';echo '</tr></thead><tbody>';
 $sql="SELECT * FROM {$d[1]} ORDER BY id DESC";
 if($tab==='bundles')$sql='SELECT b.*, (SELECT SUM(x.quantity*v.cost) FROM cgs_bundle_parts x JOIN cgs_variants v ON v.id=x.variant_id WHERE x.bundle_id=b.id) AS cost FROM cgs_bundles b ORDER BY b.id DESC';
 if(in_array($tab,['variants','services'],true))$sql="SELECT v.*,r.rate AS fx_rate,ROUND(v.source_cost*r.rate,2) AS net_cost FROM {$d[1]} v LEFT JOIN cgs_exchange_rates r ON r.currency=v.source_currency ORDER BY v.id DESC";
 $rows=db()->query($sql)->fetchAll();foreach($rows as $r){echo '<tr>';if($write&&$tab==='variants')echo '<td><a href="'.e(cat_link($tab,(int)$r['id'])).'">Edit</a></td>';foreach($d[2] as $k=>$f){$v=$r[$k];if(isset($options[$k]))$v=$options[$k][$v]??'—';elseif($f[1]==='choice')$v=$f[2][$v]??$v;elseif(in_array($f[1],['money','moneyopt'],true))$v=$v===null?'Retail':cat_price($v);echo '<td>'.e($v).'</td>';}if(in_array($tab,['variants','services','bundles'],true))echo $r['cost']===null?'<td>Not configured</td><td>—</td><td>—</td>':cat_cost_cells($r);if($tab==='variants'){ $unit=sp_query(db(),'SELECT purchase_unit FROM cgs_supplier_promotions WHERE variant_id=?',[$r['id']])->fetchColumn();echo '<td>'.e($unit?:'PC').'</td>'; $photo=sp_query(db(),'SELECT image_id FROM cgs_variant_supplier_images WHERE variant_id=? ORDER BY display_order,image_id LIMIT 1',[$r['id']])->fetchColumn();echo '<td>'.($photo?'<a href="'.e(url('products').'&supplier_image='.$photo).'" target="_blank" rel="noopener"><img class="supplier-thumb" src="'.e(url('products').'&supplier_image='.$photo.'&thumb=1').'" alt="Supplier photo" loading="lazy"></a>':'—').'</td>'; }if(in_array($tab,['variants','services'],true))echo '<td>'.e($r['fx_rate']??'Missing').'</td><td>'.($r['net_cost']===null?'—':cat_price($r['net_cost'])).'</td>';if($write&&$tab!=='variants'&& !($tab==='rates'&&$r['currency']==='NZD'))echo '<td><a href="'.e(cat_link($tab,(int)$r['id'])).'">Edit</a></td>';echo '</tr>';}if(!$rows)echo '<tr><td colspan="'.(count($d[2])+1).'">No records yet.</td></tr>';echo '</tbody></table></div>'.($tab==='variants'&&$id?'</details>':'</section>');
 if($tab==='rates'){
 echo '<section class="panel"><h2>Rate history</h2><p>Enter a commercial rate manually. NZD is fixed at 1. No live rate feed or automatic selling price changes.</p><div class="scroll"><table><thead><tr><th>Currency</th><th>Previous</th><th>New</th><th>Changed at</th><th>Staff ID</th></tr></thead><tbody>';
 foreach(db()->query('SELECT * FROM cgs_exchange_rate_history ORDER BY id DESC LIMIT 100') as $h)echo '<tr><td>'.e($h['currency']).'</td><td>'.e($h['old_rate']??'—').'</td><td>'.e($h['new_rate']).'</td><td>'.e($h['changed_at']).'</td><td>'.e($h['changed_by']).'</td></tr>';echo '</tbody></table></div></section>';}
 if($tab!=='variants')cat_edit_form($tab,$d,$row,$options,$write);
}
function cat_edit_field(string $k,array $f,array $row,array $options):void {$v=$row[$k]??($k==='purchasing_currency'?'NZD':'');$type=$f[1];echo '<label>'.e($f[0]);if(isset($options[$k])||$type==='choice'){$opts=$options[$k]??$f[2];echo '<select name="'.e($k).'">';if($type!=='choice')echo '<option value="">Select'.($type==='refopt'?' (optional)':'').'</option>';foreach($opts as $val=>$label)echo '<option value="'.e($val).'" '.((string)$v===(string)$val?'selected':'').'>'.e($label).'</option>';echo '</select>';}elseif($type==='memo')echo '<textarea name="'.e($k).'" rows="3">'.e($v).'</textarea>';else{$numeric=in_array($type,['money','moneyopt','weight','integer','rate','sourcecost'],true);if($numeric&&$v===''&&$type!=='moneyopt')$v=$type==='integer'?1:0;echo '<input name="'.e($k).'" value="'.e($v).'" '.($numeric?'type="number" min="'.($type==='integer'?1:0).'" step="'.($type==='rate'?'0.000001':($type==='sourcecost'?'0.0001':($type==='weight'?'0.001':($type==='integer'?'1':'0.01')))).'"':'type="text" maxlength="'.(int)($f[2]??150).'"').' '.(in_array($type,['text','money','weight','integer','currency','rate','sourcecost'],true)?'required':'').'>'; }echo '</label>';}
function cat_variant_options_field(array $row):void {echo '<label>Variant options (one Option=Value per line)<textarea name="variant_options" rows="3" maxlength="2000" placeholder="Colour=Green&#10;Attachment=Tube-Lock">'.e(vo_text($row?vo_attrs($row):[])).'</textarea><small>Suggested from recognised flag descriptions; review before saving. Leave blank for a simple variant selector.</small></label>';}
function cat_sku_visibility(array $row,?array $parent):array {
 if(!$row)return ['pending','New SKU — save before checking store visibility'];
 $reasons=[];if(empty($row['active']))$reasons[]='SKU inactive';if(($parent['status']??null)!=='active')$reasons[]='parent product not active';if(empty($parent['category_active']))$reasons[]='category not active';
 if($reasons)return ['off','Not live — '.implode('; ',$reasons)];
 return ['live',(float)$row['retail']>0?'Live in online catalogue':'Live in online catalogue — retail price on enquiry'];
}
function cat_sku_summary(array $row):void {
 $parent=null;$stock=null;
 if($row){$p=db();$q=$p->prepare('SELECT p.status,c.active category_active FROM cgs_products p JOIN cgs_categories c ON c.id=p.category_id WHERE p.id=?');$q->execute([$row['product_id']]);$parent=$q->fetch()?:null;$q=$p->prepare('SELECT s.*,(COALESCE((SELECT SUM(a.quantity) FROM cgs_stock_allocations a WHERE a.variant_id=s.variant_id),0)+COALESCE((SELECT SUM(offer_stock.quantity) FROM cgs_assisted_offer_reservations offer_stock WHERE offer_stock.variant_id=s.variant_id AND offer_stock.expires_at>UTC_TIMESTAMP()),0)) reserved FROM cgs_stock_levels s WHERE s.variant_id=?');$q->execute([$row['id']]);$stock=$q->fetch()?:null;}
 [$state,$label]=cat_sku_visibility($row,$parent);echo '<div class="sku-visibility sku-'.e($state).'"><strong>'.e($label).'</strong><small>Based on saved settings. Save changes to refresh. Catalogue visibility does not guarantee stock or checkout eligibility.</small></div>';
 if(!$row)return;
 $free=$stock&&$stock['supply_mode']==='warehouse'?max(0,(int)$stock['on_hand']-(int)$stock['reserved']):'—';
 echo '<div class="sku-metrics">';foreach(['Unreserved warehouse stock'=>$free,'Retail ex GST'=>cat_price($row['retail']),'Retail margin'=>cat_margin($row['retail'],$row['cost'])] as $k=>$v)echo '<div><small>'.e($k).'</small><strong>'.e($v).'</strong></div>';echo '</div>';
 echo '<details class="sku-section"><summary>Stock, supply mode & backorders</summary><p>Supply mode: '.e($stock['supply_mode']??'Not configured').' · On hand: '.e($stock['on_hand']??'—').' · Reserved: '.e($stock['reserved']??'—').' · Online backorders: '.($stock?(!empty($stock['allow_backorders'])?'Allowed':'Not allowed'):'Not configured').'</p><p><a href="'.e(url('inventory').'&sku='.(int)$row['id']).'">Open stock settings and inventory history</a> (save SKU changes first)</p></details>';
 echo '<details class="sku-section"><summary>Images</summary><p><a href="'.e(cat_link('products',(int)$row['product_id'])).'">Open parent product image settings</a> (save SKU changes first). Supplier images remain managed through the supplier catalogue.</p></details>';
}
function cat_edit_form(string $tab,array $d,array $row,array $options,bool $write): void {
 if(!$write||($tab==='rates'&&($row['currency']??'')==='NZD'))return;echo '<section class="panel"><h2>'.($row?'Edit record #'.(int)$row['id'].($tab==='variants'?' — '.e($row['sku']):''):'Add record').'</h2><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="'.e(csrf()).'"><input type="hidden" name="tab" value="'.e($tab).'"><input type="hidden" name="id" value="'.(int)($row['id']??0).'"> <div class="cat-fields">';
 if($tab==='variants'){
  foreach(['sku','name','product_id','active'] as $k)cat_edit_field($k,$d[2][$k],$row,$options);
  echo '</div>';cat_sku_summary($row);echo '<div class="sku-sections">';
  foreach(['Selling prices & margins'=>['retail','trade'],'Supplier & landed costs'=>['supplier_id','supplier_ref','source_currency','source_cost','freight_nzd','other_nzd'],'Physical details & variant options'=>['weight_kg','dimensions']] as $heading=>$keys){
   echo '<details class="sku-section"'.(!$row?' open':'').'><summary>'.e($heading).'</summary><div class="cat-fields">';foreach($keys as $k)cat_edit_field($k,$d[2][$k],$row,$options);
   if($heading==='Supplier & landed costs')echo '<p>Leave source currency blank to use the supplier default when saving. Changing currency does not convert the entered source amount.</p>';
   if($heading==='Physical details & variant options')cat_variant_options_field($row);
   echo '</div></details>';
  }
  echo '</div><div class="sku-actions"><button name="action" value="cat_save">Save SKU</button><a href="'.e(cat_link($tab)).'">New / cancel</a></div></form></section>';return;
 }
 foreach($d[2] as $k=>$f)cat_edit_field($k,$f,$row,$options);

 if(in_array($tab,['variants','services'],true))echo '<p>Leave source currency blank to use the supplier default when saving. Changing currency does not convert the entered source amount. Existing records retain their saved currency. Review calculated costs and margins in the table after saving.</p>';if($tab==='products')echo '<label>Product image (optional, max 2 MB)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>';echo '</div><button name="action" value="cat_save">Save</button> <a href="'.e(cat_link($tab)).'">New / cancel</a>';if($row&&$tab==='parts')echo ' <button class="secondary" name="action" value="cat_remove_part" formnovalidate>Remove component</button>';echo '</form></section>';
}
function cat_preview(): void {
 $trade=($_GET['price']??'')==='trade';$groups=vo_preview_rows($trade);$id=(int)($_GET['product']??0);
 echo '<section class="panel"><h2>Customer-facing preview</h2><p>Staff only. Active catalogue items only. Inventory and checkout are not connected yet.</p><a href="'.e(vo_url(false,$id)).'">Retail view</a> · <a href="'.e(vo_url(true,$id)).'">Trade view</a>'.($id?' · <a href="'.e(vo_url($trade)).'">Back to all products</a>':'').'</section>';
 if($id){if(isset($groups[$id]))vo_detail($groups[$id],$trade);else echo '<p class="error">Product unavailable.</p>';return;}
 echo '<div class="grid">';foreach($groups as $pid=>$g){$v=$g['variants'];$prices=array_column($v,'price');$min=min($prices);$prefix=min($prices)!==max($prices)?'From ':'';$axes=vo_matrix($v);echo '<article class="panel vo-card"><a href="'.e(vo_url($trade,$pid)).'">';vo_image($g['image']??'',$g['product']);echo '</a><p class="eyebrow">'.e($g['category']).'</p><h2>'.e($g['product']).'</h2><p>'.e($g['description']).'</p><p>'.count($v).' '.(count($v)===1?'variant':'variants').'</p>';foreach($axes as $key=>$vals)echo '<p class="vo-note">'.e($key).': '.e(implode(', ',$vals)).'</p>';echo '<h2>'.$prefix.cat_price(round($min*1.15,2)).' incl GST</h2><p>'.$prefix.cat_price($min).' ex GST</p><a class="vo-button" href="'.e(vo_url($trade,$pid)).'">'.(count($v)>1?'View options':'View product').'</a></article>';}
 $bundles=db()->query('SELECT b.* FROM cgs_bundles b WHERE b.active=1 AND EXISTS (SELECT 1 FROM cgs_bundle_parts x WHERE x.bundle_id=b.id) AND NOT EXISTS (SELECT 1 FROM cgs_bundle_parts x JOIN cgs_variants v ON v.id=x.variant_id JOIN cgs_products p ON p.id=v.product_id JOIN cgs_categories c ON c.id=p.category_id WHERE x.bundle_id=b.id AND (v.active<>1 OR p.status<>\'active\' OR c.active<>1))')->fetchAll();foreach($bundles as $b){$price=$trade?($b['trade']??$b['retail']):$b['retail'];$s=db()->prepare('SELECT x.quantity,v.name,v.sku FROM cgs_bundle_parts x JOIN cgs_variants v ON v.id=x.variant_id WHERE x.bundle_id=?');$s->execute([$b['id']]);echo '<article class="panel"><p class="eyebrow">BUNDLE</p><h2>'.e($b['name']).'</h2><p>'.e($b['description']).'</p>';foreach($s as $part)echo '<p>'.(int)$part['quantity'].' × '.e($part['name']).' ('.e($part['sku']).')</p>';echo '<h2>'.cat_price(round((float)$price*1.15,2)).' incl GST</h2><p>'.cat_price($price).' ex GST</p></article>';}
 if(!$groups&&!$bundles)echo '<p>No active products yet. Activate a category, product and variant to preview.</p>';echo '</div>';
}
