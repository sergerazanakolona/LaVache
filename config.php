<?php
// =============================================
// Fichier : config.php
// Connexion à la base de données Lavache
// =============================================

// Paramètres de connexion OVH
$host     = 'localhost';
$port     = '3306';
$dbname   = 'lavache';
$username = 'root';
$password = '';

try {
    // Création de la connexion PDO en TCP sur le port 3306
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false
        ]
    );

} catch (PDOException $e) {
    // En cas d'erreur
    die("Erreur de connexion à la base de données : " . $e->getMessage());
}
?>