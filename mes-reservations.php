<?php
// =============================================
// mes-reservations.php - Clics à confirmer (Hôtelier & Admin)
// =============================================

require_once __DIR__ . '/auth.php';
if (function_exists('requireRoles')) {
    requireRoles(['admin', 'hotelier']);
} else {
    requireRole('hotelier');
}
require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$isLoggedIn = !empty($_SESSION['user_id']);
$userRole   = strtolower((string) ($_SESSION['user_role'] ?? $_SESSION['role'] ?? ''));
$isAdmin    = function_exists('isAdmin') ? (bool) isAdmin() : ($userRole === 'admin');
$userLabel  = trim((string) ($_SESSION['user_name'] ?? $_SESSION['username'] ?? $_SESSION['email'] ?? ''));
if ($userLabel === '' && $isLoggedIn) {
    $userLabel = $isAdmin ? 'Admin' : 'Compte';
}

$user_id   = (int) ($_SESSION['user_id'] ?? 0);
$adminView = $isAdmin;

if ($adminView) {
    $mesHotels = $pdo->query("SELECT id, nom FROM hotels ORDER BY nom ASC")->fetchAll();
    $sql = "
        SELECT c.id AS clic_id, c.offre_id, c.hotel_id, c.statut, c.created_at,
               o.type_chambre, o.prix,
               h.nom AS hotel_nom, h.etoiles, h.adresse, h.code_postal, h.ville
        FROM clics_reservation c
        JOIN offres o ON c.offre_id = o.id
        JOIN hotels h ON c.hotel_id = h.id
        ORDER BY c.created_at DESC
    ";
    $clics = $pdo->query($sql)->fetchAll();
} else {
    $stmt = $pdo->prepare("SELECT id, nom FROM hotels WHERE user_id = ? ORDER BY nom ASC");
    $stmt->execute([$user_id]);
    $mesHotels = $stmt->fetchAll();
    $hotel_ids = array_column($mesHotels, 'id');

    if (empty($hotel_ids)) {
        $clics = [];
    } else {
        $placeholders = implode(',', array_fill(0, count($hotel_ids), '?'));
        $sql = "
            SELECT c.id AS clic_id, c.offre_id, c.hotel_id, c.statut, c.created_at,
               o.type_chambre, o.prix,
               h.nom AS hotel_nom, h.etoiles, h.adresse, h.code_postal, h.ville
            FROM clics_reservation c
            JOIN offres o ON c.offre_id = o.id
            JOIN hotels h ON c.hotel_id = h.id
            WHERE c.hotel_id IN ($placeholders)
            ORDER BY c.created_at DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($hotel_ids);
        $clics = $stmt->fetchAll();
    }
}

$nbClics = count($clics);

function mbLen(string $str): int
{
    return function_exists('mb_strlen') ? mb_strlen($str, 'UTF-8') : strlen($str);
}

function mbLower(string $str): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($str, 'UTF-8') : strtolower($str);
}

