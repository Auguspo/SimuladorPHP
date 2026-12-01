<?php

if (!function_exists('start_secure_session')) {
    /**
     * Inicia la sesión con cookies HttpOnly y SameSite=Lax (mitiga CSRF por
     * formularios cross-site) y Secure cuando la petición es HTTPS.
     */
    function start_secure_session(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'secure' => $https,
            'samesite' => 'Lax',
        ]);

        session_start();
    }
}
