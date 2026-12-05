<?php
// config/database.php
// Configuración de conexión. Cada rol de la app usa su propio usuario MySQL.
// En el taller las contraseñas viven aquí (credenciales de laboratorio);
// en producción irían en variables de entorno y este archivo fuera del repo.

return [
    // Si el proyecto corre en una subcarpeta (htdocs/aromaluz) pon '/aromaluz'.
    // Con host virtual de Laragon (aromaluz.test) déjalo vacío.
    'base_url' => '',

    'dsn' => 'mysql:host=localhost;dbname=aromaluz;charset=utf8mb4',

    'options' => [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ],

    // perfil => credenciales. 'login' solo sirve para autenticar.
    'users' => [
        'login'    => ['user' => 'app_login',    'pass' => 'Login_Aromaluz#2026!'],
        'admin'    => ['user' => 'app_admin',    'pass' => 'Admin_Aromaluz#2026!'],
        'vendedor' => ['user' => 'app_vendedor', 'pass' => 'Vende_Aromaluz#2026!'],
        'auditor'  => ['user' => 'app_auditor',  'pass' => 'Audit_Aromaluz#2026!'],
    ],
];
