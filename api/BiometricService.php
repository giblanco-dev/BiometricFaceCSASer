<?php
declare(strict_types=1);

namespace Api;

require_once __DIR__ . '/AttendanceService.php';

use InvalidArgumentException;
use PDO;
use PDOException;
use Exception;

/** Captura rechazada por calidad o por parecerse demasiado a otro colaborador. */
class BiometricQualityException extends Exception
{
}

/** El colaborador no existe o está dado de baja. */
class EmployeeException extends Exception
{
}

/**
 * Enrola e identifica rostros contra colaborador.face_descriptor.
 *
 * Para 30-35 colaboradores basta comparar contra todos en cada verificación.
 * Los umbrales son un punto de partida: calibrarlos con bitacora_facial.
 */
class BiometricService
{
    // Distancia máxima para aceptar una identidad. El valor usual de este modelo es 0.6;
    // se usa uno más estricto porque registrar a otra persona es peor que pedir otro intento.
    private const MATCH_THRESHOLD = 0.55;

    // Ventaja mínima del mejor candidato sobre el segundo para no confundir a dos personas.
    private const AMBIGUITY_MARGIN = 0.08;

    private const DESCRIPTOR_LENGTH = 128;
    private const MAX_SAMPLES = 20;

    // Distancia máxima entre cada muestra y el promedio; más lejos, la imagen salió
    // movida o el detector tomó otro rostro.
    private const MAX_SAMPLE_DEVIATION = 0.30;

    // Al enrolar, distancia mínima contra cualquier otro colaborador.
    private const ENROLL_COLLISION_DISTANCE = 0.45;

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Guarda el promedio de varias muestras del rostro de un colaborador activo.
     */
    public function enroll(int $employeeId, array $samples): void
    {
        $stmt = $this->db->prepare('SELECT estatus FROM colaborador WHERE ID_Empleado = :id');
        $stmt->execute([':id' => $employeeId]);
        $status = $stmt->fetchColumn();
        if ($status === false) {
            throw new EmployeeException("No existe el colaborador con ID $employeeId.");
        }
        if ((int)$status !== 0) {
            throw new EmployeeException('El colaborador está dado de baja.');
        }

        $descriptor = $this->average(
            $samples,
            'Las muestras capturadas no son consistentes entre sí. Mantenga el rostro quieto, de frente a la cámara y repita la captura.'
        );
        $this->assertNoCollision($employeeId, $descriptor);

        $stmt = $this->db->prepare(
            'UPDATE colaborador SET face_descriptor = :descriptor, face_fecha = NOW() WHERE ID_Empleado = :id'
        );
        $stmt->execute([':descriptor' => json_encode($descriptor, JSON_THROW_ON_ERROR), ':id' => $employeeId]);
    }

