<?php
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/db.php';
iniciarSesion();

if (estaLogueado()) {
    redirect('/modules/dashboard.php');
}

$error = flash('error');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();

    // Freno simple contra fuerza bruta: 5 intentos fallidos = 60 s de espera.
    $bloqueo = $_SESSION['login_bloqueo'] ?? 0;
    if ($bloqueo > time()) {
        $error = 'Demasiados intentos. Espera ' . ($bloqueo - time()) . ' segundos.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        try {
            $pdo  = getPDO('login');          // cuenta app_login: solo lee usuarios y roles
            $stmt = $pdo->prepare(
                'SELECT u.id_usuario, u.password_hash, u.nombre_completo, r.nombre AS rol, r.nivel_acceso
                   FROM usuarios u
                   JOIN roles r ON r.id_rol = u.id_rol
                  WHERE u.username = ? AND u.activo = 1 AND r.activo = 1'
            );
            $stmt->execute([$username]);
            $u = $stmt->fetch();

            // password_verify también corre si el usuario no existe (tiempo similar)
            $hash = $u['password_hash'] ?? '$2y$10$invalidinvalidinvalidinvalidinvalidinvalidinvalidinv';
            $ok   = password_verify($password, $hash) && $u && in_array($u['rol'], ['admin', 'vendedor', 'auditor'], true);

            if ($ok) {
                session_regenerate_id(true);
                $_SESSION['usuario_id']   = (int) $u['id_usuario'];
                $_SESSION['nombre']       = $u['nombre_completo'];
                $_SESSION['rol_nombre']   = $u['rol'];          // define la conexión MySQL
                $_SESSION['nivel_acceso'] = (int) $u['nivel_acceso'];
                unset($_SESSION['login_intentos'], $_SESSION['login_bloqueo']);

                $pdo->prepare('UPDATE usuarios SET ultimo_login = NOW() WHERE id_usuario = ?')
                    ->execute([$u['id_usuario']]);
                redirect('/modules/dashboard.php');
            }

            $_SESSION['login_intentos'] = ($_SESSION['login_intentos'] ?? 0) + 1;
            if ($_SESSION['login_intentos'] >= 5) {
                $_SESSION['login_bloqueo']  = time() + 60;
                $_SESSION['login_intentos'] = 0;
            }
            $error = 'Usuario o contraseña incorrectos.';
        } catch (PDOException $ex) {
            $error = 'No se pudo conectar con la base de datos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión — Aromaluz</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { colors: { brand: {
            50:'#fdf6ee', 100:'#faead7', 500:'#c8763a', 600:'#a95d2b', 700:'#864a24', 800:'#5e341a'
        } } } } };
    </script>
</head>
<body class="flex min-h-screen items-center justify-center bg-gradient-to-br from-brand-50 to-brand-100 p-4">
<div class="w-full max-w-sm rounded-2xl bg-white p-8 shadow-lg">
    <div class="mb-6 text-center">
        <div class="text-4xl">🕯️</div>
        <h1 class="mt-2 text-2xl font-semibold text-brand-800">Aromaluz</h1>
        <p class="text-sm text-stone-500">Jabones y velas artesanales locales</p>
    </div>
    <?php if ($error): ?>
        <div class="mb-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-700"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" class="space-y-4">
        <?= csrfCampo() ?>
        <div>
            <label class="<?= CLS_LABEL ?>" for="username">Usuario</label>
            <input class="<?= CLS_INPUT ?>" id="username" name="username" required autofocus autocomplete="username">
        </div>
        <div>
            <label class="<?= CLS_LABEL ?>" for="password">Contraseña</label>
            <input class="<?= CLS_INPUT ?>" id="password" name="password" type="password" required autocomplete="current-password">
        </div>
        <button class="<?= CLS_BTN ?> w-full">Entrar</button>
    </form>
</div>
</body>
</html>
