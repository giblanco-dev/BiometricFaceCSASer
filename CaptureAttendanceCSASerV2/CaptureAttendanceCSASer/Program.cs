using System;
using System.Threading;
using System.Windows.Forms;

namespace CaptureAttendanceCSASer
{
    internal static class Program
    {
        /// <summary>
        /// Punto de entrada principal para la aplicación.
        /// </summary>
        [STAThread]
        static void Main()
        {
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);

            // Dos ventanas abiertas se disputarían el lector
            using (var single = new Mutex(true, "AsistenciaHuellaSER", out var first))
            {
                if (!first)
                {
                    MessageBox.Show("El registro de asistencia ya está abierto.", "SER",
                        MessageBoxButtons.OK, MessageBoxIcon.Information);
                    return;
                }
                Application.Run(new KioskForm());
                GC.KeepAlive(single);
            }
        }
    }
}
