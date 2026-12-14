<?php
declare(strict_types=1);
try {
    require __DIR__.'/../app/bootstrap.php';
    $https = cgs_https();
    cgs_security_headers($https,$config['environment']==='prod');
    if ($config['environment'] === 'prod' && !$https) { http_response_code(403); exit('HTTPS required.'); }
    if ($config['environment']==='prod' && ($config['shop_public_enabled']??false)!==true) { http_response_code(503); exit('The shop is not open yet.'); }
    cgs_shop_credentials($config);
    $base = $config['base_url'];
} catch (Throwable $ex) { error_log((string)$ex); http_response_code(503); exit('The shop is temporarily unavailable.'); }
header("Content-Security-Policy: default-src 'self'; style-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET','HEAD','POST'], true)) { header('Allow: GET, HEAD, POST'); http_response_code(405); exit('Method not allowed.'); }
if(!cgs_shop_query_valid($_GET)){http_response_code(400);exit('Invalid search or page parameters. Please shorten your search and try again.');}
$pages = ['home'=>'Home','products'=>'Shop','custom'=>'Custom branding','trade'=>'Trade accounts','contact'=>'Contact','account'=>'My account','cart'=>'Cart','detail'=>'Product details','checkout'=>'Checkout'];
$page = $_GET['page'] ?? 'home';
if (!is_string($page) || !isset($pages[$page])) { $page='not_found'; http_response_code(404); }
function shop_url(string $page='home'): string { global $base; return $base.'/shop/'.($page==='home'?'':'?page='.rawurlencode($page)); }
$asset = $base.'/assets';
require __DIR__.'/../app/shop_catalogue.php';
require __DIR__.'/../app/shop_product.php';
require __DIR__.'/../app/shop_cart.php';
require __DIR__.'/../app/shop_accounts.php';
require __DIR__.'/../app/shop_commercial.php';
require __DIR__.'/../app/shop_checkout.php';
require __DIR__.'/../app/shop_online_order.php';
require __DIR__.'/../app/shop_saved_cart.php';
require __DIR__.'/../app/shop_payment_recovery.php';
$account=null;$accountNotice='';$accountDraft=[];$linkReady=false;$tradePricing=false;$accountsEnabled=sa_enabled($config);
function shop_detail_url(string $kind,int $id): string {return shop_url('detail').'&'.http_build_query(['kind'=>$kind,'id'=>$id]);}
function shop_browse_url(array $params=[]): string {return shop_url('products').($params?'&'.http_build_query($params):'');}
$detail=null;$qty=1;$kind='product';$categories=[];$catalogue=null;$catalogue_error=false;$q=shop_search_term($_GET['q']??'');$category=shop_category_key($_GET['category']??'');
try {
    if(isset($_GET['image'])) {
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){http_response_code(405);exit;}
        $id=shop_detail_id($_GET['image']);if(!$id){http_response_code(404);exit;}if(isset($_GET['variant'])&&!shop_detail_id($_GET['variant'])){http_response_code(400);exit;}shop_image(shop_db(),(int)$id,shop_detail_id($_GET['variant']??null));
    }
    if(!isset($_GET['image'])) {
        shop_cart_start($base,$https);
        $wasSignedIn=isset($_SESSION['account_id']);
        if($accountsEnabled&&$wasSignedIn)$account=sa_current(shop_db(),$_SESSION);
        if($wasSignedIn&&!$account){$_SESSION['cart']=[];pc_reset_checkout($_SESSION);unset($_SESSION['pc_prompt'],$_SESSION['cart_notice'],$_SESSION['pc_pending_recovery']);}
        $tradePricing=sa_trade($account);
        $checkoutEnabled=in_array($config['environment'],['dev','test'],true);
        if(!$account&&isset($_SESSION['checkout'])&&($_SESSION['checkout']['identity']??'guest')!=='guest')unset($_SESSION['checkout']);
        $lookup=static fn(array $l,int $n):?array=>shop_detail(shop_db(),$l['kind'],$l['id'],$l['variant'],$n,$tradePricing);
        $pcEnabled=$checkoutEnabled; $pcState=null;$pcGuest=[];$pcPrompt=false;$pcBlocked=false;
        if($pcEnabled){
            $pcGuestKey=pc_guest_key($base,$https);pc_lock(shop_db(),$pcGuestKey);
            $pcId=$account?(int)$account['id']:null;$pcKey=$pcId===null?$pcGuestKey:pc_account_key($pcId);pc_lock(shop_db(),$pcKey);
            $pcPriorOwner=$_SESSION['pc_owner']??null;$pcPriorToken=$_SESSION['cart_token'];
            $pcState=pc_attach(shop_db(),$pcKey,$pcId,$_SESSION,$account,$lookup);$pcBlocked=$pcState['blocked'];
            if($pcState['fresh']&&$pcPriorOwner===$pcKey&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&in_array($page,['cart','checkout'],true)&&shop_cart_token_valid($_POST['cart_token']??null,$pcPriorToken)){
                $_SESSION['cart_notice']='Your cart changed in another browser or tab. Review the latest selection before continuing.';
                session_write_close();header('Location: '.shop_url('cart'),true,303);exit;
            }
            if(!empty($_SESSION['pc_pending_recovery'])&&!$pcBlocked){
                if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&$page!=='account'){
                    if($page==='cart'&&($_POST['action']??null)==='restart_payment'&&shop_cart_token_valid($_POST['cart_token']??null,$_SESSION['cart_token'])){
                        try{pr_restart(shop_db(),$pcKey,$pcId,$_SESSION,$account,$lookup);}catch(InvalidArgumentException $ex){$_SESSION['cart_notice']=$ex->getMessage();}
                        $_SESSION['cart_token']=bin2hex(random_bytes(32));
                    }
                    session_write_close();header('Location: '.shop_url('cart'),true,303);exit;
                }
                if($page==='checkout')$page='cart';
            }
            if($pcBlocked&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&$page!=='account'){session_write_close();header('Location: '.shop_url('cart'),true,303);exit;}
            if($pcBlocked&&$page==='checkout')$page='cart';
            if(!empty($_SESSION['pc_prompt'])&&$page==='checkout'&&!(($account&&($_GET['step']??null)==='latest'&&($_SERVER['REQUEST_METHOD']??'GET')==='GET'))){
                session_write_close();header('Location: '.shop_url('cart'),true,303);exit;
            }
        }
        if($page==='checkout'&&$checkoutEnabled)$_SESSION['checkout_return']=true;
        // Check the persisted payment before processing ANY cart/checkout mutation.
        $lockedPayment=$checkoutEnabled?cl_lookup(shop_db(),$_SESSION):null;
        // Recover an unchanged D2.3 checkout from before the session pointer existed.
        if($checkoutEnabled&&!$lockedPayment&&isset($_SESSION['payment_secret'],$_SESSION['checkout']['delivery_selection'])&&$_SESSION['cart']){
            $legacy=cp_quote($account,$_SESSION['checkout'],shop_cart_summary($_SESSION['cart'],$lookup),sds_get(shop_db()));
            if($legacy){$legacyKey=cp_key($_SESSION,$legacy);$legacyRow=cp_row(shop_db(),$legacyKey);if($legacyRow&&$legacyRow['status']==='pending')cl_track($_SESSION,$legacyKey);if(cl_authorised($legacyRow)){cl_track($_SESSION,$legacyKey);$lockedPayment=$legacyRow;}}
        }
        if($lockedPayment){
            $lockedQuote=cl_snapshot(shop_db(),$lockedPayment);
            if($page==='checkout'&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_POST['action']??'')==='complete_authorised'){
                if(!shop_cart_token_valid($_POST['cart_token']??null,$_SESSION['cart_token'])){http_response_code(403);exit('Invalid or expired purchase form.');}
                try{$oid=oo_record(shop_db(),$config,$lockedPayment,$lockedQuote,$account);oo_finish_session($_SESSION,$lockedPayment,$oid);$target='completed';}
                catch(Throwable $ex){error_log((string)$ex);$_SESSION['checkout_notice']='The purchase remains authorised. Contact CGS or retry recording this purchase; do not pay again.';$target='payment';}
                if($pcEnabled)pc_save(shop_db(),$pcKey,$pcId,$_SESSION,$lookup);
                session_write_close();header('Location: '.shop_url('checkout').'&step='.$target,true,303);exit;
            }
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&in_array($page,['cart','checkout'],true)){
                session_write_close();header('Location: '.shop_url('checkout'),true,303);exit;
            }
            if($page==='cart'){$page='checkout';}
        }
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&$page==='account'){
            if(!$accountsEnabled){http_response_code(403);exit('Online accounts are not open.');}
            if(!shop_cart_token_valid($_POST['cart_token']??null,$_SESSION['cart_token'])){http_response_code(403);exit('Invalid or expired account form.');}
            $flow=$_POST['action']??'';$failed=false;
            // A guest must resolve a previously authorised purchase before changing identity.
            if($pcEnabled&&!$account&&($pcBlocked||$lockedPayment||!empty($_SESSION['pc_pending_recovery']))){$_SESSION['account_notice']='A previous purchase requires review before signing in. Contact CGS if you cannot recover it.';session_write_close();header('Location: '.shop_url('cart'),true,303);exit;}
            $pcOldAccount=$account;$pcReturn=!empty($_SESSION['checkout_return']);$pcOldCheckout=$_SESSION['checkout']??null;
            try{
                if($flow==='open_link'){sa_link_open(shop_db(),$_POST,$_SESSION);unset($_SESSION['account_notice']);}
                else {$_SESSION['account_notice']=sa_post(shop_db(),$_POST,$_SESSION);unset($_SESSION['account_draft']);}
            }catch(InvalidArgumentException $e){$failed=true;$_SESSION['account_notice']=$e->getMessage();if($flow==='profile_save'){$_SESSION['account_draft']=[];foreach(['contact_name'=>200,'contact_phone'=>80,'contact_email'=>254,'customer_name'=>200,'contact_version'=>12,'customer_version'=>12] as $k=>$max){$val=$_POST[$k]??'';if(is_string($val)&&strlen($val)<=$max)$_SESSION['account_draft'][$k]=$val;}}if($flow==='address_save'){$_SESSION['account_draft']=[];foreach(['address_id'=>18,'row_version'=>18,'label'=>100,'recipient'=>200,'line1'=>200,'line2'=>200,'suburb'=>100,'city'=>100,'region'=>100,'postcode'=>4,'delivery_instructions'=>500,'billing'=>1,'delivery'=>1,'default_billing'=>1,'default_delivery'=>1] as $k=>$max){$val=$_POST[$k]??'';if(is_string($val)&&strlen($val)<=$max)$_SESSION['account_draft'][$k]=$val;}}if($flow==='register'){$_SESSION['account_draft']=[];foreach(['name'=>150,'email'=>254,'organisation'=>200,'phone'=>80] as $k=>$max){$val=$_POST[$k]??'';if(is_string($val)&&strlen($val)<=$max)$_SESSION['account_draft'][$k]=$val;}}}
            if($pcEnabled&&!$failed){
                if($flow==='signout'){unset($_SESSION['assisted_review_hash'],$_SESSION['pc_owner'],$_SESSION['pc_revision'],$_SESSION['pc_prompt'],$_SESSION['cart_notice'],$_SESSION['pc_pending_recovery']);}
                elseif(!$pcOldAccount&&isset($_SESSION['account_id'])&&($newAccount=sa_current(shop_db(),$_SESSION))){
                    $newLookup=static fn(array $l,int $n):?array=>shop_detail(shop_db(),$l['kind'],$l['id'],$l['variant'],$n,sa_trade($newAccount));
                    $review=pc_login(shop_db(),$pcGuestKey,$newAccount,$_SESSION,$newLookup);
                    if($review){$_SESSION['cart_token']=bin2hex(random_bytes(32));$destination=isset($_SESSION['completed_purchase'])?shop_url('checkout').'&step=completed':shop_url('cart');session_write_close();header('Location: '.$destination,true,303);exit;}
                    if($pcReturn){$_SESSION['checkout_return']=true;if($pcOldCheckout)$_SESSION['checkout']=$pcOldCheckout;}
                }
            }
            $_SESSION['cart_token']=bin2hex(random_bytes(32));
            if(in_array($flow,['signin','verify'],true)&&!$failed&&$checkoutEnabled&&!empty($_SESSION['checkout_return'])&&isset($_SESSION['account_id'])){co_resume_registration($_SESSION,sa_current(shop_db(),$_SESSION));unset($_SESSION['account_notice']);session_write_close();header('Location: '.shop_url('checkout'),true,303);exit;}
            if($flow==='signin'&&!$failed&&$accountsEnabled&&isset($_SESSION['account_id'],$_SESSION['assisted_review_hash'])){session_write_close();header('Location: '.$base.'/shop/assisted.php',true,303);exit;}
            if($flow==='open_link')$flow=$_POST['purpose']??'';
            if($flow==='profile_save')$flow='details';
            if($flow==='request_email'||($flow==='change_password'&&$failed))$flow='security';
            if($flow==='confirm_email'&&$failed)$flow='email_change';
            $addressRetry=$flow==='address_save'&&$failed&&is_string($_POST['address_id']??null)&&preg_match('/^(0|[1-9][0-9]{0,17})$/D',$_POST['address_id']) ? '&address='.rawurlencode($_POST['address_id']):'';
            if(in_array($flow,['address_save','address_remove'],true))$flow='addresses';
            $next=in_array($flow,['register','resend','forgot','verify','reset','activate','details','addresses','security','email_change'],true)?'&flow='.rawurlencode($flow):'';
            if(in_array($flow,['verify','reset','activate'],true)&&!$failed&&($_POST['action']??'')!=='open_link')$next='';
            if(in_array($flow,['verify','reset'],true)&&sa_link_for_flow($_SESSION,$flow))$next.='&step=password';
            session_write_close();header('Location: '.shop_url('account').$next.$addressRetry,true,303);exit;
        }
        $accountNotice=$_SESSION['account_notice']??'';if($page==='account'||$page==='trade'){$accountDraft=$_SESSION['account_draft']??[];unset($_SESSION['account_notice'],$_SESSION['account_draft']);}
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&$page==='checkout'){
            if(!$checkoutEnabled){http_response_code(403);exit('Checkout is not open.');}
            if(!shop_cart_token_valid($_POST['cart_token']??null,$_SESSION['cart_token'])){http_response_code(403);exit('Invalid or expired checkout form.');}
            $action=$_POST['action']??'';
            // Persist the pending request pointer before any action can authorise it.
            if($pcEnabled&&isset($_SESSION['payment_active_key']))pc_save(shop_db(),$pcKey,$pcId,$_SESSION,$lookup);
            try{$next=is_string($action)&&str_starts_with($action,'payment_')?cp_post(shop_db(),$config,$_POST,$_SESSION,$account,shop_cart_summary($_SESSION['cart'],$lookup)):co_post(shop_db(),$_POST,$_SESSION,$account,shop_cart_summary($_SESSION['cart'],$lookup));unset($_SESSION['checkout_form']);}
            catch(InvalidArgumentException $e){$_SESSION['checkout_notice']=$e->getMessage();$_SESSION['checkout_form']=co_form_draft($_POST);$next=in_array($action,['guest','register_guest'],true)?'details':($action==='delivery'||(is_string($action)&&str_starts_with($action,'payment_'))?'delivery':'addresses');}
            if($next==='account_confirm'){
                $next='payment';
                try{$pending=cp_row(shop_db(),$_SESSION['payment_active_key']);if(!$pending)throw new InvalidArgumentException('Account request missing.');$oid=oo_record(shop_db(),$config,$pending,cl_snapshot(shop_db(),$pending),$account,$_SESSION);$authorised=cp_row(shop_db(),$pending['checkout_key']);oo_finish_session($_SESSION,$authorised,$oid);$next='completed';}
                catch(Throwable $ex){if(!$ex instanceof InvalidArgumentException)error_log((string)$ex);$_SESSION['checkout_notice']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to record the account purchase. Review the request and retry.';}
            }
            if($action==='payment_resolve'&&($paid=cl_lookup(shop_db(),$_SESSION))){
                try{$oid=oo_record(shop_db(),$config,$paid,cl_snapshot(shop_db(),$paid),$account);oo_finish_session($_SESSION,$paid,$oid);$next='completed';}
                catch(Throwable $ex){error_log((string)$ex);$_SESSION['checkout_notice']='The purchase remains authorised. Contact CGS or retry recording this purchase; do not pay again.';}
            }
            if($pcEnabled)pc_save(shop_db(),$pcKey,$pcId,$_SESSION,$lookup);
            $_SESSION['cart_token']=bin2hex(random_bytes(32));session_write_close();
            header('Location: '.($next==='cart'?shop_url('cart'):($next==='register'?shop_url('account').'&flow=register':shop_url('checkout').'&step='.rawurlencode($next))),true,303);exit;
        }
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            if($page!=='cart'){http_response_code(405);exit('Method not allowed.');}
            if(!shop_cart_token_valid($_POST['cart_token']??null,$_SESSION['cart_token'])){http_response_code(403);exit('Invalid or expired cart form. Refresh the page and try again.');}
            $action=$_POST['action']??null;
            if($pcEnabled&&!empty($_SESSION['pc_prompt'])){
                try{if(!is_string($action)||!$pcId)throw new InvalidArgumentException('Choose how to resume your saved cart.');pc_choose(shop_db(),$pcKey,$pcId,$pcGuestKey,$_SESSION,$action,$lookup);}
                catch(InvalidArgumentException $ex){$_SESSION['cart_notice']=$ex->getMessage();}
                $_SESSION['cart_token']=bin2hex(random_bytes(32));session_write_close();header('Location: '.shop_url('cart'),true,303);exit;
            }
            try {
                if($action==='select'){
                    $line=shop_cart_identity($_POST);$n=shop_detail_quantity($_POST['qty']??null);
                    if(!$n)throw new InvalidArgumentException('Enter a valid quantity.');
                    $params=['kind'=>$line['kind'],'id'=>$line['id'],'qty'=>$n];
                    if($line['variant'])$params['variant']=$line['variant'];
                    session_write_close();header('Location: '.shop_url('detail').'&'.http_build_query($params),true,303);exit;
                }
                if(!is_string($action))throw new InvalidArgumentException('Invalid cart action.');
                $_SESSION['cart']=shop_cart_change($_SESSION['cart'],$action,$_POST,$lookup);
                co_cart_changed($_SESSION);
                $_SESSION['cart_token']=bin2hex(random_bytes(32));
                $_SESSION['cart_notice']='Cart updated.';
                if($pcEnabled)pc_save(shop_db(),$pcKey,$pcId,$_SESSION,$lookup,true);
            }catch(InvalidArgumentException $e){$_SESSION['cart_notice']=$e->getMessage();}
            session_write_close();header('Location: '.shop_url('cart'),true,303);exit;
        }
        if($accountsEnabled&&!$account&&$page==='account'&&($_GET['step']??null)==='password'&&in_array($_GET['flow']??null,['verify','reset'],true)){
            $link=sa_link_for_flow($_SESSION,$_GET['flow']);
            if($link){$linkReady=sa_link_context(shop_db(),$link['purpose'],$link['code'])===$link;if(!$linkReady)unset($_SESSION['account_link']);}
        }
        if($accountsEnabled&&$page==='account'&&($_GET['flow']??null)==='email_change')$linkReady=ss_email_ready(shop_db(),$_SESSION);
        $completedOrder=null;$latestPurchase=null;$pcPending=!empty($_SESSION['pc_pending_recovery']);
        if($checkoutEnabled&&$account&&!$lockedPayment&&!$pcBlocked&&in_array($page,['account','checkout'],true)&&($page==='account'||($_GET['step']??null)==='latest'))$latestPurchase=pr_latest(shop_db(),$account);
        if($page==='checkout'&&($_GET['step']??null)==='latest'&&$latestPurchase)$completedOrder=$latestPurchase;
        if($page==='checkout'&&$checkoutEnabled&&!$lockedPayment&&($_GET['step']??null)==='completed'&&isset($_SESSION['completed_purchase'])){
            $ref=$_SESSION['completed_purchase'];$pr=cp_row(shop_db(),$ref['key']);
            if(cl_authorised($pr)){$quote=cl_snapshot(shop_db(),$pr);if(cl_can_review($quote,$account)){$order=oo_one(shop_db(),'SELECT id FROM cgs_sales_orders WHERE payment_id=? AND id=?',[$pr['id'],$ref['id']]);if($order)$completedOrder=['quote'=>$quote,'payment'=>$pr,'id'=>(int)$order['id']];}}
        }
        if($pcEnabled){$pcPrompt=!empty($_SESSION['pc_prompt']);if($pcPrompt)$pcGuest=pc_read(shop_db(),$pcGuestKey,null)['lines']??[];}
        $cartCount=array_sum(array_column($_SESSION['cart'],'qty'));
        $cartToken=$_SESSION['cart_token'];$cartNotice=$_SESSION['cart_notice']??'';
        if($page==='cart'&&($_SERVER['REQUEST_METHOD']??'GET')==='GET')unset($_SESSION['cart_notice']);
        if($page==='checkout'&&$checkoutEnabled&&!$lockedPayment){$checkoutDraft=co_draft($_SESSION,$account);$checkoutNotice=$_SESSION['checkout_notice']??'';$checkoutForm=$_SESSION['checkout_form']??[];unset($_SESSION['checkout_notice']);$checkoutRows=sp_allowed($account)?sad_rows(shop_db(),(int)$account['customer_id']):[];$deliverySettings=sds_get(shop_db());$paymentContext=[];$_SESSION['payment_secret']??=bin2hex(random_bytes(32));$cartSummary=shop_cart_summary($_SESSION['cart'],$lookup);$pq=cp_quote($account,$checkoutDraft,$cartSummary,$deliverySettings);if($pq){$paymentContext=['quote'=>$pq,'methods'=>cp_methods($config,$account,$pq,shop_db()),'row'=>cp_row(shop_db(),cp_key($_SESSION,$pq))];}}
        $assistedReviewPending=$accountsEnabled&&isset($_SESSION['assisted_review_hash']);$hasCompletedPurchase=isset($_SESSION['completed_purchase']);$cartLines=$_SESSION['cart'];session_write_close();
        if(in_array($page,['cart','checkout'],true)&&empty($lockedPayment)&&!isset($cartSummary))$cartSummary=shop_cart_summary($cartLines,$lookup);
    }
    if(in_array($page,['home','products'],true))$categories=shop_categories(shop_db());
    if($page==='detail'){
        $id=shop_detail_id($_GET['id']??null);$kind=$_GET['kind']??'product';$variant=shop_detail_id($_GET['variant']??null);$qty=shop_detail_quantity($_GET['qty']??'1');
        if(!$id||!in_array($kind,['product','bundle'],true)||!$qty||(isset($_GET['variant'])&&!$variant)){http_response_code(400);exit('Invalid product selection.');}
        $detail=shop_detail(shop_db(),$kind,$id,$variant,$qty,$tradePricing);if(!$detail)http_response_code(404);
    }
    if($page==='products')$catalogue=shop_catalogue_rows(shop_db(),$q,$category,shop_page_number($_GET['p']??''),$tradePricing);
} catch(Throwable $ex){if(session_status()===PHP_SESSION_ACTIVE)session_abort();error_log((string)$ex);http_response_code(503);if(isset($_GET['image'])||($_SERVER['REQUEST_METHOD']??'GET')==='POST')exit('The shop is temporarily unavailable.');$catalogue_error=true;}

