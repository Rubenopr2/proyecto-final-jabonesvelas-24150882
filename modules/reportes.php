<?php
// Dashboard de reportes: ejecuta los procedimientos almacenados con CALL.
require_once __DIR__ . '/../includes/auth.php';
requiereRol('admin', 'auditor');

$pdo = pdoActual();

$reportes = [
    'ventas_dia' => 'Ventas por día',
    'top'        => 'Productos más vendidos',
    'artesanos'  => 'Ventas por artesano',
    'sin_compras' => 'Clientes sin compras',
];
$r = isset($reportes[$_GET['r'] ?? '']) ? $_GET['r'] : 'ventas_dia';

$fecha = fn(string $k, string $def) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET[$k] ?? '') ? $_GET[$k] : $def;
$desde = $fecha('desde', date('Y-m-d', strtotime('-30 days')));
$hasta = $fecha('hasta', date('Y-m-d'));
$limite = max(1, min(100, (int) ($_GET['limite'] ?? 10)));
$dias   = max(1, min(3650, (int) ($_GET['dias'] ?? 30)));

$filas = []; $total = null; $error = null;
try {
    switch ($r) {
        case 'ventas_dia':
            $filas = llamar($pdo, 'CALL sp_reporte_ventas_dia(?, ?, @total)', [$desde, $hasta]);
            $total = $pdo->query('SELECT @total')->fetchColumn();
            break;
        case 'top':
            $filas = llamar($pdo, 'CALL sp_top_productos(?, ?, ?)', [$desde, $hasta, $limite]);
            break;
        case 'artesanos':
            $filas = llamar($pdo, 'CALL sp_ventas_por_artesano(?, ?)', [$desde, $hasta]);
            break;
        case 'sin_compras':
            $filas = llamar($pdo, 'CALL sp_clientes_sin_compras(?)', [$dias]);
            break;
    }
} catch (PDOException $ex) {
    $error = mensajeError($ex);
}

$titulo = 'Reportes';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="mb-4 text-2xl font-semibold">Reportes</h1>
<div class="mb-4 flex flex-wrap gap-2">
    <?php foreach ($reportes as $k => $l): ?>
    <a href="?r=<?= $k ?>" class="rounded-full px-4 py-1.5 text-sm <?= $r === $k ? 'bg-brand-600 text-white' : 'bg-white text-stone-600 ring-1 ring-stone-200 hover:bg-stone-50' ?>"><?= e($l) ?></a>
    <?php endforeach; ?>
</div>

<form class="mb-5 flex flex-wrap items-end gap-3" method="get">
    <input type="hidden" name="r" value="<?= e($r) ?>">
    <?php if ($r === 'sin_compras'): ?>
        <div><label class="<?= CLS_LABEL ?>">Sin comprar en los últimos (días)</label><input class="<?= CLS_INPUT ?>" type="number" min="1" name="dias" value="<?= $dias ?>"></div>
    <?php else: ?>
        <div><label class="<?= CLS_LABEL ?>">Desde</label><input class="<?= CLS_INPUT ?>" type="date" name="desde" value="<?= e($desde) ?>"></div>
        <div><label class="<?= CLS_LABEL ?>">Hasta</label><input class="<?= CLS_INPUT ?>" type="date" name="hasta" value="<?= e($hasta) ?>"></div>
    <?php endif; ?>
    <?php if ($r === 'top'): ?>
        <div><label class="<?= CLS_LABEL ?>">Mostrar</label><input class="<?= CLS_INPUT ?> w-24" type="number" min="1" max="100" name="limite" value="<?= $limite ?>"></div>
    <?php endif; ?>
    <button class="<?= CLS_BTN ?>">Generar</button>
</form>

<?php if ($error): ?>
    <div class="rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-700"><?= e($error) ?></div>
<?php else: ?>
    <?php if ($r === 'ventas_dia' && $filas): $max = max(array_map(fn($f) => (float) $f['total_vendido'], $filas)) ?: 1; ?>
    <div class="mb-5 rounded-xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
        <div class="mb-3 flex items-baseline justify-between"><h2 class="font-semibold">Ventas por día</h2>
            <div class="text-sm text-stone-500">Total del periodo: <strong class="text-lg text-brand-700"><?= e(dinero($total)) ?></strong></div></div>
        <div class="space-y-1.5">
        <?php foreach ($filas as $f): ?>
            <div class="flex items-center gap-3 text-xs">
                <span class="w-20 shrink-0 text-stone-500"><?= e(date('d/m/Y', strtotime($f['dia']))) ?></span>
                <div class="h-5 flex-1 rounded bg-stone-100"><div class="h-5 rounded bg-brand-500" style="width: <?= round(((float) $f['total_vendido'] / $max) * 100, 1) ?>%"></div></div>
                <span class="w-24 shrink-0 text-right font-medium"><?= e(dinero($f['total_vendido'])) ?></span>
            </div>
        <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    <div class="rounded-xl bg-white p-2 shadow-sm ring-1 ring-stone-200">
        <?= tablaHtml($filas, ['total_vendido', 'ticket_promedio', 'ingresos', 'costo', 'utilidad']) ?>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
