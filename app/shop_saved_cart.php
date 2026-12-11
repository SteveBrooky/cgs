<?php
declare(strict_types=1);
// Persistent cart data is server-side; the guest cookie is an opaque random capability.
// No customer details, session credentials, addresses or payment information are in the cookie.
function pc_token(mixed $v):bool{return is_string($v)&&preg_match('/\A[a-f0-9]{64}\z/',$v)===1;}
function pc_guest_key(string $base,bool $https):string{
 $token=$_COOKIE['CGSCART']??($_SESSION['pc_guest_token']??null);
 if(!pc_token($token))$token=bin2hex(random_bytes(32));
 $_SESSION['pc_guest_token']=$token;
 setcookie('CGSCART',$token,['expires'=>time()+30*86400,'path'=>$base.'/shop/','secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);
 return hash('sha256','guest:'.$token);
}
function pc_account_key(int $id):string{return hash('sha256','account:'.$id);}
function pc_lock(PDO $p,string $key):void{
 // Serialise different browser sessions using the same cart, including payment creation.
 // Connection-scoped locks survive the existing checkout's independent transactions.
 static $held=[];if(isset($held[$key]))return;
 $s=$p->prepare('SELECT GET_LOCK(?,5)');$s->execute([$key]);if((int)$s->fetchColumn()!==1)throw new RuntimeException('Cart temporarily busy.');
 $held[$key]=true;register_shutdown_function(static function()use($p,$key){try{$s=$p->prepare('SELECT RELEASE_LOCK(?)');$s->execute([$key]);}catch(Throwable $e){error_log('Unable to release cart lock');}});
}
function pc_normalise(array $lines):array{
 $out=[];foreach($lines as $line){if(!is_array($line))throw new RuntimeException('Invalid saved cart line');
  $k=$line['kind']??null;$i=$line['id']??null;$v=$line['variant']??null;$n=$line['qty']??null;
  if(!in_array($k,['product','bundle'],true)||!is_int($i)||$i<1||!is_int($v)||($k==='product'?$v<1:$v!==0)||!is_int($n)||$n<1||$n>9999)throw new RuntimeException('Invalid saved cart line');
  $key=shop_cart_key($k,$i,$v);if(isset($out[$key]))throw new RuntimeException('Duplicate saved cart line');
  $out[$key]=['kind'=>$k,'id'=>$i,'variant'=>$v,'qty'=>$n];
 }if(count($out)>SHOP_CART_MAX_LINES)throw new RuntimeException('Too many saved cart lines');return $out;
}
function pc_merge(array $saved,array $guest):array{
 $out=$saved;foreach($guest as $k=>$line){$qty=$line['qty']+($out[$k]['qty']??0);if($qty>9999)throw new InvalidArgumentException('Combined quantity exceeds 9,999. Choose one cart or reduce quantities first.');$out[$k]=$line;$out[$k]['qty']=$qty;}
 if(count($out)>SHOP_CART_MAX_LINES)throw new InvalidArgumentException('Combined cart exceeds 50 products. Choose one cart instead.');return $out;
}
function pc_read(PDO $p,string $key,?int $account):?array{
 $s=$p->prepare('SELECT * FROM cgs_shop_saved_carts WHERE cart_key=?');$s->execute([$key]);$r=$s->fetch(PDO::FETCH_ASSOC);if(!$r)return null;
 if(($r['account_id']===null?null:(int)$r['account_id'])!==$account)throw new RuntimeException('Saved cart owner mismatch');
 $r['lines']=pc_normalise(json_decode($r['cart_json'],true,512,JSON_THROW_ON_ERROR));$r['preview']=json_decode($r['preview_json'],true,512,JSON_THROW_ON_ERROR);return $r;
}
function pc_preview(array $lines,callable $lookup):array{
 $out=[];foreach(shop_cart_summary($lines,$lookup)['rows'] as $l)$out[shop_cart_key($l['kind'],$l['id'],$l['variant'])]=['unit'=>$l['unit'],'stock'=>$l['stock_status'],'available'=>$l['stock']['available']??null];return $out;
}
function pc_changes(array $old,array $new):string{
 $price=0;$stock=0;foreach($old as $key=>$v){if(!isset($new[$key]))continue;$n=$new[$key];if($v['unit']!==$n['unit'])$price++;if($v['stock']!==$n['stock']||$v['available']!==$n['available'])$stock++;}
 return ($price||$stock)?'Since saving this cart: '.$price.' item price(s) changed; '.$stock.' item availability assessment(s) changed. Review the current cart before checkout.':'';
}
function pc_write(PDO $p,string $key,?int $account,array $lines,array $preview,?string $payment):array{
 $lines=pc_normalise($lines);$old=pc_read($p,$key,$account);
 if($old&&$old['lines']===$lines&&$old['preview']==$preview&&$old['payment_key']===$payment)return $old;
 $s=$p->prepare('INSERT INTO cgs_shop_saved_carts(cart_key,account_id,cart_json,preview_json,payment_key) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE cart_json=VALUES(cart_json),preview_json=VALUES(preview_json),payment_key=VALUES(payment_key),revision=revision+1,updated_at=NOW()');
 $s->execute([$key,$account,json_encode(array_values($lines),JSON_THROW_ON_ERROR),json_encode((object)$preview,JSON_THROW_ON_ERROR),$payment]);return pc_read($p,$key,$account);
}
function pc_reset_checkout(array &$s):void{foreach(['checkout','checkout_form','checkout_notice','checkout_return','payment_active_key','payment_secret','payment_retries','completed_purchase','pc_pending_recovery'] as $k)unset($s[$k]);}
function pc_mark(array &$s,string $key,?array $row):void{$s['pc_owner']=$key;$s['pc_revision']=(int)($row['revision']??0);}
function pc_attach(PDO $p,string $key,?int $id,array &$s,?array $account,callable $lookup):array{
 $row=pc_read($p,$key,$id);$same=($s['pc_owner']??null)===$key;$version=(int)($row['revision']??0);$fresh=!$same||($s['pc_revision']??null)!==$version;
 // Existing sessions on installation: adopt their cart only if no saved cart exists.
 if(!$row&&!isset($s['pc_owner'])){if(!empty($s['cart']))$row=pc_write($p,$key,$id,$s['cart'],pc_preview($s['cart'],$lookup),$s['payment_active_key']??null);$fresh=false;}
 $priorPayment=$s['payment_active_key']??null;$payment=$row['payment_key']??null;
 if($fresh){pc_reset_checkout($s);unset($s['pc_prompt'],$s['cart_notice']);$s['cart']=$row['lines']??[];
  if($s['cart']){$s['cart_notice']=pc_changes($row['preview']??[],pc_preview($s['cart'],$lookup));if($id!==null)$s['pc_prompt']=true;}
  if($same)$s['cart_token']=bin2hex(random_bytes(32));
 }
 // A previously paid cart must never return to shopping, even if PHP died after payment.
 $blocked=false;$pr=$payment?cp_row($p,$payment):null;
 if($payment&&!$pr){$blocked=true;}
 if(($pr['status']??null)!=='pending')unset($s['pc_pending_recovery']);
 if($payment&&($pr['status']??null)==='pending'&&function_exists('pr_pending')&&($fresh||$priorPayment!==$payment||isset($s['pc_pending_recovery']))){
  if(pr_pending($p,$pr,$account)){$s['pc_pending_recovery']=$payment;unset($s['pc_prompt']);}else{$blocked=true;}
 }
 if($payment&&cl_authorised($pr)){
  unset($s['pc_pending_recovery']);
  $done=oo_one($p,'SELECT id FROM cgs_sales_orders WHERE payment_id=?',[$pr['id']]);
  if($done){$s['cart']=[];unset($s['pc_prompt']);pc_reset_checkout($s);$row=pc_write($p,$key,$id,[],[],null);$s['cart_notice']='Your previous purchase was recorded. The purchased cart has been cleared.';
   if($id!==null&&cl_can_review(cl_snapshot($p,$pr),$account))$s['completed_purchase']=['key'=>$payment,'id'=>(int)$done['id']];
  }else if(($id!==null&&cl_can_review(cl_snapshot($p,$pr),$account))||($id===null&&$priorPayment===$payment)){$s['payment_active_key']=$payment;unset($s['pc_prompt']);}
  else{$blocked=true;$s['cart']=[];unset($s['pc_prompt']);}
 }
 pc_mark($s,$key,$row);return ['row'=>$row,'blocked'=>$blocked,'fresh'=>$fresh];
}
function pc_save(PDO $p,string $key,?int $id,array &$s,callable $lookup,bool $refreshPreview=false):void{
 $old=pc_read($p,$key,$id);$lines=pc_normalise($s['cart']);$payment=$s['payment_active_key']??null;
 // Retain a pending/authorised pointer when another device has merely viewed the cart.
 if(!$payment&&$old&&$old['lines']===$lines&&!isset($s['completed_purchase']))$payment=$old['payment_key'];
 if(isset($s['completed_purchase'])&&!$lines)$payment=null;
 $preview=$refreshPreview||!$old||$old['lines']!==$lines?pc_preview($lines,$lookup):$old['preview'];
 $row=pc_write($p,$key,$id,$lines,$preview,$payment);pc_mark($s,$key,$row);
}

function pc_login(PDO $p,string $guestKey,array $account,array &$s,callable $lookup):bool{
 $id=(int)$account['id'];$key=pc_account_key($id);pc_lock($p,$key);
 $guest=pc_read($p,$guestKey,null);$saved=pc_read($p,$key,$id);
 // Keep the anonymous cart separate until the shopper chooses. Never merge silently.
 if($saved&&($saved['lines']||$saved['payment_key'])){
  $state=pc_attach($p,$key,$id,$s,$account,$lookup);
  if($state['blocked']||isset($s['payment_active_key'])||isset($s['completed_purchase'])||isset($s['pc_pending_recovery']))return true;
  if($s['cart']){$s['pc_prompt']=true;return true;}
 }
 $lines=$guest['lines']??[];
 $p->beginTransaction();try{$row=pc_write($p,$key,$id,$lines,pc_preview($lines,$lookup),null);if($guest)pc_write($p,$guestKey,null,[],[],null);$p->commit();}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 $s['cart']=$lines;pc_mark($s,$key,$row);
 unset($s['pc_prompt'],$s['payment_active_key'],$s['payment_secret'],$s['payment_retries'],$s['completed_purchase']);return false;
}
function pc_choose(PDO $p,string $key,int $id,string $guestKey,array &$s,string $choice,callable $lookup):void{
 if(empty($s['pc_prompt']))throw new InvalidArgumentException('There is no saved cart to recover.');
 $guest=pc_read($p,$guestKey,null);$g=$guest['lines']??[];
 // Guest carts containing an authorised payment must never be transferred or discarded.
 if(!empty($guest['payment_key'])&&cl_authorised(cp_row($p,$guest['payment_key'])))throw new InvalidArgumentException('A previous guest purchase requires review. Contact CGS.');
 $lines=match($choice){'saved_continue'=>$s['cart'],'saved_merge'=>pc_merge($s['cart'],$g),'saved_new'=>$g,default=>throw new InvalidArgumentException('Choose how to continue.')};
 $p->beginTransaction();try{$row=pc_write($p,$key,$id,$lines,pc_preview($lines,$lookup),null);if($guest)pc_write($p,$guestKey,null,[],[],null);$p->commit();}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 pc_reset_checkout($s);$s['cart']=$lines;unset($s['pc_prompt']);pc_mark($s,$key,$row);
 $s['cart_notice']='Cart restored. Review current prices and availability before checkout.';
}
function pc_render(array $cart,array $guest,string $token,string $url,?array $row,string $notice):void{?>
 <div class="placeholder"><h2>Welcome back — you have a saved cart</h2><p><?=e(count($cart))?> product lines · <?=e(array_sum(array_column($cart,'qty')))?> items<?php if(!empty($row['updated_at'])):?> · Saved <?=e(date('d/m/Y',strtotime($row['updated_at'])))?><?php endif;?></p>
 <?php $previous=0;$known=true;foreach($cart as $k=>$line){$u=$row['preview'][$k]['unit']??0;if(!$u)$known=false;$previous+=$u*$line['qty'];}if($known&&$cart):?><p>Previous cart value: <strong><?=e(shop_cart_money($previous+shop_cart_gst($previous)))?></strong> incl. GST, excluding delivery.</p><?php endif;?>
 <?php if($notice):?><p class="cart-notice" role="status"><?=e($notice)?></p><?php endif;?>
 <p>Prices, stock and purchasing permissions are checked again. No stock is reserved by a saved cart.</p>
 <?php if($guest):?><p>You also have <?=e(count($guest))?> product lines in your current guest cart. Choose which cart to use, or combine them.</p><?php endif;?>
 <form method="post" action="<?=e($url)?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><div class="checkout-actions"><button class="btn primary" name="action" value="saved_continue">Continue previous cart</button><?php if($guest):?><button class="btn secondary" name="action" value="saved_merge">Merge both carts</button><?php endif;?><button class="btn secondary" name="action" value="saved_new"><?=$guest?'Use current guest cart instead':'Start a new cart'?></button></div></form><p class="fine">Starting a new cart or choosing one cart replaces the other saved selection.</p></div>
 <?php
}
