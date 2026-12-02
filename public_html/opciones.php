<?php

require_once __DIR__ . '/bootstrap.php';
require_once PROJECT_ROOT . '/private/auth.php';
require_once PROJECT_ROOT . '/src/controllers/UserController.php';

$userController = new UserController();
$currentUserId = (int)($_SESSION['user_id'] ?? 0);
$currentUserRole = $_SESSION['role'] ?? 'visualizador';

$successMessage = null;
$errorMessage = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $result = $userController->handleProfileUpdate();
        if ($result['ok']) {
            $successMessage = $result['message'];
        } else {
            $errorMessage = $result['error'];
        }
    } elseif ($action === 'update_password') {
        $result = $userController->handleUpdatePassword();
        if ($result['ok']) {
            $successMessage = $result['message'];
        } else {
            $errorMessage = $result['error'];
        }
    } elseif ($action === 'create_user') {
        $result = $userController->handleCreateUser();
        if ($result['ok']) {
            $successMessage = $result['message'];
        } else {
            $errorMessage = $result['error'];
        }
    } elseif ($action === 'update_role') {
        $result = $userController->handleUpdateRole();
        if ($result['ok']) {
            $successMessage = $result['message'];
        } else {
            $errorMessage = $result['error'];
        }
    } elseif ($action === 'toggle_status') {
        $result = $userController->handleToggleStatus();
        if ($result['ok']) {
            $successMessage = $result['message'];
        } else {
            $errorMessage = $result['error'];
        }
    } elseif ($action === 'reset_password') {
        $result = $userController->handleResetPassword();
        if ($result['ok']) {
            $successMessage = $result['message'];
        } else {
            $errorMessage = $result['error'];
        }
    } elseif ($action === 'update_rules' || $action === 'save_checklist') {
        $settingsController = new App\Controllers\SettingsController();
        $result = $action === 'update_rules'
            ? $settingsController->handleUpdateRules()
            : $settingsController->handleSaveChecklist();
        if ($result['ok']) {
            $successMessage = $result['message'];
        } else {
            $errorMessage = $result['error'];
        }
    } elseif ($action === 'update_settings') {
        $result = $userController->handleUpdateSettings();
        if ($result['ok']) {
            $successMessage = $result['message'];
        } else {
            $errorMessage = $result['error'];
        }
    }
}

$currentUserData = $userController->getCurrentUser($currentUserId);
$systemSettings = $userController->getSettings();
$allUsersList = [];
if ($currentUserRole !== 'visualizador') {
    $allUsersList = $userController->getAllUsers();
}

$driverProfiles = [];
$driverCriteria = [];
$driverCalificaciones = [];
if ($currentUserRole !== 'visualizador') {
    $profileModel = new App\Models\DriverProfileModel();
    try {
        $driverProfiles = $profileModel->getAll();
    } catch (Throwable $e) {
        // Tabla aún no migrada; se muestra vacía hasta ejecutar las migraciones
        $driverProfiles = [];
    }
    $driverCriteria = $profileModel->getCriteria();
    $driverCalificaciones = $profileModel->getCalificaciones();
}

$rulesData = [];
if (in_array($currentUserRole, ['master', 'instructor'], true)) {
    try {
        $rulesData = (new App\Controllers\SettingsController())->viewData();
    } catch (Throwable $e) {
        error_log($e->getMessage());
    }
}
$activeTab = in_array($_POST['action'] ?? '', ['update_rules'], true) ? 'rulesTab'
    : (($_POST['action'] ?? '') === 'save_checklist' ? 'checklistTab' : (in_array($_GET['tab'] ?? '', ['rulesTab', 'checklistTab', 'profilesTab', 'usersTab'], true) ? $_GET['tab'] : ''));

require_once PROJECT_ROOT . '/src/views/opciones.html';