$title = $detail['product']['name'] ?? ($pages[$page] ?? 'Page not found');
$preview = $config['environment'] === 'prod' ? 'Shop preview · Checkout not yet open' : strtoupper($config['environment']).' · SHOP PREVIEW';
?>
<!doctype html>
<html lang="en-NZ"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="description" content="Coherent Golf Supplies — golf course, club and tournament supplies in New Zealand."><title><?=e($title)?> | Coherent Golf Supplies</title><link rel="icon" href="<?=e($asset)?>/brand/favicon.ico"><link rel="apple-touch-icon" href="<?=e($asset)?>/brand/apple-touch-icon.png"><link rel="stylesheet" href="<?=e($asset)?>/shop/shop.css?v=0.5.13-D3B.2B.4a"><script src="<?=e($asset)?>/shop/product.js?v=0.5.7" defer></script><script src="<?=e($asset)?>/shop/account.js?v=0.5.9.5" defer></script><script src="<?=e($asset)?>/shop/checkout.js?v=0.5.12.1-B2A" defer></script></head>
<body><a class="skip" href="#main">Skip to content</a><div class="preview"><?=e($preview)?></div>
<header class="header"><div class="wrap header-inner"><a class="logo" href="<?=e(shop_url())?>"><img src="<?=e($asset)?>/brand/cgs-white.png" alt="Coherent Golf Supplies" width="900" height="400"></a><div class="utility"><a href="<?=e(shop_url('account'))?>"><?= $account?'My account · signed in':'My account' ?></a><a class="cart" href="<?=e(shop_url(!empty($lockedPayment)?'checkout':'cart'))?>"><?php if(!empty($lockedPayment)):?>Review purchase<?php else:?>Cart <span><?=e($cartCount??0)?></span><?php endif;?></a></div></div><nav class="wrap nav" aria-label="Main navigation"><?php foreach(array_slice($pages,0,5,true) as $key=>$label):?><a href="<?=e(shop_url($key))?>" <?=$page===$key?'aria-current="page"':''?>><?=e($label)?></a><?php endforeach;?></nav></header>
<main id="main">
<?php if($tradePricing):?><div class="wrap account-price-note">Approved trade pricing applied where configured. Where no trade price is set, retail pricing applies.</div><?php endif;?>
<?php if($page==='home'):?>
<section class="hero"><div class="wrap hero-grid"><div class="hero-copy"><p class="eyebrow">NEW ZEALAND GOLF SUPPLY</p><h1>Supplied for<br>the game.</h1><p class="lead">Golf course, club and tournament supplies. From everyday essentials to custom branded products.</p><div class="actions"><a class="btn primary" href="<?=e(shop_url('products'))?>">Browse products <span aria-hidden="true">→</span></a><a class="btn outline" href="<?=e(shop_url('custom'))?>">Custom orders</a></div></div><div class="hero-art"><img src="<?=e($asset)?>/shop/course.svg" alt="Stylised golf green and yellow pin flag" width="700" height="540"></div></div></section>
<section class="wrap section"><div class="section-head"><div><p class="eyebrow">THE RANGE</p><h2>Shop by category</h2></div><a class="text-link" href="<?=e(shop_url('products'))?>">Explore the range →</a></div>
<?php if($catalogue_error):?><p>Our range is temporarily unavailable. Please try again later.</p><?php elseif(!$categories):?><p>Our product range is being prepared.</p><?php else:?><div class="category-grid"><?php foreach($categories as $cat):?><a class="category category-live" href="<?=e(shop_browse_url(['category'=>$cat['id']]))?>"><div class="category-copy"><h3><?=e($cat['name'])?></h3><p><?=e($cat['total'])?> <?=((int)$cat['total']===1?'product':'products')?></p><span class="text-link">Explore →</span></div></a><?php endforeach;?></div><?php endif;?></section>
<section class="wrap section custom-section"><div><p class="eyebrow">YOUR CLUB. YOUR BRAND.</p><h2>Make it yours.</h2><p>Custom embroidery, club logos and tournament branding. Create a distinctive look for your course or event.</p><a class="btn primary" href="<?=e(shop_url('custom'))?>">Explore custom branding →</a></div><div class="custom-art" aria-hidden="true"><span>YOUR<br>CLUB</span></div></section>
<?php elseif($page==='products'):?>
<section class="wrap section inner"><p class="eyebrow">THE RANGE</p><h1>Shop</h1>
<form method="get" action="<?=e($base)?>/shop/" class="shop-filters"><input type="hidden" name="page" value="products"><label>Search products<input type="search" name="q" maxlength="120" placeholder="e.g. solid flags, red flags" value="<?=e($q)?>"></label><label>Category<select name="category"><option value="">All categories</option><?php foreach($categories as $cat):?><option value="<?=e($cat['id'])?>" <?=(string)$cat['id']===$category?'selected':''?>><?=e($cat['name'])?></option><?php endforeach;?></select></label><button class="btn primary">Search</button><a class="text-link" href="<?=e(shop_url('products'))?>">Clear</a></form>
<?php if($catalogue_error):?><p>Our catalogue is temporarily unavailable. Please try again later.</p><?php else:?><p class="fine results-count"><?=e($catalogue['total'])?> matching <?=($catalogue['total']===1?'product':'products')?> · Retail prices in NZD</p>
<div class="product-grid"><?php foreach($catalogue['rows'] as $r):$price=shop_price_label($r);?><article class="product-card"><a href="<?=e(shop_detail_url($r['kind'],(int)$r['id']))?>"><img class="product-photo" loading="lazy" src="<?=e($r['has_image']?$base.'/shop/?image='.$r['id']:$asset.'/shop/no-photo.svg')?>" alt="<?=e($r['name'])?>"></a><div class="product-copy"><p class="eyebrow"><?=e($r['category'])?></p><h2><a href="<?=e(shop_detail_url($r['kind'],(int)$r['id']))?>"><?=e($r['name'])?></a></h2><p class="product-description"><?=e($r['description'])?></p><p class="fine"><?=($r['kind']==='bundle'?'Bundle / set':e($r['variants']).' '.((int)$r['variants']===1?'variant':'variants'))?></p><div class="product-price"><strong><?=e($price['main'])?></strong><small><?=e($price['secondary'])?></small></div><a class="btn primary detail-link" href="<?=e(shop_detail_url($r['kind'],(int)$r['id']))?>">View product →</a></div></article><?php endforeach;?></div>
<?php if(!$catalogue['total']):?><div class="placeholder"><h2>No matching products</h2><p>Try fewer words, a different product name or All categories.</p></div><?php endif;?><nav class="pagination" aria-label="Catalogue pages"><?php if($catalogue['page']>1):?><a class="text-link" href="<?=e(shop_browse_url(['q'=>$q,'category'=>$category,'p'=>$catalogue['page']-1]))?>">← Previous</a><?php endif;?><span>Page <?=e($catalogue['page'])?> of <?=e($catalogue['pages'])?></span><?php if($catalogue['page']<$catalogue['pages']):?><a class="text-link" href="<?=e(shop_browse_url(['q'=>$q,'category'=>$category,'p'=>$catalogue['page']+1]))?>">Next →</a><?php endif;?></nav><?php endif;?><p class="fine">Build your cart — checkout preview is available in TEST. Ordering and payment are not yet available.</p></section>
<?php elseif($page==='detail'):?>
<section class="wrap section inner"><a class="text-link" href="<?=e(shop_url('products'))?>">← Back to products</a>
<?php if(!$detail):?><div class="placeholder"><h1>Product unavailable</h1><p><?= $catalogue_error?'Please try again later.':'This product or option is not available.' ?></p></div><?php else:$p=$detail['product'];$selected=$detail['selected'];$price=$detail['price'];?>
<div class="detail-grid"><div class="detail-visual"><img src="<?=e($kind==='product'?$base.'/shop/?image='.$p['id'].'&variant='.$selected['id']:$asset.'/shop/no-photo.svg')?>" alt="<?=e($selected['name'])?>"></div><div class="detail-copy"><p class="eyebrow"><?=e($p['category'])?></p><h1><?=e($p['name'])?></h1><p class="detail-description"><?=e($p['description'])?></p>
<form method="post" action="<?=e(shop_url('cart'))?>" class="detail-form" id="product-selection"><input type="hidden" name="cart_token" value="<?=e($cartToken??'')?>"><input type="hidden" name="kind" value="<?=e($kind)?>"><input type="hidden" name="id" value="<?=e($p['id'])?>">
<?php if($detail['variants']):?><label>Choose product option<select name="variant" id="product-variant"><?php foreach($detail['variants'] as $v):?><option value="<?=e($v['id'])?>" <?=((int)$v['id']===(int)$selected['id']?'selected':'')?>><?=e(shop_detail_options($v).' — '.$v['name'].' ('.$v['sku'].')')?></option><?php endforeach;?></select></label><?php endif;?>
<p class="fine">SKU: <?=e($selected['sku'])?></p><div class="detail-price"><strong><?=e($price['unit'])?></strong><small><?=e($price['ex'])?></small></div><p class="availability"><?=e($detail['availability'])?></p><p class="fine">Indicative for the selected quantity, based on stock not yet reserved. Existing unallocated orders may take priority; availability is not guaranteed.</p>
<label>Quantity<input type="number" name="qty" min="1" max="9999" step="1" required value="<?=e($qty)?>"></label><button class="btn secondary" id="update-selection" name="action" value="select" type="submit">Update selection</button>
<?php if(shop_cart_price_cents($selected['retail']??null)&&isset($cartToken)):?><button class="btn primary" name="action" value="add" type="submit">Add to cart</button><?php endif;?>
<?php if($price['total']!==''):?><p class="detail-total">Indicative total for <?=e($qty)?>: <strong><?=e($price['total'])?></strong></p><?php endif;?></form>
<?php if(!empty($detail['parts'])):?><h2>Included in this set</h2><ul><?php foreach($detail['parts'] as $part):?><li><?=e($part['name'])?> × <?=e($part['part_quantity'])?></li><?php endforeach;?></ul><?php endif;?>
<p class="fine">Checkout preview is available for eligible items. No order or payment is taken yet.</p><a class="text-link" href="<?=e(shop_url('custom'))?>">Custom branding enquiries →</a></div></div><?php endif;?></section>
<?php elseif($page==='cart'):?>
<section class="wrap section inner"><p class="eyebrow">YOUR SELECTION</p><h1>Shopping cart</h1>
<?php if(!empty($hasCompletedPurchase)&&empty($pcBlocked)&&empty($pcPending)):?><p><a class="btn secondary" href="<?=e(shop_url('checkout').'&step=completed')?>">Review previous purchase confirmation</a></p><?php endif;?>
<?php if(!empty($pcBlocked)):?><div class="placeholder"><h2>Previous purchase requires review</h2><p>A prior purchase cannot be safely recovered in this session. Do not pay again. Contact CGS for assistance reviewing it.</p></div><?php elseif(!empty($pcPending)&&!$catalogue_error):?><?php pr_render_pending($cartToken,$cartNotice);?><?php elseif(!empty($pcPrompt)&&!$catalogue_error):?><?php pc_render($cartLines,$pcGuest,$cartToken,shop_url('cart'),$pcState['row']??null,$cartNotice);?><?php else:?>
<?php if(!empty($cartNotice)):?><p class="cart-notice" role="status"><?=e($cartNotice)?></p><?php endif;?>
<?php if($catalogue_error||!isset($cartSummary)):?><p>Your cart is temporarily unavailable. Please try again later.</p><?php elseif(!$cartSummary['rows']):?><div class="placeholder"><h2>Your cart is empty</h2><a class="btn primary" href="<?=e(shop_url('products'))?>">Browse products</a></div><?php else:?>
<div class="cart-layout"><div class="cart-lines"><?php foreach($cartSummary['rows'] as $line):$d=$line['detail'];?><article class="cart-line"><img loading="lazy" src="<?=e($d&&$line['kind']==='product'?$base.'/shop/?image='.$line['id'].'&variant='.$line['variant']:$asset.'/shop/no-photo.svg')?>" alt=""><div><h2><?php if($d):?><a href="<?=e(shop_detail_url($line['kind'],$line['id']).($line['variant']?'&variant='.$line['variant']:''))?>"><?=e($d['product']['name'])?></a><?php else:?>Unavailable item<?php endif;?></h2><?php if($d):?><p><?=e($d['selected']['name'])?> · <?=e($d['selected']['sku'])?></p><p class="fine"><?=e($line['availability'])?></p><?php endif;?><p><?= $line['unit']?e(shop_cart_money($line['unit']).' ex GST per unit'):'No longer priced for online purchase' ?></p>
<form method="post" action="<?=e(shop_url('cart'))?>" class="cart-controls"><input type="hidden" name="cart_token" value="<?=e($cartToken)?>"><input type="hidden" name="kind" value="<?=e($line['kind'])?>"><input type="hidden" name="id" value="<?=e($line['id'])?>"><input type="hidden" name="variant" value="<?=e($line['variant']?:'')?>"><label>Quantity <input type="number" min="1" max="9999" step="1" name="qty" value="<?=e($line['qty'])?>" required></label><button class="btn secondary" name="action" value="update" <?=$line['unit']?'':'disabled'?>>Update</button><button class="text-link cart-remove" name="action" value="remove" formnovalidate>Remove</button></form></div><strong><?= $line['unit']?e(shop_cart_money($line['subtotal'])):'—' ?></strong></article><?php endforeach;?></div>
<aside class="cart-summary"><h2>Order summary</h2><dl><dt>Subtotal ex GST</dt><dd><?=e(shop_cart_money($cartSummary['ex']))?></dd><dt>GST (15%)</dt><dd><?=e(shop_cart_money($cartSummary['gst']))?></dd><dt>Subtotal incl. GST</dt><dd><strong><?=e(shop_cart_money($cartSummary['total']))?></strong></dd></dl><?php if($cartSummary['blocked']):?><p>Some items are unavailable or unpriced and excluded from these totals. Remove them before checkout.</p><?php endif;?><?php if($cartSummary['enquiry']):?><p>Some items require an availability or custom-order enquiry. Contact CGS before purchasing these items.</p><?php endif;?><?php if($cartSummary['restricted']):?><p>Checkout is unavailable because one or more items do not permit backorders. Reduce quantities, remove the items or contact CGS.</p><?php endif;?><?php if($cartSummary['backorder']):?><p>Some items require supplier ordering or backorder. See each item for indicative quantities and timing; stock is not reserved.</p><?php endif;?><h3>Purchasing arrangements</h3><p><?=e(shop_credit_message(shop_credit_preview($account,$cartSummary)))?></p><p class="fine">Delivery charges are not included. Prices and availability will be rechecked before checkout. Stock is not reserved by your cart.</p><?php if(!empty($checkoutEnabled)&&$cartSummary['items_ready']):?><a class="btn primary" href="<?=e(shop_url('checkout'))?>">Checkout</a><?php else:?><button class="btn primary" disabled>Checkout unavailable</button><?php endif;?><?php if(!$account&&$accountsEnabled):?><p><a href="<?=e(shop_url('account').'&flow=register')?>">Create an account for future purchases</a> · <a href="<?=e(shop_url('account'))?>">Sign in</a></p><?php endif;?><form method="post" action="<?=e(shop_url('cart'))?>"><input type="hidden" name="cart_token" value="<?=e($cartToken)?>"><button class="text-link cart-remove" name="action" value="clear">Empty cart</button></form></aside></div><a class="text-link" href="<?=e(shop_url('products'))?>">← Continue shopping</a><?php endif;?><?php endif;?></section>
<?php elseif($page==='checkout'):?>
<?php if(!empty($completedOrder)&&!$catalogue_error)cl_render($completedOrder['quote'],$completedOrder['payment'],$account,$completedOrder['id']);elseif(!empty($lockedPayment)&&!$catalogue_error&&isset($lockedQuote))cl_render($lockedQuote,$lockedPayment,$account,null,$cartToken??'',$_SESSION['checkout_notice']??'');elseif(!empty($checkoutEnabled)&&!$catalogue_error&&isset($checkoutDraft,$cartSummary,$cartToken))co_render($account,$checkoutDraft,$checkoutRows,$cartSummary,$cartToken,$checkoutNotice,$checkoutForm,$deliverySettings,$paymentContext??[]);else echo '<section class="wrap section"><p>Checkout is not open.</p></section>'; ?>
<?php elseif(in_array($page,['account','trade'],true)&&$accountsEnabled):?>
<section class="wrap section inner"><p class="eyebrow">COHERENT GOLF SUPPLIES</p><h1><?=e($title)?></h1><?php if(!empty($assistedReviewPending)):?><p><a class="btn secondary" href="<?=e($base.'/shop/assisted.php')?>">Return to prepared order review</a></p><?php endif;?><?php if(!empty($latestPurchase)):?><p><a class="btn secondary" href="<?=e(shop_url('checkout').'&step=latest')?>">Review latest purchase confirmation</a></p><?php endif;?><?php if(!empty($lockedPayment)||!empty($pcPending)):?><p><a class="btn secondary" href="<?=e(shop_url('cart'))?>">Review interrupted purchase</a></p><?php endif;?><?php if(isset($cartToken)&&!$catalogue_error)sa_public_render($account,$cartToken,$accountNotice,$page==='trade',$accountDraft,$linkReady);else echo '<p>Account service temporarily unavailable.</p>';?></section>
<?php else:?>
<section class="wrap section inner"><p class="eyebrow">COHERENT GOLF SUPPLIES</p><h1><?=e($title)?></h1><?php
$content = [
'products'=>['Discover our range','Golf flags, flag sets and custom branded products. The live catalogue, search and stock information will be connected in the next development stage.'],
'custom'=>['Make it yours.','Custom flags, embroidery, club logos and tournament branding. Online enquiry submission is not yet available.'],
 'trade'=>['Trade purchasing','Contact CGS directly to discuss trade pricing and approved account purchasing. Commercial arrangements are agreed with CGS.'],
 'contact'=>['Get in touch','The contact page is being prepared. Confirmed contact details will be added before launch.'],
 'account'=>['Your CGS account','Customer registration, sign-in, order history and tracking are not yet available. Staff should use the separate staff workspace.'],
 'not_found'=>['Page not found','The requested page is not available.']]; [$heading,$copy]=$content[$page];?>
<div class="placeholder"><h2><?=e($heading)?></h2><p><?=e($copy)?></p><a class="btn primary" href="<?=e(shop_url())?>">Return to home</a></div></section>
<?php endif;?></main>
<footer><div class="wrap footer-grid"><div><img src="<?=e($asset)?>/brand/cgs-white.png" alt="Coherent Golf Supplies" width="900" height="400"><p>Supplied for the game.</p></div><div><h2>Explore</h2><a href="<?=e(shop_url('products'))?>">Shop</a><a href="<?=e(shop_url('custom'))?>">Custom branding</a><a href="<?=e(shop_url('trade'))?>">Trade accounts</a></div><div><h2>Support</h2><a href="<?=e(shop_url('contact'))?>">Contact</a><a href="<?=e(shop_url('account'))?>">My account</a><a href="<?=e($base)?>/index.php?page=login">Staff login</a></div></div><div class="wrap footer-bottom">Coherent Golf Supplies · New Zealand</div></footer></body></html>
