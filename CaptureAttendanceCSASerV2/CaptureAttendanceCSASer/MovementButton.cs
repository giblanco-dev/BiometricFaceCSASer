using System;
using System.Drawing;
using System.Windows.Forms;

namespace CaptureAttendanceCSASer
{
    /// <summary>Botón grande de un movimiento: ícono, nombre y cuándo se usa.</summary>
    public class MovementButton : Button
    {
        private readonly string icon;
        private readonly string hint;
        private readonly Color color;
        private bool selected;

        public Movement Movement { get; }

        public bool Selected
        {
            get { return selected; }
            set
            {
                selected = value;
                Invalidate();
            }
        }

        public MovementButton(Movement movement, string hint, string icon, Color color)
        {
            Movement = movement;
            this.hint = hint;
            this.icon = icon;
            this.color = color;
            Text = MovementText.Name(movement);
            AccessibleName = Text;
            Cursor = Cursors.Hand;
            SetStyle(ControlStyles.UserPaint | ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer
                | ControlStyles.ResizeRedraw, true);
        }

        protected override void OnPaint(PaintEventArgs e)
        {
            var g = e.Graphics;
            g.Clear(Color.White);
            Theme.Smooth(g);

            float h = Height;
            var border = Math.Max(3f, h * 0.06f);
            var area = new RectangleF(border, border, Width - border * 2, h - border * 2);
            Theme.FillRounded(g, color, area, h * 0.14f);
            if (selected)
            {
                Theme.DrawRounded(g, Theme.Yellow, border, area, h * 0.14f);
            }
            else if (Focused && ShowFocusCues)
            {
                Theme.DrawRounded(g, Theme.Ser, border / 2, area, h * 0.14f);
            }

            Theme.DrawIcon(g, icon, h * 0.5f, Color.White, new RectangleF(h * 0.15f, 0, h * 0.75f, h));
            var textArea = new RectangleF(h * 1.05f, h * 0.12f, Width - h * 2f, h * 0.48f);
            Theme.DrawText(g, Text, h * 0.32f, true, Color.White, textArea, StringAlignment.Near, StringAlignment.Center);
            textArea = new RectangleF(h * 1.05f, h * 0.56f, Width - h * 2f, h * 0.32f);
            Theme.DrawText(g, hint, h * 0.2f, false, Color.White, textArea, StringAlignment.Near, StringAlignment.Center);
            if (selected)
            {
                Theme.DrawIcon(g, Theme.IconCheck, h * 0.42f, Color.White, new RectangleF(Width - h * 0.9f, 0, h * 0.75f, h));
            }
        }
    }
}
