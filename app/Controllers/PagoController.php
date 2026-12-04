<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Cancha;
use App\Models\Pago;
use App\Models\Reserva;
use App\Services\Mailer;

/**
 * ====================================================================
 * TOP GOL - Controlador de Pagos y Caja del Administrador
 * ====================================================================
 * Gestiona el control de adelantos, saldos pendientes, cobros presenciales
 * (Efectivo y Niubiz POS), verificación manual de comprobantes Yape y
 * arqueo/consulta básica de la caja diaria.
 */
class PagoController extends Controller {

    /**
     * Panel principal de Pagos y Control de Saldos (Solo Admin)
     */
    public function index(): void {
        $this->requireAdmin();

        // Pestañas de Caja: revision (Por verificar) | pendientes (Cobrar saldos) | historial (Historial de cobros)
        $tab = trim($_GET['tab'] ?? 'revision');
        $ver = trim($_GET['ver'] ?? '');
        if ($tab === 'pagadas') { // enlace antiguo: ahora es un filtro del historial
            $tab = 'historial';
            $ver = 'pagadas';
        }
        if (!in_array($tab, ['revision', 'pendientes', 'historial'], true)) {
            $tab = 'revision';
        }
        $ver = ($tab === 'historial' && $ver === 'pagadas') ? 'pagadas' : '';

        $busqueda = trim($_GET['q'] ?? '');
        $filtroMetodo = trim($_GET['metodo'] ?? '');
        if (!in_array($filtroMetodo, ['yape', 'efectivo', 'niubiz'], true)) {
            $filtroMetodo = '';
        }

        $incluirDemo = ((int)($_GET['demo'] ?? 0) === 1);

        $modeloReserva = new Reserva();
        $modeloPago = new Pago();

        $todasReservas = $modeloReserva->obtenerTodas($incluirDemo);
        $estadisticas = $modeloReserva->obtenerEstadisticas($incluirDemo);
        $montosRevision = $modeloPago->montosEnRevision();

        // Agrupar reservas para eventos y calcular saldos en tiempo real
        $grupos = [];
        foreach ($todasReservas as $r) {
            $k = !empty($r['evento_grupo']) ? 'evt_' . $r['evento_grupo'] : 'res_' . $r['id'];
            if (!isset($grupos[$k])) {
                $grupos[$k] = [
                    'id'                => (int)$r['id'],
                    'is_grupo'          => !empty($r['evento_grupo']),
                    'evento_grupo'      => $r['evento_grupo'],
                    'usuario_id'        => (int)$r['usuario_id'],
                    'cliente_nombre'    => !empty($r['cliente_nombre']) ? $r['cliente_nombre'] : $r['usuario_nombre'],
                    'cliente_email'     => $r['usuario_email'],
                    'contacto_telefono' => !empty($r['contacto_telefono']) ? $r['contacto_telefono'] : ($r['usuario_telefono'] ?? ''),
                    'origen'            => $r['origen'] ?? 'web',
                    'fecha'             => $r['fecha'],
                    'hora_inicio'       => $r['hora_inicio'],
                    'hora_fin'          => $r['hora_fin'],
                    'estado'            => $r['estado'],
                    'pago_estado'       => $r['pago_estado'],
                    'metodo_pago'       => $r['metodo_pago'],
                    'comprobante_ruta'  => $r['comprobante_ruta'],
                    'total_pago'        => 0.0,
                    'adelanto_monto'    => 0.0,
                    'total_pagado'      => 0.0,
                    'saldo_pendiente'   => 0.0,
                    'canchas'           => [],
                    'reservas_ids'      => [],
                    'monto_revision'    => 0.0,
                ];
            }
            $grupos[$k]['monto_revision'] += (float)($montosRevision[(int)$r['id']] ?? 0.0);
            $grupos[$k]['total_pago'] += (float)$r['total_pago'];
            $grupos[$k]['adelanto_monto'] += (float)$r['adelanto_monto'];
            $grupos[$k]['total_pagado'] += (float)($r['total_pagado'] ?? 0.0);
            $grupos[$k]['saldo_pendiente'] += (float)($r['saldo_pendiente'] ?? 0.0);
            $grupos[$k]['canchas'][] = ['id' => $r['cancha_id'], 'nombre' => $r['cancha_nombre']];
            $grupos[$k]['reservas_ids'][] = (int)$r['id'];
        }

        // Redondear saldos
        foreach ($grupos as $k => $g) {
            $grupos[$k]['total_pago'] = round($g['total_pago'], 2);
            $grupos[$k]['total_pagado'] = round($g['total_pagado'], 2);
            $grupos[$k]['saldo_pendiente'] = max(0.0, round($g['total_pago'] - $g['total_pagado'], 2));
        }

        // Filtrar según pestaña seleccionada
        $items = array_values(array_filter($grupos, function ($item) use ($tab, $ver, $busqueda, $filtroMetodo) {
            // Filtro de búsqueda
            if ($busqueda !== '') {
                $q = mb_strtolower($busqueda);
                $texto = mb_strtolower('#' . $item['id'] . ' ' . $item['cliente_nombre'] . ' ' . $item['cliente_email'] . ' ' . implode(' ', array_column($item['canchas'], 'nombre')));
                if (!str_contains($texto, $q)) {
                    return false;
                }
            }

            // Filtro de método
            if ($filtroMetodo !== '' && ($item['metodo_pago'] ?? '') !== $filtroMetodo) {
                return false;
            }

            // Filtro por pestaña
            // Criterios únicos (helpers): los mismos de pestañas, tarjetas y contadores
            return match ($tab) {
                'revision'   => pagoEsPorVerificar($item),
                'pendientes' => pagoTieneSaldoPorCobrar($item),
                default      => $ver === 'pagadas' ? pagoEstaPagadaCompleta($item) : true,
            };
        }));

        if ($tab === 'revision') {
            usort($items, static fn($a, $b) => [$a['fecha'], $a['hora_inicio']] <=> [$b['fecha'], $b['hora_inicio']]);
            $items = array_slice($items, 0, 50);
        }

        // Historial de transacciones si la pestaña activa es historial
        $historialTransacciones = [];
        if ($tab === 'historial') {
            $historialTransacciones = $modeloPago->obtenerHistorial([
                'metodo' => $filtroMetodo,
                'q'      => $busqueda,
                'demo'   => $incluirDemo,
            ], 60);
        }

        // Resumen de caja de hoy
        $hoy = date('Y-m-d');
        $cajaHoy = $modeloPago->obtenerResumenCaja($hoy, $incluirDemo);

        // Contadores para pestañas
        $gruposRevision = array_filter($grupos, 'pagoEsPorVerificar');
        $gruposSaldo = array_filter($grupos, 'pagoTieneSaldoPorCobrar');
        $conteoRevision = count($gruposRevision);
        $conteoPendientes = count($gruposSaldo);
        $montoPendiente = round(array_sum(array_column($gruposSaldo, 'saldo_pendiente')), 2);
        $conteoPagadas = count(array_filter($grupos, 'pagoEstaPagadaCompleta'));

        $this->view('pagos/index', [
            'titulo'                 => 'Control de Pagos y Caja - ' . APP_NAME,
            'adminMenu'              => 'pagos',
            'tab'                    => $tab,
            'ver'                    => $ver,
            'busqueda'               => $busqueda,
            'filtroMetodo'           => $filtroMetodo,
            'items'                  => $items,
            'historialTransacciones' => $historialTransacciones,
            'estadisticas'           => $estadisticas,
            'cajaHoy'                => $cajaHoy,
            'conteoRevision'         => $conteoRevision,
            'conteoPendientes'       => $conteoPendientes,
            'conteoPagadas'          => $conteoPagadas,
            'montoPendiente'         => $montoPendiente,
            'incluirDemo'            => $incluirDemo,
        ], false);
    }

