using System;
using System.Drawing;
using System.Globalization;
using System.Threading.Tasks;
using System.Windows.Forms;

namespace CaptureAttendanceCSASer
{
    /// <summary>
    /// Pantalla del kiosco: 1) se toca el movimiento, 2) se pone el dedo en el lector.
    /// Pensada para personas mayores, igual que el kiosco facial: letra y botones
    /// grandes, mensajes sencillos que duran 10 segundos.
    /// </summary>
    public class KioskForm : Form
    {
        private enum Notice { None, Info, Success, Warning, Error }

        private const int MessageMs = 10000;
        // Si nadie pone el dedo, se olvida el movimiento para que no lo use la siguiente persona.
        private const int SelectionMs = 20000;
        // Tras un resultado, el mismo dedo todavía puede rebotar en el lector.
        private const int ReboundMs = 3000;

        private static readonly CultureInfo Spanish = CultureInfo.GetCultureInfo("es-MX");

        private readonly AttendanceService attendance = new AttendanceService();
        private readonly FingerprintReader reader = new FingerprintReader();
        private readonly Image logo = Image.FromStream(Theme.Resource("logo_ser.png"));
        private readonly MovementButton[] buttons;
        private readonly Timer clockTimer = new Timer { Interval = 1000 };
        private readonly Timer messageTimer = new Timer { Interval = MessageMs };
        private readonly Timer selectionTimer = new Timer { Interval = SelectionMs };

        private Movement? selection;
        private bool busy;
        private bool readerReady = true;
        private Notice notice = Notice.None;
        private string message = "";
        private DateTime lastResult = DateTime.MinValue;
        private string clockText = "";

        // Medidas calculadas en OnLayout; scale es 1 en una pantalla de 1366 x 768
        private float scale = 1f;
        private RectangleF header, leftCard, rightCard, messageArea;

        public KioskForm()
        {
            Text = "Registro de Asistencia por Huella - SER";
            Icon = new Icon(Theme.Resource("ser.ico"));
            BackColor = Theme.Background;
            AutoScaleMode = AutoScaleMode.None;
            MinimumSize = new Size(900, 600);
            ClientSize = new Size(1200, 700);
            StartPosition = FormStartPosition.CenterScreen;
            WindowState = FormWindowState.Maximized;
            DoubleBuffered = true;
            ResizeRedraw = true;

            // En el orden del día
            buttons = new[]
            {
                new MovementButton(Movement.Entrada, "Al llegar", Theme.IconSun, Theme.Green),
                new MovementButton(Movement.SalidaComida, "Al salir a comer", Theme.IconRestaurant, Theme.Orange),
                new MovementButton(Movement.RegresoComida, "Al volver de comer", Theme.IconWork, Theme.SerDark),
                new MovementButton(Movement.Salida, "Al terminar su día", Theme.IconHome, Theme.Red)
            };
            foreach (var button in buttons)
            {
                button.Click += (s, e) => Select(((MovementButton)s).Movement);
                Controls.Add(button);
            }

            clockTimer.Tick += (s, e) => UpdateClock();
            messageTimer.Tick += (s, e) => ClearMessage();
            selectionTimer.Tick += (s, e) =>
            {
                ClearSelection();
                ShowMessage(Notice.Warning, "No se leyó ninguna huella. Toque de nuevo lo que va a registrar.");
            };
            reader.SampleCaptured += OnSample;
            reader.ConnectionChanged += connected => OnUi(() =>
            {
                readerReady = connected;
                Invalidate();
            });
        }

        protected override void OnLoad(EventArgs e)
        {
            base.OnLoad(e);
            UpdateClock();
            clockTimer.Start();

            try
            {
                reader.Start();
            }
            catch (Exception error)
            {
                Log.Error(error);
                readerReady = false;
            }

            // Avisar al abrir, no hasta la primera checada, si no hay conexión
            Task.Run(() =>
            {
                try
                {
                    attendance.CheckConnection();
                }
                catch (Exception error)
                {
                    Log.Error(error);
                    OnUi(() => ShowMessage(Notice.Error, "No hay conexión con la base de datos. Avise a sistemas."));
                }
            });
        }

