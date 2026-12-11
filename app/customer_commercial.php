<?php
declare(strict_types=1);
require_once __DIR__.'/display_date.php';
require_once __DIR__.'/shop_credit.php';
function cc_decimal(mixed $v, int $whole, bool $positive=true): string {
 if(!is_string($v)||!preg_match('/^(?:[0-9]{1,'.$whole.'})(?:\.[0-9]{1,2})?$/D',trim($v)))throw new InvalidArgumentException('Enter a valid amount with up to two decimal places.');
 $n=(float)$v;if($positive&&$n<=0)throw new InvalidArgumentException('Amount must be greater than zero.');return number_format($n,2,'.','');
}
function cc_validate(string $action,array $in): array {
 if($action==='cc_pricing'){$v=$in['pricing_entitlement']??null;if(!in_array($v,['retail','trade'],true))throw new InvalidArgumentException('Select retail or trade pricing.');return ['pricing_entitlement'=>$v];}
 if($action!=='cc_payment')throw new InvalidArgumentException('Invalid commercial action.');
 $mode=$in['payment_arrangement']??null;if(!in_array($mode,['prepaid','account','deposit'],true))throw new InvalidArgumentException('Select payment arrangement.');
 $v=['payment_arrangement'=>$mode,'credit_limit'=>null,'credit_terms'=>null,'credit_on_hold'=>0,'deposit_percent'=>null];
 if($mode==='account'){$v['credit_limit']=cc_decimal($in['credit_limit']??null,10);$terms=$in['credit_terms']??null;if(!in_array($terms,['7','14','30','20th'],true))throw new InvalidArgumentException('Select credit terms.');$v['credit_terms']=$terms;$hold=$in['credit_on_hold']??'0';if(!in_array($hold,['0','1'],true))throw new InvalidArgumentException('Invalid credit hold.');$v['credit_on_hold']=(int)$hold;}
 if($mode==='deposit'){$v['deposit_percent']=cc_decimal($in['deposit_percent']??null,3);if((float)$v['deposit_percent']>=100)throw new InvalidArgumentException('Deposit must be less than 100%; use payment with order for full payment.');}
 return $v;
}
function cc_payment_label(array $r): string {
 return match($r['payment_arrangement']){'account'=>(!empty($r['credit_approved_at'])?(!empty($r['credit_on_hold'])||$r['status']!=='active'?'Credit on hold':'Approved account'):'Account not approved'),'deposit'=>'Deposit and balance',default=>'Payment with order'};
}
function cc_post(array $user): never {
 $action=$_POST['action']??'';if(!allowed($user,['sales'])||($action==='cc_payment'&&!allowed($user,['system_admin']))){http_response_code(403);exit('Access denied.');}
 $p=db();$id=0;
 try{$id=cu_int($_POST['id']??null);$version=cu_int($_POST['row_version']??null);$v=cc_validate($action,$_POST);$reason=cu_text($_POST,'reason',250,true);$p->beginTransaction();$s=$p->prepare('SELECT * FROM cgs_customers WHERE id=? FOR UPDATE');$s->execute([$id]);$old=$s->fetch();if(!$old)throw new InvalidArgumentException('Customer not found.');if(($old['system_key']??null)==='cash_sale')throw new InvalidArgumentException('Cash Sale is a protected system customer.');if((int)$old['row_version']!==$version)throw new InvalidArgumentException('Customer changed elsewhere. Reload and review before saving.');
 if($action==='cc_payment'){
 if($v['payment_arrangement']==='account'&&$old['status']!=='active'&&$v['credit_on_hold']===0)throw new InvalidArgumentException('Reactivate customer before enabling credit, or place credit on hold.');
 $v['credit_approved_by']=$v['payment_arrangement']==='account'?(int)$user['id']:null;
 $v['credit_approved_at']=$v['payment_arrangement']==='account'?$p->query('SELECT NOW()')->fetchColumn():null;
 }
 $before=array_intersect_key($old,$v);$sets=implode(',',array_map(fn($k)=>$k.'=?',array_keys($v)));$p->prepare('UPDATE cgs_customers SET '.$sets.',updated_by=?,row_version=row_version+1 WHERE id=?')->execute([...array_values($v),$user['id'],$id]);
 $p->prepare('INSERT INTO cgs_customer_commercial_history(customer_id,actor_id,event_type,previous_values,new_values,reason) VALUES (?,?,?,?,?,?)')->execute([$id,$user['id'],$action,json_encode($before,JSON_THROW_ON_ERROR),json_encode($v,JSON_THROW_ON_ERROR),$reason]);audit((int)$user['id'],$action,cu_code($id));$p->commit();$_SESSION['cu_notice']='Commercial arrangements saved.';
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!($ex instanceof InvalidArgumentException))error_log((string)$ex);$_SESSION['cu_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to save commercial arrangements. Check PHP error log.';}
 cu_go($id?['edit'=>$id,'commercial'=>1]:[]);
}
function cc_credit_overview(PDO $p,array $r):void {
 if(($r['payment_arrangement']??'')!=='account')return;
 $limit=(int)round((float)$r['credit_limit']*100);
 try{$committed=sc_exposure($p,(int)$r['id']);$available=sc_available($limit,$committed);$blocked=!empty($r['credit_on_hold'])||$r['status']!=='active'||empty($r['credit_approved_at']);}
 catch(Throwable $ex){error_log((string)$ex);?><p class="error">Credit assessment unavailable; review account orders.</p><?php return;}
 ?><div class="cw-credit" aria-label="Customer credit overview"><div><span>Approved credit limit</span><strong>$<?=e(number_format($limit/100,2))?></strong></div><div><span>Outstanding account balance</span><strong>$<?=e(number_format($committed/100,2))?></strong></div><div><span>Available credit</span><strong>$<?=e(number_format($blocked?0:$available/100,2))?></strong></div></div><?php if($blocked):?><p class="cu-muted">Account purchasing blocked: credit hold, inactive customer or approval outstanding.</p><?php endif;?><p class="cu-muted">NZD incl. GST · Account orders less verified payments recorded in CGS. Not a reconciled Xero balance.</p><?php
}
function cc_render(PDO $p,array $user,array $r): void {
 $id=(int)$r['id'];$admin=allowed($user,['system_admin']);
 ?><details class="panel cw-collapse" <?=isset($_GET['commercial'])?'open':''?>><summary>Commercial arrangements</summary><p>Pricing and payment arrangements are independent. All amounts NZD.</p><form method="post" action="<?=e(cu_link())?>"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="row_version" value="<?=e($r['row_version'])?>"><div class="cu-grid"><label>Pricing entitlement<select name="pricing_entitlement"><option value="retail" <?=$r['pricing_entitlement']==='retail'?'selected':''?>>Retail</option><option value="trade" <?=$r['pricing_entitlement']==='trade'?'selected':''?>>Trade</option></select></label><label>Reason for change<input name="reason" required maxlength="250"></label></div><button name="action" value="cc_pricing">Save pricing entitlement</button></form><hr><h3>Payment and credit</h3><p><strong><?=e(cc_payment_label($r))?></strong><?php if($r['payment_arrangement']==='account'):?> · Limit $<?=e($r['credit_limit'])?> · Terms <?=e($r['credit_terms']==='20th'?'20th of following month':$r['credit_terms'].' days')?><?php elseif($r['payment_arrangement']==='deposit'):?> · <?=e($r['deposit_percent'])?>% deposit<?php endif;?></p><?php if($r['credit_approved_at']): $a=$p->prepare('SELECT name FROM users WHERE id=?');$a->execute([$r['credit_approved_by']]);?><p class="cu-muted">Last credit approval / amendment: <?=e(cgs_display_date($r['credit_approved_at']))?> by <?=e($a->fetchColumn())?></p><?php endif;?>

 <?php if($admin):?><form method="post" action="<?=e(cu_link())?>"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="row_version" value="<?=e($r['row_version'])?>"><div class="cu-grid"><label>Payment arrangement<select name="payment_arrangement" data-commercial-mode><?php foreach(['prepaid'=>'Payment with order','account'=>'Approved credit account','deposit'=>'Deposit and balance'] as $k=>$label):?><option value="<?=$k?>" <?=$r['payment_arrangement']===$k?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></label><label>Credit limit (account only)<input name="credit_limit" data-commercial-credit <?=$r['payment_arrangement']==='account'?'':'disabled'?> inputmode="decimal" value="<?=e($r['credit_limit'])?>"></label><label>Credit terms (account only)<select name="credit_terms" data-commercial-credit <?=$r['payment_arrangement']==='account'?'':'disabled'?>><option value="">Select terms</option><?php foreach(['7'=>'7 days','14'=>'14 days','30'=>'30 days','20th'=>'20th of following month'] as $k=>$label):?><option value="<?=$k?>" <?=(string)$r['credit_terms']===(string)$k?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></label><label>Credit hold (account only)<select name="credit_on_hold" data-commercial-credit <?=$r['payment_arrangement']==='account'?'':'disabled'?>><option value="0" <?=!$r['credit_on_hold']?'selected':''?>>No</option><option value="1" <?=$r['credit_on_hold']?'selected':''?>>Yes</option></select></label><label>Deposit % (deposit only)<input name="deposit_percent" data-commercial-deposit <?=$r['payment_arrangement']==='deposit'?'':'disabled'?> inputmode="decimal" value="<?=e($r['deposit_percent'])?>"></label><label>Reason for decision<input name="reason" required maxlength="250"></label></div><p class="cu-muted">Saving an account explicitly approves its terms. Fields not applicable to the selected arrangement are cleared.</p><button name="action" value="cc_payment">Approve / save payment arrangement</button></form><?php else:?><p class="cu-muted">Only a System Administrator can approve or amend payment arrangements.</p><?php endif;?>
 <p class="cu-muted">Account orders remain outstanding until verified payments are recorded in CGS. Credit hold does not change pricing entitlement.</p></details><?php
}
function cc_history(PDO $p,int $id):void {
 $s=$p->prepare('SELECT h.*,u.name AS actor FROM cgs_customer_commercial_history h JOIN users u ON u.id=h.actor_id WHERE customer_id=? ORDER BY h.id DESC LIMIT 30');$s->execute([$id]);$history=$s->fetchAll();
 ?><details class="panel cw-collapse"><summary>Commercial decision history</summary><div class="scroll"><table><thead><tr><th>Date / staff</th><th>Decision</th><th>Previous</th><th>New</th><th>Reason</th></tr></thead><tbody><?php foreach($history as $h):?><tr><td><?=e(cgs_display_date($h['created_at']))?><br><?=e($h['actor'])?></td><td><?=e($h['event_type']==='cc_pricing'?'Pricing':'Payment / credit')?></td><td><?=e(cc_summary(json_decode($h['previous_values'],true)))?></td><td><?=e(cc_summary(json_decode($h['new_values'],true)))?></td><td><?=e($h['reason'])?></td></tr><?php endforeach;if(!$history):?><tr><td colspan="5">No commercial decisions recorded.</td></tr><?php endif;?></tbody></table></div></details><?php
}
function cc_summary(array $v): string {if(isset($v['pricing_entitlement']))return ucfirst($v['pricing_entitlement']);$m=$v['payment_arrangement']??'prepaid';return match($m){'account'=>'Account · $'.$v['credit_limit'].' · '.$v['credit_terms'].($v['credit_on_hold']?' · Hold':''),'deposit'=>'Deposit '.$v['deposit_percent'].'%',default=>'Payment with order'};}

