<?php
declare(strict_types=1);

namespace Api;

require_once __DIR__ . '/bootstrap.php';

requireMethod('POST');
requireSupervisor();

$input = jsonInput();
$employeeId = filter_var($input['userId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$descriptors = $input['descriptors'] ?? null;
if (!$employeeId || !is_array($descriptors)) {
    respond(['error' => 'Se requiere un ID de colaborador válido y sus muestras faciales'], 400);
}

try {
    (new BiometricService((new Database())->getConnection()))->enroll($employeeId, $descriptors);
    respond(['success' => true]);
} catch (BiometricQualityException | EmployeeException $e) {
    respond(['error' => $e->getMessage()], 422);
} catch (\InvalidArgumentException $e) {
    respond(['error' => $e->getMessage()], 400);
} catch (\Throwable $e) {
    respondServerError($e);
}
