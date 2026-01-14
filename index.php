<?php
if (PHP_VERSION_ID >= 70300) {
  $host = $_SERVER['HTTP_HOST'] ?? '';
  $cookieDomain = preg_replace('/:\\d+$/', '', $host);
  session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => $cookieDomain,
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
  ]);
} else {
  $host = $_SERVER['HTTP_HOST'] ?? '';
  $cookieDomain = preg_replace('/:\\d+$/', '', $host);
  session_set_cookie_params(0, '/', $cookieDomain, (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'), true);
}
session_start();
if (isset($_SESSION['user_id'])) {
  header('Location: users.php');
  exit;
}
if (empty($_SESSION['csrf_token'])) {
  try { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); } catch (Exception $e) { $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32)); }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Login - User Management</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <div class="container">
    <h1>Login</h1>
    <form id="loginForm">
      <label>Username</label>
      <input type="text" name="username" id="username" required>
      <label>Password</label>
      <input type="password" name="password" id="password" required>
      <button type="submit">Login</button>
    </form>
    <div id="message" class="message"></div>
  </div>

  <script src="assets/js/app.js"></script>
  <script>window.CSRF_TOKEN = <?php echo json_encode($_SESSION['csrf_token']); ?>;</script>
  <script>
    document.getElementById('loginForm').addEventListener('submit', function(e) {
      e.preventDefault();
      const username = document.getElementById('username').value;
      const password = document.getElementById('password').value;
      apiLogin({ username, password }).then(res => {
        if (res.success) {
          window.location = window.location.origin + '/users.php';
        } else {
          document.getElementById('message').textContent = res.message || 'Login failed';
        }
      }).catch(err => {
        document.getElementById('message').textContent = 'Network or server error';
      });
    });
  </script>
</body>
</html>
