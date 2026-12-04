<?php
declare(strict_types=1);

/** @var array<int, array<string, mixed>> $usuarios */
/** @var int $totalUsuarios */
/** @var array{q: string, rol: string, estado: string} $filtros */
/** @var int $pagina */
/** @var int $totalPaginas */
/** @var bool $activacionLista */

$filtros = $filtros ?? ['q' => '', 'rol' => '', 'estado' => ''];
$pagina = $pagina ?? 1;
$totalPaginas = $totalPaginas ?? 1;
$totalUsuarios = $totalUsuarios ?? count($usuarios ?? []);
$activacionLista = $activacionLista ?? false;
$miId = (int)($_SESSION['usuario_id'] ?? 0);

// Query string actual (sin la página) para conservar los filtros al paginar y al volver de una acción
$qsFiltros = http_build_query(array_filter($filtros, static fn($v) => $v !== ''));
$urlPagina = static fn(int $n): string => url('/admin/usuarios?' . ltrim($qsFiltros . '&pagina=' . $n, '&'));
$volverQs = '?' . ltrim($qsFiltros . '&pagina=' . $pagina, '&');
?>
<?php require VIEWS_PATH . DIRECTORY_SEPARATOR . 'layout' . DIRECTORY_SEPARATOR . 'admin_top.php'; ?>

