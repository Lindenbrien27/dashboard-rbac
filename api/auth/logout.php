<?php
/**
 * Destroys the current session and returns the user to the login page.
 */

session_start();

// Clear session variables, then the session cookie, then the session itself.
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

header('Location: /dashboard_project/index.php');
exit;