    public function reset(int $employeeId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE colaborador SET face_descriptor = NULL, face_fecha = NULL WHERE ID_Empleado = :id'
        );
        $stmt->execute([':id' => $employeeId]);
    }

    /**
     * Identifica el rostro y registra la checada. Regresa null si no hay una coincidencia clara.
     *
     * @return array{userId: int, userName: string, time: string}|null
     */
    public function verifyAndRegister(array $frames, int $movement): ?array
    {
        $descriptor = $this->average(
            $frames,
            'La imagen no fue estable. Mantenga el rostro quieto frente a la cámara e intente nuevamente.'
        );

        $best = null;
        $second = null;
        foreach ($this->enrolledFaces(true) as $face) {
            $face['distance'] = $this->distance($descriptor, $face['descriptor']);
            if ($best === null || $face['distance'] < $best['distance']) {
                $second = $best;
                $best = $face;
            } elseif ($second === null || $face['distance'] < $second['distance']) {
                $second = $face;
            }
        }

        $result = match (true) {
            $best === null || $best['distance'] >= self::MATCH_THRESHOLD => 'NO_COINCIDE',
            $second !== null && $second['distance'] - $best['distance'] < self::AMBIGUITY_MARGIN => 'AMBIGUO',
            default => 'COINCIDE',
        };
        $this->log($movement, $result, count($frames), $best, $second);

        if ($result !== 'COINCIDE') {
            return null;
        }

        $time = (new AttendanceService($this->db))->register($best['id'], $best['name'], $movement);

        return ['userId' => $best['id'], 'userName' => $best['name'], 'time' => $time];
    }

    /**
     * Valida las muestras y regresa su promedio, que reduce el ruido de una sola imagen.
     *
     * @return array<int, float>
     */
    private function average(array $samples, string $unstableMessage): array
    {
        $count = count($samples);
        if ($count === 0 || $count > self::MAX_SAMPLES) {
            throw new InvalidArgumentException('Número de muestras faciales inválido.');
        }

        $average = array_fill(0, self::DESCRIPTOR_LENGTH, 0.0);
        foreach ($samples as $sample) {
            if (!is_array($sample) || !array_is_list($sample) || count($sample) !== self::DESCRIPTOR_LENGTH) {
                throw new InvalidArgumentException('Las muestras faciales deben tener 128 valores.');
            }
            foreach ($sample as $i => $value) {
                if (!is_int($value) && !is_float($value)) {
                    throw new InvalidArgumentException('Las muestras faciales contienen valores no numéricos.');
                }
                $average[$i] += $value / $count;
            }
        }

        foreach ($samples as $sample) {
            if ($this->distance($sample, $average) > self::MAX_SAMPLE_DEVIATION) {
                throw new BiometricQualityException($unstableMessage);
            }
        }

        return $average;
    }

    private function assertNoCollision(int $employeeId, array $descriptor): void
    {
        // Incluye las bajas: si una persona reingresa con otro ID hay que eliminar su rostro anterior
        foreach ($this->enrolledFaces(false) as $face) {
            if ($face['id'] !== $employeeId
                && $this->distance($descriptor, $face['descriptor']) < self::ENROLL_COLLISION_DISTANCE) {
                throw new BiometricQualityException(
                    "El rostro capturado es muy parecido al de {$face['name']} (ID: {$face['id']}). "
                    . 'Verifique que eligió al colaborador correcto y repita la captura con buena iluminación. '
                    . "Si el aviso continúa, elimine y vuelva a enrolar el rostro de {$face['name']}."
                );
            }
        }
    }

    /**
     * @return array<int, array{id: int, name: string, descriptor: array<int, float>}>
     */
    private function enrolledFaces(bool $onlyActive): array
    {
        $rows = $this->db->query(
            'SELECT ID_Empleado, NOMBRE_COMPLETO, face_descriptor FROM colaborador
              WHERE face_descriptor IS NOT NULL' . ($onlyActive ? ' AND estatus = 0' : '')
        );

        $faces = [];
        foreach ($rows as $row) {
            $descriptor = json_decode($row['face_descriptor'], true);
            // Un registro dañado no debe impedir identificar al resto
            if (!is_array($descriptor) || count($descriptor) !== self::DESCRIPTOR_LENGTH) {
                error_log("BiometricFaceCSASer: face_descriptor dañado en el colaborador {$row['ID_Empleado']}");
                continue;
            }
            $faces[] = [
                'id' => (int)$row['ID_Empleado'],
                'name' => trim((string)$row['NOMBRE_COMPLETO']),
                'descriptor' => $descriptor,
            ];
        }

        return $faces;
    }

    private function distance(array $a, array $b): float
    {
        $sum = 0.0;
        foreach ($a as $i => $value) {
            $sum += ($value - $b[$i]) ** 2;
        }

        return sqrt($sum);
    }

    /** Un fallo de la bitácora no debe impedir el registro de asistencia. */
    private function log(int $movement, string $result, int $frames, ?array $best, ?array $second): void
    {
        try {
            $this->db->prepare(
                'INSERT INTO bitacora_facial
                    (tipo_movimiento, resultado, cuadros, mejor_empleado, mejor_distancia, segundo_empleado, segunda_distancia)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $movement,
                $result,
                $frames,
                $best['id'] ?? null,
                $best === null ? null : round(min($best['distance'], 99), 4),
                $second['id'] ?? null,
                $second === null ? null : round(min($second['distance'], 99), 4),
            ]);
        } catch (PDOException $e) {
            error_log('BiometricFaceCSASer: bitacora_facial: ' . $e->getMessage());
        }
    }
}
