<?php
// =============================================
// create-offre.php
// Publie une offre pour l'hôtel choisi (hôtelier ou admin)
// =============================================

session_start();
require_once 'config.php';

$role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
$isAdmin = !empty($_SESSION['user_id']) && $role === 'admin';
$isHotelier = !empty($_SESSION['user_id']) && $role === 'hotelier';

// Doit être connecté en hôtelier ou admin
if (!$isAdmin && !$isHotelier) {
    header('Location: connexion.php?redirect=' . urlencode('create-offre.php'));
    exit;
}

// Uniquement en POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: hotelier.php');
    exit;
}

function renderCreateOffreError(string $message): void
{
    http_response_code(400);
    ?>
    <!DOCTYPE html>
    <html lang="fr">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title>LaVache – Publication d'offre</title>
      <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
      <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
      <style>
        :root { --row-max: 760px; }
        body { background-color: #f8f9fa; }
      </style>
    </head>
    <body>
      <?php require_once 'nav.php'; ?>
      <div class="container py-4" style="max-width: 760px;">
        <div class="alert alert-danger shadow-sm">
          <i class="bi bi-exclamation-triangle-fill me-1"></i>
          <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <a href="hotelier.php" class="btn btn-primary btn-sm">
          <i class="bi bi-arrow-left me-1"></i>Retour à l'espace hôtelier
        </a>
      </div>
      <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    </body>
    </html>
    <?php
    exit;
}

$user_id      = (int) $_SESSION['user_id'];
$hotel_id     = (int) ($_POST['hotel_id'] ?? 0);
$type_chambre = trim($_POST['type_chambre'] ?? '');
$prix         = floatval($_POST['prix'] ?? 0);
$url          = trim($_POST['url'] ?? '');

// Validation
if ($hotel_id <= 0) {
    renderCreateOffreError('Veuillez choisir un hôtel.');
}
if ($type_chambre === '' || $prix <= 0) {
    renderCreateOffreError('Le type de chambre et le prix sont obligatoires.');
}

try {
    // Vérifier l'existence de l'hôtel (et l'appartenance uniquement si ce n'est pas un admin)
    if ($isAdmin) {
        $stmt = $pdo->prepare("SELECT id, nom FROM hotels WHERE id = ?");
        $stmt->execute([$hotel_id]);
    } else {
        $stmt = $pdo->prepare("SELECT id, nom FROM hotels WHERE id = ? AND user_id = ?");
        $stmt->execute([$hotel_id, $user_id]);
    }
    $hotel = $stmt->fetch();

    if (!$hotel) {
        renderCreateOffreError("Hôtel non autorisé pour ce compte. Vérifiez que l'hôtel est bien rattaché à votre utilisateur.");
    }

    // Mettre à jour l'URL de l'hôtel si fournie
    if ($url !== '') {
        if ($isAdmin) {
            $stmt = $pdo->prepare("UPDATE hotels SET url = ? WHERE id = ?");
            $stmt->execute([$url, $hotel_id]);
        } else {
            $stmt = $pdo->prepare("UPDATE hotels SET url = ? WHERE id = ? AND user_id = ?");
            $stmt->execute([$url, $hotel_id, $user_id]);
        }
    }

    // Créer l'offre
    $stmt = $pdo->prepare("
        INSERT INTO offres (hotel_id, type_chambre, prix, expire_le, statut)
        VALUES (?, ?, ?, CURDATE(), 'active')
    ");
    $stmt->execute([$hotel_id, $type_chambre, $prix]);

    $messageJs = json_encode(
        'Offre publiée avec succès pour ' . $hotel['nom'] . ' !',
        JSON_UNESCAPED_UNICODE
    );

    echo "<script>
            alert(" . $messageJs . ");
            window.location.href = 'hotelier.php';
          </script>";
    exit;

} catch (PDOException $e) {
    renderCreateOffreError('Erreur lors de la publication : ' . $e->getMessage());
}