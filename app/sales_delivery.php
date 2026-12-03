<?php
declare(strict_types=1);
function sd_window(array $windows):?array {
 if(!$windows||in_array(null,$windows,true))return null;
 return [max(array_column($windows,0)),max(array_column($windows,1))];
}
function sd_risk(?array $window,?string $date):string {
 if(!$date)return 'No date set';if(!$window)return 'To be confirmed';if($window[0]>$date)return 'Late forecast';if($window[1]>$date)return 'At risk';return 'On track';
}
function sd_risk_html(string $status):string { $kind=match($status){'On track'=>'ok','Late forecast'=>'urgent','At risk','To be confirmed'=>'warning',default=>null};return $kind?'<strong class="iv-status iv-status--'.$kind.'">'.e($status).'</strong>':e($status); }
function sd_format(?array $window):string{return $window?cgs_display_date($window[0]).' – '.cgs_display_date($window[1]):'To be confirmed';}
function sd_post(array $u):never {
 if(!allowed($u,['sales'])){http_response_code(403);exit('Access denied.');}$p=db();$id=0;
 try{$id=cu_int($_POST['id']??null);$date=sq_date($_POST['promised_date']??'',true);$ready=isset($_POST['artwork_ready'])?1:0;$p->beginTransaction();$r=sq_one($p,'SELECT * FROM cgs_sales_orders WHERE id=? FOR UPDATE',[$id]);if(!$r||!in_array($r['status'],['recorded','confirmed'],true)||(int)$r['row_version']!==cu_int($_POST['row_version']??null))throw new InvalidArgumentException('Order changed or is no longer open. Reload and review.');if(!empty($r['dispatch_started_at']))throw new InvalidArgumentException('Delivery commitment changes after dispatch starts are not supported.');if($date!==$r['promised_date']&&!isset($_POST['agreed']))throw new InvalidArgumentException('Confirm the customer has agreed to the promised delivery or collection date.');
 $p->prepare('UPDATE cgs_sales_orders SET promised_date=?,artwork_ready=?,row_version=row_version+1 WHERE id=?')->execute([$date,$ready,$id]);audit((int)$u['id'],'sales_delivery_commitment',json_encode(['order'=>$id,'previous_date'=>$r['promised_date'],'new_date'=>$date,'previous_artwork'=>(int)$r['artwork_ready'],'new_artwork'=>$ready],JSON_THROW_ON_ERROR));$p->commit();unset($_SESSION['sd_form']);$_SESSION['sd_form']=['id'=>$id,'notice'=>'Delivery commitment saved.'];
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!($ex instanceof InvalidArgumentException))error_log((string)$ex);$_SESSION['sd_form']=['id'=>$id,'error'=>$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to save delivery commitment.','date'=>is_string($_POST['promised_date']??null)?substr($_POST['promised_date'],0,10):'','ready'=>isset($_POST['artwork_ready']),'agreed'=>isset($_POST['agreed'])];}if(!$id){$_SESSION['sq_error']='Unable to identify sales order.';sq_go(['tab'=>'orders']);}header('Location: '.sq_link(['order'=>$id]).'#delivery-assessment',true,303);exit;
}
function sd_assess(PDO $p,array $r,?array $global=null):array {
$s=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);$lines=ds_remaining(oa_offer($s)['lines'],ds_sent($p,(int)$r['id']));$d=iv_demand($lines);$global=$global??iv_open_demand($p);$dispatch=[];$delivery=[];$results=[];$manual=[];
 foreach($lines as $l){if(in_array($l['kind'],['heading','comment'],true))continue;$snap=$l['catalogue_snapshot']??[];if(is_string($snap))$snap=json_decode($snap,true,512,JSON_THROW_ON_ERROR);if($l['kind']==='service'&&($snap['classification']??'')==='extra'&&trim((string)($l['requirements']??''))==='')continue;if(in_array($l['kind'],['custom','service'],true)||trim((string)($l['requirements']??''))!=='')$manual[]=$l['description']??'Special requirements';}
 if($manual&&ds_production_ok($p,$r))$manual=[];foreach($d['review'] as $review)if(str_starts_with($review['reason'],'Cannot determine'))$manual[]=$review['description'];
 foreach($d['qty'] as $id=>$qty){try{[$v,$f,$x]=df_sku($p,(int)$id,$qty,false,(bool)$r['artwork_ready'],$r,$global);$results[]=[$v,$f,$x];$dispatch[]=$f['dispatch'];$delivery[]=$f['delivery'];}catch(InvalidArgumentException $ex){$manual[]='SKU '.$id.': '.$ex->getMessage();}}
 if($manual){$dispatch[]=null;$delivery[]=null;}$dw=sd_window($dispatch);$aw=sd_window($delivery);$collection=$r['fulfilment']==='collection';$w=$collection?$dw:$aw;
 return compact('dw','aw','w','collection','results','manual');
}
function sd_panel(PDO $p,array $r):void {
 if(!in_array($r['status'],['recorded','confirmed'],true)||!empty($r['dispatched_at']))return;
 echo '<section id="delivery-assessment" class="panel df-panel"><h2>Delivery assessment</h2><p>Complete order forecast, not a reservation. Confirmed orders take priority, then required date and order number. All existing reservations are protected.</p>';
 try{$assessment=sd_assess($p,$r);extract($assessment,EXTR_SKIP);
 echo '<dl class="df-breakdown">';foreach(['Required date'=>cgs_display_date($r['required_date'])?:'Not set','Promised date'=>cgs_display_date($r['promised_date'])?:'Not agreed','Estimated dispatch / readiness'=>sd_format($dw),($collection?'Estimated collection readiness':'Estimated delivery')=>sd_format($w),'Required date assessment'=>sd_risk($w,$r['required_date']),'Promised date assessment'=>sd_risk($w,$r['promised_date'])] as $k=>$v)echo '<dt>'.e($k).'</dt><dd>'.(str_ends_with($k,'assessment')?sd_risk_html($v):e($v)).'</dd>';echo '</dl>';
 foreach($manual as $m)echo '<p class="iv-status iv-status--warning">Manual review: '.e($m).'</p>';
 foreach($results as [$v,$f,$x]){echo '<details><summary>'.e($v['sku'].' — '.$v['name'].' · '.number_format($x['quantity']).' units · '.sd_format($collection?$f['dispatch']:$f['delivery'])).'</summary>';if($f['reason'])echo '<p>'.e($f['reason']).'</p>';df_supply_table($x,$f);echo '</details>';}
 }catch(Throwable $ex){error_log((string)$ex);echo '<p>Delivery forecast unavailable. Check migration 036 and PHP error log.</p>';}
 if(!empty($r['dispatch_started_at'])){echo '</section>';return;}$form=$_SESSION['sd_form']??[];if((int)($form['id']??0)===(int)$r['id']){unset($_SESSION['sd_form']);foreach(['error','notice'] as $k)if(isset($form[$k]))echo '<p class="'.$k.'">'.e($form[$k]).'</p>';}else $form=[];
 ?><form method="post" class="df-row" action="<?=e(sq_link(['order'=>$r['id']]))?>"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="sd_save"><input type="hidden" name="id" value="<?=e($r['id'])?>"><input type="hidden" name="row_version" value="<?=e($r['row_version'])?>"><label>Promised date<input type="date" name="promised_date" value="<?=e($form['date']??$r['promised_date']??'')?>"></label><label class="po-check"><input type="checkbox" name="artwork_ready" <?=!empty($form['ready']??$r['artwork_ready'])?'checked':''?>> All artwork approved / ready</label><label class="po-check"><input type="checkbox" name="agreed" <?=!empty($form['agreed'])?'checked':''?>> <?=e(empty($r['promised_date'])?'Customer agreed to promised date':'Customer agreed to revised promised date')?></label><button class="df-action">Save commitment</button></form><p>Changing a forecast does not change the promised date or archived documents.</p></section><?php
}
