<?php
declare(strict_types=1);
require_once __DIR__.'/display_date.php';
function sq_code(int $id):string{return 'Q-'.str_pad((string)$id,5,'0',STR_PAD_LEFT);}
function sq_reference(array $q):string{return sq_code((int)($q['quote_root_id']??$q['id']));}
function sq_link(array $params=[]):string{$link=url('sales').($params?'&'.http_build_query($params):'');if(function_exists('cgs_keep_source')&&((isset($params['order'])&&((string)($_GET['order']??'')===(string)$params['order']||($_SERVER['REQUEST_METHOD']??'GET')==='POST'))||(isset($params['view'])&&((string)($_GET['view']??'')===(string)$params['view']||($_SERVER['REQUEST_METHOD']??'GET')==='POST'))))return cgs_keep_source($link);return $link;}
function sq_go(array $params=[]):never{header('Location: '.sq_link($params),true,303);exit;}
function sq_date(mixed $v,bool $optional=false):?string{
 if($optional&&$v==='')return null;
 if(!is_string($v)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$v,$m)||(int)$m[1]<1000||!checkdate((int)$m[2],(int)$m[3],(int)$m[1]))throw new InvalidArgumentException('Enter a valid date.');return $v;
}
function sq_notes(mixed $v):string{if(!is_string($v)||!preg_match('//u',$v)||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$v)||preg_match_all('/./us',$v)>4000)throw new InvalidArgumentException('Notes must be at most 4000 characters.');return trim($v);}
function sq_validate(array $in):array{
 $date=sq_date($in['quote_date']??null);$until=sq_date($in['valid_until']??null);$required=sq_date($in['required_date']??'',true);
 if($until<$date)throw new InvalidArgumentException('Validity date cannot precede quotation date.');
 if($required!==null&&$required<$date)throw new InvalidArgumentException('Required delivery date cannot precede quotation date.');
 return ['customer_id'=>cu_int($in['customer_id']??null),'title'=>cu_text($in,'title',200,true),'quote_date'=>$date,'valid_until'=>$until,'required_date'=>$required,'customer_reference'=>cu_text($in,'customer_reference',100)?:null,'contact_id'=>cu_int($in['contact_id']??'0',true)?:null,'billing_address_id'=>cu_int($in['billing_address_id']??'0',true)?:null,'delivery_address_id'=>cu_int($in['delivery_address_id']??'0',true)?:null,'internal_notes'=>sq_notes($in['internal_notes']??''),'customer_notes'=>sq_notes($in['customer_notes']??'')];
}
function sq_one(PDO $p,string $sql,array $args):?array{$s=$p->prepare($sql);$s->execute($args);return $s->fetch()?:null;}
function sq_pick(PDO $p,int $cid,?int $id,string $kind):?array{
 if(!$id)return null;
 $sql=match($kind){'contact'=>'SELECT * FROM cgs_customer_contacts WHERE customer_id=? AND id=? AND active=1 FOR UPDATE','billing'=>'SELECT * FROM cgs_customer_addresses WHERE customer_id=? AND id=? AND active=1 AND billing=1 FOR UPDATE','delivery'=>'SELECT * FROM cgs_customer_addresses WHERE customer_id=? AND id=? AND active=1 AND delivery=1 FOR UPDATE'};
 $r=sq_one($p,$sql,[$cid,$id]);if(!$r)throw new InvalidArgumentException('Selected '.$kind.' is not active or does not belong to this customer.');return $r;
}
function sq_snapshot(array $c,?array $contact,?array $billing,?array $delivery):string{
 $pick=static fn(?array $r,array $keys)=>$r===null?null:array_intersect_key($r,array_flip($keys));
 $addr=['label','recipient','line1','line2','suburb','city','region','postcode'];
 return json_encode(['customer'=>$pick($c,['id','name','email','phone','nzbn','status','pricing_entitlement','payment_arrangement','credit_limit','credit_terms','credit_on_hold','credit_approved_at','deposit_percent']),'contact'=>$pick($contact,['name','position','email','phone','mobile']),'billing'=>$pick($billing,$addr),'delivery'=>$pick($delivery,$addr)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}
function sq_post(array $user):never{
 if(!allowed($user,['sales'])){http_response_code(403);exit('Access denied.');}
 $p=db();$id=0;$cid=0;
 try{$id=cu_int($_POST['id']??'0',true);$action=$_POST['action']??'';$p->beginTransaction();$old=null;
 if($id){$old=sq_one($p,'SELECT * FROM cgs_quotations WHERE id=? FOR UPDATE',[$id]);if(!$old||$old['status']!=='draft')throw new InvalidArgumentException('Only a current draft can be changed.');if((int)$old['row_version']!==cu_int($_POST['row_version']??null))throw new InvalidArgumentException('Quotation changed elsewhere. Reload before saving.');}
 if($action==='sq_cancel'){
 if(!$old||($_POST['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm draft cancellation.');$p->prepare("UPDATE cgs_quotations SET status='cancelled',updated_by=?,row_version=row_version+1 WHERE id=?")->execute([$user['id'],$id]);
 }elseif($action==='sq_save'){
 $v=sq_validate($_POST);$cid=$v['customer_id'];if($old&&(int)$old['customer_id']!==$cid)throw new InvalidArgumentException('Customer cannot be changed on an existing quotation.');
 $c=sq_one($p,'SELECT * FROM cgs_customers WHERE id=? FOR UPDATE',[$cid]);if(!$c||$c['status']==='inactive')throw new InvalidArgumentException('Choose a customer who is not inactive.');
 $contact=sq_pick($p,$cid,$v['contact_id'],'contact');$bill=sq_pick($p,$cid,$v['billing_address_id'],'billing');$del=sq_pick($p,$cid,$v['delivery_address_id'],'delivery');
 $snapshot=sq_snapshot($c,$contact,$bill,$del);
 $values=[...array_values($v),$snapshot];
 if($old){$p->prepare('UPDATE cgs_quotations SET customer_id=?,title=?,quote_date=?,valid_until=?,required_date=?,customer_reference=?,contact_id=?,billing_address_id=?,delivery_address_id=?,internal_notes=?,customer_notes=?,customer_snapshot=?,updated_by=?,row_version=row_version+1 WHERE id=?')->execute([...$values,$user['id'],$id]);}
 else{$p->prepare('INSERT INTO cgs_quotations(customer_id,title,quote_date,valid_until,required_date,customer_reference,contact_id,billing_address_id,delivery_address_id,internal_notes,customer_notes,customer_snapshot,created_by,updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([...$values,$user['id'],$user['id']]);$id=(int)$p->lastInsertId();}
 }else throw new InvalidArgumentException('Invalid quotation action.');
 audit((int)$user['id'],$action,sq_code($id));$p->commit();$_SESSION['sq_notice']=$action==='sq_cancel'?'Draft cancelled.':'Draft quotation saved.';sq_go(['view'=>$id]);
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!($ex instanceof InvalidArgumentException))error_log((string)$ex);$_SESSION['sq_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to save quotation. Check PHP error log.';sq_go($id?['view'=>$id]:['new'=>1,'customer'=>$cid]);}
}
function sq_status(string $status):string{return ucfirst($status);}
function sq_select(string $name,array $rows,?int $selected,string $label):void{?><label><?=e($label)?><select name="<?=e($name)?>"><option value="0">None selected</option><?php foreach($rows as $r):?><option value="<?=e($r['id'])?>" <?=((int)$r['id']===$selected)?'selected':''?>><?=e($r['name']??$r['label'])?></option><?php endforeach;?></select></label><?php }
/** Suggest a default only when the draft has no saved selection. */
function sq_preferred_selection(array $rows,string $flag,mixed $saved):?int{
 if($saved!==null&&(int)$saved>0)return (int)$saved;
 foreach($rows as $row)if(!empty($row[$flag]))return (int)$row['id'];
 return $rows?(int)$rows[0]['id']:null;
}
function sq_form(PDO $p,array $c,?array $r):void{
 $cid=(int)$c['id'];$contacts=cw_rows($p,'SELECT * FROM cgs_customer_contacts WHERE customer_id=? AND active=1 ORDER BY is_primary DESC,name,id',[$cid]);$addresses=cw_rows($p,'SELECT * FROM cgs_customer_addresses WHERE customer_id=? AND active=1 ORDER BY label,id',[$cid]);$billing=array_values(array_filter($addresses,fn($a)=>$a['billing']));$delivery=array_values(array_filter($addresses,fn($a)=>$a['delivery']));
 $choose=static fn(string $key,array $rows,string $flag):?int=>sq_preferred_selection($rows,$flag,$r[$key]??null);
 $today=date('Y-m-d');$until=(new DateTimeImmutable($today))->modify('+30 days')->format('Y-m-d');
 ?><section class="panel"><h2><?=e($r?sq_reference($r):'New draft quotation')?></h2><p><a href="<?=e(cu_link(['view'=>$cid]))?>"><?=e($c['name'])?></a> · <?=e(cu_code($cid))?> · <?=e(ucfirst($c['pricing_entitlement']))?> pricing · <?=e(cc_payment_label($c))?></p><?php if($c['status']!=='active'):?><p class="error">Customer status: <?=e($c['status'])?>. Review before issuing any future document.</p><?php endif;?><p class="cu-muted">Customer and commercial details are captured when saving this draft. Save the draft before adding items. Existing line prices remain unchanged when saving details. Suggested contact and addresses are captured when you save.</p><form method="post" action="<?=e(sq_link())?>"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=e($r['id']??0)?>"><input type="hidden" name="row_version" value="<?=e($r['row_version']??0)?>"><input type="hidden" name="customer_id" value="<?=$cid?>"><div class="cu-grid sq-detail-fields"><label>Quotation title<input name="title" required maxlength="200" value="<?=e($r['title']??'')?>"></label><label>Customer reference<input name="customer_reference" maxlength="100" value="<?=e($r['customer_reference']??'')?>"></label><label>Quotation date<input name="quote_date" type="date" required value="<?=e($r['quote_date']??$today)?>"></label><label>Valid until<input name="valid_until" type="date" required value="<?=e($r['valid_until']??$until)?>"></label><label>Required delivery date (optional)<input name="required_date" type="date" value="<?=e($r['required_date']??'')?>"></label><?php sq_select('contact_id',$contacts,$choose('contact_id',$contacts,'is_primary'),'Contact');sq_select('billing_address_id',$billing,$choose('billing_address_id',$billing,'default_billing'),'Billing address');sq_select('delivery_address_id',$delivery,$choose('delivery_address_id',$delivery,'default_delivery'),'Delivery address');?></div><div class="sq-detail-notes"><label>Customer-facing notes<textarea name="customer_notes" rows="3" maxlength="4000"><?=e($r['customer_notes']??'')?></textarea></label><label>Internal notes (not for customer)<textarea name="internal_notes" rows="3" maxlength="4000"><?=e($r['internal_notes']??'')?></textarea></label></div><button name="action" value="sq_save">Save draft quotation</button></form></section><?php
}
function sq_register_status(mixed $status,bool $register):string{
 return in_array($status,['all','draft','cancelled','issued','accepted','declined','superseded','withdrawn','expired'],true)?$status:($register?'draft':'all');
}
function sq_render(array $user):void{
 if(!allowed($user,['sales']))return;$p=db();foreach(['sq_notice'=>'notice','sq_error'=>'error'] as $k=>$class){if(isset($_SESSION[$k])){echo '<p class="'.$class.'">'.e($_SESSION[$k]).'</p>';unset($_SESSION[$k]);}}
 ?><div class="cu-toolbar"><a class="cu-button" href="<?=e(sq_link())?>">Sales dashboard</a><a class="cu-button" href="<?=e(sq_link(['tab'=>'register']))?>">Quotation register</a><a class="cu-button" href="<?=e(sq_link(['new'=>1]))?>">New quotation</a><a class="cu-button" href="<?=e(sq_link(['tab'=>'orders']))?>">Sales order register</a><a class="cu-button" href="<?=e(cu_link(['tab'=>'followups']))?>">Customer follow-ups</a></div><?php
 if(isset($_GET['order'])||($_GET['tab']??'')==='orders'){so_render($p);return;}
 if(isset($_GET['new'])){
 $cid=cu_int($_GET['customer']??'0',true);$c=$cid?sq_one($p,'SELECT * FROM cgs_customers WHERE id=?',[$cid]):null;
 if($c&&$c['status']!=='inactive'){sq_form($p,$c,null);return;}
 $q=is_string($_GET['q']??null)?substr($_GET['q'],0,200):'';$rows=cw_rows($p,"SELECT id,name,status FROM cgs_customers WHERE status<>'inactive' AND (name LIKE ? OR CONCAT('CGS-',LPAD(id,GREATEST(5,LENGTH(id)),'0')) LIKE ?) ORDER BY name LIMIT 100",['%'.$q.'%','%'.$q.'%']);
 ?><section class="panel"><h2>Select customer</h2><form method="get"><input type="hidden" name="page" value="sales"><input type="hidden" name="new" value="1"><label>Search name or customer code<input name="q" value="<?=e($q)?>"></label><button>Search</button></form><div class="scroll"><table><thead><tr><th>Customer</th><th>Status</th></tr></thead><tbody><?php foreach($rows as $x):?><tr><td><a href="<?=e(sq_link(['new'=>1,'customer'=>$x['id']]))?>"><?=e($x['name'])?></a> · <?=e(cu_code((int)$x['id']))?></td><td><?=e($x['status'])?></td></tr><?php endforeach;if(!$rows):?><tr><td colspan="2">No matching customers.</td></tr><?php endif;?></tbody></table></div><p>Showing up to 100 matches. <a href="<?=e(cu_link(['edit'=>0]))?>">Create a customer</a></p></section><?php return;
 }
 if(isset($_GET['view'])){
 $id=cu_int($_GET['view']);$r=sq_one($p,'SELECT * FROM cgs_quotations WHERE id=?',[$id]);if(!$r){echo '<p class="error">Quotation not found.</p>';return;}$snap=json_decode($r['customer_snapshot'],true,512,JSON_THROW_ON_ERROR);
 ?><section class="panel"><h2><?=e(sq_reference($r))?> · <?=e($r['title'])?></h2><p><?=e(sq_status(qo_status($r)))?> · Revision <?=e($r['revision'])?> · <?=e($snap['customer']['name'])?></p><p>Quotation date: <?=e(cgs_display_date($r['quote_date']))?> · Valid until: <?=e(cgs_display_date($r['valid_until']))?></p><p>Saved pricing entitlement: <?=e($snap['customer']['pricing_entitlement'])?> · Payment: <?=e($snap['customer']['payment_arrangement'])?></p></section><?php
 ql_render($p,$r);
 qd_options($r);
 qi_panel($p,$r,$user);
 qr_panel($p,$r);
 qo_panel($p,$r);
 so_panel($p,$r);
 if($r['status']==='draft'){$c=sq_one($p,'SELECT * FROM cgs_customers WHERE id=?',[$r['customer_id']]);if($c&&$c['status']!=='inactive'){?><details class="panel ql-details"><summary>Customer and quotation details</summary><?php sq_form($p,$c,$r);?></details><?php }?><section class="panel"><h2>Cancel draft</h2><form method="post" action="<?=e(sq_link())?>"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="row_version" value="<?=e($r['row_version'])?>"><label class="sq-cancel-check"><input type="checkbox" required name="confirm" value="1"><span>Confirm cancellation (record retained)</span></label><button name="action" value="sq_cancel">Cancel quotation</button></form></section><?php }return;
 }
 $register=($_GET['tab']??'')==='register';
 if(!$register){$counts=$p->query("SELECT COUNT(*) total,COUNT(CASE WHEN status='draft' THEN 1 END) drafts,COUNT(CASE WHEN status='cancelled' THEN 1 END) cancelled FROM cgs_quotations")->fetch();$follow=$p->query('SELECT COUNT(*) FROM cgs_customer_activity WHERE due_date IS NOT NULL AND completed_at IS NULL')->fetchColumn();?><div class="sq-grid"><?php foreach(['Draft quotations'=>$counts['drafts'],'Total quotations'=>$counts['total'],'Cancelled'=>$counts['cancelled'],'Open follow-ups'=>$follow] as $k=>$v):?><section class="panel"><p class="eyebrow"><?=e($k)?></p><h2><?=e($v)?></h2></section><?php endforeach;?></div><p>Quotation lines and totals are available inside each quotation. Accepted quotations can be converted to sales orders.</p><?php }
 $q=is_string($_GET['q']??null)?substr($_GET['q'],0,200):'';$status=sq_register_status($_GET['status']??null,$register);$cid=cu_int($_GET['customer']??'0',true);$pg=max(1,min(100000,cu_int($_GET['p']??'1')));$where=["(q.title LIKE ? OR c.name LIKE ? OR CONCAT('Q-',LPAD(COALESCE(q.quote_root_id,q.id),GREATEST(5,LENGTH(COALESCE(q.quote_root_id,q.id))),'0')) LIKE ? OR q.customer_reference LIKE ?)"];$args=array_fill(0,4,'%'.$q.'%');if($status==='expired'){$where[]="q.status='issued' AND q.valid_until < ?";$args[]=date('Y-m-d');}elseif($status==='issued'){$where[]="q.status='issued' AND q.valid_until >= ?";$args[]=date('Y-m-d');}elseif($status!=='all'){$where[]='q.status=?';$args[]=$status;}if($cid){$where[]='q.customer_id=?';$args[]=$cid;}$sql=' FROM cgs_quotations q JOIN cgs_customers c ON c.id=q.customer_id WHERE '.implode(' AND ',$where);$count=(int)sq_one($p,'SELECT COUNT(*) n'.$sql,$args)['n'];$offset=($pg-1)*50;$rows=cw_rows($p,'SELECT q.*,c.name AS customer_name'.$sql.' ORDER BY q.id DESC LIMIT 50 OFFSET '.$offset,$args);
 ?><section class="panel"><h2><?=$register?'Quotation register':'Recent quotations'?></h2><form method="get" class="cu-grid sq-register-filters"><input type="hidden" name="page" value="sales"><input type="hidden" name="tab" value="register"><input type="hidden" name="customer" value="<?=$cid?>"><label>Search quotation, customer or reference<input name="q" value="<?=e($q)?>"></label><label>Status<select name="status"><?php foreach(['all','draft','cancelled','issued','accepted','declined','superseded','withdrawn','expired'] as $s):?><option value="<?=$s?>" <?=$s===$status?'selected':''?>><?=e(ucfirst($s))?></option><?php endforeach;?></select></label><button>Search</button></form><p><?=e($count)?> matching quotations</p><div class="scroll"><table><thead><tr><th>Open</th><th>Customer</th><th>Title</th><th>Status</th><th>Valid until</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><a href="<?=e(cgs_source_link(sq_link(['view'=>$r['id']])))?>"><?=e(sq_reference($r))?> · R<?=e($r['revision'])?></a></td><td><?=e($r['customer_name'])?></td><td><?=e($r['title'])?></td><td><?=e(sq_status(qo_status($r)))?></td><td><?=e(cgs_display_date($r['valid_until']))?></td></tr><?php endforeach;if(!$rows):?><tr><td colspan="5">No quotations found.</td></tr><?php endif;?></tbody></table></div><?php $params=['tab'=>'register','q'=>$q,'status'=>$status,'customer'=>$cid];if($pg>1):?><a href="<?=e(sq_link($params+['p'=>$pg-1]))?>">Previous</a> <?php endif;if($pg*50<$count):?><a href="<?=e(sq_link($params+['p'=>$pg+1]))?>">Next</a><?php endif;?></section><?php
}
