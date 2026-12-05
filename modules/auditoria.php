<?php
require_once __DIR__ . '/../includes/auth.php';
requiereRol('admin', 'auditor');

$pdo   = pdoActual();
$tabla = $_GET['tabla'] ?? '';
$accion = $_GET['accion'] ?? '';

$tablas  = $pdo->query('SELECT DISTINCT tabla_afectada FROM auditoria ORDER BY 1')->fetchAll(PDO::FETCH_COLUMN);
$acciones = $pdo->query('SELECT DISTINCT accion FROM auditoria ORDER BY 1')->fetchAll(PDO::FETCH_COLUMN);

$sql = 'SELECT id_auditoria AS id, fecha_evento AS fecha, usuario_bd AS usuario, tabla_afectada AS tabla,
               accion, id_registro AS registro, detalle FROM auditoria WHERE 1 = 1';
$par = [];
if (in_array($tabla, $tablas, true))    { $sql .= ' AND tabla_afectada = ?'; $par[] = $tabla; }
if (in_array($accion, $acciones, true)) { $sql .= ' AND accion = ?';         $par[] = $accion; }
$st = $pdo->prepare($sql . ' ORDER BY fecha_evento DESC, id_auditoria DESC LIMIT 200');
$st->execute($par);

$titulo = 'Auditoría';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="mb-1 text-2xl font-semibold">Bitácora de auditoría</h1>
<p class="mb-4 text-sm text-stone-500">La llenan los triggers; muestra los últimos 200 eventos.</p>
<form class="mb-4 flex flex-wrap gap-3" method="get">
    <select class="<?= CLS_INPUT ?> max-w-[12rem]" name="tabla"><option value="">Todas las tablas</option>
        <?php foreach ($tablas as $t): ?><option <?= $tabla === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
    <select class="<?= CLS_INPUT ?> max-w-[14rem]" name="accion"><option value="">Todas las acciones</option>
        <?php foreach ($acciones as $a): ?><option <?= $accion === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select>
    <button class="<?= CLS_BTN2 ?>">Filtrar</button>
</form>
<div class="rounded-xl bg-white p-2 shadow-sm ring-1 ring-stone-200"><?= tablaHtml($st->fetchAll()) ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
