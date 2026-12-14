<?php
declare(strict_types=1);
// DEV/TEST offer access only: never expose the private staff draft or accept payment here.
function asr_enabled(array $config):bool {return in_array($config['environment']??null,['dev','test'],true);}
function asr_token_valid(mixed $token):bool {return is_string($token)&&preg_match('/\A[a-f0-9]{64}\z/D',$token)===1;}
function asr_eligible(?array $a,int $customer,int $contact,int $account=0):bool {
 return $a!==null&&($a['status']??null)==='active'&&($a['customer_status']??null)==='active'&&!empty($a['email_verified_at'])&&$customer>0&&$contact>0&&(int)($a['customer_id']??0)===$customer&&(int)($a['contact_id']??0)===$contact&&($account===0||(int)($a['id']??0)===$account);
}
function asr_account(PDO $p,int $customer,int $contact):?array {
 $s=$p->prepare("SELECT a.id,a.email,a.status,a.email_verified_at,a.customer_id,a.contact_id,c.status AS customer_status FROM cgs_shop_accounts a JOIN cgs_customer_contacts t ON t.id=a.contact_id AND t.customer_id=a.customer_id AND t.active=1 JOIN cgs_customers c ON c.id=t.customer_id AND c.system_key IS NULL WHERE a.customer_id=? AND a.contact_id=? AND a.status='active' AND a.email_verified_at IS NOT NULL FOR UPDATE");
 $s->execute([$customer,$contact]);$a=$s->fetch(PDO::FETCH_ASSOC);return $a&&asr_eligible($a,$customer,$contact)?$a:null;
}
// Explicit allowlist: never persist unit_cost, margins, supplier data, credit limits, internal notes or full draft.
function asr_public_snapshot(array $row):array {
 $s=json_decode($row['order_snapshot'],true,512,JSON_THROW_ON_ERROR);$lines=[];$freight=0;
 foreach($s['commercial_order']['lines'] as $l){
  $net=ql_line_net($l);
  if($l['kind']==='service'&&$l['reference']==='FREIGHT'){$freight+=$net;continue;}
  $st=$s['direct_delivery']['review_stock'][$l['catalogue_id']]??[];
  $lines[]=['description'=>(string)$l['description'],'reference'=>(string)$l['reference'],'quantity'=>(int)$l['quantity'],'unit_cents'=>ql_cents($l['unit_price']),'net_cents'=>$net,'ready'=>(int)($st['ready']??0),'shortage'=>(int)($st['shortage']??0)];
 }
 $c=$s['confirmed_customer'];return ['customer'=>(string)$c['customer']['name'],'contact'=>(string)($c['contact']['name']??''),'billing'=>qd_address($c['billing']??null),'delivery'=>qd_address($c['delivery']??null),'arrangement'=>direct_delivery_label($s['direct_delivery']['key']),'customer_po'=>(string)($row['customer_po']??''),'required_date'=>$row['required_date']??null,'lines'=>$lines,'freight_cents'=>$freight,'net_cents'=>(int)$row['net_cents'],'gst_cents'=>(int)$row['gst_cents'],'total_cents'=>(int)$row['total_cents']];
}
// Validity is configured per environment, with an explicit per-issue override.
function asr_offer_hours(mixed $raw):int {
 if((!is_int($raw)&&!is_string($raw))||!preg_match('/\A[1-9][0-9]{0,2}\z/D',(string)$raw)||(int)$raw>720)throw new InvalidArgumentException('Offer validity must be 1 to 720 whole hours.');
 return (int)$raw;
}
function asr_default_hours(array $config):int {return asr_offer_hours($config['assisted_offer_hours']??48);}
function asr_expiry_label(string $utc):string {
 $d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$utc,new DateTimeZone('UTC'));
 if(!$d||$d->format('Y-m-d H:i:s')!==$utc)throw new RuntimeException('Invalid offer expiry.');
 return $d->setTimezone(new DateTimeZone('Pacific/Auckland'))->format('d/m/Y g:i a T');
}
// Use the agreed SKU quantities, not a fresh catalogue price or changed freight.
// A draft may be all backorder; store its zero-reservation rows too.
function asr_offer_plan(array $d):array {
 $s=json_decode($d['review']['row']['order_snapshot'],true,512,JSON_THROW_ON_ERROR);
 $stock=$s['direct_delivery']['review_stock']??[];$plan=[];
 foreach($s['commercial_order']['lines']??[] as $line){
  if(($line['kind']??null)==='service'&&($line['reference']??null)==='FREIGHT')continue;
  if(($line['kind']??null)!=='sku')throw new InvalidArgumentException('Only reviewed SKU lines can be reserved.');
  $id=iv_integer($line['catalogue_id']??null,1);$qty=iv_integer($line['quantity']??null,1);
  if(isset($plan[$id])||!isset($stock[$id])||!isset($d['items'][$id]))throw new InvalidArgumentException('Review the SKU quantities before issuing.');
  $st=$stock[$id];$ready=iv_integer($st['ready']??null);$shortage=iv_integer($st['shortage']??null);
  if(iv_integer($d['items'][$id],1)!==$qty||iv_integer($st['ordered']??null,1)!==$qty||$ready+$shortage!==$qty)throw new InvalidArgumentException('Stock review no longer matches the agreed quantities.');
  $plan[$id]=['ordered'=>$qty,'ready'=>$ready,'shortage'=>$shortage];
 }
 if(!$plan||count($plan)!==count($stock)||count($plan)!==count($d['items']))throw new InvalidArgumentException('Complete the stock review before issuing.');
 ksort($plan,SORT_NUMERIC);return $plan;
}
// Caller holds the owned draft row for the full transaction. Lock SKU rows in
// numeric order using the same protocol as direct/online allocation and dispatch.
// Validate everything before replacing any existing access or reservation rows.
function asr_issue(PDO $p,array $d,int $revision,int $hours=48):array {
 if(!$p->inTransaction())throw new LogicException('A locked draft transaction is required.');
 $hours=asr_offer_hours($hours);
 if(empty($d['assisted'])||empty($d['review']['row']))throw new InvalidArgumentException('Prepare and review the sale first.');
 $key=direct_draft_key($d['token']);$cid=(int)$d['customer'];$tid=(int)$d['assisted']['contact_id'];
 $a=asr_account($p,$cid,$tid);
 if(!$a)throw new InvalidArgumentException('This contact has no authorised verified online account. Ask your CGS administrator to arrange access. Do not create an unrelated retail account.');
 $plan=asr_offer_plan($d);
 foreach($plan as $id=>$line){
  // Same variant and stock-level locks as other writers; parent status checked too.
  $v=sq_one($p,"SELECT v.id,v.active FROM cgs_variants v JOIN cgs_products p ON p.id=v.product_id WHERE v.id=? AND v.active=1 AND p.status='active' FOR UPDATE",[$id]);
  if(!$v)throw new InvalidArgumentException('A reviewed SKU is no longer active. Edit and review the sale.');
  $level=sq_one($p,'SELECT * FROM cgs_stock_levels WHERE variant_id=? FOR UPDATE',[$id]);
  $rows=ia_rows($p,$id,true);
  $other=ia_total(array_filter($rows,fn($r)=>($r['offer_key']??null)!==$key));
  // Preserve the exact agreed backorder even if more stock has since arrived.
  if($line['ready']>ia_online_target($line['ordered'],true,$level,$other))throw new InvalidArgumentException('Available stock has decreased for a reviewed SKU. Edit and review stock before issuing. Any previous offer remains unchanged.');
 }
 // Generate a single UTC expiry for the token and all reservation lines.
 $expiry=sq_one($p,'SELECT DATE_ADD(UTC_TIMESTAMP(), INTERVAL '.$hours.' HOUR) AS expires_at',[])['expires_at']??null;
 if(!is_string($expiry))throw new RuntimeException('Unable to establish offer expiry.');
 $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);$snapshot=json_encode(asr_public_snapshot($d['review']['row']),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 asr_revoke($p,$key); // Cascades previous reservation rows; rolled back on any failure.
 $p->prepare('INSERT INTO cgs_assisted_sale_review_access (draft_key,draft_revision,token_hash,account_id,customer_id,contact_id,public_snapshot,expires_at) VALUES (?,?,?,?,?,?,?,?)')->execute([$key,$revision,$hash,$a['id'],$cid,$tid,$snapshot,$expiry]);
 $insert=$p->prepare('INSERT INTO cgs_assisted_offer_reservations(draft_key,variant_id,ordered_quantity,quantity,expires_at) VALUES (?,?,?,?,?)');
 foreach($plan as $id=>$line)$insert->execute([$key,$id,$line['ordered'],$line['ready'],$expiry]);
 return ['token'=>$token,'email'=>$a['email'],'draft'=>$key,'expires_at'=>$expiry,'reserved'=>array_sum(array_column($plan,'ready'))];
}
function asr_revoke(PDO $p,string $key):void {
 if(!$p->inTransaction())throw new LogicException('Offer withdrawal requires a locked draft transaction.');
 $p->prepare('DELETE FROM cgs_assisted_sale_review_access WHERE draft_key=?')->execute([direct_draft_key($key)]);
}
// Preview links from D3C.5.2/5.3a have no reservation rows and are not issued offers.
function asr_status(PDO $p,string $key,int $revision):?array {
 return sq_one($p,"SELECT a.expires_at,(a.expires_at>UTC_TIMESTAMP()) AS active, (SELECT SUM(r.quantity) FROM cgs_assisted_offer_reservations r WHERE r.draft_key=a.draft_key) AS reserved FROM cgs_assisted_sale_review_access a WHERE a.draft_key=? AND a.draft_revision=? AND EXISTS (SELECT 1 FROM cgs_assisted_offer_reservations r WHERE r.draft_key=a.draft_key AND r.expires_at=a.expires_at)",[$key,$revision]);
}
// Use the current login, exact account/customer/contact and current draft revision for every read.
function asr_read(PDO $p,?array $account,mixed $hash):?array {
 if(!$account||!asr_token_valid($hash)||!asr_eligible($account,(int)($account['customer_id']??0),(int)($account['contact_id']??0),(int)($account['id']??0)))return null;
 $s=$p->prepare("SELECT a.public_snapshot,a.expires_at FROM cgs_assisted_sale_review_access a JOIN cgs_direct_sale_drafts d ON d.draft_key=a.draft_key AND d.revision=a.draft_revision AND d.customer_id=a.customer_id JOIN cgs_shop_accounts sa ON sa.id=a.account_id AND sa.customer_id=a.customer_id AND sa.contact_id=a.contact_id AND sa.status='active' AND sa.email_verified_at IS NOT NULL JOIN cgs_customer_contacts t ON t.id=a.contact_id AND t.customer_id=a.customer_id AND t.active=1 JOIN cgs_customers c ON c.id=a.customer_id AND c.status='active' AND c.system_key IS NULL WHERE a.token_hash=? AND a.expires_at>UTC_TIMESTAMP() AND EXISTS (SELECT 1 FROM cgs_assisted_offer_reservations r WHERE r.draft_key=a.draft_key AND r.expires_at=a.expires_at) AND a.account_id=? AND a.customer_id=? AND a.contact_id=? AND sa.auth_version=?");
 $s->execute([$hash,(int)$account['id'],(int)$account['customer_id'],(int)$account['contact_id'],(int)($account['auth_version']??0)]);$r=$s->fetch(PDO::FETCH_ASSOC);
 return $r?['snapshot'=>json_decode($r['public_snapshot'],true,512,JSON_THROW_ON_ERROR),'expires_at'=>$r['expires_at']]:null;
}
function asr_money(int $cents):string{return '$'.number_format($cents/100,2);}
function asr_staff_render(array $d,?array $status):void {
 $link=$_SESSION['assisted_review_flash']??null;$active=!empty($status['active']);$hours=asr_default_hours($GLOBALS['config']??[]);
 echo '<section class="panel"><h3>Secure assisted offer — DEV/TEST</h3><p>Only the nominated contact’s verified, linked shop login can open the offer. Issuing reserves the agreed available stock until expiry. Agreed backorders remain outstanding. No email is sent automatically and payment is disabled.</p>';
 if($status){echo '<p><strong>'.($active?'Active offer':'Expired offer — no stock held').'</strong> · '.e(asr_expiry_label($status['expires_at'])).' · '.($active?(int)$status['reserved']:0).' units held.</p>';}
 else echo '<p><strong>'.(($d['assisted']['status']??'')==='withdrawn'?'Withdrawn — stock released.':'Not issued — no stock held.').'</strong> Review stock and delivery before issuing.</p>';
 if($active&&is_array($link)&&($link['draft']??null)===$d['token']&&($link['expires_at']??null)===$status['expires_at']&&asr_token_valid($link['token']??null)){
  unset($_SESSION['assisted_review_flash']);$url=$GLOBALS['config']['base_url'].'/shop/assisted.php?open=1#'.$link['token'];
  echo '<p>Authorised login: <strong>'.e($link['email']).'</strong></p><p><a class="cu-button" href="'.e($url).'" target="_blank" rel="noopener noreferrer">Open / copy customer offer link</a> (copy link address to send separately). Offer expires '.e(asr_expiry_label($link['expires_at'])).'.</p>';
 }
 echo '<p>Replacing an offer invalidates its earlier link and atomically renews the agreed reservation. Editing or discarding withdraws the existing offer and releases stock.</p><div class="direct-prepared-actions"><form method="post" action="'.e(direct_link()).'">';direct_fields($d,'assisted_review_link');echo '<label>Offer validity (hours)<input type="number" name="offer_hours" min="1" max="720" step="1" value="'.e($hours).'" required></label><button>'.($active?'Replace offer / renew link':'Issue offer &amp; create link').'</button></form>';
 if($status){echo '<form method="post" action="'.e(direct_link()).'">';direct_fields($d,'assisted_review_revoke');echo '<button class="secondary">Withdraw offer / release stock</button></form>';}
 echo '</div></section>';
}
