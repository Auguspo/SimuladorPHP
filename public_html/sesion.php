<?php
require_once __DIR__ . '/bootstrap.php';
require_once PROJECT_ROOT . '/private/auth.php';

use App\Controllers\PageController;
use App\Models\SessionModel;

$rawId = isset($_GET['id']) ? trim((string) $_GET['id']) : '';
$ver = isset($_GET['ver']) ? (string) $_GET['ver'] : '';
$sessionId = ctype_digit($rawId) && strlen($rawId) <= 10 ? (int) $rawId : 0;

// El id puede ser el interno (numérico) o el external_id del dispositivo (hexadecimal).
// Antes se casteaba a int y "6750A1B2..." abría la sesión interna 6750, que es de otro conductor.
// Ahora se resuelve el id real y se redirige a la URL canónica con el id interno.
// Un id interno nunca tiene más de 10 dígitos; uno más largo es un external_id que salió solo con números.
if ($rawId !== '' && (!ctype_digit($rawId) || strlen($rawId) > 10)) {
    $resolved = (new SessionModel())->getByIdOrExternal($rawId);
    if ($resolved === null) {
        $sessionId = 0; // la vista muestra "sesión no encontrada"
    } else {
        $target = '/sesion/' . (int) $resolved['id'] . ($ver === 'perfil' ? '/perfil' : '');
        header('Location: ' . $target, true, 301);
        exit;
    }
}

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
