<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\CorreoEnvio;
use App\Services\Mailer;

/**
 * ====================================================================
 * TOP GOL - Bitácora de correos al cliente (RF20)
 * ====================================================================
 * Muestra el resultado de cada correo (enviado / fallido / registrado)
 * y permite reintentar los fallidos sin repetir la acción que los originó.
 */
class CorreoController extends Controller
{
    /** Cuántos fallidos se reintentan como máximo en un solo clic (para no dejar esperando al encargado). */
    private const LOTE_REINTENTO = 10;

    public function index(): void
    {
        $this->requireAdmin();

        $modelo = new CorreoEnvio();
        $estado = in_array($_GET['estado'] ?? '', ['enviado', 'fallido', 'registrado'], true) ? (string)$_GET['estado'] : '';
        $q = trim((string)($_GET['q'] ?? ''));
        $pagina = max(1, (int)($_GET['pagina'] ?? 1));
        $porPagina = 30;

        $disponible = $modelo->soportado();
        $resultado = $disponible ? $modelo->listar($estado, $q, $pagina, $porPagina) : ['filas' => [], 'total' => 0];
        $totalPaginas = max(1, (int)ceil($resultado['total'] / $porPagina));

        $this->view('correos/index', [
            'titulo'       => 'Correos al cliente - Panel Administrador',
            'adminMenu'    => 'correos',
            'disponible'   => $disponible,
            'correos'      => $resultado['filas'],
            'total'        => $resultado['total'],
            'conteos'      => $disponible ? $modelo->contarPorEstado() : ['enviado' => 0, 'fallido' => 0, 'registrado' => 0, 'pendientes' => 0],
            'estado'       => $estado,
            'q'            => $q,
            'pagina'       => min($pagina, $totalPaginas),
            'totalPaginas' => $totalPaginas,
            'smtpListo'    => (new Mailer())->isSmtpConfigured() || (defined('MAIL_DRIVER') && MAIL_DRIVER === 'mail'),
            'maxIntentos'  => CorreoEnvio::MAX_INTENTOS,
        ], false);
    }

    /**
     * Reintenta un correo fallido.
     */
    public function reintentar(string|int $id): void
    {
        $this->requireAdmin();
        $this->validateCsrf();

        $idCorreo = (int)$id;
        $res = (new Mailer())->reintentar($idCorreo);
        auditar('correos', 'reintentar', "Reintentó el correo #{$idCorreo}: " . ($res['ok'] ? 'enviado' : 'falló de nuevo'), 'correo', $idCorreo, $res['ok'] ? null : ['error' => $res['error']]);
        if ($res['ok']) {
            sessionFlash('success', "Correo #{$idCorreo} enviado correctamente.", 'success');
        } else {
            sessionFlash('error', "No se pudo enviar el correo #{$idCorreo}: " . $res['error'], 'warning');
        }
        $this->redirect('/admin/correos' . $this->filtrosVolver());
    }

    /**
     * Reintenta un lote de correos fallidos (los más antiguos primero).
     */
    public function reintentarFallidos(): void
    {
        $this->requireAdmin();
        $this->validateCsrf();

        $modelo = new CorreoEnvio();
        $mailer = new Mailer();
        $enviados = 0;
        $fallidos = 0;
        foreach ($modelo->soportado() ? $modelo->idsReintentables(self::LOTE_REINTENTO) : [] as $idCorreo) {
            $mailer->reintentar($idCorreo)['ok'] ? $enviados++ : $fallidos++;
        }
        if ($enviados + $fallidos === 0) {
            sessionFlash('success', 'No hay correos fallidos pendientes de reintento.', 'info');
        } else {
            auditar('correos', 'reintentar_lote', "Reintentó {$enviados} + {$fallidos} correos fallidos ({$enviados} enviados)", 'correo', null, ['enviados' => $enviados, 'fallidos' => $fallidos]);
            sessionFlash($fallidos ? 'error' : 'success', "Reintento terminado: {$enviados} enviado(s), {$fallidos} siguen fallando.", $fallidos ? 'warning' : 'success');
        }
        $this->redirect('/admin/correos' . $this->filtrosVolver());
    }

    private function filtrosVolver(): string
    {
        $volver = (string)($_POST['volver'] ?? '');
        return str_starts_with($volver, '?') ? $volver : '';
    }
}
