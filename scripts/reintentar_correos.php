<?php
declare(strict_types=1);

/**
 * ====================================================================
 * TOP GOL - Reintento de correos fallidos (RF20)
 * ====================================================================
 * Reintenta los correos que fallaron (bitácora correos_envios), sin que el
 * encargado tenga que esperar en el panel. Pensado para una tarea programada:
 *
 *   Linux (cron, cada 10 min):  php /ruta/TOPGOL/scripts/reintentar_correos.php
 *   Windows (Programador de tareas): C:\xampp\php\php.exe C:\ruta\TOPGOL\scripts\reintentar_correos.php
 *
 * Opcional: un número como primer argumento = cuántos correos como máximo (por defecto 20).
 * Solo se ejecuta por consola.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo por consola.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Config/Database.php';
require_once __DIR__ . '/../app/Core/Model.php';
require_once __DIR__ . '/../app/Models/CorreoEnvio.php';
require_once __DIR__ . '/../app/Services/Mailer.php';

$limite = max(1, (int)($argv[1] ?? 20));
$modelo = new App\Models\CorreoEnvio();
if (!$modelo->soportado()) {
    fwrite(STDERR, "Falta aplicar la migración 026_correos_envios.sql\n");
    exit(1);
}

$mailer = new App\Services\Mailer();
$ids = $modelo->idsReintentables($limite);
$enviados = 0;
foreach ($ids as $id) {
    $res = $mailer->reintentar($id);
    echo date('Y-m-d H:i:s') . " correo #{$id}: " . ($res['ok'] ? 'enviado' : 'falló (' . $res['error'] . ')') . PHP_EOL;
    $enviados += $res['ok'] ? 1 : 0;
}
echo date('Y-m-d H:i:s') . ' Reintentados: ' . count($ids) . ", enviados: {$enviados}" . PHP_EOL;
