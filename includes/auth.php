<?php
// includes/auth.php — Se incluye al inicio de cada página protegida.

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';

iniciarSesion();

if (!estaLogueado()) {
    redirect('/modules/auth/login.php');
}

// Cierra la sesión tras 30 minutos sin actividad.
if (isset($_SESSION['ultima_actividad']) && time() - $_SESSION['ultima_actividad'] > 1800) {
    session_unset();
    session_destroy();
    session_start();
    flash('error', 'Tu sesión expiró por inactividad.');
    redirect('/modules/auth/login.php');
}
$_SESSION['ultima_actividad'] = time();
