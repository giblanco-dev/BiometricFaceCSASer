<?php
declare(strict_types=1);

use Api\Config;
use Api\Session;

require_once __DIR__ . '/../api/Config.php';
require_once __DIR__ . '/../api/Session.php';

Session::start();
if (Session::isKiosk()) {
    header('Location: attendance_view.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (hash_equals(Config::get('KIOSCO_PASSWORD'), $password)) {
        Session::openKiosk();
        header('Location: attendance_view.php');
        exit;
    }
    $error = 'Contraseña incorrecta';
}

$heading = 'Ingrese la contraseña para abrir el registro de asistencia';
$withUser = false;
require __DIR__ . '/partials/login.php';
