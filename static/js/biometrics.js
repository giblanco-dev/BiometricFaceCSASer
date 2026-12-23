const MODEL_URL = '../Models/face-api.js/weights';
const ENROLL_SAMPLES = 5;
const ENROLL_SAMPLE_DELAY_MS = 800;
const ENROLL_MAX_ATTEMPTS = 20;
const ENROLL_MIN_SCORE = 0.9;
const ENROLL_MIN_FACE_RATIO = 0.2;

const VERIFY_FRAMES = 3;
const VERIFY_FRAME_DELAY_MS = 200;
const VERIFY_MAX_ATTEMPTS = 20;
const VERIFY_MIN_SCORE = 0.8;
const VERIFY_MIN_FACE_RATIO = 0.15;

async function loadModels() {
    await faceapi.nets.ssdMobilenetv1.loadFromUri(MODEL_URL);
    await faceapi.nets.faceLandmark68Net.loadFromUri(MODEL_URL);
    await faceapi.nets.faceRecognitionNet.loadFromUri(MODEL_URL);
    console.log("Modelos cargados exitosamente.");
}

function getDetectorOptions() {
    return new faceapi.SsdMobilenetv1Options();
}

function wait(ms) {
    return new Promise(resolve => setTimeout(resolve, ms));
}

/**
 * Revisa que la detección sea útil para reconocimiento: confianza del detector
 * suficiente (buena luz, rostro de frente) y rostro de tamaño adecuado (cerca de
 * la cámara). Retorna el motivo del rechazo o null si la detección es válida.
 */
function checkDetectionQuality(detection, videoElement, minScore, minFaceRatio) {
    if (!detection) {
        return "No se detectó rostro.";
    }
    if (detection.detection.score < minScore) {
        return "Rostro poco claro: mejore la iluminación y mire de frente a la cámara.";
    }
    if (detection.detection.box.width / videoElement.videoWidth < minFaceRatio) {
        return "Rostro demasiado lejos: acérquese a la cámara.";
    }
    return null;
}

async function startVideo(videoElement) {
    try {
        const stream = await navigator.mediaDevices.getUserMedia({ video: true });
        videoElement.srcObject = stream;
        return new Promise(resolve => {
            videoElement.onloadedmetadata = () => {
                resolve(true);
            };
        });
    } catch (err) {
        console.error("Error al acceder a la cámara: ", err);
        alert(`No se pudo acceder a la cámara. Motivo: ${err.name} - ${err.message}\n\nAsegúrese de: \n1. Otorgar permisos en el navegador.\n2. Ninguna otra aplicación esté usando la cámara.\n3. Usar HTTPS o localhost.`);
        return false;
    }
}

async function captureAndEnroll(videoElement, userId, buttonElement, statusElement) {
    if (!userId) {
        alert("Debe ingresar el ID del colaborador.");
        return;
    }

    buttonElement.disabled = true;
    const descriptors = [];

    // El primer detectSingleFace() puede tardar en arrancar (carga del modelo en
    // GPU/CPU) y bloquea el hilo principal, por lo que el mensaje de abajo no se
    // pintaría a tiempo si no se cede el frame antes de iniciar la captura.
    statusElement.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Preparando captura... Mantenga el rostro quieto y centrado.';
    statusElement.className = "mt-3 alert alert-info";
    await new Promise(resolve => requestAnimationFrame(resolve));

    // Las muestras que no pasan el filtro de calidad se descartan y se reintentan,
    // hasta ENROLL_MAX_ATTEMPTS detecciones en total.
    let lastProblem = "No se detectó rostro.";
    for (let attempt = 1; attempt <= ENROLL_MAX_ATTEMPTS && descriptors.length < ENROLL_SAMPLES; attempt++) {
        const sample = descriptors.length + 1;

        const detections = await faceapi.detectAllFaces(videoElement, getDetectorOptions())
            .withFaceLandmarks()
            .withFaceDescriptors();

        const problem = detections.length > 1
            ? "Hay más de un rostro frente a la cámara. Sólo debe aparecer el colaborador a enrolar."
            : checkDetectionQuality(detections[0], videoElement, ENROLL_MIN_SCORE, ENROLL_MIN_FACE_RATIO);

        if (problem) {
            lastProblem = problem;
            statusElement.innerHTML = `<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Muestra ${sample} de ${ENROLL_SAMPLES}: ${problem} Reintentando...`;
            statusElement.className = "mt-3 alert alert-warning";
            await wait(ENROLL_SAMPLE_DELAY_MS);
            continue;
        }

        descriptors.push(Array.from(detections[0].descriptor));
        statusElement.innerHTML = `<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Muestra ${descriptors.length} de ${ENROLL_SAMPLES} capturada. Mantenga el rostro centrado.`;
        statusElement.className = "mt-3 alert alert-info";

        if (descriptors.length < ENROLL_SAMPLES) {
            await wait(ENROLL_SAMPLE_DELAY_MS);
        }
    }

    if (descriptors.length < ENROLL_SAMPLES) {
        statusElement.innerText = `No se lograron capturar muestras de calidad suficiente. ${lastProblem} Intente nuevamente.`;
        statusElement.className = "mt-3 alert alert-warning";
        buttonElement.disabled = false;
        return;
    }

    statusElement.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Guardando biométrico...';
    statusElement.className = "mt-3 alert alert-info";

    try {
        const response = await fetch('../api/enroll.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ userId, descriptors })
        });
        const data = await response.json();

        if (data.success) {
            statusElement.innerText = "Rostro registrado correctamente.";
            statusElement.className = "mt-3 alert alert-success";
        } else if (data.sessionExpired) {
            alert(data.error);
            window.location.href = 'login_supervisor.php';
        } else {
            statusElement.innerText = data.error || "Error al enrolar.";
            statusElement.className = "mt-3 alert alert-danger";
        }
    } catch (err) {
        console.error(err);
        statusElement.innerText = "Error de conexión.";
        statusElement.className = "mt-3 alert alert-danger";
    }

    buttonElement.disabled = false;
}

