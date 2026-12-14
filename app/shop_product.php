<?php
declare(strict_types=1);
// Public-only read model. No cart, reservation or order mutations.
function shop_detail_id(mixed $raw): int {
    return is_string($raw)&&preg_match('/^[1-9][0-9]{0,9}$/D',$raw)&&(float)$raw<=4294967295?(int)$raw:0;
}
function shop_detail_quantity(mixed $raw): int {
    return is_string($raw)&&preg_match('/^[1-9][0-9]{0,3}$/D',$raw)?(int)$raw:0;
}
function shop_detail_options(array $r): string {
    $a=json_decode((string)($r['variant_options']??''),true);
    if(!is_array($a))return (string)$r['name'];
    $out=[];foreach($a as $k=>$v)if(is_string($k)&&is_string($v)&&$v!=='')$out[]=$k.': '.$v;
    return $out?implode(' · ',$out):(string)$r['name'];
}
function shop_detail_free(array $r): ?int {
    if(($r['supply_mode']??null)!=='warehouse')return null;
    return max(0,(int)$r['on_hand']-(int)$r['reserved']);
}
// Quantities are complete sellable units (including complete bundles), not component counts.
function shop_backorder_allowed(array $r): bool {return (int)($r['allow_backorders']??1)===1;}
function shop_supply_range(array $r): ?array {
    foreach(['lead','supplier'] as $prefix){if(isset($r[$prefix.'_min'],$r[$prefix.'_max'])){ $lo=(int)$r[$prefix.'_min'];$hi=(int)$r[$prefix.'_max'];if($lo>=0&&$hi>=$lo)return [$lo,$hi]; }}
    return null;
}
function shop_stock_assessment(array $rows,int $qty): array {
    $available=$qty;$unknown=!$rows;$custom=false;$restricted=false;$ranges=[];$missing=false;
    // Combine repeated components if present, so availability cannot be overstated.
    $parts=[];foreach($rows as $i=>$r){$key=(int)($r['id']??0);if($key<=0)$key='row'.$i;$units=(int)($r['part_quantity']??1);if($units<=0){$unknown=true;continue;}if(isset($parts[$key])){ $parts[$key]['part_quantity']+=$units;$oldFree=shop_detail_free($parts[$key]);$newFree=shop_detail_free($r);if($oldFree!==null&&$newFree!==null){$parts[$key]['on_hand']=min($oldFree,$newFree);$parts[$key]['reserved']=0;}if(!shop_backorder_allowed($r))$parts[$key]['allow_backorders']=0;}else $parts[$key]=array_replace($r,['part_quantity'=>$units]);}
    foreach($parts as $r){$mode=$r['supply_mode']??null;$units=$r['part_quantity'];$free=shop_detail_free($r);
        if($mode==='custom'){$custom=true;continue;}
        if($mode==='supplier')$free=0;
        if($free===null){$unknown=true;continue;}
        $available=min($available,intdiv($free,$units));
        if($free<$qty*$units){if(!shop_backorder_allowed($r))$restricted=true; $range=shop_supply_range($r);if($range===null)$missing=true;else $ranges[]=$range;}
    }
    if($custom||$unknown)return ['status'=>$custom?'custom':'enquiry','available'=>null,'backorder'=>null,'shortage'=>null,'lead'=>null];
    $short=$qty-$available;$lead=null;
    if($short&&!$missing&&$ranges)$lead=[max(array_column($ranges,0)),max(array_column($ranges,1))];
    return ['status'=>$restricted?'restricted':($short?'backorder':'warehouse'),'available'=>$available,'backorder'=>$restricted?0:$short,'shortage'=>$short,'lead'=>$restricted?null:$lead];
}
function shop_stock_status(array $rows,int $quantity): string {return shop_stock_assessment($rows,$quantity)['status'];}
function shop_stock_label(string $status): string {
    return match($status){'custom'=>'Custom order — enquire for timing','backorder'=>'Supplier order / backorder — timing to be confirmed','warehouse'=>'Warehouse stock currently available','restricted'=>'Insufficient stock — backorders not permitted',default=>'Availability on enquiry'};
}
function shop_stock_description(array $a): string {
    if($a['status']==='warehouse')return 'Warehouse stock currently available — '.$a['available'].' available for this selection';
    if($a['status']==='restricted')return $a['available'].' available for this selection · '.$a['shortage'].' unavailable — backorders not permitted. Reduce quantity or contact CGS.';
    if($a['status']!=='backorder')return shop_stock_label($a['status']);
    $range=$a['lead'];$timing=$range===null?'timing to be confirmed':('indicative supplier lead time to NZ warehouse: '.($range[0]===$range[1]?(string)$range[0]:$range[0].'–'.$range[1]).' working days');
    return $a['available'].' available for this selection · '.$a['backorder'].' on backorder (Supplier order — '.$timing.').';
}
function shop_detail_availability(array $rows,int $quantity): string {return shop_stock_description(shop_stock_assessment($rows,$quantity));}
function shop_detail_select(array $rows,int $id): ?array {
    if(!$id)return $rows[0]??null;
    foreach($rows as $r)if((int)$r['id']===$id)return $r;
    return null;
}
function shop_detail_price(mixed $retail,int $qty): array {
    $cents=(int)round((float)$retail*100);
    if($cents<=0)return ['unit'=>'Price on enquiry','ex'=>'','total'=>''];
    // Calculate GST on the extended ex-GST amount, not rounded per-unit GST.
    $fmt=static fn(int $n):string=>'$'.number_format($n/100,2);
    return ['unit'=>$fmt(intdiv($cents*115+50,100)).' incl. GST','ex'=>$fmt($cents).' ex GST','total'=>$fmt(intdiv($cents*$qty*115+50,100)).' incl. GST'];
}
function shop_detail(PDO $pdo,string $kind,int $id,int $variant,int $qty,bool $trade=false): ?array {
    $vp=$trade?'CASE WHEN v.trade IS NOT NULL THEN v.trade ELSE v.retail END':'v.retail';$bp=$trade?'CASE WHEN b.trade IS NOT NULL THEN b.trade ELSE b.retail END':'b.retail';
    $stock='s.supply_mode,s.on_hand,s.allow_backorders,lt.lead_min,lt.lead_max,sl.lead_min AS supplier_min,sl.lead_max AS supplier_max,(COALESCE((SELECT SUM(a.quantity) FROM cgs_stock_allocations a WHERE a.variant_id=v.id),0)+COALESCE((SELECT SUM(offer_stock.quantity) FROM cgs_assisted_offer_reservations offer_stock WHERE offer_stock.variant_id=v.id AND offer_stock.expires_at>UTC_TIMESTAMP()),0)) AS reserved';
    if($kind==='product'){
        $s=$pdo->prepare('SELECT p.id,p.name,p.description,c.name AS category FROM cgs_products p JOIN cgs_categories c ON c.id=p.category_id WHERE p.id=? AND '.shop_product_visible());$s->execute([$id]);$p=$s->fetch();if(!$p)return null;
        $s=$pdo->prepare("SELECT v.id,v.name,v.sku,v.cost AS order_cost,$vp AS retail,v.variant_options,$stock FROM cgs_variants v LEFT JOIN cgs_stock_levels s ON s.variant_id=v.id LEFT JOIN cgs_sku_lead_times lt ON lt.variant_id=v.id LEFT JOIN cgs_supplier_lead_times sl ON sl.supplier_id=v.supplier_id WHERE v.product_id=? AND v.active=1 ORDER BY v.name,v.id");$s->execute([$id]);$rows=$s->fetchAll();$selected=shop_detail_select($rows,$variant);if(!$selected)return null;
        return ['product'=>$p,'variants'=>$rows,'selected'=>$selected,'stock_status'=>shop_stock_status([$selected],$qty),'availability'=>shop_detail_availability([$selected],$qty),'price'=>shop_detail_price($selected['retail'],$qty)];
    }
    if($kind!=='bundle'||$variant)return null;
    $s=$pdo->prepare("SELECT b.id,b.name,b.description,b.sku,$bp AS retail,'Bundles & sets' AS category FROM cgs_bundles b WHERE b.id=? AND ".shop_bundle_visible());$s->execute([$id]);$p=$s->fetch();if(!$p)return null;
    $s=$pdo->prepare("SELECT v.id,v.name,v.sku,v.cost AS order_cost,x.quantity AS part_quantity,$stock FROM cgs_bundle_parts x JOIN cgs_variants v ON v.id=x.variant_id JOIN cgs_products p ON p.id=v.product_id JOIN cgs_categories c ON c.id=p.category_id LEFT JOIN cgs_stock_levels s ON s.variant_id=v.id LEFT JOIN cgs_sku_lead_times lt ON lt.variant_id=v.id LEFT JOIN cgs_supplier_lead_times sl ON sl.supplier_id=v.supplier_id WHERE x.bundle_id=? AND v.active=1 AND p.status='active' AND c.active=1 ORDER BY v.name,v.id");$s->execute([$id]);$parts=$s->fetchAll();
    return ['product'=>$p,'variants'=>[],'selected'=>$p,'parts'=>$parts,'stock_status'=>shop_stock_status($parts,$qty),'availability'=>shop_detail_availability($parts,$qty),'price'=>shop_detail_price($p['retail'],$qty)];
}
