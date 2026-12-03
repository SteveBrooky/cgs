<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$version = 'bootstrap';
try {
    require __DIR__.'/../app/bootstrap.php';
    $p = db();
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $p->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(150) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $files = glob(ROOT.'/database/migrations/*.sql');
    if (!$files) throw new RuntimeException('No migration files found.');
    sort($files, SORT_STRING);
    foreach ($files as $file) {
        $version = basename($file);
        $s = $p->prepare('SELECT 1 FROM schema_migrations WHERE version=?');
        $s->execute([$version]);
        if ($s->fetchColumn()) { echo "Already applied: $version\n"; continue; }
        echo "Applying: $version\n";
        $contents = file_get_contents($file);
        if ($contents === false || trim($contents) === '') throw new RuntimeException('Migration file is unreadable or empty.');
        // Existing CGS migrations use simple SQL statements without embedded semicolons.
        foreach (explode(';', $contents) as $sql) {
            if (trim($sql) !== '') $p->exec($sql);
        }
        $p->prepare('INSERT INTO schema_migrations(version) VALUES (?)')->execute([$version]);
        echo "Applied: $version\n";
    }
    echo "Migration check complete.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Migration failed ($version): ".$e->getMessage()."\n");
    fwrite(STDERR, "Stopped. Check for partially applied SQL before retrying.\n");
    exit(1);
}
