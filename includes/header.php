<?php
// includes/header.php — Layout superior con menú según el rol.
$titulo       = $titulo ?? 'Aromaluz';
$paginaActual = basename($_SERVER['PHP_SELF'], '.php');
$rol          = $_SESSION['rol_nombre'] ?? '';
$nombre       = $_SESSION['nombre'] ?? '';

$menu = [];
if (esRol('admin', 'vendedor', 'auditor')) $menu[] = ['dashboard', 'Inicio',    '/modules/dashboard.php'];
if (esRol('admin', 'vendedor', 'auditor')) $menu[] = ['productos', 'Productos', '/modules/productos.php'];
if (esRol('admin', 'vendedor'))            $menu[] = ['ventas_nueva', 'Vender', '/modules/ventas_nueva.php'];
if (esRol('admin', 'vendedor', 'auditor')) $menu[] = ['ventas',    'Ventas',    '/modules/ventas.php'];
if (esRol('admin', 'vendedor'))            $menu[] = ['clientes',  'Clientes',  '/modules/clientes.php'];
if (esRol('admin', 'auditor'))             $menu[] = ['compras',   'Compras',   '/modules/compras.php'];
if (esRol('admin', 'auditor'))             $menu[] = ['alertas',   'Alertas',   '/modules/alertas.php'];
if (esRol('admin', 'auditor'))             $menu[] = ['reportes',  'Reportes',  '/modules/reportes.php'];
if (esRol('admin', 'auditor'))             $menu[] = ['auditoria', 'Auditoría', '/modules/auditoria.php'];
if (esRol('admin'))                        $menu[] = ['usuarios',  'Usuarios',  '/modules/usuarios.php'];

$badge = ['admin' => 'bg-rose-100 text-rose-800', 'vendedor' => 'bg-emerald-100 text-emerald-800', 'auditor' => 'bg-sky-100 text-sky-800'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titulo) ?> — Aromaluz</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { colors: { brand: {
            50:'#fdf6ee', 100:'#faead7', 500:'#c8763a', 600:'#a95d2b', 700:'#864a24', 800:'#5e341a'
        } } } } };
    </script>
    <link rel="stylesheet" href="<?= e(url('/assets/css/styles.css')) ?>">
</head>
<body class="min-h-screen bg-stone-50 text-stone-800">
<header class="bg-brand-800 text-white shadow">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3">
        <a href="<?= e(url('/modules/dashboard.php')) ?>" class="text-lg font-semibold tracking-wide">🕯️ Aromaluz</a>
        <nav class="flex flex-1 flex-wrap gap-1 text-sm">
            <?php foreach ($menu as [$key, $label, $href]): ?>
                <a href="<?= e(url($href)) ?>"
                   class="rounded-md px-3 py-1.5 <?= $paginaActual === $key ? 'bg-white/20 font-medium' : 'hover:bg-white/10' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if (estaLogueado()): ?>
        <div class="flex items-center gap-3 text-sm">
            <span class="hidden sm:inline"><?= e($nombre) ?></span>
            <span class="rounded-full px-2 py-0.5 text-xs font-medium <?= $badge[$rol] ?? 'bg-white/20' ?>"><?= e($rol) ?></span>
            <form method="post" action="<?= e(url('/modules/auth/logout.php')) ?>">
                <?= csrfCampo() ?>
                <button class="rounded-md bg-white/10 px-3 py-1.5 hover:bg-white/20">Salir</button>
            </form>
        </div>
        <?php endif; ?>
    </div>
</header>
<main class="mx-auto max-w-7xl px-4 py-6">
<?php foreach (['ok' => 'emerald', 'error' => 'rose'] as $tipo => $color):
    if ($m = flash($tipo)): ?>
    <div class="mb-4 rounded-lg border border-<?= $color ?>-200 bg-<?= $color ?>-50 px-4 py-3 text-sm text-<?= $color ?>-800"><?= e($m) ?></div>
<?php endif; endforeach; ?>
