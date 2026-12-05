<?php
require_once __DIR__ . '/../includes/auth.php';
requiereRol('admin', 'vendedor', 'auditor');

$pdo = pdoActual();
$tp  = tablaProductos();
$id  = (int) ($_GET['id'] ?? $_POST['id_venta'] ?? 0);

// Cancelar: pasa por sp_cancelar_venta; el trigger devuelve el stock.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requiereRol('admin', 'vendedor');
    csrfVerificar();
    try {
        llamar($pdo, 'CALL sp_cancelar_venta(?, ?, @devueltas)', [$id, trim($_POST['motivo'] ?? '')]);
        $dev = $pdo->query('SELECT @devueltas')->fetchColumn();
        flash('ok', "Venta cancelada. Se devolvieron $dev unidades al inventario.");
    } catch (PDOException $ex) {
        flash('error', mensajeError($ex));
    }
    redirect('/modules/ventas_ver.php?id=' . $id);
}

$st = $pdo->prepare(
    "SELECT v.*, CONCAT(c.nombre, ' ', c.apellido) AS cliente, u.nombre_completo AS vendedor
       FROM ventas v
       JOIN v_usuarios_seguro u ON u.id_usuario = v.id_usuario
       LEFT JOIN clientes c     ON c.id_cliente = v.id_cliente
      WHERE v.id_venta = ?"
);
$st->execute([$id]);
$v = $st->fetch();
if (!$v) { flash('error', 'Venta no encontrada.'); redirect('/modules/ventas.php'); }

$st = $pdo->prepare(
    "SELECT p.sku, p.nombre, d.cantidad, d.precio_unitario, d.subtotal
       FROM detalle_ventas d JOIN $tp p ON p.id_producto = d.id_producto
      WHERE d.id_venta = ? ORDER BY d.id_detalle_venta"
);
$st->execute([$id]);
$lineas = $st->fetchAll();

$st = $pdo->prepare('SELECT metodo, monto, referencia, fecha_pago FROM pagos WHERE id_venta = ?');
$st->execute([$id]);
$pagos = $st->fetchAll();

$titulo = 'Venta ' . $v['folio'];
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4 flex items-center justify-between">
    <h1 class="text-2xl font-semibold">Venta <?= e($v['folio']) ?>
        <?php if ($v['estado'] === 'cancelada'): ?><span class="ml-2 rounded-full bg-rose-100 px-2 py-0.5 align-middle text-xs text-rose-700">cancelada</span><?php endif; ?></h1>
    <div class="no-print flex gap-2">
        <button onclick="window.print()" class="<?= CLS_BTN2 ?>">Imprimir ticket</button>
        <a class="<?= CLS_BTN2 ?>" href="<?= e(url('/modules/ventas.php')) ?>">← Ventas</a>
    </div>
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-stone-200 lg:col-span-2">
        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-stone-500"><tr><th class="pb-2">Producto</th><th class="pb-2 text-right">Cant.</th><th class="pb-2 text-right">Precio</th><th class="pb-2 text-right">Subtotal</th></tr></thead>
            <tbody class="divide-y divide-stone-100">
            <?php foreach ($lineas as $l): ?>
            <tr><td class="py-2"><?= e($l['nombre']) ?> <span class="text-xs text-stone-400"><?= e($l['sku']) ?></span></td>
                <td class="py-2 text-right"><?= (int) $l['cantidad'] ?></td>
                <td class="py-2 text-right"><?= e(dinero($l['precio_unitario'])) ?></td>
                <td class="py-2 text-right"><?= e(dinero($l['subtotal'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot class="text-sm">
                <tr><td colspan="3" class="pt-3 text-right text-stone-500">Subtotal</td><td class="pt-3 text-right"><?= e(dinero($v['subtotal'])) ?></td></tr>
                <tr><td colspan="3" class="text-right text-stone-500">Descuento</td><td class="text-right">−<?= e(dinero($v['descuento'])) ?></td></tr>
                <tr><td colspan="3" class="text-right text-stone-500">IVA 16%</td><td class="text-right"><?= e(dinero($v['iva'])) ?></td></tr>
                <tr><td colspan="3" class="pt-1 text-right font-semibold">Total</td><td class="pt-1 text-right text-lg font-semibold text-brand-700"><?= e(dinero($v['total'])) ?></td></tr>
            </tfoot>
        </table>
    </section>

    <aside class="space-y-4">
        <section class="rounded-xl bg-white p-5 text-sm shadow-sm ring-1 ring-stone-200">
            <div><span class="text-stone-500">Fecha:</span> <?= e(fechaHora($v['fecha_venta'])) ?></div>
            <div><span class="text-stone-500">Cliente:</span> <?= e($v['cliente'] ?? 'Público general') ?></div>
            <div><span class="text-stone-500">Atendió:</span> <?= e($v['vendedor']) ?></div>
            <?php foreach ($pagos as $p): ?>
            <div class="mt-2 border-t border-stone-100 pt-2"><span class="text-stone-500">Pago:</span> <?= e($p['metodo']) ?> · <?= e(dinero($p['monto'])) ?>
                <?php if ($p['referencia']): ?><div class="text-xs text-stone-400">Ref. <?= e($p['referencia']) ?></div><?php endif; ?></div>
            <?php endforeach; ?>
        </section>

        <?php if ($v['estado'] !== 'cancelada' && esRol('admin', 'vendedor')): ?>
        <form method="post" class="no-print rounded-xl bg-white p-5 shadow-sm ring-1 ring-rose-200"
              onsubmit="return confirm('¿Cancelar esta venta? El stock regresará al inventario.')">
            <?= csrfCampo() ?><input type="hidden" name="id_venta" value="<?= $id ?>">
            <label class="<?= CLS_LABEL ?>">Motivo de cancelación</label>
            <input class="<?= CLS_INPUT ?>" name="motivo" required minlength="5" maxlength="150" placeholder="Ej. error de captura">
            <button class="mt-3 w-full rounded-lg bg-rose-600 px-4 py-2 text-sm font-medium text-white hover:bg-rose-700">Cancelar venta</button>
        </form>
        <?php endif; ?>
    </aside>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
