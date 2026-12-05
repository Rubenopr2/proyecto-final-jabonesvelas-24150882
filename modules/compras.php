<?php
// Compras de insumos: admin registra/recibe/cancela; auditor consulta.
require_once __DIR__ . '/../includes/auth.php';
requiereRol('admin', 'auditor');

$pdo     = pdoActual();
$esAdmin = esRol('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requiereRol('admin');
    csrfVerificar();
    $id = (int) ($_POST['id_compra'] ?? 0);
    try {
        if (($_POST['accion'] ?? '') === 'recibir') {
            llamar($pdo, 'CALL sp_recibir_compra(?, @lineas)', [$id]);     // el trigger suma el stock
            flash('ok', 'Compra recibida: el stock de insumos se actualizó.');
        } elseif (($_POST['accion'] ?? '') === 'cancelar') {
            $pdo->prepare("UPDATE compras SET estado = 'cancelada' WHERE id_compra = ?")->execute([$id]);
            flash('ok', 'Compra cancelada.');
        }
    } catch (PDOException $ex) {
        flash('error', mensajeError($ex));
    }
    redirect('/modules/compras.php' . ($id ? '?ver=' . $id : ''));
}

$compras = $pdo->query(
    "SELECT c.id_compra, c.folio, c.fecha_compra, c.fecha_recepcion, c.total, c.estado,
            p.nombre AS proveedor, u.nombre_completo AS registro
       FROM compras c
       JOIN proveedores p       ON p.id_proveedor = c.id_proveedor
       JOIN v_usuarios_seguro u ON u.id_usuario   = c.id_usuario
      ORDER BY c.fecha_compra DESC, c.id_compra DESC"
)->fetchAll();

$ver = (int) ($_GET['ver'] ?? 0);
$detalle = [];
if ($ver) {
    $st = $pdo->prepare(
        "SELECT i.nombre AS insumo, i.unidad_medida AS unidad, d.cantidad, d.precio_unitario, d.subtotal
           FROM detalle_compras d JOIN insumos i ON i.id_insumo = d.id_insumo WHERE d.id_compra = ?"
    );
    $st->execute([$ver]);
    $detalle = $st->fetchAll();
}

$insumos = $pdo->query(
    "SELECT i.nombre, i.unidad_medida AS unidad, i.stock, i.stock_minimo AS minimo, p.nombre AS proveedor
       FROM insumos i JOIN proveedores p ON p.id_proveedor = i.id_proveedor
      WHERE i.activo = 1 ORDER BY (i.stock < i.stock_minimo) DESC, i.nombre"
)->fetchAll();

$titulo = 'Compras';
require __DIR__ . '/../includes/header.php';
$cls = ['recibida' => 'bg-emerald-100 text-emerald-700', 'pendiente' => 'bg-amber-100 text-amber-700', 'cancelada' => 'bg-rose-100 text-rose-700'];
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold">Compras de insumos</h1>
    <?php if ($esAdmin): ?><a class="<?= CLS_BTN ?>" href="<?= e(url('/modules/compras_nueva.php')) ?>">+ Nueva compra</a><?php endif; ?>
</div>

<div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-stone-200">
<table class="min-w-full text-sm">
    <thead class="bg-stone-100 text-left text-xs uppercase tracking-wide text-stone-500"><tr>
        <th class="px-3 py-2">Folio</th><th class="px-3 py-2">Proveedor</th><th class="px-3 py-2">Fecha</th>
        <th class="px-3 py-2">Recepción</th><th class="px-3 py-2 text-right">Total</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2"></th></tr></thead>
    <tbody class="divide-y divide-stone-100">
    <?php foreach ($compras as $c): ?>
    <tr class="<?= $ver === (int) $c['id_compra'] ? 'bg-brand-50' : '' ?>">
        <td class="px-3 py-2 font-medium"><a class="text-brand-700 hover:underline" href="?ver=<?= (int) $c['id_compra'] ?>"><?= e($c['folio']) ?></a></td>
        <td class="px-3 py-2"><?= e($c['proveedor']) ?></td>
        <td class="px-3 py-2"><?= e(fechaHora($c['fecha_compra'])) ?></td>
        <td class="px-3 py-2"><?= e(fechaHora($c['fecha_recepcion'])) ?></td>
        <td class="px-3 py-2 text-right"><?= e(dinero($c['total'])) ?></td>
        <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs <?= $cls[$c['estado']] ?>"><?= e($c['estado']) ?></span></td>
        <td class="whitespace-nowrap px-3 py-2 text-right">
        <?php if ($esAdmin && $c['estado'] === 'pendiente'): ?>
            <form method="post" class="inline" onsubmit="return confirm('¿Marcar como recibida? Se sumarán los insumos al inventario.')">
                <?= csrfCampo() ?><input type="hidden" name="accion" value="recibir"><input type="hidden" name="id_compra" value="<?= (int) $c['id_compra'] ?>">
                <button class="text-emerald-700 hover:underline">Recibir</button></form>
        <?php endif; ?>
        <?php if ($esAdmin && $c['estado'] !== 'cancelada'): ?>
            <form method="post" class="inline" onsubmit="return confirm('¿Cancelar esta compra?')">
                <?= csrfCampo() ?><input type="hidden" name="accion" value="cancelar"><input type="hidden" name="id_compra" value="<?= (int) $c['id_compra'] ?>">
                <button class="ml-2 text-rose-600 hover:underline">Cancelar</button></form>
        <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php if (!$compras): ?><p class="p-6 text-center text-sm text-stone-500">Aún no hay compras.</p><?php endif; ?>
</div>

<?php if ($ver && $detalle): ?>
<section class="mt-6 rounded-xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
    <h2 class="mb-3 font-semibold">Detalle de la compra</h2>
    <?= tablaHtml($detalle, ['precio_unitario', 'subtotal']) ?>
</section>
<?php endif; ?>

<section class="mt-8">
    <h2 class="mb-3 text-lg font-semibold">Stock de insumos</h2>
    <div class="rounded-xl bg-white p-2 shadow-sm ring-1 ring-stone-200"><?= tablaHtml($insumos) ?></div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
