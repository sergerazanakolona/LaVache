<?php
require_once 'auth.php';
requireRoles(['admin', 'hotelier']);

// Chargement de config.php (compatible depuis lavache/hotels/hotels.php ou la racine)
$configPath = file_exists(__DIR__ . '/../../config.php')
    ? __DIR__ . '/../../config.php'
    : __DIR__ . '/config.php';
require_once $configPath;

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flashMessage = null;
$flashType = 'success';

// Détection dynamique des colonnes optionnelles sur `offres` et `hotels`
$offreColumns = [];
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM offres");
    foreach ($colStmt->fetchAll() as $col) {
        $offreColumns[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $offreColumns = ['hotel_id' => true, 'type_chambre' => true, 'prix' => true, 'statut' => true];
}

$hotelColumns = [];
try {
    $hColStmt = $pdo->query("SHOW COLUMNS FROM hotels");
    foreach ($hColStmt->fetchAll() as $col) {
        $hotelColumns[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $hotelColumns = [];
}

// Traitement de la publication d'une offre depuis le pop-up
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'publier_offre') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $flashMessage = "Jeton de sécurité invalide. Veuillez réessayer.";
        $flashType = 'danger';
    } else {
        $hotelId     = isset($_POST['hotel_id']) ? (int) $_POST['hotel_id'] : 0;
        $typeChambre = trim($_POST['type_chambre'] ?? '');
        $prixRaw     = str_replace(',', '.', trim($_POST['prix'] ?? '0'));
        $prix        = (float) $prixRaw;
        $statut      = ($_POST['statut'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

        $stmtHotel = $pdo->prepare("SELECT id, nom FROM hotels WHERE id = :id LIMIT 1");
        $stmtHotel->execute([':id' => $hotelId]);
        $hotelCible = $stmtHotel->fetch();

        if (!$hotelCible) {
            $flashMessage = "Hôtel introuvable.";
            $flashType = 'danger';
        } elseif ($typeChambre === '' || $prix <= 0) {
            $flashMessage = "Veuillez saisir un type de chambre et un tarif supérieur à 0 €.";
            $flashType = 'warning';
        } else {
            $fields = ['hotel_id', 'type_chambre', 'prix', 'statut'];
            $placeholders = [':hotel_id', ':type_chambre', ':prix', ':statut'];
            $params = [
                ':hotel_id'     => $hotelId,
                ':type_chambre' => $typeChambre,
                ':prix'         => $prix,
                ':statut'       => $statut,
            ];

            if (!empty($offreColumns['created_at'])) {
                $fields[] = 'created_at';
                $placeholders[] = 'NOW()';
            }

            $sqlInsert = "INSERT INTO offres (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $placeholders) . ")";
            $stmtInsert = $pdo->prepare($sqlInsert);
            $stmtInsert->execute($params);

            $flashMessage = "Offre <strong>" . htmlspecialchars($typeChambre, ENT_QUOTES, 'UTF-8') . "</strong> ("
                . number_format($prix, 2, ',', ' ') . " €) publiée pour <strong>"
                . htmlspecialchars($hotelCible['nom'], ENT_QUOTES, 'UTF-8') . "</strong>.";
        }
    }
}

// Récupération de la liste des hôtels
$etoilesSelect = !empty($hotelColumns['etoiles']) ? "etoiles" : "0 AS etoiles";
$hotels = $pdo->query("
    SELECT id, nom, adresse, code_postal, ville, {$etoilesSelect}
    FROM hotels
    ORDER BY nom ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>La Vache – liste de hôtels</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root { --row-max: 900px; }
    body {
      background-color: #f8f9fa;
      color: #111827;
      margin: 0;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    }
    .page-wrap {
      max-width: var(--row-max);
      margin: 1rem auto;
      padding: 0 0.85rem 2.5rem;
    }
    .page-heading {
      font-weight: 700;
      font-size: 1.15rem;
      color: #dc3545;
      text-transform: lowercase;
      font-variant: small-caps;
      font-variant-caps: small-caps;
      letter-spacing: 0.03em;
      margin: 0 0 0.85rem;
    }
    .hotel-row-card {
      background-color: #ffffff;
      border: 1px solid #e5e7eb;
      border-radius: 0.65rem;
      padding: 0.65rem 0.85rem;
      margin-bottom: 0.6rem;
      box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.6rem;
    }
    .hotel-info {
      min-width: 0;
      flex: 1 1 auto;
      overflow: hidden;
    }
    .hotel-line-1 {
      font-size: 0.98rem;
      font-weight: 600;
      color: #111827;
      line-height: 1.25;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .hotel-name {
      text-transform: lowercase;
      font-variant: small-caps;
      font-variant-caps: small-caps;
      letter-spacing: 0.03em;
    }
    .hotel-stars {
      color: #f59f00;
      font-size: 0.85rem;
      margin-left: 0.3rem;
    }
    .hotel-line-2 {
      font-size: 0.82rem;
      color: #4b5563;
      line-height: 1.25;
      margin-top: 0.15rem;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .btn-publier-offre {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: auto;
      min-width: max-content;
      height: auto;
      background-color: #198754;
      border-color: #198754;
      color: #ffffff;
      font-size: 0.78rem;
      font-weight: 400;
      line-height: 1;
      padding: 0.35rem 0.6rem;
      white-space: nowrap !important;
      word-break: keep-all;
      text-transform: lowercase;
      font-variant: small-caps;
      font-variant-caps: small-caps;
      letter-spacing: 0.02em;
      flex: 0 0 auto !important;
    }
    .btn-publier-offre:hover,
    .btn-publier-offre:focus {
      background-color: #157347;
      border-color: #146c43;
      color: #ffffff;
    }
  </style>
</head>
<body>
  <?php require_once 'nav.php'; ?>

  <div class="page-wrap">
    <h1 class="page-heading">liste de hôtels</h1>

    <?php if ($flashMessage !== null): ?>
      <div class="alert alert-<?= htmlspecialchars($flashType, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show py-2 small" role="alert">
        <?= $flashMessage ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
      </div>
    <?php endif; ?>

    <?php if (empty($hotels)): ?>
      <div class="alert alert-info">Aucun hôtel disponible pour le moment.</div>
    <?php else: ?>
      <?php foreach ($hotels as $h): ?>
        <?php
          $hid     = (int) $h['id'];
          $nom     = (string) $h['nom'];
          $etoiles = max(0, min(5, (int) ($h['etoiles'] ?? 0)));
          $addr    = trim(
              ($h['adresse'] ?? '') .
              ((!empty($h['code_postal']) || !empty($h['ville'])) ? ', ' : '') .
              ($h['code_postal'] ?? '') . ' ' . ($h['ville'] ?? '')
          );
        ?>
        <div class="hotel-row-card">
          <div class="hotel-info">
            <div class="hotel-line-1">
              <span class="hotel-name"><?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?></span><?php if ($etoiles > 0): ?><span class="hotel-stars"><?= str_repeat('★', $etoiles) ?></span><?php endif; ?>
            </div>
            <div class="hotel-line-2"><?= htmlspecialchars($addr, ENT_QUOTES, 'UTF-8') ?></div>
          </div>

          <button
            type="button"
            class="btn btn-publier-offre btn-open-offre-modal"
            data-bs-toggle="modal"
            data-bs-target="#modalPublierOffre"
            data-hotel-id="<?= $hid ?>"
            data-hotel-nom="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
            data-hotel-etoiles="<?= $etoiles ?>"
          >publier une offre</button>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- Modale de publication d'offre (simplifiée) -->
  <div class="modal fade" id="modalPublierOffre" tabindex="-1" aria-labelledby="modalPublierOffreLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="modalPublierOffreLabel">
            <span id="offreHotelNom" class="text-danger" style="text-transform: lowercase; font-variant: small-caps;"></span>
            <span id="offreHotelEtoiles" class="ms-1" style="color: #f59f00; font-size: 0.95rem;"></span>
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="publier_offre">
          <input type="hidden" name="hotel_id" id="offreHotelId" value="">

          <div class="mb-3">
            <label for="type_chambre" class="form-label fw-semibold">Type de chambre *</label>
            <input type="text" name="type_chambre" id="type_chambre" class="form-control" placeholder="Ex. Chambre Supérieure, Suite..." required>
          </div>

          <div class="row g-2">
            <div class="col-sm-6">
              <label for="prix" class="form-label fw-semibold">Tarif dernière minute (€) *</label>
              <input type="number" step="0.01" min="1" name="prix" id="prix" class="form-control" placeholder="Ex. 85.00" required>
            </div>
            <div class="col-sm-6">
              <label for="statut" class="form-label fw-semibold">Statut</label>
              <select name="statut" id="statut" class="form-select">
                <option value="active" selected>Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
          <button type="submit" class="btn btn-success">Publier une offre</button>
        </div>
      </form>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.querySelectorAll('.btn-open-offre-modal').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const nbEtoiles = parseInt(btn.getAttribute('data-hotel-etoiles') || '0', 10);
        document.getElementById('offreHotelId').value = btn.getAttribute('data-hotel-id') || '';
        document.getElementById('offreHotelNom').textContent = btn.getAttribute('data-hotel-nom') || '';
        document.getElementById('offreHotelEtoiles').textContent = nbEtoiles > 0 ? '★'.repeat(nbEtoiles) : '';
        document.getElementById('type_chambre').focus();
      });
    });
  </script>
</body>
</html>