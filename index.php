<?php
require_once 'auth.php';
requireRole('admin');

// Chargement de config.php selon l'emplacement du fichier
$configPath = file_exists(__DIR__ . '/../../config.php')
    ? __DIR__ . '/../../config.php'
    : __DIR__ . '/config.php';
require_once $configPath;

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flashMessage = null;
$flashType = 'success';

// Détection dynamique des colonnes optionnelles sur `offres` pour éviter toute erreur SQL
$offreColumns = [];
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM offres");
    foreach ($colStmt->fetchAll() as $col) {
        $offreColumns[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $offreColumns = ['hotel_id' => true, 'type_chambre' => true, 'prix' => true, 'statut' => true];
}

// Traitement des actions POST (publier une chambre, basculer statut, supprimer)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $flashMessage = "Jeton de sécurité invalide. Veuillez réessayer.";
        $flashType = 'danger';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'publier_chambre') {
            $hotelId     = isset($_POST['hotel_id']) ? (int) $_POST['hotel_id'] : 0;
            $typeChambre = trim($_POST['type_chambre'] ?? '');
            $prixRaw     = str_replace(',', '.', trim($_POST['prix'] ?? '0'));
            $prix        = (float) $prixRaw;
            $statut      = ($_POST['statut'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            $description = trim($_POST['description'] ?? '');
            $stock       = max(1, (int) ($_POST['stock'] ?? 1));

            // Vérifier que l'hôtel existe
            $stmtHotel = $pdo->prepare("SELECT id, nom FROM hotels WHERE id = :id LIMIT 1");
            $stmtHotel->execute([':id' => $hotelId]);
            $hotelCible = $stmtHotel->fetch();

            if (!$hotelCible) {
                $flashMessage = "Hôtel introuvable.";
                $flashType = 'danger';
            } elseif ($typeChambre === '' || $prix <= 0) {
                $flashMessage = "Veuillez renseigner un type de chambre et un prix supérieur à 0 €.";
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

                if (!empty($offreColumns['description'])) {
                    $fields[] = 'description';
                    $placeholders[] = ':description';
                    $params[':description'] = $description !== '' ? $description : null;
                }
                if (!empty($offreColumns['stock'])) {
                    $fields[] = 'stock';
                    $placeholders[] = ':stock';
                    $params[':stock'] = $stock;
                }
                if (!empty($offreColumns['created_at'])) {
                    $fields[] = 'created_at';
                    $placeholders[] = 'NOW()';
                }

                $sqlInsert = "INSERT INTO offres (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $placeholders) . ")";
                $stmtInsert = $pdo->prepare($sqlInsert);
                $stmtInsert->execute($params);

                $flashMessage = "Chambre <strong>" . htmlspecialchars($typeChambre) . "</strong> ("
                    . number_format($prix, 2, ',', ' ') . " €) publiée pour <strong>"
                    . htmlspecialchars($hotelCible['nom']) . "</strong>.";
            }
        } elseif ($action === 'toggle_statut') {
            $offreId = isset($_POST['offre_id']) ? (int) $_POST['offre_id'] : 0;
            if ($offreId > 0) {
                $stmtToggle = $pdo->prepare("
                    UPDATE offres
                    SET statut = CASE WHEN statut = 'active' THEN 'inactive' ELSE 'active' END
                    WHERE id = :id
                ");
                $stmtToggle->execute([':id' => $offreId]);
                $flashMessage = "Statut de l'offre #{$offreId} mis à jour.";
            }
        } elseif ($action === 'supprimer_offre') {
            $offreId = isset($_POST['offre_id']) ? (int) $_POST['offre_id'] : 0;
            if ($offreId > 0) {
                $stmtDel = $pdo->prepare("DELETE FROM offres WHERE id = :id");
                $stmtDel->execute([':id' => $offreId]);
                $flashMessage = "Offre #{$offreId} supprimée.";
            }
        }
    }
}

// Récupération des hôtels et du nombre d'offres par hôtel
$sqlHotels = "
    SELECT
        h.id,
        h.nom,
        h.adresse,
        h.code_postal,
        h.ville,
        h.telephone,
        h.email,
        h.url,
        COUNT(o.id) AS total_offres,
        SUM(CASE WHEN o.statut = 'active' THEN 1 ELSE 0 END) AS offres_actives
    FROM hotels h
    LEFT JOIN offres o ON o.hotel_id = h.id
    GROUP BY h.id, h.nom, h.adresse, h.code_postal, h.ville, h.telephone, h.email, h.url
    ORDER BY h.nom ASC
";
$hotels = $pdo->query($sqlHotels)->fetchAll();

