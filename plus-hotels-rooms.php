<?php
require_once __DIR__ . '/offres-lib.php';
require_once __DIR__ . '/pubs.php';
require_once __DIR__ . '/vedette.php';

// Chargement de config.php (compatible depuis lavache/hotels/hotels.php ou la racine)
$configPath = file_exists(__DIR__ . '/../../config.php')
    ? __DIR__ . '/../../config.php'
    : __DIR__ . '/config.php';
require_once $configPath;
$today = lavacheAujourdhui();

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

// Détection des colonnes de `hotels`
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
    // Normalise seulement les espaces : le nom de l'hôtel n'est plus modifié.
    return trim((string) preg_replace('/\s+/', ' ', $text));
}

// Récupération de la liste des hôtels
$search = trim((string) ($_GET['q'] ?? ''));
$params = [':today' => $today];
$where = '';
// Lien court /h-1234 (réécrit par .htaccess en ?hotel=1234) : cet hôtel seulement, modale ouverte
$hotelOuvrir = preg_match('/^\d+$/', (string) ($_GET['hotel'] ?? '')) ? (int) $_GET['hotel'] : 0;
if ($hotelOuvrir > 0) {
    $where = 'WHERE h.id = :hid';
    $params[':hid'] = $hotelOuvrir;
    $search = '';
} elseif ($search !== '') {
    $where = "WHERE (h.nom LIKE :q1 OR h.ville LIKE :q2 OR h.code_postal LIKE :q3 OR h.adresse LIKE :q4)";
    foreach ([':q1', ':q2', ':q3', ':q4'] as $k) {
        $params[$k] = '%' . $search . '%';
    }
}

// Ordre « mélangé » : les hôtels avec une offre du jour passent en premier, les autres
// sont triés au hasard. Le mélange reste identique pendant toute la visite (pas de
// changement au rechargement), mais diffère d'un visiteur à l'autre et d'un jour à l'autre.
$graineOrdre = (int) sprintf('%u', crc32((session_id() ?: ($_SERVER['REMOTE_ADDR'] ?? '')) . '|' . $today));

