<?php
declare(strict_types=1);
require_once __DIR__.'/customer_details.php';

function direct_address_specs():array{return ['recipient'=>['Recipient / organisation',200],'line1'=>['Street address / PO Box',200],'line2'=>['Address line 2',200],'suburb'=>['Suburb',100],'city'=>['Town / city',100],'region'=>['Region',100],'postcode'=>['NZ postcode',4]];}
function direct_new_address(array $in,string $kind,bool $cash):array{
 $a=[];$prefix=($cash?'cash_':'address_').$kind.'_';
 foreach(direct_address_specs() as $key=>[$label,$max]){
  try{$a[$key]=cu_text($in,$prefix.$key,$max,in_array($key,['line1','city'],true));}
  catch(InvalidArgumentException $ex){throw new InvalidArgumentException('Check the '.$kind.' address: '.$label.' ('.(in_array($key,['line1','city'],true)?'required, ':'').'maximum '.$max.' characters).');}
 }
 if($kind==='delivery')$a['delivery_instructions']=cu_text($in,$prefix.'instructions',500);
 if($a['postcode']!==''&&!preg_match('/^[0-9]{4}$/D',$a['postcode']))throw new InvalidArgumentException('The '.$kind.' postcode must contain four digits or be blank.');
 return $a;
}
function direct_address_choice(array $in,string $kind,bool $cash):string{
 $key=$kind.'_address_id';$v=$in[$key]??($cash?($kind==='billing'?'none':'new'):'0');
 if(!is_string($v))throw new InvalidArgumentException('Invalid '.$kind.' address selection.');
 if($v==='new'||($kind==='billing'&&($v==='same'||($cash&&$v==='none'))))return $v;
 if($cash)throw new InvalidArgumentException('Cash Sale addresses must be entered for this sale only.');
 return (string)cu_int($v,true);
}
function direct_address_resolve(PDO $p,int $cid,array $in,string $kind,bool $cash):array{
 $choice=direct_address_choice($in,$kind,$cash);
 $a=$choice==='new'?direct_new_address($in,$kind,$cash):($choice==='0'?null:sq_pick($p,$cid,cu_int($choice),$kind));
 if(trim((string)($a['line1']??''))===''||trim((string)($a['city']??''))==='')throw new InvalidArgumentException('Select or enter a complete '.$kind.' address (street and town / city).');
 return $a;
}
function direct_addresses(PDO $p,array $c,array $in,string $mode):array{
 $cid=(int)$c['id'];$cash=sq_is_cash($c);
 if($cash){[$contact]=sq_cash_details(array_intersect_key($in,array_flip(['cash_name','cash_email','cash_phone'])));}
 else $contact=sq_pick($p,$cid,cu_int($in['contact_id']??'0',true),'contact');
 $del=$mode==='delivery'?direct_address_resolve($p,$cid,$in,'delivery',$cash):null;
 $billingChoice=direct_address_choice($in,'billing',$cash);$same=$billingChoice==='same';
 if($same&&$del===null)throw new InvalidArgumentException('For collection, select or enter a billing address.');
 $bill=$billingChoice==='none'?null:($same?$del:direct_address_resolve($p,$cid,$in,'billing',$cash));
 // Strictly validate any submitted save flags. Cash Sale never updates customer master data.
 foreach(['save_billing','save_delivery','save_same_billing'] as $key)if(cd_flag($in,$key)&&$cash)throw new InvalidArgumentException('Cash Sale addresses cannot be saved to the shared customer.');
 return [$contact,$bill,$del];
}
// Save only after final sale confirmation, under the existing customer lock and transaction.
// No default flags are changed and no existing address text is overwritten.
function direct_address_save_plan(array $in,string $mode):array{
 $same=($in['billing_address_id']??'')==='same';$delivery=$mode==='delivery';$newDelivery=$delivery&&($in['delivery_address_id']??'')==='new';
 $plan=[];
 if($newDelivery&&cd_flag($in,'save_delivery'))$plan[]=['kind'=>'delivery','billing'=>$same?1:0,'delivery'=>1];
 if(!$same&&($in['billing_address_id']??'')==='new'&&cd_flag($in,'save_billing'))$plan[]=['kind'=>'billing','billing'=>1,'delivery'=>0];
 if($same&&$delivery&&!$newDelivery&&cd_flag($in,'save_same_billing'))$plan[]=['kind'=>'enable_billing','id'=>cu_int($in['delivery_address_id']??null)];
 return $plan;
}
function direct_save_addresses(PDO $p,array $row,array $in,int $actor):void{
 if(!$p->inTransaction())throw new LogicException('Address persistence requires the order transaction.');
 $c=json_decode($row['order_snapshot'],true,512,JSON_THROW_ON_ERROR)['confirmed_customer']['customer'];
 if(sq_is_cash($c))return;
 $cid=(int)$row['customer_id'];
 foreach(direct_address_save_plan($in,$row['fulfilment']) as $entry){
  if($entry['kind']==='enable_billing'){
   $a=sq_pick($p,$cid,$entry['id'],'delivery');if(!empty($a['billing']))continue;
   $p->prepare('UPDATE cgs_customer_addresses SET billing=1,row_version=row_version+1 WHERE customer_id=? AND id=? AND active=1 AND delivery=1')->execute([$cid,$entry['id']]);
   $id=$entry['id'];
  }else{
   $a=direct_new_address($in,$entry['kind'],false);
   $v=cd_validate('address',$a+['label'=>$entry['billing']&&$entry['delivery']?'Direct sale billing / delivery':'Direct sale '.$entry['kind'],'active'=>1,'billing'=>$entry['billing'],'delivery'=>$entry['delivery']]);
   // Reuse an identical active address with the required purposes, rather than duplicate it.
   $fields=array_keys(direct_address_specs());if($entry['delivery'])$fields[]='delivery_instructions';$where=implode(' AND ',array_map(fn($k)=>"$k <=> ?",$fields));
   $existing=sq_one($p,"SELECT id FROM cgs_customer_addresses WHERE customer_id=? AND active=1 AND billing>=? AND delivery>=? AND $where ORDER BY id LIMIT 1 FOR UPDATE",[$cid,$entry['billing'],$entry['delivery'],...array_map(fn($k)=>$v[$k],$fields)]);
   if($existing)continue;
   $keys=array_keys($v);$p->prepare('INSERT INTO cgs_customer_addresses(customer_id,'.implode(',',$keys).') VALUES ('.implode(',',array_fill(0,count($keys)+1,'?')).')')->execute([$cid,...array_values($v)]);$id=(int)$p->lastInsertId();
  }
  audit($actor,'customer_address_saved',cu_code($cid).':'.$id);
 }
}
function direct_address_default(array $addresses,string $kind,bool $cash,string $mode):string{
 if($cash)return $kind==='billing'?'none':'new';
 $available=array_values(array_filter($addresses,fn($a)=>!empty($a[$kind])));
 $id=sq_preferred_selection($available,'default_'.$kind,null);
 if($id)return (string)$id;
 return $kind==='billing'&&$mode==='delivery'?'same':'new';
}
function direct_address_form(array $old,array $addresses,array $contacts,bool $cash):void{
 $mode=$old['fulfilment']??'delivery';$submitted=isset($old['address_form']);$previous=$old;
 foreach(['delivery','billing'] as $kind){$k=$kind.'_address_id';if(!isset($old[$k])||$old[$k]==='0')$old[$k]=direct_address_default($addresses,$kind,$cash,$mode);}
 // Existing cash drafts already have two sets of manual fields; do not silently replace billing.
 if($cash&&!$submitted&&!empty($old['cash_billing_line1']))$old['billing_address_id']='new';
 if($mode==='collection'&&$old['billing_address_id']==='same')$old['billing_address_id']=direct_address_default($addresses,'billing',$cash,'collection');
 ?> <h3 class="direct-subheading">Customer and address details</h3><div data-direct-addresses><input type="hidden" name="address_form" value="1">
 <?php if($cash):?><p class="cu-muted">Cash Sale details apply only to this transaction.</p><div class="cu-grid"><?php foreach(['name'=>'Purchaser name *','email'=>'Email','phone'=>'Phone'] as $k=>$label):?><label><?=e($label)?><input name="cash_<?=$k?>" maxlength="<?=($k==='email'?254:($k==='phone'?80:200))?>" value="<?=e($old['cash_'.$k]??'')?>" <?=$k==='email'?'type="email"':''?>></label><?php endforeach;?></div>
 <?php else:?><label>Contact *<select name="contact_id"><option value="0">Choose contact</option><?php foreach($contacts as $v):?><option value="<?=e($v['id'])?>" <?=($old['contact_id']??'')==(string)$v['id']?'selected':''?>><?=e($v['name'])?></option><?php endforeach;?></select></label><?php endif;?>
 <div class="cu-grid direct-address-selects"><?php foreach(['delivery','billing'] as $kind):$k=$kind.'_address_id';$available=$cash?[]:array_values(array_filter($addresses,fn($v)=>!empty($v[$kind])));?>
 <label data-direct-select="<?=$kind?>"><?=e(ucfirst($kind))?> address <?=$cash&&$kind==='billing'?'(optional)':'*'?><select name="<?=$k?>" data-address-choice="<?=$kind?>" data-collection-default="<?=e(direct_address_default($addresses,$kind,$cash,'collection'))?>">
 <?php if(!in_array($old[$k],['new','same','none'],true)&&!in_array($old[$k],array_map(fn($a)=>(string)$a['id'],$available),true)):?><option value="0" selected>Previously selected address unavailable — choose another</option><?php endif;?>
 <?php foreach($available as $v):?><option value="<?=e($v['id'])?>" data-billing="<?=!empty($v['billing'])?'1':'0'?>" <?=$old[$k]===(string)$v['id']?'selected':''?>><?=e($v['label'].' — '.qd_address($v).(!empty($v['default_'.$kind])?' (default)':''))?></option><?php endforeach;?>
 <?php if($cash&&$kind==='billing'):?><option value="none" <?=$old[$k]==='none'?'selected':''?>>No billing address required</option><?php endif;?><?php if($kind==='billing'):?><option value="same" <?=$old[$k]==='same'?'selected':''?>>Use delivery address as billing address</option><?php endif;?>
 <option value="new" <?=$old[$k]==='new'?'selected':''?>><?=($available?'Enter a different address':'Enter a new address')?></option></select></label><?php endforeach;?></div>
 <?php foreach(['delivery','billing'] as $kind):$prefix=($cash?'cash_':'address_').$kind.'_';?>
 <fieldset class="direct-address-entry" data-address-entry="<?=$kind?>"><legend><?=e(ucfirst($kind))?> address details</legend><div class="cu-grid"><?php foreach(direct_address_specs() as $key=>[$label,$max]):$required=in_array($key,['line1','city'],true);?><label><?=e($label)?><?=$required?' *':''?><input name="<?=e($prefix.$key)?>" maxlength="<?=$max?>" value="<?=e($old[$prefix.$key]??'')?>" <?=$required?'data-address-required':''?> <?=$key==='postcode'?'inputmode="numeric" pattern="[0-9]{4}"':''?>></label><?php endforeach;?></div><?php if($kind==='delivery'):?><label>Delivery instructions (optional)<input name="<?=e($prefix.'instructions')?>" maxlength="500" value="<?=e($old[$prefix.'instructions']??'')?>"></label><?php endif;?>
 <?php if(!$cash):?><label class="sq-cancel-check"><input type="checkbox" name="save_<?=$kind?>" value="1" <?=(!$submitted||($previous[$kind.'_address_id']??'')!=='new'||($old['save_'.$kind]??'')==='1')?'checked':''?>> <span>Save this new address to the customer record when the sale is confirmed</span></label><?php endif;?></fieldset><?php endforeach;?>
 <div data-address-same><p class="cu-muted">The selected or newly entered delivery address will also be used for billing.</p><?php if(!$cash):?><label data-save-same class="sq-cancel-check"><input type="checkbox" name="save_same_billing" value="1" <?=($old['save_same_billing']??'')==='1'?'checked':''?>> <span>Also enable this stored delivery address for billing on the customer record</span></label><p data-save-new-same class="cu-muted">If you choose to save the new delivery address, it will be enabled for both billing and delivery.</p><?php endif;?></div>
 <noscript><p class="cu-muted">Address fields are shown because JavaScript is disabled. Complete only the fields for your chosen address selections.</p></noscript></div><?php
}
