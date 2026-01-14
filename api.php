<?php
if (PHP_VERSION_ID >= 70300) {
    $cookieParams = [
        'lifetime' => 0,
        'path' => '/',
        'domain' => $_SERVER['HTTP_HOST'] ?? '',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
    session_set_cookie_params($cookieParams);
} else {
    session_set_cookie_params(0, '/', $_SERVER['HTTP_HOST'] ?? '', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'), true);
}
session_start();
ini_set('display_errors', '0');
error_reporting(E_ALL);
ob_start();
header('Content-Type: application/json; charset=utf-8');

$config = require __DIR__ . '/config.php';
$DEBUG = $config['debug'] ?? false;
try {
    $pdo = new PDO("mysql:host={$config['db_host']};dbname={$config['db_name']};charset={$config['db_charset']}", $config['db_user'], $config['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (Exception $e) {
    $msg = $DEBUG ? ('Database connection error: ' . $e->getMessage()) : 'Database connection error';
    $extra = ob_get_clean();
    if (!empty($extra)) error_log("Extra output before JSON (db connect): " . $extra);
    echo json_encode(['success' => false, 'message' => $msg]);
    exit;
}

$action = $_REQUEST['action'] ?? '';

if (empty($_SESSION['csrf_token'])) {
    try { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); } catch (Exception $e) { $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32)); }
}

function require_csrf() {
    $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!$token || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        json_err('csrf_invalid', 403);
        exit;
    }
    return true;
}

function map_db_exception(PDOException $e) {
    $sqlstate = $e->getCode();
    if (isset($e->errorInfo[0]) && $e->errorInfo[0]) $sqlstate = $e->errorInfo[0];
    if ($sqlstate === '23000') return 'duplicate_entry';
    return 'db_error';
}

function json_ok($data = [], $message = '') { echo json_encode(array_merge(['success' => true, 'message' => $message], (is_array($data)?['data'=>$data]:[]))); }
function json_err($message='',$code=400){ http_response_code($code); echo json_encode(['success'=>false,'message'=>$message]); }

function flush_json_and_exit() {
    $extra = ob_get_clean();
    if (!empty($extra) && ($GLOBALS['DEBUG'] ?? false)) {
        error_log("Extra output before JSON: " . $extra);
    }
}

function log_action($pdo, $actor_user_id, $action, $target_user_id = null, $details = null) {
    try {
        $stmt = $pdo->prepare('INSERT INTO logs (actor_user_id, action, target_user_id, details) VALUES (?, ?, ?, ?)');
        $stmt->execute([$actor_user_id, $action, $target_user_id, $details]);
    } catch (Exception $e) {
        error_log('Log insert failed: ' . $e->getMessage());
    }
}

function generate_strong_password($length = 12) {
    $length = max(8, (int)$length);
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%^&*()-_=+';
    $max = strlen($chars) - 1;
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $chars[random_int(0, $max)];
    }
    return $out;
}

if ($action === 'login') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    if (!$username || !$password) return json_err('Missing username or password');
    require_csrf();
    try {
        $stmt = $pdo->prepare('SELECT id, password_hash, name FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $u = $stmt->fetch();
        if (!$u) return json_err('user_not_found');
        if (!password_verify($password, $u['password_hash'])) {
            log_action($pdo, null, 'login_failed', null, 'username: ' . $username);
            return json_err('wrong_password');
        }
        $_SESSION['user_id'] = $u['id'];
        $_SESSION['username'] = $username;
        log_action($pdo, $u['id'], 'login', null, 'success');
        json_ok(['id'=>$u['id'], 'username'=>$username, 'name'=>$u['name']], 'Logged in');
    } catch (Exception $e) {
        return json_err($GLOBALS['DEBUG'] ? ('db_error: ' . $e->getMessage()) : 'db_error');
    }
    exit;
}

if (!isset($_SESSION['user_id'])) {
    json_err('not_authenticated', 401);
    exit;
}
$me = $_SESSION['user_id'];

if ($action === 'get_current_user') {
    try {
        $stmt = $pdo->prepare('SELECT id, username, name FROM users WHERE id = ?');
        $stmt->execute([$me]);
        $u = $stmt->fetch();
        if (!$u) return json_err('not_found');
        json_ok(['id'=>$u['id'],'username'=>$u['username'],'name'=>$u['name']]);
    } catch (Exception $e) { json_err($DEBUG ? ('db_error: ' . $e->getMessage()) : 'db_error'); }
    exit;
}

