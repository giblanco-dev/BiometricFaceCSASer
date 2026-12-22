<?php
// Copiar como config.php y completar. config.php no debe subirse a git.
// Las variables de entorno DB_* tienen prioridad sobre estos valores si están definidas.
return [
    'DB_HOST'     => '127.0.0.1',       // IP del servidor de la intranet en el kiosco
    'DB_PORT'     => '3306',
    'DB_DATABASE' => 'ser_rh',
    'DB_USERNAME' => 'kiosco_facial',
    'DB_PASSWORD' => '',

    // Abre y cierra la pantalla de asistencia del kiosco
    'KIOSCO_PASSWORD' => '',
];
