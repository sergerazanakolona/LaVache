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

function cleanHotelText(string $text): string
{
    $cleaned = preg_replace('/\bdouble\b|300\s*(?:,\s*00)?\s*€?|\b300\b/iu', ' ', $text);
    $cleaned = preg_replace('/\s*,\s*,/', ',', (string) $cleaned);
    $cleaned = preg_replace('/\s+/', ' ', (string) $cleaned);
    return trim((string) $cleaned, " \t\n\r\0\x0B,");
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
                . htmlspecialchars(cleanHotelText((string) $hotelCible['nom']), ENT_QUOTES, 'UTF-8') . "</strong>.";
        }
    }
}

// Récupération de la liste des hôtels
$selectFields = ["id", "nom", "adresse", "code_postal", "ville"];
$selectFields[] = !empty($hotelColumns['etoiles']) ? "etoiles" : "0 AS etoiles";
$selectFields[] = !empty($hotelColumns['telephone']) ? "telephone" : "'' AS telephone";
$selectFields[] = !empty($hotelColumns['email']) ? "email" : "'' AS email";
$selectFields[] = !empty($hotelColumns['url']) ? "url" : "'' AS url";

$hotels = $pdo->query("
    SELECT " . implode(', ', $selectFields) . "
    FROM hotels
    ORDER BY nom ASC
")->fetchAll();

$shareBase = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
           . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
           . '/lavache/utilisateur.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Plus d'Hôtels &amp; Rooms – LaVache</title>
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

    body > nav.navbar:not(.lavache-navbar) {
      display: none !important;
    }

    /* Ligne fine au-dessus de la navbar */
    .lavache-top-line {
      height: 2px;
      width: 100%;
      background-color: #94a3b8;
    }

    /* Navbar identique à index.php */
    .navbar.lavache-navbar {
      min-height: 66px;
      padding: max(0.55rem, env(safe-area-inset-top)) 1rem 0.55rem 1rem;
      background-color: #ffffff;
      border-bottom: 2px solid #cbd5e1;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
      z-index: 1030;
    }

    /* Ligne en dessous de la navbar */
    .lavache-bottom-line {
      height: 4px;
      width: 100%;
      background-color: #cbd5e1;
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
      color: #ffc107;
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

    .hotel-row-actions {
      display: inline-flex;
      align-items: center;
      gap: 0.3rem;
      flex-shrink: 0;
    }

    .row-icon-btn {
      width: 30px;
      height: 30px;
      border-radius: 0.45rem;
      border: 1px solid #dee2e6;
      background: #f8fafc;
      color: #111827;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.85rem;
      text-decoration: none;
      cursor: pointer;
      padding: 0;
      flex-shrink: 0;
      transition: background-color 0.15s ease, color 0.15s ease;
    }

    .row-icon-btn:hover,
    .row-icon-btn:focus {
      background: #e9ecef;
      color: #000;
    }

    .row-icon-btn.row-eye-btn {
      background: #e7f1ff;
      border-color: #bfdbfe;
      color: #0d6efd;
    }

    .row-icon-btn.row-eye-btn:hover,
    .row-icon-btn.row-eye-btn:focus {
      background: #dbeafe;
      color: #1d4ed8;
    }

    .row-icon-btn.is-off {
      opacity: 0.35;
      pointer-events: none;
    }

    .btn-publier-offre {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: auto;
      min-width: max-content;
      height: 30px;
      background-color: #198754;
      border-color: #198754;
      color: #ffffff;
      font-size: 0.78rem;
      font-weight: 400;
      line-height: 1;
      padding: 0 0.6rem;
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

    /* Modale "réserver" compacte (cadre resserré + bouton sur 2 lignes) */
    .modal-new-reserver .modal-dialog {
      max-width: 310px;
      width: calc(100vw - 1.5rem);
      margin: 0.75rem auto;
    }

    .modal-new-reserver .modal-content {
      border-radius: 0.85rem;
      box-shadow: 0 14px 34px rgba(15, 23, 42, 0.22);
      background-color: #ffffff;
      color: #111827;
      border: 1px solid #e5e7eb;
    }

    .modal-new-reserver .modal-header {
      position: relative;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 0.65rem 2.1rem 0.3rem;
      border-bottom: none;
    }

    .modal-new-reserver .modal-date {
      font-size: 0.75rem;
      color: #6b7280;
      font-weight: 500;
      font-variant-numeric: tabular-nums;
      text-align: center;
      white-space: nowrap;
    }

    .modal-new-reserver .btn-close {
      position: absolute;
      right: 0.65rem;
      top: 50%;
      transform: translateY(-50%);
      margin: 0;
      font-size: 0.65rem;
      padding: 0.25rem;
    }

    .modal-new-reserver .modal-body {
      padding: 0.2rem 0.9rem 0.9rem;
      text-align: center;
      line-height: 1.35;
    }

    .modal-new-reserver .modal-hotel-line {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.3rem;
      flex-wrap: wrap;
    }

    .modal-new-reserver .modal-hotel {
      font-size: 0.96rem;
      font-weight: 600;
      color: #111827;
      text-transform: uppercase;
      letter-spacing: 0.03em;
    }

    .modal-new-reserver .modal-addr {
      font-size: 0.8rem;
      color: #6b7280;
      margin-top: 0.2rem;
    }

    .modal-new-reserver .modal-actions {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 0.55rem;
      margin: 0.7rem 0 0.65rem;
    }

.modal-new-reserver .btn-reserver-direct {
  background-color: #198754;
  border-color: #198754;
  color: #ffffff;
  border-radius: 0.55rem;
  padding: 0.55rem 0.85rem;
  font-size: 0.96rem; /* Agrandi */
  font-weight: 400; /* Sans gras */
  line-height: 1.3;
  width: 100%;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
}

.modal-new-reserver .btn-reserver-direct span {
  display: block;
  font-weight: 400;
}

    .modal-new-reserver .btn-reserver-direct:hover,
    .modal-new-reserver .btn-reserver-direct:focus {
      background-color: #157347;
      border-color: #146c43;
      color: #ffffff;
    }

    .modal-new-reserver .modal-contact-icons {
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 0.55rem;
    }

    .modal-new-reserver .modal-icon-btn {
      width: 36px;
      height: 36px;
      border-radius: 0.5rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: #f8fafc;
      color: #6b7280;
      font-size: 0.92rem;
      text-decoration: none;
      border: 1px solid #e5e7eb;
      transition: background-color 0.15s ease, color 0.15s ease;
    }

    .modal-new-reserver .modal-icon-btn:hover {
      background: #e9ecef;
      color: #111827;
    }

    .modal-new-reserver .modal-icon-btn.is-off {
      opacity: 0.35;
      pointer-events: none;
    }

    .modal-new-reserver .modal-code {
      font-size: 0.76rem;
      color: #6b7280;
      background: #f8fafc;
      border: 1px dashed #d1d5db;
      border-radius: 0.45rem;
      padding: 0.24rem 0.6rem;
      display: inline-block;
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
      .hotel-row-card {
        padding: 0.55rem 0.65rem;
        gap: 0.4rem;
      }
      .row-icon-btn {
        width: 27px;
        height: 27px;
        font-size: 0.8rem;
      }
      .btn-publier-offre {
        height: 27px;
        padding: 0 0.45rem;
        font-size: 0.72rem;
      }
      .lavache-ad-row img {
        max-height: 95px;
      }
    }
  </style>
</head>
<body>
  <div class="lavache-top-line" aria-hidden="true"></div>

  <nav class="navbar lavache-navbar sticky-top" id="lavacheMainNavbar">
    <div class="container-fluid">
      <a class="navbar-brand" href="index.php" title="Accueil">
        <img src="vache.png" alt="LaVache">
      </a>

      <div class="nav-live-info" id="navLiveInfo">
        <span class="nav-live-sub">Plus+ d'Hôtels &amp; Rooms</span>
        <span class="nav-live-date" id="navDateLine">Samedi 5 décembre | 23:06:00</span>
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

        <a href="index.php" class="nav-calendar-link"
           title="Autres Dates et Hôtels" aria-label="Autres Dates et Hôtels">
          <i class="bi bi-calendar-date-fill"></i>
        </a>
      </div>
    </div>
  </nav>

  <div class="lavache-bottom-line" aria-hidden="true"></div>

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
      <?php foreach ($hotels as $index => $h): ?>
        <?php
          $hid     = (int) $h['id'];
          $nom     = cleanHotelText((string) ($h['nom'] ?? ''));
          $etoiles = max(0, min(5, (int) ($h['etoiles'] ?? 0)));
          $adrClean = cleanHotelText((string) ($h['adresse'] ?? ''));
          $cpClean  = cleanHotelText((string) ($h['code_postal'] ?? ''));
          $villeClean = cleanHotelText((string) ($h['ville'] ?? ''));
          $addr    = cleanHotelText(
              $adrClean .
              (($cpClean !== '' || $villeClean !== '') ? ', ' : '') .
              trim($cpClean . ' ' . $villeClean)
          );

          $tel      = preg_replace('/[^0-9+]/', '', (string) ($h['telephone'] ?? ''));
          $email    = trim((string) ($h['email'] ?? ''));
          $directUrl = trim((string) ($h['url'] ?? ''));
          $scheme   = strtolower((string) parse_url($directUrl, PHP_URL_SCHEME));
          $safeDirectUrl = ($directUrl !== '' && filter_var($directUrl, FILTER_VALIDATE_URL) && in_array($scheme, ['http', 'https'], true))
              ? $directUrl
              : ($shareBase . '?hotel=' . urlencode((string) $hid));

          $codePromo = 'LAVACHE-' . strtoupper(substr(md5((string) ($hid !== 0 ? $hid : $index)), 0, 6));
          $shareText = "Hôtel LaVache : {$nom}";
          $waLink    = 'https://wa.me/?text=' . urlencode($shareText . ' ' . $safeDirectUrl);
          $telLink   = $tel !== '' ? 'tel:' . $tel : '';
          $mailLink  = $email !== '' ? 'mailto:' . $email . '?subject=' . rawurlencode("Demande de réservation - {$nom}") : '';

          $searchBlob = mb_strtolower(cleanHotelText($nom . ' ' . $addr), 'UTF-8');
        ?>
        <div class="hotel-row-card dash-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>">
          <div class="hotel-info">
            <div class="hotel-line-1">
              <span class="hotel-name"><?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?></span><?php if ($etoiles > 0): ?><span class="hotel-stars"><?= str_repeat('★', $etoiles) ?></span><?php endif; ?>
            </div>
            <div class="hotel-line-2"><?= htmlspecialchars($addr, ENT_QUOTES, 'UTF-8') ?></div>
          </div>

          <div class="hotel-row-actions">
            <button
              type="button"
              class="btn btn-publier-offre btn-open-reserver-modal"
              data-bs-toggle="modal"
              data-bs-target="#modalReserverHotel"
              data-hotel-nom="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-etoiles="<?= $etoiles ?>"
              data-hotel-adresse="<?= htmlspecialchars($addr, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-url="<?= htmlspecialchars($safeDirectUrl, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-code="<?= htmlspecialchars($codePromo, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-share="<?= htmlspecialchars($waLink, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-tel="<?= htmlspecialchars($telLink, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-mail="<?= htmlspecialchars($mailLink, ENT_QUOTES, 'UTF-8') ?>"
            >réserver</button>

            <button
              type="button"
              class="row-icon-btn row-eye-btn btn-open-reserver-modal"
              title="Aperçu et réservation"
              data-bs-toggle="modal"
              data-bs-target="#modalReserverHotel"
              data-hotel-nom="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-etoiles="<?= $etoiles ?>"
              data-hotel-adresse="<?= htmlspecialchars($addr, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-url="<?= htmlspecialchars($safeDirectUrl, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-code="<?= htmlspecialchars($codePromo, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-share="<?= htmlspecialchars($waLink, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-tel="<?= htmlspecialchars($telLink, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-mail="<?= htmlspecialchars($mailLink, ENT_QUOTES, 'UTF-8') ?>"
            >
              <i class="bi bi-eye"></i>
            </button>

            <a href="<?= htmlspecialchars($waLink, ENT_QUOTES, 'UTF-8') ?>"
               target="_blank" rel="noopener"
               class="row-icon-btn" title="Partager">
              <i class="bi bi-share"></i>
            </a>

            <a href="<?= $telLink !== '' ? htmlspecialchars($telLink, ENT_QUOTES, 'UTF-8') : '#' ?>"
               class="row-icon-btn <?= $telLink === '' ? 'is-off' : '' ?>"
               title="Appeler">
              <i class="bi bi-telephone"></i>
            </a>

            <a href="<?= $mailLink !== '' ? htmlspecialchars($mailLink, ENT_QUOTES, 'UTF-8') : '#' ?>"
               class="row-icon-btn <?= $mailLink === '' ? 'is-off' : '' ?>"
               title="Envoyer un e-mail">
              <i class="bi bi-envelope"></i>
            </a>
          </div>
        </div>
      <?php endforeach; ?>
      <div id="noSearchResults" class="bg-white rounded-3 p-4 text-center text-muted shadow-sm d-none">
        Aucun hôtel ne correspond à votre recherche.
      </div>
    <?php endif; ?>
  </div>

  <!-- Nouvelle modale "réserver" sur plus-hotels-rooms.php -->
  <div class="modal fade modal-new-reserver" id="modalReserverHotel" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <span class="modal-date" id="rModalDate">— | 00:00:00</span>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <div class="modal-hotel-line">
            <span class="modal-hotel" id="rHotelNom"></span>
            <span class="hotel-stars" id="rHotelEtoiles"></span>
          </div>
          <div class="modal-addr" id="rHotelAdresse"></div>

          <div class="modal-actions">
            <a id="rDirectLink" href="#" target="_blank" rel="noopener" class="btn btn-reserver-direct">
              <span>Réserver en direct</span>
              <span>sur le site de l'hôtel</span>
            </a>

            <div class="modal-contact-icons">
              <a id="rShareLink" href="#" target="_blank" rel="noopener" class="modal-icon-btn" title="Partager">
                <i class="bi bi-share"></i>
              </a>
              <a id="rCallLink" href="#" class="modal-icon-btn" title="Appeler">
                <i class="bi bi-telephone"></i>
              </a>
              <a id="rMailLink" href="#" class="modal-icon-btn" title="Envoyer un e-mail">
                <i class="bi bi-envelope"></i>
              </a>
            </div>
          </div>

          <div class="modal-code">Code promo : <strong id="rHotelCode"></strong></div>
        </div>
      </div>
    </div>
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
              <label for="prix" class="form-label fw-semibold">Tarif (€) *</label>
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
    function getFormattedFrenchDateTime() {
      const now = new Date();
      const dateStr = now.toLocaleDateString('fr-FR', {
        weekday: 'long',
        day: 'numeric',
        month: 'long'
      });
      const timeStr = now.toLocaleTimeString('fr-FR', { hour12: false });
      return dateStr.charAt(0).toUpperCase() + dateStr.slice(1) + ' | ' + timeStr;
    }

    function syncLavacheNavHeight() {
      const nav = document.getElementById('lavacheMainNavbar');
      if (nav) {
        document.documentElement.style.setProperty('--nav-height', nav.offsetHeight + 'px');
      }
    }

    function updateLavacheClock() {
      const formatted = getFormattedFrenchDateTime();
      const el = document.getElementById('navDateLine');
      if (el) {
        el.textContent = formatted;
      }
      const modalDateEl = document.getElementById('rModalDate');
      if (modalDateEl) {
        modalDateEl.textContent = formatted;
      }
    }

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
      setTimeout(enablePartialSearchOverlay, 2000);
    });

    function configureModalLink(el, href) {
      if (!el) return;
      if (href && href !== '#') {
        el.href = href;
        el.classList.remove('is-off');
        el.removeAttribute('aria-disabled');
      } else {
        el.href = '#';
        el.classList.add('is-off');
        el.setAttribute('aria-disabled', 'true');
      }
    }

    document.querySelectorAll('.btn-open-reserver-modal').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const nbEtoiles = parseInt(btn.getAttribute('data-hotel-etoiles') || '0', 10);
        const adresse = btn.getAttribute('data-hotel-adresse') || '';
        document.getElementById('rModalDate').textContent = getFormattedFrenchDateTime();
        document.getElementById('rHotelNom').textContent = btn.getAttribute('data-hotel-nom') || '';
        document.getElementById('rHotelEtoiles').textContent = nbEtoiles > 0 ? '★'.repeat(nbEtoiles) : '';
        document.getElementById('rHotelAdresse').textContent = adresse !== '' ? adresse : 'Adresse non renseignée';
        document.getElementById('rHotelCode').textContent = btn.getAttribute('data-hotel-code') || '';

        const directUrl = btn.getAttribute('data-hotel-url') || '#';
        const directEl = document.getElementById('rDirectLink');
        if (directEl) {
          directEl.href = directUrl;
        }

        configureModalLink(document.getElementById('rShareLink'), btn.getAttribute('data-hotel-share'));
        configureModalLink(document.getElementById('rCallLink'), btn.getAttribute('data-hotel-tel'));
        configureModalLink(document.getElementById('rMailLink'), btn.getAttribute('data-hotel-mail'));
      });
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
        .replace(/\bdouble\b|300(?:\s*,\s*00)?\s*€?/gi, ' ')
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