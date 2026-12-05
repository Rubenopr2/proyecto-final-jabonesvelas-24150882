<?php
// includes/db.php — Conexiones PDO con caché por perfil.

/** Conexión PDO para un perfil de config/database.php (login, admin, vendedor, auditor). */
function getPDO(string $perfil): PDO
{
    static $pool = [];
    if (isset($pool[$perfil])) {
        return $pool[$perfil];
    }

    $config = require __DIR__ . '/../config/database.php';
    if (!isset($config['users'][$perfil])) {
        throw new RuntimeException("Perfil de conexión no válido: $perfil");
    }
    $c = $config['users'][$perfil];

    return $pool[$perfil] = new PDO($config['dsn'], $c['user'], $c['pass'], $config['options']);
}

/**
 * Conecta a MySQL con el usuario que corresponde al rol de la app.
 * rol de app (tabla roles) → usuario MySQL (app_<rol>) → rol MySQL (rol_<rol>).
 */
function conectarSegunRol(string $rol): PDO
{
    if (!in_array($rol, ['admin', 'vendedor', 'auditor'], true)) {
        throw new RuntimeException("Rol no reconocido: $rol");
    }
    return getPDO($rol);
}

/** Conexión del usuario con sesión activa (según su rol). Sin sesión: la de login. */
function pdoActual(): PDO
{
    if (!isset($_SESSION['rol_nombre'])) {
        return getPDO('login');
    }
    return conectarSegunRol($_SESSION['rol_nombre']);
}
