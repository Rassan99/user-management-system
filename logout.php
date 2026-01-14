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
session_unset();
session_destroy();
header('Location: index.php');
exit;
