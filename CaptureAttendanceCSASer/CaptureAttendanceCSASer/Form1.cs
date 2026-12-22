using System;
using System.Data;
using System.Drawing;
using System.IO;
using System.Windows.Forms;
using MySql.Data.MySqlClient;
using DPFP;

namespace CaptureAttendanceTeacher
{
    public partial class Main : CaptureForm
    {
        private DPFP.Template Template;
        private DPFP.Verification.Verification Verificator;
        private string connectionString = "Server=192.168.68.88;Port=3306;Database=ser_vacaciones;Uid=asistencia;Pwd=enl7j2FOhSZD2GtQ;";

        public void Verify(DPFP.Template template)
        {
            Template = template;
            ShowDialog();
        }

        protected override void Init()
        {
            base.Init();
            base.Text = "Verificación de Huella Digital";
            Verificator = new DPFP.Verification.Verification();
            UpdateStatus(0);
        }

        private void UpdateStatus(int FAR)
        {
            SetStatus($"False Accept Rate (FAR) = {FAR}");
        }

        protected override void Process(DPFP.Sample Sample)
        {
            base.Process(Sample);

            DPFP.FeatureSet features = ExtractFeatures(Sample, DPFP.Processing.DataPurpose.Verification);

            if (features != null)
            {
                // Obtener huellas desde MySQL
                DataTable huellasRegistradas = ObtenerHuellasDesdeMySQL();

                if (huellasRegistradas == null || huellasRegistradas.Rows.Count == 0)
                {
                    MakeReport("No hay huellas registradas en la base de datos");
                    return;
                }

                // Comparar con cada huella registrada
                foreach (DataRow row in huellasRegistradas.Rows)
                {
                    try
                    {
                        // Manejo correcto del campo VARBINARY
                        byte[] huellaBytes = (byte[])row["biometric"];
                        string userId = row["ID_Empleado"].ToString();
                        string userName = row["NOMBRE_COMPLETO"].ToString();
                        string puesto = row["Puesto"].ToString();

                        if (huellaBytes == null || huellaBytes.Length == 0)
                        {
                            continue;
                        }

                        using (MemoryStream stream = new MemoryStream(huellaBytes))
                        {
                            DPFP.Template template = new DPFP.Template(stream);
                            DPFP.Verification.Verification.Result result = new DPFP.Verification.Verification.Result();

                            Verificator.Verify(features, template, ref result);
                            UpdateStatus(result.FARAchieved);

                            if (result.Verified)
                            {

                                string mensaje = "";

                                try
                                {
                                    using (var conexion2 = new MySqlConnection(connectionString))
                                    {
                                        string consulta = @"INSERT INTO asistencia_colaborador (id_empleado) VALUES (2);";

                                        using (var comando = new MySqlCommand(consulta, conexion2))
                                        {

                                            conexion2.Open();
                                            comando.ExecuteNonQuery();
                                            mensaje = $"Registro correcto para: {userName} ({puesto})";
                                        }
                                    }
                                }
                                catch (Exception ex)
                                {
                                    mensaje = ($"Error al registrar asistencia: {ex.Message}");
                                }

                                
                                MakeReport(mensaje, true);
                                return;
                                
                            }
                        }
                    }
                    catch (Exception ex)
                    {
                        MakeReport($"Error al verificar huella: {ex.Message}");
                    }
                }

                MakeReport("Huella no reconocida");
            }
        }

        private DataTable ObtenerHuellasDesdeMySQL()
        {
            try
            {
                using (MySqlConnection conexion = new MySqlConnection(connectionString))
                {
                    string consulta = @"SELECT ID_Empleado, NOMBRE_COMPLETO, Puesto, biometric 
                                        FROM colaborador WHERE estatus = 0 AND biometric is not null;";

                    MySqlCommand comando = new MySqlCommand(consulta, conexion);
                    MySqlDataAdapter adaptador = new MySqlDataAdapter(comando);

                    DataTable dt = new DataTable();
                    adaptador.Fill(dt);
                    return dt;
                }
            }
            catch (Exception ex)
            {
                MakeReport($"Error al obtener huellas: {ex.Message}");
                return null;
            }
        }

        private void MakeReport(string message, bool isSuccess = false)
        {
            if (this.InvokeRequired)
            {
                
                this.Invoke(new Action<string, bool>(MakeReport), message, isSuccess);
                return;
            }

            
            txtReport.Text = "";
            txtReport.Text = message + Environment.NewLine + txtReport.Text;
            txtReport.ForeColor = isSuccess ? Color.DarkGreen : Color.DarkRed;
            

            if (isSuccess)
            {
                this.BackColor = Color.LightGreen;
                var timer = new Timer();
                timer.Interval = 1000;
                timer.Tick += (s, e) => { this.BackColor = SystemColors.Control; timer.Stop(); };
                timer.Start();
                
            }
        }

       

        public Main()
        {
            InitializeComponent();
        }
    }
}