<?php
declare(strict_types=1);

/** @var bool $disponible */
/** @var array<int, array<string, mixed>> $correos */
/** @var int $total */
/** @var array{enviado: int, fallido: int, registrado: int, pendientes: int} $conteos */
/** @var string $estado */
/** @var string $q */
/** @var int $pagina */
/** @var int $totalPaginas */
/** @var bool $smtpListo */
/** @var int $maxIntentos */

$qsFiltros = http_build_query(array_filter(['estado' => $estado, 'q' => $q], static fn($v) => $v !== ''));
$urlPagina = static fn(int $n): string => url('/admin/correos?' . ltrim($qsFiltros . '&pagina=' . $n, '&'));
$volverQs = '?' . ltrim($qsFiltros . '&pagina=' . $pagina, '&');
$estadoTxt = ['enviado' => ['Enviado', 'ok'], 'fallido' => ['Falló', 'bad'], 'registrado' => ['Solo registrado', 'fin']];
?>
<?php require VIEWS_PATH . DIRECTORY_SEPARATOR . 'layout' . DIRECTORY_SEPARATOR . 'admin_top.php'; ?>

<style>
    .f-bar { display: flex; gap: 8px; flex-wrap: wrap; align-items: flex-end; }
    .f-bar .fld { display: flex; flex-direction: column; gap: 4px; }
    .f-bar label { font-size: .68rem; font-weight: 700; color: #7c8aa0; text-transform: uppercase; letter-spacing: .4px; }
    .f-bar .form-control, .f-bar .form-select { font-size: .85rem; border-radius: 9px; }
    .btn-reint { display: inline-flex; align-items: center; gap: 6px; min-height: 34px; padding: 0 12px; border-radius: 8px; font-size: .8rem; font-weight: 700; border: 1px solid #bfdbfe; background: #eff6ff; color: #1d4ed8; cursor: pointer; }
    .btn-reint:hover { background: #2563eb; color: #fff; border-color: #2563eb; }
    .pag { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; justify-content: space-between; margin-top: 14px; font-size: .85rem; color: #64748b; }
    .pag a, .pag span.act { display: inline-flex; align-items: center; justify-content: center; min-width: 36px; height: 36px; padding: 0 10px; border-radius: 8px; border: 1px solid #dbe3ec; background: #fff; color: #101c33; font-weight: 700; text-decoration: none; }
    .pag span.act { background: #1a7a3a; border-color: #1a7a3a; color: #fff; }
    .err-correo { font-size: .74rem; color: #b91c1c; max-width: 320px; }
</style>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
    <div>
        <h1 class="adm-h1">Correos al cliente</h1>
        <p class="adm-sub">Resultado de cada correo automático (reserva recibida, pago verificado o rechazado, reprogramación, etc.). Si el servidor de correo falla, el correo queda aquí para reintentarlo sin repetir la acción.</p>
    </div>
    <?php if ($disponible && $conteos['pendientes'] > 0 && $smtpListo): ?>
        <form action="<?= url('/admin/correos/reintentar-fallidos') ?>" method="POST" onsubmit="this.querySelector('button').disabled=true;">
            <?= csrf_field() ?>
            <input type="hidden" name="volver" value="<?= htmlspecialchars($volverQs) ?>">
            <button type="submit" class="btn btn-sm fw-bold" style="background:#1d4ed8;color:#fff;border-radius:9px;padding:9px 16px;">
                <i class="bi bi-arrow-repeat me-1"></i> Reintentar fallidos (<?= (int)$conteos['pendientes'] ?>)
            </button>
        </form>
    <?php endif; ?>
</div>

<?php if (!$disponible): ?>
    <div class="alert alert-warning py-2 small" style="border-radius:10px;">
        <i class="bi bi-exclamation-triangle me-1"></i> Para ver la bitácora de correos aplica la migración <code>database/migrations/026_correos_envios.sql</code>.
    </div>
<?php else: ?>
    <?php if (!$smtpListo): ?>
        <div class="alert alert-info py-2 small" style="border-radius:10px;">
            <i class="bi bi-info-circle me-1"></i> No hay servidor de correo configurado: los correos quedan como <strong>Solo registrado</strong> (se guardan en <code>storage/logs/emails.log</code>) y no se pueden reintentar hasta configurar SMTP en el <code>.env</code>.
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="kpi"><span class="kpi-ico g"><i class="bi bi-envelope-check"></i></span><div><small class="lbl">Enviados</small><div class="val"><?= (int)$conteos['enviado'] ?></div></div></div></div>
        <div class="col-6 col-md-3"><div class="kpi"><span class="kpi-ico y" style="background:#dc2626;"><i class="bi bi-envelope-x"></i></span><div><small class="lbl">Fallidos</small><div class="val"><?= (int)$conteos['fallido'] ?></div></div></div></div>
        <div class="col-6 col-md-3"><div class="kpi"><span class="kpi-ico b"><i class="bi bi-arrow-repeat"></i></span><div><small class="lbl">Por reintentar</small><div class="val"><?= (int)$conteos['pendientes'] ?></div></div></div></div>
        <div class="col-6 col-md-3"><div class="kpi"><span class="kpi-ico b" style="background:#64748b;"><i class="bi bi-journal-text"></i></span><div><small class="lbl">Solo registrados</small><div class="val"><?= (int)$conteos['registrado'] ?></div></div></div></div>
    </div>

    <div class="panel-2">
        <form action="<?= url('/admin/correos') ?>" method="GET" class="f-bar mb-3">
            <div class="fld" style="flex:1;min-width:220px;">
                <label for="cq">Buscar</label>
                <input type="text" class="form-control" id="cq" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Correo del cliente o asunto...">
            </div>
            <div class="fld">
                <label for="cestado">Estado</label>
                <select class="form-select" id="cestado" name="estado">
                    <option value="">Todos</option>
                    <option value="fallido" <?= $estado === 'fallido' ? 'selected' : '' ?>>Fallidos</option>
                    <option value="enviado" <?= $estado === 'enviado' ? 'selected' : '' ?>>Enviados</option>
                    <option value="registrado" <?= $estado === 'registrado' ? 'selected' : '' ?>>Solo registrados</option>
                </select>
            </div>
            <button type="submit" class="btn btn-sm fw-bold" style="background:#101c33;color:#fff;border-radius:9px;padding:9px 18px;"><i class="bi bi-search me-1"></i> Buscar</button>
            <a href="<?= url('/admin/correos') ?>" class="btn btn-sm btn-outline-secondary" style="border-radius:9px;padding:9px 16px;">Limpiar</a>
        </form>

        <div class="table-responsive">
            <table class="tbl tbl-cards">
                <thead><tr><th>#</th><th>Fecha</th><th>Para</th><th>Asunto</th><th>Estado</th><th>Intentos</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                    <?php if (empty($correos)): ?>
                        <tr><td colspan="7" class="text-center py-4 text-muted">No hay correos con esos filtros.</td></tr>
                    <?php else: foreach ($correos as $c): ?>
                        <?php
                            [$txtEst, $clsEst] = $estadoTxt[(string)$c['estado']] ?? ['—', 'fin'];
                            $puedeReintentar = $c['estado'] === 'fallido' && (int)$c['reintentable'] === 1 && (int)$c['tiene_cuerpo'] === 1 && (int)$c['intentos'] < $maxIntentos;
                        ?>
                        <tr>
                            <td data-label="#" class="fw-bold text-muted">#<?= (int)$c['id'] ?></td>
                            <td data-label="Fecha" class="small text-muted"><?= date('d/m/Y H:i', strtotime((string)$c['created_at'])) ?></td>
                            <td data-label="Para"><div class="fw-semibold"><?= htmlspecialchars((string)$c['nombre']) ?></div><small class="text-muted"><?= htmlspecialchars((string)$c['destinatario']) ?></small></td>
                            <td data-label="Asunto"><?= htmlspecialchars((string)$c['asunto']) ?></td>
                            <td data-label="Estado">
                                <span class="pill <?= $clsEst ?>"><?= $txtEst ?></span>
                                <?php if (!empty($c['ultimo_error']) && $c['estado'] === 'fallido'): ?><div class="err-correo mt-1"><?= htmlspecialchars((string)$c['ultimo_error']) ?></div><?php endif; ?>
                            </td>
                            <td data-label="Intentos"><?= (int)$c['intentos'] ?> / <?= (int)$maxIntentos ?></td>
                            <td data-label="Acciones" class="text-end">
                                <?php if ($puedeReintentar && $smtpListo): ?>
                                    <form action="<?= url('/admin/correos/reintentar/' . (int)$c['id']) ?>" method="POST" class="d-inline" onsubmit="this.querySelector('button').disabled=true;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="volver" value="<?= htmlspecialchars($volverQs) ?>">
                                        <button type="submit" class="btn-reint"><i class="bi bi-arrow-repeat"></i> Reintentar</button>
                                    </form>
                                <?php elseif ($c['estado'] === 'fallido' && (int)$c['reintentable'] !== 1): ?>
                                    <span class="small text-muted" title="Lleva un enlace de un solo uso: el cliente debe pedir otro">No se reintenta</span>
                                <?php else: ?>
                                    <span class="small text-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPaginas > 1): ?>
            <nav class="pag" aria-label="Páginas de correos">
                <span>Página <?= (int)$pagina ?> de <?= (int)$totalPaginas ?> · <?= (int)$total ?> correos</span>
                <div class="d-flex flex-wrap gap-1">
                    <?php if ($pagina > 1): ?><a href="<?= $urlPagina($pagina - 1) ?>"><i class="bi bi-chevron-left"></i></a><?php endif; ?>
                    <?php for ($n = max(1, $pagina - 2); $n <= min($totalPaginas, $pagina + 2); $n++): ?>
                        <?php if ($n === $pagina): ?><span class="act"><?= $n ?></span><?php else: ?><a href="<?= $urlPagina($n) ?>"><?= $n ?></a><?php endif; ?>
                    <?php endfor; ?>
                    <?php if ($pagina < $totalPaginas): ?><a href="<?= $urlPagina($pagina + 1) ?>"><i class="bi bi-chevron-right"></i></a><?php endif; ?>
                </div>
            </nav>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require VIEWS_PATH . DIRECTORY_SEPARATOR . 'layout' . DIRECTORY_SEPARATOR . 'admin_bottom.php'; ?>
