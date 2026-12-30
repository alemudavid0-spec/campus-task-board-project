<?php
require_once __DIR__ . '/config/db.php';

session_unset();
session_destroy();

if (ini_get('session.use_cookies')) {
    $cookieParams = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $cookieParams['path'] ?? '/',
        $cookieParams['domain'] ?? '',
        (bool) ($cookieParams['secure'] ?? false),
        (bool) ($cookieParams['httponly'] ?? true)
    );
}

header('Location: ' . url('login.php?logged_out=1'));
exit;
