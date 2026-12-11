<?php
declare(strict_types=1);
// Delivery charges are stored in NZD cents excluding GST. No live courier quotes.
function sds_cents(mixed $v):?int {
 if(!is_string($v)&&!is_int($v))throw new InvalidArgumentException('Enter a valid amount.');
 $v=trim((string)$v); if($v==='')return null;
 if(!preg_match('/^\d{1,6}(?:\.\d{1,2})?$/D',$v))throw new InvalidArgumentException('Use a non-negative amount with up to two decimal places.');
 $a=explode('.',$v);return (int)$a[0]*100+(int)str_pad($a[1]??'',2,'0');
}
function sds_rates(string $raw):array {
 if(strlen($raw)>12000)throw new InvalidArgumentException('Too many postcode rules.');
 $out=[];foreach(preg_split('/\R/',$raw) as $line){$line=trim($line);if($line==='')continue;
 if(!preg_match('/^(\d{1,4})\s*=\s*(\d{1,6}(?:\.\d{1,2})?)$/D',$line,$m))throw new InvalidArgumentException('Use postcode prefix = amount, one rule per line.');
 $key='p'.$m[1];if(isset($out[$key]))throw new InvalidArgumentException('Duplicate postcode prefix: '.$m[1]);$out[$key]=sds_cents($m[2]);}
 uksort($out,fn($a,$b)=>strlen($b)<=>strlen($a) ?: strcmp($a,$b));return $out;
}
function sds_config(array $input):array {
 $flat=sds_cents($input['flat']??'');$free=sds_cents($input['free']??'');$raw=$input['rates']??'';
 if(!is_string($raw))throw new InvalidArgumentException('Invalid postcode rules.');$rates=sds_rates($raw);
 if(isset($input['courier'])&&$flat===null&&!$rates)throw new InvalidArgumentException('Configure a nationwide charge or at least one postcode rule before enabling courier delivery.');
 if($free===0)throw new InvalidArgumentException('Free delivery threshold must be positive, or blank to disable.');
 return ['courier_enabled'=>(int)isset($input['courier']),'collection_enabled'=>(int)isset($input['collection']),'split_enabled'=>(int)isset($input['split']),'flat_ex_cents'=>$flat,'free_ex_cents'=>$free,'postcode_rates'=>trim($raw)];
}
function sds_get(PDO $p):array {
 $r=$p->query('SELECT * FROM cgs_shop_delivery_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC);if(!$r)throw new RuntimeException('Delivery configuration missing.');return $r;
}
// Null means not offered; zero is a genuine free charge. Threshold is per shipment.
function sds_courier_charge(array $settings,string $postcode,int $goodsEx):?int {
 if(empty($settings['courier_enabled'])||!preg_match('/^\d{4}$/D',$postcode)||$goodsEx<0)return null;
 $rate=$settings['flat_ex_cents']===null?null:(int)$settings['flat_ex_cents'];
 foreach(sds_rates($settings['postcode_rates']) as $prefix=>$cents){if(str_starts_with($postcode,substr($prefix,1))){$rate=$cents;break;}}
 if($rate===null)return null;
 if($settings['free_ex_cents']!==null&&$goodsEx>=(int)$settings['free_ex_cents'])return 0;return $rate;
}
function sds_amount(mixed $c):string {return $c===null?'':number_format((int)$c/100,2,'.','');}
function sds_post(array $u):never {
 if(!allowed($u,['system_admin'])){http_response_code(403);exit('Access denied.');}
 $p=db();try{$v=sds_config($_POST);$version=filter_var($_POST['row_version']??null,FILTER_VALIDATE_INT);if(!$version)throw new InvalidArgumentException('Reload settings.');
 $p->beginTransaction();$s=$p->prepare('UPDATE cgs_shop_delivery_settings SET courier_enabled=?,collection_enabled=?,split_enabled=?,flat_ex_cents=?,free_ex_cents=?,postcode_rates=?,row_version=row_version+1 WHERE id=1 AND row_version=?');$s->execute([...array_values($v),$version]);if($s->rowCount()!==1)throw new InvalidArgumentException('Settings changed. Reload and review.');audit((int)$u['id'],'shop_delivery_settings','Updated online delivery configuration');$p->commit();$_SESSION['sds_notice']='Delivery settings saved.';
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!($ex instanceof InvalidArgumentException))error_log((string)$ex);$_SESSION['sds_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to save delivery settings.';}
 header('Location: '.url('settings').'#shop-delivery-settings',true,303);exit;
}
function sds_render(array $u):void {
 if(!allowed($u,['system_admin']))return;
 try{$r=sds_get(db());}catch(Throwable $ex){error_log((string)$ex);echo '<details class="panel settings-panel" open><summary>Online delivery settings</summary><p>Delivery settings unavailable. Check migration 049.</p></details>';return;}
 ?><details class="panel settings-panel" id="shop-delivery-settings" <?=isset($_SESSION['sds_notice'])||isset($_SESSION['sds_error'])?'open':''?>> <summary>Online delivery settings</summary><p>Configure NZ delivery charges for the public shop. Prices below exclude GST (15% added at checkout). These settings do not alter existing orders. Public checkout uses these settings to calculate delivery charges.</p>
 <?php foreach(['notice','error'] as $k){if(isset($_SESSION['sds_'.$k])){echo '<p class="'.$k.'">'.e($_SESSION['sds_'.$k]).'</p>';unset($_SESSION['sds_'.$k]);}}?>
 <form method="post" action="<?=e(url('settings'))?>"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="row_version" value="<?=e($r['row_version'])?>"><label class="settings-check"><input type="checkbox" name="courier" <?=$r['courier_enabled']?'checked':''?>> Offer courier delivery</label>
 <label>Nationwide fallback charge (NZD ex GST)<input type="number" min="0" max="999999.99" step="0.01" name="flat" placeholder="0.00" value="<?=e(sds_amount($r['flat_ex_cents']))?>"></label><p>Leave blank to offer courier only to configured postcodes. Enter 0 explicitly for free delivery.</p>
 <label>Regional postcode overrides (NZD ex GST)<textarea name="rates" rows="5" maxlength="12000" placeholder="Example: 58 = 12.00"><?=e($r['postcode_rates'])?></textarea></label><p>One postcode prefix = charge per line. Use 1–4 digits, including leading zeros. The longest matching prefix wins. Example only: 58 = 12.00 and 5810 = 9.00. Unmatched postcodes use the fallback charge, if set.</p>
 <label>Free courier threshold per shipment (goods value ex GST)<input type="number" min="0.01" max="999999.99" step="0.01" name="free" placeholder="Not configured" value="<?=e(sds_amount($r['free_ex_cents']))?>"></label><p>Blank disables the threshold. Each shipment must qualify separately.</p>
 <label class="settings-check"><input type="checkbox" name="collection" <?=$r['collection_enabled']?'checked':''?>> Offer free customer collection</label>
 <label class="settings-check"><input type="checkbox" name="split" <?=$r['split_enabled']?'checked':''?>> Offer split dispatch for mixed available and backordered goods</label><p>Default: wait until the entire order is ready. Split dispatch is optional and priced as two shipments.</p><button name="action" value="sds_save">Save delivery settings</button></form></details><?php
}
