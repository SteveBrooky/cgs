<?php
require_once __DIR__.'/display_date.php';
function pr_link(): string {return url('price_review');}
function pr_margin(float $price,float $cost): ?float {return $price>0?100*(1-$cost/$price):null;}
function pr_suggest(float $price,float $old,float $new): ?string {
 if($price<=0||$old<=0)return null;
 $n=ceil(($price*$new/$old)*100-1e-7)/100;
 return $n>=0&&$n<=9999999999.99?number_format($n,2,'.',''):null;
}
function pr_money($s,bool $nullable=false): ?string {
 if(!is_string($s))throw new InvalidArgumentException('Invalid price.');
 $s=trim($s);if($nullable&&$s==='')return null;
 if(!preg_match('/^(?:\d{1,10}(?:\.\d{0,2})?|\.\d{1,2})$/D',$s))throw new InvalidArgumentException('Enter non-negative prices with at most two decimal places.');
 return number_format((float)$s,2,'.','');
}
function pr_rows(PDO $p,?int $variant=null): array {
 // Latest actual landed-cost change, not an unchanged later snapshot.
 $sql="SELECT h.id AS event_id,h.import_id,h.old_landed,h.new_landed,v.id AS variant_id,v.sku,v.name,v.cost,v.retail,v.trade,v.active,p.name AS product,r.reviewed_at,r.new_retail AS reviewed_retail,r.new_trade AS reviewed_trade FROM cgs_supplier_update_events h JOIN cgs_variants v ON v.id=h.variant_id JOIN cgs_products p ON p.id=v.product_id LEFT JOIN cgs_price_reviews r ON r.event_id=h.id WHERE h.decision='Applied' AND h.old_landed<>h.new_landed AND NOT EXISTS (SELECT 1 FROM cgs_supplier_update_events newer WHERE newer.variant_id=h.variant_id AND newer.id>h.id AND newer.decision='Applied' AND newer.old_landed<>newer.new_landed)";
 $s=$p->prepare($sql.($variant===null?'':' AND v.id=?').' ORDER BY p.name,v.sku');$s->execute($variant===null?[]:[$variant]);return $s->fetchAll();
}
function pr_token(array $r): string {return hash('sha256',serialize([$r['event_id'],$r['variant_id'],$r['cost'],$r['retail'],$r['trade'],$r['reviewed_at']]));}
function pr_post(array $user): void {
 if(!allowed($user,['sales'])){http_response_code(403);exit('Sales permission required.');}
 $p=db();try{
 $ids=$_POST['selected']??[];$entries=$_POST['entry']??[];
 if(($_POST['ack']??'')!=='1'||!is_array($ids)||!is_array($entries)||!count($ids)||count($ids)>50)throw new InvalidArgumentException('Select up to 50 rows and confirm your decision.');
 $ids=array_map(function($id){$v=filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$v)throw new InvalidArgumentException('Invalid SKU.');return $v;},$ids);$ids=array_unique($ids);sort($ids);
 $p->exec("SET TRANSACTION ISOLATION LEVEL READ COMMITTED");$p->beginTransaction();
 // Same rate-row lock as catalogue and supplier approval; SKU locks protect price edits.
 $p->query("SELECT rate FROM cgs_exchange_rates WHERE currency='NZD' FOR UPDATE")->fetchColumn();
 foreach($ids as $id){$s=$p->prepare('SELECT id FROM cgs_variants WHERE id=? FOR UPDATE');$s->execute([$id]);if(!$s->fetchColumn())throw new InvalidArgumentException('SKU no longer exists.');
 $r=pr_rows($p,$id)[0]??null;$x=$entries[$id]??null;
 if(!$r||$r['reviewed_at']!==null||!is_array($x)||!is_string($x['token']??null)||!hash_equals(pr_token($r),$x['token']))throw new InvalidArgumentException('A selected row has changed or was already reviewed. Reload and try again.');
 $retail=pr_money($x['retail']??null);$trade=pr_money($x['trade']??null,true);
 $p->prepare('UPDATE cgs_variants SET retail=?,trade=? WHERE id=?')->execute([$retail,$trade,$id]);
 $p->prepare('INSERT INTO cgs_price_reviews(event_id,variant_id,reviewed_by,cost,old_retail,old_trade,new_retail,new_trade) VALUES (?,?,?,?,?,?,?,?)')->execute([$r['event_id'],$id,$user['id'],$r['cost'],$r['retail'],$r['trade'],$retail,$trade]);
 }
 audit((int)$user['id'],'selling_price_review',count($ids).' SKU decisions');$p->commit();$_SESSION['pr_message']='Reviewed '.count($ids).' SKU(s). Selling price decisions saved.';
 }catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!$ex instanceof InvalidArgumentException)error_log((string)$ex);$_SESSION['pr_message']=$ex instanceof InvalidArgumentException?$ex->getMessage():'No price decisions saved. Check the PHP error log.';}
 header('Location: '.pr_link(),true,303);exit;
}
function pr_render(array $user): void {
 if(!allowed($user,['sales'])){echo '<p>Sales permission required.</p>';return;}
 $all=pr_rows(db());$filter=($_GET['filter']??'pending');if(!in_array($filter,['pending','reduced','reviewed'],true))$filter='pending';$q=trim(is_string($_GET['q']??null)?$_GET['q']:'');
 $rows=array_values(array_filter($all,function($r)use($filter,$q){if($q!==''&&stripos($r['sku'].' '.$r['name'].' '.$r['product'],$q)===false)return false;return $filter==='reviewed'?$r['reviewed_at']!==null:($r['reviewed_at']===null&&($filter!=='reduced'||(float)$r['cost']>(float)$r['old_landed']));}));
 $page=max(1,min((int)ceil(count($rows)/50),(int)($_GET['p']??1)));$shown=array_slice($rows,($page-1)*50,50);
 if(isset($_SESSION['pr_message'])){echo '<p class="notice">'.e($_SESSION['pr_message']).'</p>';unset($_SESSION['pr_message']);}
 ?>
 <p>Review approved supplier cost changes and decide whether to retain or adjust selling prices. All values are NZD excluding GST. Blank trade price means use retail price.</p>
 <p class="notice">Previous margin is estimated using today's selling price and the previous supplier landed cost, not a historical selling-price snapshot. Suggested prices maintain that margin using today's landed cost. Nothing changes until you approve selected rows.</p>
 <form method="get" class="panel"><input type="hidden" name="page" value="price_review"><div class="cat-fields"><label>Search SKU or product<input name="q" value="<?=e($q)?>"></label><label>Review status<select name="filter"><?php foreach(['pending'=>'Awaiting review','reduced'=>'Reduced margin (cost increased)','reviewed'=>'Reviewed – latest cost change'] as $k=>$v):?><option value="<?=e($k)?>" <?=$filter===$k?'selected':''?>><?=e($v)?></option><?php endforeach;?></select></label></div><button>Filter</button></form>
 <p><?=count($rows)?> matching SKU(s). Page <?=$page?> of <?=max(1,(int)ceil(count($rows)/50))?>.</p>
 <?php if(!$shown){echo '<p>No matching approved supplier cost changes.</p>';return;} ?>
 <form method="post" action="<?=e(pr_link())?>" id="pr-form"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="pr_commit">
 <?php if($filter!=='reviewed'):?><div class="panel pr-tools"><strong>Bulk proposal for selected rows</strong><button type="button" class="secondary" data-pr-mode="keep">Keep current prices</button> <button type="button" class="secondary" data-pr-mode="margin">Maintain margin %</button> <button type="button" class="secondary" data-pr-mode="profit">Maintain dollar profit</button><p id="pr-status" aria-live="polite"></p></div><?php endif;?>
 <div class="scroll"><table class="pr-table"><thead><tr><th><?php if($filter!=='reviewed'):?><input type="checkbox" id="pr-all" aria-label="Select all visible rows"><?php endif;?></th><th>Product / SKU</th><th>Landed cost<br>Previous → current</th><th>Retail price / margin</th><th>Trade price / margin</th><th>Review</th></tr></thead><tbody>
 <?php foreach($shown as $r):$id=(int)$r['variant_id'];$old=(float)$r['old_landed'];$cost=(float)$r['cost'];$ret=(float)$r['retail'];$trade=$r['trade']===null?null:(float)$r['trade'];$reviewed=$r['reviewed_at']!==null; ?>
 <tr data-pr-row data-old="<?=e($old)?>" data-cost="<?=e($cost)?>" data-retail="<?=e($r['retail'])?>" data-trade="<?=e($r['trade']??'')?>"><td><?php if(!$reviewed):?><input type="checkbox" name="selected[]" value="<?=$id?>" aria-label="Select <?=e($r['sku'])?>" data-pr-select><input type="hidden" name="entry[<?=$id?>][token]" value="<?=e(pr_token($r))?>"><?php endif;?></td><td><strong><?=e($r['sku'])?></strong><br><?=e($r['product'])?><br><?=e($r['name'])?><?=!$r['active']?' (Inactive)':''?><br><small>Import #<?=e($r['import_id'])?></small></td><td><?=cat_price($old)?> → <strong><?=cat_price($cost)?></strong><?php if($cost!=(float)$r['new_landed']):?><br><small>Cost changed again since import.</small><?php endif;?></td>
 <?php foreach(['retail','trade'] as $kind):$price=$kind==='retail'?$ret:($trade??$ret);$suggest=pr_suggest($price,$old,$cost);?><td><?=cat_price($price)?><?=$kind==='trade'&&$trade===null?' (retail fallback)':''?><br><small>Margin <?=e(cat_margin($price,$old))?> → <span class="<?=$cost>$old?'pr-down':($cost<$old?'pr-up':'')?>"><?=e(cat_margin($price,$cost))?></span></small><?php if(!$reviewed):?><label>Proposed <input inputmode="decimal" data-pr-price="<?=$kind?>" name="entry[<?=$id?>][<?=$kind?>]" value="<?=e($r[$kind]??'')?>" aria-label="Proposed <?=$kind?> for <?=e($r['sku'])?>"></label><small>Maintain margin: <?=e($suggest===null?'—':cat_price($suggest))?></small><br><strong data-pr-margin="<?=$kind?>"><?=e(cat_margin($price,$cost))?></strong> proposed margin<br><small data-pr-gst="<?=$kind?>"><?=cat_price($price*1.15)?> incl GST</small><?php endif;?></td><?php endforeach;?>
 <td><?=$reviewed?e(cgs_display_date($r['reviewed_at'])):'Pending'?><?php if($reviewed):?><br><small>Approved retail <?=cat_price($r['reviewed_retail'])?>; trade <?= $r['reviewed_trade']===null?'retail fallback':cat_price($r['reviewed_trade'])?></small><?php endif;?></td></tr><?php endforeach;?>
 </tbody></table></div><?php if($filter!=='reviewed'):?><label><input type="checkbox" name="ack" value="1" required> I approve the proposed selling prices for the selected SKUs, including any below-cost prices.</label><button>Approve selected price decisions</button><?php endif;?></form>
 <p><?php for($i=max(1,$page-2);$i<=min((int)ceil(count($rows)/50),$page+2);$i++):?><a href="<?=e(pr_link().'&filter='.rawurlencode($filter).'&q='.rawurlencode($q).'&p='.$i)?>"><?=$i===$page?'['.$i.']':$i?></a> &nbsp;<?php endfor;?></p>
 <?php
}
