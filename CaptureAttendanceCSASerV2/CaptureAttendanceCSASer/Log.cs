using System;
using System.IO;

namespace CaptureAttendanceCSASer
{
    /// <summary>
    /// Detalle técnico de los errores, que en pantalla solo se avisan en lenguaje sencillo.
    /// Archivo: %LOCALAPPDATA%\AsistenciaHuellaSER\errores.log
    /// </summary>
    public static class Log
    {
        private static readonly object Sync = new object();

        public static void Error(Exception error)
        {
            try
            {
                var folder = Path.Combine(
                    Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "AsistenciaHuellaSER");
                lock (Sync)
                {
                    Directory.CreateDirectory(folder);
                    File.AppendAllText(
                        Path.Combine(folder, "errores.log"),
                        DateTime.Now.ToString("yyyy-MM-dd HH:mm:ss") + " " + error + Environment.NewLine);
                }
            }
            catch (Exception)
            {
                // Sin permiso o sin espacio para la bitácora: no debe detener las checadas
            }
        }
    }
}
