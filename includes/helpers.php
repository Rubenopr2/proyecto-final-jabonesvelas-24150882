<?php
// includes/helpers.php — Utilidades generales (escape, sesión, CSRF, errores SQL).

const CLS_INPUT = 'w-full rounded-lg border border-stone-300 bg-white px-3 py-2 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 focus:outline-none';
const CLS_BTN   = 'inline-flex items-center justify-center rounded-lg bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700 transition';
const CLS_BTN2  = 'inline-flex items-center justify-center rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-medium text-stone-700 hover:bg-stone-50 transition';
const CLS_LABEL = 'mb-1 block text-xs font-semibold uppercase tracking-wide text-stone-500';

function e(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function config(string $key)
{
    static $c = null;
    $c ??= require __DIR__ . '/../config/database.php';
    return $c[$key] ?? null;
}

function url(string $path = ''): string
{
    return rtrim((string) config('base_url'), '/') . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function iniciarSesion(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
        session_start();
    }
}

function flash(string $key, ?string $msg = null): ?string
{
    if ($msg !== null) {
        $_SESSION['flash'][$key] = $msg;
        return null;
    }
    $v = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $v;
}

function estaLogueado(): bool
{
    return isset($_SESSION['usuario_id'], $_SESSION['rol_nombre']);
}

function esRol(string ...$roles): bool
{
    return estaLogueado() && in_array($_SESSION['rol_nombre'], $roles, true);
}

function requiereRol(string ...$roles): void
{
    if (!esRol(...$roles)) {
        http_response_code(403);
        $titulo = 'Acceso denegado';
        require __DIR__ . '/header.php';
        echo '<div class="mx-auto max-w-md rounded-xl bg-white p-8 text-center shadow">'
           . '<h2 class="text-xl font-semibold text-stone-800">403 — Acceso denegado</h2>'
           . '<p class="mt-2 text-stone-500">Tu rol no tiene permisos para esta sección.</p>'
           . '<a class="' . CLS_BTN . ' mt-4" href="' . e(url('/modules/dashboard.php')) . '">Volver al inicio</a></div>';
        require __DIR__ . '/footer.php';
        exit;
    }
}

// ---------- CSRF ----------
function csrfToken(): string
{
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrfCampo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrfToken()) . '">';
}

/** Corta la petición si el token POST no coincide. */
function csrfVerificar(): void
{
    $ok = isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
    if (!$ok) {
        http_response_code(419);
        die('Sesión expirada o petición inválida. Regresa y vuelve a intentarlo.');
    }
}

// ---------- Formato ----------
function dinero($n): string
{
    return '$' . number_format((float) $n, 2);
}

function fechaHora(?string $f): string
{
    return $f ? date('d/m/Y H:i', strtotime($f)) : '—';
}

// ---------- Base de datos ----------

/** Tabla de productos que puede leer el rol: el vendedor solo ve la vista (sin costo). */
function tablaProductos(): string
{
    return esRol('vendedor') ? 'v_productos_venta' : 'productos';
}

/** Traduce un error de PDO a un mensaje entendible para el usuario. */
function mensajeError(PDOException $ex): string
{
    $info  = $ex->errorInfo ?? [];
    $state = $info[0] ?? '';
    $code  = (int) ($info[1] ?? 0);

    if ($state === '45000') {                    // SIGNAL de triggers/procedimientos
        return (string) ($info[2] ?? 'Operación no permitida.');
    }
    return match ($code) {
        1451       => 'No se puede eliminar: hay registros que dependen de este.',
        1452       => 'Uno de los datos relacionados no existe.',
        1062       => 'Ya existe un registro con ese valor único (SKU, correo, usuario…).',
        3819, 4025 => 'Un dato no cumple las reglas de validación (precios, cantidades o formato).',
        1142, 1143, 1370 => 'Tu rol no tiene permiso para esta operación.',
        default    => 'Ocurrió un error en la base de datos.',
    };
}

/**
 * Ejecuta un CALL y devuelve las filas del result set (si lo hay).
 * Los parámetros OUT se leen después con: SELECT @variable.
 */
function llamar(PDO $pdo, string $sql, array $params = []): array
{
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $filas = [];
    do {
        if ($st->columnCount() > 0) {
            $filas = array_merge($filas, $st->fetchAll());
        }
    } while ($st->nextRowset());
    $st->closeCursor();
    return $filas;
}

/** Dibuja una tabla genérica. $dinero = columnas que se formatean como moneda. */
function tablaHtml(array $filas, array $dinero = []): string
{
    if (!$filas) {
        return '<p class="rounded-lg bg-stone-50 p-6 text-center text-sm text-stone-500">Sin resultados para este filtro.</p>';
    }
    $h = '<div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-stone-100 text-left text-xs uppercase tracking-wide text-stone-500"><tr>';
    foreach (array_keys($filas[0]) as $c) {
        $h .= '<th class="px-3 py-2">' . e(str_replace('_', ' ', $c)) . '</th>';
    }
    $h .= '</tr></thead><tbody class="divide-y divide-stone-100">';
    foreach ($filas as $f) {
        $h .= '<tr class="hover:bg-stone-50">';
        foreach ($f as $c => $v) {
            $txt = in_array($c, $dinero, true) ? dinero($v) : (string) ($v ?? '—');
            $h  .= '<td class="px-3 py-2">' . e($txt) . '</td>';
        }
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div>';
}
