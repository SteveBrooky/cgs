<?php
declare(strict_types=1);

// Security changes are independent of contact email and commercial customer data.
function ss_password_ok(mixed $password, mixed $hash): bool {
    return sa_password($password) && is_string($hash) && password_verify($password,$hash);
}
function ss_account(PDO $p,array &$session): array {
    $a=sa_current($p,$session,true);
    if(!sp_allowed($a))throw new InvalidArgumentException('Please sign in to an active account.');
    $s=$p->prepare("SELECT password_hash FROM cgs_shop_accounts WHERE id=? AND status='active' FOR UPDATE");
    $s->execute([$a['id']]);$a['password_hash']=$s->fetchColumn();return $a;
}
function ss_audit(PDO $p,string $event,int $id): void {
    $p->prepare('INSERT INTO audit_events(user_id,event_type,details) VALUES (NULL,?,?)')->execute([$event,'Online account '.$id]);
}
function ss_notify(PDO $p,string $type,string $email,string $subject,string $body): bool {
    try{return sm_send($p,$GLOBALS['config'],$type,$email,$subject,$body);}catch(Throwable $e){error_log('CGS security notification failed.');return false;}
}
function ss_signout(array &$session): void {
    unset($session['checkout'],$session['checkout_form'],$session['checkout_notice'],$session['checkout_return'],$session['account_id'],$session['account_version'],$session['account_link'],$session['email_change_link'],$session['account_draft']);
    // Preserve the cart's item IDs and quantities; pricing is recalculated on next request.
    if(!session_regenerate_id(true))throw new RuntimeException('Session renewal failed');
}
function ss_rate(PDO $p,array $session,string $action): void {
    if(!isset($session['account_id'],$session['account_version']))throw new InvalidArgumentException('Please sign in first.');
    if(!sa_rate($p,'account:'.$session['account_id'],$action))throw new InvalidArgumentException('Too many attempts. Please try again later.');
}
function ss_change_password(PDO $p,array $post,array &$session): string {
    ss_rate($p,$session,'change_password');
    $pw=$post['password']??null;
    if(!sa_password($pw)||$pw!==($post['confirm']??null))throw new InvalidArgumentException('Enter matching passwords of 12–72 bytes.');
    $p->beginTransaction();try{
        $a=ss_account($p,$session);
        if(!ss_password_ok($post['current_password']??null,$a['password_hash']))throw new InvalidArgumentException('Current password is incorrect.');
        if(password_verify($pw,$a['password_hash']))throw new InvalidArgumentException('Choose a different new password.');
        $p->prepare('UPDATE cgs_shop_accounts SET password_hash=?,auth_version=auth_version+1,reset_hash=NULL,reset_expires=NULL,activation_hash=NULL,activation_expires=NULL,pending_email=NULL,email_change_hash=NULL,email_change_expires=NULL WHERE id=?')->execute([password_hash($pw,PASSWORD_DEFAULT),$a['id']]);
        ss_audit($p,'shop_password_changed',(int)$a['id']);$p->commit();
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    ss_signout($session);
    $sent=ss_notify($p,'password_changed',$a['email'],'Your CGS password was changed',"Your password has been changed. Contact CGS immediately if you did not make this change.\n");
    return 'Password changed. Sign in with your new password.'.($sent?'':' The security notification could not be sent.');
}
function ss_request_email(PDO $p,array $post,array &$session): string {
    ss_rate($p,$session,'request_email');$new=sa_email($post['new_email']??null);
    // Verify transport configuration before creating a request.
    try{$settings=sm_settings($GLOBALS['config']);}catch(Throwable $e){throw new InvalidArgumentException('Email service is temporarily unavailable. Try again later.');}
    $code=bin2hex(random_bytes(24));$digest=hash('sha256',$code);
    $p->beginTransaction();try{
        $a=ss_account($p,$session);
        if(!ss_password_ok($post['current_password']??null,$a['password_hash']))throw new InvalidArgumentException('Current password is incorrect.');
        if($new===$a['email'])throw new InvalidArgumentException('Enter a different login email address.');
        $s=$p->prepare('SELECT id FROM cgs_shop_accounts WHERE email=?');$s->execute([$new]);
        if($s->fetchColumn()!==false)throw new InvalidArgumentException('This email address cannot be used. Contact CGS if necessary.');
        $s=$p->prepare('UPDATE cgs_shop_accounts SET pending_email=?,email_change_hash=?,email_change_expires=NOW()+INTERVAL 30 MINUTE WHERE id=? AND (email_change_expires IS NULL OR email_change_expires < NOW()+INTERVAL 29 MINUTE)');$s->execute([$new,$digest,$a['id']]);
        if($s->rowCount()!==1)throw new InvalidArgumentException('Wait one minute before requesting another email.');
        ss_audit($p,'shop_email_change_requested',(int)$a['id']);$p->commit();
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    $link=sm_link($settings,'email_change',$code);
    $sent=ss_notify($p,'email_change_verify',$new,'Verify your new CGS login email',"Open this link and enter your current password to confirm your new login email.\n$link\nExpires in 30 minutes. If you did not request this, ignore it.\n");
    ss_notify($p,'email_change_requested',$a['email'],'CGS login email change requested',"A change to your login email was requested. Your existing email remains active until confirmation. Contact CGS immediately if this was not you.\n");
    if(!$sent)throw new InvalidArgumentException('Verification email could not be sent. Your login email is unchanged. Try again after one minute.');
    return 'Verification email requested for your new address. Your current login email remains active until you confirm the change.';
}
function ss_lookup_email(PDO $p,mixed $code,bool $lock=false): ?array {
    if(!sa_code_valid($code))return null;
    $s=$p->prepare("SELECT id,email,pending_email,password_hash,auth_version FROM cgs_shop_accounts WHERE status='active' AND email_verified_at IS NOT NULL AND pending_email IS NOT NULL AND email_change_hash=? AND email_change_expires>NOW() LIMIT 2".($lock?' FOR UPDATE':''));
    $s->execute([hash('sha256',$code)]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);return count($rows)===1?$rows[0]:null;
}
function ss_open_email(PDO $p,array $post,array &$session): void {
    unset($session['email_change_link']);
    if(!sa_rate($p,'email-link:'.($_SERVER['REMOTE_ADDR']??'unknown'),'email_change_open'))throw new InvalidArgumentException('Too many attempts. Try again later.');
    $code=$post['code']??null;$a=ss_lookup_email($p,$code);
    if(!$a||(isset($session['account_id'])&&(int)$session['account_id']!==(int)$a['id']))throw new InvalidArgumentException('Invalid or expired link. Sign out of any other account or request a new email.');
    $session['email_change_link']=['id'=>(int)$a['id'],'code'=>$code];
}
function ss_email_ready(PDO $p,array &$session): bool {
    $link=$session['email_change_link']??[];$a=ss_lookup_email($p,$link['code']??null);
    if(!$a||(int)$a['id']!==($link['id']??null)||(isset($session['account_id'])&&(int)$session['account_id']!==(int)$a['id'])){unset($session['email_change_link']);return false;}return true;
}
function ss_confirm_email(PDO $p,array $post,array &$session): string {
    $link=$session['email_change_link']??[];$code=$link['code']??null;
    if(!sa_code_valid($code)||!isset($link['id']))throw new InvalidArgumentException('Open the verification link in your email first.');
    if(!sa_rate($p,'account:'.$link['id'],'email_change_confirm'))throw new InvalidArgumentException('Too many attempts. Try again later.');
    $p->beginTransaction();try{
        $a=ss_lookup_email($p,$code,true);
        if(!$a||(int)$a['id']!==$link['id']||(isset($session['account_id'])&&(int)$session['account_id']!==$link['id']))throw new InvalidArgumentException('Invalid or expired link. Request a new email.');
        // Check that the commercial customer/contact is still eligible, even in another browser.
        $identity=['account_id'=>(int)$a['id'],'account_version'=>(int)$a['auth_version']];
        if(!sp_allowed(sa_current($p,$identity,true)))throw new InvalidArgumentException('This account cannot be changed online. Contact CGS.');
        if(!ss_password_ok($post['current_password']??null,$a['password_hash']))throw new InvalidArgumentException('Current password is incorrect.');
        $s=$p->prepare("UPDATE cgs_shop_accounts SET email=pending_email,email_verified_at=NOW(),pending_email=NULL,email_change_hash=NULL,email_change_expires=NULL,reset_hash=NULL,reset_expires=NULL,activation_hash=NULL,activation_expires=NULL,auth_version=auth_version+1 WHERE id=? AND email_change_hash=? AND email_change_expires>NOW() AND status='active'");
        $s->execute([$a['id'],hash('sha256',$code)]);if($s->rowCount()!==1)throw new InvalidArgumentException('Invalid or expired link. Request a new email.');
        ss_audit($p,'shop_login_email_changed',(int)$a['id']);$p->commit();
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();if($e instanceof PDOException && (string)$e->getCode()==='23000')throw new InvalidArgumentException('This email address cannot be used. Request another email.');throw $e;}
    ss_signout($session);
    $old=ss_notify($p,'email_changed',$a['email'],'Your CGS login email was changed',"Your login email has changed. Contact CGS immediately if you did not make this change.\n");
    $new=ss_notify($p,'email_changed',$a['pending_email'],'Your CGS login email was changed',"Your new login email is active. Use it to sign in to CGS.\n");
    return 'Login email changed. Sign in using your new email address.'.($old&&$new?'':' A security notification could not be sent.');
}
function ss_render(array $a,string $token): void {
    $url=shop_url('account').'&flow=security';?>
    <div class="account-grid"><section class="placeholder"><h2>Change password</h2><form method="post" action="<?=e($url)?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><?php sa_password_field('current_password','Current password','current-password');sa_password_field('password','New password (12–72 bytes)','new-password');sa_password_field('confirm','Confirm new password','new-password');?><p class="fine">You will need to sign in again after changing your password.</p><button class="btn primary" name="action" value="change_password">Change password</button></form></section>
    <section class="placeholder"><h2>Change login email</h2><p>Current login: <?=e($a['email'])?></p><form method="post" action="<?=e($url)?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><label>New login email<input type="email" name="new_email" required maxlength="254" autocomplete="email"></label><?php sa_password_field('current_password','Current password','current-password');?><p class="fine">Your existing email remains active until you verify the new address. Your contact email is not changed.</p><button class="btn primary" name="action" value="request_email">Send verification email</button></form></section></div><p><a href="<?=e(shop_url('account'))?>">Back to My Account</a></p><?php
}
function ss_render_link(string $token,bool $ready): void {
    $url=shop_url('account').'&flow=email_change';?><div class="account-grid"><section class="placeholder"><h2>Confirm new login email</h2><form method="post" action="<?=e($url)?>" data-account-link hidden><input type="hidden" name="cart_token" value="<?=e($token)?>"><input type="hidden" name="action" value="open_link"><input type="hidden" name="purpose" value="email_change"><input type="hidden" name="code" value=""></form><?php if($ready):?><form method="post" action="<?=e($url)?>" data-account-password><input type="hidden" name="cart_token" value="<?=e($token)?>"><p>Enter your current password to confirm the email change.</p><?php sa_password_field('current_password','Current password','current-password');?><button class="btn primary" name="action" value="confirm_email">Confirm email change</button></form><?php else:?><p data-account-link-message>Open the complete verification link from your email. If it has expired, sign in and request another.</p><noscript><p>JavaScript is required to open the secure link.</p></noscript><?php endif;?><p><a href="<?=e(shop_url('account'))?>">Return to My Account or sign in</a></p></section></div><?php
}
