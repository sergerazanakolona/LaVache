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
        SELECT c.*, o.type_chambre, o.prix, h.nom AS hotel_nom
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
            SELECT c.*, o.type_chambre, o.prix, h.nom AS hotel_nom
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

/**
- Découpe la date en deux lignes : [date, heure]
 */
function splitResaDate(?string $rawDate): array
{
    if (!$rawDate) {
        return ['--/--/----', '--:--'];
    }
    $ts = strtotime($rawDate);
    if (!$ts) {
        $safe = htmlspecialchars($rawDate, ENT_QUOTES, 'UTF-8');
        return [$safe, ''];
    }
    return [date('d/m/Y', $ts), date('H:i', $ts)];
}

/**
- Formate un nom d'hôtel en Title Case français :
- première lettre de chaque mot en majuscule, sauf articles/prépositions courants
- (de, du, des, la, le, les, l', d', au, aux, en, et, sur) en minuscules.
 */
function formatFrenchHotelName(?string $rawName): string
{
    $name = trim((string) $rawName);
    if ($name === '') {
        return '';
    }

    $lower = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
    $minorWords = ['de', 'du', 'des', 'la', 'le', 'les', 'au', 'aux', 'en', 'et', 'sur', 'a', 'à'];

    $lower = preg_replace_callback(
        "/\b([ld])['’]([^\s]+)/iu",
        static function (array $m): string {
            $prefix = (function_exists('mb_strtolower') ? mb_strtolower($m[1], 'UTF-8') : strtolower($m[1])) . "'";
            $rest   = function_exists('mb_strtolower') ? mb_strtolower($m[2], 'UTF-8') : strtolower($m[2]);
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
            $prefix = (function_exists('mb_strtolower') ? mb_strtolower($elision[1], 'UTF-8') : strtolower($elision[1])) . "'";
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

/**
- Découpe le nom d'hôtel en 2 lignes maximum de 21 caractères chacune,
- sans couper les mots et en supprimant l'excédent si le nom est trop long.
 */
function splitHotelNameTwoLines(string $formattedName, int $maxPerLine = 21): array
{
    $clean = preg_replace('/\s+/u', ' ', trim($formattedName));
    if ($clean === '') {
        return ['', ''];
    }

    $words = explode(' ', $clean);
    $line1 = '';
    $line2 = '';
    $currentLine = 1;

    foreach ($words as $word) {
        $wordLen = mbLen($word);

        if ($currentLine === 1) {
            if ($line1 === '') {
                if ($wordLen <= $maxPerLine) {
                    $line1 = $word;
                } else {
                    break;
                }
            } else {
                $candidate = $line1 . ' ' . $word;
                if (mbLen($candidate) <= $maxPerLine) {
                    $line1 = $candidate;
                } else {
                    $currentLine = 2;
                    if ($wordLen <= $maxPerLine) {
                        $line2 = $word;
                    } else {
                        break;
                    }
                }
            }
        } else {
            $candidate = ($line2 === '') ? $word : ($line2 . ' ' . $word);
            if (mbLen($candidate) <= $maxPerLine) {
                $line2 = $candidate;
            } else {
                break;
            }
        }
    }

    return [$line1, $line2];
}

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

/**
- Supprime le mot "chambre" (insensible à la casse) pour ne garder que le type d'offre.
 */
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

/**
- Formate le prix avec € collé sans espace : ex. 180€
 */
function formatCompactPrice($rawPrice): string
{
    $num = (float) ($rawPrice ?? 0);
    $formatted = (floor($num) == $num)
        ? number_format($num, 0, '', '')
        : rtrim(rtrim(number_format($num, 2, ',', ''), '0'), ',');
    return $formatted . '€';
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
      --row-max: 1140px;
      --nav-height: 44px;
    }
    body {
      background-color: #e9ecef;
      min-height: 100vh;
      min-height: 100dvh;
      padding-bottom: calc(1rem + env(safe-area-inset-bottom));
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }
    .navbar {
      padding-top: max(0.35rem, env(safe-area-inset-top));
      z-index: 1030;
    }
    /* Masquer uniquement le bouton sandwich de nav.php */
    .navbar .navbar-toggler {
      display: none !important;
    }

    .resa-list {
      max-width: var(--row-max);
      margin: 0 auto;
    }

    /* Toolbar harmonisée avec utilisateur.php */
    .toolbar {
      position: sticky;
      top: var(--nav-height);
      z-index: 1020;
      display: flex;
      flex-wrap: nowrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem 0.65rem;
      margin-bottom: 1rem;
      padding: 0.7rem 0.8rem;
      background: #e8f1ff;
      border-radius: 1rem;
      border: 1px solid #c5d9f7;
      box-shadow: 0 4px 14px rgba(0,0,0,0.08);
    }
    .toolbar-left {
      display: flex;
      align-items: center;
      gap: 0.65rem;
      min-width: 0;
    }
    .toolbar-logo {
      width: 48px;
      height: 48px;
      object-fit: contain;
      border-radius: 0.65rem;
      background: #fff;
      border: 1px solid #dee2e6;
      padding: 4px;
      flex-shrink: 0;
    }
    .toolbar-title {
      font-size: 1.05rem;
      line-height: 1.2;
      min-width: 0;
    }
    .toolbar-title-sub {
      font-weight: 700;
      color: #dc3545;
      font-variant: small-caps;
      letter-spacing: 0.03em;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .toolbar-title span {
      display: block;
      margin-top: 0.2rem;
      font-size: 0.78rem;
      font-weight: 500;
      color: #6c757d;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
    }
    .toolbar-right {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      flex-shrink: 0;
    }
    .case-search {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      min-height: 42px;
      padding: 0.3rem 0.45rem;
      border-radius: 0.6rem;
      border: 1px solid #dee2e6;
      background: #fff;
      flex-shrink: 0;
    }
    .search-loupe {
      color: #6c757d;
      font-size: 1.05rem;
    }
    .filter-search {
      border: 1px solid #dee2e6;
      border-radius: 0.45rem;
      background: #f8f9fa;
      font-size: 0.85rem;
      min-height: 34px;
      padding: 0 0.65rem;
      width: 180px;
      max-width: 48vw;
    }
    .filter-search:focus {
      outline: none;
      border-color: #0d6efd;
      background: #fff;
    }
    .search-play {
      width: 34px;
      height: 34px;
      border: none;
      border-radius: 0.45rem;
      background: #198754;
      color: #fff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      font-size: 1.05rem;
    }

    /* Bouton sandwich et menu flottant transparent avec fin contour */
    .toolbar-menu-wrap {
      position: relative;
      flex-shrink: 0;
    }
    .toolbar-toggler {
      width: 34px;
      height: 34px;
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

    .resa-row.is-hidden {
      display: none !important;
    }

    .resa-table {
      width: 100%;
      border-collapse: collapse;
      background: #ffffff;
    }

    .resa-table th,
    .resa-table td {
      padding: 0.32rem 0.5rem;
      border-bottom: 1px solid #e9ecef;
      vertical-align: middle;
    }

    .resa-table th {
      font-size: 0.78rem;
      font-weight: 700;
      color: #212529;
      background-color: #f1f3f5;
      white-space: nowrap;
    }

    /* 1. Date : petite police sur 2 lignes */
    .col-date {
      font-size: 0.7rem;
      line-height: 1.15;
      color: #6c757d;
      white-space: nowrap;
      width: 92px;
    }

    /* 2. Hôtel : Title Case français sur 2 lignes max (21 caractères max/ligne, mots entiers) */
    .col-hotel {
      font-size: 0.85rem;
      font-weight: 500;
      line-height: 1.18;
      color: #212529;
      white-space: nowrap;
    }

    .hotel-line {
      display: block;
      white-space: nowrap;
    }

    /* 3. Offre : sans le mot "chambre", largeur maîtrisée */
    .col-offre {
      font-size: 0.84rem;
      color: #212529;
      max-width: 115px;
      width: 115px;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    /* 4. Prix : € collé sans espace (ex. 180€), largeur maîtrisée */
    .col-prix {
      font-size: 0.86rem;
      font-weight: 600;
      color: #212529;
      white-space: nowrap;
      text-align: right;
      width: 68px;
      min-width: 68px;
      max-width: 68px;
    }

    /* 5. Statut : "En attente" sur 2 lignes, police normale sans gras */
    .col-statut {
      text-align: center;
      width: 90px;
    }

    .badge-attente-2l {
      display: inline-flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      font-weight: 400 !important;
      font-size: 0.7rem;
      line-height: 1.1;
      padding: 0.18rem 0.45rem;
      min-width: 72px;
      border-radius: 0.3rem;
    }

    /* 6. Actions : boutons empilés verticalement ("Non vendue" sous "Vendue"), gabarit compact */
    .col-actions {
      white-space: nowrap;
      width: 84px;
    }

    .actions-stack {
      display: inline-flex;
      flex-direction: column;
      align-items: stretch;
      gap: 0.18rem;
    }

    .btn-action-compact {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-weight: 400;
      font-size: 0.7rem;
      line-height: 1.05;
      padding: 0.14rem 0.45rem;
      min-width: 72px;
      border-radius: 0.3rem;
      white-space: nowrap;
    }

    .non-vendue-ligne {
      display: inline-flex;
      align-items: center;
      gap: 0.22rem;
      white-space: nowrap;
    }

    @media (max-width: 600px) {
      .toolbar-logo {
        width: 36px;
        height: 36px;
      }
      .toolbar-title {
        font-size: 0.88rem;
      }
      .filter-search {
        width: 112px;
        font-size: 0.76rem;
        padding: 0 0.4rem;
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

  <?php require_once __DIR__ . '/nav.php'; ?>

  <div class="container py-3 resa-list">
    <div class="toolbar">
      <div class="toolbar-left">
        <img src="vache.png" alt="LaVache" class="toolbar-logo">
        <div class="toolbar-title">
          <div class="toolbar-title-sub">Clics &amp; réservations</div>
          <span id="resaCountLine"><?= $nbClics ?> enregistrement(s)</span>
        </div>
      </div>

      <div class="toolbar-right">
        <div class="case-search">
          <span class="search-loupe"><i class="bi bi-search"></i></span>
          <input type="search" id="searchInput" class="filter-search"
                 placeholder="Hôtel, offre, statut…" autocomplete="off">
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

    <?php if (isset($_GET['ok'])): ?>
      <div class="alert alert-success py-2">Mise à jour effectuée.</div>
    <?php endif; ?>

    <?php if (empty($mesHotels)): ?>
      <div class="alert alert-warning">Aucun hôtel rattaché à votre compte.</div>
    <?php elseif (empty($clics)): ?>
      <div class="alert alert-info">Aucun clic pour le moment.</div>
    <?php else: ?>

      <div class="card shadow-sm">
        <div class="card-body p-0 table-responsive">
          <table class="resa-table">
            <thead>
              <tr>
                <th class="col-date">Date</th>
                <th>Hôtel</th>
                <th class="col-offre">Offre</th>
                <th class="col-prix">Prix</th>
                <th class="col-statut">Statut</th>
                <th class="col-actions">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($clics as $c): ?>
                <?php
                  $statutRaw = strtolower(trim((string) ($c['statut'] ?? '')));
                  $isVendu   = in_array($statutRaw, ['vendue', 'vendu'], true);
                  $isAttente = in_array($statutRaw, ['clic', 'attente', 'en attente'], true);

                  [$dateJour, $dateHeure] = splitResaDate($c['created_at'] ?? null);
                  $hotelFormatted = formatFrenchHotelName($c['hotel_nom'] ?? '');
                  [$hotelLine1, $hotelLine2] = splitHotelNameTwoLines($hotelFormatted, 21);
                  $offreFormatted = formatOffreType($c['type_chambre'] ?? '');
                  $prixFormatted  = formatCompactPrice($c['prix'] ?? 0);

                  $statutLabel = $isVendu ? 'vendue' : ($isAttente ? 'en attente clic' : 'non vendue');
                  $searchBlob  = mb_strtolower(trim($dateJour . ' ' . $dateHeure . ' ' . $hotelFormatted . ' ' . $offreFormatted . ' ' . $prixFormatted . ' ' . $statutLabel), 'UTF-8');
                ?>
                <tr class="resa-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>">
                  <td class="col-date">
                    <div><?= htmlspecialchars($dateJour, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php if ($dateHeure !== ''): ?>
                      <div><?= htmlspecialchars($dateHeure, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                  </td>

                  <td class="col-hotel" title="<?= htmlspecialchars($hotelFormatted, ENT_QUOTES, 'UTF-8') ?>">
                    <span class="hotel-line"><?= htmlspecialchars($hotelLine1, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if ($hotelLine2 !== ''): ?>
                      <span class="hotel-line"><?= htmlspecialchars($hotelLine2, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                  </td>

                  <td class="col-offre" title="<?= htmlspecialchars($offreFormatted, ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($offreFormatted, ENT_QUOTES, 'UTF-8') ?>
                  </td>

                  <td class="col-prix">
                    <?= htmlspecialchars($prixFormatted, ENT_QUOTES, 'UTF-8') ?>
                  </td>

                  <td class="col-statut">
                    <?php if ($isVendu): ?>
                      <span class="badge bg-success badge-attente-2l">Vendue</span>
                    <?php elseif ($isAttente): ?>
                      <span class="badge bg-warning text-dark badge-attente-2l">
                        <span>En</span>
                        <span>attente</span>
                      </span>
                    <?php else: ?>
                      <span class="badge bg-secondary badge-attente-2l">
                        <span class="non-vendue-ligne">
                          <span>Non</span>
                          <span>vendue</span>
                        </span>
                      </span>
                    <?php endif; ?>
                  </td>

                  <td class="col-actions">
                    <?php if ($isAttente): ?>
                      <div class="actions-stack">
                        <a href="confirmer-vente.php?clic_id=<?= (int) $c['id'] ?>&amp;action=vendue"
                           class="btn btn-sm btn-success btn-action-compact"
                           onclick="return confirm('Confirmer que cette chambre a été vendue via LaVache ?');">
                          Vendue
                        </a>
                        <a href="confirmer-vente.php?clic_id=<?= (int) $c['id'] ?>&amp;action=non_vendue"
                           class="btn btn-sm btn-outline-secondary btn-action-compact"
                           onclick="return confirm('Marquer comme non vendue ?');">
                          <span class="non-vendue-ligne">
                            <span>Non</span>
                            <span>vendue</span>
                          </span>
                        </a>
                      </div>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <p class="text-muted small mt-2 mb-0">
        <strong>Vendue</strong> = commission <strong>21€</strong> enregistrée ·
        <strong>En attente / Non vendue</strong> = pas de commission.
      </p>

    <?php endif; ?>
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
          dp[i][j] = Math.min(dp[i - 1][j] + 1, dp[i][j - 1] + 1, dp[i - 1][j - 1] + cost);
        }
      }
      return dp[m][n] <= (a.length >= 6 ? 2 : 1);
    }

    function textMatch(hay, query) {
      const h = normalize(hay);
      const q = normalize(query);
      if (!q) return true;
      if (h.includes(q)) return true;
      const words = h.split(' ').filter(Boolean);
      const qParts = q.split(' ').filter(Boolean);
      return qParts.every(part =>
        words.some(w => closeEnough(w, part) || w.includes(part) || part.includes(w))
      );
    }

    function applySearch() {
      const q = (document.getElementById('searchInput')?.value || '').trim();
      let visible = 0;
      document.querySelectorAll('.resa-row').forEach(row => {
        const ok = textMatch(row.dataset.search || '', q);
        row.classList.toggle('is-hidden', !ok);
        if (ok) visible++;
      });
      const countLine = document.getElementById('resaCountLine');
      if (countLine) {
        countLine.textContent = visible + ' enregistrement(s)';
      }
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