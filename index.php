<?php
require_once __DIR__ . '/includes/helpers.php';
iniciarSesion();
redirect(estaLogueado() ? '/modules/dashboard.php' : '/modules/auth/login.php');
