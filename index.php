<?php
// Jamais de cache pour cette page (navigateur, appli installée, proxy)
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

// Vache + son d'ouverture (vache.png plein écran + vache.mp3) : true = activés, false = désactivés.
// Les fichiers vache.png et vache.mp3 et tout le code restent en place : il suffit de remettre true pour les réactiver.
$splashActif = true;

// Recherche dans la barre du haut : true = affichée, false = masquée (le code reste en place, remettre true pour la réactiver).
$rechercheActive = false;
// =============================================
// index.php
// Splash vache.png + vache.mp3 (synchronisés)
// Recherche FULLTEXT : nom + adresse + ville + code_postal (+ type_chambre en LIKE)
// Offres du jour (date_offre = aujourd'hui) ou d'une date spéciale (?d=14-02 / ?d=31-12)
// Rythme dynamique : 5 hôtels visibles -> 1 pub
// Redirection directe vers url_offre sans affichage dans la modale
// =============================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
    date_default_timezone_set('Europe/Paris');
}

$isLoggedIn = !empty($_SESSION['user_id']);
$userRole = strtolower((string) ($_SESSION['user_role'] ?? $_SESSION['role'] ?? ''));
$isAdmin = ($userRole === 'admin');
$userLabel = trim((string) ($_SESSION['user_name'] ?? $_SESSION['username'] ?? $_SESSION['email'] ?? ''));
if ($userLabel === '' && $isLoggedIn) {
    $userLabel = $isAdmin ? 'Admin' : 'Compte';
}

$configPath = file_exists(__DIR__ . '/../../config.php')
    ? __DIR__ . '/../../config.php'
    : __DIR__ . '/config.php';
require_once $configPath;
require_once __DIR__ . '/offres-lib.php';
require_once __DIR__ . '/pubs.php';
require_once __DIR__ . '/vedette.php';
$today = lavacheAujourdhui();

$_SESSION['contact_ouvert'] = time();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$hasUrlOffre = false;
try {
    $colCheck = $pdo->query("SHOW COLUMNS FROM offres LIKE 'url_offre'")->fetch();
    $hasUrlOffre = !empty($colCheck);
} catch (Throwable $e) {
    $hasUrlOffre = false;
}

// Réservation : lien index.php?go=ID (comme plus-hotels-rooms.php) ; l'ancien formulaire POST reste accepté.
$goId = 0;
if ($_SERVER['REQUEST_METHOD'] === 'GET' && preg_match('/^\d+$/', (string) ($_GET['go'] ?? ''))) {
    $goId = (int) $_GET['go'];
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reserver_direct') {
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        header('Location: index.php', true, 302);
        exit;
    }
    $goId = (int) ($_POST['offre_id'] ?? 0);
}

if ($goId > 0) {
    $selectUrl = $hasUrlOffre ? "o.url_offre, h.url AS hotel_url" : "NULL AS url_offre, h.url AS hotel_url";
    $stmtRedir = $pdo->prepare("
        SELECT o.id AS offre_id, o.hotel_id, h.nom AS hotel_nom, h.telephone AS hotel_tel, {$selectUrl}
        FROM offres o
        JOIN hotels h ON o.hotel_id = h.id
        WHERE o.id = :id
          AND o.statut = 'active'
          AND o.date_offre >= :today
        LIMIT 1
    ");
    $stmtRedir->execute([':id' => $goId, ':today' => $today]);
    $rowOffre = $stmtRedir->fetch();

    if (!$rowOffre) {
        header('Location: index.php', true, 302);
        exit;
    }

    lavacheEnregistrerClic($pdo, (int) $rowOffre['offre_id'], (int) $rowOffre['hotel_id']);

    // Lien de l'offre en priorité ; s'il est absent ou invalide, site de l'hôtel
    foreach ([$rowOffre['url_offre'] ?? '', $rowOffre['hotel_url'] ?? ''] as $cible) {
        $cible = trim((string) $cible);
        $scheme = strtolower((string) parse_url($cible, PHP_URL_SCHEME));
        if ($cible !== '' && filter_var($cible, FILTER_VALIDATE_URL) && in_array($scheme, ['http', 'https'], true)) {
            header('Location: ' . $cible, true, 302);
            exit;
        }
    }

    // Aucun lien exploitable : message clair au lieu d'un retour silencieux à l'accueil
    $telHotel = preg_replace('/[^0-9+]/', '', (string) ($rowOffre['hotel_tel'] ?? ''));
    ?><!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Réservation - LaVache</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
    <body class="bg-light"><div class="container py-5 text-center" style="max-width:420px">
    <img src="vache.png" width="56" alt="LaVache"><h1 class="h6 mt-3"><?= htmlspecialchars((string) $rowOffre['hotel_nom'], ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="text-muted small">Cet hôtel n'a pas encore indiqué de lien de réservation en ligne.<?= $telHotel !== '' ? ' Vous pouvez le contacter par téléphone.' : '' ?></p>
    <?php if ($telHotel !== ''): ?><a class="btn btn-success btn-sm" href="tel:<?= htmlspecialchars($telHotel, ENT_QUOTES, 'UTF-8') ?>">Appeler l'hôtel</a> <?php endif; ?>
    <a class="btn btn-outline-secondary btn-sm" href="index.php">Retour</a></div></body></html><?php
    exit;
}

// ---------- Date des offres affichées : aujourd'hui, ou une date spéciale (?d=14-02) ----------
$datesSpeciales = lavacheDatesSpeciales();

// Lien court /lavache-XXXXXXXX (réécrit par .htaccess en ?code=XXXXXXXX) : retrouve l'offre et sa date
$offreOuvrir = 0;
$codeCourt = (string) ($_GET['code'] ?? '');
if (preg_match('/^[0-9A-Fa-f]{8}$/', $codeCourt)) {
    try {
        $stCode = $pdo->prepare("SELECT id, date_offre FROM offres WHERE code_suivi = :c LIMIT 1");
        $stCode->execute([':c' => 'LAVACHE-' . strtoupper($codeCourt)]);
        if ($rowCode = $stCode->fetch()) {
            $offreOuvrir = (int) $rowCode['id'];
            foreach ($datesSpeciales as $cd => $ds0) {
                if ($ds0['date'] === (string) $rowCode['date_offre']) { $_GET['d'] = $cd; }
            }
        }
    } catch (Throwable $e) {
        $offreOuvrir = 0;
    }
} elseif (preg_match('/^\d+$/', (string) ($_GET['offre'] ?? ''))) {
    $offreOuvrir = (int) $_GET['offre'];
}
$codeDate   = (string) ($_GET['d'] ?? '');
$dateListe  = $today;
if (isset($datesSpeciales[$codeDate])) {
    $dateListe = $datesSpeciales[$codeDate]['date'];
} else {
    $codeDate = '';
}
$estAujourdhui = ($dateListe === $today);

// ---------- Recherche FULLTEXT (nom + adresse + ville + code_postal) ----------
$search = trim((string) ($_GET['q'] ?? ''));
$params = [];
$whereSearch = '';
$orderBy = 'o.created_at DESC';

if ($search !== '') {
    $cleaned = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $search);
    $cleaned = preg_replace('/\s+/', ' ', trim((string) $cleaned));
    $words = array_filter(explode(' ', $cleaned), static function ($w) {
        return mb_strlen($w) >= 1;
    });

    if (!empty($words)) {
        $ftQuery = implode(' ', array_map(static function ($w) {
            return '+' . $w . '*';
        }, $words));

        $whereSearch = " AND (
            MATCH(h.nom, h.adresse, h.ville, h.code_postal) AGAINST (:ft IN BOOLEAN MODE)
            OR h.code_postal LIKE :cp
            OR h.ville LIKE :ville
            OR h.nom LIKE :nom
            OR h.adresse LIKE :adresse
            OR o.type_chambre LIKE :type
        )";
        $params[':ft']      = $ftQuery;
        $params[':cp']      = $search . '%';
        $params[':ville']   = '%' . $search . '%';
        $params[':nom']     = '%' . $search . '%';
        $params[':adresse'] = '%' . $search . '%';
        $params[':type']    = '%' . $search . '%';

        $orderBy = "MATCH(h.nom, h.adresse, h.ville, h.code_postal) AGAINST (:ft_order IN BOOLEAN MODE) DESC, o.created_at DESC";
        $params[':ft_order'] = $ftQuery;
    }
}

