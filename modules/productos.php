<?php
// CRUD del catálogo principal: productos (admin escribe; vendedor y auditor consultan).
require_once __DIR__ . '/../includes/auth.php';
requiereRol('admin', 'vendedor', 'auditor');

$pdo     = pdoActual();
$tp      = tablaProductos();
$esAdmin = esRol('admin');
$errores = [];
$accion  = $_GET['accion'] ?? 'listar';

// ---------- Acciones POST (solo admin) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requiereRol('admin');
    csrfVerificar();
    $post = $_POST['accion'] ?? '';
    $id   = (int) ($_POST['id_producto'] ?? 0);

    try {
        if ($post === 'toggle' && $id > 0) {
            $pdo->prepare('UPDATE productos SET activo = 1 - activo WHERE id_producto = ?')->execute([$id]);
            flash('ok', 'Estado del producto actualizado.');
            redirect('/modules/productos.php');
        }
        if ($post === 'eliminar' && $id > 0) {
            $pdo->prepare('DELETE FROM productos WHERE id_producto = ?')->execute([$id]);
            flash('ok', 'Producto eliminado.');
            redirect('/modules/productos.php');
        }
        if ($post === 'guardar') {
            $d = [
                'sku'              => strtoupper(trim($_POST['sku'] ?? '')),
                'nombre'           => trim($_POST['nombre'] ?? ''),
                'descripcion'      => trim($_POST['descripcion'] ?? '') ?: null,
                'id_categoria'     => (int) ($_POST['id_categoria'] ?? 0),
                'id_aroma'         => ($_POST['id_aroma'] ?? '') !== '' ? (int) $_POST['id_aroma'] : null,
                'id_artesano'      => (int) ($_POST['id_artesano'] ?? 0),
                'tipo'             => $_POST['tipo'] ?? '',
                'presentacion'     => trim($_POST['presentacion'] ?? ''),
                'peso_gramos'      => ($_POST['peso_gramos'] ?? '') !== '' ? (int) $_POST['peso_gramos'] : null,
                'ingredientes'     => trim($_POST['ingredientes'] ?? '') ?: null,
                'tiempo_quemado'   => ($_POST['tiempo_quemado'] ?? '') !== '' ? (int) $_POST['tiempo_quemado'] : null,
                'costo_produccion' => (float) ($_POST['costo_produccion'] ?? 0),
                'precio_venta'     => (float) ($_POST['precio_venta'] ?? 0),
                'stock'            => max(0, (int) ($_POST['stock'] ?? 0)),
                'stock_minimo'     => max(0, (int) ($_POST['stock_minimo'] ?? 0)),
                'es_vegano'        => isset($_POST['es_vegano']) ? 1 : 0,
            ];
            if ($d['tipo'] !== 'vela') $d['tiempo_quemado'] = null;   // regla: solo velas

            if ($d['sku'] === '' || $d['nombre'] === '' || $d['presentacion'] === '') $errores[] = 'SKU, nombre y presentación son obligatorios.';
            if (!in_array($d['tipo'], ['jabon', 'vela', 'set'], true)) $errores[] = 'Tipo no válido.';
            if ($d['costo_produccion'] <= 0) $errores[] = 'El costo debe ser mayor a 0.';
            if ($d['precio_venta'] <= $d['costo_produccion']) $errores[] = 'El precio de venta debe ser mayor al costo (no se vende a pérdida).';

            if (!$errores) {
                if ($id > 0) {
                    $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($d)));
                    $pdo->prepare("UPDATE productos SET $set WHERE id_producto = :id")->execute($d + ['id' => $id]);
                    flash('ok', 'Producto actualizado.');
                } else {
                    $cols = implode(', ', array_keys($d));
                    $vals = ':' . implode(', :', array_keys($d));
                    $pdo->prepare("INSERT INTO productos ($cols) VALUES ($vals)")->execute($d);
                    flash('ok', 'Producto creado.');
                }
                redirect('/modules/productos.php');
            }
            $accion = $id > 0 ? 'editar' : 'nuevo';
            $_GET['id'] = $id;
            $formDatos = $d + ['id_producto' => $id];
        }
    } catch (PDOException $ex) {
        $errores[] = mensajeError($ex);
        $accion = ($id ?? 0) > 0 ? 'editar' : 'nuevo';
        $formDatos = $_POST;
    }
}

$titulo = 'Productos';

