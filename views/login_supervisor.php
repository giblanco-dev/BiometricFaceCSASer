<?php
declare(strict_types=1);

use Api\Database;
use Api\Session;

require_once __DIR__ . '/../api/Database.php';
require_once __DIR__ . '/../api/Session.php';

Session::start();
if (Session::isSupervisor()) {
    header('Location: enroll_list_view.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = is_string($_POST['user'] ?? null) ? $_POST['user'] : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    try {
        // Mismas cuentas que Ser-RH (contraseña en texto plano); puesto 7 = Supervisor
        $stmt = (new Database())->getConnection()->prepare(
            "SELECT ID_Empleado, NOMBRE_COMPLETO, pass FROM colaborador WHERE User = ? AND estatus = 0 AND Puesto = '7'"
        );
        $stmt->execute([$user]);
        $rows = $stmt->fetchAll();
        if (count($rows) === 1 && (string)$rows[0]['pass'] !== '' && hash_equals((string)$rows[0]['pass'], $password)) {
            Session::openSupervisor((int)$rows[0]['ID_Empleado'], (string)$rows[0]['NOMBRE_COMPLETO']);
            header('Location: enroll_list_view.php');
            exit;
        }
        $error = 'Datos incorrectos o usuario sin permiso de supervisor';
    } catch (Throwable $e) {
        error_log('BiometricFaceCSASer: ' . $e->getMessage());
        $error = 'No se pudo consultar la base de datos. Avise a Sistemas.';
    }
}

$heading = 'Enrolamiento facial: acceso de supervisor';
$withUser = true;
require __DIR__ . '/partials/login.php';
