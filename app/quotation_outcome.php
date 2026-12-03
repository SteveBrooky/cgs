<?php
declare(strict_types=1);
require_once __DIR__.'/display_date.php';
// Expiry is derived from the NZ business date; it never rewrites an archived offer.
function qo_status(array $q,?string $today=null):string {
 return $q['status']==='issued' && $q['valid_until']<($today??date('Y-m-d'))?'expired':$q['status'];
}
function qo_validate(array $q,array $issue,array $in,string $today):array {
 if($q['status']!=='issued')throw new InvalidArgumentException('Only the current issued quotation can receive an outcome.');
 $out=$in['outcome']??null;
 if(!in_array($out,['accepted','declined','withdrawn'],true))throw new InvalidArgumentException('Choose a valid outcome.');
 if(($in['confirm_outcome']??null)!=='1')throw new InvalidArgumentException('Confirm the quotation outcome.');
 $date=sq_date($in['outcome_date']??null);
 if($date<substr($issue['issued_at'],0,10)||$date>$today)throw new InvalidArgumentException('Outcome date must be between the issue date and today.');
 if($out==='accepted'&&($today>$q['valid_until']||$date>$q['valid_until']))throw new InvalidArgumentException('This offer has expired. Issue a new revision before recording acceptance.');
 $name=cu_text($in,'contact_name',200,$out==='accepted');
 $method=$in['evidence_method']??null;
 if(!in_array($method,['email','phone','signed','in_person','other','internal'],true)||($out!=='withdrawn'&&$method==='internal'))throw new InvalidArgumentException('Choose how the outcome was confirmed.');
 $notes=sq_notes($in['outcome_notes']??'');
 if($out==='withdrawn'&&$notes==='')throw new InvalidArgumentException('Record the reason for withdrawal.');
 return [$out,$date,$name,$method,$notes];
}
function qo_plan(array $q,array $family,mixed $ack):array {
 $issued=[];$drafts=[];foreach($family as $r){if($r['status']==='issued')$issued[]=(int)$r['id'];if($r['status']==='draft')$drafts[]=(int)$r['id'];if($r['status']==='accepted')throw new InvalidArgumentException('A revision has already been accepted.');}
 if($issued!==[(int)$q['id']])throw new InvalidArgumentException('Only the current issued revision can receive an outcome.');
 if($drafts&&$ack!=='1')throw new InvalidArgumentException('Acknowledge cancellation of the outstanding draft revision.');
 return $drafts;
}
function qo_draft_token(array $family):string {
 $rows=[];foreach($family as $r)if($r['status']==='draft')$rows[]=[(int)$r['id'],(int)$r['row_version']];
 return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
}
function qo_post(array $u):never {
 if(!allowed($u,['sales'])){http_response_code(403);exit('Access denied.');}
 $p=db();$id=0;
 try{
  $id=cu_int($_POST['id']??null);$p->beginTransaction();qr_lock_root($p,$id);
  $q=sq_one($p,'SELECT * FROM cgs_quotations WHERE id=? FOR UPDATE',[$id]);
  if(!$q||(int)$q['row_version']!==cu_int($_POST['row_version']??null))throw new InvalidArgumentException('Quotation changed. Reload before recording an outcome.');
  $issue=sq_one($p,'SELECT issued_at FROM cgs_quotation_issues WHERE quotation_id=?',[$id]);
  if(!$issue)throw new InvalidArgumentException('Original issued document is missing.');
  [$out,$date,$name,$method,$notes]=qo_validate($q,$issue,$_POST,date('Y-m-d'));
  $family=qr_family($p,qr_root($q),true);
  if(($_POST['draft_token']??null)!==qo_draft_token($family))throw new InvalidArgumentException('Draft revision changed. Reload and review before recording an outcome.');
  $drafts=qo_plan($q,$family,$_POST['confirm_cancel_draft']??null);
  $p->prepare('INSERT INTO cgs_quotation_outcomes (quotation_id,outcome,outcome_date,recorded_by,contact_name,evidence_method,notes) VALUES (?,?,?,?,?,?,?)')->execute([$id,$out,$date,$u['id'],$name,$method,$notes]);
  $st=$p->prepare("UPDATE cgs_quotations SET status=?,updated_by=?,row_version=row_version+1 WHERE id=? AND status='issued' AND row_version=?");$st->execute([$out,$u['id'],$id,$q['row_version']]);if($st->rowCount()!==1)throw new RuntimeException('Outcome conflict.');
  foreach($drafts as $draft){$st=$p->prepare("UPDATE cgs_quotations SET status='cancelled',updated_by=?,row_version=row_version+1 WHERE id=? AND status='draft'");$st->execute([$u['id'],$draft]);if($st->rowCount()!==1)throw new RuntimeException('Draft conflict.');audit((int)$u['id'],'quotation_revision_cancelled','Outcome on record '.$id.'; draft '.$draft);}
  audit((int)$u['id'],'quotation_'.$out,sq_reference($q).' revision '.$q['revision']);$p->commit();$_SESSION['sq_notice']='Quotation '.$out.'. Original PDF retained. No order or payment created.';
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!($ex instanceof InvalidArgumentException))error_log((string)$ex);$_SESSION['sq_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to record outcome. No changes committed.';}
 sq_go($id?['view'=>$id]:[]);
}
function qo_panel(PDO $p,array $q):void {
 if(in_array($q['status'],['accepted','declined','withdrawn'],true)){
  $o=sq_one($p,'SELECT o.*,u.name AS recorder FROM cgs_quotation_outcomes o JOIN users u ON u.id=o.recorded_by WHERE o.quotation_id=?',[$q['id']]);
  ?><section class="panel"><h2>Quotation outcome · <?=e(sq_status($q['status']))?></h2><?php if($o):?><p>Outcome date: <?=e(cgs_display_date($o['outcome_date']))?> · Recorded <?=e(cgs_display_date($o['recorded_at']))?> by <?=e($o['recorder'])?></p><p>Contact: <?=e($o['contact_name']?:'Not recorded')?> · Method: <?=e(ucfirst(str_replace('_',' ',$o['evidence_method'])))?></p><p style="white-space:pre-wrap"><?=e($o['notes'])?></p><?php else:?><p>No historical outcome details recorded.</p><?php endif;if($q['status']==='accepted'):?><p>Accepted quotation retained. Use the sales order panel below to convert it.</p><?php endif;?></section><?php return;
 }
 if($q['status']!=='issued')return;
 $expired=qo_status($q)==='expired';$family=qr_family($p,qr_root($q));$drafts=array_filter($family,fn($r)=>$r['status']==='draft');
 ?><section class="panel"><h2>Record quotation outcome</h2><p>Record the customer's response or withdraw the offer. The original PDF remains unchanged. This does not send a notification.</p><?php if($expired):?><p class="error">This quotation has expired. Create and issue a new revision before accepting.</p><?php endif;?><form method="post" action="<?=e(sq_link())?>"><?php ql_fields($q,'qo_record');?><input type="hidden" name="draft_token" value="<?=e(qo_draft_token($family))?>"><div class="cu-grid"><label>Outcome<select name="outcome" required><option value="">Select outcome</option><?php if(!$expired):?><option value="accepted">Accepted by customer</option><?php endif;?><option value="declined">Declined by customer</option><option value="withdrawn">Withdrawn by CGS</option></select></label><label>Outcome date<input type="date" name="outcome_date" required value="<?=e(date('Y-m-d'))?>" max="<?=e(date('Y-m-d'))?>"></label><label>Customer contact (required for acceptance)<input name="contact_name" maxlength="200"></label><label>Confirmation method<select name="evidence_method" required><option value="">Select method</option><option value="email">Email</option><option value="phone">Phone</option><option value="signed">Signed quotation</option><option value="in_person">In person</option><option value="other">Other</option><option value="internal">Internal decision (withdrawal only)</option></select></label></div><label><span id="qo-notes-label">Additional notes / reference (optional)</span><textarea name="outcome_notes" maxlength="4000" rows="3"></textarea></label><script>(()=>{const l=document.getElementById("qo-notes-label"),f=l.closest("form");function update(){const w=f.elements.outcome.value==="withdrawn";l.textContent=w?"Reason for withdrawal (required)":"Additional notes / reference (optional)";f.elements.outcome_notes.required=w;f.elements.contact_name.required=f.elements.outcome.value==="accepted";}f.elements.outcome.addEventListener("change",update);update();})();</script><?php if($drafts):?><p class="error">Recording this outcome will cancel the outstanding draft revision.</p><label class="sq-cancel-check"><input type="checkbox" name="confirm_cancel_draft" value="1" required><span>I acknowledge cancellation of the outstanding draft revision.</span></label><?php endif;?><label class="sq-cancel-check"><input type="checkbox" name="confirm_outcome" value="1" required><span>I confirm this outcome is accurate and understand it cannot be edited here.</span></label><button>Record outcome</button></form></section><?php
}