<style>
    .f-bar { display: flex; gap: 8px; flex-wrap: wrap; align-items: flex-end; }
    .f-bar .fld { display: flex; flex-direction: column; gap: 4px; }
    .f-bar label { font-size: .68rem; font-weight: 700; color: #7c8aa0; text-transform: uppercase; letter-spacing: .4px; }
    .f-bar .form-control, .f-bar .form-select { font-size: .85rem; border-radius: 9px; }
    .btn-cuenta { display: inline-flex; align-items: center; gap: 6px; min-height: 34px; padding: 0 12px; border-radius: 8px; font-size: .8rem; font-weight: 700; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; }
    .btn-cuenta.off { color: #b91c1c; border-color: #f3c2c2; }
    .btn-cuenta.off:hover { background: #dc2626; color: #fff; border-color: #dc2626; }
    .btn-cuenta.on { color: #166534; border-color: #bbf7d0; background: #f0fdf4; }
    .btn-cuenta.on:hover { background: #16a34a; color: #fff; border-color: #16a34a; }
    .pag { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; justify-content: space-between; margin-top: 14px; font-size: .85rem; color: #64748b; }
    .pag a, .pag span.act { display: inline-flex; align-items: center; justify-content: center; min-width: 36px; height: 36px; padding: 0 10px; border-radius: 8px; border: 1px solid #dbe3ec; background: #fff; color: #101c33; font-weight: 700; text-decoration: none; }
    .pag span.act { background: #1a7a3a; border-color: #1a7a3a; color: #fff; }
    .pag a:hover { border-color: #1a7a3a; color: #1a7a3a; }
    tr.cuenta-inactiva td { color: #94a3b8; }
</style>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="adm-h1">Usuarios</h1>
        <p class="adm-sub">Clientes y administradores registrados (<?= (int)$totalUsuarios ?> <?= $totalUsuarios === 1 ? 'cuenta' : 'cuentas' ?> con estos filtros). Desactivar una cuenta no borra sus reservas ni pagos: solo impide iniciar sesión.</p>
    </div>
</div>

<?php if (!$activacionLista): ?>
    <div class="alert alert-warning py-2 small" style="border-radius:10px;">
        <i class="bi bi-exclamation-triangle me-1"></i> Para activar o desactivar cuentas aplica la migración <code>database/migrations/022_usuarios_activo.sql</code>.
    </div>
<?php endif; ?>

<div class="panel-2">
    <form action="<?= url('/admin/usuarios') ?>" method="GET" class="f-bar mb-3">
        <div class="fld" style="flex:1;min-width:220px;">
            <label for="uq">Buscar</label>
            <input type="text" class="form-control" id="uq" name="q" value="<?= htmlspecialchars($filtros['q']) ?>" placeholder="Nombre, correo o teléfono...">
        </div>
        <div class="fld">
            <label for="urol">Rol</label>
            <select class="form-select" id="urol" name="rol">
                <option value="">Todos</option>
                <option value="cliente" <?= $filtros['rol'] === 'cliente' ? 'selected' : '' ?>>Clientes</option>
                <option value="admin" <?= $filtros['rol'] === 'admin' ? 'selected' : '' ?>>Administradores</option>
            </select>
        </div>
        <?php if ($activacionLista): ?>
        <div class="fld">
            <label for="uestado">Estado</label>
            <select class="form-select" id="uestado" name="estado">
                <option value="">Todos</option>
                <option value="activo" <?= $filtros['estado'] === 'activo' ? 'selected' : '' ?>>Activas</option>
                <option value="inactivo" <?= $filtros['estado'] === 'inactivo' ? 'selected' : '' ?>>Desactivadas</option>
            </select>
        </div>
        <?php endif; ?>
        <button type="submit" class="btn btn-sm fw-bold" style="background:#101c33;color:#fff;border-radius:9px;padding:9px 18px;">
            <i class="bi bi-search me-1"></i> Buscar
        </button>
        <a href="<?= url('/admin/usuarios') ?>" class="btn btn-sm btn-outline-secondary" style="border-radius:9px;padding:9px 16px;">Limpiar</a>
    </form>

    <div class="table-responsive">
        <table class="tbl tbl-cards">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nombre</th>
                    <th>Correo</th>
                    <th>Teléfono</th>
                    <th>Rol</th>
                    <th>Estado</th>
                    <th>Registro</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($usuarios)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-4 text-muted">No hay usuarios con esos filtros.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($usuarios as $u): ?>
                        <?php $activa = (int)($u['activo'] ?? 1) === 1; $esYo = (int)$u['id'] === $miId; ?>
                        <tr class="<?= $activa ? '' : 'cuenta-inactiva' ?>">
                            <td data-label="ID" class="fw-bold text-muted">#<?= (int)$u['id'] ?></td>
                            <td data-label="Nombre" class="fw-semibold text-dark">
                                <?= htmlspecialchars((string)$u['nombre']) ?>
                                <?php if (!empty($u['google_id'])): ?><i class="bi bi-google ms-1 text-muted" title="Usa Google para entrar"></i><?php endif; ?>
                                <?php if ($esYo): ?><span class="badge bg-light text-dark border ms-1">Tú</span><?php endif; ?>
                            </td>
                            <td data-label="Correo">
                                <a href="mailto:<?= htmlspecialchars((string)$u['email']) ?>" class="text-decoration-none"><?= htmlspecialchars((string)$u['email']) ?></a>
                            </td>
                            <td data-label="Teléfono"><?= htmlspecialchars((string)($u['telefono'] ?: 'No registrado')) ?></td>
                            <td data-label="Rol">
                                <span class="pill <?= $u['rol'] === 'admin' ? 'ok' : 'fin' ?>"><?= $u['rol'] === 'admin' ? 'Administrador' : 'Cliente' ?></span>
                            </td>
                            <td data-label="Estado">
                                <span class="pill <?= $activa ? 'ok' : 'bad' ?>"><?= $activa ? 'Activa' : 'Desactivada' ?></span>
                            </td>
                            <td data-label="Registro" class="text-muted small"><?= date('d/m/Y H:i', strtotime((string)$u['created_at'])) ?></td>
                            <td data-label="Acciones" class="text-end">
                                <?php if ($activacionLista && !$esYo): ?>
                                    <form action="<?= url('/admin/usuarios/estado/' . (int)$u['id']) ?>" method="POST" class="d-inline"
                                          onsubmit="return confirm('<?= $activa ? '¿Desactivar' : '¿Activar' ?> la cuenta de <?= htmlspecialchars((string)$u['nombre'], ENT_QUOTES) ?>?<?= $activa ? '\n\nNo podrá iniciar sesión. Sus reservas y pagos se conservan.' : '' ?>');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="accion" value="<?= $activa ? 'desactivar' : 'activar' ?>">
                                        <input type="hidden" name="volver" value="<?= htmlspecialchars($volverQs) ?>">
                                        <?php if ($activa): ?>
                                            <button type="submit" class="btn-cuenta off"><i class="bi bi-person-slash"></i> Desactivar</button>
                                        <?php else: ?>
                                            <button type="submit" class="btn-cuenta on"><i class="bi bi-person-check"></i> Activar</button>
                                        <?php endif; ?>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPaginas > 1): ?>
        <nav class="pag" aria-label="Páginas de usuarios">
            <span>Página <?= (int)$pagina ?> de <?= (int)$totalPaginas ?></span>
            <div class="d-flex flex-wrap gap-1">
                <?php if ($pagina > 1): ?><a href="<?= $urlPagina($pagina - 1) ?>" aria-label="Anterior"><i class="bi bi-chevron-left"></i></a><?php endif; ?>
                <?php for ($n = max(1, $pagina - 2); $n <= min($totalPaginas, $pagina + 2); $n++): ?>
                    <?php if ($n === $pagina): ?><span class="act"><?= $n ?></span><?php else: ?><a href="<?= $urlPagina($n) ?>"><?= $n ?></a><?php endif; ?>
                <?php endfor; ?>
                <?php if ($pagina < $totalPaginas): ?><a href="<?= $urlPagina($pagina + 1) ?>" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></a><?php endif; ?>
            </div>
        </nav>
    <?php endif; ?>
</div>

<?php require VIEWS_PATH . DIRECTORY_SEPARATOR . 'layout' . DIRECTORY_SEPARATOR . 'admin_bottom.php'; ?>
