<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
try {
 $mode=$argv[1]??'';
 if(!in_array($mode,['--before','--after'],true)||$argc>3)throw new RuntimeException('Usage: php verify_cgs_0513d3c53b.php --before|--after [application-root]');
 $root=realpath($argv[2]??dirname(__DIR__));
 if(!$root||!is_file($root.'/app/bootstrap.php'))throw new RuntimeException('Invalid application root.');
 require $root.'/app/bootstrap.php';
 $env=$config['environment'];$name=match($env){'test'=>'cgs_test','dev'=>'cgs',default=>throw new RuntimeException('Only TEST and Dev are supported.')};
 if($config['db_name']!==$name||basename($root)!==$name)throw new RuntimeException('Unexpected application or database name.');
 $p=db();if($p->query('SELECT DATABASE()')->fetchColumn()!==$name)throw new RuntimeException('Wrong connected database.');
 $after=$mode==='--after';$expected=$after?60:59;$last=$after?'060_assisted_offer_reservations.sql':'059_assisted_sale_review_access.sql';
 $release=$after?'0.5.13-D3C.5.3b':'0.5.13-D3C.5.3a';
 if(!str_contains(file_get_contents($root.'/index.php'),'Release '.$release.'</small>'))throw new RuntimeException('Unexpected source release.');
 $paths=glob($root.'/database/migrations/*.sql');sort($paths,SORT_STRING);$files=array_map('basename',$paths);
 $applied=$p->query('SELECT version FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);sort($applied,SORT_STRING);
 if(count($applied)!==$expected||$files!==$applied||end($files)!==$last)throw new RuntimeException('Migration history and source do not match expected baseline.');
 $s=$p->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$s->execute(['cgs_assisted_offer_reservations']);$engine=$s->fetchColumn();
 if(($after&&$engine!=='InnoDB')||(!$after&&$engine!==false))throw new RuntimeException('Offer ledger schema differs from expected release.');
 $migrations='';foreach($paths as $path)$migrations.=basename($path).' '.hash_file('sha256',$path)."\n";
 $tables=$p->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);usort($tables,fn($a,$b)=>strcmp($a[0],$b[0]));$schema='';
 foreach($tables as $table){$n=$table[0];$quoted='`'.str_replace('`','``',$n).'`';$r=$p->query('SHOW CREATE TABLE '.$quoted)->fetch(PDO::FETCH_NUM);$schema.=$n."\n".preg_replace('/\bAUTO_INCREMENT=\d+\b/','AUTO_INCREMENT=0',$r[1])."\n";}
 echo "environment=$env\ndatabase=$name\nrelease=$release\nmigrations=$expected\nlatest=$last\nmigration_sha256=".hash('sha256',$migrations)."\nschema_sha256=".hash('sha256',$schema)."\n";
 if($after){
  $bad=(int)$p->query('SELECT COUNT(*) FROM cgs_assisted_offer_reservations r JOIN cgs_assisted_sale_review_access a ON a.draft_key=r.draft_key JOIN cgs_direct_sale_drafts d ON d.draft_key=a.draft_key WHERE r.expires_at<>a.expires_at OR a.draft_revision<>d.revision OR r.quantity>r.ordered_quantity')->fetchColumn();
  $over=(int)$p->query("SELECT COUNT(*) FROM (SELECT variant_id,SUM(quantity) held FROM (SELECT variant_id,quantity FROM cgs_stock_allocations UNION ALL SELECT variant_id,quantity FROM cgs_assisted_offer_reservations WHERE expires_at>UTC_TIMESTAMP()) h GROUP BY variant_id) t LEFT JOIN cgs_stock_levels l ON l.variant_id=t.variant_id WHERE t.held>0 AND (l.variant_id IS NULL OR l.supply_mode<>'warehouse' OR t.held>l.on_hand)")->fetchColumn();
  $row=$p->query('SELECT COUNT(DISTINCT draft_key) offers,COALESCE(SUM(quantity),0) held FROM cgs_assisted_offer_reservations WHERE expires_at>UTC_TIMESTAMP()')->fetch();
  echo "inconsistent_reservation_rows=$bad\noverallocated_skus=$over\nactive_offers={$row['offers']}\noffer_units_held={$row['held']}\n";
  if($bad||$over)throw new RuntimeException('Reservation integrity check failed; inspect before proceeding.');
 }
 echo "Verification passed (read-only).\n";
} catch(Throwable $e){fwrite(STDERR,($e instanceof PDOException?'Database verification failed; check MAMP and schema.':$e->getMessage())."\n");exit(1);}