// Liste des chambres / offres publiées
$filterHotelId = isset($_GET['hotel_id']) && $_GET['hotel_id'] !== '' ? (int) $_GET['hotel_id'] : 0;
$sqlOffres = "
    SELECT
        o.id,
        o.hotel_id,
        o.type_chambre,
        o.prix,
        o.statut,
        " . (!empty($offreColumns['description']) ? "o.description," : "NULL AS description,") . "
        " . (!empty($offreColumns['stock']) ? "o.stock," : "1 AS stock,") . "
        " . (!empty($offreColumns['created_at']) ? "o.created_at," : "NULL AS created_at,") . "
        h.nom AS hotel_nom,
        h.ville AS hotel_ville
    FROM offres o
    JOIN hotels h ON h.id = o.hotel_id
    " . ($filterHotelId > 0 ? "WHERE o.hotel_id = :hotel_id" : "") . "
    ORDER BY o.id DESC
";
$stmtOffres = $pdo->prepare($sqlOffres);
if ($filterHotelId > 0) {
    $stmtOffres->execute([':hotel_id' => $filterHotelId]);
} else {
    $stmtOffres->execute();
}
$offres = $stmtOffres->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>LaVache Admin – Hôtels &amp; Publication de chambres</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root { --row-max: 1180px; }
  </style>
