<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/bootstrap.php';
$p=db();$p->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(150) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
foreach(glob(ROOT.'/database/migrations/*.sql') as $file){$v=basename($file);$s=$p->prepare('SELECT 1 FROM schema_migrations WHERE version=?');$s->execute([$v]);if($s->fetchColumn()){echo "Already applied: $v\n";continue;} // Current migrations contain only simple SQL statements; no embedded semicolons.
foreach(explode(';',file_get_contents($file)) as $sql){if(trim($sql)!=='')$p->exec($sql);} $p->prepare('INSERT INTO schema_migrations(version) VALUES (?)')->execute([$v]);echo "Applied: $v\n";}