// History is separate from credit exposure: cancelled orders remain visible.
function cc_credit_history_rows(PDO $p,int $customer):array {
 $q=$p->prepare("SELECT id,status,total_cents,order_snapshot FROM cgs_sales_orders WHERE customer_id=? ORDER BY id DESC");$q->execute([$customer]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
 $ev=$p->prepare("SELECT id,paid_cents,payment_date,reference FROM cgs_release_events WHERE order_id=? AND event_type='payment' ORDER BY id");$out=[];
 foreach($rows as $row){$check=$row;$check['status']='confirmed';if(sc_order_balance($check)===null)continue;
  $ev->execute([$row['id']]);$row['payments']=$ev->fetchAll(PDO::FETCH_ASSOC);$ev->closeCursor();$last=end($row['payments']);$check['paid_cents']=$last?$last['paid_cents']:0;
  $row['balance']=sc_order_balance($check);if($row['status']==='cancelled')$row['balance']['outstanding']=0;$out[]=$row;
 }return $out;
}
function cc_payment_movements(array $events):array {
 $previous=0;foreach($events as &$event){$total=(int)$event['paid_cents'];$event['movement']=$total-$previous;$previous=$total;}unset($event);return $events;
}
function cc_credit_history(PDO $p,array $r):void {
 if(!empty($r['system_key']))return;
 try{$rows=cc_credit_history_rows($p,(int)$r['id']);}catch(Throwable $ex){error_log((string)$ex);echo '<p class="error">Credit history unavailable.</p>';return;}
 if(!$rows&&($r['payment_arrangement']??'')!=='account')return;
 ?><details class="panel cw-collapse"><summary>Credit transaction history</summary><p class="cu-muted">Account orders, including cancellations, and all verified payment events. Amounts NZD incl. GST. Cancelled orders have no credit commitment; any funds received may require separate refund review. Payment movements are changes in the cumulative verified total, not independent receipts.</p><div class="scroll"><table class="cw-credit-history"><thead><tr><th>Order</th><th>Status</th><th class="cw-money">Order total</th><th class="cw-money">Verified paid</th><th class="cw-money">Outstanding</th><th>Payment references / dates</th></tr></thead><tbody><?php foreach($rows as $row):$b=$row['balance'];?><tr><td><a href="<?=e(sq_link(['order'=>$row['id']]))?>"><?=e(so_code((int)$row['id']))?></a></td><td><?=e(ucfirst($row['status']))?><?php if($row['status']==='cancelled'&&$b['paid']>0):?><br><small>Review refund</small><?php endif;?></td><?php foreach(['total','paid','outstanding'] as $k):?><td class="cw-money"><?=e(number_format($b[$k]/100,2))?></td><?php endforeach;?><td><?php foreach(cc_payment_movements($row['payments']) as $event):?><div class="cw-payment-event"><?=e($event['reference'])?> · <?=e(cgs_display_date($event['payment_date']))?><br><small><?=e(($event['movement']>=0?'+':'−').'$'.number_format(abs($event['movement'])/100,2))?> change · verified total $<?=e(number_format((int)$event['paid_cents']/100,2))?></small></div><?php endforeach;?></td></tr><?php endforeach;if(!$rows):?><tr><td colspan="6">No account orders.</td></tr><?php endif;?></tbody></table></div></details><?php
}
