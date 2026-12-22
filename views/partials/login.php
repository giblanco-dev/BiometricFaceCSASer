<?php
// Formulario de acceso. Espera $heading, $withUser y $error.
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro de Asistencia - SER</title>
    <link rel="shortcut icon" href="../static/img/favicon.png" type="image/png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../static/css/main_attendance_view.css?v=2">
</head>
<body>
    <div class="main-wrapper">
        <div class="split-card">
            <div class="brand-col">
                <div class="brand-decoration"></div>
                <img src="../static/img/logo_ser.png" alt="SER" class="brand-logo">
                <div class="brand-subtitle">Control de Asistencia Facial</div>
            </div>
            <div class="content-col">
                <div class="content-panel">
                    <h4><?= htmlspecialchars($heading) ?></h4>
                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>
                    <form method="POST">
                        <?php if ($withUser): ?>
                            <label for="user" class="form-label text-light">Usuario de Ser-RH</label>
                            <input type="text" class="form-control mb-3" id="user" name="user" autocomplete="off" required autofocus>
                        <?php endif; ?>
                        <label for="password" class="form-label text-light">Contraseña</label>
                        <input type="password" class="form-control" id="password" name="password" autocomplete="off" required>
                        <button type="submit" class="btn btn-success mt-4">Acceder</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
