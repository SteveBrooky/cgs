<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ini_set('memory_limit','1024M');set_time_limit(0);
try {
    require __DIR__.'/../app/bootstrap.php';
    require ROOT.'/app/parsett_parser.php';
    require ROOT.'/vendor/autoload.php';
    $file=$argv[1]??'';$mode=$argv[2]??'--preview';
    if(!is_file($file)||strtolower(pathinfo($file,PATHINFO_EXTENSION))!=='xls'||!in_array($mode,['--preview','--stage'],true)) throw new RuntimeException('Usage: php bin/import_parsett.php /path/to/file.xls [--preview|--stage]');
    $hash=hash_file('sha256',$file);if(!$hash)throw new RuntimeException('Cannot hash workbook');
    echo "Reading workbook (full mode)...\n";
    $rows=parsett_read($file);
    if(hash_file('sha256',$file)!==$hash) throw new RuntimeException('Workbook changed during reading');
    $counts=array_count_values(array_column($rows,'price_status'));
    echo 'Rows: '.count($rows)."\n";
    foreach($counts as $k=>$n)echo "$k: $n\n";
    echo 'Exceptions: '.count(array_filter($rows,fn($r)=>$r['issue']!==''))."\n";
    foreach($rows as $r)if(in_array($r['supplier_ref'],['3320A1','3320A2','3320D1','3320H2'],true))echo $r['supplier_ref'].' '.$r['source_price'].' '.$r['purchase_unit'].' ('.$r['price_cell'].")\n";
    if($mode==='--preview'){echo "Read-only preview complete; no database writes.\n";exit;}
    // Archive by immutable fingerprint in protected storage, before staging.
    $dir=ROOT.'/config/supplier_workbooks';
    if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Cannot create archive');
    if(file_put_contents($dir.'/.htaccess',"Require all denied\n")===false)throw new RuntimeException('Cannot protect archive');
    $archive=$dir.'/'.$hash.'.xls';
    if(!is_file($archive)) { $temp=tempnam($dir,'incoming-'); if(!$temp)throw new RuntimeException('Cannot create archive temp file'); try{if(!copy($file,$temp)||hash_file('sha256',$temp)!==$hash||!rename($temp,$archive))throw new RuntimeException('Workbook archive failed');chmod($archive,0600);}finally{if(is_file($temp))unlink($temp);} }
    if(hash_file('sha256',$archive)!==$hash)throw new RuntimeException('Archived workbook fingerprint mismatch');
    $pdo=db();$pdo->beginTransaction();
    $s=$pdo->query("SELECT id,purchasing_currency FROM cgs_suppliers WHERE UPPER(name)='PARSETT' FOR UPDATE");$supplier=$s->fetch();
    if(!$supplier||$supplier['purchasing_currency']!=='USD')throw new RuntimeException('Create supplier PARSETT with purchasing currency USD first.');
    $s=$pdo->prepare("SELECT id FROM cgs_supplier_imports WHERE supplier_id=? AND file_sha256=? AND status IN ('pending','approved')");$s->execute([$supplier['id'],$hash]);if($id=$s->fetchColumn()){ $pdo->rollBack();echo "Identical workbook already staged/approved as import $id. No database changes.\nArchive: $archive\n";exit;}
    $s=$pdo->prepare("INSERT INTO cgs_supplier_imports(supplier_id,filename,file_sha256,currency) VALUES (?,?,?,'USD')");$s->execute([$supplier['id'],basename($file),$hash]);$id=$pdo->lastInsertId();
    $cols=array_keys($rows[0]);$s=$pdo->prepare('INSERT INTO cgs_supplier_import_rows(import_id,'.implode(',',$cols).') VALUES ('.implode(',',array_fill(0,count($cols)+1,'?')).')');
    foreach($rows as $r)$s->execute(array_merge([$id],array_values($r)));
    audit(null,'supplier_import_staged','PARSETT import '.$id.' via CLI');$pdo->commit();
    echo "Import $id staged. Open Products > Supplier catalogue to review. Nothing published.\nArchive: $archive\n";
} catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,'ERROR: '.$e->getMessage()."\n");exit(1);}
