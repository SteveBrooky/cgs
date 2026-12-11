<?php
declare(strict_types=1);
// Original order snapshot stays immutable after first dispatch; line indices remain stable.
function ds_sent(PDO $p,int $id):array{
 $out=[];foreach(cw_rows($p,'SELECT l.line_index,SUM(l.quantity) qty FROM cgs_dispatches h JOIN cgs_dispatch_lines l ON l.dispatch_id=h.id WHERE h.order_id=? GROUP BY l.line_index',[$id]) as $v)$out[(int)$v['line_index']]=(int)$v['qty'];return $out;
}
function ds_remaining(array $lines,array $sent):array{
 $out=[];foreach($lines as $i=>$l){if(!in_array($l['kind']??'',['sku','bundle'],true)){$out[$i]=$l;continue;}$n=iv_integer($l['quantity']??null,1);$done=$sent[$i]??0;if(!is_int($done)||$done<0||$done>$n)throw new InvalidArgumentException('Dispatch history exceeds original line.');if($done<$n){$l['quantity']=$n-$done;$out[$i]=$l;}}
 foreach($sent as $i=>$n)if(!isset($lines[$i])||!in_array($lines[$i]['kind']??'',['sku','bundle'],true))throw new InvalidArgumentException('Dispatch history refers to an unknown line.');return $out;
}
function ds_demand(PDO $p,int $id,array $lines):array{return iv_demand(ds_remaining($lines,ds_sent($p,$id)));}
function ds_selection(array $remaining,mixed $input):array{
 if(!is_array($input))throw new InvalidArgumentException('Enter dispatch quantities.');$selected=[];
 foreach($input as $i=>$value){if(!isset($remaining[$i])||!in_array($remaining[$i]['kind']??'',['sku','bundle'],true))throw new InvalidArgumentException('Unknown dispatch line.');$n=iv_integer($value);if($n>iv_integer($remaining[$i]['quantity'],1))throw new InvalidArgumentException('Dispatch exceeds outstanding line quantity.');if($n){$l=$remaining[$i];$l['quantity']=$n;$selected[$i]=$l;}}
 if(!$selected)throw new InvalidArgumentException('Enter at least one positive dispatch quantity.');$d=iv_demand($selected);if(!$d['qty']||array_filter($d['review'],fn($v)=>str_starts_with($v['reason'],'Cannot determine')))throw new InvalidArgumentException('Cannot determine physical stock for dispatch.');return [$selected,$d['qty']];
}
function ds_complete(array $remaining,array $selected):bool{foreach($remaining as $i=>$l)if(in_array($l['kind']??'',['sku','bundle'],true)&&($selected[$i]['quantity']??0)!=(int)$l['quantity'])return false;return true;}
function ds_stock_after(int $qty,int $own,int $total,int $physical):array{
 if($qty<=0||$own<$qty||$total<$own||$physical<$total)throw new InvalidArgumentException('Stock or reservations changed. Dispatch blocked.');return [$physical-$qty,$own-$qty];
}
function ds_production_ok(PDO $p,array $r):bool{return (bool)sq_one($p,'SELECT id FROM cgs_production_confirmations WHERE order_id=? AND order_key=? LIMIT 1',[$r['id'],ra_key($r)]);}
function ds_last(PDO $p,int $id):int{return (int)sq_one($p,'SELECT COALESCE(MAX(id),0) n FROM cgs_dispatches WHERE order_id=?',[$id])['n'];}
function ds_token(array $r,array $a,int $last):string{return hash('sha256',json_encode([ra_key($r),$a['release']['approvalKey'],$a['release']['last'],$last],JSON_THROW_ON_ERROR));}
function ds_code(int $id):string{return 'DS-'.str_pad((string)$id,5,'0',STR_PAD_LEFT);}
function ds_status(array $r):string{return !empty($r['dispatched_at'])?'Fully dispatched':(!empty($r['dispatch_started_at'])?'Partially dispatched':ucfirst($r['status']));}
function ds_lock_stock(PDO $p,array $lines):array{
 $ids=array_keys(iv_demand($lines)['qty']);sort($ids,SORT_NUMERIC);$locked=[];foreach($ids as $sku){$v=sq_one($p,'SELECT active FROM cgs_variants WHERE id=? FOR UPDATE',[$sku]);$level=sq_one($p,'SELECT * FROM cgs_stock_levels WHERE variant_id=? FOR UPDATE',[$sku]);$rows=ia_rows($p,(int)$sku,true);$locked[$sku]=[$v,$level,$rows];}return $locked;
}
function ds_post(array $u):never{
 $production=($_POST['action']??'')==='ds_production';if(!allowed($u,$production?['operations','sales']:['delivery','operations'])){http_response_code(403);exit('Access denied.');}$p=db();$id=0;
 try{$id=cu_int($_POST['id']??null);$p->beginTransaction();$r=sq_one($p,'SELECT * FROM cgs_sales_orders WHERE id=? FOR UPDATE',[$id]);if(!$r||$r['status']!=='confirmed'||!empty($r['dispatched_at']))throw new InvalidArgumentException('Order is not open for dispatch.');
 sq_one($p,'SELECT id FROM cgs_customers WHERE id=? FOR UPDATE',[$r['customer_id']]);$s=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);$lines=oa_offer($s)['lines'];
 // Lock all original SKU rows, then read current demand and allocation. No consistent reads before locks.
 $locked=ds_lock_stock($p,$lines);
 [$s,$a]=ff_load($p,$r);$last=ds_last($p,$id);if(!hash_equals(ds_token($r,$a,$last),(string)($_POST['dispatch_token']??''))||($_POST['confirm_action']??'')!=='1')throw new InvalidArgumentException('Confirm action on the current order. Reload if it changed.');
 if($production){if(!$a['production']||ds_production_ok($p,$r))throw new InvalidArgumentException('No outstanding production confirmation.');$p->prepare('INSERT INTO cgs_production_confirmations(order_id,actor_id,order_key) VALUES (?,?,?)')->execute([$id,$u['id'],ra_key($r)]);$notice='Production manually confirmed. No stock moved.';}
 else{
 $result=ds_commit($p,$u,$r,$s,$a,$locked,$_POST);$notice=ds_code($result['id']).' recorded. '.($result['complete']?'All tracked physical order lines dispatched.':'Outstanding quantities retained.');}

 $p->commit();$_SESSION['ds_notice']=$notice;
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!$ex instanceof InvalidArgumentException)error_log((string)$ex);$_SESSION['ds_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to record dispatch. No changes committed.';}
 header('Location: '.ff_link($id?['order'=>$id]:[]),true,303);exit;
}
// Called only within a transaction holding the order, customer and relevant SKU locks.
function ds_commit(PDO $p,array $u,array $r,array $s,array $a,array $locked,array $input):array{
 if(!$p->inTransaction()||$r['status']!=='confirmed'||!empty($r['dispatched_at']))throw new InvalidArgumentException('Order is not open for dispatch.');
 if(empty($a['authorised']))throw new InvalidArgumentException('Current release authorisation and all readiness checks are required.');$id=(int)$r['id'];$lines=oa_offer($s)['lines'];$remaining=ds_remaining($lines,ds_sent($p,$id));[$selected,$quantities]=ds_selection($remaining,$input['qty']??null);ff_dispatch_policy_check(ff_delivery_policy($r,$s),!empty($r['dispatch_started_at']),$remaining,$selected,$a['dispatchPlan']??[]);$notes=sq_notes($input['notes']??'');if(preg_match_all('/./us',$notes)>2000)throw new InvalidArgumentException('Notes must be at most 2000 characters.');
 $p->prepare('INSERT INTO cgs_dispatches(order_id,actor_id,release_event_id,notes) VALUES (?,?,?,?)')->execute([$id,$u['id'],$a['release']['approval']['id'],$notes]);$dispatch=(int)$p->lastInsertId();
 foreach($selected as $i=>$l)$p->prepare('INSERT INTO cgs_dispatch_lines(dispatch_id,line_index,quantity,description) VALUES (?,?,?,?)')->execute([$dispatch,$i,$l['quantity'],$l['description']??'']);
 foreach($quantities as $sku=>$qty){[$v,$level,$rows]=$locked[$sku];if(empty($v['active'])||($level['supply_mode']??'')!=='warehouse')throw new InvalidArgumentException('Only active warehouse stock may be dispatched.');$own=0;foreach($rows as $row)if((int)$row['order_id']===$id)$own=(int)$row['quantity'];[$physical,$reserved]=ds_stock_after($qty,$own,ia_total($rows),(int)$level['on_hand']);$p->prepare('UPDATE cgs_stock_levels SET on_hand=?,updated_by=?,row_version=row_version+1 WHERE variant_id=?')->execute([$physical,$u['id'],$sku]);if($reserved)$p->prepare('UPDATE cgs_stock_allocations SET quantity=?,updated_by=? WHERE order_id=? AND variant_id=?')->execute([$reserved,$u['id'],$id,$sku]);else $p->prepare('DELETE FROM cgs_stock_allocations WHERE order_id=? AND variant_id=?')->execute([$id,$sku]);$reason=ds_code($dispatch).' / '.so_code($id);ia_event($p,$id,$sku,$own,$reserved,(int)$u['id'],$reason);$p->prepare('INSERT INTO cgs_stock_events(variant_id,actor_id,previous_count,new_count,previous_mode,new_mode,reason) VALUES (?,?,?,?,?,?,?)')->execute([$sku,$u['id'],$level['on_hand'],$physical,'warehouse','warehouse',$reason]);}
 $complete=ds_complete($remaining,$selected);$p->prepare('UPDATE cgs_sales_orders SET dispatch_started_at=COALESCE(dispatch_started_at,NOW()),dispatched_at=IF(?,NOW(),NULL) WHERE id=?')->execute([$complete?1:0,$id]);return ['id'=>$dispatch,'complete'=>$complete,'quantities'=>$quantities];
}
function ds_fields(array $r,array $a,int $last,string $action):void{foreach(['csrf'=>csrf(),'action'=>$action,'id'=>$r['id'],'dispatch_token'=>ds_token($r,$a,$last)] as $k=>$v)echo '<input type="hidden" name="'.e($k).'" value="'.e($v).'">';}
function ds_panel(PDO $p,array $u,array $r,array $s,array $a):void{
 $id=(int)$r['id'];$lines=oa_offer($s)['lines'];$sent=ds_sent($p,$id);$remaining=ds_remaining($lines,$sent);$last=ds_last($p,$id);echo '<section class="panel" id="ff-dispatch"><details class="ff-panel"'.((($a['focus']??null)==='ff-dispatch'||(!isset($a['focus'])&&!empty($a['authorised']))||isset($_SESSION['ds_notice'])||isset($_SESSION['ds_error']))?' open':'').'><summary>Dispatch <span class="ff-summary-status">'.e(ds_status($r)).'</span></summary><p>'.e(ds_status($r)).' · Delivery or customer collection recorded when goods actually leave.</p>';
 $policy=ff_delivery_policy($r,$s);$firstSplit=$policy==='split'&&empty($r['dispatch_started_at']);$fixed=$policy!=='legacy';$plan=$a['dispatchPlan']??[];if($fixed){$label=match($policy){'complete'=>'Deliver everything together','collection'=>'Collect complete order','split'=>$firstSplit?'Split delivery – available goods first':'Split delivery – final shipment','unknown'=>'Delivery preference requires review'};echo '<p><strong>'.e($label).'</strong> · Agreed freight retained; no additional customer charge is created by dispatch.</p>'; }
 foreach(['ds_notice','ds_error'] as $k)if(isset($_SESSION[$k])){echo '<p class="'.($k==='ds_error'?'error':'notice').'">'.e($_SESSION[$k]).'</p>';unset($_SESSION[$k]);}
 if(empty($r['dispatched_at'])&&$r['status']==='confirmed'&&!empty($a['production'])&&!ds_production_ok($p,$r)&&allowed($u,['operations','sales'])){echo '<form method="post" action="'.e(ff_link(['order'=>$id])).'">';ds_fields($r,$a,$last,'ds_production');echo '<label class="ra-check"><input type="checkbox" name="confirm_action" value="1" required><span>All required customisation and special work is complete; goods are physically ready.</span></label><button>Confirm production complete</button></form>';}
 $can=empty($r['dispatched_at'])&&!empty($a['authorised'])&&allowed($u,['delivery','operations']);if($can){echo '<form method="post" action="'.e(ff_link(['order'=>$id])).'">';ds_fields($r,$a,$last,'ds_dispatch');}
 echo '<div class="scroll"><table><thead><tr><th>Order item</th><th>Ordered</th><th>Dispatched</th><th>Outstanding</th>'.($can?'<th>Dispatch now</th>':'').'</tr></thead><tbody>';
 foreach($lines as $i=>$l){if(!in_array($l['kind']??'',['sku','bundle'],true))continue;$n=iv_integer($l['quantity'],1);$done=$sent[$i]??0;$left=$n-$done;echo '<tr><td>'.e($l['description']??'').'</td><td>'.$n.'</td><td>'.$done.'</td><td>'.$left.'</td>';if($can){$now=$firstSplit?($plan[$i]??0):$left;echo '<td>'.($left?($fixed?e($now).'<input type="hidden" name="qty['.e($i).']" value="'.$now.'">':'<input aria-label="Dispatch quantity" type="number" min="0" max="'.$left.'" step="1" required name="qty['.e($i).']" value="'.$left.'">'):'—').'</td>';}echo '</tr>';}
 echo '</tbody></table></div>';if($can)echo '<label>Dispatch notes (optional)<textarea name="notes" maxlength="2000"></textarea></label><label class="ra-check"><input type="checkbox" name="confirm_action" value="1" required><span>Confirm these goods have left the warehouse or been collected.</span></label><button>Record dispatch</button></form>';elseif(empty($r['dispatched_at']))echo '<p>Dispatch requires current Sales release authorisation and Delivery or Operations permission.</p>';
 echo '<h3>Dispatch history</h3>';foreach(cw_rows($p,'SELECT h.*,u.name actor FROM cgs_dispatches h JOIN users u ON u.id=h.actor_id WHERE h.order_id=? ORDER BY h.id DESC',[$id]) as $h){echo '<h4>'.e(ds_code((int)$h['id']).' · '.$h['created_at'].' · '.$h['actor']).'</h4>';foreach(cw_rows($p,'SELECT * FROM cgs_dispatch_lines WHERE dispatch_id=? ORDER BY line_index',[$h['id']]) as $l)echo '<p>'.e($l['description']).' — '.e($l['quantity']).'</p>';echo '<p>'.nl2br(e($h['notes'])).'</p>';}
 foreach(cw_rows($p,'SELECT h.*,u.name actor FROM cgs_production_confirmations h JOIN users u ON u.id=h.actor_id WHERE h.order_id=? ORDER BY h.id DESC',[$id]) as $h)echo '<p>Production confirmed: '.e($h['created_at'].' · '.$h['actor']).'</p>';echo '</details></section>';
}
