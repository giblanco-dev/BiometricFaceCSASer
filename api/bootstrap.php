<?php
declare(strict_types=1);

// Base común de los endpoints JSON: carga de clases, acceso y lectura de la petición.

namespace Api;

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Session.php';
require_once __DIR__ . '/BiometricService.php';

use Throwable;

header('Content-Type: application/json; charset=utf-8');

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}

/** Respuesta a un error no previsto: el detalle va al log, no al navegador. */
function respondServerError(Throwable $e): never
{
    error_log('BiometricFaceCSASer: ' . $e->getMessage());
    respond(['error' => 'Error de servidor. Avise a Sistemas si el problema continúa.'], 500);
}

function requireMethod(string $method): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        respond(['error' => 'Método no permitido'], 405);
    }
}

function requireKiosk(): void
{
    Session::start();
    if (!Session::isKiosk()) {
        respond(['error' => 'El registro de asistencia está cerrado. Vuelva a abrirlo con la contraseña del kiosco.'], 403);
    }
}

function requireSupervisor(): void
{
    Session::start();
    if (!Session::isSupervisor()) {
        respond(['error' => 'La sesión de supervisor terminó. Inicie sesión de nuevo.', 'sessionExpired' => true], 403);
    }
}

function jsonInput(): array
{
    $input = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($input)) {
        respond(['error' => 'Petición inválida'], 400);
    }

    return $input;
}
