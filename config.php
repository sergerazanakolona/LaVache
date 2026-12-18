<?php
// =============================================
// Fichier : config.php
// Connexion à la base de données Lavache
// Les identifiants réels sont dans config.local.php (non publié, voir ci-dessous).
// =============================================

date_default_timezone_set('Europe/Paris');

// Valeurs par défaut pour le poste local (XAMPP / phpMyAdmin 127.0.0.1)
$host     = '127.0.0.1';
$port     = '3306';
$dbname   = 'lavache';
$username = 'root';
$password = '';

// Sur OVH : créez config.local.php à côté de ce fichier, avec vos vrais identifiants :
//   <?php
//   $host = 'votre-serveur.mysql.db'; $dbname = '...'; $username = '...'; $password = '...';
$isLocal = in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1'])
        || strpos($_SERVER['HTTP_HOST'] ?? '', 'localhost:') === 0;

if (!$isLocal && is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

try {
    // L'heure MySQL (NOW, CURDATE) suit l'heure de Paris, été comme hiver.
    $offsetParis = (new DateTime('now', new DateTimeZone('Europe/Paris')))->format('P');

    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '{$offsetParis}'",
        ]
    );
} catch (PDOException $e) {
    error_log('Connexion base de données : ' . $e->getMessage());
    http_response_code(500);
    die('Service momentanément indisponible.');
}