        protected override void OnFormClosed(FormClosedEventArgs e)
        {
            clockTimer.Stop();
            messageTimer.Stop();
            selectionTimer.Stop();
            reader.Dispose();
            base.OnFormClosed(e);
        }

        private void Select(Movement movement)
        {
            if (busy)
            {
                return;
            }
            selection = movement;
            foreach (var button in buttons)
            {
                button.Selected = button.Movement == movement;
            }
            selectionTimer.Stop();
            selectionTimer.Start();
            ClearMessage();
        }

        private void ClearSelection()
        {
            selection = null;
            selectionTimer.Stop();
            foreach (var button in buttons)
            {
                button.Selected = false;
            }
            Invalidate();
        }

        /// <summary>
        /// Llega en el hilo del lector: ahí se compara la huella y se consulta la base,
        /// y solo lo que toca la pantalla pasa por OnUi.
        /// </summary>
        private void OnSample(DPFP.Sample sample)
        {
            Movement? movement = null;
            OnUi(() => movement = BeginCheck());
            if (movement == null)
            {
                return;
            }

            var result = Notice.Error;
            string text;
            // Si no se leyó o no se reconoció, se conserva el movimiento para reintentar
            var retry = false;
            try
            {
                var features = FingerprintReader.ExtractFeatures(sample);
                var employee = features == null
                    ? null
                    : FingerprintReader.Identify(features, attendance.ActiveEmployees());

                if (features == null)
                {
                    result = Notice.Warning;
                    text = "No se leyó bien su huella. Limpie su dedo y vuelva a ponerlo.";
                    retry = true;
                }
                else if (employee == null)
                {
                    text = "Huella no reconocida. Ponga su dedo otra vez.";
                    retry = true;
                }
                else
                {
                    var time = attendance.Register(employee, movement.Value);
                    result = Notice.Success;
                    text = MovementText.Registered(movement.Value) + " a las "
                        + time.ToString(@"hh\:mm") + ": " + employee.Name;
                }
            }
            catch (AttendanceException error)
            {
                result = Notice.Warning;
                text = error.Message;
            }
            catch (Exception error)
            {
                Log.Error(error);
                text = "No se pudo registrar su asistencia. Intente de nuevo o avise a sistemas.";
            }

            OnUi(() => EndCheck(result, text, retry));
        }

        /// <summary>Regresa el movimiento por registrar, o null si no hay que procesar la huella.</summary>
        private Movement? BeginCheck()
        {
            if (busy)
            {
                return null;
            }
            if (selection == null)
            {
                if ((DateTime.Now - lastResult).TotalMilliseconds > ReboundMs)
                {
                    ShowMessage(Notice.Warning, "Primero toque lo que va a registrar y después ponga su dedo.");
                }
                return null;
            }

            busy = true;
            selectionTimer.Stop();
            ShowMessage(Notice.Info, "Verificando su huella, espere un momento...");
            messageTimer.Stop();
            Update();
            return selection;
        }

        private void EndCheck(Notice result, string text, bool retry)
        {
            busy = false;
            lastResult = DateTime.Now;
            if (retry)
            {
                selectionTimer.Start();
            }
            else
            {
                ClearSelection();
            }
            ShowMessage(result, text);
        }

        private void ShowMessage(Notice kind, string text)
        {
            notice = kind;
            message = text;
            messageTimer.Stop();
            messageTimer.Start();
            Invalidate();
        }

        private void ClearMessage()
        {
            messageTimer.Stop();
            notice = Notice.None;
            message = "";
            Invalidate();
        }

        private void UpdateClock()
        {
            // Solo se redibuja al cambiar el minuto
            var text = DateTime.Now.ToString("HH:mm", Spanish);
            if (text != clockText)
            {
                clockText = text;
                Invalidate();
            }
        }

