<?php
declare(strict_types=1);
const SHOP_CART_MAX_LINES=50;
function shop_cart_start(string $base,bool $https): void {
    ini_set('session.use_strict_mode','1');ini_set('session.use_cookies','1');ini_set('session.use_only_cookies','1');ini_set('session.use_trans_sid','0');
    session_name('CGSSHOPSESSID');
    session_cache_limiter('');
    session_set_cookie_params(['path'=>$base.'/shop/','secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);
    if(!session_start())throw new RuntimeException('Unable to open shop session');
    // Do not use or overwrite a session belonging to the staff application.
    if($_SESSION && ($_SESSION['shop_scope']??null)!==$base.'/shop/') {session_abort();throw new RuntimeException('Invalid shop session');}
    $now=time();
    if(cgs_session_expired($_SESSION,$now)){$_SESSION=[];if(!session_regenerate_id(true))throw new RuntimeException('Unable to renew shop session');}
    $_SESSION['shop_scope']=$base.'/shop/';$_SESSION['started']??=$now;$_SESSION['last']=$now;
    $_SESSION['cart']??=[];$_SESSION['cart_token']??=bin2hex(random_bytes(32));
}
function shop_cart_token_valid(mixed $given,string $expected): bool {return is_string($given)&&strlen($given)===64&&hash_equals($expected,$given);}
function shop_cart_key(string $kind,int $id,int $variant): string {return "$kind:$id:$variant";}
function shop_cart_identity(array $post): array {
    $kind=$post['kind']??null;$id=shop_detail_id($post['id']??null);$variant=shop_detail_id($post['variant']??null);
    if(!$id||!in_array($kind,['product','bundle'],true)||($kind==='product'&&!$variant)||($kind==='bundle'&&($post['variant']??'')!==''))throw new InvalidArgumentException('Choose a valid product option.');
    return ['kind'=>$kind,'id'=>$id,'variant'=>$variant];
}
function shop_cart_price_cents(mixed $raw): int {
    $s=(string)$raw;if(!preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',$s,$m))return 0;
    return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
}
function shop_cart_money(int $cents): string {return '$'.number_format(intdiv($cents,100)).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);}
function shop_cart_gst(int $cents): int {return intdiv($cents*15+50,100);}
function shop_cart_change(array $cart,string $action,array $post,callable $lookup): array {
    if($action==='clear')return [];
    if(!in_array($action,['add','update','remove'],true))throw new InvalidArgumentException('Invalid cart action.');
    $line=shop_cart_identity($post);$key=shop_cart_key($line['kind'],$line['id'],$line['variant']);
    if($action==='remove'){unset($cart[$key]);return $cart;}
    if($action==='update'&&!isset($cart[$key]))throw new InvalidArgumentException('This item is no longer in your cart.');
    $qty=shop_detail_quantity($post['qty']??null);if(!$qty)throw new InvalidArgumentException('Enter a whole quantity between 1 and 9,999.');
    if($action==='add')$qty+=(int)($cart[$key]['qty']??0);
    if($qty>9999)throw new InvalidArgumentException('Maximum quantity per option is 9,999.');
    if(!isset($cart[$key])&&count($cart)>=SHOP_CART_MAX_LINES)throw new InvalidArgumentException('Your cart has reached 50 different items.');
    $d=$lookup($line,$qty);
    if(!$d||!shop_cart_price_cents($d['selected']['retail']??null))throw new InvalidArgumentException('This option is unavailable for online ordering.');
    if($qty>(int)($cart[$key]['qty']??0)&&shop_stock_status(shop_cart_stock_rows($line,$d),$qty)==='restricted')throw new InvalidArgumentException('Insufficient stock for this quantity. Backorders are not permitted for this option. Reduce quantity or contact CGS.');
    $cart[$key]=$line+['qty'=>$qty];return $cart;
}
// Expand every cart line into underlying stock demand, including shared bundle components.
function shop_cart_stock_rows(array $line,array $detail): array {
    return $line['kind']==='bundle'?($detail['parts']??[]):[$detail['selected']??[]];
}
// Allocate indicative complete units in cart order, without reserving actual stock.
// Repeated bundle components and standalone SKUs share the same remaining stock.
function shop_cart_assessments(array $rows): array {
    $remaining=[];$partsByLine=[];$results=[];
    foreach($rows as $i=>$line){
        if(!$line['detail'])continue;
        $parts=shop_cart_stock_rows($line,$line['detail']);$combined=[];
        foreach($parts as $j=>$part){$id=(int)($part['id']??0);$units=(int)($part['part_quantity']??1);if($id<=0||$units<=0){$combined['invalid'.$j]=['supply_mode'=>null];continue;}
            if(isset($combined[$id]))$combined[$id]['part_quantity']+=$units;else $combined[$id]=array_replace($part,['part_quantity'=>$units]);
            $free=shop_detail_free($part);if($free!==null)$remaining[$id]=isset($remaining[$id])?min($remaining[$id],$free):$free;
        }
        $partsByLine[$i]=$combined;
    }
    foreach($rows as $i=>$line){
        if(!$line['detail']){$results[$i]=['status'=>'unavailable','available'=>null,'backorder'=>null,'shortage'=>null,'lead'=>null];continue;}
        $parts=$partsByLine[$i];foreach($parts as $id=>&$part)if(isset($remaining[$id])){$part['on_hand']=$remaining[$id];$part['reserved']=0;}unset($part);
        $a=shop_stock_assessment(array_values($parts),(int)$line['qty']);$results[$i]=$a;
        foreach($parts as $id=>$part)if(isset($remaining[$id]))$remaining[$id]=max(0,$remaining[$id]-($a['available']??0)*$part['part_quantity']);
    }
    return $results;
}
function shop_cart_stock(array $rows): array {return array_column(shop_cart_assessments($rows),'status');}
function shop_cart_summary(array $cart,callable $lookup): array {
    $rows=[];$ex=0;$count=0;$blocked=false;
    foreach($cart as $line){$qty=$line['qty'];$count+=$qty;$d=$lookup($line,$qty);$unit=$d?shop_cart_price_cents($d['selected']['retail']??null):0;
        $subtotal=$unit*$qty;$ex+=$subtotal;$blocked=$blocked||!$unit;
        $rows[]=$line+['detail'=>$d,'unit'=>$unit,'subtotal'=>$subtotal];
    }
    $assessments=shop_cart_assessments($rows);$enquiry=false;$backorder=false;$restricted=false;
    foreach($rows as $i=>&$row){$a=$assessments[$i];$status=$a['status'];$row['stock_status']=$status;$row['stock']=$a;$row['availability']=shop_stock_description($a);$restricted=$restricted||$status==='restricted';$enquiry=$enquiry||in_array($status,['custom','enquiry'],true);$backorder=$backorder||$status==='backorder';}unset($row);
    $gst=shop_cart_gst($ex);return ['rows'=>$rows,'count'=>$count,'ex'=>$ex,'gst'=>$gst,'total'=>$ex+$gst,'blocked'=>$blocked,'enquiry'=>$enquiry,'backorder'=>$backorder,'restricted'=>$restricted,'items_ready'=>!$blocked&&!$enquiry&&!$restricted&&$count>0];
}
