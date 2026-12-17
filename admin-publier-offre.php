<?php
// =============================================
// admin-publier-offre.php - Publier une offre
// Popup identique à hotels.php (réduit aux 2/3 & centré)
// =============================================

require_once 'auth.php';
require_once __DIR__ . '/offres-lib.php';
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

// Message affiché après une publication (Post/Redirect/Get)
if (!empty($_SESSION['flash_publier'])) {
    $flashMessage = (string) ($_SESSION['flash_publier']['msg'] ?? '');
    $flashType    = (string) ($_SESSION['flash_publier']['type'] ?? 'success');
    unset($_SESSION['flash_publier']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['publier_offre', 'modifier_offre'], true)) {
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
        $urlOffreRaw = trim((string) ($_POST['url_offre'] ?? ''));
        $dateOffrePost = lavacheDateOffreValide((string) ($_POST['date_offre'] ?? ''));

        $urlOffreValide = null;
        $urlOffreInvalide = false;
        if ($urlOffreRaw !== '') {
            if (filter_var($urlOffreRaw, FILTER_VALIDATE_URL)) {
                $scheme = strtolower((string) parse_url($urlOffreRaw, PHP_URL_SCHEME));
                if (in_array($scheme, ['http', 'https'], true)) {
                    $urlOffreValide = $urlOffreRaw;
                } else {
                    $urlOffreInvalide = true;
                }
            } else {
                $urlOffreInvalide = true;
            }
        }

        $stmtHotel = $pdo->prepare("SELECT id, nom FROM hotels WHERE id = :id LIMIT 1");
        $stmtHotel->execute([':id' => $hotelId]);
        $hotelCible = $stmtHotel->fetch();

        if (!$hotelCible) {
            $flashMessage = "Hôtel introuvable.";
            $flashType = 'danger';
        } elseif (!in_array($typeChambre, $typesChambreAutorises, true) || $prix < LAVACHE_PRIX_MIN) {
            $flashMessage = "Veuillez sélectionner un type de chambre valide et saisir un tarif d'au moins 120 €.";
            $flashType = 'warning';
        } elseif ($urlOffreInvalide) {
            $flashMessage = "Le lien vers l'offre doit être une URL valide commençant par http:// ou https://.";
            $flashType = 'warning';
        } elseif (($_POST['action'] ?? '') === 'modifier_offre') {
            $res = lavacheModifierOffre(
                $pdo, (int) ($_POST['offre_id'] ?? 0), $typeChambre, $prix, $urlOffreValide, $statut,
                !empty($isAdmin), (int) ($_SESSION['user_id'] ?? 0)
            );
            if ($res['ok']) {
                $flashMessage = "Offre <strong>" . htmlspecialchars($typeChambre, ENT_QUOTES, 'UTF-8') . "</strong> ("
                    . number_format($prix, 2, ',', ' ') . " €) mise à jour pour <strong>"
                    . htmlspecialchars((string) $hotelCible['nom'], ENT_QUOTES, 'UTF-8') . "</strong>."
                    . " Code de suivi : <strong>" . htmlspecialchars((string) $res['code'], ENT_QUOTES, 'UTF-8') . "</strong>";
            } else {
                $flashMessage = htmlspecialchars($res['message'], ENT_QUOTES, 'UTF-8');
                $flashType = 'danger';
            }
        } else {
            $res = lavachePublierOffre(
                $pdo, $hotelId, $typeChambre, $prix, $urlOffreValide, $statut,
                !empty($isAdmin), (int) ($_SESSION['user_id'] ?? 0),
                $dateOffrePost
            );
            if ($res['ok']) {
                $flashMessage = "Offre <strong>" . htmlspecialchars($typeChambre, ENT_QUOTES, 'UTF-8') . "</strong> ("
                    . number_format($prix, 2, ',', ' ') . " €) publiée pour <strong>"
                    . htmlspecialchars((string) $hotelCible['nom'], ENT_QUOTES, 'UTF-8') . "</strong>."
                    . " Code de suivi : <strong>" . htmlspecialchars((string) $res['code'], ENT_QUOTES, 'UTF-8') . "</strong>";
            } else {
                $flashMessage = htmlspecialchars($res['message'], ENT_QUOTES, 'UTF-8');
                $flashType = 'danger';
            }
        }
    }
}

