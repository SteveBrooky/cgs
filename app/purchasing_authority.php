<?php
declare(strict_types=1);
function pa_permitted(?string $limit,int $total):bool {
 return $limit!==null && (float)$limit>0 && $total>=0 && $total<=(int)round((float)$limit*100);
}
function pa_limit(PDO $p,int $uid,bool $lock=false):?string {
 $r=sq_one($p,'SELECT limit_nzd FROM cgs_purchasing_authority WHERE user_id=?'.($lock?' FOR UPDATE':''),[$uid]);return $r?(string)$r['limit_nzd']:null;
}
function pa_require(PDO $p,array $u,int $total):void {
 if(!pa_permitted(pa_limit($p,(int)$u['id'],true),$total))throw new InvalidArgumentException('Your NZD purchasing authority does not cover this order. Leave it in draft for an authorised issuer.');
}
function pa_parse_limit(mixed $value):string {
 if(!is_string($value)||!preg_match('/^(?:[0-9]{1,8}|[0-9]{1,3}(?:,[0-9]{3})+)(?:\.[0-9]{1,2})?$/D',trim($value)))throw new InvalidArgumentException('Enter a valid NZD limit, for example 10,000.00.');
 return po_decimal(str_replace(',','',trim($value)));
}
function pa_format_limit(?string $value):string {return $value===null?'Not configured':number_format((float)$value,2,'.',',');}
function pa_post(array $u):never {
 if(!allowed($u,['system_admin'])){http_response_code(403);exit('Access denied.');}
 $p=db();try{$id=iv_integer($_POST['user_id']??null,1);$limit=pa_parse_limit($_POST['limit_nzd']??'');$p->beginTransaction();$person=sq_one($p,'SELECT id FROM users WHERE id=? AND active=1 FOR UPDATE',[$id]);if(!$person)throw new InvalidArgumentException('Select an active staff member.');$old=pa_limit($p,$id,true);$p->prepare('INSERT INTO cgs_purchasing_authority(user_id,limit_nzd,updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE limit_nzd=?,updated_by=?')->execute([$id,$limit,$u['id'],$limit,$u['id']]);audit((int)$u['id'],'purchasing_authority',json_encode(['user_id'=>$id,'before'=>$old,'after'=>$limit],JSON_THROW_ON_ERROR));$p->commit();$_SESSION['pc_notice']='Purchasing authority saved.';}catch(Throwable $ex){if($p->inTransaction())$p->rollBack();if(!($ex instanceof InvalidArgumentException))error_log((string)$ex);$_SESSION['pc_error']=$ex instanceof InvalidArgumentException?$ex->getMessage():'Unable to save purchasing authority.';}header('Location: '.pc_link(['tab'=>'authority']));exit;
}
function pa_render(PDO $p,array $u):void {
 if(!allowed($u,['system_admin'])){echo '<p>Only system administrators can maintain purchasing authority.</p>';return;}
 ?><section class="panel"><h2>Purchasing authority</h2><p>Set individual NZD order limits, including freight and other purchasing costs, before taxes not separately calculated. No limit or zero means draft preparation only, including for administrators. Only Operations and system administrators can issue orders. Obtain required shareholder approval outside CGS before issuing.</p><table class="po-table pa-table"><thead><tr><th>Staff member</th><th>Current limit NZD</th><th>New limit NZD</th></tr></thead><tbody><?php foreach($p->query('SELECT u.id,u.name,a.limit_nzd FROM users u LEFT JOIN cgs_purchasing_authority a ON a.user_id=u.id WHERE u.active=1 ORDER BY u.name') as $r):?><tr><td><?=e($r['name'])?></td><td class="po-num"><?=e(pa_format_limit($r['limit_nzd']))?></td><td><form class="pa-limit-form" method="post" action="<?=e(pc_link(['tab'=>'authority']))?>"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="pa_save"><input type="hidden" name="user_id" value="<?=$r['id']?>"><input aria-label="NZD purchasing limit" type="text" inputmode="decimal" maxlength="14" name="limit_nzd" required value="<?=e(pa_format_limit($r['limit_nzd']??'0.00'))?>"><button>Save limit</button></form></td></tr><?php endforeach;?></tbody></table></section><?php
}