// ---------- Formulario nuevo / editar ----------
if ($esAdmin && in_array($accion, ['nuevo', 'editar'], true)) {
    $p = $formDatos ?? [];
    if (!$p && $accion === 'editar') {
        $st = $pdo->prepare('SELECT * FROM productos WHERE id_producto = ?');
        $st->execute([(int) ($_GET['id'] ?? 0)]);
        $p = $st->fetch() ?: [];
        if (!$p) { flash('error', 'Producto no encontrado.'); redirect('/modules/productos.php'); }
    }
    $cats      = $pdo->query('SELECT id_categoria, nombre FROM categorias WHERE activa = 1 ORDER BY nombre')->fetchAll();
    $aromas    = $pdo->query('SELECT id_aroma, nombre FROM aromas WHERE activo = 1 ORDER BY nombre')->fetchAll();
    $artesanos = $pdo->query('SELECT id_artesano, nombre FROM artesanos WHERE activo = 1 ORDER BY nombre')->fetchAll();

    require __DIR__ . '/../includes/header.php';
    echo '<h1 class="mb-4 text-2xl font-semibold">' . ($accion === 'nuevo' ? 'Nuevo producto' : 'Editar producto') . '</h1>';
    require __DIR__ . '/../includes/forms/producto_form.php';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

// ---------- Listado con filtros ----------
$q    = trim($_GET['q'] ?? '');
$tipo = $_GET['tipo'] ?? '';
$sql  = "SELECT p.*, c.nombre AS categoria, a.nombre AS aroma, ar.nombre AS artesano
           FROM $tp p
           JOIN categorias c   ON c.id_categoria = p.id_categoria
           LEFT JOIN aromas a  ON a.id_aroma     = p.id_aroma
           JOIN artesanos ar   ON ar.id_artesano = p.id_artesano
          WHERE 1 = 1";
$par = [];
if ($q !== '')    { $sql .= ' AND (p.nombre LIKE ? OR p.sku LIKE ?)'; $par[] = "%$q%"; $par[] = "%$q%"; }
if (in_array($tipo, ['jabon', 'vela', 'set'], true)) { $sql .= ' AND p.tipo = ?'; $par[] = $tipo; }
$sql .= ' ORDER BY p.activo DESC, p.nombre';
$st = $pdo->prepare($sql);
$st->execute($par);
$productos = $st->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold">Productos <span class="text-base font-normal text-stone-400">(<?= count($productos) ?>)</span></h1>
    <?php if ($esAdmin): ?><a class="<?= CLS_BTN ?>" href="?accion=nuevo">+ Nuevo producto</a><?php endif; ?>
</div>

<form class="mb-4 flex flex-wrap gap-3" method="get">
    <input class="<?= CLS_INPUT ?> max-w-xs" name="q" placeholder="Buscar por nombre o SKU" value="<?= e($q) ?>">
    <select class="<?= CLS_INPUT ?> max-w-[10rem]" name="tipo">
        <option value="">Todos los tipos</option>
        <?php foreach (['jabon' => 'Jabones', 'vela' => 'Velas', 'set' => 'Sets'] as $k => $l): ?>
        <option value="<?= $k ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
    </select>
    <button class="<?= CLS_BTN2 ?>">Filtrar</button>
</form>

<div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-stone-200">
<table class="min-w-full text-sm">
    <thead class="bg-stone-100 text-left text-xs uppercase tracking-wide text-stone-500"><tr>
        <th class="px-3 py-2">SKU</th><th class="px-3 py-2">Producto</th><th class="px-3 py-2">Categoría</th>
        <th class="px-3 py-2">Artesano</th><th class="px-3 py-2 text-right">Precio</th>
        <?php if ($esAdmin || esRol('auditor')): ?><th class="px-3 py-2 text-right">Costo</th><?php endif; ?>
        <th class="px-3 py-2 text-right">Stock</th><th class="px-3 py-2">Estado</th>
        <?php if ($esAdmin): ?><th class="px-3 py-2"></th><?php endif; ?>
    </tr></thead>
    <tbody class="divide-y divide-stone-100">
    <?php foreach ($productos as $p): $bajo = $p['stock'] < $p['stock_minimo']; ?>
    <tr class="<?= $p['activo'] ? '' : 'opacity-50' ?>">
        <td class="px-3 py-2 font-mono text-xs"><?= e($p['sku']) ?></td>
        <td class="px-3 py-2"><div class="font-medium"><?= e($p['nombre']) ?></div>
            <div class="text-xs text-stone-400"><?= e($p['presentacion']) ?><?= $p['aroma'] ? ' · ' . e($p['aroma']) : '' ?><?= $p['es_vegano'] ? ' · vegano' : '' ?></div></td>
        <td class="px-3 py-2"><?= e($p['categoria']) ?></td>
        <td class="px-3 py-2"><?= e($p['artesano']) ?></td>
        <td class="px-3 py-2 text-right"><?= e(dinero($p['precio_venta'])) ?></td>
        <?php if ($esAdmin || esRol('auditor')): ?><td class="px-3 py-2 text-right text-stone-500"><?= e(dinero($p['costo_produccion'])) ?></td><?php endif; ?>
        <td class="px-3 py-2 text-right font-medium <?= $bajo ? 'text-rose-600' : '' ?>"><?= (int) $p['stock'] ?></td>
        <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs <?= $p['activo'] ? 'bg-emerald-100 text-emerald-700' : 'bg-stone-200 text-stone-600' ?>"><?= $p['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
        <?php if ($esAdmin): ?>
        <td class="whitespace-nowrap px-3 py-2 text-right">
            <a class="text-brand-700 hover:underline" href="?accion=editar&id=<?= (int) $p['id_producto'] ?>">Editar</a>
            <form method="post" class="inline" onsubmit="return confirm('¿Cambiar estado de este producto?')">
                <?= csrfCampo() ?><input type="hidden" name="accion" value="toggle"><input type="hidden" name="id_producto" value="<?= (int) $p['id_producto'] ?>">
                <button class="ml-2 text-stone-500 hover:underline"><?= $p['activo'] ? 'Desactivar' : 'Activar' ?></button></form>
            <form method="post" class="inline" onsubmit="return confirm('¿Eliminar definitivamente? Solo se puede si nunca se vendió.')">
                <?= csrfCampo() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id_producto" value="<?= (int) $p['id_producto'] ?>">
                <button class="ml-2 text-rose-600 hover:underline">Eliminar</button></form>
        </td>
        <?php endif; ?>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php if (!$productos): ?><p class="p-6 text-center text-sm text-stone-500">No hay productos con ese filtro.</p><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
