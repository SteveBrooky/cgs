<?php
declare(strict_types=1);
function co_address_equal(array $a,array $b):bool {
 foreach(['recipient','line1','line2','suburb','city','region','postcode'] as $k){$x=trim((string)($a[$k]??''));$y=trim((string)($b[$k]??''));if(strcasecmp($x,$y)!==0)return false;}return true;
}
function co_save_addresses(PDO $p,array $in,array &$session,array $account):array {
 $p->beginTransaction();
 try {
  $a=sa_current($p,$session,true);if(!sp_allowed($a)||co_identity($a)!==co_identity($account))throw new InvalidArgumentException('Sign in again before confirming addresses.');
  $cid=(int)$a['customer_id'];$q=$p->prepare('SELECT id FROM cgs_customers WHERE id=? AND system_key IS NULL FOR UPDATE');$q->execute([$cid]);if(!$q->fetchColumn())throw new InvalidArgumentException('Customer not available.');
  $rows=sad_rows($p,$cid);$addresses=co_addresses($in,$rows);$same=($in['same_billing']??'0')==='1';
  foreach(['delivery','billing'] as $kind){
   $source=$same&&$kind==='billing'?'delivery':$kind;
   $new=($in[$source.'_choice']??'new')==='new';$first=!array_filter($rows,fn($r)=>!empty($r[$kind]));
   $save=($in[$source.'_save']??'0')==='1';$default=($in[$source.'_default']??'0')==='1';
   if($new&&!$first&&!$save&&!$default)continue;
   $v=$addresses[$kind];$match=null;foreach($rows as $r)if(co_address_equal($r,$v)){if($match===null)$match=$r;if((string)$r['id']===($in[$source.'_choice']??'new')){$match=$r;break;}}
   $hasDefault=(bool)array_filter($rows,fn($r)=>!empty($r['default_'.$kind]));$makeDefault=!$hasDefault||($default&&$source===$kind);
   if(!$match){if(count($rows)>=50)throw new InvalidArgumentException('You can save up to 50 addresses. Remove an unused address in My Account.');
    $p->prepare('INSERT INTO cgs_customer_addresses(customer_id,label,recipient,line1,line2,suburb,city,region,postcode,billing,delivery,delivery_instructions) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$cid,ucfirst($kind).' — '.implode('',array_slice(preg_split('//u',$v['line1'],-1,PREG_SPLIT_NO_EMPTY),0,70)),$v['recipient'],$v['line1'],$v['line2']?:null,$v['suburb']?:null,$v['city'],$v['region']?:null,$v['postcode'],(int)($kind==='billing'),(int)($kind==='delivery'),$kind==='delivery'?($addresses['instructions']?:null):null]);$id=(int)$p->lastInsertId();
   }else{$id=(int)$match['id'];if(empty($match[$kind]))$p->prepare("UPDATE cgs_customer_addresses SET $kind=1,row_version=row_version+1 WHERE id=? AND customer_id=?")->execute([$id,$cid]);}
   if($makeDefault&&empty($match['default_'.$kind])){$flag='default_'.$kind;$p->prepare("UPDATE cgs_customer_addresses SET $flag=0,row_version=row_version+1 WHERE customer_id=? AND $flag=1 AND id<>?")->execute([$cid,$id]);$p->prepare("UPDATE cgs_customer_addresses SET $flag=1,row_version=row_version+1 WHERE id=? AND customer_id=?")->execute([$id,$cid]);}
   $rows=sad_rows($p,$cid);
  }
  $p->prepare("INSERT INTO audit_events(user_id,event_type,details) VALUES (NULL,'checkout_addresses_confirmed',?)")->execute(['Customer '.$cid.'; online account '.$a['id']]);
  $p->commit();return $addresses;
 }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
