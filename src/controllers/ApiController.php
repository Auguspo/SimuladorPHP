<?php

namespace App\Controllers;

abstract class ApiController
{
    protected function jsonResponse(int $statusCode, array $payload): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    protected function requireMethod(string $method): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== $method) {
            $this->jsonResponse(405, ['ok' => false, 'error' => 'Metodo no permitido']);
        }
    }

    /**
     * Exige que la sesión tenga uno de los roles indicados.
     * No confundir con estar autenticado (eso lo resuelve private/auth.php).
     */
    protected function requireRole(array $roles): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $role = $_SESSION['role'] ?? '';
        if (!in_array($role, $roles, true)) {
            $this->jsonResponse(403, ['ok' => false, 'error' => 'No autorizado para realizar esta acción']);
        }
    }
}
