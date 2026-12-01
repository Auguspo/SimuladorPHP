<?php
require_once __DIR__ . '/bootstrap.php';
require_once PROJECT_ROOT . '/private/auth.php';

use App\Controllers\PageController;

$sessionId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$ver = isset($_GET['ver']) ? (string) $_GET['ver'] : '';

// Rutas canónicas:
//   /sesion/{id}         -> detalle de la sesión
//   /sesion/{id}/perfil  -> perfil de conductor
// Las variantes con query string (/sesion?id=X, /sesion?id=X&ver=perfil)
// redirigen una sola vez para que exista una única URL por vista.
if ($sessionId > 0) {
    $requestPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);

    if ($ver === 'perfil') {
        if (!preg_match('#/sesion/[0-9]+/perfil/?$#', $requestPath)) {
            header('Location: /sesion/' . $sessionId . '/perfil', true, 301);
            exit;
        }
    } elseif (!preg_match('#/sesion/[^/]+/?$#', $requestPath)) {
        header('Location: /sesion/' . $sessionId, true, 301);
        exit;
    }
}

$controller = new PageController();
$controller->sesion($sessionId, $ver);
