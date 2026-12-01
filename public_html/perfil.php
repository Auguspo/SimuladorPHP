<?php
require_once __DIR__ . '/bootstrap.php';
require_once PROJECT_ROOT . '/private/auth.php';

/**
 * Compatibilidad con enlaces antiguos (/perfil?session_id=X).
 * La única ruta que renderiza el perfil es /sesion/{id}/perfil.
 */
$sessionId = isset($_GET['session_id']) ? (int) $_GET['session_id'] : 0;

if ($sessionId <= 0) {
    header('Location: /', true, 302);
    exit;
}

header('Location: /sesion/' . $sessionId . '/perfil', true, 301);
exit;
