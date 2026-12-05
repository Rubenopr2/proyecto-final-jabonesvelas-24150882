<?php
require_once __DIR__ . '/../includes/auth.php';
requiereRol('admin', 'vendedor', 'auditor');

$pdo    = pdoActual();
$desde  = $_GET['desde'] ?? date('Y-m-d', strtotime('-30 days'));
$hasta  = $_GET['hasta'] ?? date('Y-m-d');
$estado = $_GET['estado'] ?? '';
$q      = trim($_GET['q'] ?? '');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) $desde = date('Y-m-d', strtotime('-30 days'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) $hasta = date('Y-m-d');

$sql = "SELECT v.id_venta, v.folio, v.fecha_venta, v.total, v.estado,
               CONCAT(c.nombre, ' ', c.apellido) AS cliente, u.nombre_completo AS vendedor,
               (SELECT GROUP_CONCAT(DISTINCT p.metodo SEPARATOR ', ') FROM pagos p WHERE p.id_venta = v.id_venta) AS pago
          FROM ventas v
          JOIN v_usuarios_seguro u ON u.id_usuario = v.id_usuario
          LEFT JOIN clientes c     ON c.id_cliente = v.id_cliente
         WHERE v.fecha_venta >= ? AND v.fecha_venta < DATE_ADD(?, INTERVAL 1 DAY)";
$par = [$desde, $hasta];
if (in_array($estado, ['pendiente', 'completada', 'cancelada'], true)) { $sql .= ' AND v.estado = ?'; $par[] = $estado; }
if ($q !== '') { $sql .= ' AND v.folio LIKE ?'; $par[] = "%$q%"; }
$sql .= ' ORDER BY v.fecha_venta DESC, v.id_venta DESC LIMIT 200';

$st = $pdo->prepare($sql);
$st->execute($par);
$ventas = $st->fetchAll();
$suma = array_sum(array_map(fn($v) => $v['estado'] === 'completada' ? (float) $v['total'] : 0, $ventas));

$titulo = 'Ventas';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold">Ventas</h1>
    <?php if (esRol('admin', 'vendedor')): ?><a class="<?= CLS_BTN ?>" href="<?= e(url('/modules/ventas_nueva.php')) ?>">+ Nueva venta</a><?php endif; ?>
</div>

<form class="mb-4 flex flex-wrap items-end gap-3" method="get">
    <div><label class="<?= CLS_LABEL ?>">Desde</label><input class="<?= CLS_INPUT ?>" type="date" name="desde" value="<?= e($desde) ?>"></div>
    <div><label class="<?= CLS_LABEL ?>">Hasta</label><input class="<?= CLS_INPUT ?>" type="date" name="hasta" value="<?= e($hasta) ?>"></div>
    <div><label class="<?= CLS_LABEL ?>">Estado</label>
        <select class="<?= CLS_INPUT ?>" name="estado"><option value="">Todos</option>
        <?php foreach (['completada', 'pendiente', 'cancelada'] as $s): ?>
            <option <?= $estado === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div>
    <div><label class="<?= CLS_LABEL ?>">Folio</label><input class="<?= CLS_INPUT ?>" name="q" value="<?= e($q) ?>" placeholder="V-2026-…"></div>
    <button class="<?= CLS_BTN2 ?>">Filtrar</button>
</form>

<div class="mb-2 text-sm text-stone-500"><?= count($ventas) ?> ventas · completadas suman <strong class="text-stone-800"><?= e(dinero($suma)) ?></strong></div>
<div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-stone-200">
<table class="min-w-full text-sm">
    <thead class="bg-stone-100 text-left text-xs uppercase tracking-wide text-stone-500"><tr>
        <th class="px-3 py-2">Folio</th><th class="px-3 py-2">Fecha</th><th class="px-3 py-2">Cliente</th>
        <th class="px-3 py-2">Vendedor</th><th class="px-3 py-2">Pago</th><th class="px-3 py-2 text-right">Total</th><th class="px-3 py-2">Estado</th></tr></thead>
    <tbody class="divide-y divide-stone-100">
    <?php foreach ($ventas as $v): $cls = ['completada' => 'bg-emerald-100 text-emerald-700', 'cancelada' => 'bg-rose-100 text-rose-700', 'pendiente' => 'bg-amber-100 text-amber-700'][$v['estado']]; ?>
    <tr class="hover:bg-stone-50">
        <td class="px-3 py-2"><a class="font-medium text-brand-700 hover:underline" href="<?= e(url('/modules/ventas_ver.php?id=' . $v['id_venta'])) ?>"><?= e($v['folio']) ?></a></td>
        <td class="px-3 py-2"><?= e(fechaHora($v['fecha_venta'])) ?></td>
        <td class="px-3 py-2"><?= e($v['cliente'] ?? 'Público general') ?></td>
        <td class="px-3 py-2"><?= e($v['vendedor']) ?></td>
        <td class="px-3 py-2"><?= e($v['pago'] ?? '—') ?></td>
        <td class="px-3 py-2 text-right"><?= e(dinero($v['total'])) ?></td>
        <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs <?= $cls ?>"><?= e($v['estado']) ?></span></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php if (!$ventas): ?><p class="p-6 text-center text-sm text-stone-500">No hay ventas en este rango.</p><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
