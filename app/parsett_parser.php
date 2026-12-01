<?php
declare(strict_types=1);
// Pure parser: values are raw A:D cells, merge map points only to confirmed top-left anchors.
function parsett_text(mixed $v): string {
    if ($v === null) return '';
    if ($v instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) return trim($v->getPlainText());
    if (!is_scalar($v)) throw new RuntimeException('Unexpected spreadsheet cell type');
    return trim((string)$v);
}
function parsett_parse(array $cells, array $anchors, int $last): array {
    $rows=[]; $page=''; $section=''; $started=false;
    $resolve=static function(int $row,string $col) use($cells,$anchors): array {
        $cell=$col.$row; $anchor=$anchors[$cell]??$cell;
        return [$cells[$anchor]??null,$anchor];
    };
    for($r=1;$r<=$last;$r++) {
        $ref=parsett_text($cells['A'.$r]??null);
        $desc=parsett_text($cells['B'.$r]??null);
        if(strtoupper($ref)==='REF.NO.' && strtoupper($desc)==='DESCRIPTION') {$started=true;continue;}
        if(!$started) continue;
        if(preg_match('/^PAGE\s+\d+\b/i',$ref)) {$page=$ref;$section=$desc;continue;}
        if($page==='') continue;
        [$unitRaw,$unitCell]=$resolve($r,'C'); [$raw,$priceCell]=$resolve($r,'D');
        $unit=parsett_text($unitRaw); $priceText=parsett_text($raw);
        // Keep unreferenced descriptive rows as exceptions; skip entirely empty rows.
        if($ref==='' && $desc==='') continue;
        $issues=[];
        if($ref==='') $issues[]='Missing supplier reference';
        if($desc==='') $issues[]='Missing description';
        if($unit==='') $issues[]='Missing purchasing unit';
        $price=null;
        if($priceText==='') $status='missing';
        elseif(preg_match('/^quote$/i',$priceText)) $status='quote';
        elseif(is_numeric($priceText) && is_finite((float)$priceText) && (float)$priceText>0 && (float)$priceText<1000000000000 && !str_starts_with($priceText,'=')) {$status='numeric';$price=number_format((float)$priceText,4,'.',''); if((float)$price<=0){$status='invalid';$price=null;}}
        else $status='invalid';
        if($status==='missing'||$status==='invalid') $issues[]='Price '.$status;
        // Ref/description are never filled from adjacent rows. Cross-column merges cannot provide a price/unit.
        if(!preg_match('/^D\d+$/',$priceCell)) {$status='invalid';$price=null;$issues[]='Non-price merge anchor';}
        if(!preg_match('/^C\d+$/',$unitCell)) {$unit='';$issues[]='Non-unit merge anchor';}
        if(mb_strlen($ref)>120||mb_strlen($unit)>120||mb_strlen($section)>255||mb_strlen($page)>40) throw new RuntimeException('Unexpected field length at row '.$r);
        $rows[]=['source_row'=>$r,'page_label'=>$page,'section_name'=>$section,'supplier_ref'=>$ref,'description'=>$desc,'purchase_unit'=>$unit,'source_price'=>$price,'price_status'=>$status,'price_cell'=>$priceCell,'unit_cell'=>$unitCell,'issue'=>implode('; ',$issues)];
    }
    if(!$started||!$rows) throw new RuntimeException('PARSETT header or product rows not found. No import staged.');
    $counts=[];foreach($rows as $row) if($row['supplier_ref']!==''){$key=mb_strtoupper($row['supplier_ref']);$counts[$key]=($counts[$key]??0)+1;}
    foreach($rows as &$row) if($row['supplier_ref']!==''&&$counts[mb_strtoupper($row['supplier_ref'])]>1) $row['issue']=trim($row['issue'].'; Duplicate supplier reference','; ');
    unset($row);return $rows;
}
function parsett_read(string $file): array {
    $reader=\PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xls');
    $reader->setReadDataOnly(false);
    $book=$reader->load($file);
    try {
        if($book->getSheetCount()!==1||!($sheet=$book->getSheetByName('Price List'))) throw new RuntimeException('Unexpected workbook structure; expected one Price List sheet.');
        $last=$sheet->getHighestDataRow();if($last>50000) throw new RuntimeException('Workbook exceeds 50,000 rows.');
        $cells=[];$anchors=[];
        for($r=1;$r<=$last;$r++) foreach(['A','B','C','D'] as $c) {
            $address=$c.$r;
            if(!$sheet->cellExists($address)) continue;
            $value=$sheet->getCell($address)->getValue();
            if($value instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) $value=$value->getPlainText();
            if($value!==null && !is_scalar($value)) throw new RuntimeException('Unexpected spreadsheet cell type at '.$sheet->getTitle().'!'.$address.': '.get_debug_type($value));
            $cells[$address]=$value;
        }
        foreach($sheet->getMergeCells() as $range){
            [$start,$end]=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::rangeBoundaries($range);
            $anchor=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($start[0]).$start[1];
            for($r=$start[1];$r<=min($last,$end[1]);$r++) for($c=max(3,$start[0]);$c<=min(4,$end[0]);$c++) $anchors[\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c).$r]=$anchor;
        }
        return parsett_parse($cells,$anchors,$last);
    } finally {$book->disconnectWorksheets();unset($book);}
}
