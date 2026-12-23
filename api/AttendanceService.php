<?php
declare(strict_types=1);

namespace Api;

use PDO;
use PDOException;
use Exception;

/** Checada rechazada por las reglas de asistencia. */
class AttendanceException extends Exception
{
    public function __construct(string $message, public readonly bool $duplicate = false)
    {
        parent::__construct($message);
    }
}

/**
 * Registra checadas faciales en asistencia_colaborador (base de Ser-RH).
 *
 * El programa de huella (CaptureAttendanceCSASerV2/.../AttendanceService.cs) escribe en la
 * misma tabla con estas mismas reglas: si cambia una, cambiar ambas. Aún no hay
 * horarios ni tolerancias: solo se guarda la hora del servidor de base de datos.
 */
class AttendanceService
{
    public const MOVEMENTS = [
        'Entrada' => 1,
        'Salida' => 2,
        'Salida Comida' => 3,
        'Regreso Comida' => 4,
    ];

    private const LUNCH_OUT = 3;
    private const LUNCH_IN = 4;

    public function __construct(private readonly PDO $db)
    {
    }

    /** Regresa la hora registrada (HH:MM:SS). */
    public function register(int $employeeId, string $name, int $movement): string
    {
        if ($movement === self::LUNCH_IN && !$this->mayHaveLeftForLunch($employeeId)) {
            throw new AttendanceException("$name: no hay una Salida Comida registrada hoy. Regístrela primero.");
        }

        try {
            $this->db->prepare(
                "INSERT INTO asistencia_colaborador (id_empleado, fecha_registro, horario, tipo_movimiento, origen)
                 VALUES (?, CURDATE(), CURTIME(), ?, 'FACIAL')"
            )->execute([$employeeId, $movement]);
        } catch (PDOException $e) {
            // 1062: ya existe ese tipo de movimiento hoy (uq_empleado_fecha_tipo)
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
            $label = array_search($movement, self::MOVEMENTS, true);
            throw new AttendanceException("$name: ya registró '$label' el día de hoy.", true);
        }

        $stmt = $this->db->prepare('SELECT horario FROM asistencia_colaborador WHERE id_asis = ?');
        $stmt->execute([$this->db->lastInsertId()]);

        return (string)$stmt->fetchColumn();
    }

    /**
     * Hay Salida Comida, o bien checadas sin tipo (de la versión anterior del programa de
     * huella) que podrían serlo: se acepta si ya hay al menos dos movimientos (entrada y otro más).
     */
    private function mayHaveLeftForLunch(int $employeeId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COALESCE(SUM(tipo_movimiento = ' . self::LUNCH_OUT . '), 0) AS lunch,
                    COALESCE(SUM(tipo_movimiento IS NULL), 0) AS untyped,
                    COUNT(*) AS total
               FROM asistencia_colaborador
              WHERE id_empleado = ? AND fecha_registro = CURDATE()'
        );
        $stmt->execute([$employeeId]);
        $checks = $stmt->fetch();

        return $checks['lunch'] > 0 || ($checks['untyped'] > 0 && $checks['total'] >= 2);
    }
}
