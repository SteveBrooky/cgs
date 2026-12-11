<?php
declare(strict_types=1);
function dt_input(array $in,bool $collection):array {
 $v=[];foreach(['courier'=>120,'tracking_number'=>150,'tracking_url'=>1000,'notes'=>1000] as $k=>$max)$v[$k]=qd_text($in[$k]??'',$max);
 foreach(['courier','tracking_number','tracking_url'] as $k)if(preg_match('/[\r\n\t]/',$v[$k]))throw new InvalidArgumentException('Use single-line tracking details.');
 if($collection&&($v['courier']!==''||$v['tracking_number']!==''||$v['tracking_url']!==''))throw new InvalidArgumentException('Collection does not require courier details.');
 if($v['tracking_url']!==''&&(!filter_var($v['tracking_url'],FILTER_VALIDATE_URL)||strtolower((string)parse_url($v['tracking_url'],PHP_URL_SCHEME))!=='https'||parse_url($v['tracking_url'],PHP_URL_USER)!==null||parse_url($v['tracking_url'],PHP_URL_PASS)!==null))throw new InvalidArgumentException('Enter a valid HTTPS tracking link without credentials.');
 return $v;
}
function dt_events(PDO $p,int $id):array{return cw_rows($p,'SELECT t.*,u.name actor FROM cgs_dispatch_tracking_events t JOIN users u ON u.id=t.actor_id WHERE t.dispatch_id=? ORDER BY t.id DESC',[$id]);}
function dt_state(array $events):array{
 $s=['version'=>0,'tracking'=>null,'notified'=>null,'received'=>null];foreach($events as $event){$s['version']=max($s['version'],(int)$event['id']);$type=$event['event_type'];if(array_key_exists($type,$s)&&$s[$type]===null)$s[$type]=$event;}
 // A tracking amendment requires a new notification; receipt confirmation remains historical.
 if($s['tracking']&&$s['notified']&&(int)$s['tracking']['id']>(int)$s['notified']['id'])$s['notified']=null;return $s;
}
function dt_post(array $u):never{
 if(!allowed($u,['sales','operations','delivery'])){http_response_code(403);exit('Access denied.');}$p=db();$order=0;
 try{$id=cu_int($_POST['dispatch_id']??null);$p->beginTransaction();$h=sq_one($p,'SELECT * FROM cgs_dispatches WHERE id=? FOR UPDATE',[$id]);if(!$h)throw new InvalidArgumentException('Dispatch not found.');$order=(int)$h['order_id'];$r=sq_one($p,'SELECT * FROM cgs_sales_orders WHERE id=?',[$order]);$s=dt_state(dt_events($p,$id));if($s['version']!==cu_int($_POST['tracking_version']??null,true))throw new InvalidArgumentException('Tracking changed elsewhere. Reload and review.');$type=$_POST['event_type']??'';if(!in_array($type,['tracking','notified','received'],true))throw new InvalidArgumentException('Unknown tracking action.');
 $v=dt_input($type==='tracking'?$_POST:['notes'=>$_POST['notes']??''],$r['fulfilment']==='collection');
 if($type!=='tracking'&&($_POST['confirm_action']??'')!=='1')throw new InvalidArgumentException('Confirm the action.');if($type!=='tracking'&&$s[$type])throw new InvalidArgumentException('Already recorded.');
 if($type==='received'&&$r['fulfilment']==='collection')throw new InvalidArgumentException('Collection was recorded at dispatch.');
 $p->prepare('INSERT INTO cgs_dispatch_tracking_events(dispatch_id,actor_id,event_type,courier,tracking_number,tracking_url,notes) VALUES (?,?,?,?,?,?,?)')->execute([$id,$u['id'],$type,$v['courier'],$v['tracking_number'],$v['tracking_url'],$v['notes']]);$p->commit();$_SESSION['dt_notice']='Delivery information saved.';
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!$ex instanceof InvalidArgumentException)error_log((string)$ex);$_SESSION['dt_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to save delivery information.';}
 if($order&&isset($id)){$_SESSION['dt_focus']=['order'=>$order,'dispatch'=>$id,'type'=>is_string($_POST['event_type']??null)?$_POST['event_type']:'','error'=>isset($_SESSION['dt_error'])];}
 header('Location: '.ff_link($order?['order'=>$order]:[]),true,303);exit;
}
function dt_fields(int $id,int $version,string $type):void{foreach(['csrf'=>csrf(),'action'=>'dt_save','dispatch_id'=>$id,'tracking_version'=>$version,'event_type'=>$type] as $k=>$v)echo '<input type="hidden" name="'.e($k).'" value="'.e($v).'">';}
function dt_mail(array $r,array $h,array $snapshot,array $s):?string{
 $c=$snapshot['confirmed_customer']??[];$email=($c['contact']['email']??'')?:($c['customer']['email']??'');if(!filter_var($email,FILTER_VALIDATE_EMAIL))return null;$collection=$r['fulfilment']==='collection';$t=$s['tracking']??[];$body='Hello '.($c['contact']['name']??'').",\r\n\r\n".'Your order '.so_code((int)$r['id']).' '.($collection?'has been collected.':'has been dispatched.')."\r\nDispatch: ".ds_code((int)$h['id'])."\r\n";foreach(['courier'=>'Courier','tracking_number'=>'Tracking number','tracking_url'=>'Tracking link'] as $k=>$label)if(!$collection&&!empty($t[$k]))$body.=$label.': '.$t[$k]."\r\n";$body.="\r\nPlease refer to your delivery docket for the items in this dispatch.\r\n\r\nCoherent Golf Supplies";return 'mailto:'.$email.'?subject='.rawurlencode('CGS dispatch '.ds_code((int)$h['id'])).'&body='.rawurlencode($body);
}
// Presentation only: saved activities close by default; failed actions reopen.
function dt_section(string $title,string $status,bool $complete,bool $open):void{
 echo '<details class="dt-step"'.($open?' open':'').'><summary><span class="dt-title">'.e($title).'</span><span class="dt-status'.($complete?' dt-complete':'').'">'.e($status).'</span></summary><div class="dt-body">';
}
function dt_panel(PDO $p,array $u,array $r,array $snapshot):void{
 $rows=cw_rows($p,'SELECT * FROM cgs_dispatches WHERE order_id=? ORDER BY id DESC',[$r['id']]);if(!$rows)return;
 $focus=$_SESSION['dt_focus']??[];unset($_SESSION['dt_focus']);if((int)($focus['order']??0)!==(int)$r['id'])$focus=[];
 if($focus&&empty($focus['error'])){$state=dt_state(dt_events($p,(int)$focus['dispatch']));if($state['notified']&&($r['fulfilment']==='collection'||($state['tracking']&&$state['received'])))$focus=[];}
 echo '<section class="panel" id="dispatch-tracking"><details class="ff-panel"'.($focus||isset($_SESSION['dt_error'])?' open':'').'><summary>Delivery documentation &amp; tracking</summary><p>Open a dispatch to print its docket or update delivery progress.</p>';
 foreach(['dt_notice','dt_error'] as $key)if(isset($_SESSION[$key])){echo '<p class="'.($key==='dt_error'?'error':'notice').'">'.e($_SESSION[$key]).'</p>';unset($_SESSION[$key]);}
 foreach($rows as $i=>$h){
  $id=(int)$h['id'];$events=dt_events($p,$id);$s=dt_state($events);$t=$s['tracking']??[];$collection=$r['fulfilment']==='collection';$focused=(int)($focus['dispatch']??0)===$id;
  $failed=$focused&&!empty($focus['error'])?($focus['type']??''):'';
  $status=$collection?'Collected':($s['received']?'Received':'Dispatched');$trackingSummary=$collection?'Customer collection':($s['tracking']?'Tracking recorded':'Tracking pending');$notifySummary=$s['notified']?'Customer notified':'Notification pending';
  echo '<details class="dt-dispatch'.($collection||$s['received']?' dt-delivered':'').'"'.($focused||(!$focus&&$i===0)?' open':'').'><summary><span class="dt-title">'.e(ds_code($id).' · '.$h['created_at']).'</span><span class="dt-status'.($collection||$s['received']?' dt-complete':'').'">'.e($status).'</span><span class="dt-overview">'.e($trackingSummary.' · '.$notifySummary).'</span></summary><div class="dt-body">';
  echo '<p><a target="_blank" rel="noopener" href="'.e(ff_link(['docket'=>$id])).'">Open printable delivery docket</a></p>';
  if(!$collection){
   dt_section('Courier and tracking',$s['tracking']?'Recorded':'Not recorded',(bool)$s['tracking'],!$s['tracking']||$failed==='tracking');
   echo '<form method="post">';dt_fields($id,$s['version'],'tracking');foreach(['courier'=>'Courier','tracking_number'=>'Tracking number','tracking_url'=>'HTTPS tracking link (optional)'] as $k=>$label)echo '<label>'.e($label).'<input name="'.$k.'" value="'.e($t[$k]??'').'" maxlength="'.($k==='tracking_url'?1000:($k==='courier'?120:150)).'"></label>';
   echo '<label>Internal notes (optional)<textarea name="notes" maxlength="1000">'.e($t['notes']??'').'</textarea></label><button>Save tracking details</button></form>';if(!empty($t['tracking_url']))echo '<p><a target="_blank" rel="noopener noreferrer" href="'.e($t['tracking_url']).'">Track delivery</a></p>';echo '</div></details>';
  }
  $nextTracking=$collection||$s['tracking'];
  foreach(['notified'=>'Customer notification','received'=>'Delivery confirmation'] as $type=>$label){
   if($type==='received'&&$collection)continue;$done=$s[$type];$open=$failed===$type||(!$done&&$nextTracking&&($type==='notified'||$s['notified']));
   dt_section($label,$done?($type==='notified'?'Notification sent':'Receipt confirmed'):($type==='notified'?'Awaiting notification':'Awaiting delivery'),(bool)$done,(bool)$open);
   if($type==='notified'){$mail=dt_mail($r,$h,$snapshot,$s);echo $mail?'<p><a href="'.e($mail).'">Prepare customer email</a> (opens your email app; attach docket if required)</p>':'<p>No valid customer email recorded.</p>';}
   if($done){echo '<p>'.e($done['created_at'].' · '.$done['actor']).'</p>';if(!empty($done['notes']))echo '<p>'.nl2br(e($done['notes'])).'</p>';}
   else{echo '<form method="post">';dt_fields($id,$s['version'],$type);echo '<label class="ra-check"><input type="checkbox" name="confirm_action" value="1" required><span>'.($type==='notified'?'Customer notification sent':'Customer has received goods').'</span></label>';if($type==='received')echo '<label>Delivery notes (optional)<input name="notes" maxlength="1000"></label>';echo '<button>'.($type==='notified'?'Save notification':'Confirm delivery').'</button></form>';}
   echo '</div></details>';
  }
  if($events){echo '<details class="dt-audit"><summary>Delivery audit history</summary>';foreach($events as $ev)echo '<p>'.e($ev['created_at'].' · '.$ev['actor'].' · '.$ev['event_type'].' · '.$ev['courier'].' '.$ev['tracking_number'].' '.$ev['tracking_url'].' '.$ev['notes']).'</p>';echo '</details>';}
  echo '</div></details>';
 }echo '</details></section>';
}
function dt_docket_rows(array $lines,array $sent,array $current):array{
 $out=[];foreach($lines as $i=>$l){if(!in_array($l['kind']??'',['sku','bundle'],true))continue;$ordered=iv_integer($l['quantity'],1);$done=(int)($sent[$i]??0);$now=(int)($current[$i]??0);if($done>$ordered||$now>$done||$now<0)throw new InvalidArgumentException('Invalid dispatch history.');if($now||$ordered>$done)$out[]=['description'=>$l['description']??'','ordered'=>$ordered,'now'=>$now,'left'=>$ordered-$done];}return $out;
}
function dt_docket(array $u):never{
 if(!allowed($u,['sales','operations','delivery'])){http_response_code(403);exit('Access denied.');}$p=db();$id=cu_int($_GET['docket']);$h=sq_one($p,'SELECT * FROM cgs_dispatches WHERE id=?',[$id]);if(!$h){http_response_code(404);exit('Dispatch not found.');}$r=sq_one($p,'SELECT * FROM cgs_sales_orders WHERE id=?',[$h['order_id']]);$snapshot=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);$c=$snapshot['confirmed_customer']??[];$lines=oa_offer($snapshot)['lines'];$sent=[];$current=[];foreach(cw_rows($p,'SELECT l.line_index,SUM(l.quantity) qty FROM cgs_dispatch_lines l JOIN cgs_dispatches h ON h.id=l.dispatch_id WHERE h.order_id=? AND h.id<=? GROUP BY l.line_index',[$r['id'],$id]) as $v)$sent[(int)$v['line_index']]=(int)$v['qty'];foreach(cw_rows($p,'SELECT line_index,quantity FROM cgs_dispatch_lines WHERE dispatch_id=?',[$id]) as $v)$current[(int)$v['line_index']]=(int)$v['quantity'];$rows=dt_docket_rows($lines,$sent,$current);$company=qd_settings($p);$t=dt_state(dt_events($p,$id))['tracking']??[];global $config;header('Cache-Control: no-store');header('Content-Type: text/html; charset=UTF-8');
 ?><!doctype html><html lang="en-NZ"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e(ds_code($id))?> — Delivery docket</title><link rel="stylesheet" href="<?=e($config['base_url'])?>/assets/dispatch_docket.css"><script src="<?=e($config['base_url'])?>/assets/dispatch_docket.js" defer></script></head><body><p class="tools"><button id="dt-print">Print / save as PDF</button></p><header><img src="<?=e($config['base_url'])?>/assets/brand/cgs-black.png" alt="Coherent Golf Supplies"><div><h1>Delivery docket</h1><strong><?=e(ds_code($id))?></strong><p><?=e(cgs_display_date(substr($h['created_at'],0,10)))?></p></div></header><p><?=e($company['trading_name'])?> · <?=e($company['email'])?> · <?=e($company['phone'])?></p><h2><?=e($r['fulfilment']==='collection'?'Customer collection':'Deliver to')?></h2><p><?=e($c['customer']['name']??'')?><br><?=e($c['contact']['name']??'')?><br><?=nl2br(e($r['fulfilment']==='collection'?'Collected by customer':qd_address($c['delivery']??null)))?></p><p>Sales order: <?=e(so_code((int)$r['id']))?><br>Customer reference: <?=e($r['customer_po']?:'Not supplied')?></p><?php if($r['fulfilment']!=='collection'):?><p>Courier: <?=e($t['courier']??'')?> · Tracking: <?=e($t['tracking_number']??'')?></p><?php endif;?><table><thead><tr><th>Item</th><th>Ordered</th><th>This dispatch</th><th>Outstanding at dispatch</th></tr></thead><tbody><?php foreach($rows as $v):?><tr><td><?=e($v['description'])?></td><td><?=e($v['ordered'])?></td><td><?=e($v['now'])?></td><td><?=e($v['left'])?></td></tr><?php endforeach;?></tbody></table><p>Received by: __________________________ &nbsp; Date: ______________</p><footer><?=e($company['trading_name'])?> · <?=e(ds_code($id))?> · Not a tax invoice</footer></body></html><?php exit;
}
