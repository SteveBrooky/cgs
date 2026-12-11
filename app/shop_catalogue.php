<?php
declare(strict_types=1);
// Public read model: never select supplier costs, customer prices or internal records.
function shop_product_visible(): string {
    return "p.status='active' AND c.active=1 AND EXISTS (SELECT 1 FROM cgs_variants v WHERE v.product_id=p.id AND v.active=1)";
}
function shop_bundle_visible(): string {
    return "b.active=1 AND EXISTS (SELECT 1 FROM cgs_bundle_parts x WHERE x.bundle_id=b.id) AND NOT EXISTS (SELECT 1 FROM cgs_bundle_parts x JOIN cgs_variants v ON v.id=x.variant_id JOIN cgs_products p ON p.id=v.product_id JOIN cgs_categories c ON c.id=p.category_id WHERE x.bundle_id=b.id AND (v.active<>1 OR p.status<>'active' OR c.active<>1))";
}
function shop_categories(PDO $pdo): array {
    $rows=$pdo->query('SELECT c.id,c.name,COUNT(p.id) AS total FROM cgs_categories c JOIN cgs_products p ON p.category_id=c.id WHERE '.shop_product_visible().' GROUP BY c.id,c.name ORDER BY c.name,c.id')->fetchAll();
    $n=(int)$pdo->query('SELECT COUNT(*) FROM cgs_bundles b WHERE '.shop_bundle_visible())->fetchColumn();
    if($n) $rows[]=['id'=>'bundles','name'=>'Bundles & sets','total'=>$n];
    return $rows;
}
function shop_search_term(mixed $value): string { return is_string($value)&&strlen($value)<=240?trim($value):''; }
function shop_search_pattern(string $value): string { return '%'.strtr($value,['!'=>'!!','%'=>'!%','_'=>'!_']).'%'; }
// Every entered word must match; known spellings and product synonyms are alternatives.
function shop_search_groups(string $q): array {
    $aliases=[
        'flag'=>['flag','flags'],'flags'=>['flag','flags'],'flaggs'=>['flag','flags'],'flagg'=>['flag','flags'],
        'color'=>['color','colour'],'colour'=>['color','colour'],'colors'=>['color','colour'],'colours'=>['color','colour'],
        'pole'=>['pole','flagstick','flag stick'],'poles'=>['pole','flagstick','flag stick'],
        'flagstick'=>['flagstick','flag stick','pole'],'flagsticks'=>['flagstick','flag stick','pole']
    ];
    $words=preg_split('/\s+/u',strtolower(trim($q)),-1,PREG_SPLIT_NO_EMPTY);
    if($words===false)return [[$q]];
    $groups=[];
    foreach(array_unique($words) as $word)$groups[]=$aliases[$word]??[$word];
    return $groups;
}
function shop_page_number(mixed $value): int {return is_string($value)&&preg_match('/^[1-9][0-9]{0,5}$/D',$value)?(int)$value:1;}
function shop_category_key(mixed $value): string {return is_string($value)&&($value==='bundles'||preg_match('/^[1-9][0-9]{0,9}$/D',$value))?$value:'';}
function shop_catalogue_rows(PDO $pdo,string $q,string $category,int $page,bool $trade=false): array {
    $pw=shop_product_visible();$bw=shop_bundle_visible();$pp=[];$bp=[];
    if($category==='bundles')$pw.=' AND 1=0';elseif($category!==''){$pw.=' AND c.id=?';$pp[]=$category;$bw.=' AND 1=0';}
    foreach(shop_search_groups($q) as $group){
        $product=[];$bundle=[];
        foreach($group as $word){
            $pattern=shop_search_pattern($word);
            $product[]="(LOWER(p.name) LIKE ? ESCAPE '!' OR LOWER(p.description) LIKE ? ESCAPE '!' OR LOWER(c.name) LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM cgs_variants s WHERE s.product_id=p.id AND s.active=1 AND (LOWER(s.sku) LIKE ? ESCAPE '!' OR LOWER(s.name) LIKE ? ESCAPE '!' OR LOWER(s.variant_options) LIKE ? ESCAPE '!')))";
            $pp=array_merge($pp,array_fill(0,6,$pattern));
            $bundle[]="(LOWER(b.name) LIKE ? ESCAPE '!' OR LOWER(b.description) LIKE ? ESCAPE '!' OR LOWER(b.sku) LIKE ? ESCAPE '!')";
            $bp=array_merge($bp,array_fill(0,3,$pattern));
        }
        $pw.=' AND ('.implode(' OR ',$product).')';
        $bw.=' AND ('.implode(' OR ',$bundle).')';
    }
    // Aggregate all active variants even when search matched just one variant.
    $vp=$trade?'(CASE WHEN v.trade IS NOT NULL THEN v.trade ELSE v.retail END)':'v.retail';$bundlePrice=$trade?'(CASE WHEN b.trade IS NOT NULL THEN b.trade ELSE b.retail END)':'b.retail';
    $sql="SELECT 'product' AS kind,p.id,p.name,p.description,c.name AS category,COUNT(v.id) AS variants,MIN(CASE WHEN $vp>0 THEN $vp END) AS min_price,MAX($vp) AS max_price,SUM($vp<=0) AS unpriced, EXISTS(SELECT 1 FROM cgs_product_images i WHERE i.product_id=p.id) OR EXISTS(SELECT 1 FROM cgs_variants s JOIN cgs_variant_supplier_images vi ON vi.variant_id=s.id WHERE s.product_id=p.id AND s.active=1) AS has_image FROM cgs_products p JOIN cgs_categories c ON c.id=p.category_id JOIN cgs_variants v ON v.product_id=p.id AND v.active=1 WHERE $pw GROUP BY p.id,p.name,p.description,c.name UNION ALL SELECT 'bundle',b.id,b.name,b.description,'Bundles & sets',1,CASE WHEN $bundlePrice>0 THEN $bundlePrice END,$bundlePrice,$bundlePrice<=0,0 FROM cgs_bundles b WHERE $bw";
    $params=array_merge($pp,$bp);$s=$pdo->prepare("SELECT COUNT(*) FROM ($sql) catalogue");$s->execute($params);$total=(int)$s->fetchColumn();$pages=max(1,(int)ceil($total/24));$page=min(max(1,$page),$pages);$offset=($page-1)*24;
    $s=$pdo->prepare("SELECT * FROM ($sql) catalogue ORDER BY name,kind,id LIMIT 24 OFFSET $offset");$s->execute($params);return ['rows'=>$s->fetchAll(),'total'=>$total,'page'=>$page,'pages'=>$pages];
}
function shop_price_label(array $r): array {
    if($r['min_price']===null)return ['main'=>'Price on enquiry','secondary'=>''];
    $min=(float)$r['min_price'];$prefix=$min!==(float)$r['max_price']||(int)$r['unpriced']>0?'From ':'';
    return ['main'=>$prefix.'$'.number_format(intdiv((int)round($min*100)*115+50,100)/100,2).' incl. GST','secondary'=>$prefix.'$'.number_format($min,2).' ex GST'.((int)$r['unpriced']>0?' · Some options by enquiry':'')];
}
function shop_image(PDO $pdo,int $id,int $variant=0): never {
    $s=$pdo->prepare('SELECT p.id FROM cgs_products p JOIN cgs_categories c ON c.id=p.category_id WHERE p.id=? AND '.shop_product_visible());$s->execute([$id]);if(!$s->fetchColumn()){http_response_code(404);exit;}
    if($variant){$s=$pdo->prepare('SELECT id FROM cgs_variants WHERE id=? AND product_id=? AND active=1');$s->execute([$variant,$id]);if(!$s->fetchColumn()){http_response_code(404);exit;}}
    if(!$variant){
    $s=$pdo->prepare('SELECT mime,data FROM cgs_product_images WHERE product_id=?');$s->execute([$id]);$r=$s->fetch();
    if($r&&in_array($r['mime'],['image/jpeg','image/png','image/webp'],true)){header('Content-Type: '.$r['mime']);echo $r['data'];exit;}
    }
    $s=$pdo->prepare('SELECT i.file_hash,i.extension FROM cgs_variants v JOIN cgs_variant_supplier_images vi ON vi.variant_id=v.id JOIN cgs_supplier_images i ON i.id=vi.image_id WHERE v.product_id=? AND v.active=1 '.($variant?' AND v.id=?':'').' ORDER BY vi.display_order,v.id,i.id');$s->execute($variant?[$id,$variant]:[$id]);
    foreach($s as $r){if(!preg_match('/^[a-f0-9]{64}$/D',$r['file_hash'])||!in_array($r['extension'],['png','jpg','gif','webp'],true))continue;$root=__DIR__.'/../uploads/suppliers/parsett/';$thumb=$root.'thumbnails/'.$r['file_hash'].'.png';$original=$root.'originals/'.$r['file_hash'].'.'.$r['extension'];$path=is_file($thumb)?$thumb:$original;if(!is_file($path))continue;header('Content-Type: '.($path===$thumb?'image/png':($r['extension']==='jpg'?'image/jpeg':'image/'.$r['extension'])));readfile($path);exit;}
    if($variant){
    $s=$pdo->prepare('SELECT mime,data FROM cgs_product_images WHERE product_id=?');$s->execute([$id]);$r=$s->fetch();
    if($r&&in_array($r['mime'],['image/jpeg','image/png','image/webp'],true)){header('Content-Type: '.$r['mime']);echo $r['data'];exit;}
    }
    // Local neutral fallback for a missing promoted photograph.
    header('Content-Type: image/svg+xml');readfile(__DIR__.'/../assets/shop/no-photo.svg');exit;
}
