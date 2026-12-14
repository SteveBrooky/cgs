<?php
declare(strict_types=1);
function direct_draft_key(mixed $key):string{if(!is_string($key)||!preg_match('/\A[a-f0-9]{64}\z/D',$key))throw new InvalidArgumentException('Invalid sale draft.');return $key;}
function direct_draft_load(PDO $p,int $owner,string $key,bool $lock=false):array{
 $r=sq_one($p,'SELECT draft_key,customer_id,state_json,revision FROM cgs_direct_sale_drafts WHERE draft_key=? AND owner_id=?'.($lock?' FOR UPDATE':''),[direct_draft_key($key),$owner]);
 if(!$r)throw new InvalidArgumentException('Sale draft is no longer available. Return to Direct Sales.');
 $d=json_decode($r['state_json'],true,512,JSON_THROW_ON_ERROR);if($d['token']!==$key||(int)$d['customer']!==(int)$r['customer_id'])throw new RuntimeException('Invalid draft state.');return [$d,(int)$r['revision']];
}
function direct_draft_json(array $d):string{$json=json_encode($d,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);if(strlen($json)>2000000)throw new InvalidArgumentException('Sale draft is too large.');return $json;}
function direct_draft_create(PDO $p,int $owner,array $d):void{$p->prepare('INSERT INTO cgs_direct_sale_drafts(draft_key,owner_id,customer_id,state_json) VALUES(?,?,?,?)')->execute([$d['token'],$owner,$d['customer'],direct_draft_json($d)]);}
function direct_draft_save(PDO $p,int $owner,array $d,int $rev):void{
 $s=$p->prepare('UPDATE cgs_direct_sale_drafts SET state_json=?,revision=revision+1,updated_at=CURRENT_TIMESTAMP WHERE draft_key=? AND owner_id=? AND revision=?');$s->execute([direct_draft_json($d),$d['token'],$owner,$rev]);if($s->rowCount()!==1)throw new InvalidArgumentException('This draft changed in another window. Reload it before continuing.');
}
function direct_draft_delete(PDO $p,int $owner,string $key,int $rev):void{$s=$p->prepare('DELETE FROM cgs_direct_sale_drafts WHERE draft_key=? AND owner_id=? AND revision=?');$s->execute([$key,$owner,$rev]);if($s->rowCount()!==1)throw new InvalidArgumentException('This draft changed in another window. Reload it before continuing.');}
function direct_draft_rows(PDO $p,int $owner):array{$s=$p->prepare('SELECT d.draft_key,d.state_json,d.revision,d.updated_at,c.name FROM cgs_direct_sale_drafts d JOIN cgs_customers c ON c.id=d.customer_id WHERE d.owner_id=? ORDER BY d.updated_at DESC,d.draft_key');$s->execute([$owner]);return $s->fetchAll();}
function direct_discard_form(array $d,int $rev):void{
 echo '<form method="post" action="'.e(sq_link(['tab'=>'direct'])).'" class="direct-discard">';
 foreach(['csrf'=>csrf(),'action'=>'direct_sale','operation'=>'discard','token'=>$d['token'],'revision'=>(string)$rev] as $k=>$v)echo '<input type="hidden" name="'.e($k).'" value="'.e($v).'">';
 echo '<input type="hidden" name="discard_confirm" value="0"><button class="secondary" disabled>Discard draft</button></form>';
}
function direct_draft_home(PDO $p,int $owner):void{
 echo '<section class="panel"><h2>Sales in progress</h2><p>Drafts are private to your staff login. Prepared drafts do not hold stock; issued offers hold agreed available stock until expiry. No payment is recorded here.</p><p><a class="cu-button" href="'.e(sq_link(['tab'=>'direct','new_sale'=>1])).'">New sale</a></p>';
 $rows=direct_draft_rows($p,$owner);if(!$rows)echo '<p>No saved sales.</p>';
 foreach([false,true] as $assisted){echo '<h3>'.($assisted?'Assisted sales and offers':'Staff drafts').'</h3>';foreach($rows as $r){$d=json_decode($r['state_json'],true,512,JSON_THROW_ON_ERROR);if(!empty($d['assisted'])!==$assisted)continue;$label=$d['input']['cash_name']??'';$st=$assisted?(($d['assisted']['status']??'')==='withdrawn'?'Offer withdrawn — stock released':'Prepared — not issued'):([2=>'Products',3=>'Delivery',4=>'Freight',5=>'Review and payment'][$d['stage']??2]??'Products');if($assisted&&asr_enabled($GLOBALS['config']??[])){ $status=asr_status($p,$d['token'],(int)$r['revision']);if($status)$st=!empty($status['active'])?'Offer issued · expires '.asr_expiry_label($status['expires_at']):'Offer expired — stock released';}$total=$d['review']['row']['total_cents']??null;echo '<div class="direct-draft-row"><div><strong>'.e($r['name'].($label!==''?' — '.$label:'')).'</strong><p>'.e($st.' · '.count($d['items']).' SKU lines · Last saved '.$r['updated_at']).($total!==null?' · Last reviewed '.e(ql_money($total)):'').'</p></div><div class="direct-draft-actions"><a class="cu-button" href="'.e(sq_link(['tab'=>'direct','draft'=>$r['draft_key'],'resume'=>1])).'">'.($assisted?'View prepared sale':'Resume sale').'</a>';direct_discard_form($d,(int)$r['revision']);echo '</div></div>';}}
 echo '</section>';
}
function direct_assisted_render(PDO $p,array $d):void{
 $status=asr_enabled($GLOBALS['config']??[])?asr_status($p,$d['token'],(int)$GLOBALS['direct_draft_revision']):null;
 $r=$d['review']['row'];$s=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);echo '<section class="panel"><h2>'.(!empty($status['active'])?'Issued assisted offer':'Prepared assisted sale').'</h2><p>'.e($s['confirmed_customer']['customer']['name']).' · '.e($d['assisted']['recipient_email']).'</p><div class="scroll"><table class="so-numbers direct-review-table"><thead><tr><th>Item</th><th>Qty</th><th>Agreed available</th><th>Agreed backorder</th><th>Net ex GST</th></tr></thead><tbody>';
 foreach($s['commercial_order']['lines'] as $l){$st=$s['direct_delivery']['review_stock'][$l['catalogue_id']]??[];echo '<tr><td>'.e($l['description']).'</td><td>'.e($l['quantity']).'</td><td>'.e($st['ready']??'—').'</td><td>'.e($st['shortage']??'—').'</td><td>'.e(ql_money(ql_line_net($l))).'</td></tr>';}
 echo '</tbody><tfoot><tr><th colspan="4">Total ex GST</th><td>'.e(ql_money($r['net_cents'])).'</td></tr><tr><th colspan="4">GST</th><td>'.e(ql_money($r['gst_cents'])).'</td></tr><tr class="direct-review-grand"><th colspan="4">Total incl GST</th><td>'.e(ql_money($r['total_cents'])).'</td></tr></tfoot></table></div><p><strong>Agreed delivery: </strong>'.e(direct_delivery_label($s['direct_delivery']['key'])).'</p>';
 echo '<p>No automatic email, confirmed order or payment has been created. Issued offers hold the agreed available quantity; backorders are retained.</p><div class="direct-prepared-actions"><form method="post" action="'.e(direct_link()).'">';direct_fields($d,'assisted_edit');echo '<button>'.(!empty($status['active'])?'Withdraw &amp; edit':'Edit').'</button></form>';direct_discard_form($d,(int)$GLOBALS['direct_draft_revision']);echo '<a class="direct-return-link" href="'.e(sq_link(['tab'=>'direct'])).'">Return to sales in progress</a></div>';
 if(asr_enabled($GLOBALS['config']??[]))asr_staff_render($d,$status);
 echo '</section>';
}
