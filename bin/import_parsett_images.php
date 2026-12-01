<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ini_set('memory_limit','1024M');set_time_limit(0);
try{
 require __DIR__.'/../app/bootstrap.php';require ROOT.'/app/supplier_image_map.php';
 $file=$argv[1]??'';$mode=$argv[2]??'--preview';
 if(!is_file($file)||!in_array($mode,['--preview','--apply'],true))throw new RuntimeException('Usage: php bin/import_parsett_images.php workbook.xls --preview|--apply');
 $hash=hash_file('sha256',$file);$p=db();
 $s=$p->prepare("SELECT i.id FROM cgs_supplier_imports i JOIN cgs_suppliers s ON s.id=i.supplier_id WHERE i.file_sha256=? AND i.status IN ('pending','approved') AND UPPER(s.name)='PARSETT'");$s->execute([$hash]);$ids=$s->fetchAll(PDO::FETCH_COLUMN);if(count($ids)!==1)throw new RuntimeException('Exactly one pending or approved matching workbook import is required. Stage the original workbook first.');$id=(int)$ids[0];
 $s=$p->prepare('SELECT id,source_row,supplier_ref FROM cgs_supplier_import_rows WHERE import_id=?');$s->execute([$id]);$rows=[];foreach($s as $r)if(trim($r['supplier_ref'])!=='')$rows[(int)$r['source_row']]=(int)$r['id'];
 $tmp=sys_get_temp_dir().'/cgs-images-'.bin2hex(random_bytes(12));
 $cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/test_parsett_images.php').' '.escapeshellarg($file).' '.escapeshellarg($tmp);passthru($cmd,$code);if($code!==0)throw new RuntimeException('Image extraction failed. No associations written.');
 if(hash_file('sha256',$file)!==$hash)throw new RuntimeException('Workbook changed during extraction');
 $f=fopen($tmp.'/images.csv','rb');fgetcsv($f,0,',','"','');$images=[];$seen=[];
 while(($r=fgetcsv($f,0,',','"',''))!==false){if(count($r)!==9)throw new RuntimeException('Invalid extraction report');[$name,$anchor,$end,$merge,$ref,$desc,$w,$h,$status]=$r;if($status!=='Extracted'||!preg_match('/^E([0-9]+)$/',$anchor,$m))continue;if(!preg_match('/^([a-f0-9]{64})\.(png|jpg|gif|webp)$/',$name,$n)||hash_file('sha256',$tmp.'/'.$name)!==$n[1])throw new RuntimeException('Invalid image file');$key=$anchor.'/'.$name;if(isset($seen[$key]))continue;$seen[$key]=true;$images[]=['name'=>$name,'hash'=>$n[1],'ext'=>$n[2],'anchor'=>$anchor,'row'=>(int)$m[1],'merge'=>$merge];}fclose($f);
 $map=si_map($rows,$images);$direct=$shared=$unlinked=0;$covered=[];foreach($map as $links){if(!$links)$unlinked++;foreach($links as $rid=>$type){$covered[$rid]=true;if($type==='direct')$direct++;else $shared++;}}
 echo "Matching supplier import: $id\nProduct drawings: ".count($images)."\nDirect links: $direct\nShared links: $shared\nUnassigned drawings: $unlinked\nReferenced rows with images: ".count($covered)."\n";
 if($mode==='--apply'){
  $dir=ROOT.'/uploads/suppliers/parsett';foreach(['','/originals','/thumbnails'] as $part)if(!is_dir($dir.$part)&&!mkdir($dir.$part,0750,true))throw new RuntimeException('Cannot create image directory');
  if(file_put_contents($dir.'/.htaccess',"Require all denied\n")===false)throw new RuntimeException('Cannot protect image storage');
  $p->beginTransaction();$s=$p->prepare('SELECT status FROM cgs_supplier_imports WHERE id=? FOR UPDATE');$s->execute([$id]);if(!in_array($s->fetchColumn(),['pending','approved'],true))throw new RuntimeException('Import no longer eligible');
  $s=$p->prepare('SELECT COUNT(*) FROM cgs_supplier_images WHERE import_id=?');$s->execute([$id]);if($s->fetchColumn()>0)throw new RuntimeException('Images already attached to this snapshot; existing manual links preserved.');
  $ins=$p->prepare('INSERT INTO cgs_supplier_images(import_id,file_hash,extension,anchor_cell,merge_range) VALUES (?,?,?,?,?)');$link=$p->prepare('INSERT INTO cgs_supplier_row_images(row_id,image_id,association) VALUES (?,?,?)');
  foreach($images as $i=>$im){$name=$im['name'];$dest=$dir.'/originals/'.$name;$thumb=$dir.'/thumbnails/'.$im['hash'].'.png';if(!is_file($dest)&&!copy($tmp.'/'.$name,$dest))throw new RuntimeException('Cannot save image');if(hash_file('sha256',$dest)!==$im['hash'])throw new RuntimeException('Existing image hash mismatch');
   if(!is_file($thumb)){ $src=imagecreatefromstring(file_get_contents($dest));if(!$src)throw new RuntimeException('Cannot decode image');$w=imagesx($src);$h=imagesy($src);$scale=min(1,240/max($w,$h));$t=imagecreatetruecolor(max(1,(int)round($w*$scale)),max(1,(int)round($h*$scale)));imagealphablending($t,false);imagesavealpha($t,true);imagecopyresampled($t,$src,0,0,0,0,imagesx($t),imagesy($t),$w,$h);if(!imagepng($t,$thumb))throw new RuntimeException('Thumbnail write failed');unset($src,$t); }
   $ins->execute([$id,$im['hash'],$im['ext'],$im['anchor'],$im['merge']]);$iid=$p->lastInsertId();foreach($map[$i] as $rid=>$type)$link->execute([$rid,$iid,$type]);
  }audit(null,'supplier_images_attached','PARSETT import '.$id);$p->commit();echo "Images attached. No CGS sales products changed.\n";
 }else echo "Preview only; no database writes.\n";
}catch(Throwable $e){if(isset($p)&&$p->inTransaction())$p->rollBack();fwrite(STDERR,'ERROR: '.$e->getMessage().PHP_EOL);$exit=1;}
finally{if(isset($tmp)&&is_dir($tmp)){foreach(glob($tmp.'/*') as $path)if(is_file($path))unlink($path);rmdir($tmp);}}exit($exit??0);