function mbUcfirst(string $str): string
{
    if ($str === '') {
        return '';
    }
    if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
        return mb_strtoupper(mb_substr($str, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($str, 1, null, 'UTF-8');
    }
    return ucfirst($str);
}

function formatFrenchHotelName(?string $rawName): string
{
    $name = trim((string) $rawName);
    if ($name === '') {
        return '';
    }

    $lower = mbLower($name);
    $minorWords = ['de', 'du', 'des', 'la', 'le', 'les', 'au', 'aux', 'en', 'et', 'sur', 'a', 'à'];

    $lower = preg_replace_callback(
        "/\b([ld])['’]([^\s]+)/iu",
        static function (array $m): string {
            $prefix = mbLower($m[1]) . "'";
            $rest   = mbLower($m[2]);
            return $prefix . $rest;
        },
        $lower
    );

    $parts = preg_split('/(\s+|-)/u', $lower, -1, PREG_SPLIT_DELIM_CAPTURE);
    $isFirstWord = true;

    foreach ($parts as $idx => $token) {
        if ($token === '' || preg_match('/^(\s+|-)$/u', $token)) {
            continue;
        }

        if (preg_match("/^([ld])['’](.+)$/iu", $token, $elision)) {
            $prefix = mbLower($elision[1]) . "'";
            $rest   = $elision[2];
            $parts[$idx] = $prefix . ($isFirstWord ? mbUcfirst($rest) : mbLower($rest));
            $isFirstWord = false;
            continue;
        }

        $tokenLower = mbLower($token);
        if (!$isFirstWord && in_array($tokenLower, $minorWords, true)) {
            $parts[$idx] = $tokenLower;
        } else {
            $parts[$idx] = mbUcfirst($tokenLower);
        }
        $isFirstWord = false;
    }

    return implode('', $parts);
}

function formatHotelStars(array $row): string
{
    foreach (['etoiles', 'stars', 'nb_etoiles', 'categorie', 'classification', 'hotel_etoiles'] as $key) {
        if (!isset($row[$key]) || $row[$key] === '') {
            continue;
        }
        if (preg_match('/[1-5]/', (string) $row[$key], $m)) {
            $count = (int) $m[0];
            return str_repeat('★', max(1, min(5, $count)));
        }
    }
    return '';
}

function formatHotelFullAddressSmall(array $row): string
{
    $street = '';
    foreach (['adresse_complete', 'adresse', 'address', 'rue', 'hotel_adresse'] as $key) {
        if (!empty($row[$key]) && is_string($row[$key])) {
            $val = preg_replace('/\s+/u', ' ', trim($row[$key]));
            if ($val !== '') {
                $street = $val;
                break;
            }
        }
    }

    $cp = '';
    foreach (['code_postal', 'cp', 'postal_code', 'zip'] as $key) {
        if (!empty($row[$key]) && (is_string($row[$key]) || is_numeric($row[$key]))) {
            $val = preg_replace('/\s+/u', ' ', trim((string) $row[$key]));
            if ($val !== '') {
                $cp = $val;
                break;
            }
        }
    }

    $city = '';
    foreach (['ville', 'city', 'commune', 'localite'] as $key) {
        if (!empty($row[$key]) && is_string($row[$key])) {
            $val = preg_replace('/\s+/u', ' ', trim($row[$key]));
            if ($val !== '') {
                $city = $val;
                break;
            }
        }
    }

    $parts = [];
    if ($street !== '') {
        $parts[] = $street;
    }
    $cpCity = trim($cp . ' ' . $city);
    if ($cpCity !== '' && ($street === '' || mb_stripos($street, $cpCity) === false)) {
        $parts[] = $cpCity;
    }

    $full = preg_replace('/\s+/u', ' ', trim(implode(', ', $parts)));
    return $full !== '' ? mbLower($full) : '';
}

function formatOffreType(?string $rawOffre): string
{
    $offre = trim((string) $rawOffre);
    if ($offre === '') {
        return '';
    }

    $cleaned = preg_replace('/\bchambres?\b/iu', '', $offre);
    $cleaned = preg_replace('/\s{2,}/u', ' ', trim((string) $cleaned));
    return $cleaned !== '' ? mbUcfirst(mbLower($cleaned)) : '';
}

function formatCompactPrice($rawPrice): string
{
    $num = (float) ($rawPrice ?? 0);
    $formatted = (floor($num) == $num)
        ? number_format($num, 0, '', '')
        : rtrim(rtrim(number_format($num, 2, ',', ''), '0'), ',');
    return $formatted . '€';
}

function renderStatutBadge(string $label, string $colorClass): string
{
    $words = preg_split('/\s+/u', trim($label)) ?: [];
    $safeClass = htmlspecialchars($colorClass, ENT_QUOTES, 'UTF-8');

    $linesHtml = '';
    foreach ($words as $word) {
        if ($word === '') {
            continue;
        }
        $linesHtml .= '<span class="badge-statut-line">' . htmlspecialchars($word, ENT_QUOTES, 'UTF-8') . '</span>';
    }

    return '<span class="badge ' . $safeClass . ' badge-statut-auto">' . $linesHtml . '</span>';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0d6efd">
  <title>LaVache - Mes réservations</title>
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

    /* Masquer toute navbar externe éventuelle au profit de la navbar lavache.php */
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

    /* Champ de recherche intégré dans le navbar */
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

    /* Après 2s : chevauche partiellement ce qui dépasse à gauche sans couvrir le logo */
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

    /* Bouton sandwich et menu flottant */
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

    .wrap {
      max-width: var(--row-max);
      margin: 0 auto;
      padding: 0.65rem 0.85rem 0.85rem;
    }

    /* Carte réservation compacte (style .dash-row) */
    .dash-row {
      display: grid;
      grid-template-columns: minmax(0, 1fr) auto auto auto;
      align-items: center;
      gap: 0.45rem 0.55rem;
      background: #fff;
      border-radius: 0.85rem;
      padding: 0.5rem 0.7rem;
      margin-bottom: 0.55rem;
      min-height: 64px;
      box-shadow: 0 2px 8px rgba(0,0,0,0.05);
      border: 1px solid rgba(0,0,0,0.05);
    }
    .dash-row.is-hidden {
      display: none !important;
    }

    /* Encadré publicitaire */
    .ad-row {
      background: #fff;
      border-radius: 1rem;
      padding: 0.65rem;
      margin-bottom: 0.65rem;
      box-shadow: 0 2px 12px rgba(0,0,0,0.05);
      border: 1px dashed #0d6efd;
      text-align: center;
    }
    .ad-container {
      position: relative;
      width: 100%;
      border-radius: 0.75rem;
      overflow: hidden;
      background: #f8f9fa;
    }
    .ad-image {
      width: 100%;
      height: auto;
      max-height: 180px;
      object-fit: cover;
      display: block;
      border-radius: 0.65rem;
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

    /* Colonne Hôtel élargie + étoiles + adresse complète en petites lettres */
    .col-left {
      display: flex;
      align-items: center;
      min-width: 0;
    }
    .hotel-info {
      min-width: 0;
      line-height: 1.24;
      width: 100%;
    }
    .hotel-line-1 {
      display: flex;
      align-items: center;
      gap: 0.35rem;
      min-width: 0;
    }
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
    .stars {
      font-size: 0.72rem;
      color: #ffc107;
      flex-shrink: 0;
      white-space: nowrap;
    }
    .addr {
      font-size: 0.66rem;
      color: #6c757d;
      line-height: 1.18;
      margin-top: 0.1rem;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    /* Colonne Offre & Prix compacte */
    .col-mid {
      text-align: right;
      line-height: 1.18;
      white-space: nowrap;
      width: 74px;
    }
    .type {
      font-size: 0.74rem;
      color: #dc3545;
      max-width: 74px;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .price {
      font-size: 0.92rem;
      font-weight: 600;
      color: #dc3545;
    }

    /* Colonne Statut : 1 mot = 1 ligne, 2 mots = 2e mot à la ligne */
    .col-statut {
      display: flex;
      align-items: center;
      justify-content: center;
      width: 64px;
      flex-shrink: 0;
    }
    .badge-statut-auto {
      display: inline-flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      font-weight: 400 !important;
      font-size: 0.68rem;
      line-height: 1.08;
      padding: 0.18rem 0.35rem;
      min-width: 58px;
      border-radius: 0.35rem;
      white-space: nowrap;
    }
    .badge-statut-line {
      display: block;
      white-space: nowrap;
    }

    /* Colonne Actions compacte */
    .actions {
      display: flex;
      flex-direction: column;
      align-items: stretch;
      gap: 0.18rem;
      flex-shrink: 0;
      width: 68px;
    }
    .btn-action-compact {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-weight: 400;
      font-size: 0.68rem;
      line-height: 1.05;
      padding: 0.16rem 0.32rem;
      border-radius: 0.35rem;
      white-space: nowrap;
      text-decoration: none;
    }
    .non-vendue-ligne {
      display: inline-flex;
      align-items: center;
      gap: 0.2rem;
      white-space: nowrap;
    }

    .empty {
      background: #fff;
      border-radius: 1rem;
      padding: 2rem 1rem;
      text-align: center;
      color: #6c757d;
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
        font-size: 0.86rem;
      }
      .nav-live-date {
        font-size: 0.7rem;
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
      .wrap {
        padding: 0.45rem 0.55rem 0.75rem;
      }
      .dash-row {
        padding: 0.45rem 0.55rem;
        gap: 0.35rem 0.4rem;
      }
      .hotel {
        font-size: 0.86rem;
      }
      .addr {
        font-size: 0.62rem;
      }
      .col-mid {
        width: 58px;
      }
      .type {
        font-size: 0.7rem;
        max-width: 58px;
      }
      .price {
        font-size: 0.84rem;
      }
      .col-statut {
        width: 56px;
      }
      .badge-statut-auto {
        min-width: 52px;
        font-size: 0.64rem;
        padding: 0.14rem 0.25rem;
      }
      .actions {
        width: 60px;
      }
      .btn-action-compact {
        font-size: 0.64rem;
        padding: 0.14rem 0.25rem;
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
        <span class="nav-live-sub">Clics &amp; Réservations</span>
        <span class="nav-live-date" id="navDateLine">Jeudi 3 décembre | 01:53:00</span>
      </div>

      <div class="lavache-nav-right">
        <div class="case-search" id="lavacheCaseSearch">
          <span class="search-loupe"><i class="bi bi-search"></i></span>
          <input type="search" id="searchInput" class="filter-search"
                 placeholder="Hôtel, adresse, offre, statut…" autocomplete="off">
          <button type="button" class="search-play" id="searchPlay" title="Valider">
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

  <div class="wrap">
    <?php if (isset($_GET['err'])): ?>
      <div class="alert alert-warning py-2">Action impossible : clic déjà traité ou demande invalide.</div>
    <?php endif; ?>
    <?php if (isset($_GET['ok'])): ?>
      <div class="alert alert-success py-2">Mise à jour effectuée.</div>
    <?php endif; ?>

    <div id="offersList">
      <?php if (empty($mesHotels)): ?>
        <div class="empty">Aucun hôtel rattaché à votre compte.</div>
      <?php elseif (empty($clics)): ?>
        <div class="empty">Aucun clic pour le moment.</div>
      <?php else: ?>
        <?php foreach ($clics as $c): ?>
          <?php
            $statutRaw = strtolower(trim((string) ($c['statut'] ?? '')));
            $isVendu   = in_array($statutRaw, ['vendue', 'vendu'], true);
            $isAttente = in_array($statutRaw, ['clic', 'attente', 'en attente'], true);

            $hotelFormatted = formatFrenchHotelName($c['hotel_nom'] ?? '');
            $hotelStars     = formatHotelStars($c);
            $hotelAddress   = formatHotelFullAddressSmall($c);
            $offreFormatted = formatOffreType($c['type_chambre'] ?? '');
            $prixFormatted  = formatCompactPrice($c['prix'] ?? 0);

            $statutLabel = $isVendu ? 'vendue' : ($isAttente ? 'en attente clic' : 'non vendue');
            $searchBlob  = mb_strtolower(trim($hotelFormatted . ' ' . $hotelStars . ' ' . $hotelAddress . ' ' . $offreFormatted . ' ' . $prixFormatted . ' ' . $statutLabel), 'UTF-8');
          ?>
          <div class="dash-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>">
            <div class="col-left">
              <div class="hotel-info">
                <div class="hotel-line-1">
                  <span class="hotel" title="<?= htmlspecialchars($hotelFormatted, ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($hotelFormatted, ENT_QUOTES, 'UTF-8') ?>
                  </span>
                  <?php if ($hotelStars !== ''): ?>
                    <span class="stars"><?= htmlspecialchars($hotelStars, ENT_QUOTES, 'UTF-8') ?></span>
                  <?php endif; ?>
                </div>
                <?php if ($hotelAddress !== ''): ?>
                  <div class="addr" title="<?= htmlspecialchars($hotelAddress, ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($hotelAddress, ENT_QUOTES, 'UTF-8') ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <div class="col-mid">
              <div class="type" title="<?= htmlspecialchars($offreFormatted, ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($offreFormatted, ENT_QUOTES, 'UTF-8') ?>
              </div>
              <div class="price"><?= htmlspecialchars($prixFormatted, ENT_QUOTES, 'UTF-8') ?></div>
            </div>

            <div class="col-statut">
              <?php if ($isVendu): ?>
                <?= renderStatutBadge('Vendue', 'bg-success') ?>
              <?php elseif ($isAttente): ?>
                <?= renderStatutBadge('En attente', 'bg-warning text-dark') ?>
              <?php else: ?>
                <?= renderStatutBadge('Non vendue', 'bg-secondary') ?>
              <?php endif; ?>
            </div>

            <div class="actions">
              <?php if ($isAttente): ?>
                <form method="post" action="confirmer-vente.php" class="m-0"
                      onsubmit="return confirm('Confirmer que cette chambre a été vendue via LaVache ?');">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="clic_id" value="<?= (int) $c['clic_id'] ?>">
                  <input type="hidden" name="action" value="vendue">
                  <button type="submit" class="btn btn-sm btn-success btn-action-compact w-100">Vendue</button>
                </form>
                <form method="post" action="confirmer-vente.php" class="m-0"
                      onsubmit="return confirm('Marquer comme non vendue ?');">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="clic_id" value="<?= (int) $c['clic_id'] ?>">
                  <input type="hidden" name="action" value="non_vendue">
                  <button type="submit" class="btn btn-sm btn-outline-secondary btn-action-compact w-100">
                    <span class="non-vendue-ligne"><span>Non</span><span>vendue</span></span>
                  </button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
        <div id="noSearchResults" class="empty d-none">Aucun enregistrement ne correspond à votre recherche.</div>
      <?php endif; ?>
    </div>

    <?php if (!empty($mesHotels) && !empty($clics)): ?>
      <p class="text-muted small mt-2 mb-0">
        <strong>Vendue</strong> = commission <strong>21€</strong> enregistrée ·
        <strong>En attente / Non vendue</strong> = pas de commission.
      </p>
    <?php endif; ?>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // Formatage de la date française : "Jeudi 3 décembre | 01:53:00"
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
      const nav = document.getElementById('lavacheMainNavbar');
      if (!nav) return;
      document.documentElement.style.setProperty('--nav-height', nav.offsetHeight + 'px');
    }

    function updateClocks() {
      const navDateEl = document.getElementById('navDateLine');
      if (navDateEl) navDateEl.textContent = getFormattedFrenchDateTime();
    }

    // 2 secondes après l'ouverture : chevauchement partiel uniquement sur ce qui dépasse à gauche
    function enablePartialSearchOverlay() {
      const searchBox = document.getElementById('lavacheCaseSearch');
      if (searchBox) {
        searchBox.classList.add('is-partial-overlay');
        syncNavHeight();
      }
    }

    syncNavHeight();
    updateClocks();
    setInterval(updateClocks, 1000);
    window.addEventListener('resize', syncNavHeight);
    window.addEventListener('load', function () {
      setTimeout(enablePartialSearchOverlay, 2000);
    });

    // Menu flottant + sous-menu Admin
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

    // Injection dynamique des publicités : 5 lignes visibles -> 1 pub -> 5 lignes visibles -> 1 pub...
    function refreshAdsLayout() {
      const list = document.getElementById('offersList');
      if (!list) return;

      list.querySelectorAll('.ad-row').forEach(ad => ad.remove());

      const visibleRows = Array.from(list.querySelectorAll('.dash-row:not(.is-hidden)'));
      const emptyMsg = document.getElementById('noSearchResults');
      if (emptyMsg) {
        emptyMsg.classList.toggle('d-none', visibleRows.length > 0);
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

    function closeEnough(a, b) {
      if (!a || !b) return false;
      if (a === b) return true;
      if (a.includes(b) || b.includes(a)) return true;
      const minLen = Math.min(a.length, b.length);
      if (minLen >= 4 && (a.startsWith(b.slice(0, minLen)) || b.startsWith(a.slice(0, minLen)))) {
        return true;
      }
      if (Math.abs(a.length - b.length) > 2) return false;
      const m = a.length, n = b.length;
      const dp = Array.from({ length: m + 1 }, () => new Array(n + 1).fill(0));
      for (let i = 0; i <= m; i++) dp[i][0] = i;
      for (let j = 0; j <= n; j++) dp[0][j] = j;
      for (let i = 1; i <= m; i++) {
        for (let j = 1; j <= n; j++) {
          const cost = a[i - 1] === b[j - 1] ? 0 : 1;
          dp[i][j] = Math.min(
            dp[i - 1][j] + 1,
            dp[i][j - 1] + 1,
            dp[i - 1][j - 1] + cost
          );
        }
      }
      const dist = dp[m][n];
      const maxAllowed = (a.length >= 6 && b.length >= 6) ? 2 : 1;
      return dist <= maxAllowed;
    }

    function applyFilter() {
      const q = normalize(document.getElementById('searchInput')?.value || '');
      const terms = q ? q.split(' ').filter(Boolean) : [];
      const rows = document.querySelectorAll('.dash-row');

      rows.forEach(row => {
        if (terms.length === 0) {
          row.classList.remove('is-hidden');
          return;
        }
        const hay = normalize(row.dataset.search || '');
        const words = hay.split(' ').filter(Boolean);
        const ok = terms.every(term =>
          hay.includes(term) || words.some(w => closeEnough(w, term))
        );
        row.classList.toggle('is-hidden', !ok);
      });

      refreshAdsLayout();
    }

    refreshAdsLayout();

    const searchInput = document.getElementById('searchInput');
    const searchPlay = document.getElementById('searchPlay');

    searchInput?.addEventListener('input', applyFilter);
    searchInput?.addEventListener('search', applyFilter);
    searchInput?.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        applyFilter();
      }
    });
    searchPlay?.addEventListener('click', function (e) {
      e.preventDefault();
      applyFilter();
      searchInput?.focus();
    });
  </script>
</body>
</html>