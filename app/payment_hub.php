<?php
declare(strict_types=1);
// Internal service only. No HTTP endpoint. D2 must establish checkout ownership,
// current credit eligibility and a freshly recalculated server-side quote.
function ph_mode(array $config): string {
    $mode=$config['payment_mode']??'disabled';
    if ($mode==='harness' && in_array($config['environment']??'', ['dev','test'],true)) return 'harness';
    return 'disabled'; // Stripe is intentionally not implemented; fail closed.
}
function ph_validate_quote(array $quote): int {
    foreach (['ex','gst','total'] as $k) if (!isset($quote[$k]) || !is_int($quote[$k]) || $quote[$k]<0 || $quote[$k]>2147483647) throw new InvalidArgumentException('Invalid payment quote');
    if ($quote['total']<=0 || $quote['ex']+$quote['gst']!==$quote['total'] || intdiv($quote['ex']*15+50,100)!==$quote['gst']) throw new InvalidArgumentException('Invalid payment total');
    return $quote['total'];
}
function ph_harness_status(string $outcome): string {
    return match($outcome){'success'=>'simulated_authorised','failed'=>'declined','cancelled'=>'cancelled',default=>throw new InvalidArgumentException('Invalid outcome')};
}
function ph_create_harness(PDO $pdo,array $config,string $checkoutKey,string $quoteHash,array $serverQuote): array {
    if(ph_mode($config)!=='harness') throw new LogicException('Simulated payments unavailable');
    foreach([$checkoutKey,$quoteHash] as $v) if(!preg_match('/\A[a-f0-9]{64}\z/',$v)) throw new InvalidArgumentException('Invalid checkout reference');
    $amount=ph_validate_quote($serverQuote);
    $pdo->beginTransaction();
    try {
        $s=$pdo->prepare("INSERT INTO cgs_payment_requests(reference,checkout_key,quote_hash,amount_cents,method) VALUES(?,?,?,?,'harness') ON DUPLICATE KEY UPDATE id=id");
        $s->execute([bin2hex(random_bytes(16)),$checkoutKey,$quoteHash,$amount]);
        $s=$pdo->prepare('SELECT * FROM cgs_payment_requests WHERE checkout_key=? FOR UPDATE');$s->execute([$checkoutKey]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row || $row['method']!=='harness' || $row['quote_hash']!==$quoteHash || (int)$row['amount_cents']!==$amount) throw new LogicException('Checkout reference conflict');
        $s=$pdo->prepare("SELECT 1 FROM cgs_payment_events WHERE payment_id=? LIMIT 1");$s->execute([$row['id']]);
        if(!$s->fetchColumn()){$pdo->prepare("INSERT INTO cgs_payment_events(payment_id,status) VALUES(?,'pending')")->execute([$row['id']]);}
        $pdo->commit();return $row;
    }catch(Throwable $e){$pdo->rollBack();throw $e;}
}
function ph_resolve_harness(PDO $pdo,array $config,string $checkoutKey,string $reference,string $outcome): array {
    if(ph_mode($config)!=='harness') throw new LogicException('Simulated payments unavailable');
    $status=ph_harness_status($outcome);
    $pdo->beginTransaction();
    try {
        $s=$pdo->prepare("SELECT * FROM cgs_payment_requests WHERE checkout_key=? AND reference=? AND method='harness' FOR UPDATE");$s->execute([$checkoutKey,$reference]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new LogicException('Payment not found');
        if($row['status']==='pending'){
            $pdo->prepare('UPDATE cgs_payment_requests SET status=? WHERE id=?')->execute([$status,$row['id']]);
            $pdo->prepare('INSERT INTO cgs_payment_events(payment_id,status) VALUES(?,?)')->execute([$row['id'],$status]);$row['status']=$status;
        }elseif($row['status']!==$status)throw new LogicException('Payment already resolved');
        $pdo->commit();return $row;
    }catch(Throwable $e){$pdo->rollBack();throw $e;}
}
