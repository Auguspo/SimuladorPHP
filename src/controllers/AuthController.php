<?php

if (!defined('PROJECT_ROOT')) {
    $local_bootstrap = dirname(__DIR__, 2) . '/public_html/bootstrap.php';
    $deploy_bootstrap = dirname(__DIR__, 2) . '/bootstrap.php';
    if (file_exists($local_bootstrap)) {
        require_once $local_bootstrap;
    } else {
        require_once $deploy_bootstrap;
    }
}
require_once PROJECT_ROOT . '/private/db.php';
require_once PROJECT_ROOT . '/private/session.php';

class AuthController {
    public function login() {
        start_secure_session();
        
        if (isset($_SESSION['user_id'])) {
            header('Location: /');
            exit;
        }

        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name = trim($_POST['name'] ?? '');
            $password = $_POST['password'] ?? '';

            if ($name !== '' && $password !== '') {
                $pdo = db();
                $stmt = $pdo->prepare('SELECT id, name, first_name, last_name, password_hash, role, is_active FROM users WHERE name = :name');
                $stmt->execute(['name' => $name]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user && password_verify($password, $user['password_hash'])) {
                    if (empty($user['is_active'])) {
                        $error = 'Tu cuenta se encuentra bloqueada o desactivada. Contacta a un administrador.';
                    } else {
                        // Evita fijación de sesión: nuevo ID al autenticarse.
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = (int)$user['id'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['name'] = $user['name'];
                        $_SESSION['first_name'] = $user['first_name'] ?: $user['name'];
                        $_SESSION['last_name'] = $user['last_name'] ?: '';
                        
                        header('Location: /');
                        exit;
                    }
                } else {
                    $error = 'Credenciales inválidas';
                }
            } else {
                $error = 'Por favor complete todos los campos';
            }
        }

        require PROJECT_ROOT . '/src/views/login.html';
    }

    public function logout() {
        start_secure_session();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool) $params['secure'], (bool) $params['httponly']);
        }
        session_destroy();
        header('Location: /login');
        exit;
    }
}