// Saisie = nom de ville : uniquement les hôtels de cette ville
$offres = null;
if ($search !== '') {
    $viRecherche = lavacheDetecterVille($pdo, $search);
    if ($viRecherche !== null) {
        [$fragVille, $paramsVille] = lavacheFiltreVille($viRecherche, true);
        try {
            $stVille = $pdo->prepare("
                SELECT o.*, h.nom, h.etoiles, h.adresse, h.code_postal, h.ville,
                       h.telephone, h.email, h.logo, h.url
                FROM offres o
                JOIN hotels h ON o.hotel_id = h.id
                WHERE o.statut = 'active'
                  AND o.date_offre = '{$dateListe}'
                  AND {$fragVille}
                ORDER BY o.created_at DESC
            ");
            $stVille->execute($paramsVille);
            $rowsVille = $stVille->fetchAll();
            if (!empty($rowsVille)) {
                $offres = $rowsVille;
            }
        } catch (Throwable $e) {
            $offres = null;
        }
    }
}

if ($offres === null) {
$sql = "
    SELECT o.*, h.nom, h.etoiles, h.adresse, h.code_postal, h.ville,
           h.telephone, h.email, h.logo, h.url
    FROM offres o
    JOIN hotels h ON o.hotel_id = h.id
    WHERE o.statut = 'active'
      AND o.date_offre = '{$dateListe}'
      {$whereSearch}
    ORDER BY {$orderBy}
";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $offres = $stmt->fetchAll();
} catch (Throwable $e) {
    // Fallback si l'index FULLTEXT n'existe pas encore
    $sqlFallback = "
        SELECT o.*, h.nom, h.etoiles, h.adresse, h.code_postal, h.ville,
               h.telephone, h.email, h.logo, h.url
        FROM offres o
        JOIN hotels h ON o.hotel_id = h.id
        WHERE o.statut = 'active'
          AND o.date_offre = '{$dateListe}'
    ";
    $paramsFallback = [];

    if ($search !== '') {
        $sqlFallback .= " AND (
            h.nom LIKE :q1
            OR h.adresse LIKE :q2
            OR h.ville LIKE :q3
            OR h.code_postal LIKE :q4
            OR o.type_chambre LIKE :q5
        )";
        for ($i = 1; $i <= 5; $i++) {
            $paramsFallback[':q' . $i] = '%' . $search . '%';
        }
    }

    $sqlFallback .= " ORDER BY o.created_at DESC";
    $stmt = $pdo->prepare($sqlFallback);
    $stmt->execute($paramsFallback);
    $offres = $stmt->fetchAll();
}
}

// Hôtels en vedette (vedette.php) : en première ligne, hors recherche
if ($search === '' && is_array($offres)) {
    $offres = lavacheMettreEnTete($offres, 'hotel_id', lavacheVedettesIds());
}

