<?php
declare(strict_types=1);
// Isolated rendering test; no bootstrap, database connection or writes.
require_once __DIR__.'/../app/dispatch_tracking.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function csrf():string{return 'fixture-token';}
function ff_link(array $a=[]):string{return '/index.php?page=delivery&'.http_build_query($a);}
function ds_code(int $id):string{return 'DS-'.str_pad((string)$id,5,'0',STR_PAD_LEFT);}
function so_code(int $id):string{return 'SO-'.str_pad((string)$id,5,'0',STR_PAD_LEFT);}
class PanelFixture extends PDO{public function __construct(){}}
function cw_rows(PDO $p,string $sql,array $args=[]):array{global $rows,$events;return str_contains($sql,'tracking_events')?($events[$args[0]]??[]):$rows;}
function ev(int $id,string $type):array{return ['id'=>$id,'event_type'=>$type,'created_at'=>'2026-12-03 10:00:00','actor'=>'Test','courier'=>'NZ Post','tracking_number'=>'123','tracking_url'=>'https://example.com','notes'=>'Historical note'];}
function render(string $mode='delivery'):string{ob_start();dt_panel(new PanelFixture(),[],['id'=>1,'fulfilment'=>$mode],['confirmed_customer'=>['contact'=>['name'=>'Test','email'=>'test@example.com']]]);return ob_get_clean();}
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException('FAIL: '.$name);++$n;echo "PASS: $name\n";}
$rows=[['id'=>2,'created_at'=>'2026-12-03'],['id'=>1,'created_at'=>'2026-12-02']];$events=[1=>[ev(3,'received'),ev(2,'notified'),ev(1,'tracking')]];$_SESSION=[];
$html=render();check(substr_count($html,'class="dt-dispatch" open')===1,'Only latest dispatch open');check(substr_count($html,'class="dt-step" open')===1,'Only outstanding tracking step open');check(substr_count($html,'class="dt-audit">')===1,'Audit collapsed');check(str_contains($html,'Historical note'),'Previous notes preserved');check(!str_contains($html,'Record confirmation'),'Specific button labels');check(substr_count($html,'name="notes"')===3,'No notification notes field');
$events[2]=[ev(4,'tracking')];$html=render();check(str_contains($html,'class="dt-step" open><summary><span class="dt-title">Customer notification'),'Notification opens after tracking saved');
$events[2]=[ev(5,'notified'),ev(4,'tracking')];$html=render();check(str_contains($html,'class="dt-step" open><summary><span class="dt-title">Delivery confirmation'),'Delivery opens after notification');
$events[2]=[ev(6,'received'),ev(5,'notified'),ev(4,'tracking')];$html=render();check(!str_contains($html,'class="dt-step" open'),'Completed steps closed');
$_SESSION['dt_focus']=['order'=>1,'dispatch'=>1,'type'=>'tracking','error'=>true];$html=render();check(str_contains($html,'class="dt-dispatch dt-delivered" open><summary><span class="dt-title">DS-00001'),'Older dispatch reopened after error');check(str_contains($html,'class="dt-step" open><summary><span class="dt-title">Courier and tracking'),'Failed action reopened');
$html=render('collection');check(!str_contains($html,'Courier and tracking')&&!str_contains($html,'Delivery confirmation'),'Collection hides unnecessary steps');
check(str_contains($html,'class="dt-dispatch dt-delivered"'),'Collected dispatch uses completed styling');
$_SESSION=[];$html=render();check(str_contains($html,'class="dt-dispatch dt-delivered"><summary>'),'Completed older dispatch has closed styling class');
$events[2]=[];$html=render();check(str_contains($html,'class="dt-dispatch" open'),'Pending dispatch remains distinct');
$css=file_get_contents(__DIR__.'/../assets/forms.css');check(str_contains($css,'.dt-dispatch.dt-delivered:not([open])'),'Completed collapsed background rule present');
echo "$n tracking panel rendering checks passed. No database writes performed.\n";
