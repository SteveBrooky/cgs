<?php
declare(strict_types=1);
require_once __DIR__.'/shop_addresses.php';

function sp_allowed(?array $a): bool {
    return $a !== null && ($a['status']??null)==='active' && ($a['customer_status']??null)==='active'
        && !empty($a['email_verified_at']) && !empty($a['customer_id']) && !empty($a['contact_id']);
}
function sp_can_rename(array $a): bool {
    return sp_allowed($a) && !empty($a['contact_is_primary']) && ($a['pricing_entitlement']??null)==='retail'
        && ($a['payment_arrangement']??null)==='prepaid' && empty($a['credit_approved_at']) && empty($a['credit_on_hold']) && (float)($a['credit_limit']??0)<=0;
}
function sp_values(array $post): array {
    $name=sa_text($post['contact_name']??null,200,true);
    $phone=sa_text($post['contact_phone']??'',80);
    $email=sa_text($post['contact_email']??'',254);
    if($email!=='')$email=sa_email($email);
    return [$name,$phone?:null,$email?:null];
}
function sp_save(PDO $p,array $post,array &$session): string {
    // Resolve identity only from the authenticated session, not submitted record IDs.
    $p->beginTransaction();
    try {
        $a=sa_current($p,$session,true);
        if(!sp_allowed($a))throw new InvalidArgumentException('Your details cannot be changed online. Contact CGS.');
        foreach(['contact_version','customer_version'] as $key){
            $v=$post[$key]??null;
            if(!is_string($v)||!ctype_digit($v)||$v!==(string)$a[$key])throw new InvalidArgumentException('Your details have changed elsewhere. Review the current details and try again.');
        }
        [$name,$phone,$email]=sp_values($post);
        $org=sp_can_rename($a)?sa_text($post['customer_name']??null,200,true):$a['organisation'];
        $p->prepare('UPDATE cgs_customer_contacts SET name=?,phone=?,email=?,row_version=row_version+1 WHERE id=? AND customer_id=? AND active=1')->execute([$name,$phone,$email,$a['contact_id'],$a['customer_id']]);
        if($org!==$a['organisation']){
            $p->prepare('UPDATE cgs_customers SET name=?,updated_by=NULL,row_version=row_version+1 WHERE id=?')->execute([$org,$a['customer_id']]);
        }
        $p->prepare("INSERT INTO audit_events(user_id,event_type,details) VALUES (NULL,'customer_profile_updated',?)")->execute(['Customer '.$a['customer_id'].'; contact '.$a['contact_id'].'; online account '.$a['id'].($org!==$a['organisation']?'; customer name changed':'')]);
        $p->commit();
        return 'Your details have been saved.';
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
function sp_render(array $a,string $token,array $draft=[]): void {
    $url=shop_url('account');$details=($_GET['flow']??null)==='details';
    ?><div class="profile-head"><h2>Welcome, <?=e($a['name'])?></h2><p><?=e($a['organisation'])?></p><dl><dt>Pricing</dt><dd><?=sa_trade($a)?'Trade':'Retail'?></dd><dt>Payment arrangements</dt><dd><?=e(sa_payment_label($a))?></dd><dt>Login email</dt><dd><?=e($a['email'])?><?=!empty($a['email_verified_at'])?' · Verified':''?></dd></dl></div>
    <?php if(!sp_allowed($a)):?><p>Your customer details cannot be changed online. Please contact CGS.</p><?php elseif(($_GET['flow']??null)==='addresses'): try{sad_render(shop_db(),$a,$token,$draft);}catch(Throwable $ex){error_log((string)$ex);echo '<p>Addresses are temporarily unavailable. Please try again later.</p>';} elseif(($_GET['flow']??null)==='security'): ss_render($a,$token); elseif($details):
    $useDraft=isset($draft['contact_version'],$draft['customer_version']) && $draft['contact_version']===(string)$a['contact_version'] && $draft['customer_version']===(string)$a['customer_version'];
    $value=static fn(string $key,mixed $fallback)=>e($useDraft?($draft[$key]??$fallback):$fallback);
    ?><div class="account-grid"><section class="placeholder"><h2>My details</h2><form method="post" action="<?=e($url.'&flow=details')?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><input type="hidden" name="contact_version" value="<?=e($a['contact_version'])?>"><input type="hidden" name="customer_version" value="<?=e($a['customer_version'])?>"><label>Contact name<input name="contact_name" required maxlength="200" autocomplete="name" value="<?=$value('contact_name',$a['name'])?>"></label><label>Telephone (optional)<input name="contact_phone" type="tel" maxlength="80" autocomplete="tel" value="<?=$value('contact_phone',$a['contact_phone']??'')?>"></label><label>Contact email (optional)<input name="contact_email" type="email" maxlength="254" autocomplete="email" value="<?=$value('contact_email',$a['contact_email']??'')?>"></label><p class="fine">Changing your contact email does not change your verified login email.</p><?php if(sp_can_rename($a)):?><label>Customer / organisation name<input name="customer_name" required maxlength="200" autocomplete="organization" value="<?=$value('customer_name',$a['organisation'])?>"></label><p class="fine">For an individual customer, use your own name. This does not link you to another customer.</p><?php else:?><label>Customer / organisation name<input readonly value="<?=e($a['organisation'])?>"></label><p class="fine">Contact CGS to change your commercial customer name.</p><?php endif;?><button class="btn primary" name="action" value="profile_save">Save details</button><a href="<?=e($url)?>">Back to My Account</a></form></section></div><?php else:?><div class="profile-grid"><a class="profile-tile" href="<?=e($url.'&flow=details')?>"><strong>My details</strong><span>Maintain your contact information</span></a><a class="profile-tile" href="<?=e($url.'&flow=addresses')?>"><strong>My addresses</strong><span>Manage billing and delivery addresses</span></a><div class="profile-tile"><strong>My orders</strong><span>Coming soon</span></div><a class="profile-tile" href="<?=e($url.'&flow=security')?>"><strong>Security</strong><span>Change your password or login email</span></a></div><?php endif;?>
    <section class="profile-contact"><h2>Commercial arrangements</h2><p>Contact CGS to discuss trade pricing or purchasing on account.</p><a class="text-link" href="<?=e(shop_url('contact'))?>">Contact CGS</a></section><div class="profile-actions"><a class="btn primary" href="<?=e(shop_url('products'))?>">Continue shopping</a><form method="post" action="<?=e($url)?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><button class="btn secondary" name="action" value="signout">Sign out</button></form></div><?php
}