        private void OnUi(Action action)
        {
            if (IsDisposed || !IsHandleCreated)
            {
                return;
            }
            try
            {
                if (InvokeRequired)
                {
                    Invoke(action);
                }
                else
                {
                    action();
                }
            }
            catch (InvalidOperationException) when (IsDisposed || Disposing)
            {
                // La ventana se cerró mientras se atendía la huella
            }
        }

        protected override void OnLayout(LayoutEventArgs e)
        {
            base.OnLayout(e);
            if (buttons == null || ClientSize.Width == 0 || ClientSize.Height == 0)
            {
                return;
            }

            float w = ClientSize.Width, h = ClientSize.Height;
            scale = Math.Min(w / 1366f, h / 700f);
            var gap = 20 * scale;
            var width = Math.Min(w - gap * 2, 1400 * scale);
            var x = (w - width) / 2;

            header = new RectangleF(0, 0, w, 96 * scale);
            messageArea = new RectangleF(x, h - 104 * scale - gap, width, 104 * scale);
            var top = header.Bottom + gap;
            var cardHeight = messageArea.Top - gap - top;
            var cardWidth = (width - gap) / 2;
            leftCard = new RectangleF(x, top, cardWidth, cardHeight);
            rightCard = new RectangleF(x + cardWidth + gap, top, cardWidth, cardHeight);

            var buttonsTop = leftCard.Top + 72 * scale;
            var space = 6 * scale;
            var buttonHeight = (leftCard.Bottom - 14 * scale - buttonsTop - space * 3) / 4;
            for (var i = 0; i < buttons.Length; i++)
            {
                buttons[i].Bounds = Rectangle.Round(new RectangleF(
                    leftCard.Left + 20 * scale, buttonsTop + i * (buttonHeight + space),
                    leftCard.Width - 40 * scale, buttonHeight));
            }
        }

        protected override void OnPaint(PaintEventArgs e)
        {
            base.OnPaint(e);
            var g = e.Graphics;
            Theme.Smooth(g);
            PaintHeader(g);
            PaintCard(g, leftCard, "1", "Toque lo que va a registrar", true);
            PaintCard(g, rightCard, "2", "Ponga su dedo en el lector", selection != null);
            PaintFinger(g);
            PaintMessage(g);
        }

        private void PaintHeader(Graphics g)
        {
            using (var brush = new SolidBrush(Theme.Ser))
            {
                g.FillRectangle(Brushes.White, header);
                g.FillRectangle(brush, 0, header.Bottom - 6 * scale, header.Width, 6 * scale);
            }

            var logoHeight = 76 * scale;
            var logoWidth = logoHeight * logo.Width / logo.Height;
            g.DrawImage(logo, 32 * scale, 7 * scale, logoWidth, logoHeight);

            var x = 32 * scale + logoWidth + 18 * scale;
            var width = header.Width - x - 330 * scale;
            Theme.DrawText(g, "Registro de Asistencia", 34 * scale, true, Theme.SerDark,
                new RectangleF(x, 8 * scale, width, 46 * scale), StringAlignment.Near, StringAlignment.Center);
            Theme.DrawText(g, "Consultorio de Medicina Alternativa SER", 18 * scale, false, Theme.Ser,
                new RectangleF(x, 52 * scale, width, 28 * scale), StringAlignment.Near, StringAlignment.Center);

            var clock = new RectangleF(header.Width - 352 * scale, 4 * scale, 320 * scale, 54 * scale);
            Theme.DrawText(g, clockText, 44 * scale, true, Theme.SerDark, clock, StringAlignment.Far, StringAlignment.Center);
            var date = DateTime.Now.ToString("dddd, d 'de' MMMM", Spanish);
            clock = new RectangleF(clock.X, 56 * scale, clock.Width, 28 * scale);
            Theme.DrawText(g, char.ToUpper(date[0], Spanish) + date.Substring(1), 19 * scale, false, Theme.Muted, clock,
                StringAlignment.Far, StringAlignment.Center);
        }

