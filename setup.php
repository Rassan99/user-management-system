<?php
$config = require __DIR__ . '/config.php';
try {
    $dsn = "mysql:host={$config['db_host']};dbname={$config['db_name']};charset={$config['db_charset']}";
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['admin']);
    if ($stmt->fetch()) {
        echo "Admin user already exists.\n";
        exit;
    }

    $password = 'admin123';
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare('INSERT INTO users (username, password_hash, name, age, email) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute(['admin', $hash, 'Administrator', 30, 'admin@example.com']);

    echo "Admin user created. Username: admin, Password: admin123\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
