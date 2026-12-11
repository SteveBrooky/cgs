<?php
declare(strict_types=1);
require_once __DIR__.'/display_date.php';

// Readiness checks are repeated under the same quotation lock used by every draft edit.
function qi_review(array $q,array $rows,array $s,array $customer, string $today): array {
    $errors=[];$warnings=[];
    $snap=json_decode($q['customer_snapshot'],true,512,JSON_THROW_ON_ERROR);
    $saved=$snap['customer'];
    if ($q['status']!=='draft') $errors[]='Only a draft can be issued.';
    if (($customer['status']??'')!=='active') $errors[]='Customer must be active.';
    foreach(['name','email','phone','pricing_entitlement','payment_arrangement','credit_terms','credit_on_hold','credit_approved_at','deposit_percent','credit_limit','status'] as $k){
        if ((string)($saved[$k]??'')!==(string)($customer[$k]??'')) {$errors[]='Customer commercial details have changed. Save the draft customer details again and review pricing and payment terms.';break;}
    }
    if(trim((string)($saved['name']??''))==='') $errors[]='Enter a customer name.';
    $contact=$snap['contact']??[];
    if(sq_is_cash($customer)&&trim((string)($contact['name']??''))==='')$errors[]='Enter the Cash Sale purchaser name in Customer and quotation details, then save.';
    if(!array_filter([$saved['email']??'', $saved['phone']??'', $contact['email']??'', $contact['phone']??'', $contact['mobile']??''],fn($v)=>trim((string)$v)!=='')) $errors[]=sq_is_cash($customer)?'Enter the purchaser email or phone in Customer and quotation details, then save.':'Enter a customer or selected contact email or phone before issuing. Save the draft customer details again.';
    if ($q['quote_date']>$today || $q['valid_until']<$today || $q['valid_until']<$q['quote_date']) $errors[]='Check quotation date and validity before issuing.';
    foreach(['legal_name','trading_name','address','quotation_terms'] as $k) if(trim((string)($s[$k]??''))==='') $errors[]='Company settings missing: '.str_replace('_',' ',$k).'.';
    if(trim((string)($s['email']??''))==='' && trim((string)($s['phone']??''))==='') $errors[]='Enter a company email or phone.';
    if((float)$q['gst_percent']>0 && trim((string)($s['gst_number']??''))==='') $errors[]='Enter the verified company GST number before issuing a GST-bearing quotation.';
    if(!array_filter($rows,fn($r)=>!ql_text_kind($r['kind']))) $errors[]='Add at least one priced product, service or custom line.';
    $t=ql_commercial_totals($rows,$q['gst_percent'],$q['discount_percent']);
    if($t['net']<=0) $errors[]='Quotation total must be positive.';
    if(empty($snap['contact'])) $warnings[]='No customer contact selected.';
    if(qd_address($snap['billing']??null)==='') $warnings[]='No billing address selected.';
    if(qd_address($snap['delivery']??null)==='') $warnings[]='Delivery address not confirmed.';
    if($t['profit']<0) $warnings[]='Quotation is below estimated cost. System administrator approval and reason required.';
    if(($saved['payment_arrangement']??'')==='account' && qd_payment($saved)==='Payment with order.') $warnings[]='Account credit is not approved or is on hold; payment with order applies.';
    return ['errors'=>$errors,'warnings'=>$warnings,'totals'=>$t,'payment'=>qd_payment($saved)];
}
function qi_context(PDO $p,array $q,bool $lock=false):array {
    $suffix=$lock?' FOR UPDATE':'';
    $s=sq_one($p,'SELECT * FROM cgs_company_settings WHERE id=1'.$suffix,[]);
    if(!$s)throw new RuntimeException('Company settings missing.');
    $c=sq_one($p,'SELECT * FROM cgs_customers WHERE id=?'.$suffix,[$q['customer_id']])??[];
    $rows=cw_rows($p,'SELECT * FROM cgs_quotation_lines WHERE quotation_id=? ORDER BY position,id'.$suffix,[$q['id']]);
    $review=qi_review($q,$rows,$s,$c,date('Y-m-d'));
    // Verify the saved address/contact snapshot still represents active selected records.
    if($c&&!sq_is_cash($c)){try{
      $cid=(int)$q['customer_id'];
      $fresh=json_decode(sq_snapshot($c,sq_pick($p,$cid,$q['contact_id']===null?null:(int)$q['contact_id'],'contact'),sq_pick($p,$cid,$q['billing_address_id']===null?null:(int)$q['billing_address_id'],'billing'),sq_pick($p,$cid,$q['delivery_address_id']===null?null:(int)$q['delivery_address_id'],'delivery')),true,512,JSON_THROW_ON_ERROR);
      $saved=json_decode($q['customer_snapshot'],true,512,JSON_THROW_ON_ERROR);
      foreach(['contact','billing','delivery'] as $k)if(($saved[$k]??null)!=($fresh[$k]??null)){$review['errors'][]='Selected contact or address changed. Save draft customer details again.';break;}
    }catch(InvalidArgumentException $ex){$review['errors'][]=$ex->getMessage();}}
    $map=cp_map($p);$ent=json_decode($q['customer_snapshot'],true,512,JSON_THROW_ON_ERROR)['customer']['pricing_entitlement']??'retail';
    $target=$map['business:0'][$ent.'_target']??null;
    $skuTargets=[];foreach(cw_rows($p,"SELECT DISTINCT v.id,v.product_id,p.category_id FROM cgs_quotation_lines l JOIN cgs_variants v ON v.id=l.catalogue_id JOIN cgs_products p ON p.id=v.product_id WHERE l.quotation_id=? AND l.kind='sku'",[$q['id']]) as $v)$skuTargets[$v['id']]=cp_targets($map,(int)$v['category_id'],(int)$v['product_id']);
    ksort($skuTargets);$below=0;foreach($rows as $r){if(ql_text_kind($r['kind']))continue;$lt=$r['kind']==='sku'?($skuTargets[$r['catalogue_id']][$ent]??$target):$target;$lm=ql_margin(ql_line_net($r),ql_amount($r['quantity'],$r['unit_cost']));if($lt!==null&&($lm===null||$lm<(float)$lt))$below++;}
    if($below)$review['warnings'][]=$below.' line(s) below configured margin targets (before overall discount).';
    if($target!==null && $review['totals']['margin']!==null && $review['totals']['margin']<(float)$target)$review['warnings'][]='Overall margin is below the configured business target ('.$target.'%).';
    $token=hash('sha256',serialize([$q,$rows,$s,$c,$review,$target,$skuTargets,date('Y-m-d')]));
    return [$rows,$s,$review,$token];
}
function qi_authorize(array $review,array $user,array $post):?string {
    if($review['errors'])throw new InvalidArgumentException(implode(' ',$review['errors']));
    if(($post['confirm_issue']??'')!=='1')throw new InvalidArgumentException('Confirm the saved quotation, delivery and payment arrangements before issuing.');
    if(!empty($review['warnings']) && ($post['confirm_warnings']??'')!=='1')throw new InvalidArgumentException('Acknowledge all outstanding quotation warnings before issuing.');
    if($review['totals']['profit']>=0)return null;
    if(!in_array('system_admin',$user['roles']??[],true))throw new InvalidArgumentException('Only a system administrator may issue a loss-making quotation.');
    if(($post['confirm_loss']??'')!=='1')throw new InvalidArgumentException('Acknowledge the quotation loss.');
    return qd_text($post['loss_reason']??'',250,true);
}
function qi_post(array $u):never {
    if(!allowed($u,['sales'])){http_response_code(403);exit('Access denied.');}
    $p=db();$id=0;
    try{
        $id=cu_int($_POST['id']??null);$p->beginTransaction();
        qr_lock_root($p,$id);
        $q=sq_one($p,'SELECT * FROM cgs_quotations WHERE id=? FOR UPDATE',[$id]);
        if(!$q||$q['status']!=='draft'||(int)$q['row_version']!==cu_int($_POST['row_version']??null))throw new InvalidArgumentException('Quotation changed or is already issued. Reload before continuing.');
        $prior=qr_predecessor($q,qr_family($p,qr_root($q),true));
        [$rows,$s,$review,$token]=qi_context($p,$q,true);
        if(!is_string($_POST['review_token']??null)||!hash_equals($token,$_POST['review_token']))throw new InvalidArgumentException('Review details changed. Reload the quotation and review again.');
        $reason=qi_authorize($review,$u,$_POST);
        $issuedAt=date('Y-m-d H:i:s');$issued=$q;$issued['status']='issued';$issued['issued_at']=$issuedAt;
        $bytes=qd_pdf_bytes($issued,$rows,$s);
        $snapshot=json_encode(['quotation'=>$issued,'lines'=>$rows,'company'=>$s,'totals'=>$review['totals'],'payment'=>$review['payment'],'warnings'=>$review['warnings'],'warnings_acknowledged'=>!empty($review['warnings'])],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $st=$p->prepare('INSERT INTO cgs_quotation_issues(quotation_id,revision,issued_by,issued_at,filename,pdf_sha256,pdf_data,commercial_snapshot,loss_reason) VALUES (?,?,?,?,?,?,?,?,?)');
        $st->execute([$id,$q['revision'],$u['id'],$issuedAt,qd_pdf_filename($q),hash('sha256',$bytes),$bytes,$snapshot,$reason]);
        $st=$p->prepare("UPDATE cgs_quotations SET status='issued',updated_by=?,row_version=row_version+1 WHERE id=? AND status='draft' AND row_version=?");$st->execute([$u['id'],$id,$q['row_version']]);
        if($st->rowCount()!==1)throw new RuntimeException('Quotation changed during issuing.');
        if($prior!==null){$st=$p->prepare("UPDATE cgs_quotations SET status='superseded',updated_by=?,row_version=row_version+1 WHERE id=? AND status='issued'");$st->execute([$u['id'],$prior]);if($st->rowCount()!==1)throw new RuntimeException('Previous issue changed.');audit((int)$u['id'],'quotation_superseded',sq_reference($q).' record '.$prior);}
        audit((int)$u['id'],'quotation_issued',sq_reference($q).' revision '.$q['revision']);
        $p->commit();$_SESSION['sq_notice']='Quotation issued and locked. The original PDF has been archived. No email has been sent.';
    }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!($ex instanceof InvalidArgumentException))error_log((string)$ex);$_SESSION['sq_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to issue quotation. No issue has been committed. Check the PHP error log.';}
    sq_go($id?['view'=>$id]:[]);
}
function qi_panel(PDO $p,array $q,array $u):void {
    if($q['status']!=='draft'){
        $i=sq_one($p,'SELECT i.issued_at,i.filename,i.pdf_sha256,u.name AS issuer FROM cgs_quotation_issues i JOIN users u ON u.id=i.issued_by WHERE i.quotation_id=?',[$q['id']]);
        if($i){?><section class="panel"><h2><?=e(sq_status(qo_status($q)))?> quotation · locked</h2><p>Issued <?=e(cgs_display_date($i['issued_at']))?> by <?=e($i['issuer'])?> (NZ time).</p><p>The original PDF is retained. Catalogue and company changes do not change this document.</p><p><a class="cu-button" target="_blank" rel="noopener" href="<?=e(sq_link(['document'=>$q['id']]))?>">View issued PDF</a> <a class="cu-button" href="<?=e(sq_link(['document'=>$q['id'],'pdf'=>1]))?>">Download original PDF</a></p></section><?php }
        elseif($q['status']!=='cancelled')echo '<section class="panel"><p class="error">No archived document exists for this quotation. Contact an administrator.</p></section>';
        return;
    }
    [$rows,$s,$review,$token]=qi_context($p,$q);$t=$review['totals'];$loss=$t['profit']<0;$admin=in_array('system_admin',$u['roles'],true);
    ?>
    <section class="panel qd-options qi-readiness">
      <h2>Quotation readiness review</h2>
      <p>Issuing permanently locks this draft and archives the exact PDF. It does not email the customer. Save any edits before reviewing.</p>
      <p><strong>Payment:</strong> <?=e($review['payment'])?> · <strong>Total incl GST:</strong> <?=e(ql_money($t['total']))?> · <strong>Gross profit:</strong> <?=e(ql_money($t['profit']))?> · <strong>Margin:</strong> <?=e($t['margin']===null?'—':number_format($t['margin'],1).'%')?></p>
      <?php if($review['errors']||($loss&&!$admin)):?>
      <div class="qi-blockers"><h3>Issuing blocked</h3><ul>
        <?php foreach($review['errors'] as $msg):?><li><?=e($msg)?></li><?php endforeach;?>
        <?php if($loss&&!$admin):?><li>Only a system administrator may issue a loss-making quotation.</li><?php endif;?>
      </ul></div>
      <?php else:?><p class="qi-ready">Required readiness checks passed.</p><?php endif;?>
      <?php if($review['warnings']):?>
      <div class="qi-warnings"><h3>Outstanding warnings (<?=count($review['warnings'])?>)</h3><ul><?php foreach($review['warnings'] as $msg):?><li><?=e($msg)?></li><?php endforeach;?></ul>
      <p>Review and acknowledge these warnings before issuing.</p></div>
      <?php endif;?>
      <?php if(!$review['errors']&&(!$loss||$admin)):?>
      <form method="post" action="<?=e(sq_link())?>">
        <?php ql_fields($q,'qi_issue');?>
        <input type="hidden" name="review_token" value="<?=e($token)?>">
        <label class="qd-check"><input type="checkbox" name="confirm_issue" value="1" required><span>I have reviewed the saved customer details, delivery, prices, payment terms and document.</span></label>
        <?php if($review['warnings']):?><label class="qd-check"><input type="checkbox" name="confirm_warnings" value="1" required><span>I acknowledge all <?=count($review['warnings'])?> outstanding warnings and wish to issue this quotation.</span></label><?php endif;?>
        <?php if($loss):?><label class="qd-check"><input type="checkbox" name="confirm_loss" value="1" required><span>I authorise this loss-making quotation.</span></label><label>Reason for authorising loss<input name="loss_reason" maxlength="250" required></label><?php endif;?>
        <button>Issue and lock quotation</button>
      </form><?php endif;?>
    </section><?php
}
function qi_serve_archive(PDO $p,array $q):never {
    $i=sq_one($p,'SELECT filename,pdf_data,pdf_sha256 FROM cgs_quotation_issues WHERE quotation_id=?',[$q['id']]);
    if(!$i){http_response_code(404);exit('Original issued PDF not found.');}
    $bytes=$i['pdf_data'];if(!preg_match('/^CGS-Q[0-9]+-R[0-9]+\.pdf$/D',$i['filename'])||!is_string($bytes)||!hash_equals($i['pdf_sha256'],hash('sha256',$bytes))||!str_starts_with($bytes,'%PDF-')){http_response_code(503);exit('Archived PDF integrity check failed.');}
    header('Content-Type: application/pdf');header('Cache-Control: private, no-store');header('Content-Disposition: '.(($_GET['pdf']??null)==='1'?'attachment':'inline').'; filename="'.$i['filename'].'"');echo $bytes;exit;
}
