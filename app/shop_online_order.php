<?php
declare(strict_types=1);
require_once __DIR__.'/quotation_lines.php';
foreach(['sales','customer_workspace','sales_order','order_management','order_amendment','quotation_document','inventory','stock_allocation'] as $ooDependency) require_once __DIR__.'/'.$ooDependency.'.php';
unset($ooDependency);
// D3B.2A: record simulated purchases, without falsely marking money received or releasing goods.
function oo_one(PDO $p,string $sql,array $args):?array{$s=$p->prepare($sql);$s->execute($args);return $s->fetch(PDO::FETCH_ASSOC)?:null;}
function oo_money(int $c):string{return sprintf('%d.%02d',intdiv($c,100),$c%100);}
function oo_lines(array $q):array{
 $lines=[];$goods=0;
 foreach($q['lines'] as $l){
  $qty=$l['qty'];$unit=$l['unit'];$cost=$l['order_cost']??null;$parts=$l['order_parts']??null;
  if(!is_int($qty)||$qty<1||!is_int($unit)||$unit<1||!is_int($cost)||$cost<0||!is_array($parts)||!$parts)throw new InvalidArgumentException('Purchase requires staff recovery: original catalogue snapshot is incomplete.');
  $kind=match($l['kind']){'product'=>'sku','bundle'=>'bundle',default=>throw new InvalidArgumentException('Unsupported item')};
  $id=(int)($kind==='sku'?$l['variant']:$l['id']);if($id<1)throw new InvalidArgumentException('Missing catalogue item.');
  foreach($parts as $part)if(!is_int($part['variant_id'])||$part['variant_id']<1||!is_int($part['quantity'])||$part['quantity']<1)throw new InvalidArgumentException('Invalid component.');
  if($kind==='sku'&&(count($parts)!==1||$parts[0]['variant_id']!==$id||$parts[0]['quantity']!==1))throw new InvalidArgumentException('SKU snapshot mismatch.');
  $goods+=$qty*$unit;
  $lines[]=['kind'=>$kind,'catalogue_id'=>$id,'reference'=>$l['sku'],'description'=>trim($l['name'].' '.$l['variant_name']),'quantity'=>$qty,'unit_price'=>oo_money($unit),'unit_cost'=>oo_money($cost),'discount_percent'=>'0','requirements'=>'','catalogue_snapshot'=>['kind'=>$kind,'id'=>$id,'parts'=>$parts,'cost'=>oo_money($cost)]];
 }
 $d=$q['delivery'];if(!$lines||$goods!==$d['ex']-$d['freight']||array_sum($d['charges'])!==$d['freight'])throw new InvalidArgumentException('Purchase totals do not reconcile.');
 foreach($d['charges'] as $i=>$charge){if(!is_int($charge)||$charge<0)throw new InvalidArgumentException('Invalid freight.');if(!$charge)continue;$lines[]=['kind'=>'service','catalogue_id'=>null,'reference'=>'FREIGHT','description'=>'Delivery '.(count($d['charges'])>1?($i+1):''),'quantity'=>1,'unit_price'=>oo_money($charge),'unit_cost'=>'0.00','discount_percent'=>'0','requirements'=>'','catalogue_snapshot'=>['classification'=>'extra','basis'=>'per_order']];}
 $t=ql_commercial_totals($lines,'15','0');if($t['net']!==$d['ex']||$t['tax']!==$d['gst']||$t['total']!==$d['total'])throw new InvalidArgumentException('Sales totals do not reconcile.');return [$lines,$t];
}
function oo_record(PDO $p,array $config,array $payment,array $q,?array $a,?array $session=null):int{
 if(!in_array($config['environment']??'',['dev','test'],true)||!cl_can_review($q,$a))throw new InvalidArgumentException('Purchase cannot be recorded in this session.');
 $p->beginTransaction();try{
 $r=oo_one($p,'SELECT * FROM cgs_payment_requests WHERE id=? FOR UPDATE',[$payment['id']]);
 if(!$r||$r['currency']!=='NZD'||!hash_equals($r['checkout_key'],$payment['checkout_key']))throw new InvalidArgumentException('Payment is not authorised for this operation.');
 $accountPurchase=$r['method']==='account'&&in_array($r['status'],['pending','account_authorised'],true);
 if(!$accountPurchase&&!(ph_mode($config)==='harness'&&$r['method']==='harness'&&$r['status']==='simulated_authorised'))throw new InvalidArgumentException('Payment is not authorised for this operation.');
 $q=cl_snapshot($p,$r);if(!cl_can_review($q,$a))throw new InvalidArgumentException('Purchase owner mismatch.');
 $existing=oo_one($p,'SELECT id FROM cgs_sales_orders WHERE payment_id=?',[$r['id']]);if($existing){$p->commit();return (int)$existing['id'];}
 $cid=(int)($q['customer_id']??0);if($cid<1||($a&&(int)$a['customer_id']!==$cid))throw new InvalidArgumentException('Customer linkage missing.');
 $c=oo_one($p,'SELECT * FROM cgs_customers WHERE id=? FOR UPDATE',[$cid]);if(!$c||$c['status']!=='active'||(!$a&&$c['system_key']!=='cash_sale')||($a&&$c['system_key']!==null))throw new InvalidArgumentException('Customer requires staff review.');
 if($accountPurchase){
  if(!$session||$r['status']!=='pending')throw new InvalidArgumentException('Account request requires review.');
  $fresh=sa_current($p,$session,true);
  if(!$fresh||!cl_can_review($q,$fresh)||(int)$fresh['customer_id']!==$cid||!sc_eligible($fresh,(int)$r['amount_cents'],sc_exposure($p,$cid,true)))throw new InvalidArgumentException('Account purchasing unavailable: credit hold, approval or available credit. Choose another payment method or contact CGS.');
  $terms=qd_payment($c);if(!sc_account_terms($terms))throw new InvalidArgumentException('Account terms require review.');
  $p->prepare("UPDATE cgs_payment_requests SET status='account_authorised' WHERE id=? AND status='pending'")->execute([$r['id']]);
  $p->prepare("INSERT INTO cgs_payment_events(payment_id,status) VALUES(?,'account_authorised')")->execute([$r['id']]);
 }else $terms='Simulated payment authorised — no money received.';
 [$lines,$t]=oo_lines($q);$company=oo_one($p,'SELECT * FROM cgs_company_settings WHERE id=1',[]);if(!$company)throw new RuntimeException('Company settings missing.');
 $mode=$q['delivery_key']==='collection'?'collection':'delivery';
 $customer=['customer'=>array_intersect_key($c,array_flip(['id','name','email','phone','nzbn','status','pricing_entitlement','payment_arrangement','credit_limit','credit_terms','credit_on_hold','credit_approved_at','deposit_percent','system_key'])),'contact'=>$q['contact'],'billing'=>$q['addresses']['billing'],'delivery'=>$mode==='delivery'?$q['addresses']['delivery']:null];
 $snapshot=['commercial_order'=>['order_terms'=>['title'=>'Online purchase','gst_percent'=>'15','discount_percent'=>'0','show_line_prices'=>1,'terms'=>'','customer_notes'=>''],'lines'=>$lines,'totals'=>$t,'company'=>$company],'confirmed_customer'=>$customer,'payment'=>$terms,'totals'=>$t,'online_checkout'=>$q,'payment_reference'=>$r['reference']];
 $notes=($accountPurchase?'Approved account purchase — no money received. Automatically confirmed. ':'SIMULATED PAYMENT — no money received. Automatically confirmed; test fulfilment only in the local payment harness. ').$q['delivery']['label'].'. Delivery charges ex GST: '.implode(', ',array_map('oo_money',$q['delivery']['charges'])).'. Freight cost not yet recorded.';
 $p->prepare("INSERT INTO cgs_sales_orders(sales_source,payment_id,customer_id,fulfilment,order_notes,order_snapshot,net_cents,gst_cents,total_cents) VALUES('online',?,?,?,?,?,?,?,?)")->execute([$r['id'],$cid,$mode,$notes,json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$t['net'],$t['tax'],$t['total']]);$id=(int)$p->lastInsertId();
 $order=oo_one($p,'SELECT * FROM cgs_sales_orders WHERE id=? FOR UPDATE',[$id]);
 if(!$order)throw new RuntimeException('New order missing.');
 oo_auto_confirm($p,$order);
 $p->commit();return $id;
 }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
// Called only inside the authorised payment/order transaction for a new online order.
function oo_auto_confirm(PDO $p,array $order):void{
 if(!$p->inTransaction()||$order['sales_source']!=='online'||$order['status']!=='recorded'||empty($order['payment_id']))throw new LogicException('New online order transaction required.');
 $id=(int)$order['id'];$now=date('Y-m-d H:i:s');
 $pdf=om_pdf($order,$now);
 $st=$p->prepare('INSERT INTO cgs_order_confirmations(order_id,confirmed_by,confirmed_at,pdf_data,pdf_sha256) VALUES (?,NULL,?,?,?)');
 $st->bindValue(1,$id,PDO::PARAM_INT);$st->bindValue(2,$now);$st->bindValue(3,$pdf,PDO::PARAM_LOB);$st->bindValue(4,hash('sha256',$pdf));$st->execute();
 $p->prepare("UPDATE cgs_sales_orders SET status='confirmed',row_version=row_version+1 WHERE id=?")->execute([$id]);
 $order['status']='confirmed';$allocations=ia_confirm_online($p,$order,null);
 $details=['reason'=>'System – Online purchase','previous_status'=>'recorded','automatic_reservations'=>$allocations,'payment_id'=>(int)$order['payment_id']];
 $p->prepare("INSERT INTO cgs_order_events(order_id,event_type,actor_id,details) VALUES (?,'confirm',NULL,?)")->execute([$id,json_encode($details,JSON_THROW_ON_ERROR)]);
}
function oo_finish_session(array &$session,array $row,int $id):void{
 $session['completed_purchase']=['key'=>$row['checkout_key'],'id'=>$id];$session['cart']=[];
 foreach(['checkout','checkout_form','checkout_notice','checkout_return','payment_active_key','payment_secret','payment_retries','cart_notice'] as $k)unset($session[$k]);
 $session['cart_token']=bin2hex(random_bytes(32));
}
