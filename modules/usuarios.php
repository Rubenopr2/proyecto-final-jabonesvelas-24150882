<?php
// Gestión de usuarios de la app (solo admin).
require_once __DIR__ . '/../includes/auth.php';
requiereRol('admin');

$pdo     = pdoActual();
$errores = [];
$editar  = null;

$roles = $pdo->query('SELECT id_rol, nombre FROM roles WHERE activo = 1 ORDER BY nivel_acceso DESC')->fetchAll();
$rolesValidos = array_column($roles, 'id_rol');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();
    $id = (int) ($_POST['id_usuario'] ?? 0);
    try {
        $nombre = trim($_POST['nombre_completo'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $rol    = (int) ($_POST['id_rol'] ?? 0);
        $pass   = $_POST['password'] ?? '';
        $activo = isset($_POST['activo']) ? 1 : 0;

        if ($nombre === '') $errores[] = 'El nombre es obligatorio.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errores[] = 'El correo no es válido.';
        if (!in_array($rol, array_map('intval', $rolesValidos), true)) $errores[] = 'Rol no válido.';
        if ($id === (int) $_SESSION['usuario_id'] && !$activo) $errores[] = 'No puedes desactivar tu propia cuenta.';

        if ($id === 0) {                                     // alta
            $user = trim($_POST['username'] ?? '');
            if (!preg_match('/^[a-z0-9_.]{3,50}$/i', $user)) $errores[] = 'Usuario: 3 a 50 caracteres (letras, números, punto o guion bajo).';
            if (strlen($pass) < 8) $errores[] = 'La contraseña debe tener al menos 8 caracteres.';
            if (!$errores) {
                $pdo->prepare('INSERT INTO usuarios (username, password_hash, nombre_completo, email, id_rol, activo) VALUES (?,?,?,?,?,?)')
                    ->execute([$user, password_hash($pass, PASSWORD_DEFAULT), $nombre, $email, $rol, $activo]);
                flash('ok', 'Usuario creado.');
                redirect('/modules/usuarios.php');
            }
        } else {                                             // edición
            if ($pass !== '' && strlen($pass) < 8) $errores[] = 'La nueva contraseña debe tener al menos 8 caracteres.';
            if (!$errores) {
                $pdo->prepare('UPDATE usuarios SET nombre_completo=?, email=?, id_rol=?, activo=? WHERE id_usuario=?')
                    ->execute([$nombre, $email, $rol, $activo, $id]);
                if ($pass !== '') {
                    $pdo->prepare('UPDATE usuarios SET password_hash=? WHERE id_usuario=?')
                        ->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
                }
                flash('ok', 'Usuario actualizado.');
                redirect('/modules/usuarios.php');
            }
            $editar = $id;
        }
    } catch (PDOException $ex) {
        $errores[] = mensajeError($ex);
        $editar = $id ?: null;
    }
}

$usuarios = $pdo->query(
    'SELECT u.id_usuario, u.username, u.nombre_completo, u.email, u.id_rol, u.activo, u.ultimo_login, r.nombre AS rol
       FROM usuarios u JOIN roles r ON r.id_rol = u.id_rol ORDER BY u.activo DESC, r.nivel_acceso DESC, u.username'
)->fetchAll();

$editar = $editar ?? (isset($_GET['editar']) ? (int) $_GET['editar'] : null);
$u = ['id_usuario' => 0, 'username' => '', 'nombre_completo' => '', 'email' => '', 'id_rol' => $roles[0]['id_rol'] ?? 0, 'activo' => 1];
if ($editar) {
    foreach ($usuarios as $x) if ((int) $x['id_usuario'] === $editar) $u = $x;
}
if ($errores && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = array_merge($u, ['username' => $_POST['username'] ?? $u['username'], 'nombre_completo' => $_POST['nombre_completo'] ?? '',
                          'email' => $_POST['email'] ?? '', 'id_rol' => (int) ($_POST['id_rol'] ?? 0), 'activo' => isset($_POST['activo']) ? 1 : 0]);
}

$titulo = 'Usuarios';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="mb-4 text-2xl font-semibold">Usuarios del sistema</h1>
<div class="grid gap-6 lg:grid-cols-3">
<section class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-stone-200 lg:col-span-2">
<table class="min-w-full text-sm">
    <thead class="bg-stone-100 text-left text-xs uppercase tracking-wide text-stone-500"><tr>
        <th class="px-3 py-2">Usuario</th><th class="px-3 py-2">Rol</th><th class="px-3 py-2">Último acceso</th><th class="px-3 py-2">Estado</th><th></th></tr></thead>
    <tbody class="divide-y divide-stone-100">
    <?php foreach ($usuarios as $x): ?>
    <tr class="<?= $x['activo'] ? '' : 'opacity-50' ?>">
        <td class="px-3 py-2"><div class="font-medium"><?= e($x['nombre_completo']) ?></div><div class="text-xs text-stone-400"><?= e($x['username']) ?> · <?= e($x['email']) ?></div></td>
        <td class="px-3 py-2"><?= e($x['rol']) ?></td>
        <td class="px-3 py-2"><?= e(fechaHora($x['ultimo_login'])) ?></td>
        <td class="px-3 py-2"><?= $x['activo'] ? 'Activo' : 'Inactivo' ?></td>
        <td class="px-3 py-2 text-right"><a class="text-brand-700 hover:underline" href="?editar=<?= (int) $x['id_usuario'] ?>">Editar</a></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</section>

<section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
    <h2 class="mb-3 font-semibold"><?= $u['id_usuario'] ? 'Editar usuario' : 'Nuevo usuario' ?></h2>
    <?php if ($errores): ?><ul class="mb-3 list-disc rounded-lg bg-rose-50 px-6 py-2 text-sm text-rose-700"><?php foreach ($errores as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <form method="post" class="space-y-3">
        <?= csrfCampo() ?><input type="hidden" name="id_usuario" value="<?= (int) $u['id_usuario'] ?>">
        <div><label class="<?= CLS_LABEL ?>">Usuario</label>
            <input class="<?= CLS_INPUT ?>" name="username" value="<?= e($u['username']) ?>" <?= $u['id_usuario'] ? 'disabled' : 'required' ?>></div>
        <div><label class="<?= CLS_LABEL ?>">Nombre completo</label><input class="<?= CLS_INPUT ?>" name="nombre_completo" required value="<?= e($u['nombre_completo']) ?>"></div>
        <div><label class="<?= CLS_LABEL ?>">Correo</label><input class="<?= CLS_INPUT ?>" type="email" name="email" required value="<?= e($u['email']) ?>"></div>
        <div><label class="<?= CLS_LABEL ?>">Rol</label>
            <select class="<?= CLS_INPUT ?>" name="id_rol"><?php foreach ($roles as $r): ?>
                <option value="<?= (int) $r['id_rol'] ?>" <?= (int) $u['id_rol'] === (int) $r['id_rol'] ? 'selected' : '' ?>><?= e($r['nombre']) ?></option><?php endforeach; ?></select></div>
        <div><label class="<?= CLS_LABEL ?>"><?= $u['id_usuario'] ? 'Nueva contraseña (opcional)' : 'Contraseña' ?></label>
            <input class="<?= CLS_INPUT ?>" type="password" name="password" minlength="8" autocomplete="new-password" <?= $u['id_usuario'] ? '' : 'required' ?>></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="activo" value="1" <?= $u['activo'] ? 'checked' : '' ?>> Cuenta activa</label>
        <div class="flex gap-2"><button class="<?= CLS_BTN ?>">Guardar</button>
            <?php if ($u['id_usuario']): ?><a class="<?= CLS_BTN2 ?>" href="<?= e(url('/modules/usuarios.php')) ?>">Cancelar</a><?php endif; ?></div>
    </form>
</section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
