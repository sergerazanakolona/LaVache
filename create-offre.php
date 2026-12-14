<?php
// =============================================
// create-offre.php
// Publie une offre pour l'hôtel choisi (hôtelier ou admin)
// =============================================

session_start();
require_once 'config.php';
require_once __DIR__ . '/offres-lib.php';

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

// Protection CSRF : le formulaire doit envoyer csrf_token (voir note de livraison)
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
    http_response_code(403);
    exit('Session expirée. Rechargez la page et recommencez.');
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
if ($type_chambre === '' || $prix < LAVACHE_PRIX_MIN) {
    renderCreateOffreError('Le type de chambre est obligatoire et le tarif doit être d\'au moins 120 €.');
}

$urlOffre = null;
if ($url !== '') {
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
        renderCreateOffreError("Le lien doit commencer par http:// ou https://.");
    }
    $urlOffre = $url;
}

$res = lavachePublierOffre($pdo, $hotel_id, $type_chambre, $prix, $urlOffre, 'active', $isAdmin, $user_id);
if (!$res['ok']) {
    renderCreateOffreError($res['message']);
}

// Met à jour l'URL de l'hôtel si fournie (même contrôle d'appartenance)
if ($urlOffre !== null) {
    if ($isAdmin) {
        $stmt = $pdo->prepare("UPDATE hotels SET url = ? WHERE id = ?");
        $stmt->execute([$urlOffre, $hotel_id]);
    } else {
        $stmt = $pdo->prepare("UPDATE hotels SET url = ? WHERE id = ? AND user_id = ?");
        $stmt->execute([$urlOffre, $hotel_id, $user_id]);
    }
}

$messageJs = json_encode(
    'Offre publiée pour ' . $res['message'] . ' ! Code de suivi : ' . $res['code'],
    JSON_UNESCAPED_UNICODE
);
echo "<script>
        alert(" . $messageJs . ");
        window.location.href = 'hotelier.php';
      </script>";
exit;