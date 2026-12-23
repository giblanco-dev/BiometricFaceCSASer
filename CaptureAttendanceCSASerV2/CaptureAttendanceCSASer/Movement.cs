namespace CaptureAttendanceCSASer
{
    /// <summary>
    /// Valores de asistencia_colaborador.tipo_movimiento. Son los mismos del registro
    /// facial (api/AttendanceService.php) y del reporte de Ser-RH.
    /// </summary>
    public enum Movement
    {
        Entrada = 1,
        Salida = 2,
        SalidaComida = 3,
        RegresoComida = 4
    }

    public static class MovementText
    {
        public static string Name(Movement movement)
        {
            switch (movement)
            {
                case Movement.SalidaComida: return "Salida a comer";
                case Movement.RegresoComida: return "Regreso de comer";
                default: return movement.ToString();
            }
        }

        public static string Registered(Movement movement)
        {
            return Name(movement) + (movement == Movement.RegresoComida ? " registrado" : " registrada");
        }
    }
}