if ($action === 'get_users') {
    try {
        $stmt = $pdo->query('SELECT id, username, name, age, email, created_at FROM users ORDER BY id DESC');
        $rows = $stmt->fetchAll();
        json_ok($rows);
    } catch (Exception $e) { json_err($DEBUG ? ('db_error: ' . $e->getMessage()) : 'db_error'); }
    exit;
}

if ($action === 'add_user') {
    require_csrf();
    $name = trim($_POST['name'] ?? '');
    $age = $_POST['age'] ?? null;
    $email = trim($_POST['email'] ?? '');
    if ($name === '') return json_err('name_required', 400);
    if (strlen($name) > 200) return json_err('name_too_long', 400);
    if ($age !== null && $age !== '') {
        if (!is_numeric($age) || intval($age) < 0 || intval($age) > 150) return json_err('invalid_age', 400);
        $age = intval($age);
    } else {
        $age = null;
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return json_err('invalid_email', 400);
    try {
        $username = $email ?: uniqid('user_');
        $providedPassword = $_POST['password'] ?? '';
        if ($providedPassword !== '') {
            if (strlen($providedPassword) < 8) return json_err('password_too_short', 400);
            $plainPassword = $providedPassword;
        } else {
            $plainPassword = generate_strong_password(12);
        }
        $pass = password_hash($plainPassword, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('INSERT INTO users (username, password_hash, name, age, email) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$username, $pass, $name, $age, $email]);
        $newId = $pdo->lastInsertId();
        log_action($pdo, $me, 'add_user', $newId, 'created with username: '.$username);
        $resp = ['id' => $newId];
        if ($providedPassword === '') $resp['generated_password'] = $plainPassword;
        json_ok($resp, $providedPassword === '' ? 'User created (password generated)' : 'User created');
    } catch (PDOException $e) {
        $mapped = map_db_exception($e);
        if ($mapped === 'duplicate_entry') return json_err('duplicate_entry', 400);
        return json_err($DEBUG ? ('db_error: ' . $e->getMessage()) : 'db_error');
    } catch (Exception $e) { return json_err($DEBUG ? ('db_error: ' . $e->getMessage()) : 'db_error'); }
    exit;
}

if ($action === 'edit_user') {
    require_csrf();
    $id = $_POST['id'] ?? null;
    $name = trim($_POST['name'] ?? '');
    $age = $_POST['age'] ?? null;
    $email = trim($_POST['email'] ?? '');
    if (!$id) return json_err('id_required', 400);
    if ($name === '') return json_err('name_required', 400);
    if (strlen($name) > 200) return json_err('name_too_long', 400);
    if ($age !== null && $age !== '') {
        if (!is_numeric($age) || intval($age) < 0 || intval($age) > 150) return json_err('invalid_age', 400);
        $age = intval($age);
    } else {
        $age = null;
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return json_err('invalid_email', 400);
    try {
        $stmt = $pdo->prepare('UPDATE users SET name = ?, age = ?, email = ? WHERE id = ?');
        $stmt->execute([$name, $age, $email, $id]);
        log_action($pdo, $me, 'edit_user', $id, 'updated fields');
        json_ok([], 'User updated');
    } catch (PDOException $e) {
        $mapped = map_db_exception($e);
        if ($mapped === 'duplicate_entry') return json_err('duplicate_entry', 400);
        return json_err($DEBUG ? ('db_error: ' . $e->getMessage()) : 'db_error');
    } catch (Exception $e) { return json_err($DEBUG ? ('db_error: ' . $e->getMessage()) : 'db_error'); }
    exit;
}

if ($action === 'delete_user') {
    require_csrf();
    $id = $_POST['id'] ?? null;
    if (!$id) return json_err('id_required', 400);
    try {
        $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$id]);
        log_action($pdo, $me, 'delete_user', $id, 'deleted');
        json_ok([], 'User deleted');
    } catch (Exception $e) { return json_err($DEBUG ? ('db_error: ' . $e->getMessage()) : 'db_error'); }
    exit;
}

if ($action === 'get_logs') {
    try {
        $stmt = $pdo->query('SELECT l.id, u.username AS actor, l.action, t.username AS target, l.details, l.created_at FROM logs l LEFT JOIN users u ON l.actor_user_id = u.id LEFT JOIN users t ON l.target_user_id = t.id ORDER BY l.id DESC LIMIT 500');
        $rows = $stmt->fetchAll();
        json_ok($rows);
    } catch (Exception $e) { json_err('db_error'); }
    exit;
}

json_err('unknown_action', 400);
