<?php
declare(strict_types=1);

namespace Api;

require_once __DIR__ . '/bootstrap.php';

requireMethod('POST');
requireSupervisor();

$employeeId = filter_var(jsonInput()['userId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$employeeId) {
    respond(['error' => 'Se requiere un ID de colaborador válido'], 400);
}

try {
    (new BiometricService((new Database())->getConnection()))->reset($employeeId);
    respond(['success' => true]);
} catch (\Throwable $e) {
    respondServerError($e);
}