$shareBase = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
           . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
           . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0d6efd">
  <title>LaVache – Today's Hotels &amp; Rooms</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --row-max: 760px;
      --nav-height: 66px;
    }
    body {
      background: #e9ecef;
      min-height: 100vh;
      min-height: 100dvh;
      padding-bottom: calc(1rem + env(safe-area-inset-bottom));
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      margin: 0;
    }

    body > nav.navbar:not(.lavache-navbar) {
      display: none !important;
    }

    /* Pastilles de date : même forme que hotels-offres.php */
    .filter-pills {
      display: flex;
      flex-wrap: nowrap;
      gap: 0.4rem;
      align-items: center;
      margin: 0 0 0.6rem;
      overflow-x: auto;
      scrollbar-width: none;
    }
    .filter-pills::-webkit-scrollbar { display: none; }
    .filter-pill {
      flex: 0 0 auto;
      white-space: nowrap;
      padding: 0.25rem 0.8rem;
      border-radius: 999px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      color: #374151;
      font-size: 0.82rem;
      text-decoration: none;
      cursor: pointer;
    }
    @media (max-width: 380px) {
      .filter-pills { gap: 0.2rem !important; }
      .filter-pill { padding: 0.2rem 0.36rem !important; font-size: 0.68rem !important; }
      .nav-mini-calendar-link { padding: 0.2rem 0.34rem !important; }
    }
    .filter-pill:hover { background: #f1f5f9; color: #374151; }
    .filter-pill.active { background: #198754; border-color: #198754; color: #ffffff; }

    /* Bandeau d'information en bas de la barre de navigation */
    .navbar.lavache-navbar .nav-notice {
      flex: 0 0 100%;
      width: 100%;
      margin-top: 0.3rem;
      padding-top: 0;
      border-top: 0;
      text-align: center;
      color: #000;
      font-weight: 500;
      font-size: 0.74rem;
      line-height: 1.3;
    }

    .navbar.lavache-navbar {
      min-height: 66px;
      padding: max(0.55rem, env(safe-area-inset-top)) 1rem 0.55rem 1rem !important;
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
      justify-content: space-between !important;
      gap: 0.65rem;
      min-width: 0;
    }

    .lavache-navbar .navbar-brand {
      display: inline-flex;
      align-items: center;
      gap: 0.65rem;
      margin: 0 !important;
      padding: 0;
      font-size: 1.38rem;
      font-weight: 400 !important;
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
      width: 44px !important;
      height: 44px !important;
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
      font-weight: 400 !important;
      color: #dc3545 !important;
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
      font-weight: 400 !important;
      color: #6b7280;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .nav-mini-calendar-link {
      flex: 0 0 auto;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 0.25rem 0.6rem;
      border-radius: 999px;
      border: 1px solid #198754;
      background: #ffffff;
      color: #198754;
      text-decoration: none;
      line-height: 1;
    }
    .nav-mini-calendar-link:hover,
    .nav-mini-calendar-link:focus { background: #198754; color: #ffffff; outline: none; }

    .lavache-nav-right {
      margin-left: auto;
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
      margin: 0;
    }

    .case-search.is-partial-overlay {
      position: absolute;
      top: 50%;
      right: 12px;
      transform: translateY(-50%);
      width: 205px;
      max-width: calc(100% - 72px);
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

    /* Recherche repliée : seules la loupe et la flèche restent visibles.
       Après la lecture du titre, le champ se déploie vers la gauche jusqu'à « Today's ». */
    .lavache-nav-right { min-width: 72px; min-height: 34px; }
    .case-search {
      position: absolute;
      top: calc(50% + var(--dy, 0px));
      right: 0;
      transform: translateY(-50%);
      gap: 0.3rem;
      min-height: 30px;
      overflow: hidden;
      will-change: width;
      contain: layout paint;
      backface-visibility: hidden;
      transition: width 1.8s cubic-bezier(0.45, 0, 0.25, 1), top 0.35s ease, box-shadow 0.6s ease, background-color 1.2s ease, border-color 1.2s ease;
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
    .case-search.is-open { background: rgba(255, 255, 255, 0.35); border-color: rgba(203, 213, 225, 0.7); box-shadow: none; }
    .case-search.is-open { min-height: 44px; padding-top: 0.2rem; padding-bottom: 0.2rem; }
    .case-search.is-open .filter-search {
      min-height: 34px;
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


    .wrap {
      max-width: var(--row-max);
      margin: 0 auto;
      padding: 0 0.85rem 0.85rem;
    }

    .dash-row {
      display: grid;
      grid-template-columns: minmax(0, 1.4fr) auto auto;
      align-items: center;
      gap: 0.5rem 0.65rem;
      background: #fff;
      border-radius: 0.85rem;
      padding: 0.55rem 0.75rem;
      margin-bottom: 0.12rem;
      max-height: 84px;
      overflow: hidden;
      box-shadow: 0 2px 8px rgba(0,0,0,0.05);
      border: 1px solid rgba(0,0,0,0.05);
    }
    .dash-row.is-hidden { display: none !important; }

    /* Encadré publicitaire : mêmes dimensions que plus-hotels-rooms.php */
    .lavache-ad-row {
      background-color: #ffffff;
      border: 1px solid #e5e7eb;
      border-radius: 0.65rem;
      padding: 0.45rem 0.65rem;
      margin-bottom: 0.12rem;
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

    .col-left { display: flex; align-items: center; min-width: 0; }
    .hotel-info { min-width: 0; line-height: 1.28; width: 100%; }
    .hotel-line-1 { display: flex; align-items: center; gap: 0.35rem; min-width: 0; }
    .hotel {
      font-size: 0.94rem;
      font-weight: 500;
      color: #000;
      text-transform: lowercase;
      font-variant: small-caps;
      letter-spacing: 0.03em;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .stars { font-size: 0.72rem; color: #ffc107; flex-shrink: 0; }
    .addr {
      font-size: 0.74rem;
      color: #6c757d;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .col-mid { text-align: right; line-height: 1.2; white-space: nowrap; }
    .type {
      font-size: 0.75rem;
      color: #dc3545;
      max-width: 115px;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .price {
      font-size: 1rem;
      font-weight: 400;
      color: #dc3545;
    }
    .actions { display: flex; align-items: center; gap: 0.3rem; flex-shrink: 0; }
    .act {
      display: inline-flex; align-items: center; justify-content: center;
      border: none; border-radius: 0.5rem; background: #f1f3f5; color: #212529;
      text-decoration: none; width: 32px; height: 32px; font-size: 0.9rem; cursor: pointer;
    }
    .act:hover { background: #e2e6ea; color: #000; }
    /* Bouton « réserver » : identique à plus-hotels-rooms.php (.btn-publier-offre) */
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
    .act.is-off { opacity: 0.35; pointer-events: none; }
    .empty {
      background: #fff; border-radius: 1rem; padding: 2rem 1rem;
      text-align: center; color: #6c757d;
    }
    .empty-avis {
      margin: 1rem auto 0; max-width: 28rem; padding: 0.6rem 0.8rem;
      border: 1px solid #198754; border-radius: 0.6rem; color: #146c43; background: #f3faf6;
      font-weight: 600; line-height: 1.35;
    }
    .lang-chip { margin-left: .5cm; border: 0; border-radius: .3rem; padding: .05rem .45rem; background: #efe9dc; color: #7a4a2b; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .8rem; font-weight: 400; line-height: 1.4; cursor: pointer; vertical-align: middle; }
    .lang-chip:hover, .lang-chip:focus { background: #e6dcc7; }
    .deco-vert { display: inline-block; margin: 0.1rem 0 0.2rem; }
    .lang-contact { display: inline-flex; border: 1px solid #cfd6de; border-radius: 0.35rem; overflow: hidden; }
    .lang-contact button { border: 0; background: transparent; padding: 0.12rem 0.45rem; line-height: 1.2; font-size: 0.7rem; letter-spacing: 0.1em; color: #6b7280; }
    .lang-contact button.on { background: #e5e9ee; color: #111827; font-weight: 700; }
    .btn-contact {
      border: 1px solid #198754; background: #fff; color: #198754; border-radius: 0.5rem;
      padding: 0.25rem 0.8rem; font-size: 0.88rem; font-weight: 600;
    }
    .btn-contact:hover, .btn-contact:focus { background: #e8f5ee; color: #146c43; }
    /* Présentation (page d'accueil sans offre) */
    .empty.empty-pres { padding: 0.5rem 0.3rem 2rem; }
    .pres { position: relative; font-family: "Playfair Display", Georgia, "Times New Roman", serif; color: #2b2b2b; text-align: center; padding: 0 0.4rem 0.4rem; }
    .pres-t { position: relative; display: inline-block; }
    .pres-sw { position: absolute; left: 100%; top: 50%; transform: translateY(-50%); margin-left: 0.7rem; border: 1px solid #d8d2c6; border-radius: 0.2rem; background: transparent; color: #8a8478; padding: 0.1rem 0.6rem; font-family: Georgia, "Times New Roman", serif; font-size: 0.7rem; font-style: normal; font-weight: 400; letter-spacing: 0.15em; line-height: 1.4; cursor: pointer; }
    .pres-sw:hover, .pres-sw:focus { background: #ece7dc; color: #111; }
    .pres-bienvenue { font-style: italic; font-weight: 600; font-size: 1.5rem; margin-top: 0.2rem; }
    .pres-nom { font-size: 1.35rem; letter-spacing: 0.2em; font-variant: small-caps; margin: 0.5rem 0 0.2rem; }
    .pres-tag { font-size: min(0.6rem, 2.5vw); letter-spacing: 0.12em; text-transform: uppercase; color: #6b7280; white-space: nowrap; }
    .pres-trait { width: 3.2rem; height: 0; border-top: 1.5px solid #2b2b2b; margin: 0.9rem auto; }
    .pres-trait-fin { width: 6rem; border-top: 1px solid #d8d2c6; margin: 1.1rem auto; }
    .pres p { font-size: 0.9rem; line-height: 1.6; margin: 0 auto; max-width: 30rem; }
    .pres-hot { font-size: 0.7rem; letter-spacing: 0.25em; text-transform: uppercase; color: #198754; font-weight: 700; margin-bottom: 0.5rem; }
    .pres-fin { display: inline-block; font-style: italic; font-size: 0.94rem; color: #2b2b2b; text-decoration: none; border-bottom: 1px solid #198754; padding-bottom: 1px; }
    .pres-fin:hover { color: #198754; }
    .empty-aide { margin-top: 1rem; font-size: 0.9rem; }
    .empty-lien { display: inline-block; margin-left: 0.25rem; color: #198754; font-weight: 600; text-decoration: none; border-bottom: 1px solid currentColor; }

    /* Lien partagé (lavache-XXXXXXXX ou ?offre=ID) : seule la modale s'affiche */
    body.mode-offre #splash,
    body.mode-offre .lavache-navbar,
    body.mode-offre .wrap { display: none !important; }

    .modal-compact .modal-dialog {
      max-width: 305px;
      margin: 0.75rem auto;
    }
    .modal-compact .modal-content {
      border-radius: 0.95rem;
      box-shadow: 0 10px 28px rgba(0,0,0,0.24);
      background-color: #ffffff;
      color: #111;
    }
    .modal-compact .modal-header {
      position: relative;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 0.55rem 1.8rem 0.2rem;
    }
    .modal-compact .modal-date {
      font-size: 0.72rem;
      color: #495057;
      font-weight: 600;
      font-variant-numeric: tabular-nums;
      text-align: center;
      white-space: nowrap;
    }
    .modal-compact .btn-close {
      position: absolute;
      right: 0.55rem;
      top: 50%;
      transform: translateY(-50%);
      margin: 0;
      font-size: 0.62rem;
      padding: 0.3rem;
    }
    .modal-compact .modal-body {
      padding: 0.25rem 0.85rem 0.75rem;
      text-align: center;
      line-height: 1.3;
    }
    .modal-compact .modal-hotel-line {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.3rem;
      flex-wrap: wrap;
    }
    .modal-compact .modal-hotel {
      font-size: 0.96rem;
      font-weight: 600;
      color: #000;
      text-transform: lowercase;
      font-variant: small-caps;
      letter-spacing: 0.03em;
    }
    .modal-compact .modal-addr {
      font-size: 0.73rem;
      color: #495057;
      margin-top: 0.15rem;
    }
    .modal-compact .modal-room-price {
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
    .modal-compact .modal-price {
      font-family: Verdana, Geneva, sans-serif;
      font-size: 14px;
      font-weight: 400;
      color: #dc3545;
      margin-left: 0.25rem;
    }
    .modal-compact .modal-actions {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 0.45rem;
      margin: 0.6rem 0 0.55rem;
    }
    .modal-compact .modal-contact-icons {
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 0.55rem;
    }
    .modal-compact .modal-logo {
      width: 30px;
      height: 30px;
      object-fit: contain;
      margin-right: 0.15rem;
    }
    .modal-compact .modal-icon-btn {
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
    .modal-compact .modal-icon-btn:hover {
      background: #e2e6ea;
      color: #000;
    }
    .modal-compact .modal-icon-btn.is-off {
      opacity: 0.35;
      pointer-events: none;
    }
    .modal-compact .modal-code {
      font-size: 0.73rem;
      color: #111;
      background: #f8f9fa;
      border: 0;
      border-radius: 0.45rem;
      padding: 0.2rem 0.5rem;
      display: inline-block;
    }
    .modal-compact .modal-code strong { font-weight: 400; }
    .modal-compact .modal-direct {
      font-size: 0.68rem;
      color: #6c757d;
      margin-top: 0.1rem;
      font-family: var(--bs-body-font-family, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif);
      white-space: nowrap;
    }

    #splash {
      --splash-ms: 2500ms;
      position: fixed; inset: 0; z-index: 9999; background: #0d6efd;
      display: flex; align-items: center; justify-content: center;
      transition: opacity 0.45s ease, visibility 0.45s ease;
    }
    #splash.hide { opacity: 0; visibility: hidden; pointer-events: none; }
    html.sans-splash #splash { display: none !important; }
    .splash-logo {
      width: 80px; height: 80px; object-fit: contain; border-radius: 20px;
      background: #fff; padding: 10px;
      animation: splashGrow var(--splash-ms) ease-out forwards;
    }
    @keyframes splashGrow {
      from { transform: scale(0.55); opacity: 0.85; }
      to   { transform: scale(1.4); opacity: 1; }
    }
    @media (max-width: 576px) {
      .navbar.lavache-navbar {
        min-height: 58px;
        padding: 0.45rem 0.65rem !important;
      }
      .lavache-navbar .container-fluid {
        gap: 0.4rem;
      }
      .lavache-navbar .navbar-brand img {
        width: 36px !important;
        height: 36px !important;
      }
      .nav-live-info {
        padding-left: 0.45rem;
      }
      .nav-live-sub {
        font-size: 0.86rem;
      }
      .nav-live-date {
        font-size: 0.7rem;
      }
      /* 3 pastilles + calendrier sur une seule ligne (police inchangée : seules les marges se resserrent) */
      .filter-pills { gap: 0.25rem; }
      .filter-pill { padding: 0.2rem 0.45rem; font-size: 0.72rem; }
      .nav-mini-calendar-link { padding: 0.2rem 0.4rem; }
      .nav-mini-calendar-link .bi { font-size: 0.85rem !important; }
      .filter-search {
        width: 82px;
        font-size: 0.74rem;
      }
      .case-search.is-partial-overlay {
        right: 8px;
        width: 156px;
        max-width: calc(100% - 58px);
      }
      .wrap {
        padding: 0 0.55rem 0.75rem;
      }
      .dash-row {
        grid-template-columns: minmax(0, 1fr) auto auto;
        padding: 0.48rem 0.6rem;
        gap: 0.4rem;
      }
      .act-secondary { display: none; }
      .btn-publier-offre {
        height: 27px;
        padding: 0 0.45rem;
        font-size: 0.72rem;
      }
      .lavache-ad-row img {
        max-height: 95px;
      }
    }

    .modal-compact .room-line {
      display: flex;
      align-items: center;
      justify-content: center;
      flex-wrap: nowrap;
      white-space: nowrap;
      gap: 0.25rem 0.6rem;
    }
    .modal-compact .room-line .modal-price { margin-left: 0; }

    /* « Réserver ▶ » : simple lien vert sous le tarif, sans case */
    .modal-compact #mDirectLink {
      display: inline-block;
      text-decoration: none;
      padding: 0 0.35rem;
      background: #f8f9fa;
      border: 1px dashed #ced4da;
      border-radius: 0.4rem;
      box-shadow: none;
      line-height: 1.2;
    }
    .modal-compact #mDirectLink:hover,
    .modal-compact #mDirectLink:focus {
      background: #f8f9fa;
      border-color: #146c43;
    }
    .modal-compact #mDirectLink .btn-go {
      font-family: Verdana, Geneva, sans-serif;
      font-size: 14px;
      font-weight: 400;
      color: #146c43;
      text-decoration: none;
    }
    .modal-compact #mDirectLink .btn-go i { font-size: 1em; vertical-align: -0.1em; }

  </style>
  <?php include __DIR__ . '/pwa-head.php'; ?>
</head>
<body class="<?= $offreOuvrir > 0 ? 'mode-offre' : '' ?>">
  <script>
    // Changement de filtre de date (Today's / Saint Valentin / Saint Sylvestre) : pas de nouvelle animation vache + son
    <?php if (!$splashActif): ?>document.documentElement.classList.add('sans-splash'); // vache + son désactivés (voir $splashActif en haut du fichier)<?php endif; ?>

    try {
      if (sessionStorage.getItem('lavacheSansSplash') === '1') {
        sessionStorage.removeItem('lavacheSansSplash');
        document.documentElement.classList.add('sans-splash');
      }
      // Vache + son : une seule fois, à l'ouverture de l'application (session)
      if (sessionStorage.getItem('lavacheSplashVu') === '1') {
        document.documentElement.classList.add('sans-splash');
      } else {
        sessionStorage.setItem('lavacheSplashVu', '1');
      }
    } catch (e) {}
  </script>

  <?php if ($splashActif): ?>
  <div id="splash">
    <img src="vache.png" alt="LaVache" class="splash-logo">
  </div>
  <audio id="vacheAudio" preload="auto">
    <source src="vache.mp3" type="audio/mpeg">
  </audio>
  <?php endif; ?>

  <nav class="navbar lavache-navbar sticky-top" id="lavacheMainNavbar">
    <div class="container-fluid">
      <a class="navbar-brand" href="index.php" title="Accueil">
        <img src="vache.png" alt="LaVache">
      </a>

      <div class="nav-live-info" id="navLiveInfo">
        <span class="nav-live-sub"><span id="navTodayWord">Today's</span> Hotels &amp; Rooms</span>
        <div class="nav-live-date-row">
          <span class="nav-live-date" id="navDateLine">Jeudi 10 décembre | 01:25:56</span>
        </div>
      </div>

      <div class="lavache-nav-right">
        <?php if ($rechercheActive): ?>
        <form method="get" action="index.php" class="case-search" id="lavacheCaseSearch" role="search">
          <?php if ($codeDate !== ''): ?>
            <input type="hidden" name="d" value="<?= htmlspecialchars($codeDate, ENT_QUOTES, 'UTF-8') ?>">
          <?php endif; ?>
          <span class="search-loupe"><i class="bi bi-search"></i></span>
          <input type="search" name="q" id="searchInput" class="filter-search"
                 placeholder="Hôtel, ville, CP…"
                 value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
                 autocomplete="off">
          <button type="submit" class="search-play" id="searchPlay" title="Rechercher">
            <i class="bi bi-play-fill"></i>
          </button>
        </form>
        <?php endif; ?>
      </div>
    </div>
  </nav>

  <div class="wrap">
    <?php
      $pillQuery = static function (string $code) use ($search): string {
          $p = [];
          if ($search !== '') { $p['q'] = $search; }
          if ($code !== '') { $p['d'] = $code; }
          return 'index.php' . ($p ? '?' . http_build_query($p) : '');
      };
    ?>
    <div class="filter-pills" role="group" aria-label="Offres par date">
      <a class="filter-pill" href="hotels-offres.php">Aujourd'hui</a>
      <a class="filter-pill" href="hotels-offres.php?d=31-12">Saint Sylvestre</a>
      <a class="filter-pill" href="hotels-offres.php?d=14-02">Saint Valentin</a>
      <a href="contact.php" class="nav-mini-calendar-link" title="Nous contacter" aria-label="Nous contacter">
        <i class="bi bi-chat-dots" style="font-size:1rem;"></i>
      </a>
    </div>
    <div id="offersList">
      <?php if (empty($offres)): ?>
        <div class="empty<?= $search === '' ? ' empty-pres' : '' ?>">
          <?php if ($search !== ''): ?>
            Aucune offre ne correspond à « <?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?> ».
          <?php else: ?>
            <?php $avantOuverture = ((new DateTime('now', new DateTimeZone('Europe/Paris')))->format('Y-m-d') < '2027-01-01'); ?>
            <div class="pres" id="presentation">
              <div class="pres-txt" data-l="fr">
                <div class="pres-bienvenue">Bienvenue</div>
                <div class="pres-nom"><span class="pres-t">LaVache<button type="button" class="pres-sw" data-l="en" title="English">EN</button></span></div>
                <div class="pres-tag">Les offres de dernière minute des hôtels</div>
                <div class="pres-trait"></div>
                <p>Vous êtes ici sur un site qui réunit les offres de dernière minute des hôtels. Chaque offre est valable pour une nuit, jusqu'à minuit, et publiée directement par l'hôtel. Vous réservez ensuite sur le site officiel de l'établissement, sans intermédiaire. Pas d'offre pour votre date&nbsp;? Demandez une disponibilité en un clic.<?= $avantOuverture ? ' Ouverture officielle en janvier 2027.' : '' ?></p>
                <div class="pres-trait pres-trait-fin"></div>
                <div class="pres-hot">Hôteliers</div>
                <p>Publiez votre offre en deux minutes. Une nuit, un tarif, valable jusqu'à minuit. Les clients réservent directement sur votre site&nbsp;: pas de compte à créer pour eux, pas de formulaire compliqué pour vous.<?= $avantOuverture ? ' Offre gratuite avant l\'ouverture.' : '' ?></p>
                <div class="pres-trait pres-trait-fin"></div>
                <a href="contact.php" class="pres-fin" data-contact-lang="fr" data-bs-toggle="modal" data-bs-target="#modalContact">Notre équipe est à votre disposition.</a>
              </div>

              <div class="pres-txt d-none" data-l="en">
                <div class="pres-bienvenue">Welcome</div>
                <div class="pres-nom"><span class="pres-t">LaVache<button type="button" class="pres-sw" data-l="fr" title="Français">FR</button></span></div>
                <div class="pres-tag">Last-minute hotel offers</div>
                <div class="pres-trait"></div>
                <p>You are on a site that brings together last-minute hotel offers. Each offer is valid for one night, until midnight, and is published directly by the hotel. You then book on the hotel's official website, with no middleman. No offer for your date? Ask for availability in one click.<?= $avantOuverture ? ' Official opening in January 2027.' : '' ?></p>
                <div class="pres-trait pres-trait-fin"></div>
                <div class="pres-hot">Hoteliers</div>
                <p>Publish your offer in two minutes. One night, one rate, valid until midnight. Guests book directly on your website: no account for them to create, no complicated form for you.<?= $avantOuverture ? ' Free offer before opening.' : '' ?></p>
                <div class="pres-trait pres-trait-fin"></div>
                <a href="contact.php" class="pres-fin" data-contact-lang="en" data-bs-toggle="modal" data-bs-target="#modalContact">Our team is at your service.</a>
              </div>
            </div>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <?php foreach ($offres as $index => $o): ?>
          <?php
            $offreId = (int) ($o['id'] ?? 0);
            $nom     = (string) ($o['nom'] ?? '');
            $etoiles = max(0, min(5, (int) ($o['etoiles'] ?? 0)));
            $adr     = trim((string) ($o['adresse'] ?? ''));
            $cp      = trim((string) ($o['code_postal'] ?? ''));
            $ville   = trim((string) ($o['ville'] ?? ''));
            $type    = (string) ($o['type_chambre'] ?? '');
            $prix    = (float) ($o['prix'] ?? 0);
            $tel     = preg_replace('/[^0-9+]/', '', (string) ($o['telephone'] ?? ''));
            $email   = trim((string) ($o['email'] ?? ''));

            $addrLine = $adr;
            if ($cp !== '' || $ville !== '') {
                $addrLine .= ($addrLine !== '' ? ', ' : '') . trim($cp . ' ' . $ville);
            }

            $searchBlob = mb_strtolower(trim($nom . ' ' . $adr . ' ' . $cp . ' ' . $ville . ' ' . $type), 'UTF-8');

            $codePromo = (string) ($o['code_suivi'] ?? '');
            $shareText = "Offre LaVache : {$nom} — {$type} à " . number_format($prix, 2, ',', ' ') . " €";
            $shareUrl  = lavacheLienCourt($shareBase, $codePromo)
                       ?: ($shareBase . '/index.php?offre=' . urlencode((string) ($o['id'] ?? $index))
                          . ($codeDate !== '' ? '&d=' . urlencode($codeDate) : ''));
            $waLink    = 'https://wa.me/?text=' . urlencode($shareText . ' ' . $shareUrl);
            $telLink   = $tel !== '' ? 'tel:' . $tel : '';
            $mailLink  = $email !== '' ? 'mailto:' . $email . '?subject=' . rawurlencode("Demande de réservation - {$nom}") : '';
          ?>
          <div class="dash-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>">
            <div class="col-left">
              <div class="hotel-info">
                <div class="hotel-line-1">
                  <span class="hotel"><?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?></span>
                  <?php if ($etoiles > 0): ?>
                    <span class="stars"><?= str_repeat('★', $etoiles) ?></span>
                  <?php endif; ?>
                </div>
                <div class="addr"><?= htmlspecialchars($addrLine, ENT_QUOTES, 'UTF-8') ?></div>
              </div>
            </div>

            <div class="col-mid">
              <div class="type"><?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?></div>
              <div class="price"><?= number_format($prix, 0, ',', ' ') ?> €</div>
            </div>

            <div class="actions">
              <button type="button"
                      class="btn btn-publier-offre btn-open-booking"
                      data-bs-toggle="modal"
                      data-bs-target="#modalBooking"
                      data-offre-id="<?= $offreId ?>"
                      data-date-offre="<?= htmlspecialchars((string) ($o['date_offre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                      data-hotel="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
                      data-etoiles="<?= $etoiles ?>"
                      data-addr="<?= htmlspecialchars($addrLine, ENT_QUOTES, 'UTF-8') ?>"
                      data-type="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"
                      data-price="<?= htmlspecialchars(number_format($prix, 2, ',', ' ') . ' €', ENT_QUOTES, 'UTF-8') ?>"
                      data-code="<?= htmlspecialchars($codePromo, ENT_QUOTES, 'UTF-8') ?>"
                      data-share="<?= htmlspecialchars($waLink, ENT_QUOTES, 'UTF-8') ?>"
                      data-share-url="<?= htmlspecialchars($shareUrl, ENT_QUOTES, 'UTF-8') ?>"
                      data-tel="<?= htmlspecialchars($telLink, ENT_QUOTES, 'UTF-8') ?>"
                      data-mail="<?= htmlspecialchars($mailLink, ENT_QUOTES, 'UTF-8') ?>">
                réserver
              </button>

              <a href="<?= htmlspecialchars($waLink, ENT_QUOTES, 'UTF-8') ?>"
                 target="_blank" rel="noopener"
                 class="act act-secondary js-share-row" title="Partager (image)">
                <i class="bi bi-share"></i>
              </a>

              <a href="<?= $telLink !== '' ? htmlspecialchars($telLink, ENT_QUOTES, 'UTF-8') : '#' ?>"
                 class="act act-secondary <?= $telLink === '' ? 'is-off' : '' ?>"
                 title="Appeler">
                <i class="bi bi-telephone"></i>
              </a>

              <a href="<?= $mailLink !== '' ? htmlspecialchars($mailLink, ENT_QUOTES, 'UTF-8') : '#' ?>"
                 class="act act-secondary <?= $mailLink === '' ? 'is-off' : '' ?>"
                 title="Envoyer un e-mail">
                <i class="bi bi-envelope"></i>
              </a>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <div class="modal fade modal-compact" id="modalContact" tabindex="-1" aria-labelledby="modalContactLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header align-items-center justify-content-center border-0 pb-1 position-relative">
          <div class="d-flex align-items-center gap-2" id="modalContactLabel">
            <img src="vache.png" alt="" style="width:40px;height:40px;border-radius:.6rem;object-fit:cover">
            <div class="lh-sm">
              <div class="d-flex align-items-center"><span class="fw-semibold" style="font-size:1.05rem" data-fr="Nous contacter" data-en="Contact us">Nous contacter</span><button type="button" class="lang-chip" id="contactLangBtn" title="English version">.eng&gt;</button></div>
              <span class="nav-live-date" id="contactDate">&nbsp;</span>
            </div>
          </div>
          <button type="button" class="btn-close position-absolute" style="top:.9rem;right:.9rem" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="text-center"><svg class="deco-vert" width="96" height="10" viewBox="0 0 96 10" aria-hidden="true"><g fill="none" stroke="#198754" stroke-width="1" stroke-linecap="round"><path d="M2 5h38M56 5h38"/><path d="M48 1.5l3.5 3.5-3.5 3.5-3.5-3.5z"/></g></svg></div>
        <div class="modal-body pt-2">
          <form id="formContact" novalidate>
            <input type="hidden" name="lang" id="contactLang" value="fr">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="site" tabindex="-1" autocomplete="off"></div>
            <div class="mb-2"><input type="text" class="form-control form-control-sm" name="nom" placeholder="Votre nom *" data-ph-fr="Votre nom *" data-ph-en="Your name *" maxlength="120" required></div>
            <div class="mb-2"><input type="text" class="form-control form-control-sm" name="hotel" placeholder="Votre hôtel" data-ph-fr="Votre hôtel" data-ph-en="Your hotel" maxlength="160"></div>
            <div class="mb-2"><input type="email" class="form-control form-control-sm" name="email" placeholder="Votre e-mail *" data-ph-fr="Votre e-mail *" data-ph-en="Your e-mail *" maxlength="190" required></div>
            <div class="mb-2"><textarea class="form-control form-control-sm" name="message" rows="4" placeholder="Votre message *" data-ph-fr="Votre message *" data-ph-en="Your message *" maxlength="3000" required></textarea></div>
            <div id="contactRetour" class="small mb-2" role="status"></div>
            <div class="text-end"><button type="submit" class="btn btn-success btn-sm" id="contactEnvoyer"><i class="bi bi-send"></i> <span data-fr="Envoyer" data-en="Send">Envoyer</span></button></div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <div class="modal fade modal-compact" id="modalBooking" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header border-0">
          <span class="modal-date" id="mDate">— | 00:00:00</span>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <div class="modal-hotel-line">
            <span class="modal-hotel" id="mHotel"></span>
            <span class="stars" id="mStars"></span>
          </div>
          <div class="modal-addr" id="mAddr"></div>
          <div class="modal-room-price">
            <div class="room-line">
              <span id="mType"></span>
              <span class="modal-price" id="mPrice"></span>
              <a id="mDirectLink" href="#" rel="noopener" class="btn btn-sm">
                <span class="btn-go">Réserver <i class="bi bi-play-fill"></i></span>
              </a>
            </div>
            <div class="modal-direct" id="mDateInfo">Tarif dernière minute valable aujourd'hui</div>
          </div>

          <div class="modal-actions">
            <div class="modal-contact-icons">
              <img src="vache.png" alt="LaVache" class="modal-logo">
              <a id="mShareLink" href="#" target="_blank" rel="noopener" class="modal-icon-btn js-share-modal" title="Partager l'offre (image)">
                <i class="bi bi-share"></i>
              </a>
              <a id="mCallLink" href="#" class="modal-icon-btn" title="Appeler l'hôtel">
                <i class="bi bi-telephone"></i>
              </a>
              <a id="mMailLink" href="#" class="modal-icon-btn" title="Envoyer un e-mail">
                <i class="bi bi-envelope"></i>
              </a>
            </div>
          </div>

          <div class="modal-code" id="mCodeBox">Code promo : <strong id="mCode"></strong></div>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
  // Formulaire « Nous contacter »
  (function () {
    const f = document.getElementById('formContact');
    if (!f) return;
    let langue = 'fr';
    function horlogeContact() {
      const loc = langue === 'en' ? 'en-GB' : 'fr-FR', now = new Date();
      const d = now.toLocaleDateString(loc, { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'Europe/Paris' });
      const t = now.toLocaleTimeString(loc, { hour12: false, timeZone: 'Europe/Paris' });
      document.getElementById('contactDate').textContent = d.charAt(0).toUpperCase() + d.slice(1) + ' | ' + t;
    }
    function setLangue(l) {
      langue = l;
      const m = document.getElementById('modalContact');
      m.querySelectorAll('[data-fr]').forEach(function (e) { e.textContent = e.getAttribute('data-' + l); });
      m.querySelectorAll('[data-ph-fr]').forEach(function (e) { e.placeholder = e.getAttribute('data-ph-' + l); });
      document.getElementById('contactLang').value = l;
      const chip = document.getElementById('contactLangBtn');
      chip.textContent = l === 'fr' ? '.eng>' : '.fra>';
      chip.title = l === 'fr' ? 'English version' : 'Version française';
      horlogeContact();
    }
    window.lavacheSetLangueContact = setLangue;
    document.getElementById('contactLangBtn').addEventListener('click', function () { setLangue(langue === 'fr' ? 'en' : 'fr'); });
    horlogeContact(); setInterval(horlogeContact, 1000);
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      const retour = document.getElementById('contactRetour'), bt = document.getElementById('contactEnvoyer');
      retour.className = 'small mb-2'; retour.textContent = '';
      bt.disabled = true;
      fetch('contact.php', { method: 'POST', body: new FormData(f), credentials: 'same-origin' })
        .then(function (r) { return r.json().catch(function () { return { ok: false, message: langue === 'en' ? 'Error. Please try again.' : 'Erreur. Réessayez.' }; }); })
        .then(function (d) {
          retour.className = 'small mb-2 ' + (d.ok ? 'text-success' : 'text-danger');
          retour.textContent = d.message || '';
          if (d.ok) { f.reset(); } else { bt.disabled = false; }
          if (d.ok) { setTimeout(function () { bt.disabled = false; }, 60000); }
        })
        .catch(function () { retour.className = 'small mb-2 text-danger'; retour.textContent = langue === 'en' ? 'Connection error. Please try again.' : 'Erreur de connexion. Réessayez.'; bt.disabled = false; });
    });
  })();
  </script>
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

    function syncNavHeight() {
      const nav = document.getElementById('lavacheMainNavbar') || document.querySelector('.navbar');
      if (!nav) return;
      document.documentElement.style.setProperty('--nav-height', nav.offsetHeight + 'px');
    }

    let lastDayKey = new Date().toISOString().slice(0, 10);

    function checkMidnightExpiration() {
      const todayKey = new Date().toISOString().slice(0, 10);
      if (todayKey !== lastDayKey) {
        lastDayKey = todayKey;
        const offersList = document.getElementById('offersList');
        if (offersList) {
          offersList.innerHTML = '<div class="empty">Aucune offre disponible pour le moment.</div>';
        }
      }
    }

    function updateClocks() {
      const formatted = getFormattedFrenchDateTime();
      const navDateEl = document.getElementById('navDateLine');
      if (navDateEl) {
        navDateEl.textContent = formatted;
      }
      const modalDateEl = document.getElementById('mDate');
      if (modalDateEl) {
        modalDateEl.textContent = formatted;
      }
      checkMidnightExpiration();
    }

    syncNavHeight();
    updateClocks();
    setInterval(updateClocks, 1000);
    window.addEventListener('resize', syncNavHeight);

    window.addEventListener('load', function () {
      if (document.documentElement.classList.contains('sans-splash')) {
        const a0 = document.getElementById('vacheAudio');
        if (a0) { a0.remove(); }
        if (window.lavacheRechercheOuvrir) { window.lavacheRechercheOuvrir(); }
        return;
      }
      const splash = document.getElementById('splash');
      const audio = document.getElementById('vacheAudio');
      const fallbackMs = 2500;
      let finished = false;
      let fallbackTimer = null;

      function closeSplashAndAudio() {
        if (finished) return;
        finished = true;
        if (fallbackTimer) {
          clearTimeout(fallbackTimer);
          fallbackTimer = null;
        }
        if (audio) {
          audio.pause();
          try {
            audio.currentTime = 0;
          } catch (e) {}
        }
        splash?.classList.add('hide');
        if (audio) { audio.removeAttribute('src'); audio.innerHTML = ''; audio.load(); audio.remove(); }
        setTimeout(function () { if (window.lavacheRechercheOuvrir) window.lavacheRechercheOuvrir(); }, 2500);
      }

      function setSplashDurationMs(ms) {
        const safeMs = Math.max(400, Math.min(15000, Math.round(ms)));
        if (splash) {
          splash.style.setProperty('--splash-ms', safeMs + 'ms');
        }
        if (fallbackTimer) {
          clearTimeout(fallbackTimer);
        }
        fallbackTimer = setTimeout(closeSplashAndAudio, safeMs);
      }

      setSplashDurationMs(fallbackMs);

      if (audio) {
        const applyAudioDuration = function () {
          if (Number.isFinite(audio.duration) && audio.duration > 0) {
            setSplashDurationMs(audio.duration * 1000);
          }
        };

        audio.addEventListener('loadedmetadata', applyAudioDuration);
        audio.addEventListener('durationchange', applyAudioDuration);
        audio.addEventListener('ended', closeSplashAndAudio);
        audio.addEventListener('error', closeSplashAndAudio);

        try {
          audio.currentTime = 0;
        } catch (e) {}

        const playPromise = audio.play();
        if (playPromise && typeof playPromise.then === 'function') {
          playPromise
            .then(applyAudioDuration)
            .catch(function () {
              setSplashDurationMs(fallbackMs);
            });
        }
      }
    });

    document.querySelectorAll('.btn-open-booking').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const nbEtoiles = parseInt(btn.getAttribute('data-etoiles') || '0', 10);
        const tel = btn.getAttribute('data-tel') || '';
        const mail = btn.getAttribute('data-mail') || '';

        document.getElementById('mDate').textContent = getFormattedFrenchDateTime();
        document.getElementById('mDirectLink').setAttribute('href', 'index.php?go=' + encodeURIComponent(btn.getAttribute('data-offre-id') || ''));
        document.getElementById('mHotel').textContent = btn.getAttribute('data-hotel') || '';
        document.getElementById('mStars').textContent = nbEtoiles > 0 ? '★'.repeat(nbEtoiles) : '';
        document.getElementById('mAddr').textContent = btn.getAttribute('data-addr') || '';
        document.getElementById('mType').textContent = btn.getAttribute('data-type') || '';
        document.getElementById('mPrice').textContent = btn.getAttribute('data-price') || '';
        document.getElementById('mCode').textContent = btn.getAttribute('data-code') || '';
        (function () {
          const d = btn.getAttribute('data-date-offre') || '';
          const info = document.getElementById('mDateInfo');
          if (!info) return;
          const todayIso = <?= json_encode($today) ?>;
          if (d !== '' && d !== todayIso) {
            const parts = d.split('-');
            const mois = ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
            info.textContent = 'Tarif valable le ' + parseInt(parts[2], 10) + ' ' + mois[parseInt(parts[1], 10) - 1];
          } else {
            info.textContent = "Tarif dernière minute valable aujourd'hui";
          }
        })();
        document.getElementById('mShareLink').setAttribute('href', btn.getAttribute('data-share') || '#');

        const callEl = document.getElementById('mCallLink');
        if (tel !== '') {
          callEl.setAttribute('href', tel);
          callEl.classList.remove('is-off');
        } else {
          callEl.setAttribute('href', '#');
          callEl.classList.add('is-off');
        }

        const mailEl = document.getElementById('mMailLink');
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
    function lavacheDonneesOffre(btn) {
      const d = btn.getAttribute('data-date-offre') || '';
      const todayIso = <?= json_encode($today) ?>;
      let info = "Tarif dernière minute valable aujourd'hui";
      if (d !== '' && d !== todayIso) {
        const p = d.split('-');
        const mois = ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
        info = 'Tarif valable le ' + parseInt(p[2], 10) + ' ' + mois[parseInt(p[1], 10) - 1];
      }
      return {
        hotel: btn.getAttribute('data-hotel') || '',
        etoiles: parseInt(btn.getAttribute('data-etoiles') || '0', 10),
        addr: btn.getAttribute('data-addr') || '',
        type: btn.getAttribute('data-type') || '',
        price: btn.getAttribute('data-price') || '',
        code: btn.getAttribute('data-code') || '',
        info: info,
        url: btn.getAttribute('data-share-url') || '',
        tel: (btn.getAttribute('data-tel') || '') !== '',
        mail: (btn.getAttribute('data-mail') || '') !== ''
      };
    }
    let lavacheOffreCourante = null;
    document.querySelectorAll('.btn-open-booking').forEach(function (b) {
      b.addEventListener('click', function () { lavacheOffreCourante = b; });
    });
    document.addEventListener('click', function (e) {
      const a = e.target.closest('.js-share-modal, .js-share-row');
      if (!a || typeof window.lavachePartagerImage !== 'function') return;
      let btn = null;
      if (a.classList.contains('js-share-modal')) { btn = lavacheOffreCourante; }
      else { const row = a.closest('.dash-row'); btn = row ? row.querySelector('.btn-open-booking') : null; }
      if (!btn) return;
      e.preventDefault();
      window.lavachePartagerImage(lavacheDonneesOffre(btn));
    });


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

      window.lavacheRechercheOuvrir = function () { ouvrir(false); };

      if (loupe) { loupe.addEventListener('click', function () { ouvrir(true); }); }
      form.addEventListener('submit', function (e) {
        if (!ouvert) { e.preventDefault(); ouvrir(true); return; }
        try { sessionStorage.setItem('lavacheRechercheOuverte', '1'); } catch (err) {}
      });
      // Un changement de filtre (Today's / Saint Valentin / Saint Sylvestre) recharge la page : la recherche reste déployée
      document.querySelectorAll('.filter-pill').forEach(function (a) {
        a.addEventListener('click', function () {
          try { sessionStorage.setItem('lavacheSansSplash', '1'); } catch (err) {}
          if (ouvert) { try { sessionStorage.setItem('lavacheRechercheOuverte', '1'); } catch (err) {} }
        });
      });
      // Rechargement après une recherche : on la remet déployée tout de suite
      let reste = false;
      try { reste = sessionStorage.getItem('lavacheRechercheOuverte') === '1'; sessionStorage.removeItem('lavacheRechercheOuverte'); } catch (err) {}
      if (reste || input.value.trim() !== '') { ouvrir(false, true); }
      window.addEventListener('resize', function () { if (ouvert) form.style.width = cible() + 'px'; });
    })();

    // Lien partagé (?offre=ID) : ouvre directement la modale de l'offre
    (function () {
      const id = <?= (int) $offreOuvrir ?>;
      if (!id) return;
      window.addEventListener('load', function () {
        const b = document.querySelector('.btn-open-booking[data-offre-id="' + id + '"]');
        if (!b) { location.replace('index.php'); return; }
        // Quand la modale est fermée, on montre la page complète
        document.getElementById('modalBooking').addEventListener('hidden.bs.modal', function () {
          location.replace('index.php');
        });
        b.click();
      });
    })();

    // Pubs : liste dans pubs.php, affichées à tour de rôle (départ aléatoire)
    const LAVACHE_PUBS = <?= json_encode(lavachePubsActives(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    let lavachePubDepart = Math.floor(Math.random() * Math.max(1, LAVACHE_PUBS.length));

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

    function refreshAdsLayout() {
      document.querySelectorAll('#offersList .lavache-ad-row').forEach(ad => ad.remove());

      const visibleRows = Array.from(document.querySelectorAll('#offersList .dash-row')).filter(
        row => !row.classList.contains('is-hidden')
      );

      let n = 0;
      for (let i = 4; i < visibleRows.length - 1; i += 5) {
        visibleRows[i].insertAdjacentElement('afterend', createAdRow(n++));
      }
    }


    // Présentation : bascule FR / EN (bouton à droite du titre)
    (function () {
      const bloc = document.getElementById('presentation');
      if (!bloc) return;
      bloc.querySelectorAll('.pres-sw').forEach(function (b) {
        b.addEventListener('click', function () {
          const l = b.getAttribute('data-l');
          bloc.querySelectorAll('.pres-txt').forEach(function (t) { t.classList.toggle('d-none', t.getAttribute('data-l') !== l); });
        });
      });
      // « Notre équipe… » ouvre la fenêtre de contact dans la langue du texte (« Contact us » en anglais)
      bloc.querySelectorAll('[data-contact-lang]').forEach(function (a) {
        a.addEventListener('click', function () {
          if (typeof window.lavacheSetLangueContact === 'function') { window.lavacheSetLangueContact(a.getAttribute('data-contact-lang')); }
        });
      });
    })();

    // Recherche gérée côté serveur (FULLTEXT + LIKE).
    // On conserve uniquement la mise en page des pubs.
    refreshAdsLayout();

    // Code promo : masqué s'il n'y en a pas
    document.querySelectorAll('.btn-open-booking').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const code = btn.getAttribute('data-code') || '';
        const box = document.getElementById('mCodeBox');
        if (box) { box.style.display = code !== '' ? '' : 'none'; }
      });
    });

    // Bouton « Réserver » : ouverture fiable sur smartphone (application installée, bloqueurs de fenêtres) - comme plus-hotels-rooms.php
    (function () {
      const lien = document.getElementById('mDirectLink');
      if (!lien) { return; }
      lien.removeAttribute('target');
      lien.addEventListener('click', function (e) {
        const url = lien.getAttribute('href') || '';
        e.preventDefault();
        if (url === '' || url === '#') { return; }
        const cible = new URL(url, window.location.href).href;
        const w = window.open(cible, '_blank', 'noopener');
        if (!w) { window.location.assign(cible); }
      });
    })();

  </script>
</body>
</html>