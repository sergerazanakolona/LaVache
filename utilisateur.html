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
      min-width: 120px;
      max-width: 220px;
      background: transparent;
      color: #2c2c2c;
      border: 1px solid rgba(44, 44, 44, 0.22);
      border-radius: 0.75rem;
      box-shadow: none;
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
      width: auto;
      border: none;
      background: transparent;
      color: #2c2c2c;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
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
      background: rgba(255, 255, 255, 0.35);
      border-radius: 0.5rem;
      color: #111;
    }
    .toolbar-submenu {
      display: none;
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
      background: rgba(255, 255, 255, 0.35);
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
    /* Bouton vert réserver */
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
                aria-label="Ouvrir le menu" aria-expanded="false" aria-controls="toolbarMenuPanel" title="Menu">
          <i class="bi bi-list"></i>
        </button>

        <div class="toolbar-menu-panel" id="toolbarMenuPanel" role="menu">
          <a class="toolbar-menu-link" href="utilisateur.php" role="menuitem">Offres du jour</a>
          <a class="toolbar-menu-link" href="hotelier.php" role="menuitem">Espace Hôtelier</a>
          <a class="toolbar-menu-link" href="mes-reservations.php" role="menuitem">Réservations</a>

          <button type="button" class="toolbar-menu-item" data-sub="subAdmin" aria-expanded="false" role="menuitem">
            <span>Admin &#9662;</span>
          </button>
          <div class="toolbar-submenu" id="subAdmin">
            <a class="toolbar-submenu-link" href="admin.php" role="menuitem">Tableau de bord</a>
            <a class="toolbar-submenu-link" href="hotels.php" role="menuitem">Hôtels</a>
            <a class="toolbar-submenu-link" href="ajouter-hotel.php" role="menuitem">Ajouter un hôtel</a>
            <a class="toolbar-submenu-link" href="admin-publier-offre.php" role="menuitem">Publier une offre</a>
            <a class="toolbar-submenu-link" href="admin_commissions.php" role="menuitem">Commissions (21 €)</a>
          </div>

          <div class="toolbar-menu-divider"></div>

          <?php if ($isLoggedIn): ?>
            <div class="toolbar-menu-account">
              <i class="bi bi-person-circle"></i>
              <span><?= htmlspecialchars($userLabel, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <a class="toolbar-menu-link" href="logout.php" role="menuitem">Déconnexion</a>
          <?php else: ?>
            <a class="toolbar-menu-link" href="connexion.php" role="menuitem">Connexion</a>
            <a class="toolbar-menu-link" href="inscription.php" role="menuitem">Inscription</a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <?php if (empty($offres)): ?>
      <div class="empty">Aucune offre disponible pour le moment.</div>
    <?php else: ?>
      <?php
        $currentIndex = 0;
        foreach ($offres as $offre):
          $currentIndex++;
          $oid   = (int) $offre['id'];
          $nom   = $offre['nom'] ?? '';
          $type  = $offre['type_chambre'] ?? '';
          $prix  = number_format((float) $offre['prix'], 0, ',', ' ');
          $tel   = trim($offre['telephone'] ?? '');
          $mail  = trim($offre['email'] ?? '');
          $ville = trim($offre['ville'] ?? '');
          $cp    = trim($offre['code_postal'] ?? '');
          $urlHotel = trim($offre['url'] ?? '');
          $bookHref = $urlHotel !== '' ? $urlHotel : ('reserver.php?offre_id=' . $oid);
          $addr  = trim(($offre['adresse'] ?? '') . ($ville !== '' ? ', ' . $ville : '') . ($cp !== '' ? ' ' . $cp : ''));
          $searchBlob = mb_strtolower(trim($nom . ' ' . $type . ' ' . $ville . ' ' . $cp . ' ' . ($offre['adresse'] ?? '')), 'UTF-8');
          $shareText = "Chambre $type à {$prix} € – $nom – LaVache – code LAVACHE";
      ?>
        <article class="dash-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>">
          <div class="col-left">
            <img class="logo" src="<?= htmlspecialchars($offre['logo'] ?? 'vache.png') ?>" alt="">
            <div class="hotel-info">
              <div class="hotel-line-1">
                <span class="hotel"><?= htmlspecialchars($nom) ?></span>
                <?php if (!empty($offre['etoiles'])): ?>
                  <span class="stars"><?= str_repeat('★', max(1, min(5, (int) $offre['etoiles']))) ?></span>
                <?php endif; ?>
              </div>
              <div class="addr"><?= htmlspecialchars($addr) ?></div>
            </div>
          </div>

          <div class="col-mid">
            <div class="type"><?= htmlspecialchars($type) ?></div>
            <div class="price"><?= $prix ?> €</div>
          </div>

          <div class="actions">
            <button
              type="button"
              class="act act-book btn-reserver"
              data-offre-id="<?= $oid ?>"
              data-logged-in="<?= $isLoggedIn ? '1' : '0' ?>"
            >réserver</button>

            <button type="button" class="act act-eye" data-bs-toggle="modal" data-bs-target="#m<?= $oid ?>" title="Détails">
              <i class="bi bi-eye"></i>
            </button>
            <button type="button" class="act act-secondary btn-share" title="Partager"
                    data-title="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
                    data-text="<?= htmlspecialchars($shareText, ENT_QUOTES, 'UTF-8') ?>"
                    data-url="<?= htmlspecialchars($shareBase, ENT_QUOTES, 'UTF-8') ?>">
              <i class="bi bi-share"></i>
            </button>
            <?php if ($tel !== ''): ?>
              <a class="act act-secondary" href="tel:<?= htmlspecialchars($tel) ?>" title="Appeler"><i class="bi bi-telephone-fill"></i></a>
            <?php else: ?>
              <span class="act act-secondary is-off"><i class="bi bi-telephone-fill"></i></span>
            <?php endif; ?>
            <?php if ($mail !== ''): ?>
              <a class="act act-secondary" href="mailto:<?= htmlspecialchars($mail) ?>" title="Email"><i class="bi bi-envelope-fill"></i></a>
            <?php else: ?>
              <span class="act act-secondary is-off"><i class="bi bi-envelope-fill"></i></span>
            <?php endif; ?>
          </div>
        </article>

        <div class="modal fade modal-compact" id="m<?= $oid ?>" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
              <div class="modal-header border-0">
                <span class="modal-date">— | 00:00:00</span>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
              </div>
              <div class="modal-body">
                <div class="modal-hotel-line">
                  <span class="modal-hotel"><?= htmlspecialchars($nom) ?></span>
                  <?php if (!empty($offre['etoiles'])): ?>
                    <span class="stars"><?= str_repeat('★', max(1, min(5, (int) $offre['etoiles']))) ?></span>
                  <?php endif; ?>
                </div>
                <div class="modal-addr"><?= htmlspecialchars($addr) ?></div>
                <div class="modal-room-price">
                  <span>chambre <?= htmlspecialchars($type) ?></span>
                  <span class="modal-price"><?= $prix ?> €</span>
                </div>

                <div class="modal-actions">
                  <button type="button" class="act btn-share" title="Partager"
                          data-title="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
                          data-text="<?= htmlspecialchars($shareText, ENT_QUOTES, 'UTF-8') ?>"
                          data-url="<?= htmlspecialchars($shareBase, ENT_QUOTES, 'UTF-8') ?>">
                    <i class="bi bi-share"></i>
                  </button>
                  <?php if ($tel !== ''): ?>
                    <a class="act" href="tel:<?= htmlspecialchars($tel) ?>" title="Appeler"><i class="bi bi-telephone-fill"></i></a>
                  <?php else: ?>
                    <span class="act is-off"><i class="bi bi-telephone-fill"></i></span>
                  <?php endif; ?>
                  <?php if ($mail !== ''): ?>
                    <a class="act" href="mailto:<?= htmlspecialchars($mail) ?>" title="Email"><i class="bi bi-envelope-fill"></i></a>
                  <?php else: ?>
                    <span class="act is-off"><i class="bi bi-envelope-fill"></i></span>
                  <?php endif; ?>
                </div>

                <div class="modal-code">Code <strong>LAVACHE</strong></div>
                <div class="modal-direct">réservation directe sur le site de l'hôtel</div>

                <button
                  type="button"
                  class="btn btn-success btn-sm w-100 btn-reserver"
                  data-offre-id="<?= $oid ?>"
                  data-logged-in="<?= $isLoggedIn ? '1' : '0' ?>"
                  data-book-url="<?= htmlspecialchars($bookHref, ENT_QUOTES, 'UTF-8') ?>"
                >
                  <i class="bi bi-shield-check"></i> Réserver
                </button>
              </div>
            </div>
          </div>
        </div>

        <?php
          // Insertion de la publicité après chaque multiple de 5 résultats
          if ($currentIndex % 5 === 0):
        ?>
          <div class="ad-row">
            <div class="ad-container">
              <span class="ad-badge">Publicité</span>
              <img src="pub.jpg" alt="Publicité" class="ad-image">
            </div>
          </div>
        <?php
          endif;
        ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    const jours = ['dimanche','lundi','mardi','mercredi','jeudi','vendredi','samedi'];
    const mois  = ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];

    function syncNavHeight() {
      const nav = document.querySelector('.navbar');
      if (!nav) return;
      document.documentElement.style.setProperty('--nav-height', nav.offsetHeight + 'px');
    }
    syncNavHeight();
    window.addEventListener('resize', syncNavHeight);

    const menuWrap = document.getElementById('toolbarMenuWrap');
    const menuToggle = document.getElementById('toolbarMenuToggle');
    const menuPanel = document.getElementById('toolbarMenuPanel');

    function setToolbarMenuOpen(open) {
      if (!menuPanel || !menuToggle) return;
      menuPanel.classList.toggle('is-open', open);
      menuToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    menuToggle?.addEventListener('click', function (e) {
      e.stopPropagation();
      const willOpen = !menuPanel.classList.contains('is-open');
      setToolbarMenuOpen(willOpen);
    });

    document.querySelectorAll('.toolbar-menu-item[data-sub]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.stopPropagation();
        const subId = btn.getAttribute('data-sub');
        const subEl = document.getElementById(subId);
        if (!subEl) return;
        const willOpen = !subEl.classList.contains('is-open');
        document.querySelectorAll('.toolbar-submenu').forEach(function (s) {
          s.classList.remove('is-open');
        });
        subEl.classList.toggle('is-open', willOpen);
        btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      });
    });

    document.addEventListener('click', function (e) {
      if (menuWrap && !menuWrap.contains(e.target)) {
        setToolbarMenuOpen(false);
      }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        setToolbarMenuOpen(false);
      }
    });

    function updateHeadDateTime() {
      const now = new Date();
      const j = jours[now.getDay()];
      const formatted =
        j.charAt(0).toUpperCase() + j.slice(1) + ' ' + now.getDate() + ' ' + mois[now.getMonth()] +
        ' | ' +
        String(now.getHours()).padStart(2, '0') + ':' +
        String(now.getMinutes()).padStart(2, '0') + ':' +
        String(now.getSeconds()).padStart(2, '0');

      const el = document.getElementById('headDateLine');
      if (el) el.textContent = formatted;

      document.querySelectorAll('.modal-date').forEach(function (mEl) {
        mEl.textContent = formatted;
      });
    }
    updateHeadDateTime();
    setInterval(updateHeadDateTime, 1000);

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
      const dp = Array.from({ length: m + 1 }, function () { return new Array(n + 1).fill(0); });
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
      return qParts.every(function (part) {
        return words.some(function (w) {
          return closeEnough(w, part) || w.includes(part) || part.includes(w);
        });
      });
    }

    function applySearch() {
      const q = (document.getElementById('searchInput')?.value || '').trim();
      document.querySelectorAll('.dash-row').forEach(function (row) {
        const ok = textMatch(row.dataset.search || '', q);
        row.classList.toggle('is-hidden', !ok);
      });
    }

    document.getElementById('searchPlay')?.addEventListener('click', applySearch);
    document.getElementById('searchInput')?.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); applySearch(); }
    });

    window.addEventListener('load', function () {
      syncNavHeight();
      const splash = document.getElementById('splash');
      const audio  = document.getElementById('vacheAudio');
      function playVache() {
        if (!audio) return;
        audio.currentTime = 0;
        var p = audio.play();
        if (p && typeof p.catch === 'function') {
          p.catch(function () {
            var unlock = function () {
              audio.play().catch(function () {});
              document.removeEventListener('click', unlock);
              document.removeEventListener('touchstart', unlock);
            };
            document.addEventListener('click', unlock, { once: true });
            document.addEventListener('touchstart', unlock, { once: true });
          });
        }
      }
      playVache();
      setTimeout(function () { if (splash) splash.classList.add('hide'); }, 2500);
    });

    document.querySelectorAll('.btn-share').forEach(function (btn) {
      btn.addEventListener('click', async function () {
        var data = {
          title: btn.dataset.title || 'LaVache',
          text: btn.dataset.text || 'Offre LaVache',
          url: btn.dataset.url || location.href
        };
        if (navigator.share) {
          try { await navigator.share(data); return; } catch (e) {}
        }
        try {
          await navigator.clipboard.writeText(data.url);
          alert('Lien copié');
        } catch (e) {
          prompt('Copiez le lien :', data.url);
        }
      });
    });

    document.querySelectorAll('.btn-reserver').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        const offreId = btn.getAttribute('data-offre-id');
        const isLoggedIn = btn.getAttribute('data-logged-in') === '1';
        const customUrl = btn.getAttribute('data-book-url');
        const destination = customUrl || ('reserver.php?offre_id=' + encodeURIComponent(offreId));

        if (!isLoggedIn) {
          e.preventDefault();
          const targetUrl = encodeURIComponent(destination);
          window.location.href = 'connexion.php?redirect=' + targetUrl;
          return;
        }

        if (customUrl) {
          window.open(customUrl, '_blank', 'noopener');
        } else {
          window.location.href = destination;
        }
      });
    });
  </script>
</body>
</html>