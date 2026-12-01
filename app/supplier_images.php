<?php
function si_serve(array $user): never {
 if(!allowed($user,['sales','operations'])){http_response_code(403);exit;}
 $s=db()->prepare('SELECT file_hash,extension FROM cgs_supplier_images WHERE id=?');$s->execute([(int)($_GET['supplier_image']??0)]);$r=$s->fetch();
 if(!$r||!preg_match('/^[a-f0-9]{64}$/',$r['file_hash'])||!in_array($r['extension'],['png','jpg','gif','webp'],true)){http_response_code(404);exit;}
 $thumb=($_GET['thumb']??'')==='1';$path=ROOT.'/uploads/suppliers/parsett/'.($thumb?'thumbnails/'.$r['file_hash'].'.png':'originals/'.$r['file_hash'].'.'.$r['extension']);
 if(!is_file($path)){http_response_code(404);exit;}header('Content-Type: '.($thumb?'image/png':($r['extension']==='jpg'?'image/jpeg':'image/'.$r['extension'])));readfile($path);exit;
}
function si_links(int $row): string {
 $s=db()->prepare('SELECT i.id,i.anchor_cell,l.association FROM cgs_supplier_row_images l JOIN cgs_supplier_images i ON i.id=l.image_id LEFT JOIN cgs_supplier_image_hidden h ON h.row_id=l.row_id AND h.image_id=l.image_id LEFT JOIN cgs_supplier_image_preferences p ON p.row_id=l.row_id WHERE l.row_id=? AND h.image_id IS NULL ORDER BY COALESCE(p.primary_image_id=i.id,0) DESC,i.id');$s->execute([$row]);$out='';foreach($s as $r){$u=url('products').'&supplier_image='.$r['id'];$out.='<a href="'.e($u).'" target="_blank" rel="noopener"><img class="supplier-thumb" loading="lazy" src="'.e($u.'&thumb=1').'" alt="Supplier photograph '.e($r['anchor_cell']).'"></a><small>'.e($r['association']).' · '.e($r['anchor_cell']).'</small> ';}return $out?:'—';
}
function si_unassigned(int $id): void {
 $s=db()->prepare('SELECT i.id,i.anchor_cell,i.merge_range FROM cgs_supplier_images i WHERE i.import_id=? AND NOT EXISTS(SELECT 1 FROM cgs_supplier_row_images l LEFT JOIN cgs_supplier_image_hidden h ON h.row_id=l.row_id AND h.image_id=l.image_id WHERE l.image_id=i.id AND h.image_id IS NULL) ORDER BY i.id');$s->execute([$id]);$rows=$s->fetchAll();if(!$rows)return;echo '<section class="panel"><h2>Unassigned photographs ('.count($rows).')</h2><p>Review before using these images. No product association has been assumed.</p>';foreach($rows as $r){$u=url('products').'&supplier_image='.$r['id'];echo '<a href="'.e($u).'" target="_blank" rel="noopener"><img class="supplier-thumb" loading="lazy" src="'.e($u.'&thumb=1').'" alt="'.e($r['anchor_cell']).'"></a> '.e($r['anchor_cell']).' ';}echo '</section>';
}
