<?php
declare(strict_types=1);

/**
 * ====================================================================
 * TOP GOL - Archivo Central de Configuracion
 * ====================================================================
 * Carga de variables de entorno (.env) y definicion de constantes globales.
 */

// Definicion de rutas fisicas base
define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'app');
define('VIEWS_PATH', APP_PATH . DIRECTORY_SEPARATOR . 'Views');
define('PUBLIC_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'public');

/**
 * Carga nativa de variables del archivo .env
 */
$envFile = ROOT_PATH . DIRECTORY_SEPARATOR . '.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_contains($line, '=')) {
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            $value = trim($value, "\"'");
            $_ENV[$key] = $value;
            putenv("{$key}={$value}");
        }
    }
}

// Configuracion general del sistema
define('APP_NAME', $_ENV['APP_NAME'] ?? 'TOP GOL');
define('APP_ENV', $_ENV['APP_ENV'] ?? 'development');

// Deteccion y definicion de URL_BASE
// Se detecta dinamicamente el host y puerto actuales para que la aplicacion
// funcione sin importar si Apache corre en el puerto 80, 8080 u otro.
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'] ?? '';
if (!empty($host)) {
    $scriptDir = dirname($_SERVER['SCRIPT_NAME'] ?? '');
    $base = rtrim($protocol . $host . str_replace('\\', '/', $scriptDir), '/');
    $base = preg_replace('/\/public$/', '', $base);
    define('URL_BASE', $base);
} elseif (!empty($_ENV['APP_URL'])) {
    define('URL_BASE', rtrim($_ENV['APP_URL'], '/'));
} else {
    define('URL_BASE', $protocol . 'localhost');
}

// Controlador y metodo por defecto
define('DEFAULT_CONTROLLER', 'Home');
define('DEFAULT_METHOD', 'index');

// Reservas: paso (en minutos) de la hora de inicio. 30 => solo :00 y :30 (18:00, 18:30...).
// Si algun dia se cambia (10, 15, 20...), todo el sistema se adapta. Debe dividir 60 de forma exacta.
// La duracion siempre va en bloques de 30 min.
define('RESERVA_PASO_MINUTOS', 30);
define('RESERVA_DURACION_BLOQUE_MIN', 30);

// Tolerancia de llegada (minutos desde la hora de la reserva). Es la UNICA fuente del valor:
// la usan el aviso al cliente, el control de asistencia y los mensajes de WhatsApp.
define('TOLERANCIA_MINUTOS', 10);

// Límite de intentos de login (freno a la fuerza bruta). Es la UNICA fuente:
// los usa Usuario::bloqueoVigente()/registrarFallo()/limpiarIntentos().
define('LOGIN_MAX_INTENTOS', 5);
define('LOGIN_BLOQUEO_MINUTOS', 5);
// RF17: límite por IP (cualquier correo). Más alto que el de correo para no afectar a varias
// personas que comparten la misma red; los fallos se cuentan dentro de una ventana de minutos.
define('LOGIN_MAX_INTENTOS_IP', 20);
define('LOGIN_VENTANA_IP_MINUTOS', 15);

// RF21: días que se conservan los registros de auditoría. Solo se borran con el script
// scripts/purgar_auditoria.php (por consola / tarea programada), nunca desde la web.
define('AUDITORIA_RETENCION_DIAS', 365);

// Tiempo de expiración del enlace de recuperación de contraseña por correo (minutos).
define('PASSWORD_RESET_EXPIRA_MINUTOS', 30);
// RF19: límites de pedidos de recuperación (frenan el abuso del envío de correos).
define('PASSWORD_RESET_ESPERA_SEGUNDOS', 60);      // espera mínima entre dos pedidos del mismo correo
define('PASSWORD_RESET_MAX_POR_CORREO', 3);        // pedidos por correo dentro de la ventana
define('PASSWORD_RESET_MAX_POR_IP', 10);           // pedidos por IP (cualquier correo) dentro de la ventana
define('PASSWORD_RESET_VENTANA_MINUTOS', 60);

// Vencimiento de la reserva pendiente: minutos que el cliente tiene para subir el
// comprobante antes de que la reserva se cancele sola y libere el horario.
// Es la UNICA fuente del valor: la usa Reserva::expirarPendientes().
define('RESERVA_PENDIENTE_MINUTOS', 15);

// Plazo que ve el cliente mientras su pago está por verificar (debe coincidir con el vencimiento).
define('VERIFICACION_PAGO_PLAZO', '15 minutos');

// Espacio de cumpleanos / reuniones: valor por hora (PROVISIONAL, por confirmar con el encargado).
// Cada cancha opcional se suma con el precio_hora de la propia cancha (S/ 60 por hora).
define('ESPACIO_PRECIO_HORA', 60.00);
define('ESPACIO_PRECIO_PROVISIONAL', true);

// Configuracion de Base de Datos
define('DB_HOST', $_ENV['DB_HOST'] ?? 'localhost');
define('DB_PORT', $_ENV['DB_PORT'] ?? '3306');
define('DB_NAME', $_ENV['DB_NAME'] ?? 'topgol_db');
define('DB_USER', $_ENV['DB_USER'] ?? 'root');
define('DB_PASS', $_ENV['DB_PASS'] ?? '');
define('DB_CHARSET', $_ENV['DB_CHARSET'] ?? 'utf8mb4');

// Configuracion de Zona Horaria
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'America/Lima');

// Configuracion de Google OAuth
define('GOOGLE_CLIENT_ID', $_ENV['GOOGLE_CLIENT_ID'] ?? '');
define('GOOGLE_CLIENT_SECRET', $_ENV['GOOGLE_CLIENT_SECRET'] ?? '');
define('GOOGLE_REDIRECT_URI', $_ENV['GOOGLE_REDIRECT_URI'] ?? URL_BASE . '/auth/google/callback');

// Configuracion de notificaciones Telegram (CallMeBot)
define('TELEGRAM_ENABLED', filter_var($_ENV['TELEGRAM_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN));
define('TELEGRAM_USER', $_ENV['TELEGRAM_USER'] ?? '');
define('TELEGRAM_DEBUG', filter_var($_ENV['TELEGRAM_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN));

// Configuracion de Correo Electronico (SMTP / Mail)
define('MAIL_DRIVER', strtolower(trim($_ENV['MAIL_DRIVER'] ?? 'smtp')));
define('MAIL_HOST', trim($_ENV['MAIL_HOST'] ?? 'smtp.gmail.com'));
define('MAIL_PORT', (int)($_ENV['MAIL_PORT'] ?? 587));
define('MAIL_USERNAME', trim($_ENV['MAIL_USERNAME'] ?? ''));
define('MAIL_PASSWORD', trim($_ENV['MAIL_PASSWORD'] ?? ''));
define('MAIL_ENCRYPTION', strtolower(trim($_ENV['MAIL_ENCRYPTION'] ?? 'tls')));
define('MAIL_FROM_ADDRESS', trim($_ENV['MAIL_FROM_ADDRESS'] ?? 'no-reply@topgol.com'));
define('MAIL_FROM_NAME', trim($_ENV['MAIL_FROM_NAME'] ?? APP_NAME));