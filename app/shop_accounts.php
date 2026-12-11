<?php
declare(strict_types=1);
require_once __DIR__.'/shop_mail.php';
require_once __DIR__.'/shop_profile.php';
require_once __DIR__.'/shop_security.php';
// Preview only: production requires separate authentication credentials and deployment review.
function sa_enabled(array $config): bool {return in_array($config['environment']??'', ['dev','test'],true);}
function sa_email(mixed $v): string {
 if(!is_string($v)||strlen($v)>254||!filter_var(trim($v),FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Enter a valid email address.');
 return strtolower(trim($v));
}
function sa_text(mixed $v,int $max,bool $required=false): string {
 if(!is_string($v)||strlen($v)>$max||preg_match('//u',$v)!==1||preg_match('/[\x00-\x1f\x7f]/',$v)||($required&&trim($v)===''))throw new InvalidArgumentException('Check your name and organisation.');return trim($v);
}
function sa_password(mixed $v): bool {return is_string($v)&&strlen($v)>=12&&strlen($v)<=72&&!str_contains($v,"\0");}
function sa_code_valid(mixed $v): bool {return is_string($v)&&preg_match('/^[a-f0-9]{48}$/D',$v)===1;}
function sa_trade(?array $a): bool {return sp_allowed($a)&&($a['pricing_entitlement']??null)==='trade';}
function sa_credit(?array $a): bool {return sp_allowed($a)&&($a['payment_arrangement']??null)==='account'&&!empty($a['contact_is_primary'])&&!empty($a['credit_approved_at'])&&in_array((string)($a['credit_terms']??''),['7','14','30','20th'],true)&&((float)($a['credit_limit']??0)>0)&&empty($a['credit_on_hold']);}
function sa_payment_label(?array $a): string {
    if(sa_credit($a))return 'Approved account terms — available credit must be checked at checkout';
    if(sp_allowed($a)&&($a['payment_arrangement']??null)==='account'&&!empty($a['credit_on_hold']))return 'Account purchasing on hold — payment with order';
    if(sp_allowed($a)&&($a['payment_arrangement']??null)==='deposit')return 'Deposit and balance — contact CGS';
    return 'Payment with order';
}
function sa_rate(PDO $p,string $email,string $action): bool {
 // Bound both address and identity; count all attempts, including successful ones.
 $keys=[hash('sha256','ip:'.($_SERVER['REMOTE_ADDR']??'unknown')),hash('sha256','email:'.$action.':'.$email)];
 $ok=true;foreach($keys as $i=>$key){
 $s=$p->prepare('INSERT INTO cgs_shop_auth_limits(attempt_key,attempts,window_start) VALUES (?,1,NOW()) ON DUPLICATE KEY UPDATE attempts=IF(window_start < NOW()-INTERVAL 15 MINUTE,1,attempts+1),window_start=IF(window_start < NOW()-INTERVAL 15 MINUTE,NOW(),window_start)');$s->execute([$key]);
 $s=$p->prepare('SELECT attempts FROM cgs_shop_auth_limits WHERE attempt_key=?');$s->execute([$key]);if((int)$s->fetchColumn()>($i===0?30:8))$ok=false;
 }return $ok;
}
function sa_current(PDO $p,array &$session,bool $lock=false): ?array {
 if(!isset($session['account_id'],$session['account_version']))return null;
 $s=$p->prepare("SELECT a.id,a.email,COALESCE(t.name,a.name) AS name,COALESCE(c.name,a.organisation) AS organisation,a.trade_requested,a.status,a.auth_version,c.id AS customer_id,t.id AS contact_id,a.contact_credit_allowed,a.email_verified_at,t.is_primary AS contact_is_primary,c.credit_limit,c.row_version AS customer_version,t.row_version AS contact_version,t.phone AS contact_phone,t.email AS contact_email,c.status AS customer_status,c.pricing_entitlement,c.payment_arrangement,c.credit_on_hold,c.credit_approved_at,c.credit_terms FROM cgs_shop_accounts a LEFT JOIN cgs_customer_contacts t ON t.id=a.contact_id AND t.customer_id=a.customer_id AND t.active=1 LEFT JOIN cgs_customers c ON c.id=t.customer_id AND c.system_key IS NULL WHERE a.id=? AND a.status='active' AND (a.contact_id IS NULL OR t.id IS NOT NULL)".($lock?" FOR UPDATE":""));$s->execute([$session['account_id']]);$a=$s->fetch();
 if(!$a||(int)$a['auth_version']!==(int)$session['account_version']){unset($session['account_id'],$session['account_version']);return null;}return $a;
}
// Link secrets arrive by CSRF-protected POST from the URL fragment, not a URL query.
function sa_link_context(PDO $p,string $purpose,mixed $code): ?array {
 if(!in_array($purpose,['verify','reset'],true)||!sa_code_valid($code))return null;
 $sql=$purpose==='verify'?"SELECT email FROM cgs_shop_accounts WHERE status='pending' AND verification_hash=? AND verification_expires>NOW() LIMIT 2":"SELECT email FROM cgs_shop_accounts WHERE status='active' AND reset_hash=? AND reset_expires>NOW() LIMIT 2";
 $s=$p->prepare($sql);$s->execute([hash('sha256',$code)]);$rows=$s->fetchAll(PDO::FETCH_COLUMN);
 return count($rows)===1&&is_string($rows[0])?['purpose'=>$purpose,'email'=>$rows[0],'code'=>$code]:null;
}
function sa_link_open(PDO $p,array $post,array &$session): void {
 if(($post['purpose']??null)==='email_change'){ss_open_email($p,$post,$session);return;}
 unset($session['account_link']);
 if(isset($session['account_id']))throw new InvalidArgumentException('Sign out before opening an account link.');
 $purpose=$post['purpose']??null;
 if(!is_string($purpose)||!sa_rate($p,'link:'.($_SERVER['REMOTE_ADDR']??'unknown'),'open_link'))throw new InvalidArgumentException('Unable to open this link. Request a new email or try again later.');
 $link=sa_link_context($p,$purpose,$post['code']??null);
 if(!$link)throw new InvalidArgumentException('Invalid or expired link. Request a new email.');
 $session['account_link']=$link;
}
function sa_link_for_flow(array $session,string $flow): ?array {
 $link=$session['account_link']??null;
 return is_array($link)&&in_array($flow,['verify','reset'],true)&&($link['purpose']??null)===$flow&&sa_code_valid($link['code']??null)&&is_string($link['email']??null)?$link:null;
}
function sa_post(PDO $p,array $post,array &$session): string {
 $action=$post['action']??null;
 if($action==='change_password')return ss_change_password($p,$post,$session);
 if($action==='request_email')return ss_request_email($p,$post,$session);
 if($action==='confirm_email')return ss_confirm_email($p,$post,$session);
 if(in_array($action,['address_save','address_remove'],true))return sad_save($p,$post,$session);
 if($action==='profile_save')return sp_save($p,$post,$session);
 if($action==='signout') {unset($session['checkout'],$session['checkout_form'],$session['checkout_notice'],$session['checkout_return'],$session['account_id'],$session['account_version'],$session['account_link'],$session['email_change_link'],$session['payment_active_key'],$session['payment_secret'],$session['payment_retries'],$session['completed_purchase']);$session['cart']=[];if(!session_regenerate_id(true))throw new RuntimeException('Session renewal failed');return 'Signed out.';}
 if(isset($session['account_id']))throw new InvalidArgumentException('Sign out before changing accounts.');
 if(in_array($action,['verify','reset'],true)){
  $link=sa_link_for_flow($session,$action);
  if(!$link)throw new InvalidArgumentException('Open the link in your email first.');
  $post['email']=$link['email'];$post['code']=$link['code'];
 }
 $email=sa_email($post['email']??null);
 if(!is_string($action)||!in_array($action,['register','resend','verify','forgot','reset','activate','signin'],true))throw new InvalidArgumentException('Invalid account action.');
 if(!sa_rate($p,$email,$action))throw new InvalidArgumentException('Too many attempts. Please try again later.');
 if($action==='register'){
  $name=sa_text($post['name']??null,150,true);$org=sa_text($post['organisation']??'',200);$phone=sa_text($post['phone']??'',80);
  $s=$p->prepare('INSERT INTO cgs_shop_accounts(email,name,organisation,phone) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE id=id');$s->execute([$email,$name,$org,$phone]);
 }
 if(in_array($action,['register','resend','forgot'],true)){
  $purpose=$action==='forgot'?'reset':'verify';$code=bin2hex(random_bytes(24));
  if($purpose==='verify'){$s=$p->prepare("UPDATE cgs_shop_accounts SET verification_hash=?,verification_expires=NOW()+INTERVAL 24 HOUR WHERE email=? AND status='pending' AND (verification_expires IS NULL OR verification_expires < NOW()+INTERVAL 1439 MINUTE)");}
  else{$s=$p->prepare("UPDATE cgs_shop_accounts SET reset_hash=?,reset_expires=NOW()+INTERVAL 30 MINUTE WHERE email=? AND status='active' AND (reset_expires IS NULL OR reset_expires < NOW()+INTERVAL 29 MINUTE)");}
  $s->execute([hash('sha256',$code),$email]);if($s->rowCount()===1)sm_account_email($p,$GLOBALS['config'],$purpose,$email,$code);
  return 'If eligible, an email will be sent. Check your inbox and spam folder. You can request another message after one minute.';
 }
 if(in_array($action,['verify','reset'],true)){
  $code=$post['code']??null;$pw=$post['password']??null;
  if(!sa_code_valid($code)||!sa_password($pw)||$pw!==($post['confirm']??null))throw new InvalidArgumentException('Enter matching passwords of 12–72 bytes.');
  $hash=password_hash($pw,PASSWORD_DEFAULT);$digest=hash('sha256',$code);
  if($action==='reset'){
   $s=$p->prepare("UPDATE cgs_shop_accounts SET password_hash=?,email_verified_at=COALESCE(email_verified_at,NOW()),reset_hash=NULL,reset_expires=NULL,activation_hash=NULL,activation_expires=NULL,pending_email=NULL,email_change_hash=NULL,email_change_expires=NULL,auth_version=auth_version+1 WHERE email=? AND status='active' AND reset_hash=? AND reset_expires>NOW()");$s->execute([$hash,$email,$digest]);
   if($s->rowCount()!==1){unset($session['account_link']);throw new InvalidArgumentException('Invalid or expired recovery details. Request a new email.');}
   unset($session['account_link']);
   sm_send($p,$GLOBALS['config'],'password_changed',$email,'Your CGS password was changed',"Your password has been changed. Contact CGS if you did not make this change.\n");return 'Password changed. Sign in with your new password.';
  }
  $p->beginTransaction();try{
   $s=$p->prepare("SELECT id,name,organisation,phone,customer_id,contact_id,auth_version FROM cgs_shop_accounts WHERE email=? AND status='pending' AND verification_hash=? AND verification_expires>NOW() FOR UPDATE");$s->execute([$email,$digest]);$a=$s->fetch();if(!$a){unset($session['account_link']);throw new InvalidArgumentException('Invalid or expired verification details. Request a new email.');}
   // Do not grant access to a pre-existing master on the strength of an email match.
   $cid=$a['customer_id'];$tid=$a['contact_id'];if(!$cid){[$cid,$tid]=sa_create_master($p,$a,$email);}
   $s=$p->prepare("UPDATE cgs_shop_accounts SET customer_id=?,contact_id=?,password_hash=?,status='active',email_verified_at=NOW(),verification_hash=NULL,verification_expires=NULL,activation_hash=NULL,activation_expires=NULL,auth_version=auth_version+1 WHERE id=?");$s->execute([$cid,$tid,$hash,$a['id']]);$p->commit();unset($session['account_link']);
  }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();throw $ex;}
  sa_start_authenticated_session($session,(int)$a['id'],(int)$a['auth_version']+1);
  sm_send($p,$GLOBALS['config'],'welcome',$email,'Welcome to Coherent Golf Supplies',"Your online account is active.\n");return 'Email verified. Your account is active and you are signed in.';
 }
 if($action==='activate'){
  $code=$post['code']??null;$pw=$post['password']??null;
  if(!sa_code_valid($code)||!sa_password($pw)||$pw!==($post['confirm']??null))throw new InvalidArgumentException('Check your activation code and matching 12–72 byte passwords.');
  $hash=password_hash($pw,PASSWORD_DEFAULT);
  $s=$p->prepare("UPDATE cgs_shop_accounts SET password_hash=?,status='active',activation_hash=NULL,activation_expires=NULL,auth_version=auth_version+1 WHERE email=? AND status='invited' AND activation_hash=? AND activation_expires>NOW()");$s->execute([$hash,$email,hash('sha256',$code)]);
  if($s->rowCount()!==1)throw new InvalidArgumentException('Invalid or expired activation details. Contact CGS.');return 'Account activated. You can now sign in.';
 }
 if($action==='signin'){
  $pw=$post['password']??null;if(!sa_password($pw))throw new InvalidArgumentException('Unable to sign in. Check your details.');
  $s=$p->prepare("SELECT a.id,a.password_hash,a.auth_version FROM cgs_shop_accounts a LEFT JOIN cgs_customer_contacts t ON t.id=a.contact_id AND t.customer_id=a.customer_id AND t.active=1 WHERE a.email=? AND a.status='active' AND (a.contact_id IS NULL OR t.id IS NOT NULL)");$s->execute([$email]);$a=$s->fetch();
  $ok=password_verify($pw,$a['password_hash']??'$2y$12$LQv3c1yqBWEsKn6gZtP1ueHjYzF3sK9oO2wZbAyQmBTehMvQXwL8O');
  if(!$a||!$ok)throw new InvalidArgumentException('Unable to sign in. Check your details.');
  sa_repair_unlinked($p,(int)$a['id'],(int)$a['auth_version']);
  $p->prepare('DELETE FROM cgs_shop_auth_limits WHERE attempt_key=?')->execute([hash('sha256','email:signin:'.$email)]);sa_start_authenticated_session($session,(int)$a['id'],(int)$a['auth_version']);return 'Signed in.';
 }
 throw new InvalidArgumentException('Invalid account action.');
}
function sa_start_authenticated_session(array &$session,int $id,int $version): void {
 if(!session_regenerate_id(true))throw new RuntimeException('Session renewal failed');
 unset($session['account_link'],$session['email_change_link']);
 $session['account_id']=$id;$session['account_version']=$version;
}
function sa_create_master(PDO $p,array $a,string $email): array {
 $name=$a['organisation']!==''?$a['organisation']:$a['name'];
 // Always create an independent retail master. Organisation names and emails confer no existing-customer access.
 $s=$p->prepare("SELECT id FROM cgs_customer_types WHERE name='Retail customer' AND active=1");$s->execute();$type=$s->fetchColumn();if(!$type)throw new RuntimeException('Retail customer type unavailable.');
 $p->prepare('INSERT INTO cgs_customers(customer_type_id,name,email,phone,pricing_entitlement,payment_arrangement,created_by,updated_by) VALUES (?,?,?,?,\'retail\',\'prepaid\',NULL,NULL)')->execute([$type,$name,$email,$a['phone']?:null]);$cid=(int)$p->lastInsertId();
 $p->prepare('INSERT INTO cgs_customer_contacts(customer_id,name,email,phone,is_primary) VALUES (?,?,?,?,1)')->execute([$cid,$a['name'],$email,$a['phone']?:null]);$tid=(int)$p->lastInsertId();$p->prepare("INSERT INTO audit_events(user_id,event_type,details) VALUES (NULL,'customer_self_registered',?)")->execute(['Customer '.$cid]);return [$cid,$tid];
}
// Repair only legacy verified, independently registered accounts after successful authentication.
function sa_repair_unlinked(PDO $p,int $id,int $version): void {
 $p->beginTransaction();try{
  $s=$p->prepare("SELECT id,email,name,organisation,phone,customer_id,contact_id,email_verified_at,auth_version,status FROM cgs_shop_accounts WHERE id=? FOR UPDATE");$s->execute([$id]);$a=$s->fetch();
  if(!$a||$a['status']!=='active'||(int)$a['auth_version']!==$version)throw new InvalidArgumentException('Unable to sign in. Check your details.');
  if($a['customer_id']===null&&$a['contact_id']===null&&$a['email_verified_at']!==null){[$cid,$tid]=sa_create_master($p,$a,$a['email']);$p->prepare('UPDATE cgs_shop_accounts SET customer_id=?,contact_id=? WHERE id=?')->execute([$cid,$tid,$id]);}
  $p->commit();
 }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
function sa_staff_post(array $user): never {
 if(!allowed($user,['system_admin'])){http_response_code(403);exit('Access denied.');}
 $id=filter_var($_POST['account_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $cid=filter_var($_POST['customer_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $contact=filter_var($_POST['contact_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $unlinked=($_POST['scope']??null)==='unlinked';
 $back=static function()use($unlinked,$cid):never{if($unlinked)redirect('settings');cu_go($cid?['edit'=>$cid,'detail'=>'contact']:[]);};
 $noticeKey=$unlinked?'sa_security_notice':'cu_notice';$errorKey=$unlinked?'sa_security_notice':'cu_error';
 if(!$id||(!$unlinked&&(!$cid||!$contact))||($_POST['action']??null)!=='sa_disable'||($_POST['verified']??null)!=='1'){$_SESSION[$errorKey]='Confirm security suspension.';$back();}
 $p=db();$p->beginTransaction();try{
  $s=$p->prepare("UPDATE cgs_shop_accounts SET status='disabled',password_hash=NULL,activation_hash=NULL,activation_expires=NULL,verification_hash=NULL,verification_expires=NULL,reset_hash=NULL,reset_expires=NULL,pending_email=NULL,email_change_hash=NULL,email_change_expires=NULL,auth_version=auth_version+1 WHERE id=? AND status<>'disabled' AND ".($unlinked?'contact_id IS NULL':'customer_id=? AND contact_id=?'));$s->execute($unlinked?[$id]:[$id,$cid,$contact]);
  if($s->rowCount()!==1)throw new InvalidArgumentException('Online account not found in this scope or already disabled.');
  audit((int)$user['id'],'sa_disable','Shop account '.$id);$p->commit();$_SESSION[$noticeKey]='Online access disabled. Customer and order history retained.';
 }catch(Throwable $e){if($p->inTransaction())$p->rollBack();if(!$e instanceof InvalidArgumentException)throw $e;$_SESSION[$errorKey]=$e->getMessage();}
 $back();
}
function sa_contact_accounts(PDO $p,int $cid): array {
 $s=$p->prepare('SELECT a.id,a.contact_id,a.email,a.status,a.email_verified_at FROM cgs_shop_accounts a JOIN cgs_customer_contacts t ON t.id=a.contact_id AND t.customer_id=a.customer_id WHERE a.customer_id=?');$s->execute([$cid]);$result=[];foreach($s->fetchAll() as $a)$result[(int)$a['contact_id']]=$a;return $result;
}
function sa_email_diagnostics(array $user): void {
 if(!allowed($user,['system_admin']))return;
 echo '<details class="panel settings-panel"><summary>Email diagnostics</summary><div class="scroll">';try{$ms=sm_settings($GLOBALS['config']);echo '<p>'.e($ms['env'].' · '.$ms['mode'].' · '.$ms['transport'].' · '.$ms['override']).'</p>';}catch(Throwable $ex){echo '<p class="error">Email configuration incomplete: '.e($ex->getMessage()).'</p>';}
 echo '<p>Latest email events (no message bodies or tokens)</p><table><thead><tr><th>Type</th><th>Intended</th><th>Actual</th><th>Status</th><th>Time</th></tr></thead><tbody>';foreach(db()->query('SELECT email_type,intended_recipient,actual_recipient,status,created_at FROM cgs_email_events ORDER BY id DESC LIMIT 15')->fetchAll(PDO::FETCH_ASSOC) as $ev){echo '<tr>';foreach($ev as $val)echo '<td>'.e($val).'</td>';echo '</tr>';}echo '</tbody></table></div></details>';
}
function sa_unlinked_security_render(array $user): void {
 if(!allowed($user,['system_admin'])||!sa_enabled($GLOBALS['config']))return;
 $notice=$_SESSION['sa_security_notice']??'';unset($_SESSION['sa_security_notice']);
 $s=db()->query("SELECT id,email,status FROM cgs_shop_accounts WHERE contact_id IS NULL AND status<>'disabled' ORDER BY id DESC LIMIT 50");$rows=$s->fetchAll();
 if(!$rows&&!$notice)return;
 ?><details class="panel settings-panel" <?=$notice?'open':''?>> <summary>Registration security exceptions</summary><?php if($notice):?><p class="notice"><?=e($notice)?></p><?php endif;?><p class="cu-muted">Pending or legacy online registrations without a linked contact. Normal customer administration is in Customers. These controls are for emergency suspension only.</p><details><summary>Unlinked registrations (latest 50)</summary><?php foreach($rows as $a):?><form method="post" action="<?=e(url('settings'))?>"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="scope" value="unlinked"><input type="hidden" name="account_id" value="<?=e($a['id'])?>"><p><?=e($a['email'])?> · <?=e($a['status'])?></p><label class="ra-check"><input type="checkbox" name="verified" value="1" required> Confirm security suspension.</label><button name="action" value="sa_disable" class="secondary">Disable online access</button></form><?php endforeach;?></details></details><?php
}
function sa_password_field(string $name,string $label,string $autocomplete): void { ?>
<label><?=e($label)?><span class="password-wrap"><input type="password" name="<?=e($name)?>" autocomplete="<?=e($autocomplete)?>" maxlength="72" required><button type="button" class="password-eye" aria-label="Show password" aria-pressed="false"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg></button></span></label><?php }
function sa_public_render(?array $a,string $token,string $notice,bool $trade=false,array $draft=[],bool $linkReady=false): void {
 if($notice):?><p class="cart-notice" role="status"><?=e($notice)?></p><?php endif;
 if(($_GET['flow']??null)==='email_change'){ss_render_link($token,$linkReady);return;}
 if($a){if(in_array($_GET['flow']??null,['verify','reset'],true))echo '<p>Sign out, then reopen the secure link in your email.</p>';sp_render($a,$token,$draft);return;}
 $flow=$_GET['flow']??'';if(!is_string($flow)||!in_array($flow,['register','verify','forgot','reset','resend','activate'],true))$flow='';
 $link=fn(string $f)=>shop_url('account').'&flow='.$f;
 if($trade):?><p>Registration is optional for retail purchases when checkout is available. Contact CGS directly to discuss trade pricing or purchasing on account. Commercial arrangements are approved by CGS.</p><?php endif;
 ?><div class="account-grid"><section class="placeholder"><?php if($flow==='register'):?><h2>Create an account</h2><form method="post" action="<?=e($link('register'))?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><label>Your name<input name="name" required maxlength="150" autocomplete="name" value="<?=e($draft['name']??'')?>"></label><label>Email<input name="email" type="email" required maxlength="254" autocomplete="email" value="<?=e($draft['email']??'')?>"></label><label>Club / organisation (optional)<input name="organisation" maxlength="200" autocomplete="organization" value="<?=e($draft['organisation']??'')?>"></label><label>Telephone (optional)<input name="phone" maxlength="80" autocomplete="tel" value="<?=e($draft['phone']??'')?>"></label><p class="fine">We will send an email to verify your address. Choose your password after opening the link. Your registration creates a new retail customer with payment with order. Entering a club name does not grant access to an existing account.</p><button class="btn primary" name="action" value="register">Send verification email</button></form><p><a href="<?=e($link('resend'))?>">Resend verification email</a> · <a href="<?=e(shop_url('account'))?>">Sign in</a></p>
 <?php elseif(in_array($flow,['verify','reset'],true)):?>
 <h2><?= $flow==='reset'?'Choose a new password':'Verify and activate your account' ?></h2>
 <form method="post" action="<?=e($link($flow))?>" data-account-link hidden><input type="hidden" name="cart_token" value="<?=e($token)?>"><input type="hidden" name="action" value="open_link"><input type="hidden" name="purpose" value="<?=e($flow)?>"><input type="hidden" name="code" value=""></form>
 <?php if($linkReady):?><form method="post" action="<?=e($link($flow))?>" data-account-password><input type="hidden" name="cart_token" value="<?=e($token)?>"><p>Your email link is verified. Choose your password below.</p><?php sa_password_field('password','New password (12–72 bytes)','new-password');sa_password_field('confirm','Confirm password','new-password');?><button class="btn primary" name="action" value="<?=e($flow)?>"><?= $flow==='reset'?'Change password':'Activate account' ?></button></form>
 <?php else:?><p data-account-link-message>Open the secure link in your email to continue. If the link has expired, request a new email.</p><noscript><p>JavaScript is required to open the secure email link.</p></noscript><?php endif;?><p><a href="<?=e($link($flow==='reset'?'forgot':'resend'))?>">Request a new email</a> · <a href="<?=e(shop_url('account'))?>">Return to sign in</a></p>
 <?php elseif($flow==='activate'):?><h2><?= $flow==='reset'?'Choose a new password':'Verify and activate your account' ?></h2><form method="post" action="<?=e($link($flow))?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><label>Email<input name="email" type="email" required maxlength="254" autocomplete="username"></label><label>Code from email<input name="code" required maxlength="48" autocomplete="one-time-code"></label><?php sa_password_field('password','New password (12–72 bytes)','new-password');sa_password_field('confirm','Confirm password','new-password');?><button class="btn primary" name="action" value="<?=e($flow)?>"><?= $flow==='reset'?'Change password':'Activate account' ?></button></form><p><a href="<?=e($link($flow==='reset'?'forgot':'resend'))?>">Request a new email</a></p>
 <?php elseif(in_array($flow,['forgot','resend'],true)):?><h2><?= $flow==='forgot'?'Forgot your password?':'Resend verification email' ?></h2><form method="post" action="<?=e($link($flow))?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><label>Email<input name="email" type="email" required maxlength="254" autocomplete="email"></label><button class="btn primary" name="action" value="<?=e($flow)?>">Send email</button></form><p><a href="<?=e(shop_url('account'))?>">Return to sign in</a></p>
 <?php else:?><h2>Sign in</h2><form method="post" action="<?=e(shop_url('account'))?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><label>Email<input name="email" type="email" required maxlength="254" autocomplete="username"></label><?php sa_password_field('password','Password','current-password');?><button class="btn primary" name="action" value="signin">Sign in</button></form><p><a href="<?=e($link('forgot'))?>">Forgot your password?</a></p><p><a class="btn secondary" href="<?=e($link('register'))?>">Create an account</a></p><p><a href="<?=e($link('resend'))?>">Resend verification email</a> · <a href="<?=e($link('activate'))?>">Use previous staff activation code</a></p><?php endif;?></section></div><?php
}