</head>
<body class="bg-light">
  <?php require_once 'nav.php'; ?>

  <div class="container py-4 pb-5" style="max-width: 1180px;">
    <?php if ($flashMessage !== null): ?>
      <div class="alert alert-<?= htmlspecialchars($flashType) ?> alert-dismissible fade show" role="alert">
        <?= $flashMessage ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
      </div>
    <?php endif; ?>

    <!-- Liste des hôtels avec bouton "Publier" dédié pour chaque hôtel -->
    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header bg-white fw-bold py-3 d-flex justify-content-between align-items-center">
        <span><i class="bi bi-door-open me-1"></i> Hôtels partenaires — Publier une chambre</span>
        <span class="badge bg-primary-subtle text-primary"><?= count($hotels) ?> hôtels</span>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Hôtel</th>
              <th>Localisation</th>
              <th class="text-center">Offres actives</th>
              <th>Site / Réservation</th>
              <th class="text-end">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($hotels)): ?>
              <tr>
                <td colspan="5" class="text-center py-4 text-muted">Aucun hôtel enregistré en base.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($hotels as $h): ?>
                <?php
                  $hid = (int) $h['id'];
                  $hNom = $h['nom'];
                  $hLoc = trim(($h['code_postal'] ?? '') . ' ' . ($h['ville'] ?? ''));
                ?>
                <tr>
                  <td>
                    <div class="fw-semibold"><?= htmlspecialchars($hNom) ?></div>
                    <?php if (!empty($h['adresse'])): ?>
                      <div class="small text-muted"><?= htmlspecialchars($h['adresse']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td><?= htmlspecialchars($hLoc) ?></td>
                  <td class="text-center">
                    <span class="badge bg-success-subtle text-success">
                      <?= (int) $h['offres_actives'] ?> / <?= (int) $h['total_offres'] ?>
                    </span>
                  </td>
                  <td class="small">
                    <?php if (!empty($h['url'])): ?>
                      <a href="<?= htmlspecialchars($h['url']) ?>" target="_blank" rel="noopener noreferrer" class="text-decoration-none">
                        Lien hôtel <i class="bi bi-box-arrow-up-right"></i>
                      </a>
                    <?php else: ?>
                      <span class="text-muted">Non renseigné</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-end text-nowrap">
                    <button
                      type="button"
                      class="btn btn-sm btn-primary btn-publier-hotel"
                      data-bs-toggle="modal"
                      data-bs-target="#modalPublierChambre"
                      data-hotel-id="<?= $hid ?>"
                      data-hotel-nom="<?= htmlspecialchars($hNom, ENT_QUOTES, 'UTF-8') ?>"
                    >
                      <i class="bi bi-plus-circle me-1"></i>Publier
                    </button>
                    <a href="?hotel_id=<?= $hid ?>" class="btn btn-sm btn-outline-secondary" title="Filtrer les offres de cet hôtel">
                      Offres
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Chambres / offres déjà publiées -->
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold">
          <i class="bi bi-list-ul me-1"></i> Chambres publiées (<?= count($offres) ?>)
        </span>
        <?php if ($filterHotelId > 0): ?>
          <a href="index.php" class="btn btn-sm btn-outline-secondary">Afficher tous les hôtels</a>
        <?php endif; ?>
      </div>
      <div class="table-responsive">
        <table class="table table-striped table-hover align-middle mb-0 small">
          <thead class="table-light">
            <tr>
              <th>#ID</th>
              <th>Hôtel</th>
              <th>Type de chambre</th>
              <th class="text-end">Tarif</th>
              <th class="text-center">Statut</th>
              <th class="text-end">Gestion</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($offres)): ?>
              <tr>
                <td colspan="6" class="text-center py-4 text-muted">Aucune chambre publiée pour le moment.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($offres as $o): ?>
                <?php
                  $oid = (int) $o['id'];
                  $isActive = (($o['statut'] ?? 'active') === 'active');
                ?>
                <tr>
                  <td>#<?= $oid ?></td>
                  <td>
                    <div class="fw-semibold"><?= htmlspecialchars($o['hotel_nom']) ?></div>
                    <div class="text-muted"><?= htmlspecialchars($o['hotel_ville'] ?? '') ?></div>
                  </td>
                  <td>
                    <div class="fw-semibold"><?= htmlspecialchars($o['type_chambre']) ?></div>
                    <?php if (!empty($o['description'])): ?>
                      <div class="text-muted"><?= htmlspecialchars($o['description']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="text-end fw-bold text-danger">
                    <?= number_format((float) $o['prix'], 2, ',', ' ') ?> €
                  </td>
                  <td class="text-center">
                    <?php if ($isActive): ?>
                      <span class="badge bg-success">Active</span>
                    <?php else: ?>
                      <span class="badge bg-secondary">Inactive</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-end text-nowrap">
                    <form method="post" class="d-inline">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                      <input type="hidden" name="action" value="toggle_statut">
                      <input type="hidden" name="offre_id" value="<?= $oid ?>">
                      <button type="submit" class="btn btn-sm btn-outline-primary">
                        <?= $isActive ? 'Désactiver' : 'Activer' ?>
                      </button>
                    </form>
                    <form method="post" class="d-inline" onsubmit="return confirm('Supprimer cette chambre ?');">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                      <input type="hidden" name="action" value="supprimer_offre">
                      <input type="hidden" name="offre_id" value="<?= $oid ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger">
                        <i class="bi bi-trash"></i>
                      </button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Modale de publication de chambre (pré-remplie par le bouton "Publier" de chaque hôtel) -->
  <div class="modal fade" id="modalPublierChambre" tabindex="-1" aria-labelledby="modalPublierLabel" aria-hidden="true">
    <div class="modal-dialog">
      <form method="post" class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="modalPublierLabel">
            Publier une chambre — <span id="modalHotelNom" class="text-primary"></span>
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
          <input type="hidden" name="action" value="publier_chambre">
          <input type="hidden" name="hotel_id" id="modalHotelId" value="">

          <div class="mb-3">
            <label for="type_chambre" class="form-label fw-semibold">Type de chambre *</label>
            <input type="text" name="type_chambre" id="type_chambre" class="form-control" placeholder="Ex. Chambre Double Supérieure, Familiale..." required>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-sm-6">
              <label for="prix" class="form-label fw-semibold">Tarif dernière minute (€) *</label>
              <input type="number" step="0.01" min="1" name="prix" id="prix" class="form-control" placeholder="Ex. 79.00" required>
            </div>
            <div class="col-sm-6">
              <label for="statut" class="form-label fw-semibold">Statut de publication</label>
              <select name="statut" id="statut" class="form-select">
                <option value="active" selected>Active (visible sur La Vache)</option>
                <option value="inactive">Inactive (brouillon / masquée)</option>
              </select>
            </div>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-sm-4">
              <label for="stock" class="form-label fw-semibold">Stock indicatif</label>
              <input type="number" min="1" name="stock" id="stock" class="form-control" value="1">
            </div>
            <div class="col-sm-8">
              <label for="description" class="form-label fw-semibold">Précision / note courte</label>
              <input type="text" name="description" id="description" class="form-control" placeholder="Ex. Dernière chambre dispo ce soir">
            </div>
          </div>

          <div class="alert alert-light border small mb-0 text-muted">
            Réservation et paiement directs sur le site de l'hôtel. Commission de <strong>21,00 €</strong> due par réservation conclue.
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-check2-circle me-1"></i>Publier la chambre
          </button>
        </div>
      </form>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.querySelectorAll('.btn-publier-hotel').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var hotelId = btn.getAttribute('data-hotel-id') || '';
        var hotelNom = btn.getAttribute('data-hotel-nom') || '';
        document.getElementById('modalHotelId').value = hotelId;
        document.getElementById('modalHotelNom').textContent = hotelNom;
        document.getElementById('type_chambre').focus();
      });
    });
  </script>
</body>
</html>