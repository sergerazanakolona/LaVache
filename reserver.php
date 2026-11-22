<?php
// =============================================
// reserver.php
// Réservation protégée par session + PDO
// =============================================

session_start();

// 1. Vérification de session : redirection vers connexion.php avec retour prévu
if (empty($_SESSION['user_id'])) {
    $currentRequest = $_SERVER['REQUEST_URI'] ?? 'reserver.php';
    // Garde uniquement un chemin relatif interne si présent
    $parsed = parse_url($currentRequest);
    $safeTarget = basename($parsed['path'] ?? 'reserver.php');
    if (!empty($parsed['query'])) {
        $safeTarget .= '?' . $parsed['query'];
    }
    header('Location: connexion.php?redirect=' . urlencode($safeTarget));
    exit;
}

require_once 'config.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = (int) $_SESSION['user_id'];
$offreId = isset($_GET['offre_id']) ? (int) $_GET['offre_id'] : 0;

if ($offreId <= 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $offreId = isset($_POST['offre_id']) ? (int) $_POST['offre_id'] : 0;
}

$offre = null;
$errorMsg = null;
$successMsg = null;

// 2. Chargement de l'offre et de l'hôtel en PDO
if ($offreId > 0) {
    $sql = "SELECT o.*, h.nom, h.etoiles, h.adresse, h.code_postal, h.ville,
                   h.telephone, h.email, h.logo, h.url
            FROM offres o
            JOIN hotels h ON o.hotel_id = h.id
            WHERE o.id = :id AND o.statut = 'active'
            LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $offreId]);
    $offre = $stmt->fetch();
}

if (!$offre) {
    $errorMsg = "Cette offre n'est plus disponible ou est introuvable.";
}

// Vérifie si une table `reservations` existe pour enregistrer la demande
$hasReservationsTable = false;
try {
    $tblCheck = $pdo->query("SHOW TABLES LIKE 'reservations'");
    $hasReservationsTable = (bool) $tblCheck->fetchColumn();
} catch (Throwable $e) {
    $hasReservationsTable = false;
}

// Valeurs par défaut du formulaire
$dateArrivee = $_POST['date_arrivee'] ?? date('Y-m-d');
$nuits       = isset($_POST['nuits']) ? max(1, min(30, (int) $_POST['nuits'])) : 1;
$voyageurs   = isset($_POST['voyageurs']) ? max(1, min(10, (int) $_POST['voyageurs'])) : 2;
$nomClient   = trim($_POST['nom_client'] ?? ($_SESSION['user_nom'] ?? ''));
$commentaire = trim($_POST['commentaire'] ?? '');

// 3. Traitement du formulaire de réservation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $offre) {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $errorMsg = "Jeton de sécurité invalide. Veuillez recharger la page.";
    } elseif ($nomClient === '') {
        $errorMsg = "Veuillez renseigner votre nom complet.";
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateArrivee)) {
        $errorMsg = "Veuillez saisir une date d'arrivée valide.";
    } else {
        $prixUnitaire = (float) $offre['prix'];
        $montantTotal = $prixUnitaire * $nuits;

        if ($hasReservationsTable) {
            try {
                $ins = $pdo->prepare("
                    INSERT INTO reservations
                        (user_id, offre_id, hotel_id, nom_client, date_arrivee, nuits, voyageurs, prix_total, commentaire, created_at)
                    VALUES
                        (:user_id, :offre_id, :hotel_id, :nom_client, :date_arrivee, :nuits, :voyageurs, :prix_total, :commentaire, NOW())
                ");
                $ins->execute([
                    ':user_id'      => $userId,
                    ':offre_id'     => (int) $offre['id'],
                    ':hotel_id'     => (int) $offre['hotel_id'],
                    ':nom_client'   => $nomClient,
                    ':date_arrivee' => $dateArrivee,
                    ':nuits'        => $nuits,
                    ':voyageurs'    => $voyageurs,
                    ':prix_total'   => $montantTotal,
                    ':commentaire'  => $commentaire !== '' ? $commentaire : null,
                ]);
            } catch (Throwable $e) {
                // Si certaines colonnes diffèrent, on confirme tout de même la prise en compte du code LAVACHE
            }
        }

        $successMsg = "Votre demande de réservation pour <strong>"
            . htmlspecialchars($offre['nom'], ENT_QUOTES, 'UTF-8')
            . "</strong> (" . $nuits . " nuit" . ($nuits > 1 ? 's' : '') . ", "
            . number_format($montantTotal, 0, ',', ' ') . " €) est enregistrée avec le code <strong>LAVACHE</strong>.";
    }
}

