<?php
declare(strict_types=1);
// Payment evidence is a cumulative verified amount, not an accounting receipt.
function ra_key(array $r):string{return hash('sha256',json_encode([(string)$r['id'],(string)($r['row_version']??0),(string)$r['total_cents'],$r['order_snapshot']],JSON_THROW_ON_ERROR));}
// Simulation clears only the test payment gate; it never represents received funds.
function ra_simulation_clear(array $r,array $s,?array $payment,array $config):bool{
 return in_array($config['environment']??'', ['dev','test'],true)&&($config['payment_mode']??'')==='harness'
 && ($r['sales_source']??'')==='online' && !empty($r['payment_id']) && isset($s['online_checkout'])
 && $payment!==null && (int)$payment['id']===(int)$r['payment_id'] && $payment['method']==='harness'
 && $payment['status']==='simulated_authorised' && $payment['currency']==='NZD'
 && (int)$r['total_cents']>0 && (int)$payment['amount_cents']===(int)$r['total_cents']
 && !empty($s['payment_reference']) && hash_equals((string)$payment['reference'],(string)$s['payment_reference']);
}
function ra_state(array $r,array $s,array $c,array $events,?array $simulationPayment=null,array $config=[]):array{
 $terms=(string)($s['payment']??'');$account=str_starts_with($terms,'Payment within ')||str_starts_with($terms,'Payment by ');
 $key=ra_key($r);$approvalKey=hash('sha256',$key.':'.($c['row_version']??0));if(ff_delivery_policy($r,$s)==='split'&&!empty($r['dispatch_started_at']))$approvalKey=hash('sha256',$approvalKey.':second-shipment:'.$r['dispatch_started_at']);$paid=0;$payment=null;$approval=null;$held=false;$last=0;
 foreach($events as $v){$last=(int)$v['id'];switch($v['event_type']){
 case 'hold':$held=true;$approval=null;break;
 case 'lift_hold':$held=false;$approval=null;break;
 case 'payment':$approval=null;if($account||$v['order_key']===$key){$paid=(int)$v['paid_cents'];$payment=$v;}break;
 case 'authorise':$approval=$v['order_key']===$approvalKey?$v:null;break;
 }}
 $base=ff_payment($s,$c);$eligible=($c['status']??'')==='active'&&empty($c['credit_on_hold'])&&$terms!==''&&(int)$r['total_cents']>0;
 $clear=$eligible&&($account?$base[0]:($terms==='Payment with order.'||preg_match('/^\d+(?:\.\d+)?% deposit; balance payable as agreed\.$/D',$terms))&&$paid>=(int)$r['total_cents']);
 // Simulated orders may proceed only in the local harness with matching persisted authorisation.
 $simulated=($r['sales_source']??'')==='online' && (isset($s['online_checkout']) && str_starts_with($terms,'Simulated payment'));
 $simulationClear=$simulated&&($c['status']??'')==='active'&&ra_simulation_clear($r,$s,$simulationPayment,$config);
 if($simulated){$clear=$simulationClear;$paid=0;$payment=null;}
 // An online account order must retain its matching hub authorisation. Changes in value require staff review.
 $onlineAccount=$account&&($r['sales_source']??'')==='online';
 $accountMatch=!$onlineAccount||($simulationPayment!==null&&(int)$simulationPayment['id']===(int)($r['payment_id']??0)&&$simulationPayment['method']==='account'&&$simulationPayment['status']==='account_authorised'&&$simulationPayment['currency']==='NZD'&&(int)$simulationPayment['amount_cents']===(int)$r['total_cents']&&!empty($s['payment_reference'])&&hash_equals((string)$simulationPayment['reference'],(string)$s['payment_reference']));
 if(!$accountMatch)$clear=false;
 $label=$clear?($account?'Approved account':'Payment confirmed'):(!$eligible||$account?$base[1]:'Payment outstanding');
 if(!$accountMatch)$label='Online account authorisation requires review';
 if($simulated)$label=$simulationClear?'Simulated payment — TEST fulfilment permitted':'Simulated payment — release blocked';
 return compact('key','approvalKey','paid','payment','approval','held','last','clear','label','account','simulated','simulationClear');
}
function ra_apply(array $a,array $state):array{
 $a['checks']['Payment']=[$state['clear'],$state['label']];$a['blockers']=array_keys(array_filter($a['checks'],fn($v)=>!$v[0]));
 if($state['held'])$a['blockers'][]='Release hold';
 $a['authorised']=!$a['blockers']&&$state['approval']!==null&&($a['releaseAllocated']??(!isset($a['needed'],$a['reserved'])||$a['needed']===$a['reserved']));
 $a['status']=$state['held']?'On hold':($a['blockers']?'Requires attention':($a['authorised']?'Release authorised':'Checks complete – release pending'));
 $a['release']=$state;return $a;
}
function ra_events(PDO $p,int $id):array{return cw_rows($p,'SELECT e.*,u.name actor_name FROM cgs_release_events e JOIN users u ON u.id=e.actor_id WHERE e.order_id=? ORDER BY e.id',[$id]);}
function ra_payment_methods():array{return ['bank'=>'Bank payment verified','cash_verified'=>'Cash received and verified','eftpos_verified'=>'EFTPOS verified','card_verified'=>'Card payment verified externally','stripe_verified'=>'Stripe verified manually','xero'=>'Xero verified','other'=>'Other verified method'];}
function ra_preferred_payment_method(array $r):string{
 if(($r['sales_source']??'')!=='direct')return 'bank';
 $s=json_decode($r['order_snapshot']??'{}',true);return match($s['direct_payment_method']??''){'cash'=>'cash_verified','eftpos'=>'eftpos_verified','card'=>'card_verified',default=>'bank'};
}
function ra_validate(array $r,array $a,array $in,string $today):array{
 $state=$a['release'];$event=$in['event']??'';if(!in_array($event,['payment','authorise','hold','lift_hold'],true))throw new InvalidArgumentException('Invalid release action.');
 if($r['status']!=='confirmed'||(!empty($r['dispatched_at'])&&!($event==='payment'&&!empty($state['account']))))throw new InvalidArgumentException('Confirm the order first.');
 if(($in['confirm_action']??'')!=='1')throw new InvalidArgumentException('Confirm the action.');
 if(!hash_equals($state['key'],(string)($in['order_key']??''))||!hash_equals($state['approvalKey'],(string)($in['approval_key']??''))||(string)$state['last']!==(string)($in['last_event']??''))throw new InvalidArgumentException('Order or release history changed. Reload and review.');
 $notes=sq_notes($in['notes']??'');if(($event!=='payment'&&$notes==='')||preg_match_all('/./us',$notes)>2000)throw new InvalidArgumentException('Enter a reason of at most 2000 characters.');$paid=$date=$method=null;$ref='';
 if($event==='payment'){
  if(!empty($state['simulated']))throw new InvalidArgumentException('Simulated orders cannot record real payment evidence.');
  $paid=ql_cents(ql_decimal($in['paid']??null,2,10));$mode=$in['payment_entry']??'total';if($mode==='additional'){if($paid<=0)throw new InvalidArgumentException('Enter a positive additional payment.');$paid+=$state['paid'];}elseif($mode!=='total')throw new InvalidArgumentException('Invalid payment entry mode.');if($paid>(int)$r['total_cents'])throw new InvalidArgumentException('Verified payment cannot exceed order total. Resolve excess in Xero.');
  $date=$in['payment_date']??'';if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4))||$date>$today)throw new InvalidArgumentException('Enter a valid payment date, not in the future.');
  $method=$in['method']??'';if(!is_string($method)||!array_key_exists($method,ra_payment_methods()))throw new InvalidArgumentException('Select verified payment method.');$ref=cu_text($in,'reference',120,true);if($mode==='additional'&&!empty($state['account'])&&$state['payment']!==null&&$ref===(string)$state['payment']['reference'])throw new InvalidArgumentException('This reference is already the latest recorded payment. Use Correct verified total if needed.');
 }elseif($event==='authorise'){if($a['blockers']||$a['authorised'])throw new InvalidArgumentException('Release is blocked or already authorised.');}
 elseif($event==='hold'&&$state['held'])throw new InvalidArgumentException('Order is already on hold.');
 elseif($event==='lift_hold'&&!$state['held'])throw new InvalidArgumentException('No release hold to lift.');
 return [$event,$event==='authorise'?$state['approvalKey']:$state['key'],$paid,$date,$method,$ref,$notes];
}
function ra_post(array $u):never{
 if(!allowed($u,['sales'])){http_response_code(403);exit('Access denied.');}$p=db();$id=0;
 try{$id=cu_int($_POST['id']??null);$p->beginTransaction();$r=sq_one($p,'SELECT * FROM cgs_sales_orders WHERE id=? FOR UPDATE',[$id]);if(!$r)throw new InvalidArgumentException('Order not found.');
 sq_one($p,'SELECT id FROM cgs_customers WHERE id=? FOR UPDATE',[$r['customer_id']]);
 // Lock the same SKU rows as the inventory allocation writer before reading readiness.
 if(($_POST['event']??'')==='authorise'){
  $snapshot=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);$d=iv_demand(oa_offer($snapshot)['lines']);$ids=array_keys($d['qty']);sort($ids,SORT_NUMERIC);
  foreach($ids as $sku){sq_one($p,'SELECT id FROM cgs_variants WHERE id=? FOR UPDATE',[$sku]);sq_one($p,'SELECT variant_id FROM cgs_stock_levels WHERE variant_id=? FOR UPDATE',[$sku]);ia_rows($p,(int)$sku,true);}
 }
 [, $a]=ff_load($p,$r);$v=ra_validate($r,$a,$_POST,date('Y-m-d'));
 if($v[0]==='payment'&&!empty($a['release']['account'])&&($_POST['payment_entry']??'total')==='additional'){foreach(ra_events($p,$id) as $ev)if($ev['event_type']==='payment'&&strcasecmp(trim((string)$ev['reference']),trim($v[5]))===0)throw new InvalidArgumentException('This payment reference is already recorded for this order. Use Correct verified total if needed.');}
 if($v[0]==='authorise')ra_allocate($p,$r,$a,(int)$u['id']);
 $p->prepare('INSERT INTO cgs_release_events(order_id,actor_id,event_type,order_key,paid_cents,payment_date,payment_method,reference,notes) VALUES (?,?,?,?,?,?,?,?,?)')->execute(array_merge([$id,$u['id']],$v));$p->commit();$_SESSION['ra_notice']='Release record saved. No stock dispatched.';
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!$ex instanceof InvalidArgumentException)error_log((string)$ex);$_SESSION['ra_error_event']=($_POST['event']??'');$_SESSION['ra_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to save release record.';}
 header('Location: '.ff_link($id?['order'=>$id]:[]),true,303);exit;
}
// Authorisation and allocation are committed together; caller holds order and SKU locks.
function ra_allocate(PDO $p,array $r,array $a,int $actor):void{
 foreach($a['items'] as $item){$sku=(int)$item['id'];$new=(int)($item['release_qty']??$item['needed']);$old=(int)$item['reserved'];if($old===$new)continue;
  $variant=sq_one($p,'SELECT active FROM cgs_variants WHERE id=? FOR UPDATE',[$sku]);$level=sq_one($p,'SELECT * FROM cgs_stock_levels WHERE variant_id=? FOR UPDATE',[$sku]);$rows=ia_rows($p,$sku,true);$current=0;foreach($rows as $row)if((int)$row['order_id']===(int)$r['id'])$current=(int)$row['quantity'];
  if($current!==$old)throw new InvalidArgumentException('Allocation changed. Reload and review.');
  ia_validate($r['status'],!empty($variant['active']),$level,(int)$item['needed'],ia_total($rows)-$old,$new);
  if($old)$p->prepare('UPDATE cgs_stock_allocations SET quantity=?,updated_by=? WHERE order_id=? AND variant_id=?')->execute([$new,$actor,$r['id'],$sku]);
  else $p->prepare('INSERT INTO cgs_stock_allocations(order_id,variant_id,quantity,updated_by) VALUES (?,?,?,?)')->execute([$r['id'],$sku,$new,$actor]);
  ia_event($p,(int)$r['id'],$sku,$old,$new,$actor,'Allocated during Sales release authorisation');
 }
}
function ra_fields(array $r,array $state,string $event):void{foreach(['csrf'=>csrf(),'action'=>'ra_save','id'=>$r['id'],'event'=>$event,'order_key'=>$state['key'],'approval_key'=>$state['approvalKey'],'last_event'=>$state['last']] as $k=>$v)echo '<input type="hidden" name="'.e($k).'" value="'.e($v).'">';}
function ra_panel(array $u,array $r,array $a):void{
 $state=$a['release'];$paidInFull=(int)$r['total_cents']>0&&$state['paid']>=(int)$r['total_cents'];$feedback=isset($_SESSION['ra_error'])||isset($_SESSION['ra_notice']);$paymentError=isset($_SESSION['ra_error'])&&($_SESSION['ra_error_event']??'payment')==='payment';$releaseError=isset($_SESSION['ra_error'])&&!$paymentError;$focus=$a['focus']??null;$paymentSummary=!empty($state['simulated'])?$state['label'].' · No real funds received':($paidInFull?'Paid in full':$state['label']).' · Verified '.ql_money($state['paid']).' · Outstanding '.ql_money(max(0,(int)$r['total_cents']-$state['paid']));
 echo '<section class="panel" id="ff-payments"><details class="ff-panel"'.(($focus===null?$feedback:($paymentError||$focus==='ff-payments'))?' open':'').'><summary>Payments received <span class="ff-summary-status">'.e($paymentSummary).'</span></summary>';
 echo '<p>Order total incl. GST: '.e(ql_money((int)$r['total_cents'])).' · Verified paid to date: '.e(ql_money($state['paid'])).' · Outstanding: '.e(ql_money(max(0,(int)$r['total_cents']-$state['paid']))).'</p>';

 if(allowed($u,['sales'])&&$r['status']==='confirmed'&&(empty($r['dispatched_at'])||!empty($state['account']))){
 $outstanding=max(0,(int)$r['total_cents']-$state['paid']);
 if(!empty($state['simulated']))echo '<p><strong>'.e($state['label']).'</strong> · No real funds received. Use test stock only.</p>';
 if(empty($state['simulated']))foreach(['additional'=>'Record payment','total'=>'Correct verified total'] as $mode=>$heading){
 if($mode==='additional'&&$outstanding===0)continue;
 echo '<h3>'.e($heading).'</h3><p>'.($mode==='additional'?'Outstanding balance is prefilled. Change it for a partial payment.':'Enter the corrected cumulative total received; zero withdraws payment evidence.').' Verify externally first. Any change requires fresh release authorisation for remaining dispatches.</p><form method="post" action="'.e(ff_link(['order'=>$r['id']])).'">';ra_fields($r,$state,'payment');echo '<input type="hidden" name="payment_entry" value="'.e($mode).'"><label>'.($mode==='additional'?'Payment amount':'Corrected total paid').' (NZD incl. GST)<input name="paid" type="number" min="'.($mode==='additional'?'0.01':'0').'" max="'.e(number_format(($mode==='additional'?$outstanding:(int)$r['total_cents'])/100,2,'.','')).'" step="0.01" required value="'.e(number_format(($mode==='additional'?$outstanding:$state['paid'])/100,2,'.','')).'"></label><label>Payment / verification date<input type="date" name="payment_date" required max="'.e(date('Y-m-d')).'" value="'.e(date('Y-m-d')).'"></label><label>Method<select name="method">';$preferred=$mode==='total'&&isset($state['payment']['payment_method'])?$state['payment']['payment_method']:ra_preferred_payment_method($r);foreach(ra_payment_methods() as $method=>$label)echo '<option value="'.e($method).'"'.($method===$preferred?' selected':'').'>'.e($label).'</option>';echo '</select></label><label>Payment / receipt / Xero reference<input name="reference" maxlength="120" required><small>Use an external transaction or receipt reference, never card details.</small></label><label>Verification or correction notes (optional)<textarea name="notes" maxlength="2000"></textarea></label><label class="ra-check"><input type="checkbox" name="confirm_action" value="1" required><span>I have checked the funds received or correction.</span></label><button>'.e($heading).'</button></form>';
 }
 }else echo '<p>Payment recording is not available for this order or your role.</p>';
 if($paymentError&&$focus!==null){echo '<p class="error">'.e($_SESSION['ra_error']).'</p>';unset($_SESSION['ra_error'],$_SESSION['ra_error_event']);}
 echo '</details></section><section class="panel" id="ff-release"><details class="ff-panel"'.(($focus===null||$releaseError||$focus==='ff-release')?' open':'').'><summary>Release authorisation &amp; hold <span class="ff-summary-status">'.e($a['status']).'</span></summary>';
 foreach(['ra_notice','ra_error'] as $k)if(isset($_SESSION[$k])){echo '<p class="'.($k==='ra_error'?'error':'notice').'">'.e($_SESSION[$k]).'</p>';unset($_SESSION[$k],$_SESSION['ra_error_event']);}
 echo '<p>Release does not dispatch stock or create an invoice.</p>';
 if(!empty($r['dispatched_at']))echo '<p>Fully dispatched. No further release is required.</p>';
 elseif($a['blockers'])echo '<p>Release blocked: '.e(implode(', ',$a['blockers'])).'.</p>';
 elseif($a['authorised'])echo '<p>Release authorised. Proceed to Dispatch.</p>';
 if(allowed($u,['sales'])&&$r['status']==='confirmed'&&empty($r['dispatched_at'])){
 echo '<div class="ff-release-actions">';
 if(empty($r['dispatched_at']))foreach(($state['held']?['lift_hold'=>'Lift release hold']:(!$a['blockers']&&!$a['authorised']?['authorise'=>'Authorise release']:[])+['hold'=>'Place release hold']) as $event=>$label){echo '<div class="ff-release-action"><h3>'.e($label).'</h3>'.($event==='authorise'&&!($a['releaseAllocated']??($a['reserved']===$a['needed']))?'<p>Available unreserved stock will be allocated automatically when you authorise release. Physical stock is not deducted.</p>':'').'<form method="post" action="'.e(ff_link(['order'=>$r['id']])).'">';ra_fields($r,$state,$event);echo '<label>Reason<textarea name="notes" maxlength="2000" required></textarea></label><label class="ra-check"><input type="checkbox" name="confirm_action" value="1" required><span>Confirm '.e(strtolower($label)).'</span></label><button>'.e($label).'</button></form></div>';}
 echo '</div>';}elseif(empty($r['dispatched_at']))echo '<p>Sales or system administrator must authorise release for confirmed orders.</p>';
 echo '</details></section><section class="panel"><details class="ff-panel"><summary>Payment &amp; release audit history</summary>';
 echo '<div class="scroll"><table><thead><tr><th>Date / staff</th><th>Action</th><th>Verified total</th><th>Reference / method / date</th><th>Notes</th></tr></thead><tbody>';foreach(array_reverse(ra_events(db(),(int)$r['id'])) as $v)echo '<tr><td>'.e($v['created_at'].' · '.$v['actor_name']).'</td><td>'.e($v['event_type']).(!in_array($v['order_key'],[$state['key'],$state['approvalKey']],true)&&in_array($v['event_type'],['payment','authorise'],true)?' (prior review)' :'').'</td><td>'.e($v['paid_cents']===null?'—':ql_money((int)$v['paid_cents'])).'</td><td>'.e($v['reference'].' '.$v['payment_method'].' '.$v['payment_date']).'</td><td>'.nl2br(e($v['notes'])).'</td></tr>';echo '</tbody></table></div></details></section>';
}
