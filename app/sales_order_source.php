<?php
declare(strict_types=1);
// Source is persisted on the order. The fallback is for pre-migration snapshots/tests only.
function so_source(array $row):string {
 $source=$row['sales_source']??'quotation';
 if(!in_array($source,['quotation','online','direct'],true))throw new InvalidArgumentException('Unknown sales order source.');
 return $source;
}
function so_source_label(array $row):string {
 return match(so_source($row)){'quotation'=>'Quotation','online'=>'Online','direct'=>'Direct sale'};
}
// Keep historic quotation archives unchanged. New orders use order_terms in a commercial_order snapshot.
function so_order_terms(array $commercial):array {
 $terms=$commercial['order_terms']??$commercial['quotation']??null;
 if(!is_array($terms))throw new InvalidArgumentException('Commercial order terms missing.');
 return $terms;
}
function so_original_commercial(array $snapshot):array {
 $original=$snapshot['commercial_order']??$snapshot['accepted_offer']??[];
 if(!is_array($original))throw new InvalidArgumentException('Original commercial order missing.');
 return $original;
}
function so_current_commercial(array $snapshot):array {
 $current=$snapshot['current_order']??so_original_commercial($snapshot);
 if(!is_array($current))throw new InvalidArgumentException('Current commercial order missing.');
 return $current;
}
