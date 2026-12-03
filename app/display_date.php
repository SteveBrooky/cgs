<?php
declare(strict_types=1);
// Presentation only. Preserve ISO values in forms, SQL and snapshots.
function cgs_display_date(mixed $value, bool $supplier=false): string {
 if ($value===null || $value==='') return '';
 $s=(string)$value;
 if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}:\d{2}(?::\d{2})?))?$/D',$s,$m) || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) return $s;
 $months=['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
 return ($supplier ? $m[3].' '.$months[(int)$m[2]-1].' '.$m[1] : $m[3].'/'.$m[2].'/'.$m[1]).(isset($m[4])?' '.$m[4]:'');
}