// Après un envoi : on revient sur la page SANS l'ancien ?hotel_id=…
// (sinon la modale de cet hôtel se rouvrait toute seule, et F5 republiait l'offre)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($flashMessage !== null) {
        $_SESSION['flash_publier'] = ['msg' => $flashMessage, 'type' => $flashType];
    }
    $qMem = mb_substr(trim((string) ($_POST['q'] ?? '')), 0, 100, 'UTF-8');
    $fMem = in_array(($_POST['f'] ?? ''), ['with-active', 'without-active'], true) ? $_POST['f'] : '';
    $suite = [];
    if ($qMem !== '') { $suite['q'] = $qMem; }
    if ($fMem !== '') { $suite['f'] = $fMem; }
    header('Location: admin-publier-offre.php' . ($suite ? '?' . http_build_query($suite) : ''));
    exit;
}

$etoilesSelect = !empty($hotelColumns['etoiles']) ? "etoiles" : "0 AS etoiles";
$hotels = $pdo->query("
    SELECT id, nom, adresse, code_postal, ville, {$etoilesSelect}
    FROM hotels
    ORDER BY nom ASC
")->fetchAll();

// Chargement des offres existantes par hôtel (pour badge + aperçu dans la modale)
$offresParHotel = [];
try {
    $urlSelect = !empty($offreColumns['url_offre']) ? "url_offre" : "NULL AS url_offre";
    $orderBy   = !empty($offreColumns['created_at']) ? "created_at DESC, id DESC" : "id DESC";
    $offresStmt = $pdo->query("
        SELECT id, hotel_id, type_chambre, prix, statut, date_offre, {$urlSelect}
        FROM offres
        ORDER BY {$orderBy}
    ");
    foreach ($offresStmt->fetchAll() as $off) {
        $hId = (int) $off['hotel_id'];
        $offresParHotel[$hId][] = [
            'id'           => (int) $off['id'],
            'type_chambre' => (string) $off['type_chambre'],
            'prix'         => (float) $off['prix'],
            'statut'       => (string) $off['statut'],
            'date_offre'   => (string) ($off['date_offre'] ?? ''),
            'url_offre'    => $off['url_offre'] !== null ? (string) $off['url_offre'] : '',
        ];
    }
} catch (Throwable $e) {
    $offresParHotel = [];
}

$preselectedHotelId = isset($_GET['hotel_id']) ? (int) $_GET['hotel_id'] : 0;
$rechercheMem = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100, 'UTF-8');
$filtreMem    = in_array(($_GET['f'] ?? ''), ['with-active', 'without-active'], true) ? $_GET['f'] : 'all';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Publier une Offre – LaVache</title>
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
      gap: 0.4rem;
      flex-shrink: 0;
      z-index: 10;
    }

    .case-search {
      display: inline-flex;
      flex-wrap: nowrap;
      align-items: center;
      gap: 0.3rem;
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
      right: 54px;
      transform: translateY(-50%);
      width: 205px;
      max-width: calc(100% - 114px);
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

    .search-play:hover {
      background: #157347;
    }

    .toolbar-menu-wrap {
      position: relative;
      flex-shrink: 0;
      z-index: 25;
    }

    .toolbar-toggler {
      width: 34px;
      height: 34px;
      padding: 0;
      border: 1px solid #e2e8f0;
      border-radius: 0.65rem;
      background: #f8fafc;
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
      background: #eff6ff;
      color: #1d4ed8;
      border-color: #bfdbfe;
    }

    .toolbar-menu-panel {
      display: none;
      position: absolute;
      top: calc(100% + 0.35rem);
      right: 0;
      width: max-content;
      min-width: 145px;
      max-width: 230px;
      background: rgba(255, 255, 255, 0.94);
      backdrop-filter: blur(6px);
      -webkit-backdrop-filter: blur(6px);
      color: #2c2c2c;
      border: 1px solid rgba(44, 44, 44, 0.2);
      border-radius: 0.75rem;
      box-shadow: 0 6px 18px rgba(0, 0, 0, 0.1);
      padding: 0.3rem 0.25rem;
      z-index: 1040;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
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
      padding: 0.34rem 0.55rem;
      font-size: 0.88rem;
      font-weight: 400;
      line-height: 1.25;
      text-align: left;
      cursor: pointer;
      white-space: nowrap;
    }

    .toolbar-menu-item:hover,
    .toolbar-menu-item:focus,
    .toolbar-menu-link:hover,
    .toolbar-menu-link:focus {
      background: #eff6ff;
      border-radius: 0.5rem;
      color: #111827;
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
      color: #374151;
      text-decoration: none;
      font-size: 0.83rem;
      font-weight: 400;
      line-height: 1.2;
      white-space: nowrap;
    }

    .toolbar-submenu-link:hover,
    .toolbar-submenu-link:focus {
      background: #eff6ff;
      border-radius: 0.4rem;
      color: #111827;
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

    .page-wrap {
      max-width: var(--row-max);
      margin: 0 auto;
      padding: 0.65rem 0.85rem 2.5rem;
    }

    /* Barre de filtres par statut d'offres */
    .filter-bar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.4rem;
      margin-bottom: 0.6rem;
    }
    .filter-pills {
      display: inline-flex;
      flex-wrap: wrap;
      gap: 0.35rem;
    }
    .filter-pill {
      border: 1px solid #cbd5e1;
      background: #ffffff;
      color: #374151;
      border-radius: 999px;
      padding: 0.22rem 0.65rem;
      font-size: 0.76rem;
      cursor: pointer;
      transition: all 0.15s ease;
    }
    .filter-pill:hover {
      background: #f8fafc;
      border-color: #94a3b8;
    }
    .filter-pill.active {
      background: #198754;
      border-color: #198754;
      color: #ffffff;
    }
    .filter-count {
      font-size: 0.76rem;
      color: #6b7280;
    }

    /* Carte hôtel compacte SANS logo */
    .hotel-row-card {
      background-color: #ffffff;
      border: 1px solid #e5e7eb;
      border-radius: 0.65rem;
      padding: 0.65rem 0.8rem;
      margin-bottom: 0.55rem;
      box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.6rem;
    }
    .hotel-row-card.is-hidden {
      display: none !important;
    }

    /* Encadré publicitaire (alternance 5 hôtels -> 1 pub) */
    .ad-row {
      background: #fff;
      border-radius: 0.85rem;
      padding: 0.6rem;
      margin-bottom: 0.6rem;
      box-shadow: 0 2px 10px rgba(0,0,0,0.05);
      border: 1px dashed #0d6efd;
      text-align: center;
    }
    .ad-container {
      position: relative;
      width: 100%;
      border-radius: 0.65rem;
      overflow: hidden;
      background: #f8f9fa;
    }
    .ad-image {
      width: 100%;
      height: auto;
      max-height: 180px;
      object-fit: cover;
      display: block;
      border-radius: 0.55rem;
    }
    .ad-badge {
      position: absolute;
      top: 6px;
      right: 6px;
      background: rgba(0, 0, 0, 0.65);
      color: #fff;
      font-size: 0.65rem;
      padding: 2px 6px;
      border-radius: 4px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .hotel-info {
      min-width: 0;
      flex: 1 1 auto;
      overflow: hidden;
    }
    .hotel-line-1 {
      display: flex;
      align-items: center;
      gap: 0.35rem;
      font-size: 0.96rem;
      font-weight: 600;
      color: #111827;
      line-height: 1.25;
      min-width: 0;
    }
    .hotel-name {
      text-transform: lowercase;
      font-variant: small-caps;
      font-variant-caps: small-caps;
      letter-spacing: 0.03em;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .hotel-stars {
      color: #f59f00;
      font-size: 0.82rem;
      flex-shrink: 0;
    }
    .hotel-offers-badge {
      font-size: 0.68rem;
      font-weight: 500;
      padding: 0.12rem 0.42rem;
      border-radius: 999px;
      flex-shrink: 0;
      white-space: nowrap;
    }
    .hotel-offers-badge.has-active {
      background-color: #d1fae5;
      color: #065f46;
      border: 1px solid #a7f3d0;
    }
    .hotel-offers-badge.no-active {
      background-color: #f3f4f6;
      color: #6b7280;
      border: 1px solid #e5e7eb;
    }
    .hotel-line-2 {
      font-size: 0.8rem;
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
      padding: 0.38rem 0.65rem;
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

    /* Modale réduite aux 2/3 (~330px vs 500px standard) et centrée */
    #modalPublierOffre .modal-dialog {
      max-width: 380px;
      width: calc(100% - 1.5rem);
      margin: 0.75rem auto;
    }
    #modalPublierOffre .modal-content {
      border-radius: 0.85rem;
      box-shadow: 0 10px 28px rgba(0, 0, 0, 0.22);
    }
    #modalPublierOffre .modal-header {
      position: relative;
      justify-content: center;
      text-align: center;
      padding: 0.65rem 2.2rem 0.45rem;
    }
    #modalPublierOffre .modal-header .btn-close {
      position: absolute;
      top: 0.7rem;
      right: 0.7rem;
      margin: 0;
    }
    #modalPublierOffre .modal-title {
      font-size: 0.98rem;
      line-height: 1.2;
    }
    #modalPublierOffre .modal-hotel-address {
      font-size: 0.76rem;
      color: #4b5563;
      margin-top: 0.15rem;
      line-height: 1.25;
    }
    #modalPublierOffre .modal-body {
      padding: 0.55rem 0.85rem 0.7rem;
      font-size: 0.85rem;
    }
    #modalPublierOffre .form-label {
      font-size: 0.78rem;
      margin-bottom: 0.25rem;
    }
    /* Champs : texte gris foncé, Verdana 12 px, contour comme l'ancien code promo */
    #modalPublierOffre .form-select,
    #modalPublierOffre .form-control {
      font-family: Verdana, Geneva, sans-serif;
      font-size: 12px;
      font-weight: 400;
      color: #495057;
      background-color: #f8f9fa;
      border: 1px dashed #ced4da;
      border-radius: 0.45rem;
      box-shadow: none;
      padding: 0.32rem 0.5rem;
    }
    #modalPublierOffre .form-select:focus,
    #modalPublierOffre .form-control:focus {
      border-color: #6c757d;
      box-shadow: none;
    }
    #modalPublierOffre .form-control::placeholder {
      font-family: Verdana, Geneva, sans-serif;
      font-size: 12px;
      font-weight: 400;
      color: #495057;
      opacity: 1;
    }
    #modalPublierOffre .form-select option {
      font-family: Verdana, Geneva, sans-serif;
      font-size: 12px;
      font-weight: 400;
      color: #212529;
    }
    #modalPublierOffre .modal-footer {
      padding: 0.45rem 0.85rem 0.65rem;
      gap: 0.4rem;
    }
    #modalPublierOffre .modal-footer .btn {
      font-size: 0.8rem;
      padding: 0.32rem 0.65rem;
    }

    /* Aperçu des offres existantes dans la modale */
    .existing-offer-item.is-editable { cursor: pointer; }
    .existing-offer-item.is-editable:hover { background: #f1f3f5; }
    .existing-offer-item.is-selected { background: #e9f7ef; outline: 1px solid #198754; }
    .existing-offers-box {
      margin-top: 0.65rem;
      padding-top: 0.55rem;
      border-top: 1px dashed #cbd5e1;
    }
    .existing-offers-title {
      font-size: 0.74rem;
      font-weight: 600;
      color: #374151;
      margin-bottom: 0.3rem;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .existing-offers-list {
      max-height: 110px;
      overflow-y: auto;
      display: flex;
      flex-direction: column;
      gap: 0.25rem;
    }
    .existing-offer-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.4rem;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 0.4rem;
      padding: 0.22rem 0.45rem;
      font-size: 0.74rem;
    }
    .existing-offer-status {
      font-size: 0.66rem;
      padding: 0.08rem 0.35rem;
      border-radius: 999px;
    }
    .existing-offer-status.active {
      background: #d1fae5;
      color: #065f46;
    }
    .existing-offer-status.inactive {
      background: #fee2e2;
      color: #991b1b;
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
      .filter-search {
        width: 82px;
        font-size: 0.74rem;
      }
      .case-search.is-partial-overlay {
        right: 44px;
        width: 156px;
        max-width: calc(100% - 94px);
      }
      .toolbar-toggler {
        width: 30px;
        height: 30px;
      }
      .page-wrap {
        padding: 0.45rem 0.55rem 2rem;
      }
    }
  </style>
  <?php include __DIR__ . '/pwa-head.php'; ?>
</head>
<body>
  <nav class="navbar lavache-navbar sticky-top" id="lavacheMainNavbar">
    <div class="container-fluid">
      <a class="navbar-brand" href="index.php" title="Accueil">
        <img src="vache.png" alt="LaVache">
      </a>

      <div class="nav-live-info" id="navLiveInfo">
        <span class="nav-live-sub">Publier une Offre</span>
        <span class="nav-live-date" id="navDateLine">Vendredi 4 décembre | 00:42:00</span>
      </div>

      <div class="lavache-nav-right">
        <div class="case-search" id="lavacheCaseSearch">
          <span class="search-loupe"><i class="bi bi-search"></i></span>
          <input type="search" id="searchInput" class="filter-search"
                 placeholder="Hôtel, ville, CP…" autocomplete="off"
                 value="<?= htmlspecialchars($rechercheMem, ENT_QUOTES, 'UTF-8') ?>">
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
              <a href="admin-valider-vente.php" class="toolbar-submenu-link" role="menuitem">Valider une vente</a>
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
  </nav>

  <div class="page-wrap" id="lavacheMainContent">
    <?php if ($flashMessage !== null): ?>
      <div class="alert alert-<?= htmlspecialchars($flashType, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show py-2 small" role="alert">
        <?= $flashMessage ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
      </div>
    <?php endif; ?>

    <?php if (!empty($hotels)): ?>
      <div class="filter-bar">
        <div class="filter-pills" role="group" aria-label="Filtrer par statut d'offre">
          <button type="button" class="filter-pill active" data-offer-filter="all">Tous</button>
          <button type="button" class="filter-pill" data-offer-filter="with-active">Avec offre active</button>
          <button type="button" class="filter-pill" data-offer-filter="without-active">Sans offre active</button>
        </div>
        <span class="filter-count" id="visibleHotelsCount"></span>
      </div>
    <?php endif; ?>

    <div id="hotelsOfferList">
      <?php if (empty($hotels)): ?>
        <div class="alert alert-info">Aucun hôtel disponible pour le moment.</div>
      <?php else: ?>
        <?php foreach ($hotels as $h): ?>
          <?php
            $hid          = (int) $h['id'];
            $nom          = (string) $h['nom'];
            $etoiles      = max(0, min(5, (int) ($h['etoiles'] ?? 0)));
            $hotelOffres  = $offresParHotel[$hid] ?? [];
            $activeCount  = 0;
            foreach ($hotelOffres as $o) {
                if ($o['statut'] === 'active') {
                    $activeCount++;
                }
            }
            $addr = trim(
                ($h['adresse'] ?? '') .
                ((!empty($h['code_postal']) || !empty($h['ville'])) ? ', ' : '') .
                ($h['code_postal'] ?? '') . ' ' . ($h['ville'] ?? '')
            );
            $searchBlob = mb_strtolower(trim($nom . ' ' . ($h['adresse'] ?? '') . ' ' . ($h['code_postal'] ?? '') . ' ' . ($h['ville'] ?? '')), 'UTF-8');
            $offresJson = htmlspecialchars(json_encode($hotelOffres, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
          ?>
          <div
            class="hotel-row-card"
            data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>"
            data-ville="<?= htmlspecialchars(mb_strtolower(trim((string) ($h['ville'] ?? '')), 'UTF-8'), ENT_QUOTES, 'UTF-8') ?>"
            data-has-active="<?= $activeCount > 0 ? '1' : '0' ?>"
          >
            <div class="hotel-info">
              <div class="hotel-line-1">
                <span class="hotel-name"><?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?></span>
                <?php if ($etoiles > 0): ?>
                  <span class="hotel-stars"><?= str_repeat('★', $etoiles) ?></span>
                <?php endif; ?>
                <?php if ($activeCount > 0): ?>
                  <span class="hotel-offers-badge has-active" title="Offres actives pour cet hôtel">
                    <?= $activeCount ?> active<?= $activeCount > 1 ? 's' : '' ?>
                  </span>
                <?php else: ?>
                  <span class="hotel-offers-badge no-active">0 active</span>
                <?php endif; ?>
              </div>
              <div class="hotel-line-2"><?= htmlspecialchars($addr, ENT_QUOTES, 'UTF-8') ?></div>
            </div>

            <button
              type="button"
              class="btn btn-publier-offre btn-open-offre-modal"
              data-hotel-id="<?= $hid ?>"
              data-hotel-nom="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-etoiles="<?= $etoiles ?>"
              data-hotel-adresse="<?= htmlspecialchars($addr, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-offres="<?= $offresJson ?>"
            >publier une offre</button>
          </div>
        <?php endforeach; ?>
        <div id="noSearchResults" class="alert alert-light border text-center d-none">
          Aucun hôtel ne correspond à votre recherche.
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Modale de publication d'offre (réduite aux 2/3 et centrée) -->
  <div class="modal fade" id="modalPublierOffre" tabindex="-1" aria-labelledby="modalPublierOffreLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" action="admin-publier-offre.php" class="modal-content">
        <div class="modal-header align-items-start">
          <div>
            <h5 class="modal-title mb-0" id="modalPublierOffreLabel">
              <span id="offreHotelNom" class="text-danger" style="text-transform: lowercase; font-variant: small-caps;"></span>
              <span id="offreHotelEtoiles" class="ms-1" style="color: #f59f00; font-size: 0.88rem;"></span>
            </h5>
            <div id="offreHotelAdresse" class="modal-hotel-address"></div>
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" id="offreAction" value="publier_offre">
          <input type="hidden" name="offre_id" id="offreIdEdit" value="">
          <input type="hidden" name="q" id="memQ" value="">
          <input type="hidden" name="f" id="memF" value="">
          <input type="hidden" name="hotel_id" id="offreHotelId" value="">

          <div class="mb-2">
            <select name="type_chambre" id="type_chambre" class="form-select" aria-label="Type de chambre" required>
              <option value="">Choisir un type de chambre...</option>
              <?php foreach ($typesChambreAutorises as $typeOpt): ?>
                <option value="<?= htmlspecialchars($typeOpt, ENT_QUOTES, 'UTF-8') ?>">
                  <?= htmlspecialchars($typeOpt, ENT_QUOTES, 'UTF-8') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="row g-2">
            <div class="col-6">
              <input type="number" step="0.01" min="120" name="prix" id="prix" class="form-control" aria-label="Tarif en euros (minimum 120 €)" placeholder="Tarif (€) * min. 120" required>
            </div>
            <div class="col-6">
              <select name="statut" id="statut" class="form-select" aria-label="Statut">
                <option value="active" selected>Statut : Active</option>
                <option value="inactive">Statut : Inactive</option>
              </select>
            </div>
          </div>
          <div class="mb-2">
            <select name="date_offre" id="date_offre" class="form-select" aria-label="Date de l'offre">
              <option value="">Offre du jour (aujourd'hui)</option>
              <?php foreach (lavacheDatesSpeciales() as $dsp): ?>
                <option value="<?= htmlspecialchars($dsp['date'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($dsp['label'], ENT_QUOTES, 'UTF-8') ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mt-2">
            <input
              type="url"
              name="url_offre"
              id="url_offre"
              class="form-control"
              aria-label="Lien vers l'offre"
              placeholder="Coller ici le lien vers la page de votre offre"
            >
          </div>

          <!-- Aperçu des offres existantes -->
          <div class="existing-offers-box" id="existingOffersBox">
            <div class="existing-offers-title">
              <span>Offres déjà enregistrées <small class="text-muted fw-normal">(cliquer pour modifier)</small></span>
              <span class="text-muted fw-normal" id="existingOffersCount">0</span>
            </div>
            <div class="existing-offers-list" id="existingOffersList"></div>
          </div>
        </div>
        <div class="modal-footer justify-content-center">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
          <button type="submit" class="btn btn-success" id="offreSubmitBtn">Publier une offre</button>
        </div>
      </form>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="lavache-recherche.js"></script>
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

    function renderExistingOffers(offres) {
      const countEl = document.getElementById('existingOffersCount');
      const listEl = document.getElementById('existingOffersList');
      if (!countEl || !listEl) return;

      listEl.innerHTML = '';
      countEl.textContent = offres.length;

      if (!offres.length) {
        const empty = document.createElement('div');
        empty.className = 'text-muted fst-italic';
        empty.style.fontSize = '0.73rem';
        empty.textContent = 'Aucune offre publiée pour cet hôtel.';
        listEl.appendChild(empty);
        return;
      }

      offres.forEach(function (off) {
        const row = document.createElement('div');
        row.className = 'existing-offer-item';

        const left = document.createElement('div');
        left.className = 'text-truncate';
        const prixFmt = Number(off.prix || 0).toLocaleString('fr-FR', {
          minimumFractionDigits: 2,
          maximumFractionDigits: 2
        });
        left.textContent = `${off.type_chambre} — ${prixFmt} €`;

        const right = document.createElement('div');
        right.className = 'd-inline-flex align-items-center gap-1 flex-shrink-0';

        if (off.url_offre) {
          const link = document.createElement('a');
          link.href = off.url_offre;
          link.target = '_blank';
          link.rel = 'noopener noreferrer';
          link.className = 'text-primary';
          link.title = 'Ouvrir le lien de l’offre';
          link.innerHTML = '<i class="bi bi-box-arrow-up-right"></i>';
          right.appendChild(link);
        }

        const badge = document.createElement('span');
        const isActive = off.statut === 'active';
        badge.className = 'existing-offer-status ' + (isActive ? 'active' : 'inactive');
        badge.textContent = isActive ? 'Active' : 'Inactive';
        right.appendChild(badge);

        row.appendChild(left);
        row.appendChild(right);

        const modifiable = (off.statut === 'active' || off.statut === 'inactive')
          && (off.date_offre === '' || off.date_offre >= TODAY_ISO);
        if (modifiable) {
          row.classList.add('is-editable');
          row.title = 'Modifier cette offre';
          row.addEventListener('click', function (ev) {
            if (ev.target.closest('a')) return;
            chargerOffrePourModification(off, row);
          });
        }
        listEl.appendChild(row);
      });
    }

    const TODAY_ISO = <?= json_encode(lavacheAujourdhui()) ?>;

    function modeCreation() {
      document.getElementById('offreAction').value = 'publier_offre';
      document.getElementById('offreIdEdit').value = '';
      document.getElementById('offreSubmitBtn').textContent = 'Publier une offre';
      document.getElementById('date_offre').disabled = false;
      document.querySelectorAll('#existingOffersList .existing-offer-item').forEach(r => r.classList.remove('is-selected'));
    }

    function chargerOffrePourModification(off, row) {
      document.getElementById('offreAction').value = 'modifier_offre';
      document.getElementById('offreIdEdit').value = off.id;
      document.getElementById('type_chambre').value = off.type_chambre;
      document.getElementById('prix').value = Number(off.prix || 0).toFixed(2);
      document.getElementById('statut').value = off.statut === 'inactive' ? 'inactive' : 'active';
      document.getElementById('url_offre').value = off.url_offre || '';
      const sel = document.getElementById('date_offre');
      sel.value = (off.date_offre && off.date_offre !== TODAY_ISO) ? off.date_offre : '';
      sel.disabled = true; // la date d'une offre ne se change pas : on la retire et on en publie une autre
      document.getElementById('offreSubmitBtn').textContent = 'Mettre à jour';
      document.querySelectorAll('#existingOffersList .existing-offer-item').forEach(r => r.classList.remove('is-selected'));
      row.classList.add('is-selected');
    }

    function openOfferModalFromBtn(btn) {
      const nbEtoiles = parseInt(btn.getAttribute('data-hotel-etoiles') || '0', 10);
      const adresse = btn.getAttribute('data-hotel-adresse') || '';
      let offres = [];
      try {
        offres = JSON.parse(btn.getAttribute('data-hotel-offres') || '[]');
      } catch (e) {
        offres = [];
      }

      document.getElementById('offreHotelId').value = btn.getAttribute('data-hotel-id') || '';
      document.getElementById('offreHotelNom').textContent = btn.getAttribute('data-hotel-nom') || '';
      document.getElementById('offreHotelEtoiles').textContent = nbEtoiles > 0 ? '★'.repeat(nbEtoiles) : '';
      document.getElementById('offreHotelAdresse').textContent = adresse !== '' ? adresse : 'Adresse non renseignée';
      document.getElementById('type_chambre').selectedIndex = 0;
      document.getElementById('prix').value = '';
      document.getElementById('statut').value = 'active';
      document.getElementById('date_offre').value = '';
      document.getElementById('url_offre').value = '';
      modeCreation();

      renderExistingOffers(offres);

      if (bsModal) bsModal.show();
      setTimeout(() => document.getElementById('type_chambre')?.focus(), 200);
    }

    document.querySelectorAll('.btn-open-offre-modal').forEach(function (btn) {
      btn.addEventListener('click', function () {
        openOfferModalFromBtn(btn);
      });
    });

    // Alternance stricte : 5 hôtels visibles -> 1 pub -> 5 hôtels visibles -> 1 pub...
    function refreshAdsLayout() {
      const list = document.getElementById('hotelsOfferList');
      if (!list) return;

      list.querySelectorAll('.ad-row').forEach(ad => ad.remove());

      const visibleRows = Array.from(list.querySelectorAll('.hotel-row-card:not(.is-hidden)'));
      const emptyMsg = document.getElementById('noSearchResults');
      if (emptyMsg) {
        emptyMsg.classList.toggle('d-none', visibleRows.length > 0);
      }

      const countLabel = document.getElementById('visibleHotelsCount');
      if (countLabel) {
        countLabel.textContent = `${visibleRows.length} hôtel${visibleRows.length > 1 ? 's' : ''}`;
      }

      visibleRows.forEach((row, idx) => {
        const position = idx + 1;
        if (position % 5 === 0 && position < visibleRows.length) {
          const adDiv = document.createElement('div');
          adDiv.className = 'ad-row';
          adDiv.innerHTML = `
            <div class="ad-container">
              <span class="ad-badge">Publicité</span>
              <img src="pub.jpg" alt="Publicité" class="ad-image">
            </div>
          `;
          row.insertAdjacentElement('afterend', adDiv);
        }
      });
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

    let currentOfferFilter = 'all';

    function filterHotelsList() {
      const input = document.getElementById('searchInput');
      const query = normalize(input ? input.value : '');
      const terms = query ? query.split(' ') : [];
      const cards = document.querySelectorAll('#hotelsOfferList .hotel-row-card');

      const textTest = window.lavacheCreerFiltre
        ? window.lavacheCreerFiltre(Array.from(cards))(input ? input.value : '')
        : null;

      cards.forEach(function (card) {
        const hay = normalize(card.getAttribute('data-search') || '');
        const hasActive = card.getAttribute('data-has-active') === '1';

        const matchesText = textTest ? textTest(card) : terms.every(function (term) {
          return hay.includes(term);
        });

        let matchesStatus = true;
        if (currentOfferFilter === 'with-active') {
          matchesStatus = hasActive;
        } else if (currentOfferFilter === 'without-active') {
          matchesStatus = !hasActive;
        }

        card.classList.toggle('is-hidden', !(matchesText && matchesStatus));
      });

      refreshAdsLayout();
    }

    document.querySelectorAll('.filter-pill').forEach(function (pill) {
      pill.addEventListener('click', function () {
        document.querySelectorAll('.filter-pill').forEach(p => p.classList.remove('active'));
        pill.classList.add('active');
        currentOfferFilter = pill.getAttribute('data-offer-filter') || 'all';
        filterHotelsList();
      });
    });

    const searchInput = document.getElementById('searchInput');
    const searchPlay = document.getElementById('searchPlay');

    searchInput?.addEventListener('input', filterHotelsList);
    searchInput?.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        filterHotelsList();
      }
    });
    searchPlay?.addEventListener('click', function () {
      filterHotelsList();
      searchInput?.focus();
    });

    // Avant l'envoi : mémoriser la recherche et le filtre pour les retrouver après publication
    modalEl?.querySelector('form')?.addEventListener('submit', function () {
      document.getElementById('memQ').value = searchInput ? searchInput.value : '';
      document.getElementById('memF').value = currentOfferFilter;
    });

    window.addEventListener('DOMContentLoaded', function () {
      // Retour après publication : retrouver la recherche (ex. « Lyon ») et le filtre
      currentOfferFilter = <?= json_encode($filtreMem) ?>;
      document.querySelectorAll('.filter-pill').forEach(function (p) {
        p.classList.toggle('active', (p.getAttribute('data-offer-filter') || 'all') === currentOfferFilter);
      });
      filterHotelsList();
      refreshAdsLayout();
      <?php if ($preselectedHotelId > 0): ?>
      const targetBtn = document.querySelector('.btn-open-offre-modal[data-hotel-id="<?= $preselectedHotelId ?>"]');
      if (targetBtn) {
        openOfferModalFromBtn(targetBtn);
      }
      <?php endif; ?>
    });
  </script>
</body>
</html>