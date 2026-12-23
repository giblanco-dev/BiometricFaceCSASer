using System;
using System.Collections.Generic;
using System.IO;
using DPFP.Capture;

namespace CaptureAttendanceCSASer
{
    /// <summary>
    /// Lector DigitalPersona. Los eventos pueden llegar en un hilo distinto al de la pantalla.
    /// </summary>
    public class FingerprintReader : DPFP.Capture.EventHandler, IDisposable
    {
        private Capture capture;

        public event Action<DPFP.Sample> SampleCaptured;
        public event Action<bool> ConnectionChanged;

        public void Start()
        {
            capture = new Capture();
            capture.EventHandler = this;
            capture.StartCapture();
        }

        public void Dispose()
        {
            if (capture == null)
            {
                return;
            }
            try
            {
                capture.StopCapture();
            }
            catch (Exception e)
            {
                Log.Error(e);
            }
            capture.Dispose();
            capture = null;
        }

        /// <summary>Extrae las características de la huella; null si la lectura no fue buena.</summary>
        public static DPFP.FeatureSet ExtractFeatures(DPFP.Sample sample)
        {
            var features = new DPFP.FeatureSet();
            var feedback = CaptureFeedback.None;
            new DPFP.Processing.FeatureExtraction().CreateFeatureSet(
                sample, DPFP.Processing.DataPurpose.Verification, ref feedback, ref features);
            return feedback == CaptureFeedback.Good ? features : null;
        }

        /// <summary>
        /// Regresa al colaborador que mejor coincide (menor probabilidad de falsa
        /// aceptación), no al primero que coincida; null si nadie coincide.
        /// </summary>
        public static Employee Identify(DPFP.FeatureSet features, IEnumerable<Employee> employees)
        {
            var verification = new DPFP.Verification.Verification();
            Employee best = null;
            var bestFar = int.MaxValue;

            foreach (var employee in employees)
            {
                var result = new DPFP.Verification.Verification.Result();
                try
                {
                    using (var stream = new MemoryStream(employee.Fingerprint))
                    {
                        verification.Verify(features, new DPFP.Template(stream), ref result);
                    }
                }
                catch (Exception e)
                {
                    // Una huella dañada no debe impedir identificar al resto
                    Log.Error(new Exception("Huella dañada en el colaborador " + employee.Id, e));
                    continue;
                }

                if (result.Verified && result.FARAchieved < bestFar)
                {
                    best = employee;
                    bestFar = result.FARAchieved;
                }
            }
            return best;
        }

        void DPFP.Capture.EventHandler.OnComplete(object sender, string serial, DPFP.Sample sample)
        {
            SampleCaptured?.Invoke(sample);
        }

        void DPFP.Capture.EventHandler.OnReaderConnect(object sender, string serial)
        {
            ConnectionChanged?.Invoke(true);
        }

        void DPFP.Capture.EventHandler.OnReaderDisconnect(object sender, string serial)
        {
            ConnectionChanged?.Invoke(false);
        }

        void DPFP.Capture.EventHandler.OnFingerTouch(object sender, string serial)
        {
        }

        void DPFP.Capture.EventHandler.OnFingerGone(object sender, string serial)
        {
        }

        void DPFP.Capture.EventHandler.OnSampleQuality(object sender, string serial, CaptureFeedback feedback)
        {
        }
    }
}
