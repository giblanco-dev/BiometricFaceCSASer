<?php
declare(strict_types=1);

use Api\Config;
use Api\Session;

require_once __DIR__ . '/../api/Config.php';
require_once __DIR__ . '/../api/Session.php';

Session::start();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supervisor'])) {
    Session::closeSupervisor();
    header('Location: login_supervisor.php');
    exit;
}

// El kiosco solo se cierra con su contraseña
$password = is_string($_POST['pass'] ?? null) ? $_POST['pass'] : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals(Config::get('KIOSCO_PASSWORD'), $password)) {
    Session::closeKiosk();
    header('Location: index.php');
    exit;
}

header('Location: attendance_view.php');
