<?php
// =============================================
// utilisateur.php
// Splash vache.png + vache.mp3
// Recherche souple : familial → Familiale
// =============================================

session_start();
$isLoggedIn = !empty($_SESSION['user_id']);
$userRole = strtolower((string) ($_SESSION['user_role'] ?? $_SESSION['role'] ?? ''));
$isAdmin = ($userRole === 'admin');
$userLabel = trim((string) ($_SESSION['user_name'] ?? $_SESSION['username'] ?? $_SESSION['email'] ?? ''));
if ($userLabel === '' && $isLoggedIn) {
    $userLabel = $isAdmin ? 'Admin' : 'Compte';
}
require_once 'config.php';

$sql = "SELECT o.*, h.nom, h.etoiles, h.adresse, h.code_postal, h.ville,
               h.telephone, h.email, h.logo, h.url
        FROM offres o
        JOIN hotels h ON o.hotel_id = h.id
        WHERE o.statut = 'active'
        ORDER BY o.created_at DESC";
$stmt = $pdo->query($sql);
$offres = $stmt->fetchAll();
$nbOffres = count($offres);

$shareBase = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
           . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
           . '/lavache/utilisateur.php';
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
      --nav-height: 44px;
    }
    body {
      background: #e9ecef;
      min-height: 100vh;
      min-height: 100dvh;
      padding-bottom: calc(1rem + env(safe-area-inset-bottom));
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }
    .navbar {
      padding-top: max(0.35rem, env(safe-area-inset-top));
      z-index: 1030;
    }
    .navbar .navbar-brand,
    .navbar .nav-link,
    .navbar .dropdown-item {
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      font-variant: normal;
      font-variant-caps: normal;
      text-transform: none;
      letter-spacing: normal;
    }
    /* Masquer uniquement le bouton sandwich de nav.php */
    .navbar .navbar-toggler {
      display: none !important;
    }

    .wrap {
      max-width: var(--row-max);
      margin: 0 auto;
      padding: 0.85rem;
    }
    /* Encadré bleu de la barre d'outils */
    .toolbar {
      position: sticky;
      top: var(--nav-height);
      z-index: 1020;
      display: flex;
      flex-wrap: nowrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.4rem;
      margin-bottom: 1rem;
      padding: 0.5rem 0.6rem;
      background: #e8f1ff;
      border-radius: 1rem;
      border: 1px solid #c5d9f7;
      box-shadow: 0 4px 14px rgba(0,0,0,0.08);
    }
    .toolbar-logo {
      width: 40px;
      height: 40px;
      object-fit: contain;
      border-radius: 0.55rem;
      background: #fff;
      border: 1px solid #dee2e6;
      padding: 3px;
      flex-shrink: 0;
    }
    .toolbar-title {
      font-size: 0.88rem;
      line-height: 1.15;
      min-width: 0;
      flex: 1 1 auto;
    }
    .toolbar-title-sub {
      font-weight: 700;
      color: #dc3545;
      font-variant: small-caps;
      letter-spacing: 0.02em;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .toolbar-title span {
      display: block;
      margin-top: 0.12rem;
      font-size: 0.68rem;
      font-weight: 500;
      color: #6c757d;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .case-search {
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      min-height: 32px;
      padding: 0.15rem 0.3rem;
      border-radius: 0.55rem;
      border: 1px solid #dee2e6;
      background: #fff;
      flex-shrink: 0;
    }
    .search-loupe {
      color: #6c757d;
      font-size: 0.85rem;
      line-height: 1;
      flex-shrink: 0;
    }
    .filter-search {
      border: 1px solid #dee2e6;
      border-radius: 0.4rem;
      background: #f8f9fa;
      font-size: 0.78rem;
      min-height: 26px;
      padding: 0 0.4rem;
      width: 139px;
      min-width: 85px;
    }
    .filter-search:focus {
      outline: none;
      border-color: #0d6efd;
      background: #fff;
    }
    .search-play {
      width: 26px;
      height: 26px;
      border: none;
      border-radius: 0.4rem;
      background: #198754;
      color: #fff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      font-size: 0.85rem;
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
      background: rgba(255, 255, 255, 0.78);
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

    /* Carte hôtel compacte (~3 lignes max) */
    .dash-row {
      display: grid;
      grid-template-columns: minmax(0, 1.35fr) auto auto;
      align-items: center;
      gap: 0.5rem 0.65rem;
      background: #fff;
      border-radius: 0.85rem;
      padding: 0.5rem 0.65rem;
      margin-bottom: 0.55rem;
      max-height: 84px;
      overflow: hidden;
      box-shadow: 0 2px 8px rgba(0,0,0,0.05);
      border: 1px solid rgba(0,0,0,0.05);
    }
    .dash-row.is-hidden { display: none !important; }

    /* Encadré publicitaire */
    .ad-row {
      background: #fff;
      border-radius: 1rem;
      padding: 0.75rem;
      margin-bottom: 0.75rem;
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
      background: rgba(0, 0, 0, 0.6);
      color: #fff;
      font-size: 0.65rem;
      padding: 2px 6px;
      border-radius: 4px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .col-left { display: flex; align-items: center; gap: 0.5rem; min-width: 0; }
    .logo {
      width: 38px; height: 38px; border-radius: 9px; object-fit: contain;
      background: #f1f3f5; padding: 3px; flex-shrink: 0;
    }
    .hotel-info { min-width: 0; line-height: 1.25; }
    .hotel-line-1 { display: flex; align-items: center; gap: 0.35rem; min-width: 0; }
    .hotel {
      font-size: 0.92rem;
      font-weight: 400;
      color: #000;
      text-transform: lowercase;
      font-variant: small-caps;
      letter-spacing: 0.03em;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .stars { font-size: 0.7rem; color: #ffc107; flex-shrink: 0; }
    .addr {
      font-size: 0.72rem; color: #6c757d;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .col-mid { text-align: right; line-height: 1.2; white-space: nowrap; }
    .type {
      font-size: 0.74rem;
      color: #dc3545;
      max-width: 110px;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .price {
      font-size: 0.98rem;
      font-weight: 400;
      color: #dc3545;
    }
    .actions { display: flex; align-items: center; gap: 0.3rem; flex-shrink: 0; }
    .act {
      display: inline-flex; align-items: center; justify-content: center;
      border: none; border-radius: 0.5rem; background: #f1f3f5; color: #212529;
      text-decoration: none; width: 32px; height: 32px; font-size: 0.9rem; cursor: pointer;
    }
    .act-book {
      width: auto; padding: 0 0.55rem; height: 32px;
      background: #198754; color: #fff; font-size: 0.78rem; font-weight: 600;
      gap: 0.25rem; white-space: nowrap; border: 1px solid #157347;
    }
    .act-book:hover, .act-book:focus {
      background: #157347; color: #fff;
    }
    .act-eye { background: #e7f1ff; color: #0d6efd; }
    .act.is-off { opacity: 0.35; pointer-events: none; }
    .empty {
      background: #fff; border-radius: 1rem; padding: 2rem 1rem;
      text-align: center; color: #6c757d;
    }

    /* Modale compacte */
    .modal-compact .modal-dialog {
      max-width: 270px;
      margin: 0.75rem auto;
    }
    .modal-compact .modal-content {
      border-radius: 0.85rem;
      box-shadow: 0 8px 24px rgba(0,0,0,0.22);
      background-color: #ffffff;
      color: #111;
    }
    .modal-compact .modal-header {
      padding: 0.45rem 0.7rem 0.15rem;
      align-items: center;
    }
    .modal-compact .modal-date {
      font-size: 0.68rem;
      color: #212529;
      font-weight: 500;
      font-variant-numeric: tabular-nums;
    }
    .modal-compact .btn-close {
      font-size: 0.6rem;
      padding: 0.3rem;
    }
    .modal-compact .modal-body {
      padding: 0.25rem 0.7rem 0.55rem;
      text-align: center;
      line-height: 1.25;
    }
    .modal-compact .modal-hotel-line {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.3rem;
      flex-wrap: wrap;
    }
    .modal-compact .modal-hotel {
      font-size: 0.88rem;
      font-weight: 500;
      color: #000;
      text-transform: lowercase;
      font-variant: small-caps;
      letter-spacing: 0.03em;
    }
    .modal-compact .modal-addr {
      font-size: 0.69rem;
      color: #212529;
      margin-top: 0.15rem;
    }
    .modal-compact .modal-room-price {
      margin-top: 0.35rem;
      font-size: 0.78rem;
      color: #b02a37;
      font-weight: 500;
    }
    .modal-compact .modal-price {
      font-size: 1.02rem;
      font-weight: 500;
      color: #b02a37;
      margin-left: 0.25rem;
    }
    .modal-compact .modal-actions {
      display: flex;
      justify-content: center;
      gap: 0.45rem;
      margin: 0.45rem 0;
    }
    .modal-compact .modal-code {
      font-size: 0.7rem;
      color: #111;
    }
    .modal-compact .modal-direct {
      font-size: 0.66rem;
      color: #212529;
      margin-top: 0.15rem;
      margin-bottom: 0.5rem;
    }

    #splash {
      position: fixed; inset: 0; z-index: 9999; background: #0d6efd;
      display: flex; align-items: center; justify-content: center;
      transition: opacity 0.45s ease, visibility 0.45s ease;
    }
    #splash.hide { opacity: 0; visibility: hidden; pointer-events: none; }
    .splash-logo {
      width: 80px; height: 80px; object-fit: contain; border-radius: 20px;
      background: #fff; padding: 10px; animation: splashGrow 2.5s ease-out forwards;
    }
    @keyframes splashGrow {
      from { transform: scale(0.55); opacity: 0.85; }
      to   { transform: scale(1.4); opacity: 1; }
    }
    @media (max-width: 576px) {
      .toolbar {
        padding: 0.42rem 0.48rem;
        gap: 0.3rem;
      }
      .toolbar-logo {
        width: 30px;
        height: 30px;
      }
      .toolbar-title {
        font-size: 0.76rem;
      }
      .toolbar-title span {
        font-size: 0.6rem;
      }
      .filter-search {
        width: 97px;
        font-size: 0.72rem;
        padding: 0 0.32rem;
      }
      .search-play,
      .toolbar-toggler {
        width: 28px;
        height: 28px;
      }
      .toolbar-menu-item,
      .toolbar-menu-link {
        padding: 0.28rem 0.48rem;
        font-size: 0.83rem;
      }
      .dash-row {
        grid-template-columns: minmax(0, 1fr) auto auto;
        padding: 0.45rem 0.55rem;
        gap: 0.4rem;
      }
      .act-secondary { display: none; }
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

  <?php require_once 'nav.php'; ?>

  <div class="wrap">
    <div class="toolbar">
      <img src="vache.png" alt="LaVache" class="toolbar-logo">
      <div class="toolbar-title">
        <div class="toolbar-title-sub">Today's Hotels &amp; Rooms</div>
        <span id="headDateLine">— | 00:00:00</span>
      </div>

      <div class="case-search">
        <span class="search-loupe"><i class="bi bi-search"></i></span>
        <input type="search" id="searchInput" class="filter-search"
               placeholder="Ville, CP, hôtel…" autocomplete="off">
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

    <?php if (empty($offres)): ?>
      <div class="empty">Aucune offre disponible pour le moment.</div>
    <?php else: ?>
      <?php foreach ($offres as $index => $o): ?>
        <?php
          $nom     = (string) ($o['nom'] ?? '');
          $etoiles = max(0, min(5, (int) ($o['etoiles'] ?? 0)));
          $adr     = trim((string) ($o['adresse'] ?? ''));
          $cp      = trim((string) ($o['code_postal'] ?? ''));
          $ville   = trim((string) ($o['ville'] ?? ''));
          $type    = (string) ($o['type_chambre'] ?? '');
          $prix    = (float) ($o['prix'] ?? 0);
          $tel     = preg_replace('/[^0-9+]/', '', (string) ($o['telephone'] ?? ''));
          $email   = trim((string) ($o['email'] ?? ''));
          $logo    = trim((string) ($o['logo'] ?? ''));
          $url     = trim((string) ($o['url'] ?? ''));

          $addrLine = $adr;
          if ($cp !== '' || $ville !== '') {
              $addrLine .= ($addrLine !== '' ? ', ' : '') . trim($cp . ' ' . $ville);
          }

          $codePromo = 'LAVACHE-' . strtoupper(substr(md5((string) ($o['id'] ?? $index)), 0, 6));
          $shareText = "Offre LaVache : {$nom} — {$type} à " . number_format($prix, 2, ',', ' ') . " €";
          $shareUrl  = $shareBase . '?offre=' . urlencode((string) ($o['id'] ?? $index));
          $searchBlob = mb_strtolower(trim($nom . ' ' . $adr . ' ' . $cp . ' ' . $ville . ' ' . $type), 'UTF-8');
        ?>
        <div class="dash-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>">
          <div class="col-left">
            <img src="<?= htmlspecialchars($logo !== '' ? $logo : 'vache.png', ENT_QUOTES, 'UTF-8') ?>"
                 alt="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>" class="logo">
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
                    class="act act-book btn-open-booking"
                    data-bs-toggle="modal"
                    data-bs-target="#modalBooking"
                    data-hotel="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
                    data-etoiles="<?= $etoiles ?>"
                    data-addr="<?= htmlspecialchars($addrLine, ENT_QUOTES, 'UTF-8') ?>"
                    data-type="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"
                    data-price="<?= htmlspecialchars(number_format($prix, 2, ',', ' ') . ' €', ENT_QUOTES, 'UTF-8') ?>"
                    data-code="<?= htmlspecialchars($codePromo, ENT_QUOTES, 'UTF-8') ?>"
                    data-url="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>">
              réserver
            </button>

            <button type="button"
                    class="act act-eye btn-open-booking"
                    title="Détails"
                    data-bs-toggle="modal"
                    data-bs-target="#modalBooking"
                    data-hotel="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
                    data-etoiles="<?= $etoiles ?>"
                    data-addr="<?= htmlspecialchars($addrLine, ENT_QUOTES, 'UTF-8') ?>"
                    data-type="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"
                    data-price="<?= htmlspecialchars(number_format($prix, 2, ',', ' ') . ' €', ENT_QUOTES, 'UTF-8') ?>"
                    data-code="<?= htmlspecialchars($codePromo, ENT_QUOTES, 'UTF-8') ?>"
                    data-url="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>">
              <i class="bi bi-eye"></i>
            </button>

            <a href="https://wa.me/?text=<?= urlencode($shareText . ' ' . $shareUrl) ?>"
               target="_blank" rel="noopener"
               class="act act-secondary" title="Partager">
              <i class="bi bi-share"></i>
            </a>

            <a href="<?= $tel !== '' ? 'tel:' . htmlspecialchars($tel, ENT_QUOTES, 'UTF-8') : '#' ?>"
               class="act act-secondary <?= $tel === '' ? 'is-off' : '' ?>"
               title="Appeler">
              <i class="bi bi-telephone"></i>
            </a>

            <a href="<?= $email !== '' ? 'mailto:' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') : '#' ?>"
               class="act act-secondary <?= $email === '' ? 'is-off' : '' ?>"
               title="Envoyer un e-mail">
              <i class="bi bi-envelope"></i>
            </a>
          </div>
        </div>

        <?php if (($index + 1) % 5 === 0 && ($index + 1) < $nbOffres): ?>
          <div class="ad-row">
            <div class="ad-container">
              <span class="ad-badge">Publicité</span>
              <img src="pub.jpg" alt="Publicité" class="ad-image">
            </div>
          </div>
        <?php endif; ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- Modale compacte -->
  <div class="modal fade modal-compact" id="modalBooking" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header border-0">
          <span class="modal-date" id="mDate">—</span>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <div class="modal-hotel-line">
            <span class="modal-hotel" id="mHotel"></span>
            <span class="stars" id="mStars"></span>
          </div>
          <div class="modal-addr" id="mAddr"></div>
          <div class="modal-room-price">
            <span id="mType"></span>
            <span class="modal-price" id="mPrice"></span>
          </div>
          <div class="modal-actions">
            <a id="mDirectLink" href="#" target="_blank" rel="noopener" class="btn btn-sm btn-success">
              Réserver en direct
            </a>
          </div>
          <div class="modal-code">Code : <strong id="mCode"></strong></div>
          <div class="modal-direct">Tarif dernière minute valable aujourd'hui</div>
        </div>
      </div>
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

    // Horloge dans la barre d'outils
    function updateDateLine() {
      const el = document.getElementById('headDateLine');
      if (!el) return;
      const now = new Date();
      const dateStr = now.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' });
      const timeStr = now.toLocaleTimeString('fr-FR', { hour12: false });
      el.textContent = dateStr.charAt(0).toUpperCase() + dateStr.slice(1) + ' | ' + timeStr;
    }
    updateDateLine();
    setInterval(updateDateLine, 1000);

    // Splash + audio
    window.addEventListener('load', function () {
      const splash = document.getElementById('splash');
      const audio = document.getElementById('vacheAudio');
      if (audio) {
        audio.play().catch(function () {});
      }
      setTimeout(function () {
        if (splash) splash.classList.add('hide');
      }, 1500);
    });

    // Menu flottant + sous-menu Admin
    const menuToggle = document.getElementById('toolbarMenuToggle');
    const menuPanel = document.getElementById('toolbarMenuPanel');
    const adminToggle = document.getElementById('adminSubmenuToggle');
    const adminSubmenu = document.getElementById('adminSubmenu');

    menuToggle?.addEventListener('click', function (e) {
      e.stopPropagation();
      const isOpen = menuPanel.classList.toggle('is-open');
      menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    adminToggle?.addEventListener('click', function (e) {
      e.stopPropagation();
      const isOpen = adminSubmenu.classList.toggle('is-open');
      adminToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    document.addEventListener('click', function (e) {
      if (!document.getElementById('toolbarMenuWrap')?.contains(e.target)) {
        menuPanel?.classList.remove('is-open');
        menuToggle?.setAttribute('aria-expanded', 'false');
      }
    });

    // Recherche souple (sans accents, gère "familial" -> "familiale")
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
      const raw = normalize(document.getElementById('searchInput')?.value || '');
      const terms = raw.split(' ').filter(Boolean).map(t => t === 'familial' ? 'familiale' : t);
      document.querySelectorAll('.dash-row').forEach(row => {
        const hay = normalize(row.dataset.search || '');
        const ok = terms.length === 0 || terms.every(part => hay.includes(part));
        row.classList.toggle('is-hidden', !ok);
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

    // Modale de réservation
    document.querySelectorAll('.btn-open-booking').forEach(btn => {
      btn.addEventListener('click', function () {
        const starsCount = parseInt(btn.dataset.etoiles || '0', 10);
        const now = new Date();
        document.getElementById('mDate').textContent =
          now.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' });
        document.getElementById('mHotel').textContent = btn.dataset.hotel || '';
        document.getElementById('mStars').textContent = starsCount > 0 ? '★'.repeat(starsCount) : '';
        document.getElementById('mAddr').textContent = btn.dataset.addr || '';
        document.getElementById('mType').textContent = btn.dataset.type || '';
        document.getElementById('mPrice').textContent = btn.dataset.price || '';
        document.getElementById('mCode').textContent = btn.dataset.code || '';

        const directLink = document.getElementById('mDirectLink');
        if (btn.dataset.url) {
          directLink.href = btn.dataset.url;
          directLink.classList.remove('disabled');
        } else {
          directLink.href = '#';
          directLink.classList.add('disabled');
        }
      });
    });
  </script>
</body>
</html>