<?php
declare(strict_types=1);
function direct_draft_key(mixed $key):string{if(!is_string($key)||!preg_match('/\A[a-f0-9]{64}\z/D',$key))throw new InvalidArgumentException('Invalid sale draft.');return $key;}
function direct_draft_load(PDO $p,int $owner,string $key,bool $lock=false):array{
 $r=sq_one($p,'SELECT draft_key,customer_id,state_json,revision FROM cgs_direct_sale_drafts WHERE draft_key=? AND owner_id=?'.($lock?' FOR UPDATE':''),[direct_draft_key($key),$owner]);
 if(!$r)throw new InvalidArgumentException('Sale draft is no longer available. Return to Direct Sales.');
 $d=json_decode($r['state_json'],true,512,JSON_THROW_ON_ERROR);if($d['token']!==$key||(int)$d['customer']!==(int)$r['customer_id'])throw new RuntimeException('Invalid draft state.');return [$d,(int)$r['revision']];
}
function direct_draft_json(array $d):string{$json=json_encode($d,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);if(strlen($json)>2000000)throw new InvalidArgumentException('Sale draft is too large.');return $json;}
function direct_draft_create(PDO $p,int $owner,array $d):void{$p->prepare('INSERT INTO cgs_direct_sale_drafts(draft_key,owner_id,customer_id,state_json) VALUES(?,?,?,?)')->execute([$d['token'],$owner,$d['customer'],direct_draft_json($d)]);}
function direct_draft_save(PDO $p,int $owner,array $d,int $rev):void{
 $s=$p->prepare('UPDATE cgs_direct_sale_drafts SET state_json=?,revision=revision+1,updated_at=CURRENT_TIMESTAMP WHERE draft_key=? AND owner_id=? AND revision=?');$s->execute([direct_draft_json($d),$d['token'],$owner,$rev]);if($s->rowCount()!==1)throw new InvalidArgumentException('This draft changed in another window. Reload it before continuing.');
}
function direct_draft_delete(PDO $p,int $owner,string $key,int $rev):void{$s=$p->prepare('DELETE FROM cgs_direct_sale_drafts WHERE draft_key=? AND owner_id=? AND revision=?');$s->execute([$key,$owner,$rev]);if($s->rowCount()!==1)throw new InvalidArgumentException('This draft changed in another window. Reload it before continuing.');}
function direct_draft_rows(PDO $p,int $owner):array{$s=$p->prepare('SELECT d.draft_key,d.state_json,d.updated_at,c.name FROM cgs_direct_sale_drafts d JOIN cgs_customers c ON c.id=d.customer_id WHERE d.owner_id=? ORDER BY d.updated_at DESC,d.draft_key');$s->execute([$owner]);return $s->fetchAll();}
function direct_draft_home(PDO $p,int $owner):void{
 echo '<section class="panel"><h2>Sales in progress</h2><p>Drafts are private to your staff login. No stock is reserved and no payment is recorded until the usual confirmation processes.</p><p><a class="cu-button" href="'.e(sq_link(['tab'=>'direct','new_sale'=>1])).'">New sale</a></p>';
 $rows=direct_draft_rows($p,$owner);if(!$rows)echo '<p>No saved sales.</p>';foreach($rows as $r){$d=json_decode($r['state_json'],true,512,JSON_THROW_ON_ERROR);$label=$d['input']['cash_name']??'';$st=[2=>'Products',3=>'Delivery',4=>'Freight',5=>'Review and payment'][$d['stage']??2]??'Products';$total=$d['review']['row']['total_cents']??null;echo '<div class="direct-draft-row"><div><strong>'.e($r['name'].($label!==''?' — '.$label:'')).'</strong><p>'.e($st.' · '.count($d['items']).' SKU lines · Last saved '.$r['updated_at']).($total!==null?' · Last reviewed '.e(ql_money($total)):'').'</p></div><a class="cu-button" href="'.e(sq_link(['tab'=>'direct','draft'=>$r['draft_key'],'resume'=>1])).'">Resume sale</a></div>'; }echo '</section>';
}
