<?php
declare(strict_types=1);
require_once __DIR__.'/display_date.php';
function qr_root(array $q):int{return (int)($q['quote_root_id']??$q['id']);}
function qr_plan(array $family,array $source):int {
 if($source['status']!=='issued')throw new InvalidArgumentException('Only the current issued quotation can be revised.');
 $max=0;$issued=0;
 foreach($family as $r){$max=max($max,(int)$r['revision']);if($r['status']==='draft')throw new InvalidArgumentException('A draft revision already exists. Open or cancel it first.');if($r['status']==='issued'){$issued++;if((int)$r['id']!==(int)$source['id'])throw new InvalidArgumentException('Select the current issued revision.');}if(in_array($r['status'],['accepted','declined'],true)&&(int)$r['revision']>=(int)$source['revision'])throw new InvalidArgumentException('This quotation has a later customer outcome.');}
 if($issued!==1)throw new InvalidArgumentException('No unique current issued quotation exists.');
 return $max+1;
}
function qr_family(PDO $p,int $root,bool $lock=false):array{
 return cw_rows($p,'SELECT id,quote_root_id,previous_issue_id,revision,status,quote_date,valid_until,row_version FROM cgs_quotations WHERE id=? OR quote_root_id=? ORDER BY revision,id'.($lock?' FOR UPDATE':''),[$root,$root]);
}
// All creation and issuing operations serialise on the original quotation row.
function qr_lock_root(PDO $p,int $id):void{
 $q=sq_one($p,'SELECT id,quote_root_id FROM cgs_quotations WHERE id=?',[$id]);
 if(!$q||!sq_one($p,'SELECT id FROM cgs_quotations WHERE id=? FOR UPDATE',[qr_root($q)]))throw new InvalidArgumentException('Quotation not found.');
}
function qr_predecessor(array $q,array $family):?int{
 if(empty($q['quote_root_id']))return null;
 $prior=(int)($q['previous_issue_id']??0);$issued=[];$drafts=[];
 foreach($family as $r){if($r['status']==='issued')$issued[]=(int)$r['id'];if($r['status']==='draft')$drafts[]=(int)$r['id'];if(in_array($r['status'],['accepted','declined'],true)&&(int)$r['revision']>=(int)$q['revision'])throw new InvalidArgumentException('A later customer outcome prevents issuing.');}
 if(!$prior||$issued!==[$prior]||$drafts!==[(int)$q['id']])throw new InvalidArgumentException('Revision history changed. The original must still be the current issued quotation.');
 return $prior;
}
function qr_dates(array $q,string $today):array{
 return [$today,(new DateTimeImmutable($today))->modify('+30 days')->format('Y-m-d'),!empty($q['required_date'])&&$q['required_date']>=$today?$q['required_date']:null];
}
function qr_create(PDO $p,int $id,int $version,int $uid,string $today):int{
 qr_lock_root($p,$id);
 $q=sq_one($p,'SELECT * FROM cgs_quotations WHERE id=? FOR UPDATE',[$id]);
 if(!$q||(int)$q['row_version']!==$version)throw new InvalidArgumentException('Quotation changed. Reload before creating a revision.');
 $root=qr_root($q);$next=qr_plan(qr_family($p,$root,true),$q);
 if(!sq_one($p,'SELECT quotation_id FROM cgs_quotation_issues WHERE quotation_id=?',[$id]))throw new InvalidArgumentException('Original issued PDF is missing. Contact an administrator.');
 [$date,$until,$required]=qr_dates($q,$today);
 $p->prepare('INSERT INTO cgs_quotations (customer_id,title,status,quote_date,valid_until,required_date,customer_reference,contact_id,billing_address_id,delivery_address_id,customer_snapshot,internal_notes,customer_notes,gst_percent,revision,created_by,updated_by,discount_percent,show_line_prices,show_acceptance,quote_root_id,previous_issue_id) SELECT customer_id,title,\'draft\',?,?,?,customer_reference,contact_id,billing_address_id,delivery_address_id,customer_snapshot,internal_notes,customer_notes,gst_percent,?,?,?,discount_percent,show_line_prices,show_acceptance,?,id FROM cgs_quotations WHERE id=?')->execute([$date,$until,$required,$next,$uid,$uid,$root,$id]);
 $new=(int)$p->lastInsertId();if(!$new)throw new RuntimeException('Revision creation failed.');
 $p->prepare('INSERT INTO cgs_quotation_lines (quotation_id,kind,catalogue_id,reference,description,quantity,unit_cost,unit_price,requirements,catalogue_snapshot,position,discount_percent) SELECT ?,kind,catalogue_id,reference,description,quantity,unit_cost,unit_price,requirements,catalogue_snapshot,position,discount_percent FROM cgs_quotation_lines WHERE quotation_id=? ORDER BY position,id')->execute([$new,$id]);
 audit($uid,'quotation_revision_created',sq_code($root).' revision '.$next.' from record '.$id);
 return $new;
}
function qr_post(array $u):never{
 if(!allowed($u,['sales'])){http_response_code(403);exit('Access denied.');}
 $p=db();$id=0;try{$id=cu_int($_POST['id']??null);if(($_POST['confirm_revision']??'')!=='1')throw new InvalidArgumentException('Confirm creation of a draft revision.');$p->beginTransaction();$new=qr_create($p,$id,cu_int($_POST['row_version']??null),(int)$u['id'],date('Y-m-d'));$p->commit();$_SESSION['sq_notice']='Draft revision created. The original remains issued until the replacement is issued. Review dates, customer details and costs.';sq_go(['view'=>$new]);}catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!($ex instanceof InvalidArgumentException))error_log((string)$ex);$_SESSION['sq_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to create revision. No changes committed.';sq_go($id?['view'=>$id]:[]);}
}
function qr_panel(PDO $p,array $q):void{
 $family=qr_family($p,qr_root($q));$draft=null;foreach($family as $r)if($r['status']==='draft')$draft=$r;
 ?><section class="panel"><h2>Quotation revisions</h2><?php if(!empty($q['previous_issue_id'])&&$q['status']==='draft'):?><p>The previous issued revision remains the current offer until this draft is issued, subject to its validity date. Review customer details, dates and costs before issuing.</p><?php endif;?><div class="scroll"><table><thead><tr><th>Revision</th><th>Status</th><th>Valid until</th><th>Original PDF</th></tr></thead><tbody><?php foreach($family as $r):?><tr><td><a href="<?=e(sq_link(['view'=>$r['id']]))?>">R<?=e(str_pad((string)$r['revision'],2,'0',STR_PAD_LEFT))?></a><?= (int)$r['id']===(int)$q['id']?' · Current view':''?></td><td><?=e(sq_status(qo_status($r)))?></td><td><?=e(cgs_display_date($r['valid_until']))?></td><td><?php if(in_array($r['status'],['issued','superseded','accepted','declined','withdrawn'],true)):?><a href="<?=e(sq_link(['document'=>$r['id'],'pdf'=>1]))?>">Download</a><?php else:?>—<?php endif;?></td></tr><?php endforeach;?></tbody></table></div><?php if($q['status']==='issued'&&$draft):?><p><a class="cu-button" href="<?=e(sq_link(['view'=>$draft['id']]))?>">Open draft revision</a></p><?php elseif($q['status']==='issued'):?><form method="post" action="<?=e(sq_link())?>"><?php ql_fields($q,'qr_create');?><label class="sq-cancel-check"><input type="checkbox" name="confirm_revision" value="1" required><span>Create an editable copy without altering the original issued document.</span></label><button>Create revision</button></form><?php endif;?></section><?php
}
