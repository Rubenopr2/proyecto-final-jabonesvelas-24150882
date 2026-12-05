<?php
require_once __DIR__ . '/../includes/auth.php';
requiereRol('admin', 'vendedor', 'auditor');

$pdo = pdoActual();
$tp  = tablaProductos();

$hoy = $pdo->query(
    "SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS t FROM ventas
      WHERE estado = 'completada' AND fecha_venta >= CURDATE()
        AND fecha_venta < CURDATE() + INTERVAL 1 DAY"
)->fetch();

$mes = $pdo->query(
    "SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS t FROM ventas
      WHERE estado = 'completada' AND fecha_venta >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"
)->fetch();

$bajos = $pdo->query("SELECT sku, nombre, stock, stock_minimo FROM $tp
                       WHERE activo = 1 AND stock < stock_minimo ORDER BY stock LIMIT 6")->fetchAll();

$alertas = null;
if (esRol('admin', 'auditor')) {
    $alertas = (int) $pdo->query('SELECT COUNT(*) FROM alertas_stock WHERE atendida = 0')->fetchColumn();
}

$ultimas = $pdo->query(
    "SELECT v.id_venta, v.folio, v.fecha_venta, v.total, v.estado, u.nombre_completo AS vendedor
       FROM ventas v JOIN v_usuarios_seguro u ON u.id_usuario = v.id_usuario
      ORDER BY v.fecha_venta DESC, v.id_venta DESC LIMIT 6"
)->fetchAll();

$titulo = 'Inicio';
require __DIR__ . '/../includes/header.php';

$tarjetas = [
    ['Ventas de hoy',   dinero($hoy['t']), $hoy['n'] . ' ventas'],
    ['Ventas del mes',  dinero($mes['t']), $mes['n'] . ' ventas'],
    ['Stock bajo',      (string) count($bajos), 'productos bajo el mínimo'],
];
if ($alertas !== null) $tarjetas[] = ['Alertas pendientes', (string) $alertas, 'sin atender'];
?>
<h1 class="mb-1 text-2xl font-semibold">Hola, <?= e(explode(' ', $_SESSION['nombre'])[0]) ?></h1>
<p class="mb-6 text-sm text-stone-500">Resumen de la tienda</p>

<div class="mb-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <?php foreach ($tarjetas as [$t, $v, $s]): ?>
    <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
        <div class="text-xs font-semibold uppercase tracking-wide text-stone-500"><?= e($t) ?></div>
        <div class="mt-1 text-2xl font-semibold text-brand-700"><?= e($v) ?></div>
        <div class="text-xs text-stone-400"><?= e($s) ?></div>
    </div>
    <?php endforeach; ?>
</div>

<div class="grid gap-6 lg:grid-cols-2">
    <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
        <h2 class="mb-3 font-semibold">Últimas ventas</h2>
        <?php if (!$ultimas): ?>
            <p class="text-sm text-stone-500">Aún no hay ventas registradas.</p>
        <?php else: ?>
        <table class="w-full text-sm">
            <?php foreach ($ultimas as $v): ?>
            <tr class="border-b border-stone-100 last:border-0">
                <td class="py-2"><a class="font-medium text-brand-700 hover:underline"
                    href="<?= e(url('/modules/ventas_ver.php?id=' . $v['id_venta'])) ?>"><?= e($v['folio']) ?></a>
                    <div class="text-xs text-stone-400"><?= e(fechaHora($v['fecha_venta'])) ?> · <?= e($v['vendedor']) ?></div></td>
                <td class="py-2 text-right"><?= e(dinero($v['total'])) ?>
                    <?php if ($v['estado'] !== 'completada'): ?>
                        <div class="text-xs text-rose-600"><?= e($v['estado']) ?></div><?php endif; ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
    </section>

    <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
        <h2 class="mb-3 font-semibold">Productos con stock bajo</h2>
        <?php if (!$bajos): ?>
            <p class="text-sm text-stone-500">Todo el inventario está sobre el mínimo.</p>
        <?php else: ?>
        <table class="w-full text-sm">
            <?php foreach ($bajos as $b): ?>
            <tr class="border-b border-stone-100 last:border-0">
                <td class="py-2"><?= e($b['nombre']) ?> <span class="text-xs text-stone-400"><?= e($b['sku']) ?></span></td>
                <td class="py-2 text-right font-medium text-rose-600"><?= (int) $b['stock'] ?> / <?= (int) $b['stock_minimo'] ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