async function verifyAndRegisterAttendance(videoElement, inOut, buttonElement, statusElement) {
    if (statusElement.timeoutId) {
        clearTimeout(statusElement.timeoutId);
    }

    statusElement.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Detectando rostro... Mire de frente a la cámara.';
    statusElement.className = "mt-3 alert alert-info";
    buttonElement.disabled = true;
    // Ceder un frame para que el mensaje se pinte antes de la primera detección,
    // que puede bloquear el hilo principal mientras arranca el modelo.
    await new Promise(resolve => requestAnimationFrame(resolve));

    // Se toman varios cuadros consecutivos; el servidor los promedia para que
    // una sola imagen movida o mal iluminada no decida la identidad.
    const descriptors = [];
    let lastProblem = "No se detectó rostro.";
    let sawFace = false;
    for (let attempt = 1; attempt <= VERIFY_MAX_ATTEMPTS && descriptors.length < VERIFY_FRAMES; attempt++) {
        const detection = await faceapi.detectSingleFace(videoElement, getDetectorOptions())
            .withFaceLandmarks()
            .withFaceDescriptor();

        const problem = checkDetectionQuality(detection, videoElement, VERIFY_MIN_SCORE, VERIFY_MIN_FACE_RATIO);
        if (problem) {
            // Un aviso de calidad (luz, distancia) orienta más que "no se detectó",
            // así que no se reemplaza por un cuadro vacío posterior.
            if (detection || !sawFace) {
                lastProblem = problem;
            }
            sawFace = sawFace || !!detection;
        } else {
            sawFace = true;
            descriptors.push(Array.from(detection.descriptor));
        }

        if (descriptors.length < VERIFY_FRAMES) {
            await wait(VERIFY_FRAME_DELAY_MS);
        }
    }

    if (descriptors.length < VERIFY_FRAMES) {
        statusElement.innerText = lastProblem;
        statusElement.className = "mt-3 alert alert-warning";
        buttonElement.disabled = false;
        return;
    }

    statusElement.innerText = "Verificando identidad...";

    try {
        const response = await fetch('../api/verify.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ descriptors, inOut })
        });
        const data = await response.json();

        if (data.success) {
            statusElement.innerText = `✅ ${inOut} registrada a las ${data.time.slice(0, 5)}: ${data.userName}`.replace('Regreso Comida registrada', 'Regreso Comida registrado');
            statusElement.className = "mt-3 alert alert-success";
        } else if (data.warning) {
            statusElement.innerText = `⚠️ ${data.error}`;
            statusElement.className = "mt-3 alert alert-warning";
        } else {
            statusElement.innerText = data.error || "Rostro no reconocido.";
            statusElement.className = "mt-3 alert alert-danger";
        }
    } catch (err) {
        console.error(err);
        statusElement.innerText = "Error de conexión.";
        statusElement.className = "mt-3 alert alert-danger";
    }

    buttonElement.disabled = false;

    statusElement.timeoutId = setTimeout(() => {
        statusElement.innerText = "";
        statusElement.className = "";
    }, 10000);
}
