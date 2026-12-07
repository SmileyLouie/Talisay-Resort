<?php

// Prepare writable /tmp directories required by Laravel on Vercel's read-only filesystem.
foreach (['/tmp/views', '/tmp/cache', '/tmp/sessions', '/tmp/logs'] as $dir) {
    if (! is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

// When using SQLite on Vercel without an external DB, copy the bundled SQLite file to /tmp so writes work per instance.
$dbConn = getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? 'sqlite');
$dbPath = getenv('DB_DATABASE') ?: ($_ENV['DB_DATABASE'] ?? '/tmp/database.sqlite');
if ($dbConn === 'sqlite' && str_starts_with($dbPath, '/tmp/') && ! file_exists($dbPath)) {
    $bundled = __DIR__ . '/../database/database.sqlite';
    if (file_exists($bundled)) {
        @copy($bundled, $dbPath);
    } else {
        @touch($dbPath);
    }
}

require __DIR__ . '/../public/index.php';
