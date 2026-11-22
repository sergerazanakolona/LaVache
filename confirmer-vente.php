<?php
// =============================================
// confirmer-vente.php - Vendue / Non vendue + 21 €
// =============================================

require_once 'auth.php';
requireRole('hotelier');
require_once 'config.php';

function renderConfirmError(string $message, int $statusCode = 400): void
{
    http_response_code($statusCode);
    ?>
    <!DOCTYPE html>
    <html lang="fr">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>LaVache – Confirmation de vente</title>
      <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
      <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
      <style>
        :root { --row-max: 760px; }
        body { background-color: #f8f9fa; }
      </style>
    </head>
    <body>
      <?php require_once 'nav.php'; ?>

      <div class="container py-5" style="max-width: 760px;">
        <div class="alert alert-danger shadow-sm">
          <i class="bi bi-exclamation-triangle-fill me-1"></i>
          <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <a href="mes-reservations.php" class="btn btn-primary btn-sm">
          <i class="bi bi-arrow-left me-1"></i>Retour à mes réservations
        </a>
      </div>

      <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    </body>
    </html>
    <?php
    exit;
}

$clic_id = intval($_GET['clic_id'] ?? 0);
$action  = $_GET['action'] ?? '';

if ($clic_id <= 0 || !in_array($action, ['vendue', 'non_vendue'], true)) {
    renderConfirmError('Requête invalide.');
}

$user_id   = (int) $_SESSION['user_id'];
$adminView = isAdmin();

try {
    // Vérifier que le clic existe et est en attente (et appartient à l'hôtelier si non admin)
    if ($adminView) {
        $stmt = $pdo->prepare("
            SELECT c.*, o.id AS offre_id
            FROM clics_reservation c
            JOIN hotels h ON c.hotel_id = h.id
            JOIN offres o ON c.offre_id = o.id
            WHERE c.id = ? AND c.statut = 'clic'
            LIMIT 1
        ");
        $stmt->execute([$clic_id]);
    } else {
        $stmt = $pdo->prepare("
            SELECT c.*, o.id AS offre_id
            FROM clics_reservation c
            JOIN hotels h ON c.hotel_id = h.id
            JOIN offres o ON c.offre_id = o.id
            WHERE c.id = ? AND h.user_id = ? AND c.statut = 'clic'
            LIMIT 1
        ");
        $stmt->execute([$clic_id, $user_id]);
    }
    $clic = $stmt->fetch();

    if (!$clic) {
        renderConfirmError('Clic introuvable ou déjà traité.', 404);
    }

    $pdo->beginTransaction();

    if ($action === 'vendue') {
        // 1. Statut clic
        $stmt = $pdo->prepare("
            UPDATE clics_reservation
            SET statut = 'vendue', confirme_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$clic_id]);

        // 2. Offre → reservee
        $stmt = $pdo->prepare("
            UPDATE offres SET statut = 'reservee' WHERE id = ?
        ");
        $stmt->execute([$clic['offre_id']]);

        // 3. Commission 21 €
        $stmt = $pdo->prepare("
            INSERT INTO commissions (clic_id, hotel_id, offre_id, montant, statut)
            VALUES (?, ?, ?, 21.00, 'a_payer')
        ");
        $stmt->execute([
            $clic_id,
            $clic['hotel_id'],
            $clic['offre_id']
        ]);
    } else {
        // Non vendue
        $stmt = $pdo->prepare("
            UPDATE clics_reservation
            SET statut = 'non_vendue', confirme_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$clic_id]);
    }

    $pdo->commit();
    header('Location: mes-reservations.php?ok=1');
    exit;

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    renderConfirmError('Erreur : ' . $e->getMessage(), 500);
}