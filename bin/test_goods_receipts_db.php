<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/bootstrap.php';
if($config['environment']!=='test'||$config['db_name']!=='cgs_test'||$config['base_url']!=='/cgs_test')exit("TEST only. No changes made.\n");
require_once ROOT.'/app/sales.php';require_once ROOT.'/app/quotation_document.php';require_once ROOT.'/app/inventory.php';require_once ROOT.'/app/purchase_order.php';
$p=db();if($p->query('SELECT DATABASE()')->fetchColumn()!=='cgs_test')throw new RuntimeException('Unexpected database.');
$n=0;function verify(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException('FAIL: '.$label);$n++;echo 'PASS: '.$label.PHP_EOL;}
function rejected(callable $f,string $label):void{try{$f();}catch(InvalidArgumentException $e){verify(true,$label);return;}verify(false,$label);}
$p->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$p->beginTransaction();
try{
 $u=$p->query("SELECT u.id FROM users u JOIN user_roles r ON r.user_id=u.id WHERE u.active=1 AND r.role_code IN ('operations','system_admin') LIMIT 1")->fetch();
 $v=$p->query("SELECT v.id,v.sku,v.name,v.supplier_id,s.purchasing_currency,s.name supplier_name FROM cgs_variants v JOIN cgs_stock_levels l ON l.variant_id=v.id JOIN cgs_suppliers s ON s.id=v.supplier_id WHERE l.supply_mode='warehouse' AND l.on_hand<2147483600 AND v.active=1 ORDER BY v.id LIMIT 1")->fetch();
 if(!$u||!$v)throw new RuntimeException('Configure at least one active supplier-linked warehouse SKU and operations user in TEST first.');
 $id=(int)$v['id'];sq_one($p,'SELECT id FROM cgs_suppliers WHERE id=? FOR UPDATE',[$v['supplier_id']]);sq_one($p,'SELECT id FROM cgs_variants WHERE id=? FOR UPDATE',[$id]);$stock=fn()=> (int)sq_one($p,'SELECT on_hand FROM cgs_stock_levels WHERE variant_id=?',[$id])['on_hand'];$before=$stock();$incoming=iv_incoming($p)[$id]??0;
 $reserved=fn()=> (int)sq_one($p,'SELECT COALESCE(SUM(quantity),0) qty FROM cgs_stock_allocations WHERE variant_id=?',[$id])['qty'];$reservedBefore=$reserved();
 $lines=[['variant_id'=>$id,'sku'=>$v['sku'],'description'=>$v['name'],'quantity'=>10,'unit_cost'=>'1.0000','reference'=>'','instructions'=>'']];
 $p->prepare("INSERT INTO cgs_purchase_orders(supplier_id,currency,exchange_rate,status,order_date,expected_date,notes,supplier_snapshot,`lines`,created_by,updated_by,issued_at) VALUES (?,?,1,'issued',CURRENT_DATE,CURRENT_DATE,'Rollback-only goods receipt test',?,?,?, ?,NOW())")->execute([$v['supplier_id'],$v['purchasing_currency'],json_encode(['name'=>$v['supplier_name'],'email'=>'']),json_encode($lines),$u['id'],$u['id']]);$po=(int)$p->lastInsertId();
 $base=['receipt_date'=>date('Y-m-d'),'confirm'=>'1','receipt_mode'=>'partial','delivery_reference'=>'TEST-1'];
 verify((iv_incoming($p)[$id]??0)===$incoming+10,'New issued fixture adds ten incoming units');
 $g1=gr_commit($p,$u,po_get($p,$po,true),$base+['accepted'=>[$id=>4],'damaged'=>[$id=>1],'missing'=>[$id=>1]]);
 verify($stock()===$before+4,'Accepted units increase physical stock only');verify((iv_incoming($p)[$id]??0)===$incoming+6,'Incoming reduced by four only');
 verify(gr_received($p,$po)[$id]===4&&po_get($p,$po)['status']==='issued','Partial receipt retains open order');
 $line=sq_one($p,'SELECT * FROM cgs_goods_receipt_lines WHERE receipt_id=? AND variant_id=?',[$g1,$id]);verify((int)$line['damaged_qty']===1&&(int)$line['missing_qty']===1,'Discrepancies recorded in receipt history');
 rejected(fn()=>gr_commit($p,$u,po_get($p,$po,true),$base+['accepted'=>[$id=>1]]),'Duplicate supplier delivery reference rejected');
 rejected(fn()=>gr_commit($p,$u,po_get($p,$po,true),array_replace($base,['delivery_reference'=>'TEST-2','accepted'=>[$id=>7]])),'Over-receipt rejected');verify($stock()===$before+4,'Rejected receipts do not alter stock');
 $g2=gr_commit($p,$u,po_get($p,$po,true),array_replace($base,['delivery_reference'=>'TEST-2','receipt_mode'=>'full']));verify($g2!==$g1&&$stock()===$before+10,'Second receipt completes physical stock');verify(po_get($p,$po)['status']==='received'&&(iv_incoming($p)[$id]??0)===$incoming,'Completed PO removed from incoming');verify($reserved()===$reservedBefore,'Customer reservations unchanged');verify(po_lines(po_get($p,$po))==$lines,'Original commercial line quantities unchanged');
 rejected(fn()=>gr_commit($p,$u,po_get($p,$po,true),array_replace($base,['delivery_reference'=>'TEST-3','receipt_mode'=>'full'])),'Completed PO cannot be received again');
 $p->rollBack();verify($stock()===$before,'Rollback restores physical stock');verify(!sq_one($p,'SELECT id FROM cgs_purchase_orders WHERE id=?',[$po]),'Rollback removes fixture and receipts');echo "$n database checks passed; all fixture data rolled back. Auto-increment sequences may advance.\n";
}catch(Throwable $e){if($p->inTransaction())$p->rollBack();fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
