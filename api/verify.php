<?php
declare(strict_types=1);

namespace Api;

require_once __DIR__ . '/bootstrap.php';

requireMethod('POST');
requireKiosk();

$input = jsonInput();
$descriptors = $input['descriptors'] ?? null;
$inOut = $input['inOut'] ?? null;
$movement = is_string($inOut) ? (AttendanceService::MOVEMENTS[$inOut] ?? null) : null;
if (!is_array($descriptors) || $movement === null) {
    respond(['error' => 'Se requieren las muestras faciales y un movimiento válido'], 400);
}

try {
    $match = (new BiometricService((new Database())->getConnection()))->verifyAndRegister($descriptors, $movement);
    if ($match === null) {
        respond(['error' => 'Rostro no reconocido. Intente de nuevo.'], 401);
    }
    respond(['success' => true] + $match);
} catch (AttendanceException $e) {
    respond(['error' => $e->getMessage(), 'warning' => true], $e->duplicate ? 409 : 422);
} catch (BiometricQualityException $e) {
    respond(['error' => $e->getMessage(), 'warning' => true], 422);
} catch (\InvalidArgumentException $e) {
    respond(['error' => $e->getMessage()], 400);
} catch (\Throwable $e) {
    respondServerError($e);
}