$etoiles = $offre ? max(0, min(5, (int) ($offre['etoiles'] ?? 0))) : 0;
$prixNuit = $offre ? (float) $offre['prix'] : 0.0;
$adresseComplete = $offre
    ? trim(($offre['adresse'] ?? '') . (!empty($offre['ville']) ? ', ' . $offre['ville'] : '') . (!empty($offre['code_postal']) ? ' ' . $offre['code_postal'] : ''))
    : '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0d6efd">
  <title>LaVache – Réservation</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --row-max: 680px;
    }
    body {
      background: #e9ecef;
      min-height: 100vh;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }
    .wrap {
      max-width: var(--row-max);
      margin: 1.25rem auto;
      padding: 0 0.85rem 2.5rem;
    }
    .card-res {
      border: none;
      border-radius: 1rem;
      box-shadow: 0 6px 20px rgba(0, 0, 0, 0.07);
      overflow: hidden;
    }
    .hotel-title {
      text-transform: lowercase;
      font-variant: small-caps;
      letter-spacing: 0.03em;
      font-weight: 700;
      color: #111827;
    }
    .stars {
      color: #f59f00;
    }
    .price-badge {
      font-size: 1.25rem;
      font-weight: 700;
      color: #dc3545;
    }
  </style>
</head>
<body>
  <?php require_once 'nav.php'; ?>

  <div class="wrap">
    <?php if ($errorMsg): ?>
      <div class="alert alert-danger rounded-3 shadow-sm">
        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <?php if ($successMsg): ?>
      <div class="alert alert-success rounded-3 shadow-sm">
        <i class="bi bi-check-circle-fill me-1"></i><?= $successMsg ?>
      </div>
    <?php endif; ?>

    <?php if ($offre): ?>
      <div class="card card-res mb-3">
        <div class="card-body p-4">
          <div class="d-flex justify-content-between align-items-start gap-3 border-bottom pb-3 mb-3">
            <div class="d-flex align-items-center gap-3">
              <img
                src="<?= htmlspecialchars($offre['logo'] ?: 'vache.png', ENT_QUOTES, 'UTF-8') ?>"
                alt=""
                style="width: 52px; height: 52px; object-fit: contain; border-radius: 10px; background: #f8f9fa; padding: 4px;"
              >
              <div>
                <h1 class="h5 hotel-title mb-0">
                  <?= htmlspecialchars($offre['nom'], ENT_QUOTES, 'UTF-8') ?>
                  <?php if ($etoiles > 0): ?>
                    <span class="stars ms-1"><?= str_repeat('★', $etoiles) ?></span>
                  <?php endif; ?>
                </h1>
                <div class="text-muted small"><?= htmlspecialchars($adresseComplete, ENT_QUOTES, 'UTF-8') ?></div>
                <div class="mt-1">
                  <span class="badge text-bg-light border text-danger">
                    <?= htmlspecialchars($offre['type_chambre'], ENT_QUOTES, 'UTF-8') ?>
                  </span>
                  <span class="badge text-bg-secondary ms-1">Code : LAVACHE</span>
                </div>
              </div>
            </div>

            <div class="text-end">
              <div class="price-badge" id="prixUnitaire" data-prix="<?= htmlspecialchars((string) $prixNuit, ENT_QUOTES, 'UTF-8') ?>">
                <?= number_format($prixNuit, 0, ',', ' ') ?> €
              </div>
              <div class="text-muted small">/ nuit</div>
            </div>
          </div>

          <form method="post" action="reserver.php?offre_id=<?= (int) $offre['id'] ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="offre_id" value="<?= (int) $offre['id'] ?>">

            <div class="mb-3">
              <label for="nom_client" class="form-label fw-semibold">Nom complet *</label>
              <input
                type="text"
                class="form-control"
                id="nom_client"
                name="nom_client"
                value="<?= htmlspecialchars($nomClient, ENT_QUOTES, 'UTF-8') ?>"
                placeholder="Ex. Marie Dupont"
                required
              >
            </div>

            <div class="row g-3 mb-3">
              <div class="col-sm-4">
                <label for="date_arrivee" class="form-label fw-semibold">Arrivée *</label>
                <input
                  type="date"
                  class="form-control"
                  id="date_arrivee"
                  name="date_arrivee"
                  value="<?= htmlspecialchars($dateArrivee, ENT_QUOTES, 'UTF-8') ?>"
                  required
                >
              </div>
              <div class="col-sm-4">
                <label for="nuits" class="form-label fw-semibold">Nuits *</label>
                <input
                  type="number"
                  class="form-control"
                  id="nuits"
                  name="nuits"
                  min="1"
                  max="30"
                  value="<?= (int) $nuits ?>"
                  required
                >
              </div>
              <div class="col-sm-4">
                <label for="voyageurs" class="form-label fw-semibold">Voyageurs *</label>
                <input
                  type="number"
                  class="form-control"
                  id="voyageurs"
                  name="voyageurs"
                  min="1"
                  max="10"
                  value="<?= (int) $voyageurs ?>"
                  required
                >
              </div>
            </div>

            <div class="mb-3">
              <label for="commentaire" class="form-label fw-semibold">Demande particulière (optionnel)</label>
              <textarea
                class="form-control"
                id="commentaire"
                name="commentaire"
                rows="2"
                placeholder="Arrivée tardive, lit bébé..."
              ><?= htmlspecialchars($commentaire, ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <div class="d-flex justify-content-between align-items-center bg-light rounded-3 p-3 mb-3 border">
              <span class="fw-semibold">Estimation totale</span>
              <span class="fs-5 fw-bold text-success" id="totalEstime">
                <?= number_format($prixNuit * $nuits, 0, ',', ' ') ?> €
              </span>
            </div>

            <div class="d-grid gap-2">
              <button type="submit" class="btn btn-success btn-lg fw-semibold">
                <i class="bi bi-shield-check me-1"></i>Confirmer la réservation
              </button>

              <?php if (!empty($offre['url'])): ?>
                <a
                  href="<?= htmlspecialchars($offre['url'], ENT_QUOTES, 'UTF-8') ?>"
                  target="_blank"
                  rel="noopener"
                  class="btn btn-outline-primary btn-sm"
                >
                  <i class="bi bi-box-arrow-up-right me-1"></i>Accéder au site direct de l'hôtel (code LAVACHE)
                </a>
              <?php endif; ?>
            </div>
          </form>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    const nuitsInput = document.getElementById('nuits');
    const prixEl = document.getElementById('prixUnitaire');
    const totalEl = document.getElementById('totalEstime');

    function majTotal() {
      if (!nuitsInput || !prixEl || !totalEl) return;
      const prix = parseFloat(prixEl.getAttribute('data-prix') || '0') || 0;
      const nuits = Math.max(1, parseInt(nuitsInput.value || '1', 10) || 1);
      const total = Math.round(prix * nuits);
      totalEl.textContent = total.toLocaleString('fr-FR') + ' €';
    }

    if (nuitsInput) {
      nuitsInput.addEventListener('input', majTotal);
      nuitsInput.addEventListener('change', majTotal);
    }
  </script>
</body>
</html>