$chargerHotels = function (string $where, array $params) use ($pdo, $hotelColumns, $today, $graineOrdre): array {
    // Au plus 300 hôtels par page : les hôtels avec une offre du jour passent en premier.
    $stmtH = $pdo->prepare("
        SELECT " . implode(', ', array_map(static fn($f) => 'h.' . $f, ["id", "nom", "adresse", "code_postal", "ville"])) . ",
               " . (!empty($hotelColumns['etoiles']) ? "h.etoiles" : "0") . " AS etoiles,
               " . (!empty($hotelColumns['telephone']) ? "h.telephone" : "''") . " AS telephone,
               " . (!empty($hotelColumns['email']) ? "h.email" : "''") . " AS email,
               " . (!empty($hotelColumns['url']) ? "h.url" : "''") . " AS url,
               (SELECT o.id FROM offres o WHERE o.hotel_id = h.id AND o.statut = 'active' AND o.date_offre = :today ORDER BY o.id DESC LIMIT 1) AS offre_id,
               (SELECT o.code_suivi FROM offres o WHERE o.hotel_id = h.id AND o.statut = 'active' AND o.date_offre = :today2 ORDER BY o.id DESC LIMIT 1) AS code_suivi
        FROM hotels h
        {$where}
        ORDER BY (offre_id IS NULL) ASC, RAND({$graineOrdre})
        LIMIT 300
    ");
    $params[':today2'] = $today;
    $stmtH->execute($params);
    return $stmtH->fetchAll();
};

// Saisie = nom de ville : uniquement les hôtels de cette ville
$hotels = null;
if ($search !== '') {
    $viRecherche = lavacheDetecterVille($pdo, $search);
    if ($viRecherche !== null) {
        [$fragVille, $paramsVille] = lavacheFiltreVille($viRecherche, false);
        $paramsVille[':today'] = $today;
        try {
            $rowsVille = $chargerHotels('WHERE ' . $fragVille, $paramsVille);
            if (!empty($rowsVille)) {
                $hotels = $rowsVille;
            }
        } catch (Throwable $e) {
            $hotels = null;
        }
    }
}
if ($hotels === null) {
    $hotels = $chargerHotels($where, $params);
}

// Hôtels en vedette (vedette.php) : en première ligne, hors recherche
if ($search === '') {
    $idsVedette = lavacheVedettesIds();
    $dejaLa = array_map(static fn($r) => (int) $r['id'], $hotels);
    $manquants = [];
    foreach (array_reverse($idsVedette) as $idV) {
        if (!in_array($idV, $dejaLa, true)) {
            try {
                $rowV = $chargerHotels('WHERE h.id = :hid', [':today' => $today, ':hid' => $idV]);
                if (!empty($rowV)) { $manquants[] = $rowV[0]; }
            } catch (Throwable $e) { /* hôtel introuvable : ignoré */ }
        }
    }
    $hotels = lavacheMettreEnTete(array_merge(array_reverse($manquants), $hotels), 'id', $idsVedette);
}

$shareBase = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
           . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
           . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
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
      --brand-logo-size: 44px;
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
      width: var(--brand-logo-size);
      height: var(--brand-logo-size);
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

    .nav-live-date-row {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      margin-top: 0.12rem;
      max-width: 100%;
      min-width: 0;
    }

    .nav-live-date {
      font-size: 0.85rem;
      font-weight: 400;
      color: #6b7280;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    /* Petit calendrier rouge juste après la date/heure */
    .nav-mini-calendar-link {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #dc3545;
      font-size: 0.88rem;
      line-height: 1;
      text-decoration: none;
      flex-shrink: 0;
      transition: color 0.15s ease, transform 0.15s ease;
    }

    .nav-mini-calendar-link:hover,
    .nav-mini-calendar-link:focus {
      color: #b02a37;
      transform: scale(1.1);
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

    /* Recherche repliée : seules la loupe et la flèche restent visibles.
       Après la lecture du titre, le champ se déploie lentement jusqu'au logo et y reste. */
    .lavache-nav-right { min-width: 72px; min-height: 34px; }
    .case-search {
      position: absolute;
      top: 50%;
      right: 0;
      transform: translateY(-50%);
      gap: 0.3rem;
      height: auto;
      min-height: 30px;
      overflow: hidden;
      will-change: width;
      contain: layout paint;
      backface-visibility: hidden;
      transition: width 1.8s cubic-bezier(0.45, 0, 0.25, 1), box-shadow 0.6s ease, background-color 1.2s ease, border-color 1.2s ease;
    }
    .case-search .filter-search {
      flex: 0 0 auto;
      width: 0;
      min-width: 0;
      padding: 0;
      border-width: 0;
      opacity: 0;
      transition: opacity 1.2s ease 0.3s, padding 0.8s ease, background-color 1.2s ease;
    }
    .case-search.is-open { background: rgba(255, 255, 255, 0.35); border-color: rgba(203, 213, 225, 0.7); box-shadow: none; min-height: 44px; padding-top: 0.2rem; padding-bottom: 0.2rem; }
    .case-search.is-open .filter-search {
      min-height: 34px;
      height: 34px;
      font-size: 0.9rem;
      background: rgba(255, 255, 255, 0.45);
      flex: 1 1 auto;
      width: auto;
      padding: 0 0.45rem;
      border-width: 1px;
      opacity: 1;
    }
    .search-loupe { cursor: pointer; padding: 0 0.15rem; }
    .case-search.no-anim, .case-search.no-anim .filter-search { transition: none !important; }

    /* Lien court /h-ID : seule la modale s'affiche */
    body.mode-hotel .lavache-navbar,
    body.mode-hotel .page-wrap { display: none !important; }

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
      margin-bottom: 0.12rem;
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

    /* Modale "réserver" compacte (cadre resserré + texte d'information et Continuer) */
    .modal-new-reserver .modal-dialog {
      max-width: 305px;
      margin: 0.75rem auto;
    }
    .modal-new-reserver .modal-content {
      border-radius: 0.95rem;
      box-shadow: 0 10px 28px rgba(0,0,0,0.24);
      background-color: #ffffff;
      color: #111;
    }
    .modal-new-reserver .modal-header {
      position: relative;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 0.55rem 1.8rem 0.2rem;
    }
    .modal-new-reserver .modal-date {
      font-size: 0.72rem;
      color: #495057;
      font-weight: 600;
      font-variant-numeric: tabular-nums;
      text-align: center;
      white-space: nowrap;
    }
    .modal-new-reserver .btn-close {
      position: absolute;
      right: 0.55rem;
      top: 50%;
      transform: translateY(-50%);
      margin: 0;
      font-size: 0.62rem;
      padding: 0.3rem;
    }
    .modal-new-reserver .modal-body {
      padding: 0.25rem 0.85rem 0.75rem;
      text-align: center;
      line-height: 1.3;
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
      color: #000;
      text-transform: lowercase;
      font-variant: small-caps;
      letter-spacing: 0.03em;
    }
    .modal-new-reserver .modal-addr {
      font-size: 0.73rem;
      color: #495057;
      margin-top: 0.15rem;
    }
    .modal-new-reserver .modal-room-price {
      margin-top: 0.45rem;
      padding: 0.3rem 0.5rem;
      background: none;
      border: 1px solid #f1aeb5;
      border-radius: 0.45rem;
      font-family: Verdana, Geneva, sans-serif;
      font-size: 14px;
      font-weight: 400;
      color: #dc3545;
    }
    .modal-new-reserver .modal-price {
      font-family: Verdana, Geneva, sans-serif;
      font-size: 14px;
      font-weight: 400;
      color: #dc3545;
      margin-left: 0.25rem;
    }
    .modal-new-reserver .modal-actions {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 0.45rem;
      margin: 0.6rem 0 0.55rem;
    }
    .modal-new-reserver .modal-contact-icons {
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 0.55rem;
    }
    .modal-new-reserver .modal-logo {
      width: 30px;
      height: 30px;
      object-fit: contain;
      margin-right: 0.15rem;
    }
    .modal-new-reserver .modal-icon-btn {
      width: 34px;
      height: 34px;
      border-radius: 0.55rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: #f1f3f5;
      color: #212529;
      font-size: 0.92rem;
      text-decoration: none;
      border: 1px solid #dee2e6;
      transition: background 0.15s ease;
    }
    .modal-new-reserver .modal-icon-btn:hover {
      background: #e2e6ea;
      color: #000;
    }
    .modal-new-reserver .modal-icon-btn.is-off {
      opacity: 0.35;
      pointer-events: none;
    }
    .modal-new-reserver .modal-code {
      font-size: 0.73rem;
      color: #111;
      background: #f8f9fa;
      border: 0;
      border-radius: 0.45rem;
      padding: 0.2rem 0.5rem;
      display: inline-block;
    }
    .modal-new-reserver .modal-code strong { font-weight: 400; }
    .modal-new-reserver .modal-direct {
      font-size: 0.68rem;
      color: #6c757d;
      margin-top: 0.1rem;
      font-family: var(--bs-body-font-family, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif);
      white-space: nowrap;
    }

    .modal-new-reserver .room-line {
      display: flex;
      align-items: center;
      justify-content: center;
      flex-wrap: nowrap;
      white-space: nowrap;
      gap: 0.25rem 0.6rem;
    }
    .modal-new-reserver .room-line .modal-price { margin-left: 0; }

    /* Cadre rouge : « Réserver en direct ▶ » à la place du tarif */
    .modal-new-reserver #rDirectLink {
      display: inline-block;
      padding: 0 0.35rem;
      background: #f8f9fa;
      border: 1px dashed #ced4da;
      border-radius: 0.4rem;
      box-shadow: none;
      line-height: 1.2;
      text-decoration: none;
    }
    .modal-new-reserver #rDirectLink:hover,
    .modal-new-reserver #rDirectLink:focus { background: #f8f9fa; border-color: #146c43; }
    .modal-new-reserver #rDirectLink .btn-go {
      font-family: Verdana, Geneva, sans-serif;
      font-size: 14px;
      font-weight: 400;
      color: #146c43;
    }
    .modal-new-reserver #rDirectLink .btn-go i { font-size: 1em; vertical-align: -0.1em; }
    .modal-new-reserver .stars { font-size: 0.72rem; color: #ffc107; flex-shrink: 0; }

    @media (max-width: 576px) {
      :root {
        --brand-logo-size: 36px;
      }
      .navbar.lavache-navbar {
        min-height: 58px;
        padding: 0.45rem 0.65rem;
      }
      .lavache-navbar .container-fluid {
        gap: 0.4rem;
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
      .nav-mini-calendar-link {
        font-size: 0.78rem;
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
  <?php include __DIR__ . '/pwa-head.php'; ?>
</head>
<body class="<?= $hotelOuvrir > 0 ? 'mode-hotel' : '' ?>">
  <div class="lavache-top-line" aria-hidden="true"></div>

  <nav class="navbar lavache-navbar sticky-top" id="lavacheMainNavbar">
    <div class="container-fluid">
      <a class="navbar-brand" href="index.php" title="Accueil">
        <img src="vache.png" alt="LaVache">
      </a>

      <div class="nav-live-info" id="navLiveInfo">
        <span class="nav-live-sub">Plus+ d'Hôtels &amp; Rooms</span>
        <div class="nav-live-date-row">
          <span class="nav-live-date" id="navDateLine">Lundi 7 décembre | 11:20:00</span>
          <a href="index.php" class="nav-mini-calendar-link"
             title="Autres Dates et Hôtels" aria-label="Autres Dates et Hôtels">
            <i class="bi bi-calendar3"></i>
          </a>
        </div>
      </div>

      <div class="lavache-nav-right">
        <form method="get" action="plus-hotels-rooms.php" class="case-search" id="lavacheCaseSearch" role="search">
          <span class="search-loupe"><i class="bi bi-search"></i></span>
          <input type="search" name="q" id="searchInput" class="filter-search"
                 placeholder="Hôtel, ville, CP…" autocomplete="off"
                 value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">
          <button type="submit" class="search-play" id="searchPlay" title="Rechercher">
            <i class="bi bi-play-fill"></i>
          </button>
        </form>
      </div>
    </div>
  </nav>

  <div class="lavache-bottom-line" aria-hidden="true"></div>

  <div class="page-wrap" id="lavacheMainContent">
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
              : ($shareBase . '/h-' . $hid);

          $offreIdJour = (int) ($h['offre_id'] ?? 0);
          $codePromo   = (string) ($h['code_suivi'] ?? '');
          if ($offreIdJour > 0) {
              // Passe par le suivi de clic (commission) quand une offre du jour existe
              $safeDirectUrl = 'offres-voyageur.php?go=' . $offreIdJour;
          }
          // Lien partagé : l'offre du jour sur LaVache si elle existe, sinon la fiche de l'hôtel sur LaVache
          $lienLavache = $offreIdJour > 0
              ? (lavacheLienCourt($shareBase, $codePromo) ?: $shareBase . '/index.php?offre=' . $offreIdJour)
              : $shareBase . '/h-' . $hid;
          $shareText = "Hôtel LaVache : {$nom}";
          $waLink    = 'https://wa.me/?text=' . urlencode($shareText . ' ' . $safeDirectUrl);
          $telLink   = $tel !== '' ? 'tel:' . $tel : '';
          $mailLink  = $email !== '' ? 'mailto:' . $email . '?subject=' . rawurlencode("Demande de réservation - {$nom}") : '';

          $searchBlob = mb_strtolower(cleanHotelText($nom . ' ' . $addr), 'UTF-8');
        ?>
        <div class="hotel-row-card dash-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>"
             data-ville="<?= htmlspecialchars(mb_strtolower(trim((string) ($h['ville'] ?? '')), 'UTF-8'), ENT_QUOTES, 'UTF-8') ?>">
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
              data-hotel-id="<?= (int) $hid ?>"
              data-hotel-code="<?= htmlspecialchars($codePromo, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-share="<?= htmlspecialchars($waLink, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-sharelink="<?= htmlspecialchars($lienLavache, ENT_QUOTES, 'UTF-8') ?>"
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
              data-hotel-id="<?= (int) $hid ?>"
              data-hotel-code="<?= htmlspecialchars($codePromo, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-share="<?= htmlspecialchars($waLink, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-sharelink="<?= htmlspecialchars($lienLavache, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-tel="<?= htmlspecialchars($telLink, ENT_QUOTES, 'UTF-8') ?>"
              data-hotel-mail="<?= htmlspecialchars($mailLink, ENT_QUOTES, 'UTF-8') ?>"
            >
              <i class="bi bi-eye"></i>
            </button>

            <a href="<?= htmlspecialchars($waLink, ENT_QUOTES, 'UTF-8') ?>"
               target="_blank" rel="noopener"
               class="row-icon-btn js-share-row" title="Partager (image)">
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

            <a href="ask.php?h=<?= (int) $hid ?>"
               class="row-icon-btn" title="Demander une chambre pour une date">
              <i class="bi bi-calendar-check"></i>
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
        <div class="modal-header border-0">
          <span class="modal-date" id="rModalDate">— | 00:00:00</span>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <div class="modal-hotel-line">
            <span class="modal-hotel" id="rHotelNom"></span>
            <span class="stars" id="rHotelEtoiles"></span>
          </div>
          <div class="modal-addr" id="rHotelAdresse"></div>

          <div class="modal-room-price">
            <div class="room-line">
              <a id="rDirectLink" href="#" rel="noopener" class="btn btn-sm">
                <span class="btn-go">Réserver en direct <i class="bi bi-play-fill"></i></span>
              </a>
            </div>
          </div>

          <div class="modal-actions">
            <div class="modal-contact-icons">
              <img src="vache.png" alt="LaVache" class="modal-logo">
              <a id="rShareLink" href="#" target="_blank" rel="noopener" class="modal-icon-btn js-share-modal" title="Partager (image)">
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

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="lavache-recherche.js"></script>
  <script src="lavache-partage.js"></script>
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

    syncLavacheNavHeight();
    updateLavacheClock();
    setInterval(updateLavacheClock, 1000);
    window.addEventListener('resize', syncLavacheNavHeight);

    // Bouton « Réserver en direct » : ouverture fiable sur smartphone (application installée, bloqueurs de fenêtres).
    (function () {
      const lien = document.getElementById('rDirectLink');
      if (!lien) { return; }
      lien.removeAttribute('target');
      lien.addEventListener('click', function (e) {
        const url = lien.getAttribute('href') || '';
        if (url === '' || url === '#') { e.preventDefault(); return; }
        e.preventDefault();
        const cible = new URL(url, window.location.href).href;
        const w = window.open(cible, '_blank', 'noopener');
        if (!w) { window.location.assign(cible); }
      });
    })();

    document.querySelectorAll('.btn-open-reserver-modal').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const nbEtoiles = parseInt(btn.getAttribute('data-hotel-etoiles') || '0', 10);
        const adresse = btn.getAttribute('data-hotel-adresse') || '';
        const url = btn.getAttribute('data-hotel-url') || '#';
        const code = btn.getAttribute('data-hotel-code') || '';
        const share = btn.getAttribute('data-hotel-share') || '#';
        const tel = btn.getAttribute('data-hotel-tel') || '';
        const mail = btn.getAttribute('data-hotel-mail') || '';

        document.getElementById('rModalDate').textContent = getFormattedFrenchDateTime();
        document.getElementById('rHotelNom').textContent = btn.getAttribute('data-hotel-nom') || '';
        document.getElementById('rHotelEtoiles').textContent = nbEtoiles > 0 ? '★'.repeat(nbEtoiles) : '';
        document.getElementById('rHotelAdresse').textContent = adresse !== '' ? adresse : 'Adresse non renseignée';
        document.getElementById('rDirectLink').setAttribute('href', url);
        document.getElementById('rShareLink').setAttribute('href', share);
        // Sans offre du jour : pas de code promo, on affiche simplement « Code LaVache »
        const codeBox = document.getElementById('rHotelCode').closest('.modal-code');
        if (codeBox) {
          codeBox.innerHTML = code !== ''
            ? 'Code promo : <strong id="rHotelCode"></strong>'
            : 'Code LaVache ' + (btn.getAttribute('data-hotel-id') || '') + '<strong id="rHotelCode" hidden></strong>';
          const codeEl = document.getElementById('rHotelCode');
          if (code !== '') { codeEl.textContent = code; }
          codeBox.style.display = 'inline-block';
        }

        const callEl = document.getElementById('rCallLink');
        if (tel !== '') {
          callEl.setAttribute('href', tel);
          callEl.classList.remove('is-off');
        } else {
          callEl.setAttribute('href', '#');
          callEl.classList.add('is-off');
        }

        const mailEl = document.getElementById('rMailLink');
        if (mail !== '') {
          mailEl.setAttribute('href', mail);
          mailEl.classList.remove('is-off');
        } else {
          mailEl.setAttribute('href', '#');
          mailEl.classList.add('is-off');
        }
      });
    });


    // Partage = image de la modale (au lieu d'un lien)
    function lavacheDonneesHotel(btn) {
      return {
        hotel: btn.getAttribute('data-hotel-nom') || '',
        etoiles: parseInt(btn.getAttribute('data-hotel-etoiles') || '0', 10),
        addr: btn.getAttribute('data-hotel-adresse') || '',
        type: '', price: '',
        code: btn.getAttribute('data-hotel-code') || '',
        codeLibre: 'Code LaVache ' + (btn.getAttribute('data-hotel-id') || ''),
        info: '',
        url: btn.getAttribute('data-hotel-sharelink') || '',
        tel: (btn.getAttribute('data-hotel-tel') || '') !== '',
        mail: (btn.getAttribute('data-hotel-mail') || '') !== ''
      };
    }
    let lavacheHotelCourant = null;
    document.querySelectorAll('.btn-open-reserver-modal').forEach(function (b) {
      b.addEventListener('click', function () { lavacheHotelCourant = b; });
    });
    document.addEventListener('click', function (e) {
      const a = e.target.closest('.js-share-modal, .js-share-row');
      if (!a || typeof window.lavachePartagerImage !== 'function') return;
      let btn = null;
      if (a.classList.contains('js-share-modal')) { btn = lavacheHotelCourant; }
      else { const row = a.closest('.dash-row'); btn = row ? row.querySelector('.btn-open-reserver-modal') : null; }
      if (!btn) return;
      e.preventDefault();
      window.lavachePartagerImage(lavacheDonneesHotel(btn));
    });

    // Pubs : liste dans pubs.php, affichées à tour de rôle (départ aléatoire)
    const LAVACHE_PUBS = <?= json_encode(lavachePubsActives(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    let lavachePubDepart = Math.floor(Math.random() * Math.max(1, LAVACHE_PUBS.length));


    // Recherche : repliée (loupe + flèche) ; après la lecture du titre elle se déploie
    // jusqu'au logo et y reste.
    (function () {
      const form = document.getElementById('lavacheCaseSearch');
      const input = document.getElementById('searchInput');
      const loupe = form ? form.querySelector('.search-loupe') : null;
      const logo = document.querySelector('.lavache-navbar .navbar-brand');
      const cont = document.querySelector('.lavache-navbar .container-fluid');
      if (!form || !input || !logo || !cont) return;
      let ouvert = false, largeurFermee = 0;

      function cible() {
        const cr = cont.getBoundingClientRect(), lr = logo.getBoundingClientRect();
        const max = Math.min(560, cr.right - (lr.right + 8));
        return Math.max(largeurFermee + 90, max);
      }
      function ouvrir(focus, instant) {
        if (!ouvert) {
          ouvert = true;
          largeurFermee = form.offsetWidth;
          if (instant) {
            // Après une recherche : déjà déployée, sans animation
            form.classList.add('no-anim', 'is-open');
            form.style.width = cible() + 'px';
            void form.offsetWidth;
            requestAnimationFrame(function () { requestAnimationFrame(function () { form.classList.remove('no-anim'); }); });
          } else {
            form.style.width = largeurFermee + 'px';
            form.classList.add('is-open');
            void form.offsetWidth;
            requestAnimationFrame(function () { requestAnimationFrame(function () { form.style.width = cible() + 'px'; }); });
          }
        }
        if (focus) { setTimeout(function () { input.focus(); }, 300); }
      }

      if (loupe) { loupe.addEventListener('click', function () { ouvrir(true); }); }
      form.addEventListener('submit', function (e) {
        if (!ouvert) { e.preventDefault(); ouvrir(true); return; }
        try { sessionStorage.setItem('lavacheRechercheOuverte', '1'); } catch (err) {}
      });
      // Un changement de filtre (Today's / 25 déc / 31 déc) recharge la page : la recherche reste déployée
      document.querySelectorAll('.filter-pill').forEach(function (a) {
        a.addEventListener('click', function () {
          if (ouvert) { try { sessionStorage.setItem('lavacheRechercheOuverte', '1'); } catch (err) {} }
        });
      });
      // Rechargement après une recherche : on la remet déployée tout de suite
      let reste = false;
      try { reste = sessionStorage.getItem('lavacheRechercheOuverte') === '1'; sessionStorage.removeItem('lavacheRechercheOuverte'); } catch (err) {}
      if (reste || input.value.trim() !== '') { ouvrir(false, true); }
      window.addEventListener('resize', function () { if (ouvert) form.style.width = cible() + 'px'; });
      window.addEventListener('load', function () {
        setTimeout(function () {
          if (window.requestIdleCallback) { requestIdleCallback(function () { ouvrir(false); }, { timeout: 1500 }); } else { ouvrir(false); }
        }, 2500);
      });
    })();


    // Lien court /h-ID : ouvre la modale de l'hôtel
    (function () {
      const id = <?= (int) $hotelOuvrir ?>;
      if (!id) return;
      window.addEventListener('load', function () {
        const b = document.querySelector('.row-eye-btn[data-hotel-id="' + id + '"]');
        if (!b) { location.replace('plus-hotels-rooms.php'); return; }
        // Quand la modale est fermée, on montre la liste complète
        document.getElementById('modalReserverHotel').addEventListener('hidden.bs.modal', function () {
          location.replace('plus-hotels-rooms.php');
        });
        b.click();
      });
    })();

    function createAdRow(n) {
      if (!LAVACHE_PUBS.length) return document.createDocumentFragment();
      const pub = LAVACHE_PUBS[(lavachePubDepart + n) % LAVACHE_PUBS.length];
      const adRow = document.createElement('div');
      adRow.className = 'lavache-ad-row';
      const img = document.createElement('img');
      img.src = pub.image;
      img.alt = pub.alt || 'Publicité';
      if (pub.lien) {
        const a = document.createElement('a');
        a.href = pub.lien; a.target = '_blank'; a.rel = 'noopener sponsored';
        a.appendChild(img); adRow.appendChild(a);
      } else {
        adRow.appendChild(img);
      }
      return adRow;
    }

    // Alternance stricte : 5 hôtels visibles -> pub.jpg -> 5 hôtels visibles, uniquement s'il reste >= 1 résultat en dessous
    function refreshAdsLayout() {
      document.querySelectorAll('.lavache-ad-row').forEach(ad => ad.remove());

      const visibleRows = Array.from(document.querySelectorAll('#lavacheMainContent .dash-row')).filter(
        row => !row.classList.contains('is-hidden')
      );

      let n = 0;
      for (let i = 4; i < visibleRows.length - 1; i += 5) {
        visibleRows[i].insertAdjacentElement('afterend', createAdRow(n++));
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

      const textTest = window.lavacheCreerFiltre
        ? window.lavacheCreerFiltre(cards)(document.getElementById('searchInput')?.value || '')
        : null;

      cards.forEach(card => {
        const hay = normalize(card.dataset.search || '');
        const ok = terms.length === 0 || (textTest ? textTest(card) : terms.every(part => hay.includes(part)));
        card.classList.toggle('is-hidden', !ok);
        if (ok) visibleCount += 1;
      });

      const emptyEl = document.getElementById('noSearchResults');
      if (emptyEl) {
        emptyEl.classList.toggle('d-none', !(cards.length > 0 && visibleCount === 0));
      }

      refreshAdsLayout();
    }

    refreshAdsLayout();
  </script>
</body>
</html>