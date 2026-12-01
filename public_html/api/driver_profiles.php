<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';
require_once PROJECT_ROOT . '/private/auth.php';

use App\Controllers\DriverProfileController;

$controller = new DriverProfileController();

$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($method === 'GET') {
    $controller->getAll();
} elseif ($method === 'POST' && $id > 0) {
    $override = strtoupper($_POST['_method'] ?? $_GET['_method'] ?? '');
    if ($override === 'DELETE') {
        $controller->delete($id);
    } else {
        $controller->update($id);
    }
} elseif ($method === 'DELETE' && $id > 0) {
    $controller->delete($id);
} elseif ($method === 'POST') {
    $controller->create();
} else {
    $controller->jsonResponse(405, ['ok' => false, 'error' => 'Método no permitido']);
}
