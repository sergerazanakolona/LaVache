<?php
// =============================================
// admin.php - Administration LaVache
// =============================================

require_once 'auth.php';
requireRole('admin');
require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLoggedIn = !empty($_SESSION['user_id']);
$userRole   = strtolower((string) ($_SESSION['user_role'] ?? $_SESSION['role'] ?? ''));
$isAdmin    = ($userRole === 'admin');
$userLabel  = trim((string) ($_SESSION['user_name'] ?? $_SESSION['username'] ?? $_SESSION['email'] ?? ''));
if ($userLabel === '' && $isLoggedIn) {
    $userLabel = $isAdmin ? 'Admin' : 'Compte';
}
$connectedLabel = trim((string) ($_SESSION['user_nom'] ?? $_SESSION['nom'] ?? $userLabel ?: 'Admin'));

$nbHotels       = (int) $pdo->query("SELECT COUNT(*) FROM hotels")->fetchColumn();
$nbOffres       = (int) $pdo->query("SELECT COUNT(*) FROM offres WHERE statut = 'active'")->fetchColumn();
$nbUsers        = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$nbReservations = (int) $pdo->query("SELECT COUNT(*) FROM reservations WHERE DATE(date_reservation) = CURDATE()")->fetchColumn();

$offreCols = [];
try {
    foreach ($pdo->query("SHOW COLUMNS FROM offres")->fetchAll() as $col) {
        $offreCols[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $offreCols = [];
}

$orderBy = !empty($offreCols['created_at']) ? "o.created_at DESC, o.id DESC" : "o.id DESC";

$stmt = $pdo->query("
    SELECT o.*, h.nom, h.etoiles, h.adresse, h.code_postal, h.ville, h.logo
    FROM offres o
    JOIN hotels h ON o.hotel_id = h.id
    ORDER BY {$orderBy}
");
$dernieresOffres = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>LaVache - Administration</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --row-max: 1400px;
      --nav-height: 44px;
    }
    body {
      background-color: #f0f2f5;
      margin: 0;
    }
    .navbar {
      padding-top: max(0.35rem, env(safe-area-inset-top));
      z-index: 1030;
    }
    /* Masquer uniquement le bouton sandwich de nav.php */
    .navbar .navbar-toggler {
      display: none !important;
    }

    .sidebar {
      width: 240px;
      min-height: calc(100vh - 56px);
      background: #0d6efd;
      flex-shrink: 0;
    }
    .sidebar .nav-link {
      color: rgba(255,255,255,0.85);
      border-radius: 0.5rem;
      margin-bottom: 0.25rem;
    }
    .sidebar .nav-link:hover,
    .sidebar .nav-link.active {
      background: rgba(255,255,255,0.15);
      color: #fff;
    }

    .logo-admin {
      width: 36px;
      height: 36px;
      object-fit: contain;
    }

    /* 4 cases stats compactes sur une même ligne */
    .stats-strip {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 0.4rem;
      margin-bottom: 0.85rem;
    }
    .stat-mini {
      background: #ffffff;
      border-radius: 0.65rem;
      padding: 0.38rem 0.5rem;
      box-shadow: 0 2px 6px rgba(0,0,0,0.05);
      border: 1px solid rgba(0,0,0,0.06);
      min-width: 0;
      text-align: center;
      line-height: 1.15;
    }
    .stat-mini-label {
      font-size: 0.66rem;
      color: #6c757d;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .stat-mini-val {
      font-size: 0.98rem;
      font-weight: 700;
      color: #111827;
      margin-top: 0.12rem;
      font-variant-numeric: tabular-nums;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.25rem;
    }

    /* Toolbar figée en haut au scroll */
    .offers-sticky-bar {
      position: sticky;
      top: var(--nav-height);
      z-index: 1020;
      display: flex;
      flex-wrap: nowrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem 0.75rem;
      margin-bottom: 0.75rem;
      padding: 0.45rem 0.65rem;
      background: #e8f1ff;
      border-radius: 0.75rem;
      border: 1px solid #c5d9f7;
      box-shadow: 0 3px 10px rgba(0,0,0,0.07);
    }
    .offers-bar-left {
      display: inline-flex;
      align-items: center;
      gap: 0.55rem;
      min-width: 0;
      flex: 1 1 auto;
    }
    .offers-bar-logo {
      width: 38px;
      height: 38px;
      object-fit: contain;
      border-radius: 0.5rem;
      background: #fff;
      border: 1px solid #dee2e6;
      padding: 2px;
      flex-shrink: 0;
    }
    .offers-bar-text {
      min-width: 0;
      line-height: 1.2;
      flex-shrink: 0;
    }
    .offers-bar-top-line {
      display: flex;
      align-items: center;
      gap: 0.4rem;
      white-space: nowrap;
    }
    .offers-bar-title {
      margin: 0;
      font-size: 0.94rem;
      font-weight: 700;
      color: #dc3545;
      font-variant: small-caps;
      letter-spacing: 0.02em;
      white-space: nowrap;
    }
    .offers-bar-sep {
      color: #9ca3af;
      font-size: 0.78rem;
    }
    .offers-bar-connected {
      font-size: 0.74rem;
      font-weight: 500;
      color: #374151;
      white-space: nowrap;
    }
    .offers-bar-datetime {
      display: block;
      margin-top: 0.14rem;
      font-size: 0.69rem;
      font-weight: 500;
      color: #6c757d;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
    }
    .offers-bar-divider {
      width: 1px;
      height: 26px;
      background: #c5d9f7;
      flex-shrink: 0;
    }
    .offers-bar-commissions {
      display: flex;
      flex-direction: column;
      min-width: 0;
      line-height: 1.15;
      text-decoration: none;
      padding: 0.15rem 0.35rem;
      border-radius: 0.45rem;
      transition: background-color 0.15s ease;
    }
    .offers-bar-commissions:hover,
    .offers-bar-commissions:focus {
      background: rgba(255, 255, 255, 0.7);
    }
    .commissions-title {
      font-size: 0.86rem;
      font-weight: 700;
      color: #111827;
      font-variant: small-caps;
      letter-spacing: 0.02em;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .commissions-subtitle {
      font-size: 0.68rem;
      font-weight: 400;
      color: #6c757d;
      margin-top: 0.1rem;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .offers-bar-right {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      flex-shrink: 0;
    }

    /* Barre de recherche harmonisée avec utilisateur.php */
    .case-search {
      display: inline-flex;
      align-items: center;
      gap: 0.3rem;
      min-height: 32px;
      padding: 0.15rem 0.35rem;
      border-radius: 0.55rem;
      border: 1px solid #dee2e6;
      background: #fff;
      flex-shrink: 0;
    }
    .search-loupe {
      color: #6c757d;
      font-size: 0.88rem;
      line-height: 1;
    }
    .filter-search {
      border: 1px solid #dee2e6;
      border-radius: 0.4rem;
      background: #f8f9fa;
      font-size: 0.78rem;
      min-height: 26px;
      padding: 0 0.45rem;
      width: 145px;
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

    /* Cartes compactes type utilisateur.php */
    .dash-row {
      display: grid;
      grid-template-columns: minmax(0, 1.4fr) auto auto;
      align-items: center;
      gap: 0.5rem 0.75rem;
      background: #fff;
      border-radius: 0.85rem;
      padding: 0.55rem 0.75rem;
      margin-bottom: 0.55rem;
      box-shadow: 0 2px 8px rgba(0,0,0,0.05);
      border: 1px solid rgba(0,0,0,0.06);
    }
    .dash-row.is-hidden {
      display: none !important;
    }
    .col-left {
      display: flex;
      align-items: center;
      gap: 0.55rem;
      min-width: 0;
    }
    .logo {
      width: 38px;
      height: 38px;
      border-radius: 9px;
      object-fit: contain;
      background: #f1f3f5;
      padding: 3px;
      flex-shrink: 0;
    }
    .hotel-info {
      min-width: 0;
      line-height: 1.25;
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
    }
    .addr {
      font-size: 0.73rem;
      color: #6c757d;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .col-mid {
      text-align: right;
      line-height: 1.22;
      white-space: nowrap;
    }
    .type {
      font-size: 0.75rem;
      color: #dc3545;
      max-width: 150px;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .price {
      font-size: 0.98rem;
      font-weight: 600;
      color: #dc3545;
    }
    .actions {
      display: flex;
      align-items: center;
      gap: 0.35rem;
      flex-shrink: 0;
    }
    .act {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      border-radius: 0.5rem;
      background: #f1f3f5;
      color: #212529;
      text-decoration: none;
      width: 32px;
      height: 32px;
      font-size: 0.88rem;
      border: 1px solid #dee2e6;
      cursor: pointer;
    }
    .act-eye {
      background: #e7f1ff;
      color: #0d6efd;
      border-color: #b6d4fe;
    }
    .act-del {
      background: #fff5f5;
      color: #dc3545;
      border-color: #f5c2c7;
    }

    @media (max-width: 991.98px) {
      .offers-bar-divider,
      .offers-bar-commissions {
        display: none;
      }
    }
    @media (max-width: 767.98px) {
      .sidebar {
        display: none;
      }
    }
    @media (max-width: 576px) {
      .stats-strip {
        gap: 0.25rem;
      }
      .stat-mini {
        padding: 0.3rem 0.25rem;
      }
      .stat-mini-label {
        font-size: 0.58rem;
      }
      .stat-mini-val {
        font-size: 0.84rem;
      }
      .offers-bar-title {
        font-size: 0.82rem;
      }
      .offers-bar-sep,
      .offers-bar-connected {
        font-size: 0.64rem;
      }
      .offers-bar-datetime {
        font-size: 0.6rem;
      }
      .filter-search {
        width: 90px;
        font-size: 0.74rem;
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
      .dash-row {
        grid-template-columns: minmax(0, 1fr) auto auto;
        padding: 0.45rem 0.55rem;
        gap: 0.4rem;
      }
      .type {
        max-width: 95px;
      }
    }
  </style>
</head>
<body>
  <?php require_once 'nav.php'; ?>

  <div class="d-flex">
    <!-- Sidebar -->
    <div class="sidebar text-white p-3">
      <div class="d-flex align-items-center gap-2 mb-4 px-2">
        <img src="vache.png" alt="LaVache" class="logo-admin">
        <span class="fs-5 fw-bold">LaVache Admin</span>
      </div>
      <nav class="nav flex-column">
        <a class="nav-link active" href="admin.php"><i class="bi bi-speedometer2 me-2"></i> Tableau de bord</a>
        <a class="nav-link" href="admin-publier-offre.php"><i class="bi bi-plus-circle me-2"></i> Publier une offre</a>
        <a class="nav-link" href="hotelier.php"><i class="bi bi-shop me-2"></i> Espace hôtelier</a>
        <a class="nav-link" href="hotels.php"><i class="bi bi-building me-2"></i> Hôtels</a>
        <a class="nav-link" href="ajouter-hotel.php"><i class="bi bi-plus-square me-2"></i> Ajouter un hôtel</a>
        <a class="nav-link" href="admin_commissions.php"><i class="bi bi-percent me-2"></i> Commissions</a>
        <a class="nav-link" href="utilisateur.php"><i class="bi bi-card-list me-2"></i> Offres du jour</a>
        <hr class="border-light my-3">
        <form method="post" action="logout.php" class="m-0">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
          <button type="submit" class="nav-link w-100 text-start border-0 bg-transparent">
            <i class="bi bi-box-arrow-left me-2"></i> Déconnexion
          </button>
        </form>
      </nav>
    </div>

    <div class="flex-grow-1 p-2 p-md-3">
      <!-- Toolbar placée en haut et figée au scroll -->
      <div class="offers-sticky-bar">
        <div class="offers-bar-left">
          <img src="vache.png" alt="LaVache" class="offers-bar-logo">
          <div class="offers-bar-text">
            <div class="offers-bar-top-line">
              <h5 class="offers-bar-title">Tableau de bord</h5>
              <span class="offers-bar-sep">|</span>
              <span class="offers-bar-connected">Connecté : <strong><?= htmlspecialchars($connectedLabel, ENT_QUOTES, 'UTF-8') ?></strong></span>
            </div>
            <span class="offers-bar-datetime" id="offersDateLine">Samedi 28 novembre | 22:58:58</span>
          </div>

          <span class="offers-bar-divider" aria-hidden="true"></span>

          <a href="admin_commissions.php" class="offers-bar-commissions" title="Ouvrir le suivi des commissions">
            <span class="commissions-title">Commissions partenaires</span>
            <span class="commissions-subtitle">Suivi par chambre vendue via LaVache</span>
          </a>
        </div>

        <div class="offers-bar-right">
          <div class="case-search">
            <span class="search-loupe"><i class="bi bi-search"></i></span>
            <input type="search" id="searchInput" class="filter-search" placeholder="Hôtel, chambre, ville…" autocomplete="off">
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

      <!-- 4 cases compactes sur une même ligne (icône uniquement sur Utilisateurs) -->
      <div class="stats-strip">
        <div class="stat-mini">
          <div class="stat-mini-label">Hôtels inscrits</div>
          <div class="stat-mini-val"><?= $nbHotels ?></div>
        </div>
        <div class="stat-mini">
          <div class="stat-mini-label">Offres actives</div>
          <div class="stat-mini-val"><?= $nbOffres ?></div>
        </div>
        <div class="stat-mini">
          <div class="stat-mini-label">Réservations du jour</div>
          <div class="stat-mini-val"><?= $nbReservations ?></div>
        </div>
        <div class="stat-mini">
          <div class="stat-mini-label">Utilisateurs</div>
          <div class="stat-mini-val"><i class="bi bi-people text-info"></i><?= $nbUsers ?></div>
        </div>
      </div>

      <?php if (empty($dernieresOffres)): ?>
        <div class="bg-white rounded-3 p-4 text-center text-muted shadow-sm">Aucune offre</div>
      <?php else: ?>
        <?php foreach ($dernieresOffres as $offre): ?>
          <?php
            $oid   = (int) $offre['id'];
            $nom   = trim($offre['nom'] ?? '');
            $type  = trim($offre['type_chambre'] ?? '');
            $prix  = number_format((float) $offre['prix'], 0, ',', ' ');
            $ville = trim($offre['ville'] ?? '');
            $cp    = trim($offre['code_postal'] ?? '');
            $adr   = trim($offre['adresse'] ?? '');
            $exp   = trim((string) ($offre['expire_le'] ?? 'Minuit'));
            $stat  = trim((string) ($offre['statut'] ?? ''));

            $locLine = trim($adr . ($ville !== '' ? ', ' . $ville : '') . ($cp !== '' ? ' ' . $cp : ''));
            $subLine = $locLine !== '' ? ($locLine . ' • Exp. ' . $exp) : ('Expire : ' . $exp);
            $searchBlob = mb_strtolower(trim($nom . ' ' . $type . ' ' . $ville . ' ' . $cp . ' ' . $adr . ' ' . $stat), 'UTF-8');
          ?>
          <article class="dash-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>">
            <div class="col-left">
              <img class="logo" src="<?= htmlspecialchars($offre['logo'] ?? 'vache.png', ENT_QUOTES, 'UTF-8') ?>" alt="">
              <div class="hotel-info">
                <div class="hotel-line-1">
                  <span class="hotel"><?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?></span>
                  <?php if (!empty($offre['etoiles'])): ?>
                    <span class="stars"><?= str_repeat('★', max(1, min(5, (int) $offre['etoiles']))) ?></span>
                  <?php endif; ?>
                  <?php if ($stat === 'active'): ?>
                    <span class="badge bg-success" style="font-size: 0.65rem;">Active</span>
                  <?php elseif ($stat !== ''): ?>
                    <span class="badge bg-secondary" style="font-size: 0.65rem;"><?= htmlspecialchars($stat, ENT_QUOTES, 'UTF-8') ?></span>
                  <?php endif; ?>
                </div>
                <div class="addr"><?= htmlspecialchars($subLine, ENT_QUOTES, 'UTF-8') ?></div>
              </div>
            </div>

            <div class="col-mid">
              <div class="type"><?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?></div>
              <div class="price"><?= $prix ?> €</div>
            </div>

            <div class="actions">
              <a href="admin-publier-offre.php?offre_id=<?= $oid ?>" class="act act-eye" title="Voir / Modifier">
                <i class="bi bi-eye"></i>
              </a>
              <button type="button" class="act act-del" title="Supprimer">
                <i class="bi bi-trash"></i>
              </button>
            </div>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
   function syncNavHeight() {
      const nav = document.querySelector('.navbar');
      if (!nav) return;
      document.documentElement.style.setProperty('--nav-height', nav.offsetHeight + 'px');
    }

    function injectNavbarSubtitle() {
      const brand = document.querySelector('.navbar .navbar-brand');
      if (!brand || brand.querySelector('.nav-brand-tagline')) return;

      const tagline = document.createElement('span');
      tagline.className = 'nav-brand-tagline ms-2 fw-normal text-muted';
      tagline.style.fontSize = '0.85rem';
      tagline.textContent = "Today's Hotels & Rooms";
      brand.appendChild(tagline);
    }

    injectNavbarSubtitle();
    syncNavHeight();
    window.addEventListener('resize', syncNavHeight);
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

    function updateClock() {
      const now = new Date();
      const timeStr =
        String(now.getHours()).padStart(2, '0') + ':' +
        String(now.getMinutes()).padStart(2, '0') + ':' +
        String(now.getSeconds()).padStart(2, '0');

      const dateEl = document.getElementById('offersDateLine');
      if (dateEl) {
        const rawDate = now.toLocaleDateString('fr-FR', {
          weekday: 'long',
          day: 'numeric',
          month: 'long'
        });
        const formattedDate = rawDate.charAt(0).toUpperCase() + rawDate.slice(1);
        dateEl.textContent = formattedDate + ' | ' + timeStr;
      }
    }
    updateClock();
    setInterval(updateClock, 1000);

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
      document.querySelectorAll('.dash-row').forEach(row => {
        const hay = normalize(row.dataset.search || '');
        const ok = !q || q.split(' ').filter(Boolean).every(part => hay.includes(part));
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
  </script>
</body>
</html>