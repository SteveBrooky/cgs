<?php
declare(strict_types=1);
require_once __DIR__.'/display_date.php';
// Operational completion is not payment settlement or accounting completion.
function oc_account(array $snapshot):bool{
 $terms=(string)($snapshot['payment']??'');return str_starts_with($terms,'Payment within ')||str_starts_with($terms,'Payment by ');
}
function oc_state(array $r,array $snapshot,array $events):array{
 $s=['version'=>0,'complete'=>null,'invoice'=>null,'account'=>oc_account($snapshot)];
 foreach($events as $ev){$s['version']=max($s['version'],(int)$ev['id']);switch($ev['event_type']){case 'complete':$s['complete']=$ev;break;case 'reopen':$s['complete']=null;break;case 'invoice':$s['invoice']=$ev;break;case 'invoice_pending':$s['invoice']=null;break;}}
 $s['fully_dispatched']=($r['status']??'')==='confirmed'&&!empty($r['dispatched_at']);
 $s['invoice_due']=$s['account']&&($r['status']??'')==='confirmed'&&!empty($r['dispatch_started_at']);
 $s['invoice_pending']=$s['invoice_due']&&!$s['invoice'];
 $s['complete']=$s['fully_dispatched']?$s['complete']:null;
 return $s;
}
function oc_events(PDO $p,int $id):array{return cw_rows($p,'SELECT h.*,u.name actor FROM cgs_order_completion_events h JOIN users u ON u.id=h.actor_id WHERE h.order_id=? ORDER BY h.id',[$id]);}
function oc_validate(array $s,array $in,bool $canSales,bool $canComplete):array{
 $type=$in['event_type']??'';if(!is_string($type)||!in_array($type,['complete','reopen','invoice','invoice_pending'],true))throw new InvalidArgumentException('Unknown completion action.');
 if((string)($in['completion_version']??'')!==(string)$s['version']||($in['confirm_action']??'')!=='1')throw new InvalidArgumentException('Reload the order and confirm the current action.');
 $ref=qd_text($in['invoice_reference']??'',100);$notes=qd_text($in['notes']??'',1000);
 if(in_array($type,['invoice','invoice_pending'],true)){
  if(!$canSales||!$s['invoice_due'])throw new InvalidArgumentException('Invoice handover requires Sales access and a dispatched account order.');
  if($type==='invoice'&&($ref===''||preg_match('/[\r\n\t]/',$ref)))throw new InvalidArgumentException('Enter the Xero invoice reference on one line.');
  if($type==='invoice'&&$s['invoice']&&$ref===$s['invoice']['invoice_reference'])throw new InvalidArgumentException('This invoice reference is already recorded.');
  if($type==='invoice_pending'&&!$s['invoice'])throw new InvalidArgumentException('Invoice handover is already pending.');
  if($s['invoice']&&$notes==='')throw new InvalidArgumentException('Enter a reason for changing the recorded invoice handover.');
 }else{
  if(!$canComplete||!$s['fully_dispatched'])throw new InvalidArgumentException('Complete all physical dispatches before closing an order.');
  if($type==='complete'&&$s['complete'])throw new InvalidArgumentException('Order already completed.');
  if($type==='reopen'&&(!$s['complete']||$notes===''))throw new InvalidArgumentException('A completed order and reason are required to reopen.');
  $ref='';
 }
 if($type==='invoice_pending')$ref='';return [$type,$ref,$notes];
}
function oc_post(array $u):never{
 if(!allowed($u,['sales','operations','delivery'])){http_response_code(403);exit('Access denied.');}$p=db();$id=0;
 try{$id=cu_int($_POST['id']??null);$p->beginTransaction();$r=sq_one($p,'SELECT * FROM cgs_sales_orders WHERE id=? FOR UPDATE',[$id]);if(!$r||$r['status']!=='confirmed')throw new InvalidArgumentException('Confirmed order not found.');$snapshot=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);$s=oc_state($r,$snapshot,oc_events($p,$id));[$type,$ref,$notes]=oc_validate($s,$_POST,allowed($u,['sales']),true);
  if($type==='complete'){$remaining=ds_remaining(oa_offer($snapshot)['lines'],ds_sent($p,$id));foreach($remaining as $l)if(in_array($l['kind']??'',['sku','bundle'],true))throw new InvalidArgumentException('Physical quantities remain outstanding.');if(!sq_one($p,'SELECT id FROM cgs_dispatches WHERE order_id=? LIMIT 1',[$id]))throw new InvalidArgumentException('No dispatch history.');if(sq_one($p,'SELECT order_id FROM cgs_stock_allocations WHERE order_id=? LIMIT 1',[$id]))throw new InvalidArgumentException('Stock reservations remain; review before completion.');}
  $p->prepare('INSERT INTO cgs_order_completion_events(order_id,actor_id,event_type,invoice_reference,notes) VALUES (?,?,?,?,?)')->execute([$id,$u['id'],$type,$ref,$notes]);$p->commit();$_SESSION['oc_notice']=match($type){'complete'=>'Operational order completion recorded.','reopen'=>'Operational order reopened for review.','invoice'=>'Xero invoice handover recorded.','invoice_pending'=>'Invoice handover marked for review.'};
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!$ex instanceof InvalidArgumentException)error_log((string)$ex);$_SESSION['oc_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to save completion or handover. No changes committed.';}
 header('Location: '.ff_link($id?['order'=>$id]:[]).'#order-completion',true,303);exit;
}
function oc_fields(array $r,array $s,string $type):void{foreach(['csrf'=>csrf(),'action'=>'oc_save','id'=>$r['id'],'completion_version'=>$s['version'],'event_type'=>$type] as $k=>$v)echo '<input type="hidden" name="'.e($k).'" value="'.e($v).'">';}
function oc_confirm(string $text):void{echo '<label class="ra-check"><input type="checkbox" name="confirm_action" value="1" required><span>'.e($text).'</span></label>';}
function oc_invoice_label(array $s):string{return !$s['account']?'Not required – non-account order':($s['invoice']?'Recorded in Xero':($s['invoice_due']?'Awaiting Xero invoice':'Pending first dispatch'));}
function oc_panel(PDO $p,array $u,array $r,array $snapshot,?array $release=null,?string $focus=null):void{
 if($r['status']!=='confirmed')return;$events=oc_events($p,(int)$r['id']);$s=oc_state($r,$snapshot,$events);$error=isset($_SESSION['oc_error']);
 echo '<section class="panel" id="order-completion"><details class="ff-panel"'.($error||isset($_SESSION['oc_notice'])||$focus==='order-completion'?' open':'').'><summary>Order completion &amp; Xero handover</summary><p>Operational completion and invoice handover are independent. Review Payments received for outstanding customer payments. Accounting reconciliation remains in Xero.</p>';
 if($release!==null&&!empty($release['account']))echo '<p>Verified payment outstanding: '.e(ql_money(max(0,(int)$r['total_cents']-(int)$release['paid']))).'</p>';
 foreach(['oc_notice','oc_error'] as $k)if(isset($_SESSION[$k])){echo '<p class="'.($k==='oc_error'?'error':'notice').'">'.e($_SESSION[$k]).'</p>';unset($_SESSION[$k]);}
 echo '<details class="dt-dispatch'.($s['complete']?' dt-delivered':'').'"'.' open'.'><summary><span class="dt-title">Operational completion</span><span class="dt-status">'.e($s['complete']?'Completed':($s['fully_dispatched']?'Ready for completion':'Awaiting full dispatch')).'</span></summary><div class="dt-body">';
 if(!$s['fully_dispatched'])echo '<p>All physical quantities must be dispatched first.</p>';else{if($s['complete'])echo '<p class="notice">Operationally completed. No further operational action required. '.e(cgs_display_date($s['complete']['created_at']).' · '.$s['complete']['actor']).'</p><details'.($error?' open':'').'><summary>Reopen operational review</summary>';else echo '<p>Confirm all goods and any manually managed services or customisation have been fulfilled. Customer receipt confirmation is optional; check delivery progress before closing.</p>';echo '<form method="post">';oc_fields($r,$s,$s['complete']?'reopen':'complete');echo '<label>'.($s['complete']?'Reason for reopening':'Completion notes (optional)').'<textarea name="notes" maxlength="1000"'.($s['complete']?' required':'').'></textarea></label>';oc_confirm($s['complete']?'Reopen operational review (does not reverse dispatch).':'All order obligations have been fulfilled.');echo '<button>'.($s['complete']?'Reopen order review':'Mark order complete').'</button></form>';if($s['complete'])echo '</details>';}
 echo '</div></details><details class="dt-dispatch'.($s['invoice']?' dt-delivered':'').'"'.' open'.'><summary><span class="dt-title">Xero invoicing handover</span><span class="dt-status">'.e(oc_invoice_label($s)).'</span></summary><div class="dt-body">';
 if(!$s['account'])echo '<p>Prepaid / non-account sales are not part of the on-account invoice queue. Manage any required accounting entries in Xero.</p>';elseif(!$s['invoice_due'])echo '<p>Invoice task becomes due on first dispatch.</p>';else{echo '<p>Order total: '.e(ql_money((int)$r['total_cents'])).' incl. GST · Customer PO: '.e($r['customer_po']?:'Not supplied').'</p><p>Record the reference only after raising or verifying the invoice in Xero. For a partial dispatch, do not mark the handover complete until the full order has been invoiced or reconciled in Xero.</p>';if($s['invoice'])echo '<p>Invoice: <strong>'.e($s['invoice']['invoice_reference']).'</strong> · '.e(cgs_display_date($s['invoice']['created_at']).' · '.$s['invoice']['actor']).'</p>';if(allowed($u,['sales'])){if($s['invoice'])echo '<details'.($error?' open':'').'><summary>Amend Xero invoice / reopen handover</summary>';echo '<form method="post">';oc_fields($r,$s,'invoice');echo '<label>Xero invoice reference<input name="invoice_reference" maxlength="100" required value="'.e($s['invoice']['invoice_reference']??'').'"></label><label>'.($s['invoice']?'Reason for correction':'Notes (optional)').'<textarea name="notes" maxlength="1000"'.($s['invoice']?' required':'').'></textarea></label>';oc_confirm('Full order invoicing verified in Xero.');echo '<button>'.($s['invoice']?'Correct invoice reference':'Record Xero invoice').'</button></form>';if($s['invoice']){echo '<form method="post">';oc_fields($r,$s,'invoice_pending');echo '<label>Reason for reopening invoice handover<input name="notes" maxlength="1000" required></label>';oc_confirm('Return invoicing handover to pending review.');echo '<button>Reopen invoice handover</button></form></details>';}}else echo '<p>Sales staff record invoice references.</p>';}
 echo '</div></details>';if($events){echo '<details class="dt-audit"><summary>Completion and invoicing audit history</summary>';foreach(array_reverse($events) as $ev)echo '<p>'.e(cgs_display_date($ev['created_at']).' · '.$ev['actor'].' · '.str_replace('_',' ',$ev['event_type']).' · '.$ev['invoice_reference'].' '.$ev['notes']).'</p>';echo '</details>';}echo '</details></section>';
}
