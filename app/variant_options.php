<?php
// Generic option labels and values; only infer the unambiguous PARSETT solid flag pattern.
function vo_suggest(string $name): array {
 if(preg_match('/^Solid\s+(Red|Yellow|Blue|White|Black|Orange|Green|Pink)\s+Flag\s*,\s*(Tube-Lock|Grommet-Tie)\s*$/iD',trim($name),$m))return ['Colour'=>ucfirst(strtolower($m[1])),'Attachment'=>strcasecmp($m[2],'Tube-Lock')===0?'Tube-Lock':'Grommet-Tie'];
 return [];
}
function vo_parse(mixed $raw): string {
 if(!is_string($raw)||strlen($raw)>2000)throw new InvalidArgumentException('Invalid variant options.');
 $out=[];$seen=[];foreach(preg_split('/[;\r\n]+/',trim($raw)) as $line){if(trim($line)==='')continue;$pair=explode('=',$line,2);if(count($pair)!==2)throw new InvalidArgumentException('Use Option=Value for each variant option.');[$k,$v]=array_map('trim',$pair);$key=strtolower($k);if($k===''||$v===''||strlen($k)>60||strlen($v)>120||isset($seen[$key])||count($out)>=8||!preg_match('/^[\p{L}][\p{L}\p{N} _-]*$/uD',$k)||preg_match('/[=;\r\n]/',$v))throw new InvalidArgumentException('Invalid or repeated variant option.');$seen[$key]=true;$out[$k]=$v;}
 return json_encode((object)$out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}
function vo_attrs(array $r): array {return ($r['variant_options']??null)===null?vo_suggest($r['name']):json_decode($r['variant_options'],true,512,JSON_THROW_ON_ERROR);}
function vo_text(array $a): string {return implode("\n",array_map(fn($k,$v)=>$k.'='.$v,array_keys($a),$a));}
// A matrix is safe only when all variants have the same keys and unique combinations.
function vo_matrix(array $rows): array {
 $axes=[];$seen=[];$keys=null;foreach($rows as $r){$a=$r['options'];$k=array_keys($a);sort($k);if(!$k||($keys!==null&&$keys!==$k))return [];$keys=$k;$ordered=$a;ksort($ordered);$sig=json_encode($ordered);if(isset($seen[$sig]))return [];$seen[$sig]=true;foreach($a as $label=>$value){if(!isset($axes[$label]))$axes[$label]=[];if(!in_array($value,$axes[$label],true))$axes[$label][]=$value;}}
 return $axes;
}
function vo_url(bool $trade,int $id=0): string {return cat_link('preview').($trade?'&price=trade':'').($id?'&product='.$id:'');}
function vo_preview_rows(bool $trade): array {
 $sql="SELECT v.id,v.product_id,v.sku,v.name,v.variant_options,v.retail,v.trade,p.name AS product,p.description,c.name AS category,i.product_id AS photo,m.purchase_unit,(SELECT image_id FROM cgs_variant_supplier_images vi WHERE vi.variant_id=v.id ORDER BY display_order,image_id LIMIT 1) AS supplier_photo FROM cgs_variants v JOIN cgs_products p ON p.id=v.product_id JOIN cgs_categories c ON c.id=p.category_id LEFT JOIN cgs_product_images i ON i.product_id=p.id LEFT JOIN cgs_supplier_promotions m ON m.variant_id=v.id WHERE v.active=1 AND p.status='active' AND c.active=1 ORDER BY p.name,p.id,v.name,v.id";
 $groups=[];foreach(db()->query($sql) as $r){$id=(int)$r['product_id'];$base=$r['photo']?url('products').'&image=1&id='.$id:'';$specific=$r['supplier_photo']?url('products').'&supplier_image='.$r['supplier_photo']:'';$price=(float)($trade?($r['trade']??$r['retail']):$r['retail']);$groups[$id]['product']=$r['product'];$groups[$id]['description']=$r['description'];$groups[$id]['category']=$r['category'];if(empty($groups[$id]['image']))$groups[$id]['image']=$base?:$specific;$groups[$id]['variants'][]=['id'=>(int)$r['id'],'sku'=>$r['sku'],'name'=>$r['name'],'unit'=>$r['purchase_unit']?:'PC','price'=>$price,'incl'=>round($price*1.15,2),'image'=>$specific?:$base,'options'=>vo_attrs($r)];}return $groups;
}
function vo_image(string $src,string $alt): void {if($src!=='')echo '<img class="cat-photo" src="'.e($src).'" alt="'.e($alt).'" loading="lazy">';else echo '<div class="vo-placeholder">No photograph available</div>';}
function vo_detail(array $g,bool $trade): void {
 $variants=$g['variants'];$first=$variants[0];$axes=vo_matrix($variants);$data=json_encode(['variants'=>$variants,'axes'=>(object)$axes],JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);echo '<section class="panel vo-detail" id="vo-detail"><script type="application/json" id="vo-data">'.$data.'</script><div class="vo-visual"><img id="vo-photo" class="cat-photo" src="'.e($first['image']).'" alt="'.e($first['name']).'"'.(($first['image'])?'':' hidden').'><div id="vo-no-photo" class="vo-placeholder"'.(($first['image'])?' hidden':'').'>No photograph available</div></div><div><p class="eyebrow">'.e($g['category']).'</p><h2>'.e($g['product']).'</h2><p>'.e($g['description']).'</p><h2 id="vo-incl">'.cat_price($first['incl']).' incl GST</h2><p id="vo-ex">'.cat_price($first['price']).' ex GST</p>';
 if(count($variants)>1){if($axes){echo '<div id="vo-axes"></div><noscript>Enable JavaScript to use individual option selectors.</noscript>'; } echo '<label id="vo-picker">Variant<select id="vo-variant">';foreach($variants as $v)echo '<option value="'.$v['id'].'">'.e($v['name'].' — '.$v['sku']).'</option>';echo '</select></label>';}echo '<p id="vo-name">'.e($first['name']).'</p><p>SKU: <strong id="vo-sku">'.e($first['sku']).'</strong> · Unit: <span id="vo-unit">'.e($first['unit']).'</span></p><span class="tag">Availability not yet connected</span><p class="vo-note">Staff preview only — ordering is not enabled.</p></div></section>';
}
