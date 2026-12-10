<?php
declare(strict_types=1);

// Empêche l'exécution depuis un navigateur web public
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Accès interdit.');
}

require_once __DIR__ . '/config.php';

try {
    $pdo = getPDO();
    $today = date('Y-m-d');

    $stmt = $pdo->prepare("
        UPDATE offres_jour 
        SET statut = 'expiree' 
        WHERE date_disponibilite < :today AND statut = 'disponible'
    ");
    $stmt->execute([':today' => $today]);

    $nbExpirees = $stmt->rowCount();
    writeLog("CRON MINUIT : {$nbExpirees} offre(s) invendue(s) expirée(s) et retirée(s) de la liste.");
} catch (Throwable $e) {
    writeLog("ERREUR CRON MINUIT : " . $e->getMessage());
    exit(1);
}