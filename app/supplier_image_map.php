<?php
// Only share a single drawing across an explicitly merged photo range.
function si_map(array $rows,array $images): array {
 $out=[];$groups=[];
 foreach($images as $i=>$im)if($im['merge']!=='')$groups[$im['merge']][]=$i;
 foreach($images as $i=>$im){
  $anchor=$im['row'];$range=$im['merge'];$targets=[];
  if($range!=='' && count($groups[$range])===1 && preg_match('/^E(\d+):E(\d+)$/',$range,$m)){
   foreach($rows as $r=>$id)if($r>=(int)$m[1]&&$r<=(int)$m[2])$targets[$id]=$r===$anchor?'direct':'shared';
  }elseif(isset($rows[$anchor]))$targets[$rows[$anchor]]='direct';
  $out[$i]=$targets;
 }
 return $out;
}
