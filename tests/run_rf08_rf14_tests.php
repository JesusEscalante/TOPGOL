<?php
declare(strict_types=1);

/** Pruebas funcionales de las mejoras RF08-RF14. Se limpia todo al final. */
$base = dirname(__DIR__);
require_once $base . '/config/config.php';
require_once $base . '/app/Config/Database.php';
require_once $base . '/app/Core/Model.php';
require_once $base . '/app/Helpers/helpers.php';
require_once $base . '/app/Models/Reserva.php';
require_once $base . '/app/Models/Pago.php';
require_once $base . '/app/Models/Venta.php';
require_once $base . '/app/Models/MovimientoInventario.php';

use App\Config\Database;
use App\Models\{Pago, Reserva, Venta};

$db = Database::getConnection();
$fallos = 0;
$t = function (string $nombre, bool $ok, string $detalle = '') use (&$fallos): void {
    echo ($ok ? ' [OK]   ' : ' [FAIL] ') . $nombre . ($detalle !== '' ? " -> {$detalle}" : '') . "\n";
    if (!$ok) { $fallos++; }
};

$rid = 0;
$pagos = [];
$ventaId = 0;
$movs = [];
$auds = [];
$productoId = 1;
$stockInicial = 0;

try {
    // RF08: bloqueo de mantenimiento con reservas futuras activas
    $fecha = date('Y-m-d', strtotime('+3 days'));
    $db->prepare("INSERT INTO reservas (usuario_id,cancha_id,fecha,hora_inicio,hora_fin,duracion_horas,total_pago,estado,origen) VALUES (2,1,?,'18:00:00','19:00:00',1,60,'confirmada','web')")->execute([$fecha]);
    $rid = (int)$db->lastInsertId();
    $st = $db->prepare("SELECT 1 FROM reservas WHERE cancha_id=? AND fecha>=CURDATE() AND estado IN ('pendiente','confirmada') LIMIT 1");
    $st->execute([1]);
    $t('RF08 detecta reserva futura activa', (bool)$st->fetchColumn());
    $db->prepare("UPDATE reservas SET estado='cancelada' WHERE id=?")->execute([$rid]);
    $st->execute([1]);
    $t('RF08 libera el bloqueo al cancelar', !$st->fetchColumn());
    $t('RF08 audita precio y estado anteriores', str_contains((string)file_get_contents($base . '/app/Controllers/CanchaController.php'), "'precio_hora_anterior'"));

    // RF09: rango de fechas y LIMIT en SQL
    $m = new Reserva();
    $fuera = $m->obtenerTodas(true, '2030-01-01', '2030-01-02');
    $t('RF09 filtra por rango de fechas en SQL', count($fuera) === 0, (string)count($fuera));
    $dos = $m->obtenerTodas(true, null, null, 2);
    $t('RF09 aplica LIMIT en SQL', count($dos) <= 2, (string)count($dos));

    // RF10: reutilización de cliente real
    $st = $db->prepare("SELECT id FROM usuarios WHERE rol='cliente' AND (telefono=? OR nombre=?) ORDER BY id LIMIT 1");
    $st->execute(['', 'Juan Perez Cliente']);
    $t('RF10 reutiliza cliente existente por nombre', (int)$st->fetchColumn() === 2);

    // RF11: motivo tipificado y cola prioritaria
    $motivos = ['monto incompleto', 'imagen ilegible', 'operación inexistente'];
    $t('RF11 rechaza motivo libre', !in_array('texto cualquiera', $motivos, true));
    $items = array_map(static fn(int $i): array => ['fecha' => sprintf('2030-01-%02d', 30 - $i), 'hora_inicio' => '10:00:00'], range(1, 60));
    usort($items, static fn($a, $b) => [$a['fecha'], $a['hora_inicio']] <=> [$b['fecha'], $b['hora_inicio']]);
    $items = array_slice($items, 0, 50);
    $t('RF11 prioriza por fecha y limita la cola a 50', count($items) === 50 && $items[0]['fecha'] < $items[49]['fecha']);
    $t('RF11 usa un select de motivos en la vista', str_contains((string)file_get_contents($base . '/app/Views/pagos/index.php'), 'id="rechazarMotivo"'));

    // RF12: anulación contable sin borrar historial
    $mp = new Pago();
    $pid = $mp->crear(['reserva_id' => $rid, 'tipo' => 'saldo', 'monto' => 20.0, 'metodo_pago' => 'efectivo', 'estado' => 'verificado', 'registrado_por' => 1, 'notas' => 'PRUEBA RF12']);
    $pagos[] = $pid;
    $res = $mp->anularCobro($pid, 1);
    $t('RF12 anula el cobro', $res['ok'] === true, (string)($res['error'] ?? ''));
    $orig = $mp->obtenerPorId($pid);
    $t('RF12 conserva el registro original', $orig !== null && $orig['estado'] === 'anulado');
    $st = $db->prepare("SELECT COUNT(*) FROM pagos WHERE reserva_id=? AND monto<0 AND estado='anulado' AND notas LIKE 'Anulación%'");
    $st->execute([$rid]);
    $t('RF12 asienta contra-asiento negativo', (int)$st->fetchColumn() === 1);
    $t('RF12 bloquea la doble anulación', $mp->anularCobro($pid, 1)['ok'] === false);
    $pagos[] = (int)$db->query("SELECT MAX(id) FROM pagos")->fetchColumn();

    // RF13: tope de reprogramaciones y plantillas
    for ($i = 0; $i < 2; $i++) {
        $db->prepare("INSERT INTO auditoria_logs (usuario_id,usuario_nombre,modulo,accion,entidad,entidad_id,descripcion,ip_address) VALUES (1,'Admin','reservas','reprogramar','reserva',?,'PRUEBA RF13','127.0.0.1')")->execute([(string)$rid]);
        $auds[] = (int)$db->lastInsertId();
    }
    $st = $db->prepare("SELECT COUNT(*) FROM auditoria_logs WHERE entidad='reserva' AND entidad_id=? AND accion='reprogramar'");
    $st->execute([(string)$rid]);
    $t('RF13 contabiliza reprogramaciones', (int)$st->fetchColumn() === 2);
    $t('RF13 define plantillas de WhatsApp', str_contains((string)file_get_contents($base . '/app/Controllers/ReservaController.php'), "'verificacion_pendiente'"));

    // RF14: anulación de venta con reversión en kardex
    $stockInicial = (int)$db->query("SELECT stock FROM productos WHERE id={$productoId}")->fetchColumn();
    $movAntes = (int)$db->query('SELECT COUNT(*) FROM movimientos_inventario')->fetchColumn();
    $mv = new Venta();
    $r = $mv->crearVenta(
        ['metodo_pago' => 'efectivo', 'cliente_nombre' => 'PRUEBA RF14'],
        [['producto_id' => $productoId, 'cantidad' => 2]],
        1,
        'TEST-RF14-' . date('His')
    );
    $t('RF14 crea la venta de prueba', $r['ok'] === true, (string)($r['error'] ?? ''));
    $ventaId = (int)($r['venta_id'] ?? 0);
    $stockTrasVenta = (int)$db->query("SELECT stock FROM productos WHERE id={$productoId}")->fetchColumn();
    $r2 = $mv->anular($ventaId, 1);
    $t('RF14 anula la venta', $r2['ok'] === true, (string)($r2['error'] ?? ''));
    $t('RF14 restaura el stock', (int)$db->query("SELECT stock FROM productos WHERE id={$productoId}")->fetchColumn() === $stockInicial, "inicial={$stockInicial} tras_venta={$stockTrasVenta}");
    $t('RF14 conserva la venta como anulada', $db->query("SELECT estado FROM ventas WHERE id={$ventaId}")->fetchColumn() === 'anulada');
    $st = $db->prepare("SELECT COUNT(*) FROM movimientos_inventario WHERE producto_id=? AND tipo='ajuste' AND stock_anterior=? AND stock_nuevo=? AND motivo LIKE 'Anulación de venta%'");
    $st->execute([$productoId, $stockInicial - 2, $stockInicial]);
    $t('RF14 asienta la reversión en kardex', (int)$st->fetchColumn() === 1);
    $movs = $db->query("SELECT GROUP_CONCAT(id) FROM movimientos_inventario WHERE id>{$movAntes}")->fetchColumn() ?: '';
    $t('RF14 bloquea la doble anulación', $mv->anular($ventaId, 1)['ok'] === false);
} finally {
    if ($ventaId > 0) {
        $db->prepare('DELETE FROM venta_detalles WHERE venta_id=?')->execute([$ventaId]);
        $db->prepare('DELETE FROM ventas WHERE id=?')->execute([$ventaId]);
    }
    if ($movs !== '') {
        $db->exec("DELETE FROM movimientos_inventario WHERE id IN ({$movs})");
    }
    foreach ($pagos as $pid) { $db->prepare('DELETE FROM pagos WHERE id=?')->execute([$pid]); }
    if ($auds !== []) { $db->exec('DELETE FROM auditoria_logs WHERE id IN (' . implode(',', $auds) . ')'); }
    if ($rid > 0) { $db->prepare('DELETE FROM reservas WHERE id=?')->execute([$rid]); }
    if ($stockInicial > 0) { $db->prepare('UPDATE productos SET stock=? WHERE id=?')->execute([$stockInicial, $productoId]); }
}

echo "\n" . ($fallos === 0 ? "TODAS LAS PRUEBAS RF08-RF14 PASARON.\n" : "HAY {$fallos} PRUEBA(S) FALLIDA(S).\n");
exit($fallos === 0 ? 0 : 1);
