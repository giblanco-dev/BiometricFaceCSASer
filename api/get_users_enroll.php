<?php
declare(strict_types=1);

namespace Api;

require_once __DIR__ . '/bootstrap.php';

requireMethod('GET');
requireSupervisor();

$search = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';

try {
    $stmt = (new Database())->getConnection()->prepare(
        "SELECT c.ID_Empleado AS id,
                c.NOMBRE_COMPLETO AS nombre,
                p.descrip_puesto AS puesto,
                c.biometric IS NOT NULL AS huella,
                c.face_descriptor IS NOT NULL AS rostro,
                DATE_FORMAT(c.face_fecha, '%d/%m/%Y') AS rostro_fecha,
                c.estatus = 0 AS activo
           FROM colaborador c
           LEFT JOIN puesto p ON p.id_puesto = c.Puesto
          WHERE c.NOMBRE_COMPLETO LIKE :nombre OR p.descrip_puesto LIKE :puesto OR c.ID_Empleado = :id
          ORDER BY c.estatus, c.NOMBRE_COMPLETO"
    );
    $stmt->execute([':nombre' => "%$search%", ':puesto' => "%$search%", ':id' => ctype_digit($search) ? (int)$search : 0]);
    respond(['success' => true, 'data' => $stmt->fetchAll()]);
} catch (\Throwable $e) {
    respondServerError($e);
}
