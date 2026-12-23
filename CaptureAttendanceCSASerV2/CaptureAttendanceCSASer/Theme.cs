using System;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Drawing.Text;
using System.IO;
using System.Reflection;
using System.Runtime.InteropServices;

namespace CaptureAttendanceCSASer
{
    /// <summary>Colores, íconos y utilidades de dibujo; mismos valores que el kiosco facial.</summary>
    public static class Theme
    {
        public static readonly Color Ser = ColorTranslator.FromHtml("#2d83a0");
        public static readonly Color SerDark = ColorTranslator.FromHtml("#1d5f75");
        public static readonly Color SerLight = ColorTranslator.FromHtml("#e3f1f6");
        public static readonly Color Background = ColorTranslator.FromHtml("#eef3f5");
        public static readonly Color Text = ColorTranslator.FromHtml("#1f2a30");
        public static readonly Color Muted = ColorTranslator.FromHtml("#455a64");
        public static readonly Color Green = ColorTranslator.FromHtml("#2e7d32");
        public static readonly Color Orange = ColorTranslator.FromHtml("#bf360c");
        public static readonly Color Red = ColorTranslator.FromHtml("#b71c1c");
        public static readonly Color Yellow = ColorTranslator.FromHtml("#f9a825");

        // Códigos de Material Icons
        public const string IconSun = "\ue430";
        public const string IconRestaurant = "\ue56c";
        public const string IconWork = "\ue8f9";
        public const string IconHome = "\ue88a";
        public const string IconFingerprint = "\ue90d";
        public const string IconCheck = "\ue86c";
        public const string IconWarning = "\ue002";
        public const string IconError = "\ue000";
        public const string IconInfo = "\ue88e";

        private static readonly PrivateFontCollection Icons = LoadIcons();

        public static Stream Resource(string name)
        {
            return Assembly.GetExecutingAssembly().GetManifestResourceStream(name);
        }

        public static Font TextFont(float pixels, bool bold)
        {
            return new Font("Segoe UI", Math.Max(8f, pixels), bold ? FontStyle.Bold : FontStyle.Regular, GraphicsUnit.Pixel);
        }

        public static void DrawText(Graphics g, string text, float pixels, bool bold, Color color, RectangleF area,
            StringAlignment horizontal, StringAlignment vertical)
        {
            using (var font = TextFont(pixels, bold))
            using (var brush = new SolidBrush(color))
            using (var format = new StringFormat { Alignment = horizontal, LineAlignment = vertical, Trimming = StringTrimming.EllipsisWord })
            {
                g.DrawString(text, font, brush, area, format);
            }
        }

        /// <summary>Dibuja el texto y reduce la letra solo si no cabe en el área.</summary>
        public static void DrawFittedText(Graphics g, string text, float pixels, bool bold, Color color, RectangleF area,
            StringAlignment horizontal)
        {
            var size = pixels;
            while (size > pixels * 0.55f)
            {
                using (var font = TextFont(size, bold))
                {
                    if (g.MeasureString(text, font, (int)area.Width).Height <= area.Height)
                    {
                        break;
                    }
                }
                size -= 1f;
            }
            DrawText(g, text, size, bold, color, area, horizontal, StringAlignment.Center);
        }

        public static void DrawIcon(Graphics g, string icon, float pixels, Color color, RectangleF area)
        {
            using (var font = new Font(Icons.Families[0], pixels, FontStyle.Regular, GraphicsUnit.Pixel))
            using (var brush = new SolidBrush(color))
            using (var format = new StringFormat(StringFormat.GenericTypographic)
            {
                Alignment = StringAlignment.Center,
                LineAlignment = StringAlignment.Center,
                FormatFlags = StringFormatFlags.NoWrap | StringFormatFlags.NoClip
            })
            {
                g.DrawString(icon, font, brush, area, format);
            }
        }

        public static void FillRounded(Graphics g, Color color, RectangleF area, float radius)
        {
            using (var path = Rounded(area, radius))
            using (var brush = new SolidBrush(color))
            {
                g.FillPath(brush, path);
            }
        }

        public static void DrawRounded(Graphics g, Color color, float width, RectangleF area, float radius)
        {
            using (var path = Rounded(area, radius))
            using (var pen = new Pen(color, width))
            {
                g.DrawPath(pen, path);
            }
        }

        public static void Smooth(Graphics g)
        {
            g.SmoothingMode = SmoothingMode.AntiAlias;
            g.TextRenderingHint = TextRenderingHint.AntiAlias;
            g.InterpolationMode = InterpolationMode.HighQualityBicubic;
        }

        private static GraphicsPath Rounded(RectangleF r, float radius)
        {
            var d = radius * 2;
            var path = new GraphicsPath();
            path.AddArc(r.X, r.Y, d, d, 180, 90);
            path.AddArc(r.Right - d, r.Y, d, d, 270, 90);
            path.AddArc(r.Right - d, r.Bottom - d, d, d, 0, 90);
            path.AddArc(r.X, r.Bottom - d, d, d, 90, 90);
            path.CloseFigure();
            return path;
        }

        private static PrivateFontCollection LoadIcons()
        {
            using (var stream = Resource("MaterialIcons.ttf"))
            using (var buffer = new MemoryStream())
            {
                stream.CopyTo(buffer);
                var bytes = buffer.ToArray();
                // GDI+ usa esta memoria mientras exista la fuente: no se libera a propósito
                var memory = Marshal.AllocCoTaskMem(bytes.Length);
                Marshal.Copy(bytes, 0, memory, bytes.Length);
                var fonts = new PrivateFontCollection();
                fonts.AddMemoryFont(memory, bytes.Length);
                return fonts;
            }
        }
    }
}
