<?php
declare(strict_types=1);
// Outstanding account commitments net of verified cumulative receipts, not a reconciled receivables ledger.
function sc_account_terms(string $terms):bool {
 return str_starts_with($terms,'Payment within ') || str_starts_with($terms,'Payment by ');
}
// Payment events are cumulative totals, not individual receipts. The latest wins,
// including a correction to zero. Do not sum events or use simulated hub amounts.
function sc_order_balance(array $r):?array {
 if(($r['status']??'')==='cancelled')return null;
 $snapshot=json_decode($r['order_snapshot'],true,512,JSON_THROW_ON_ERROR);
 if(!is_array($snapshot)||!is_string($snapshot['payment']??null))throw new RuntimeException('Order payment terms require review.');
 if(!sc_account_terms($snapshot['payment']))return null;
 $total=max(0,(int)$r['total_cents']);$paid=max(0,(int)($r['paid_cents']??0));
 return ['total'=>$total,'paid'=>$paid,'outstanding'=>max(0,$total-$paid)];
}
function sc_commitments(array $rows):int {
 $total=0;foreach($rows as $r){$b=sc_order_balance($r);if($b!==null)$total+=$b['outstanding'];}return $total;
}
function sc_available(int $limit,int $committed):int{return max(0,$limit-$committed);}
function sc_rows(PDO $p,int $customer,bool $lock=false):array {
 if($lock&&!$p->inTransaction())throw new LogicException('Credit assessment requires an active transaction.');
 $suffix=$lock?' FOR UPDATE':'';
 $s=$p->prepare("SELECT id,status,total_cents,order_snapshot FROM cgs_sales_orders WHERE customer_id=? AND status<>'cancelled' ORDER BY id".$suffix);
 $s->execute([$customer]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
 $q=$p->prepare("SELECT id,paid_cents,payment_date,reference FROM cgs_release_events WHERE order_id=? AND event_type='payment' ORDER BY id DESC LIMIT 1".$suffix);
 foreach($rows as &$r){if(sc_order_balance($r)===null)continue;$q->execute([$r['id']]);$event=$q->fetch(PDO::FETCH_ASSOC);$q->closeCursor();if($event){$r['paid_cents']=$event['paid_cents'];$r['payment_date']=$event['payment_date'];$r['reference']=$event['reference'];}}
 unset($r);return $rows;
}
function sc_exposure(PDO $p,int $customer,bool $lock=false):int {return sc_commitments(sc_rows($p,$customer,$lock));}
function sc_eligible(?array $a,int $amount,int $committed):bool {
 return sa_credit($a)&&$amount>0&&$amount<=sc_available(shop_cart_price_cents($a['credit_limit']),$committed);
}
