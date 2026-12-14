<?php
declare(strict_types=1);
// Offer rows are separate from confirmed order allocations; zero-quantity rows
// identify issued all-backorder offers. UTC expiry is evaluated at every read.
function ia_offer_rows(PDO $p,int $sku,bool $lock=false):array {
 if($lock&&!$p->inTransaction())throw new LogicException('Offer stock lock requires a transaction.');
 $s=$p->prepare('SELECT draft_key,quantity FROM cgs_assisted_offer_reservations WHERE variant_id=? AND expires_at>UTC_TIMESTAMP() AND quantity>0 ORDER BY draft_key'.($lock?' FOR UPDATE':''));
 $s->execute([$sku]);return $s->fetchAll(PDO::FETCH_ASSOC);
}
function ia_offer_total(PDO $p,int $sku,bool $lock=false):int {
 return array_sum(array_map(fn($r)=>(int)$r['quantity'],ia_offer_rows($p,$sku,$lock)));
}
// For supply planning only: reduce effective physical stock by offer holds,
// not by confirmed allocations, which are already represented in order demand.
function ia_planning_stock(PDO $p,int $sku,?array $level):?array {
 if($level&&($level['supply_mode']??null)==='warehouse')$level['on_hand']=max(0,(int)$level['on_hand']-ia_offer_total($p,$sku));
 return $level;
}