    public function anular(string|int $id): void {
        $this->requireAdmin();
        $this->validateCsrf();
        $res = (new Pago())->anularCobro((int)$id, (int)($_SESSION['usuario_id'] ?? 0));
        if ($res['ok']) { auditar('pagos', 'anular_cobro', "Anuló el cobro #{$id}", 'pago', $id, ['id' => $id]); }
        sessionFlash($res['ok'] ? 'mensaje' : 'error', $res['mensaje'] ?? $res['error'], $res['ok'] ? 'success' : 'danger');
        $this->redirect($_SERVER['HTTP_REFERER'] ?? '/admin/pagos?tab=historial');
    }

    /**
     * Consulta de Caja Diaria básica (Solo Admin)
     */
    public function caja(): void {
        $this->requireAdmin();

        $fecha = trim($_GET['fecha'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $fecha = date('Y-m-d');
        }

        $incluirDemo = ((int)($_GET['demo'] ?? 0) === 1);

        $modeloPago = new Pago();
        $resumen = $modeloPago->obtenerResumenCaja($fecha, $incluirDemo);
        $movimientos = $modeloPago->obtenerMovimientosCaja($fecha, $incluirDemo);
        $ventas = $modeloPago->obtenerVentasCaja($fecha, $incluirDemo);

        $this->view('pagos/caja', [
            'titulo'      => 'Caja Diaria - ' . APP_NAME,
            'adminMenu'   => 'caja',
            'fecha'       => $fecha,
            'incluirDemo' => $incluirDemo,
            'resumen'     => $resumen,
            'movimientos' => $movimientos,
            'ventas'      => $ventas,
        ], false);
    }

    /**
     * Procesa el cobro de saldo para una reserva o grupo de evento (Solo Admin)
     */
    public function registrarCobro(): void {
        $this->requireAdmin();
        $this->validateCsrf();

        $post = $this->sanitizePost();
        $idReserva = (int)($post['reserva_id'] ?? 0);
        $grupo = trim((string)($post['evento_grupo'] ?? ''));
        $monto = (float)($post['monto'] ?? 0.0);
        $metodo = trim((string)($post['metodo_pago'] ?? 'efectivo'));
        $notas = trim((string)($post['notas'] ?? ''));
        $adminId = (int)$_SESSION['usuario_id'];

        $modeloPago = new Pago();

        if (!empty($grupo)) {
            $resultado = $modeloPago->registrarCobroSaldoGrupo($grupo, $monto, $metodo, $adminId, $notas);
        } else {
            if ($idReserva <= 0) {
                if ($this->isAjax()) { $this->json(['ok' => false, 'error' => 'Identificador de reserva no válido.'], 400); }
                sessionFlash('error', 'Identificador de reserva no válido.', 'danger');
                $this->redirect('/admin/pagos');
                return;
            }
            $resultado = $modeloPago->registrarCobroSaldo($idReserva, $monto, $metodo, $adminId, $notas);
        }

        if ($resultado['ok']) {
            $modeloReservaCobro = new Reserva();
            $modeloReservaCobro->sincronizarFinalizacionGrupoOId($idReserva, $grupo !== '' ? $grupo : null);
            $resumenCobro = $modeloReservaCobro->obtenerResumenNotificacion($idReserva, $grupo !== '' ? $grupo : null);
            if ($resumenCobro !== null) {
                (new Mailer())->notificarCobroSaldo($resumenCobro, $monto, $metodo);
            }
            auditar(
                'pagos',
                'cobro_saldo',
                "Registró cobro de saldo S/ " . number_format($monto, 2) . " ({$metodo}) para " . ($grupo !== '' ? "evento {$grupo}" : "reserva #{$idReserva}"),
                $grupo !== '' ? 'evento' : 'reserva',
                $grupo !== '' ? $grupo : $idReserva,
                ['monto' => $monto, 'metodo_pago' => $metodo, 'notas' => $notas]
            );
        }

        if ($this->isAjax()) {
            if ($resultado['ok']) {
                $this->json($resultado, 200);
            } else {
                $this->json($resultado, 400);
            }
        }

        if ($resultado['ok']) {
            $metodoLbl = $metodo === 'niubiz' ? 'Niubiz POS' : ($metodo === 'yape' ? 'Yape' : 'Efectivo');
            $msg = !empty($grupo)
                ? "Cobro de saldo de S/ " . number_format($monto, 2) . " ({$metodoLbl}) registrado para el evento grupal."
                : "Cobro de saldo de S/ " . number_format($monto, 2) . " ({$metodoLbl}) registrado con éxito para la reserva #{$idReserva}.";
            sessionFlash('success', $msg, 'success');
        } else {
            sessionFlash('error', $resultado['error'] ?? 'No se pudo procesar el cobro.', 'danger');
        }

        $this->redirect($_SERVER['HTTP_REFERER'] ?? '/admin/pagos');
    }

    /**
     * Verifica el comprobante de adelanto Yape (Solo Admin)
     *
     * @param string|int $id
     */
    public function verificar(string|int $id): void {
        $this->requireAdmin();
        $this->validateCsrf();

        $idReserva = (int)$id;
        $adminId = (int)$_SESSION['usuario_id'];
        $grupo = trim((string)($_POST['evento_grupo'] ?? ''));

        $modeloReserva = new Reserva();
        $antesPago = $modeloReserva->obtenerPorId($idReserva) ?? []; // RF21

        if (!empty($grupo)) {
            $ok = $modeloReserva->actualizarEstadoPagoGrupo($grupo, 'verificado', $adminId);
            $horarioTomado = false;
            if ($ok) {
                $horarioTomado = !$modeloReserva->actualizarEstadoGrupo($grupo, 'confirmada') && $modeloReserva->ultimoCodigo === 'ocupado';
            }
        } else {
            $ok = $modeloReserva->actualizarEstadoPago($idReserva, 'verificado', $adminId);
            $horarioTomado = false;
            if ($ok) {
                // Si la reserva estaba cancelada, solo se reactiva cuando su horario sigue libre
                $horarioTomado = !$modeloReserva->actualizarEstado($idReserva, 'confirmada') && $modeloReserva->ultimoCodigo === 'ocupado';
            }
        }

        if ($ok && !$horarioTomado) {
            $resumen = $modeloReserva->obtenerResumenNotificacion($idReserva, $grupo !== '' ? $grupo : null);
            if ($resumen !== null) {
                (new Mailer())->notificarPagoVerificado($resumen);
            }
        }
        if ($ok) {
            auditar(
                'pagos',
                'verificar_pago',
                "Verificó comprobante de pago para " . ($grupo !== '' ? "evento {$grupo}" : "reserva #{$idReserva}"),
                $grupo !== '' ? 'evento' : 'reserva',
                $grupo !== '' ? $grupo : $idReserva,
                ['horario_tomado' => $horarioTomado,
                 'cambios' => cambiosAuditoria($antesPago, $modeloReserva->obtenerPorId($idReserva) ?? [], ['pago_estado', 'estado'])] // RF21
            );
        }

        if ($this->isAjax()) {
            if ($ok) {
                $this->json(['ok' => true, 'mensaje' => 'Comprobante verificado con éxito']);
            } else {
                $this->json(['ok' => false, 'error' => 'No se pudo verificar el comprobante'], 500);
            }
        }

        if ($ok && $horarioTomado) {
            sessionFlash('error', 'El pago quedó verificado, pero ese horario ya fue tomado por otra reserva: la reserva sigue cancelada.', 'warning');
        } elseif ($ok) {
            sessionFlash('success', "Comprobante verificado y reserva confirmada exitosamente.", 'success');
        } else {
            sessionFlash('error', "No se pudo verificar el comprobante.", 'danger');
        }

        $this->redirect($_SERVER['HTTP_REFERER'] ?? '/admin/pagos');
    }

    /**
     * Rechaza el comprobante y cancela la reserva para liberar el horario (Solo Admin)
     *
     * @param string|int $id
     */
    public function rechazar(string|int $id): void {
        $this->requireAdmin();
        $this->validateCsrf();

        $idReserva = (int)$id;
        $adminId = (int)$_SESSION['usuario_id'];
        $grupo = trim((string)($_POST['evento_grupo'] ?? ''));
        $motivo = trim((string)($_POST['motivo'] ?? ''));

        // El rechazo cancela la reserva: el motivo es obligatorio y queda en las observaciones de la reserva
        if (!in_array($motivo, ['monto incompleto', 'imagen ilegible', 'operación inexistente'], true)) {
            if ($this->isAjax()) { $this->json(['ok' => false, 'error' => 'Escribe el motivo del rechazo.'], 400); }
            sessionFlash('error', 'Escribe el motivo del rechazo para poder rechazar el comprobante.', 'warning');
            $this->redirect($_SERVER['HTTP_REFERER'] ?? '/admin/pagos');
            return;
        }

        $modeloReserva = new Reserva();
        $antesPago = $modeloReserva->obtenerPorId($idReserva) ?? []; // RF21

        if (!empty($grupo)) {
            $ok = $modeloReserva->actualizarEstadoPagoGrupo($grupo, 'rechazado', $adminId);
            if ($ok) {
                $modeloReserva->actualizarEstadoGrupo($grupo, 'cancelada');
            }
        } else {
            $ok = $modeloReserva->actualizarEstadoPago($idReserva, 'rechazado', $adminId);
            if ($ok) {
                $modeloReserva->actualizarEstado($idReserva, 'cancelada');
            }
        }
        if ($ok) {
            $modeloReserva->agregarObservacion($idReserva, $grupo, 'Pago rechazado: ' . $motivo);
            $resumen = $modeloReserva->obtenerResumenNotificacion($idReserva, $grupo !== '' ? $grupo : null);
            if ($resumen !== null) {
                (new Mailer())->notificarPagoRechazado($resumen, $motivo);
            }
            auditar(
                'pagos',
                'rechazar_pago',
                "Rechazó comprobante y canceló " . ($grupo !== '' ? "evento {$grupo}" : "reserva #{$idReserva}") . ". Motivo: {$motivo}",
                $grupo !== '' ? 'evento' : 'reserva',
                $grupo !== '' ? $grupo : $idReserva,
                ['motivo' => $motivo,
                 'cambios' => cambiosAuditoria($antesPago, $modeloReserva->obtenerPorId($idReserva) ?? [], ['pago_estado', 'estado'])] // RF21
            );
        }

        if ($this->isAjax()) {
            if ($ok) {
                $this->json(['ok' => true, 'mensaje' => 'Comprobante rechazado y horario liberado']);
            } else {
                $this->json(['ok' => false, 'error' => 'No se pudo rechazar el comprobante'], 500);
            }
        }

        if ($ok) {
            sessionFlash('success', "Comprobante rechazado. La reserva fue cancelada y el horario ha quedado libre.", 'warning');
        } else {
            sessionFlash('error', "No se pudo rechazar el comprobante.", 'danger');
        }

        $this->redirect($_SERVER['HTTP_REFERER'] ?? '/admin/pagos');
    }
}
