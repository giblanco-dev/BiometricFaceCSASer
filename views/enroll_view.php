<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/Session.php';

Api\Session::start();
if (!Api\Session::isSupervisor()) {
    header('Location: login_supervisor.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enrolamiento Facial - SER</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .bg-institucional { background-color: #12495c; }
        .text-institucional { color: #12495c; }
        .video-container {
            position: relative;
            width: 100%;
            max-width: 320px;
            aspect-ratio: 3/4;
            margin: 0 auto;
            border-radius: 50% 50% 45% 45%; /* Forma de rostro */
            overflow: hidden;
            border: 4px solid #12495c;
            background-color: #000;
            box-shadow: 0 8px 20px rgba(0,0,0,0.2);
        }
        .video-container.active-camera {
            animation: pulse-border 2s infinite;
        }
        @keyframes pulse-border {
            0% { border-color: #12495c; box-shadow: 0 0 0 0 rgba(18, 73, 92, 0.4); }
            50% { border-color: #2d83a0; box-shadow: 0 0 0 15px rgba(18, 73, 92, 0); }
            100% { border-color: #12495c; box-shadow: 0 0 0 0 rgba(18, 73, 92, 0); }
        }
        .face-overlay {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 80%;
            height: 85%;
            border: 2px dashed rgba(255, 255, 255, 0.6);
            border-radius: 50% 50% 45% 45%;
            pointer-events: none;
            z-index: 10;
        }
        video {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transform: scaleX(-1); /* Efecto espejo para mayor comodidad */
        }
    </style>
</head>
<body class="bg-light">
    <div class="container mt-1">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card shadow">
                    <div class="card-header bg-institucional text-white">
                        
                        <h4 class="mb-0 d-inline-block">Enrolamiento Biométrico Facial</h4>
                        <img src="../static/img/favicon.png" alt="Logo" height="25" class="d-inline-block align-text-top me-2">
                    </div>
                    <div class="card-body text-center">
                        <p class="text-muted">Alinee el rostro del empleado dentro del óvalo resaltado.</p>
                        
                        <div class="d-flex justify-content-center mb-4 mt-3">
                            <div class="video-container" id="videoContainer">
                                <video id="videoElement" autoplay muted playsinline></video>
                                <div class="face-overlay"></div>
                            </div>
                        </div>

                        <div class="row justify-content-center mb-3">
                            <div class="col-md-8" id="userInfoContainer" style="display: none;">
                                <h5 id="userNameDisplay" class="text-institucional mb-1"></h5>
                                <p class="text-muted mb-3">ID: <span id="userIdDisplay" class="fw-bold"></span></p>
                            </div>
                            <div class="col-md-6" id="userIdInputContainer">
                                <label for="userIdInput" class="form-label fw-bold">ID del colaborador</label>
                                <input type="text" id="userIdInput" class="form-control text-center" placeholder="Ej. 12" required>
                            </div>
                        </div>

                        <div id="statusMessage" class="mt-3"></div>
                    </div>
                    </div>

                    <div class="card-footer bg-white d-flex justify-content-between align-items-center mt-4">
                        <a href="enroll_list_view.php" class="btn btn-outline-secondary" id="btnVolverListado" style="display: none;">
                            <i class="bi bi-arrow-left"></i> Volver al Listado
                        </a>
                        <div class="ms-auto">
                            <button id="btnActivarCamara" class="btn btn-secondary me-2">
                                <i class="bi bi-camera-video"></i> Activar Cámara
                            </button>
                            <button id="btnGuardarBiometria" class="btn btn-primary" style="background-color: #12495c;" disabled>
                                <i class="bi bi-person-bounding-box"></i> Guardar Biometría
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="../Models/face-api.js/dist/face-api.min.js"></script>
    <script src="../static/js/biometrics.js?v=6"></script>
    <script>
        document.addEventListener("DOMContentLoaded", async () => {
            const video = document.getElementById('videoElement');
            const btnActivar = document.getElementById('btnActivarCamara');
            const btnGuardar = document.getElementById('btnGuardarBiometria');
            const inputId = document.getElementById('userIdInput');
            const statusMessage = document.getElementById('statusMessage');

            const urlParams = new URLSearchParams(window.location.search);
            const userIdParam = urlParams.get('userId');
            const userNameParam = urlParams.get('userName');
            const hasFaceParam = urlParams.get('hasFace') === '1';

            if (userIdParam) {
                inputId.value = userIdParam;
                inputId.readOnly = true;
                document.getElementById('btnVolverListado').style.display = 'inline-block';
                
                if (userNameParam) {
                    document.getElementById('userIdInputContainer').style.display = 'none';
                    document.getElementById('userInfoContainer').style.display = 'block';
                    document.getElementById('userNameDisplay').innerText = `Enrolamiento facial: ${userNameParam}`;
                    document.getElementById('userIdDisplay').innerText = userIdParam;
                }
            }

            btnActivar.disabled = true;
            statusMessage.innerHTML = "<div class='alert alert-info'>Cargando modelos de IA... por favor espere.</div>";
            
            await loadModels();
            statusMessage.innerHTML = "";
            btnActivar.disabled = false;

            btnActivar.addEventListener('click', async () => {
                const streamStarted = await startVideo(video);
                if (streamStarted) {
                    btnGuardar.disabled = false;
                    btnActivar.disabled = true;
                    btnActivar.innerText = "Cámara Activa";
                    document.getElementById('videoContainer').classList.add('active-camera');
                }
            });

            btnGuardar.addEventListener('click', async () => {
                btnGuardar.disabled = true;

                if (hasFaceParam) {
                    const result = await Swal.fire({
                        title: '¿Reemplazar registro?',
                        text: 'Este usuario ya cuenta con un registro facial. ¿Desea reemplazarlo?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#12495c',
                        cancelButtonColor: '#d33',
                        confirmButtonText: 'Sí, reemplazar',
                        cancelButtonText: 'Cancelar'
                    });

                    if (!result.isConfirmed) {
                        btnGuardar.disabled = false;
                        return;
                    }
                }

                await captureAndEnroll(video, inputId.value.trim(), btnGuardar, statusMessage);

                if (statusMessage.className.includes('alert-success') && userIdParam) {
                    await Swal.fire({
                        title: 'Éxito',
                        text: 'Biometría guardada correctamente',
                        icon: 'success',
                        confirmButtonColor: '#12495c'
                    });
                    window.location.href = 'enroll_list_view.php';
                }
            });
        });
    </script>
</body>
</html>
