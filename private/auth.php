<?php
require_once __DIR__ . '/session.php';
start_secure_session();

if (!isset($_SESSION['user_id'])) {
    header('Location: /login');
    exit;
}

// Releer estado y rol en cada request: si un master bloquea a un usuario o le cambia
// el rol, el cambio tiene efecto inmediato y no recién cuando esa persona cierra sesión.
if (function_exists('db')) {
    try {
        $authStmt = db()->prepare('SELECT role, is_active FROM users WHERE id = :id');
        $authStmt->execute([':id' => (int) $_SESSION['user_id']]);
        $authUser = $authStmt->fetch(PDO::FETCH_ASSOC);

        if (!$authUser || (int) $authUser['is_active'] !== 1) {
            $_SESSION = [];
            session_destroy();
            header('Location: /login');
            exit;
        }
        $_SESSION['role'] = $authUser['role'];
    } catch (Throwable $e) {
        // Si la base no responde se mantiene la sesión; cada endpoint maneja su propio error.
        error_log('auth.php: no se pudo verificar el usuario: ' . $e->getMessage());
    }
}
