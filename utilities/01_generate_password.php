<?php
// utilities/01_generate_password.php
// Reemplaza los password_hash placeholder del seed por hashes reales.
// Uso (CLI):  php utilities/01_generate_password.php [usuario_mysql] [password_mysql]
// Por defecto usa root sin contraseña (Laragon). Ejecutar DESPUÉS de 01, 02 y 03.

$dbUser = $argv[1] ?? 'root';
$dbPass = $argv[2] ?? '';

$pdo = new PDO('mysql:host=localhost;dbname=aromaluz;charset=utf8mb4', $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$usuarios = [
    'admin'     => 'admin123',
    'vendedor1' => 'vende123',
    'vendedor2' => 'vende123',
    'auditor1'  => 'audit123',
];

$stmt = $pdo->prepare('UPDATE usuarios SET password_hash = ? WHERE username = ?');
foreach ($usuarios as $username => $pwd) {
    $stmt->execute([password_hash($pwd, PASSWORD_DEFAULT), $username]);
    echo "OK: $username\n";
}
echo "Contraseñas actualizadas correctamente\n";
