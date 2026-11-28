<?php
// =============================================
// admin-publier-offre.php - Publier une offre
// Popup identique à hotels.php
// =============================================

require_once 'auth.php';
requireRole('admin');
require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLoggedIn = !empty($_SESSION['user_id']);
$userRole   = strtolower((string) ($_SESSION['user_role'] ?? $_SESSION['role'] ?? ''));
$isAdmin    = function_exists('isAdmin') ? (bool) isAdmin() : ($userRole === 'admin');
$userLabel  = trim((string) ($_SESSION['user_name'] ?? $_SESSION['username'] ?? $_SESSION['email'] ?? ''));
if ($userLabel === '' && $isLoggedIn) {
    $userLabel = $isAdmin ? 'Admin' : 'Compte';
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flashMessage = null;
$flashType = 'success';

$typesChambreAutorises = ['Simple', 'Double', 'Triple', 'Familliale', 'Suite'];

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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'publier_offre') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $flashMessage = "Jeton de sécurité invalide. Veuillez réessayer.";
        $flashType = 'danger';
    } else {
        $hotelId     = isset($_POST['hotel_id']) ? (int) $_POST['hotel_id'] : 0;
        $typeChambre = trim((string) ($_POST['type_chambre'] ?? ''));
        $prixRaw     = str_replace(',', '.', trim((string) ($_POST['prix'] ?? '0')));
        $prix        = (float) $prixRaw;
        $statut      = ($_POST['statut'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

        $stmtHotel = $pdo->prepare("SELECT id, nom FROM hotels WHERE id = :id LIMIT 1");
        $stmtHotel->execute([':id' => $hotelId]);
        $hotelCible = $stmtHotel->fetch();

        if (!$hotelCible) {
            $flashMessage = "Hôtel introuvable.";
            $flashType = 'danger';
        } elseif (!in_array($typeChambre, $typesChambreAutorises, true) || $prix <= 0) {
            $flashMessage = "Veuillez sélectionner un type de chambre valide et saisir un tarif supérieur à 0 €.";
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
                . htmlspecialchars((string) $hotelCible['nom'], ENT_QUOTES, 'UTF-8') . "</strong>.";
        }
    }
}

$etoilesSelect = !empty($hotelColumns['etoiles']) ? "etoiles" : "0 AS etoiles";
$hotels = $pdo->query("
    SELECT id, nom, adresse, code_postal, ville, {$etoilesSelect}
    FROM hotels
    ORDER BY nom ASC
")->fetchAll();

$preselectedHotelId = isset($_GET['hotel_id']) ? (int) $_GET['hotel_id'] : 0;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>La Vache – Publier une offre</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --row-max: 900px;
      --nav-height: 44px;
    }
    body {
      background-color: #f8f9fa;
      color: #111827;
      margin: 0;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    }
    .navbar {
      padding-top: max(0.35rem, env(safe-area-inset-top));
      z-index: 1030;
    }
    /* Masquer uniquement le bouton sandwich de nav.php */
    .navbar .navbar-toggler {
      display: none !important;
    }
    .page-wrap {
      max-width: var(--row-max);
      margin: 1rem auto;
      padding: 0 0.85rem 2.5rem;
    }
    .page-header-bar {
      position: sticky;
      top: var(--nav-height);
      z-index: 1020;
      display: flex;
      flex-wrap: nowrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem 0.65rem;
      margin-bottom: 0.85rem;
      padding: 0.55rem 0.7rem;
      background-color: #e8f1ff;
      border-radius: 0.75rem;
      border: 1px solid #c5d9f7;
      box-shadow: 0 3px 10px rgba(0, 0, 0, 0.06);
    }
    .page-brand {
      display: inline-flex;
      align-items: center;
      gap: 0.55rem;
      min-width: 0;
    }
    .page-logo {
      width: 38px;
      height: 38px;
      object-fit: contain;
      border-radius: 0.6rem;
      background: #ffffff;
      border: 1px solid #dee2e6;
      padding: 3px;
      flex-shrink: 0;
    }
    .page-heading {
      font-weight: 700;
      font-size: 1.15rem;
      color: #dc3545;
      text-transform: lowercase;
      font-variant: small-caps;
      font-variant-caps: small-caps;
      letter-spacing: 0.03em;
      margin: 0;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .page-header-right {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      flex-shrink: 0;
    }
    .case-search {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      min-height: 34px;
      padding: 0.18rem 0.38rem;
      border-radius: 0.55rem;
      border: 1px solid #dee2e6;
      background: #fff;
      flex-shrink: 0;
    }
    .search-loupe {
      color: #6c757d;
      font-size: 0.92rem;
      line-height: 1;
    }
    .filter-search {
      border: 1px solid #dee2e6;
      border-radius: 0.42rem;
      background: #f8f9fa;
      font-size: 0.82rem;
      min-height: 28px;
      padding: 0 0.5rem;
      width: 155px;
    }
    .filter-search:focus {
      outline: none;
      border-color: #0d6efd;
      background: #fff;
    }
    .search-play {
      width: 28px;
      height: 28px;
      border: none;
      border-radius: 0.42rem;
      background: #198754;
      color: #fff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      font-size: 0.9rem;
      flex-shrink: 0;
    }

    /* Bouton sandwich et menu flottant transparent avec fin contour */
    .toolbar-menu-wrap {
      position: relative;
      flex-shrink: 0;
    }
    .toolbar-toggler {
      width: 32px;
      height: 32px;
      padding: 0;
      border: 1px solid transparent;
      border-radius: 0.65rem;
      background: rgba(255, 255, 255, 0.75);
      color: #2c2c2c;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.15rem;
      line-height: 1;
      cursor: pointer;
      flex-shrink: 0;
    }
    .toolbar-toggler:hover,
    .toolbar-toggler:focus,
    .toolbar-toggler[aria-expanded="true"] {
      background: #fff;
      color: #111;
      border-color: #c5d9f7;
    }
    .toolbar-menu-panel {
      display: none;
      position: absolute;
      top: calc(100% + 0.35rem);
      right: 0;
      width: max-content;
      min-width: 135px;
      max-width: 220px;
      background: rgba(255, 255, 255, 0.82);
      backdrop-filter: blur(6px);
      -webkit-backdrop-filter: blur(6px);
      color: #2c2c2c;
      border: 1px solid rgba(44, 44, 44, 0.22);
      border-radius: 0.75rem;
      box-shadow: 0 6px 18px rgba(0, 0, 0, 0.08);
      padding: 0.3rem 0.25rem;
      z-index: 1040;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      font-variant: normal;
      font-variant-caps: normal;
      text-transform: none;
      letter-spacing: normal;
    }
    .toolbar-menu-panel.is-open {
      display: flex;
      flex-direction: column;
      align-items: flex-start;
    }
    .toolbar-menu-item,
    .toolbar-menu-link {
      width: 100%;
      border: none;
      background: transparent;
      color: #2c2c2c;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      justify-content: space-between;
      padding: 0.32rem 0.55rem;
      font-size: 0.88rem;
      font-weight: 500;
      line-height: 1.25;
      text-align: left;
      cursor: pointer;
      white-space: nowrap;
      font-family: inherit;
      font-variant: normal;
      text-transform: none;
      letter-spacing: normal;
    }
    .toolbar-menu-item:hover,
    .toolbar-menu-item:focus,
    .toolbar-menu-link:hover,
    .toolbar-menu-link:focus {
      background: rgba(255, 255, 255, 0.65);
      border-radius: 0.5rem;
      color: #111;
    }
    .toolbar-submenu {
      display: none;
      width: 100%;
      padding: 0.1rem 0 0.2rem 0.55rem;
    }
    .toolbar-submenu.is-open {
      display: flex;
      flex-direction: column;
      align-items: flex-start;
    }
    .toolbar-submenu-link {
      display: inline-flex;
      align-items: center;
      padding: 0.26rem 0.45rem;
      color: #3a3a3a;
      text-decoration: none;
      font-size: 0.83rem;
      font-weight: 400;
      line-height: 1.2;
      white-space: nowrap;
      font-variant: normal;
      text-transform: none;
      letter-spacing: normal;
    }
    .toolbar-submenu-link:hover,
    .toolbar-submenu-link:focus {
      background: rgba(255, 255, 255, 0.65);
      border-radius: 0.4rem;
      color: #111;
    }
    .toolbar-menu-divider {
      width: 100%;
      height: 1px;
      background: rgba(44, 44, 44, 0.14);
      margin: 0.2rem 0;
    }
    .toolbar-menu-account {
      display: flex;
      align-items: center;
      gap: 0.4rem;
      padding: 0.28rem 0.55rem;
      font-size: 0.82rem;
      color: #2c2c2c;
      white-space: nowrap;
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
    .hotel-row-card.is-hidden {
      display: none !important;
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
    .modal-hotel-address {
      font-size: 0.84rem;
      color: #4b5563;
      margin-top: 0.2rem;
    }

    @media (max-width: 600px) {
      .page-heading {
        font-size: 0.95rem;
      }
      .filter-search {
        width: 96px;
        font-size: 0.75rem;
        padding: 0 0.4rem;
      }
      .toolbar-toggler {
        width: 28px;
        height: 28px;
      }
      .toolbar-menu-item,
      .toolbar-menu-link {
        padding: 0.28rem 0.48rem;
        font-size: 0.83rem;
      }
    }
  </style>
</head>
<body>
  <?php require_once 'nav.php'; ?>

  <div class="page-wrap">
    <div class="page-header-bar">
      <div class="page-brand">
        <img src="vache.png" alt="LaVache" class="page-logo">
        <h1 class="page-heading">publier une offre</h1>
      </div>

      <div class="page-header-right">
        <div class="case-search">
          <span class="search-loupe"><i class="bi bi-search"></i></span>
          <input type="search" id="searchInput" class="filter-search"
                 placeholder="Hôtel, ville, CP…" autocomplete="off">
          <button type="button" class="search-play" id="searchPlay" title="Rechercher">
            <i class="bi bi-play-fill"></i>
          </button>
        </div>

        <div class="toolbar-menu-wrap" id="toolbarMenuWrap">
          <button type="button" class="toolbar-toggler" id="toolbarMenuToggle"
                  aria-label="Ouvrir le menu" aria-expanded="false" aria-controls="toolbarMenuPanel">
            <i class="bi bi-list"></i>
          </button>

          <div class="toolbar-menu-panel" id="toolbarMenuPanel" role="menu">
            <a href="utilisateur.php" class="toolbar-menu-link" role="menuitem">Offres du jour</a>
            <a href="hotelier.php" class="toolbar-menu-link" role="menuitem">Espace Hôtelier</a>
            <a href="mes-reservations.php" class="toolbar-menu-link" role="menuitem">Réservations</a>

            <button type="button" class="toolbar-menu-item" id="adminSubmenuToggle"
                    aria-expanded="false" aria-controls="adminSubmenu">
              <span>Admin</span>
              <i class="bi bi-chevron-down ms-1" style="font-size: 0.72rem;"></i>
            </button>
            <div class="toolbar-submenu" id="adminSubmenu">
              <a href="admin.php" class="toolbar-submenu-link" role="menuitem">Tableau de bord</a>
              <a href="hotels.php" class="toolbar-submenu-link" role="menuitem">Hôtels</a>
              <a href="ajouter-hotel.php" class="toolbar-submenu-link" role="menuitem">Ajouter un hôtel</a>
              <a href="admin-publier-offre.php" class="toolbar-submenu-link" role="menuitem">Publier une offre</a>
              <a href="admin_commissions.php" class="toolbar-submenu-link" role="menuitem">Commissions</a>
            </div>

            <div class="toolbar-menu-divider"></div>

            <?php if ($isLoggedIn): ?>
              <div class="toolbar-menu-account">
                <i class="bi bi-person-circle"></i>
                <span><?= htmlspecialchars($userLabel, ENT_QUOTES, 'UTF-8') ?></span>
              </div>
              <a href="logout.php" class="toolbar-menu-link" role="menuitem">Déconnexion</a>
            <?php else: ?>
              <a href="login.php" class="toolbar-menu-link" role="menuitem">Connexion</a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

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
          $searchBlob = mb_strtolower(trim($nom . ' ' . ($h['adresse'] ?? '') . ' ' . ($h['code_postal'] ?? '') . ' ' . ($h['ville'] ?? '')), 'UTF-8');
        ?>
        <div class="hotel-row-card" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>">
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
            data-hotel-adresse="<?= htmlspecialchars($addr, ENT_QUOTES, 'UTF-8') ?>"
          >publier une offre</button>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- Modale de publication d'offre (identique à hotels.php) -->
  <div class="modal fade" id="modalPublierOffre" tabindex="-1" aria-labelledby="modalPublierOffreLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" class="modal-content">
        <div class="modal-header align-items-start">
          <div>
            <h5 class="modal-title mb-0" id="modalPublierOffreLabel">
              <span id="offreHotelNom" class="text-danger" style="text-transform: lowercase; font-variant: small-caps;"></span>
              <span id="offreHotelEtoiles" class="ms-1" style="color: #f59f00; font-size: 0.95rem;"></span>
            </h5>
            <div id="offreHotelAdresse" class="modal-hotel-address"></div>
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="publier_offre">
          <input type="hidden" name="hotel_id" id="offreHotelId" value="">

          <div class="mb-3">
            <label for="type_chambre" class="form-label fw-semibold">Type de chambre *</label>
            <select name="type_chambre" id="type_chambre" class="form-select" required>
              <option value="">Choisir un type de chambre...</option>
              <?php foreach ($typesChambreAutorises as $typeOpt): ?>
                <option value="<?= htmlspecialchars($typeOpt, ENT_QUOTES, 'UTF-8') ?>">
                  <?= htmlspecialchars($typeOpt, ENT_QUOTES, 'UTF-8') ?>
                </option>
              <?php endforeach; ?>
            </select>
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
    function syncNavHeight() {
      const nav = document.querySelector('.navbar');
      if (!nav) return;
      document.documentElement.style.setProperty('--nav-height', nav.offsetHeight + 'px');
    }
    syncNavHeight();
    window.addEventListener('resize', syncNavHeight);

    // Menu sandwich flottant + sous-menu Admin
    const menuToggle = document.getElementById('toolbarMenuToggle');
    const menuPanel = document.getElementById('toolbarMenuPanel');
    const adminToggle = document.getElementById('adminSubmenuToggle');
    const adminSubmenu = document.getElementById('adminSubmenu');

    menuToggle?.addEventListener('click', function (e) {
      e.stopPropagation();
      const isOpen = menuPanel?.classList.toggle('is-open');
      menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    adminToggle?.addEventListener('click', function (e) {
      e.stopPropagation();
      const isOpen = adminSubmenu?.classList.toggle('is-open');
      adminToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    document.addEventListener('click', function (e) {
      if (!document.getElementById('toolbarMenuWrap')?.contains(e.target)) {
        menuPanel?.classList.remove('is-open');
        menuToggle?.setAttribute('aria-expanded', 'false');
      }
    });

    const modalEl = document.getElementById('modalPublierOffre');
    const bsModal = modalEl ? new bootstrap.Modal(modalEl) : null;

    function openOfferModalFromBtn(btn) {
      const nbEtoiles = parseInt(btn.getAttribute('data-hotel-etoiles') || '0', 10);
      const adresse = btn.getAttribute('data-hotel-adresse') || '';
      document.getElementById('offreHotelId').value = btn.getAttribute('data-hotel-id') || '';
      document.getElementById('offreHotelNom').textContent = btn.getAttribute('data-hotel-nom') || '';
      document.getElementById('offreHotelEtoiles').textContent = nbEtoiles > 0 ? '★'.repeat(nbEtoiles) : '';
      document.getElementById('offreHotelAdresse').textContent = adresse !== '' ? adresse : 'Adresse non renseignée';
      document.getElementById('type_chambre').selectedIndex = 0;
      if (bsModal) bsModal.show();
      setTimeout(() => document.getElementById('type_chambre').focus(), 200);
    }

    document.querySelectorAll('.btn-open-offre-modal').forEach(function (btn) {
      btn.addEventListener('click', function () {
        openOfferModalFromBtn(btn);
      });
    });

    <?php if ($preselectedHotelId > 0): ?>
    const targetBtn = document.querySelector('.btn-open-offre-modal[data-hotel-id="<?= $preselectedHotelId ?>"]');
    if (targetBtn) {
      openOfferModalFromBtn(targetBtn);
    }
    <?php endif; ?>

    function normalize(str) {
      return (str || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9\s]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
    }

    function applySearch() {
      const q = normalize(document.getElementById('searchInput')?.value || '');
      document.querySelectorAll('.hotel-row-card').forEach(card => {
        const hay = normalize(card.dataset.search || '');
        const ok = !q || q.split(' ').filter(Boolean).every(part => hay.includes(part));
        card.classList.toggle('is-hidden', !ok);
      });
    }

    document.getElementById('searchPlay')?.addEventListener('click', applySearch);
    document.getElementById('searchInput')?.addEventListener('input', applySearch);
    document.getElementById('searchInput')?.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        applySearch();
      }
    });
  </script>
</body>
</html>