<?php
declare(strict_types=1);

/**
 * ====================================================================
 * TOP GOL - Retención de la bitácora de auditoría (RF21)
 * ====================================================================
 * Borra los registros de auditoría más antiguos que AUDITORIA_RETENCION_DIAS
 * (config/config.php, por defecto 365 días; nunca menos de 30) y deja un
 * registro del borrado. Solo por consola o tarea programada, nunca desde la web.
 *
 *   php scripts/purgar_auditoria.php          (usa la retención configurada)
 *   php scripts/purgar_auditoria.php --probar (solo cuenta, no borra)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo por consola.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Config/Database.php';
require_once __DIR__ . '/../app/Core/Model.php';
require_once __DIR__ . '/../app/Models/Auditoria.php';

$dias = max(30, defined('AUDITORIA_RETENCION_DIAS') ? (int)AUDITORIA_RETENCION_DIAS : 365);
$probar = in_array('--probar', $argv, true);
$pdo = App\Config\Database::getConnection();
$st = $pdo->prepare('SELECT COUNT(*) FROM auditoria_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)');
$st->execute([$dias]);
$antiguos = (int)$st->fetchColumn();

if ($probar) {
    echo "Retención {$dias} días: se borrarían {$antiguos} registros (modo prueba, no se borró nada)." . PHP_EOL;
    exit(0);
}
$borrados = (new App\Models\Auditoria())->purgarAntiguos($dias);
echo date('Y-m-d H:i:s') . " Retención {$dias} días: {$borrados} registros borrados." . PHP_EOL;
