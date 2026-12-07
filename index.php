<?php
require_once 'auth.php';
requireRoles(['admin', 'hotelier']);

// Chargement de config.php (compatible depuis lavache/hotels/hotels.php ou la racine)
$configPath = file_exists(__DIR__ . '/../../config.php')
    ? __DIR__ . '/../../config.php'
    : __DIR__ . '/config.php';
require_once $configPath;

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
  <title>Today's Hotels &amp; Rooms – LaVache</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --row-max: 900px;
      --nav-height: 66px;
    }

    body {
      background-color: #f0f2f5;
      color: #111827;
      margin: 0;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    }

    /* Splash vache.png + vache.mp3 */
    #splash {
      position: fixed;
      inset: 0;
      z-index: 9999;
      background: #0d6efd;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: opacity 0.45s ease, visibility 0.45s ease;
    }

    #splash.hide {
      opacity: 0;
      visibility: hidden;
      pointer-events: none;
    }

    .splash-logo {
      width: 80px;
      height: 80px;
      object-fit: contain;
      border-radius: 20px;
      background: #fff;
      padding: 10px;
      animation: splashGrow 2.5s ease-out forwards;
    }

    @keyframes splashGrow {
      from { transform: scale(0.55); opacity: 0.85; }
      to   { transform: scale(1.4); opacity: 1; }
    }

    body > nav.navbar:not(.lavache-navbar) {
      display: none !important;
    }

    .navbar.lavache-navbar {
      min-height: 66px;
      padding: max(0.55rem, env(safe-area-inset-top)) 1rem 0.55rem 1rem;
      background-color: #ffffff;
      border-bottom: 2px solid #cbd5e1;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
      z-index: 1030;
    }

    .lavache-navbar .container-fluid {
      position: relative;
      display: flex;
      flex-wrap: nowrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.65rem;
      min-width: 0;
    }

    .lavache-navbar .navbar-brand {
      display: inline-flex;
      align-items: center;
      gap: 0.65rem;
      margin: 0;
      padding: 0;
      font-size: 1.38rem;
      font-weight: 400;
      color: #111827;
      letter-spacing: -0.01em;
      text-decoration: none;
      flex-shrink: 0;
      position: relative;
      z-index: 15;
    }

    .lavache-navbar .navbar-brand:hover {
      color: #0d6efd;
    }

    .lavache-navbar .navbar-brand img {
      width: 44px;
      height: 44px;
      object-fit: contain;
      border-radius: 0.65rem;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      padding: 3px;
      flex-shrink: 0;
    }

    .nav-live-info {
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: flex-start;
      line-height: 1.2;
      padding-left: 0.8rem;
      border-left: 1px solid #e5e7eb;
      margin-right: auto;
      min-width: 0;
      position: relative;
      z-index: 1;
    }

    .nav-live-sub {
      font-size: 1.04rem;
      font-weight: 400;
      color: #dc3545;
      font-variant: small-caps;
      letter-spacing: 0.03em;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .nav-live-date {
      font-size: 0.85rem;
      font-weight: 400;
      color: #6b7280;
      font-variant-numeric: tabular-nums;
      margin-top: 0.12rem;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .lavache-nav-right {
      display: inline-flex;
      flex-wrap: nowrap;
      align-items: center;
      gap: 0.5rem;
      flex-shrink: 0;
      z-index: 10;
    }

    .case-search {
      display: inline-flex;
      flex-wrap: nowrap;
      align-items: center;
      gap: 0.3rem;
      height: 34px;
      min-height: 34px;
      padding: 0.15rem 0.35rem;
      border-radius: 0.55rem;
      border: 1px solid #dee2e6;
      background: #f8fafc;
      flex-shrink: 0;
      position: relative;
      z-index: 10;
      transition: width 0.25s ease, box-shadow 0.25s ease, background-color 0.25s ease;
    }

    /* Après 2s : chevauche partiellement ce qui dépasse à gauche sans couvrir le logo, avec espace avant le calendrier */
    .case-search.is-partial-overlay {
      position: absolute;
      top: 50%;
      right: 46px;
      transform: translateY(-50%);
      width: 205px;
      max-width: calc(100% - 106px);
      background: rgba(255, 255, 255, 0.96);
      border-color: #cbd5e1;
      box-shadow: -4px 2px 12px rgba(15, 23, 42, 0.08);
      z-index: 12;
    }

    .search-loupe {
      color: #6c757d;
      font-size: 0.88rem;
      line-height: 1;
      flex-shrink: 0;
    }

    .filter-search {
      border: 1px solid #dee2e6;
      border-radius: 0.4rem;
      background: #ffffff;
      font-size: 0.8rem;
      height: 26px;
      min-height: 26px;
      padding: 0 0.45rem;
      width: 150px;
      min-width: 0;
      flex: 1 1 auto;
    }

    .case-search.is-partial-overlay .filter-search {
      width: 100%;
    }

    .filter-search:focus {
      outline: none;
      border-color: #0d6efd;
    }

    .search-play {
      width: 26px;
      height: 26px;
      border: none;
      border-radius: 0.4rem;
      background: #198754;
      color: #ffffff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      font-size: 0.85rem;
      flex-shrink: 0;
    }

    /* Icône calendrier colorée sans contour, alignée sur l'épaisseur de .case-search / .filter-search */
    .nav-calendar-link {
      width: 34px;
      height: 34px;
      padding: 0;
      border: none;
      background: transparent;
      color: #0d6efd;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.45rem;
      line-height: 1;
      flex-shrink: 0;
      position: relative;
      z-index: 15;
      transition: color 0.15s ease, transform 0.15s ease;
    }

    .nav-calendar-link:hover,
    .nav-calendar-link:focus {
      color: #1d4ed8;
      transform: scale(1.06);
    }

    .page-wrap {
      max-width: var(--row-max);
      margin: 1rem auto;
      padding: 0 0.85rem 2.5rem;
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

    .lavache-ad-row {
      background-color: #ffffff;
      border: 1px solid #e5e7eb;
      border-radius: 0.65rem;
      padding: 0.45rem 0.65rem;
      margin-bottom: 0.6rem;
      box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);
      overflow: hidden;
    }

    .lavache-ad-row img {
      display: block;
      width: 100%;
      max-height: 135px;
      object-fit: cover;
      border-radius: 0.45rem;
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

    @media (max-width: 576px) {
      .navbar.lavache-navbar {
        min-height: 58px;
        padding: 0.45rem 0.65rem;
      }
      .lavache-navbar .container-fluid {
        gap: 0.4rem;
      }
      .lavache-navbar .navbar-brand img {
        width: 36px;
        height: 36px;
      }
      .nav-live-info {
        padding-left: 0.45rem;
      }
      .nav-live-sub {
        font-size: 0.88rem;
      }
      .nav-live-date {
        font-size: 0.72rem;
      }
      .lavache-nav-right {
        gap: 0.45rem;
      }
      .case-search {
        height: 30px;
        min-height: 30px;
      }
      .filter-search {
        width: 82px;
        height: 24px;
        min-height: 24px;
        font-size: 0.74rem;
      }
      .search-play {
        width: 24px;
        height: 24px;
      }
      .case-search.is-partial-overlay {
        right: 40px;
        width: 156px;
        max-width: calc(100% - 88px);
      }
      .nav-calendar-link {
        width: 30px;
        height: 30px;
        font-size: 1.25rem;
      }
      .lavache-ad-row img {
        max-height: 95px;
      }
    }
  </style>
</head>
<body>
  <div id="splash">
    <img src="vache.png" alt="LaVache" class="splash-logo">
  </div>
  <audio id="vacheAudio" preload="auto">
    <source src="vache.mp3" type="audio/mpeg">
  </audio>

  <nav class="navbar lavache-navbar sticky-top" id="lavacheMainNavbar">
    <div class="container-fluid">
      <a class="navbar-brand" href="index.php" title="Accueil">
        <img src="vache.png" alt="LaVache">
      </a>

      <div class="nav-live-info" id="navLiveInfo">
        <span class="nav-live-sub">Today's Hotels &amp; Rooms</span>
        <span class="nav-live-date" id="navDateLine">Vendredi 4 décembre | 00:34:00</span>
      </div>

      <div class="lavache-nav-right">
        <div class="case-search" id="lavacheCaseSearch">
          <span class="search-loupe"><i class="bi bi-search"></i></span>
          <input type="search" id="searchInput" class="filter-search"
                 placeholder="Hôtel, ville, CP…" autocomplete="off">
          <button type="button" class="search-play" id="searchPlay" title="Rechercher">
            <i class="bi bi-play-fill"></i>
          </button>
        </div>

        <a href="plus-hotels-rooms.php" class="nav-calendar-link"
           title="Autres Dates et Hôtels" aria-label="Autres Dates et Hôtels">
          <i class="bi bi-calendar-date-fill"></i>
        </a>
      </div>
    </div>
  </nav>

  <div class="page-wrap" id="lavacheMainContent">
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
        <div class="hotel-row-card dash-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>">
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
      <div id="noSearchResults" class="bg-white rounded-3 p-4 text-center text-muted shadow-sm d-none">
        Aucun hôtel ne correspond à votre recherche.
      </div>
    <?php endif; ?>
  </div>

  <!-- Modale de publication d'offre -->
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
    function syncLavacheNavHeight() {
      const nav = document.getElementById('lavacheMainNavbar');
      if (nav) {
        document.documentElement.style.setProperty('--nav-height', nav.offsetHeight + 'px');
      }
    }

    function updateLavacheClock() {
      const now = new Date();
      const dateStr = now.toLocaleDateString('fr-FR', {
        weekday: 'long',
        day: 'numeric',
        month: 'long'
      });
      const timeStr = now.toLocaleTimeString('fr-FR', { hour12: false });
      const el = document.getElementById('navDateLine');
      if (el) {
        el.textContent = dateStr.charAt(0).toUpperCase() + dateStr.slice(1) + ' | ' + timeStr;
      }
    }

    // 2 secondes après l'ouverture : chevauchement partiel uniquement sur ce qui dépasse à gauche
    function enablePartialSearchOverlay() {
      const searchBox = document.getElementById('lavacheCaseSearch');
      if (searchBox) {
        searchBox.classList.add('is-partial-overlay');
        syncLavacheNavHeight();
      }
    }

    syncLavacheNavHeight();
    updateLavacheClock();
    setInterval(updateLavacheClock, 1000);
    window.addEventListener('resize', syncLavacheNavHeight);
    window.addEventListener('load', function () {
      const splash = document.getElementById('splash');
      const audio = document.getElementById('vacheAudio');
      if (audio) {
        audio.play().catch(function () {});
      }
      setTimeout(function () {
        splash?.classList.add('hide');
      }, 1600);
      setTimeout(enablePartialSearchOverlay, 2000);
    });

    document.querySelectorAll('.btn-open-offre-modal').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const nbEtoiles = parseInt(btn.getAttribute('data-hotel-etoiles') || '0', 10);
        const adresse = btn.getAttribute('data-hotel-adresse') || '';
        document.getElementById('offreHotelId').value = btn.getAttribute('data-hotel-id') || '';
        document.getElementById('offreHotelNom').textContent = btn.getAttribute('data-hotel-nom') || '';
        document.getElementById('offreHotelEtoiles').textContent = nbEtoiles > 0 ? '★'.repeat(nbEtoiles) : '';
        document.getElementById('offreHotelAdresse').textContent = adresse !== '' ? adresse : 'Adresse non renseignée';
        document.getElementById('type_chambre').selectedIndex = 0;
        document.getElementById('type_chambre').focus();
      });
    });

    function createAdRow() {
      const adRow = document.createElement('div');
      adRow.className = 'lavache-ad-row';
      const img = document.createElement('img');
      img.src = 'pub.jpg';
      img.alt = 'Publicité';
      adRow.appendChild(img);
      return adRow;
    }

    // Alternance stricte : 5 hôtels visibles -> pub.jpg -> 5 hôtels visibles, uniquement s'il reste >= 1 résultat en dessous
    function refreshAdsLayout() {
      document.querySelectorAll('.lavache-ad-row').forEach(ad => ad.remove());

      const visibleRows = Array.from(document.querySelectorAll('#lavacheMainContent .dash-row')).filter(
        row => !row.classList.contains('is-hidden')
      );

      for (let i = 4; i < visibleRows.length - 1; i += 5) {
        visibleRows[i].insertAdjacentElement('afterend', createAdRow());
      }
    }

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
      const terms = q ? q.split(' ').filter(Boolean) : [];
      const cards = Array.from(document.querySelectorAll('#lavacheMainContent .dash-row'));
      let visibleCount = 0;

      cards.forEach(card => {
        const hay = normalize(card.dataset.search || '');
        const ok = terms.length === 0 || terms.every(part => hay.includes(part));
        card.classList.toggle('is-hidden', !ok);
        if (ok) visibleCount += 1;
      });

      const emptyEl = document.getElementById('noSearchResults');
      if (emptyEl) {
        emptyEl.classList.toggle('d-none', !(cards.length > 0 && visibleCount === 0));
      }

      refreshAdsLayout();
    }

    document.getElementById('searchPlay')?.addEventListener('click', applySearch);
    document.getElementById('searchInput')?.addEventListener('input', applySearch);
    document.getElementById('searchInput')?.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        applySearch();
      }
    });

    refreshAdsLayout();
  </script>
</body>
</html>