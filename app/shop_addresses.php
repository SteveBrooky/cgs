<?php
declare(strict_types=1);
// Address identity and ownership are always resolved on the server.
function sad_id(mixed $v,bool $zero=false): int {
    if(!is_string($v)||!preg_match('/^(0|[1-9][0-9]{0,17})$/D',$v)||(!$zero&&$v==='0'))throw new InvalidArgumentException('Invalid address.');
    return (int)$v;
}
function sad_values(array $post): array {
    $v=[];
    foreach(['label'=>100,'recipient'=>200,'line1'=>200,'line2'=>200,'suburb'=>100,'city'=>100,'region'=>100,'postcode'=>4,'delivery_instructions'=>500] as $k=>$max){
        try{$s=sa_text($post[$k]??'',$max,in_array($k,['label','line1','city'],true));}catch(InvalidArgumentException){throw new InvalidArgumentException('Check the address fields and their lengths.');}
        $v[$k]=$s===''?null:$s;
    }
    if($v['postcode']!==null&&!preg_match('/^[0-9]{4}$/D',$v['postcode']))throw new InvalidArgumentException('Enter a four-digit NZ postcode or leave it blank.');
    foreach(['billing','delivery','default_billing','default_delivery'] as $k){$x=$post[$k]??'0';if(!in_array($x,['0','1'],true))throw new InvalidArgumentException('Invalid address option.');$v[$k]=(int)$x;}
    if(!$v['billing']&&!$v['delivery'])throw new InvalidArgumentException('Select billing, delivery, or both.');
    foreach(['billing','delivery'] as $k)if($v['default_'.$k]&&!$v[$k])throw new InvalidArgumentException('A default address must be enabled for that purpose.');
    return $v;
}
function sad_rows(PDO $p,int $cid): array {
    $s=$p->prepare('SELECT * FROM cgs_customer_addresses WHERE customer_id=? AND active=1 ORDER BY default_billing DESC,default_delivery DESC,label,id');$s->execute([$cid]);return $s->fetchAll();
}
function sad_save(PDO $p,array $post,array &$session): string {
    $remove=($post['action']??null)==='address_remove';$id=sad_id($post['address_id']??null,!$remove);
    if($remove&&($post['confirm_remove']??null)!=='1')throw new InvalidArgumentException('Confirm removal first.');
    $p->beginTransaction();
    try{
        $a=sa_current($p,$session,true);if(!sp_allowed($a))throw new InvalidArgumentException('Your addresses cannot be changed online. Contact CGS.');
        $cid=(int)$a['customer_id'];
        // Same parent lock as staff address maintenance serialises default changes.
        $s=$p->prepare('SELECT id FROM cgs_customers WHERE id=? FOR UPDATE');$s->execute([$cid]);if(!$s->fetchColumn())throw new InvalidArgumentException('Customer not found.');
        if($id){$s=$p->prepare('SELECT row_version FROM cgs_customer_addresses WHERE id=? AND customer_id=? AND active=1 FOR UPDATE');$s->execute([$id,$cid]);$version=$s->fetchColumn();if($version===false)throw new InvalidArgumentException('Address not found.');if((int)$version!==sad_id($post['row_version']??null))throw new InvalidArgumentException('Address changed elsewhere. Reload and review before saving.');}
        if($remove){$p->prepare('UPDATE cgs_customer_addresses SET active=0,default_billing=0,default_delivery=0,row_version=row_version+1 WHERE id=? AND customer_id=? AND active=1')->execute([$id,$cid]);}
        else{
            $v=sad_values($post);
            if(!$id){$s=$p->prepare('SELECT COUNT(*) FROM cgs_customer_addresses WHERE customer_id=? AND active=1');$s->execute([$cid]);if((int)$s->fetchColumn()>=50)throw new InvalidArgumentException('You can save up to 50 active addresses.');}
            foreach(['default_billing','default_delivery'] as $flag)if($v[$flag])$p->prepare("UPDATE cgs_customer_addresses SET $flag=0,row_version=row_version+1 WHERE customer_id=? AND id<>? AND $flag=1")->execute([$cid,$id]);
            $keys=array_keys($v);
            if($id){$sets=implode(',',array_map(fn($k)=>$k.'=?',$keys));$p->prepare("UPDATE cgs_customer_addresses SET $sets,row_version=row_version+1 WHERE id=? AND customer_id=? AND active=1")->execute([...array_values($v),$id,$cid]);}
            else{$cols=implode(',',$keys);$marks=implode(',',array_fill(0,count($keys)+1,'?'));$p->prepare("INSERT INTO cgs_customer_addresses(customer_id,$cols) VALUES ($marks)")->execute([$cid,...array_values($v)]);$id=(int)$p->lastInsertId();}
        }
        $p->prepare("INSERT INTO audit_events(user_id,event_type,details) VALUES (NULL,?,?)")->execute([$remove?'customer_address_removed':'customer_address_saved','Customer '.$cid.'; address '.$id.'; online account '.$a['id']]);
        $p->commit();return $remove?'Address removed.':'Address saved.';
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
function sad_render(PDO $p,array $a,string $token,array $draft=[]):void {
    $url=shop_url('account').'&flow=addresses';$rows=sad_rows($p,(int)$a['customer_id']);
    $edit=$_GET['address']??null;$r=null;
    if($edit!==null){try{$id=sad_id($edit,true);}catch(InvalidArgumentException){$id=-1;}if(!$id)$r=['id'=>0,'row_version'=>0,'delivery'=>1];else foreach($rows as $row)if((int)$row['id']===$id){$r=$row;break;}}
    if($edit!==null&&!$r){echo '<p>Address not found.</p>';}
    if($r!==null){
        $useDraft=($draft['address_id']??null)===(string)$r['id']&&($draft['row_version']??null)===(string)$r['row_version'];
        if($useDraft)$r=array_replace($r,$draft);
        ?><section class="placeholder address-form"><h2><?=empty($r['id'])?'Add':'Edit'?> address</h2><form method="post" action="<?=e($url)?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><input type="hidden" name="address_id" value="<?=e($r['id'])?>"><input type="hidden" name="row_version" value="<?=e($r['row_version'])?>">
        <?php foreach(['label'=>['Address name',100,true],'recipient'=>['Recipient / organisation',200,false],'line1'=>['Street / PO Box',200,true],'line2'=>['Address line 2 (optional)',200,false],'suburb'=>['Suburb (optional)',100,false],'city'=>['Town / city',100,true],'region'=>['Region (optional)',100,false],'postcode'=>['Postcode',4,false],'delivery_instructions'=>['Delivery instructions (optional)',500,false]] as $key=>[$label,$max,$required]):?><label><?=e($label)?><input name="<?=e($key)?>" maxlength="<?=$max?>" <?=$required?'required':''?> <?=$key==='postcode'?'inputmode="numeric" pattern="[0-9]{4}"':''?> value="<?=e($r[$key]??'')?>"></label><?php endforeach;?><p>Country: New Zealand</p>
        <?php foreach(['billing'=>'Billing address','delivery'=>'Delivery address','default_billing'=>'Default billing address','default_delivery'=>'Default delivery address'] as $key=>$label):?><label class="address-check"><input type="checkbox" name="<?=$key?>" value="1" <?=!empty($r[$key])?'checked':''?>><?=e($label)?></label><?php endforeach;?><p class="fine">Selecting a default replaces the previous default for that purpose.</p><button class="btn primary" name="action" value="address_save">Save address</button> <a href="<?=e($url)?>">Cancel</a></form></section><?php
    }else{?><div class="address-heading"><h2>My addresses</h2><a class="btn primary" href="<?=e($url.'&address=0')?>">Add address</a></div><?php if(!$rows):?><p>No saved addresses yet.</p><?php endif;?><div class="profile-grid"><?php foreach($rows as $row):?><section class="placeholder address-card"><h3><?=e($row['label'])?></h3><p class="fine"><?=e(implode(' · ',array_filter([$row['billing']?($row['default_billing']?'Default billing':'Billing'):'',$row['delivery']?($row['default_delivery']?'Default delivery':'Delivery'):''])))?></p><?php foreach(['recipient','line1','line2','suburb','city','region','postcode'] as $key):if(!empty($row[$key])):?><div><?=e($row[$key])?></div><?php endif;endforeach;?><div>New Zealand</div><?php if(!empty($row['delivery_instructions'])):?><p>Delivery instructions: <?=e($row['delivery_instructions'])?></p><?php endif;?><div class="profile-actions"><a class="btn secondary" href="<?=e($url.'&address='.$row['id'])?>">Edit</a><form method="post" action="<?=e($url)?>"><input type="hidden" name="cart_token" value="<?=e($token)?>"><input type="hidden" name="address_id" value="<?=e($row['id'])?>"><input type="hidden" name="row_version" value="<?=e($row['row_version'])?>"><label class="address-check"><input type="checkbox" name="confirm_remove" value="1" required>Confirm removal</label><button class="btn secondary" name="action" value="address_remove">Remove</button></form></div></section><?php endforeach;?></div><?php }?><p><a href="<?=e(shop_url('account'))?>">← Back to My Account</a></p><?php
}
