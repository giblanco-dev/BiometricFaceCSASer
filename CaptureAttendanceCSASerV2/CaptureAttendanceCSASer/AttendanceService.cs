using System;
using System.Collections.Generic;
using System.Configuration;
using MySql.Data.MySqlClient;

namespace CaptureAttendanceCSASer
{
    /// <summary>Checada rechazada por las reglas de asistencia. El mensaje se muestra tal cual.</summary>
    public class AttendanceException : Exception
    {
        public AttendanceException(string message) : base(message)
        {
        }
    }

    public class Employee
    {
        public int Id;
        public string Name;
        public byte[] Fingerprint;
    }

    /// <summary>
    /// Lee las huellas y registra las checadas en ser_rh.
    ///
    /// Aplica las mismas reglas que el registro facial (api/AttendanceService.php):
    /// si cambia una, cambiar ambas. La fecha y la hora son las del servidor de base de datos.
    /// </summary>
    public class AttendanceService
    {
        private const int DuplicateKey = 1062;

        public void CheckConnection()
        {
            using (Open())
            {
            }
        }

        /// <summary>
        /// Colaboradores activos con huella. Se consulta en cada checada para que una
        /// baja o una huella nueva cuenten de inmediato.
        /// </summary>
        public List<Employee> ActiveEmployees()
        {
            var employees = new List<Employee>();
            using (var connection = Open())
            using (var command = new MySqlCommand(
                @"SELECT ID_Empleado, NOMBRE_COMPLETO, biometric
                    FROM colaborador
                   WHERE estatus = 0 AND biometric IS NOT NULL AND LENGTH(biometric) > 0", connection))
            using (var reader = command.ExecuteReader())
            {
                while (reader.Read())
                {
                    employees.Add(new Employee
                    {
                        Id = Convert.ToInt32(reader["ID_Empleado"]),
                        Name = Convert.ToString(reader["NOMBRE_COMPLETO"]).Trim(),
                        Fingerprint = (byte[])reader["biometric"]
                    });
                }
            }
            return employees;
        }

        /// <summary>Registra la checada y regresa la hora guardada.</summary>
        public TimeSpan Register(Employee employee, Movement movement)
        {
            using (var connection = Open())
            {
                if (movement == Movement.RegresoComida && !MayHaveLeftForLunch(connection, employee.Id))
                {
                    throw new AttendanceException(
                        employee.Name + ": no hay una Salida a comer registrada hoy. Regístrela primero.");
                }

                long id;
                // El estatus se vuelve a exigir aquí: nunca se guarda una checada de una baja.
                using (var command = new MySqlCommand(
                    @"INSERT INTO asistencia_colaborador (id_empleado, fecha_registro, horario, tipo_movimiento, origen)
                      SELECT ID_Empleado, CURDATE(), CURTIME(), @movimiento, 'HUELLA'
                        FROM colaborador
                       WHERE ID_Empleado = @id AND estatus = 0", connection))
                {
                    command.Parameters.AddWithValue("@movimiento", (int)movement);
                    command.Parameters.AddWithValue("@id", employee.Id);
                    try
                    {
                        if (command.ExecuteNonQuery() == 0)
                        {
                            throw new AttendanceException(employee.Name + ": no está activo. Avise a su supervisor.");
                        }
                    }
                    catch (MySqlException e) when (e.Number == DuplicateKey)
                    {
                        // uq_empleado_fecha_tipo: ya existe ese movimiento hoy, por huella o por rostro
                        throw new AttendanceException(
                            employee.Name + ": ya registró '" + MovementText.Name(movement) + "' el día de hoy.");
                    }
                    id = command.LastInsertedId;
                }

                using (var command = new MySqlCommand(
                    "SELECT horario FROM asistencia_colaborador WHERE id_asis = @id", connection))
                {
                    command.Parameters.AddWithValue("@id", id);
                    return (TimeSpan)command.ExecuteScalar();
                }
            }
        }

        /// <summary>
        /// Hay Salida a comer, o bien checadas sin tipo (de la versión anterior de este
        /// programa) que podrían serlo: se acepta si ya hay al menos dos movimientos.
        /// </summary>
        private static bool MayHaveLeftForLunch(MySqlConnection connection, int employeeId)
        {
            using (var command = new MySqlCommand(
                @"SELECT COALESCE(SUM(tipo_movimiento = 3), 0) AS lunch,
                         COALESCE(SUM(tipo_movimiento IS NULL), 0) AS untyped,
                         COUNT(*) AS total
                    FROM asistencia_colaborador
                   WHERE id_empleado = @id AND fecha_registro = CURDATE()", connection))
            {
                command.Parameters.AddWithValue("@id", employeeId);
                using (var reader = command.ExecuteReader())
                {
                    reader.Read();
                    return Convert.ToInt32(reader["lunch"]) > 0
                        || (Convert.ToInt32(reader["untyped"]) > 0 && Convert.ToInt32(reader["total"]) >= 2);
                }
            }
        }

        private static MySqlConnection Open()
        {
            // Los datos de conexión están en conexion.config, junto al programa y fuera de git.
            var settings = ConfigurationManager.ConnectionStrings["SerRh"];
            if (settings == null)
            {
                throw new ConfigurationErrorsException("Falta la conexión SerRh en conexion.config.");
            }

            var connection = new MySqlConnection(settings.ConnectionString);
            try
            {
                connection.Open();
                return connection;
            }
            catch
            {
                connection.Dispose();
                throw;
            }
        }
    }
}
