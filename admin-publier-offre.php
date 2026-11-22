<?php
// =============================================
// admin-publier-offre.php - Publier une offre (Admin)
// =============================================

require_once 'auth.php';
requireRole('admin');
require_once 'config.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$error   = '';

// Détection dynamique des colonnes optionnelles sur `offres`
$offreCols = [];
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM offres");
    foreach ($colStmt->fetchAll() as $col) {
        $offreCols[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $offreCols = [
        'hotel_id'     => true,
        'type_chambre' => true,
        'prix'         => true,
        'expire_le'    => true,
        'statut'       => true,
    ];
}

// Chargement de tous les hôtels pour le sélecteur admin
$hotels = $pdo->query("
    SELECT id, nom, ville, code_postal, url
    FROM hotels
    ORDER BY nom ASC
")->fetchAll();

$selectedHotelId = isset($_GET['hotel_id']) ? (int) $_GET['hotel_id'] : 0;
$typeChambre     = trim((string) ($_POST['type_chambre'] ?? ''));
$prixRaw         = str_replace(',', '.', trim((string) ($_POST['prix'] ?? '')));
$statut          = (($_POST['statut'] ?? 'active') === 'inactive') ? 'inactive' : 'active';
$urlHotel        = trim((string) ($_POST['url'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedHotelId = (int) ($_POST['hotel_id'] ?? 0);
    $prix            = (float) $prixRaw;
    $token           = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = "Jeton de sécurité invalide. Veuillez recharger la page.";
    } elseif ($selectedHotelId <= 0) {
        $error = "Veuillez sélectionner un hôtel.";
    } elseif ($typeChambre === '' || $prix <= 0) {
        $error = "Veuillez renseigner un type de chambre et un prix supérieur à 0 €.";
    } else {
        try {
            $stmtHotel = $pdo->prepare("SELECT id, nom FROM hotels WHERE id = :id LIMIT 1");
            $stmtHotel->execute([':id' => $selectedHotelId]);
            $hotelCible = $stmtHotel->fetch();

            if (!$hotelCible) {
                $error = "Hôtel introuvable en base de données.";
            } else {
                $pdo->beginTransaction();

                if ($urlHotel !== '') {
                    $updUrl = $pdo->prepare("UPDATE hotels SET url = :url WHERE id = :id");
                    $updUrl->execute([
                        ':url' => $urlHotel,
                        ':id'  => $selectedHotelId,
                    ]);
                }

                $fields = ['hotel_id', 'type_chambre', 'prix', 'statut'];
                $placeholders = [':hotel_id', ':type_chambre', ':prix', ':statut'];
                $params = [
                    ':hotel_id'     => $selectedHotelId,
                    ':type_chambre' => $typeChambre,
                    ':prix'         => $prix,
                    ':statut'       => $statut,
                ];

                if (!empty($offreCols['expire_le'])) {
                    $fields[] = 'expire_le';
                    $placeholders[] = 'CURDATE()';
                }
                if (!empty($offreCols['created_at'])) {
                    $fields[] = 'created_at';
                    $placeholders[] = 'NOW()';
                }

                $sqlInsert = "INSERT INTO offres (" . implode(', ', $fields) . ")
                              VALUES (" . implode(', ', $placeholders) . ")";
                $stmtInsert = $pdo->prepare($sqlInsert);
                $stmtInsert->execute($params);

                $pdo->commit();

                $message = "Offre <strong>" . htmlspecialchars($typeChambre, ENT_QUOTES, 'UTF-8') . "</strong> à "
                    . number_format($prix, 0, ',', ' ') . " € publiée pour <strong>"
                    . htmlspecialchars($hotelCible['nom'], ENT_QUOTES, 'UTF-8') . "</strong>.";

                $typeChambre = '';
                $prixRaw     = '';
                $urlHotel    = '';
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Erreur lors de la publication : " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>LaVache Admin – Publier une offre</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root { --row-max: 860px; }
    body { background-color: #f0f2f5; }
    .page-wrap {
      max-width: var(--row-max);
      margin: 1.25rem auto;
      padding: 0 0.85rem 2.5rem;
    }
    .card-offer {
      border: none;
      border-radius: 1rem;
      box-shadow: 0 6px 20px rgba(0, 0, 0, 0.06);
    }
  </style>
</head>
<body>
  <?php require_once 'nav.php'; ?>

  <div class="page-wrap">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <h1 class="h4 fw-bold mb-0">Publier une offre (Administration)</h1>
        <div class="text-muted small">Publication au nom de n'importe quel hôtel partenaire</div>
      </div>
      <div class="d-flex gap-2">
        <a href="admin.php" class="btn btn-outline-secondary btn-sm">
          <i class="bi bi-speedometer2 me-1"></i>Tableau de bord
        </a>
        <a href="utilisateur.php" class="btn btn-outline-primary btn-sm">
          <i class="bi bi-card-list me-1"></i>Voir les offres du jour
        </a>
      </div>
    </div>

    <?php if ($message !== ''): ?>
      <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-sm" role="alert">
        <i class="bi bi-check-circle-fill me-1"></i><?= $message ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
      </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
      <div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-sm" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
      </div>
    <?php endif; ?>

    <div class="card card-offer">
      <div class="card-body p-4">
        <form method="post" action="admin-publier-offre.php">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

          <div class="mb-3">
            <label for="hotel_id" class="form-label fw-semibold">Hôtel concerné *</label>
            <select name="hotel_id" id="hotel_id" class="form-select" required>
              <option value="">— Choisir un hôtel —</option>
              <?php foreach ($hotels as $h): ?>
                <?php
                  $hid = (int) $h['id'];
                  $loc = trim(($h['code_postal'] ?? '') . ' ' . ($h['ville'] ?? ''));
                  $label = (string) $h['nom'] . ($loc !== '' ? ' (' . $loc . ')' : '');
                ?>
                <option value="<?= $hid ?>" data-url="<?= htmlspecialchars((string) ($h['url'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" <?= $selectedHotelId === $hid ? 'selected' : '' ?>>
                  <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="type_chambre" class="form-label fw-semibold">Type de chambre *</label>
              <input
                type="text"
                name="type_chambre"
                id="type_chambre"
                class="form-control"
                value="<?= htmlspecialchars($typeChambre, ENT_QUOTES, 'UTF-8') ?>"
                placeholder="Ex. Double, Familiale, Suite..."
                required
              >
            </div>

            <div class="col-md-3">
              <label for="prix" class="form-label fw-semibold">Tarif (€) *</label>
              <input
                type="number"
                step="0.01"
                min="1"
                name="prix"
                id="prix"
                class="form-control"
                value="<?= htmlspecialchars($prixRaw, ENT_QUOTES, 'UTF-8') ?>"
                placeholder="Ex. 79"
                required
              >
            </div>

            <div class="col-md-3">
              <label for="statut" class="form-label fw-semibold">Statut</label>
              <select name="statut" id="statut" class="form-select">
                <option value="active" <?= $statut === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $statut === 'inactive' ? 'selected' : '' ?>>Inactive</option>
              </select>
            </div>
          </div>

          <div class="mb-4">
            <label for="url" class="form-label fw-semibold">URL directe de réservation de l'hôtel (optionnel)</label>
            <input
              type="url"
              name="url"
              id="url"
              class="form-control"
              value="<?= htmlspecialchars($urlHotel, ENT_QUOTES, 'UTF-8') ?>"
              placeholder="https://www.exemple-hotel.fr/reserver"
            >
            <div class="form-text">Si renseignée, met à jour l'URL de réservation directe associée à l'hôtel.</div>
          </div>

          <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-success fw-semibold">
              <i class="bi bi-megaphone me-1"></i>Publier l'offre
            </button>
            <a href="hotels.php" class="btn btn-outline-secondary">
              <i class="bi bi-building me-1"></i>Liste des hôtels
            </a>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    const hotelSelect = document.getElementById('hotel_id');
    const urlInput = document.getElementById('url');

    if (hotelSelect && urlInput) {
      hotelSelect.addEventListener('change', function () {
        if (urlInput.value.trim() !== '') return;
        const opt = hotelSelect.options[hotelSelect.selectedIndex];
        const defaultUrl = opt ? (opt.getAttribute('data-url') || '') : '';
        if (defaultUrl) {
          urlInput.value = defaultUrl;
        }
      });
    }
  </script>
</body>
</html>