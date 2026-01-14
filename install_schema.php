<?php
$config = require __DIR__ . '/config.php';
$sqlFile = __DIR__ . '/db.sql';
if (!file_exists($sqlFile)) {
    echo "db.sql not found at $sqlFile\n";
    exit(1);
}
$contents = file_get_contents($sqlFile);
try {
    $dsn = "mysql:host={$config['db_host']};dbname={$config['db_name']};charset={$config['db_charset']}";
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

    $stmts = array_filter(array_map('trim', preg_split('/;\s*\n/', $contents)));
    foreach ($stmts as $s) {
        if ($s === '') continue;
        if (preg_match('/^CREATE\s+DATABASE/i', $s) || preg_match('/^USE\s+/i', $s)) {
            if (preg_match('/^CREATE\s+DATABASE\s+IF\s+NOT\s+EXISTS\s+([`\"]?)([^`\"\s;]+)\1/i', $s, $m)) {
                echo "Skipping CREATE DATABASE statement.\n";
                continue;
            }
            if (preg_match('/^USE\s+([`\"]?)([^`\"\s;]+)\1/i', $s, $m)) {
                echo "Skipping USE statement.\n";
                continue;
            }
        }
        $pdo->exec($s);
    }
    echo "Schema installed/updated successfully in database '{$config['db_name']}'.\n";
} catch (Exception $e) {
    echo "ERROR installing schema: " . $e->getMessage() . "\n";
    exit(1);
}
