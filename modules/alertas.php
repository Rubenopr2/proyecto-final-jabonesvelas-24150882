<?php
require_once __DIR__ . '/../includes/auth.php';
requiereRol('admin', 'auditor');

$pdo = pdoActual();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requiereRol('admin');
    csrfVerificar();
    try {
        if (($_POST['accion'] ?? '') === 'generar') {
            llamar($pdo, 'CALL sp_generar_alertas_stock(@n)');
            $n = (int) $pdo->query('SELECT @n')->fetchColumn();
            flash('ok', $n > 0 ? "Se generaron $n alertas nuevas." : 'No hay artículos nuevos bajo el mínimo.');
        } elseif (($_POST['accion'] ?? '') === 'atender') {
            $pdo->prepare('UPDATE alertas_stock SET atendida = 1 WHERE id_alerta = ?')->execute([(int) $_POST['id_alerta']]);
            flash('ok', 'Alerta marcada como atendida.');
        }
    } catch (PDOException $ex) {
        flash('error', mensajeError($ex));
    }
    redirect('/modules/alertas.php');
}

$ver = ($_GET['ver'] ?? 'pendientes') === 'todas' ? 'todas' : 'pendientes';
$alertas = $pdo->query(
    "SELECT a.id_alerta, a.tipo_item, COALESCE(p.nombre, i.nombre) AS articulo,
            a.stock_actual, a.stock_minimo, a.fecha_alerta, a.atendida
       FROM alertas_stock a
       LEFT JOIN productos p ON p.id_producto = a.id_producto
       LEFT JOIN insumos   i ON i.id_insumo   = a.id_insumo"
    . ($ver === 'pendientes' ? ' WHERE a.atendida = 0' : '')
    . ' ORDER BY a.atendida, a.fecha_alerta DESC'
)->fetchAll();

$titulo = 'Alertas de stock';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold">Alertas de stock</h1>
    <div class="flex gap-2">
        <a class="<?= CLS_BTN2 ?>" href="?ver=<?= $ver === 'todas' ? 'pendientes' : 'todas' ?>"><?= $ver === 'todas' ? 'Ver solo pendientes' : 'Ver todas' ?></a>
        <?php if (esRol('admin')): ?>
        <form method="post"><?= csrfCampo() ?><input type="hidden" name="accion" value="generar"><button class="<?= CLS_BTN ?>">Revisar inventario ahora</button></form>
        <?php endif; ?>
    </div>
</div>
<div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-stone-200">
<table class="min-w-full text-sm">
    <thead class="bg-stone-100 text-left text-xs uppercase tracking-wide text-stone-500"><tr>
        <th class="px-3 py-2">Tipo</th><th class="px-3 py-2">Artículo</th><th class="px-3 py-2 text-right">Stock</th>
        <th class="px-3 py-2 text-right">Mínimo</th><th class="px-3 py-2">Fecha</th><th class="px-3 py-2">Estado</th><th></th></tr></thead>
    <tbody class="divide-y divide-stone-100">
    <?php foreach ($alertas as $a): ?>
    <tr class="<?= $a['atendida'] ? 'opacity-50' : '' ?>">
        <td class="px-3 py-2"><?= e($a['tipo_item']) ?></td><td class="px-3 py-2 font-medium"><?= e($a['articulo']) ?></td>
        <td class="px-3 py-2 text-right text-rose-600"><?= e(rtrim(rtrim($a['stock_actual'], '0'), '.')) ?></td>
        <td class="px-3 py-2 text-right"><?= e(rtrim(rtrim($a['stock_minimo'], '0'), '.')) ?></td>
        <td class="px-3 py-2"><?= e(fechaHora($a['fecha_alerta'])) ?></td>
        <td class="px-3 py-2"><?= $a['atendida'] ? 'Atendida' : 'Pendiente' ?></td>
        <td class="px-3 py-2 text-right"><?php if (!$a['atendida'] && esRol('admin')): ?>
            <form method="post"><?= csrfCampo() ?><input type="hidden" name="accion" value="atender"><input type="hidden" name="id_alerta" value="<?= (int) $a['id_alerta'] ?>">
            <button class="text-brand-700 hover:underline">Marcar atendida</button></form><?php endif; ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php if (!$alertas): ?><p class="p-6 text-center text-sm text-stone-500">Sin alertas<?= $ver === 'pendientes' ? ' pendientes' : '' ?>.</p><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
