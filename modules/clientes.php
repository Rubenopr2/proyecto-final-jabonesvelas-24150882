<?php
// CRUD de clientes de mostrador (admin y vendedor crean/editan; solo admin elimina).
require_once __DIR__ . '/../includes/auth.php';
requiereRol('admin', 'vendedor');

$pdo     = pdoActual();
$esAdmin = esRol('admin');
$errores = [];
$accion  = $_GET['accion'] ?? 'listar';
$formDatos = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();
    $post = $_POST['accion'] ?? '';
    $id   = (int) ($_POST['id_cliente'] ?? 0);
    try {
        if ($post === 'eliminar' && $id > 0) {
            requiereRol('admin');
            $pdo->prepare('DELETE FROM clientes WHERE id_cliente = ?')->execute([$id]);
            flash('ok', 'Cliente eliminado (sus ventas históricas se conservan como público general).');
            redirect('/modules/clientes.php');
        }
        if ($post === 'toggle' && $id > 0) {
            $pdo->prepare('UPDATE clientes SET activo = 1 - activo WHERE id_cliente = ?')->execute([$id]);
            flash('ok', 'Estado del cliente actualizado.');
            redirect('/modules/clientes.php');
        }
        if ($post === 'guardar') {
            $d = [
                'nombre'       => trim($_POST['nombre'] ?? ''),
                'apellido'     => trim($_POST['apellido'] ?? ''),
                'email'        => trim($_POST['email'] ?? '') ?: null,
                'telefono'     => trim($_POST['telefono'] ?? '') ?: null,
                'id_municipio' => ($_POST['id_municipio'] ?? '') !== '' ? (int) $_POST['id_municipio'] : null,
            ];
            if ($d['nombre'] === '' || $d['apellido'] === '') $errores[] = 'Nombre y apellido son obligatorios.';
            if ($d['email'] && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errores[] = 'El correo no es válido.';
            if ($d['telefono'] && !preg_match('/^[0-9]{10}$/', $d['telefono'])) $errores[] = 'El teléfono debe tener 10 dígitos.';

            if (!$errores) {
                if ($id > 0) {
                    $pdo->prepare('UPDATE clientes SET nombre=:nombre, apellido=:apellido, email=:email,
                                   telefono=:telefono, id_municipio=:id_municipio WHERE id_cliente=:id')->execute($d + ['id' => $id]);
                    flash('ok', 'Cliente actualizado.');
                } else {
                    $pdo->prepare('INSERT INTO clientes (nombre, apellido, email, telefono, id_municipio)
                                   VALUES (:nombre, :apellido, :email, :telefono, :id_municipio)')->execute($d);
                    flash('ok', 'Cliente registrado.');
                }
                redirect('/modules/clientes.php');
            }
            $accion = $id > 0 ? 'editar' : 'nuevo';
            $formDatos = $d + ['id_cliente' => $id];
        }
    } catch (PDOException $ex) {
        $errores[] = mensajeError($ex);
        $accion = ($id ?? 0) > 0 ? 'editar' : 'nuevo';
        $formDatos = $_POST;
    }
}

$titulo = 'Clientes';

if (in_array($accion, ['nuevo', 'editar'], true)) {
    $c = $formDatos ?? [];
    if (!$c && $accion === 'editar') {
        $st = $pdo->prepare('SELECT * FROM clientes WHERE id_cliente = ?');
        $st->execute([(int) ($_GET['id'] ?? 0)]);
        $c = $st->fetch() ?: [];
        if (!$c) { flash('error', 'Cliente no encontrado.'); redirect('/modules/clientes.php'); }
    }
    $municipios = $pdo->query('SELECT id_municipio, nombre FROM municipios WHERE activo = 1 ORDER BY nombre')->fetchAll();
    require __DIR__ . '/../includes/header.php';
    echo '<h1 class="mb-4 text-2xl font-semibold">' . ($accion === 'nuevo' ? 'Nuevo cliente' : 'Editar cliente') . '</h1>';
    require __DIR__ . '/../includes/forms/cliente_form.php';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$q  = trim($_GET['q'] ?? '');
$sql = 'SELECT c.*, m.nombre AS municipio FROM clientes c LEFT JOIN municipios m ON m.id_municipio = c.id_municipio WHERE 1=1';
$par = [];
if ($q !== '') { $sql .= ' AND (c.nombre LIKE ? OR c.apellido LIKE ? OR c.email LIKE ? OR c.telefono LIKE ?)'; array_push($par, "%$q%", "%$q%", "%$q%", "%$q%"); }
$st = $pdo->prepare($sql . ' ORDER BY c.activo DESC, c.apellido, c.nombre');
$st->execute($par);
$clientes = $st->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold">Clientes <span class="text-base font-normal text-stone-400">(<?= count($clientes) ?>)</span></h1>
    <a class="<?= CLS_BTN ?>" href="?accion=nuevo">+ Nuevo cliente</a>
</div>
<form class="mb-4 flex gap-3" method="get">
    <input class="<?= CLS_INPUT ?> max-w-xs" name="q" placeholder="Buscar nombre, correo o teléfono" value="<?= e($q) ?>">
    <button class="<?= CLS_BTN2 ?>">Buscar</button>
</form>
<div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-stone-200">
<table class="min-w-full text-sm">
    <thead class="bg-stone-100 text-left text-xs uppercase tracking-wide text-stone-500"><tr>
        <th class="px-3 py-2">Cliente</th><th class="px-3 py-2">Contacto</th><th class="px-3 py-2">Municipio</th>
        <th class="px-3 py-2 text-right">Puntos</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2"></th></tr></thead>
    <tbody class="divide-y divide-stone-100">
    <?php foreach ($clientes as $c): ?>
    <tr class="<?= $c['activo'] ? '' : 'opacity-50' ?>">
        <td class="px-3 py-2 font-medium"><?= e($c['nombre'] . ' ' . $c['apellido']) ?></td>
        <td class="px-3 py-2"><?= e($c['email'] ?? '—') ?><div class="text-xs text-stone-400"><?= e($c['telefono'] ?? '') ?></div></td>
        <td class="px-3 py-2"><?= e($c['municipio'] ?? '—') ?></td>
        <td class="px-3 py-2 text-right"><?= (int) $c['puntos_lealtad'] ?></td>
        <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs <?= $c['activo'] ? 'bg-emerald-100 text-emerald-700' : 'bg-stone-200 text-stone-600' ?>"><?= $c['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
        <td class="whitespace-nowrap px-3 py-2 text-right">
            <a class="text-brand-700 hover:underline" href="?accion=editar&id=<?= (int) $c['id_cliente'] ?>">Editar</a>
            <form method="post" class="inline"><?= csrfCampo() ?><input type="hidden" name="accion" value="toggle"><input type="hidden" name="id_cliente" value="<?= (int) $c['id_cliente'] ?>">
                <button class="ml-2 text-stone-500 hover:underline"><?= $c['activo'] ? 'Desactivar' : 'Activar' ?></button></form>
            <?php if ($esAdmin): ?>
            <form method="post" class="inline" onsubmit="return confirm('¿Eliminar este cliente?')"><?= csrfCampo() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id_cliente" value="<?= (int) $c['id_cliente'] ?>">
                <button class="ml-2 text-rose-600 hover:underline">Eliminar</button></form>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php if (!$clientes): ?><p class="p-6 text-center text-sm text-stone-500">No hay clientes con ese filtro.</p><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
