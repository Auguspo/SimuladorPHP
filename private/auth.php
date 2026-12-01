<?php
require_once __DIR__ . '/session.php';
start_secure_session();

if (!isset($_SESSION['user_id'])) {
    header('Location: /login');
    exit;
}