        private void PaintCard(Graphics g, RectangleF card, string number, string title, bool active)
        {
            Theme.FillRounded(g, Color.White, card, 14 * scale);
            var circle = new RectangleF(card.X + 24 * scale, card.Y + 14 * scale, 46 * scale, 46 * scale);
            using (var brush = new SolidBrush(active ? Theme.Ser : Color.FromArgb(120, 144, 156)))
            {
                g.FillEllipse(brush, circle);
            }
            Theme.DrawText(g, number, 26 * scale, true, Color.White, circle, StringAlignment.Center, StringAlignment.Center);
            Theme.DrawText(g, title, 28 * scale, true, Theme.Text,
                new RectangleF(circle.Right + 12 * scale, card.Y + 10 * scale, card.Right - circle.Right - 24 * scale, 54 * scale),
                StringAlignment.Near, StringAlignment.Center);
        }

        private void PaintFinger(Graphics g)
        {
            var color = Color.FromArgb(120, 144, 156);
            var fill = Theme.Background;
            var text = "Primero toque un botón de la izquierda";
            var icon = Theme.IconFingerprint;

            if (!readerReady)
            {
                color = Theme.Red;
                text = "El lector de huella no está conectado. Avise a sistemas.";
                icon = Theme.IconWarning;
            }
            else if (selection != null)
            {
                color = Theme.Ser;
                fill = Theme.SerLight;
                text = busy ? "Verificando..." : MovementText.Name(selection.Value) + ": ponga su dedo ahora";
            }

            var textHeight = 84 * scale;
            var top = rightCard.Top + 72 * scale;
            var size = Math.Min(rightCard.Width * 0.6f, rightCard.Bottom - textHeight - 14 * scale - top);
            var circle = new RectangleF(rightCard.X + (rightCard.Width - size) / 2, top, size, size);
            using (var brush = new SolidBrush(fill))
            using (var pen = new Pen(color, 6 * scale))
            {
                g.FillEllipse(brush, circle);
                g.DrawEllipse(pen, circle);
            }
            Theme.DrawIcon(g, icon, size * 0.66f, color, circle);
            Theme.DrawFittedText(g, text, 27 * scale, true, readerReady && selection == null ? Theme.Muted : color,
                new RectangleF(rightCard.X + 20 * scale, circle.Bottom + 8 * scale, rightCard.Width - 40 * scale, textHeight),
                StringAlignment.Center);
        }

        private void PaintMessage(Graphics g)
        {
            Color fill, border, text;
            string icon;
            switch (notice)
            {
                case Notice.Info:
                    fill = Theme.SerLight; border = Theme.Ser; text = ColorTranslator.FromHtml("#0d3d4d"); icon = Theme.IconInfo;
                    break;
                case Notice.Success:
                    fill = ColorTranslator.FromHtml("#c8e6c9"); border = Theme.Green; text = ColorTranslator.FromHtml("#1b5e20"); icon = Theme.IconCheck;
                    break;
                case Notice.Warning:
                    fill = ColorTranslator.FromHtml("#fff8e1"); border = Theme.Yellow; text = ColorTranslator.FromHtml("#5d4037"); icon = Theme.IconWarning;
                    break;
                case Notice.Error:
                    fill = ColorTranslator.FromHtml("#ffebee"); border = Theme.Red; text = ColorTranslator.FromHtml("#8e0000"); icon = Theme.IconError;
                    break;
                default:
                    return;
            }

            Theme.FillRounded(g, fill, messageArea, 12 * scale);
            Theme.DrawRounded(g, border, 4 * scale, messageArea, 12 * scale);
            Theme.DrawIcon(g, icon, 60 * scale, border,
                new RectangleF(messageArea.X + 16 * scale, messageArea.Y, 76 * scale, messageArea.Height));
            Theme.DrawFittedText(g, message, 32 * scale, true, text,
                new RectangleF(messageArea.X + 104 * scale, messageArea.Y + 6 * scale, messageArea.Width - 124 * scale, messageArea.Height - 12 * scale),
                StringAlignment.Near);
        }
    }
}
