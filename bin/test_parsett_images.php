<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__.'/../vendor/autoload.php';
ini_set('memory_limit','1536M');
set_time_limit(0);
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
try {
    $file=$argv[1]??'';
    if (!is_file($file)) throw new RuntimeException('Workbook not found.');
    $out=$argv[2]??'';
    if ($out==='' || file_exists($out) || !mkdir($out,0700,true)) throw new RuntimeException('Specify a new output directory outside the web root.');
    $reader=IOFactory::createReader('Xls'); $reader->setReadDataOnly(false);
    echo "Reading workbook (full mode)...\n";
    $book=$reader->load($file); $sheet=$book->getSheetByName('Price List');
    if (!$sheet) throw new RuntimeException('Price List sheet missing');
    $drawings=$sheet->getDrawingCollection();
    echo 'Drawing objects: '.count($drawings).PHP_EOL;
    $merges=[]; foreach($sheet->getMergeCells() as $range) { [$a,$b]=Coordinate::rangeBoundaries($range); if($a[0]<=5 && $b[0]>=5) $merges[]=[$a[1],$b[1],$range]; }
    echo 'Merged ranges touching column E: '.count($merges).PHP_EOL;
    $csv=fopen($out.'/images.csv','wb');
    fputcsv($csv,['image','anchor','end_anchor','photo_merge','reference_at_anchor','description_at_anchor','width','height','status'],',','"','');
    $h=fopen($out.'/review.html','wb');
    fwrite($h,'<!doctype html><html lang="en"><meta charset="utf-8"><title>PARSETT image review</title><style>body{font:15px system-ui;margin:24px;background:#fafafa}table{border-collapse:collapse;width:100%}td,th{border-bottom:1px solid #ddd;padding:10px;text-align:left}img{max-width:180px;max-height:120px}h1{color:#222}</style><h1>PARSETT image diagnostic</h1><p>Anchor and merged ranges are evidence only, not confirmed product associations.</p><table><tr><th>Photo</th><th>Anchor / end</th><th>Column E merge</th><th>Reference and description at anchor</th><th>Status</th></tr>');
    $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $val=static function($cell) use($sheet){$v=$sheet->getCell($cell)->getValue();return $v instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText?$v->getPlainText():(is_scalar($v)?(string)$v:'');};
    $saved=0;$failed=0;$unique=[];$cols=[];$i=0;
    foreach($drawings as $d){$i++;$name='';$status='';$anchor=$d->getCoordinates();$end=method_exists($d,'getCoordinates2')?$d->getCoordinates2():''; $merge='';$ref='';$desc='';
        try { [$col,$row]=Coordinate::coordinateFromString($anchor);$cols[$col]=($cols[$col]??0)+1; foreach($merges as [$lo,$hi,$range]) if($col==='E' && $row >= $lo && $row <= $hi){$merge=$range;break;} $ref=$val('A'.$row);$desc=$val('B'.$row);
            if($d instanceof MemoryDrawing){$im=$d->getImageResource();if(!$im)throw new RuntimeException('Missing image resource');ob_start();try{if(!imagepng($im))throw new RuntimeException('PNG encoding failed');$bytes=ob_get_contents();}finally{ob_end_clean();}}
            elseif($d instanceof Drawing){$path=$d->getPath(); if(!is_file($path) && !str_starts_with($path,'zip://'))throw new RuntimeException('Unsupported drawing path'); if(preg_match('~^[a-z]+://~i',$path)&&!str_starts_with($path,'zip://'))throw new RuntimeException('External drawing path refused');$bytes=file_get_contents($path);}
            else throw new RuntimeException('Unsupported drawing class '.get_debug_type($d));
            if(!is_string($bytes)||$bytes==='')throw new RuntimeException('No image data');$info=getimagesizefromstring($bytes);$ext=match($info[2]??0){IMAGETYPE_PNG=>'png',IMAGETYPE_JPEG=>'jpg',IMAGETYPE_GIF=>'gif',IMAGETYPE_WEBP=>'webp',default=>throw new RuntimeException('Unsupported image format')};
            $hash=hash('sha256',$bytes);$name=$hash.'.'.$ext;if(!isset($unique[$hash])){if(file_put_contents($out.'/'.$name,$bytes)===false)throw new RuntimeException('Image write failed');$unique[$hash]=true;} $saved++;$status='Extracted';unset($bytes);
        }catch(Throwable $ex){$failed++;$status=$ex->getMessage();}
        fputcsv($csv,[$name,$anchor,$end,$merge,$ref,$desc,$d->getWidth(),$d->getHeight(),$status],',','"','');
        fwrite($h,'<tr><td>'.($name!==''&&$status==='Extracted'?'<a href="'.$e($name).'"><img loading="lazy" src="'.$e($name).'" alt="Supplier drawing"></a>':'—').'</td><td>'.$e($anchor).' / '.$e($end).'</td><td>'.$e($merge).'</td><td>'.$e($ref).'<br>'.$e($desc).'</td><td>'.$e($status).'</td></tr>');
        if($i<=8)echo "$anchor | $merge | $ref | $status\n";
    }
    fwrite($h,'</table></html>');fclose($h);fclose($csv);
    echo 'Extracted drawing instances: '.$saved.PHP_EOL.'Unique image files: '.count($unique).PHP_EOL.'Failed drawings: '.$failed.PHP_EOL.'Anchor columns: '.json_encode($cols).PHP_EOL.'Peak memory: '.round(memory_get_peak_usage(true)/1048576,2).' MB'.PHP_EOL.'Review: '.$out.'/review.html'.PHP_EOL.'No database writes.'.PHP_EOL;
    $book->disconnectWorksheets(); exit($failed?2:0);
}catch(Throwable $e){fwrite(STDERR,'ERROR: '.$e->getMessage().PHP_EOL);exit(1);}
