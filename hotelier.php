<?php
// =============================================
// hotelier.php / Liste & gestion des hôtels
// Rendu carte compacte harmonisé avec utilisateur.php
// =============================================

require_once 'auth.php';
requireRole('admin');
require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLoggedIn = !empty($_SESSION['user_id']);
$userRole = strtolower((string) ($_SESSION['user_role'] ?? $_SESSION['role'] ?? ''));
$isAdmin = ($userRole === 'admin');
$userLabel = trim((string) ($_SESSION['user_name'] ?? $_SESSION['username'] ?? $_SESSION['email'] ?? ''));
if ($userLabel === '' && $isLoggedIn) {
    $userLabel = $isAdmin ? 'Admin' : 'Compte';
}

$stmt = $pdo->query("
    SELECT h.*, u.email AS hotelier_email
    FROM hotels h
    LEFT JOIN users u ON u.id = h.user_id
    ORDER BY h.nom ASC
");
$hotels = $stmt->fetchAll();
$nbHotels = count($hotels);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0d6efd">
  <title>Hôtels inscrits – LaVache Admin</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --row-max: 860px;
      --nav-height: 66px;
    }

    body {
      background: #e9ecef;
      color: #111827;
      margin: 0;
      min-height: 100vh;
      min-height: 100dvh;
      padding-bottom: calc(1rem + env(safe-area-inset-bottom));
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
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

    .toolbar-actions-row {
      display: inline-flex;
      flex-direction: row;
      align-items: center;
      gap: 0.3rem;
      flex-shrink: 0;
    }
    .toolbar-actions-row .btn-compact {
      white-space: nowrap;
      font-size: 0.74rem;
      padding: 0.28rem 0.52rem;
      line-height: 1.15;
      border-radius: 0.45rem;
      text-align: center;
    }

    /* Carte hôtel compacte SANS logo */
    .dash-row {
      display: grid;
      grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr) auto;
      align-items: center;
      gap: 0.5rem 0.75rem;
      background: #fff;
      border-radius: 0.85rem;
      padding: 0.55rem 0.75rem;
      margin-bottom: 0.55rem;
      max-height: 86px;
      overflow: hidden;
      box-shadow: 0 2px 8px rgba(0,0,0,0.05);
      border: 1px solid rgba(0,0,0,0.05);
      transition: transform 0.12s ease, box-shadow 0.12s ease;
    }
    .dash-row:hover {
      box-shadow: 0 4px 12px rgba(0,0,0,0.09);
    }
    .dash-row.is-hidden {
      display: none !important;
    }

    /* Encadré publicitaire (alternance 5 hôtels -> 1 pub) */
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

    .col-left {
      display: flex;
      align-items: center;
      min-width: 0;
    }
    .hotel-info {
      min-width: 0;
      line-height: 1.28;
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
    }
    .addr {
      font-size: 0.74rem;
      color: #6c757d;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    /* Colonne milieu : téléphone & email sur 2 lignes */
    .col-mid {
      min-width: 0;
      text-align: right;
      line-height: 1.28;
    }
    .contact-line {
      font-size: 0.74rem;
      color: #495057;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .contact-line a {
      color: inherit;
      text-decoration: none;
    }
    .contact-line a:hover {
      color: #0d6efd;
      text-decoration: underline;
    }
    .contact-mail {
      font-size: 0.72rem;
      color: #6c757d;
    }

    /* Actions à droite */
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
    .act:hover {
      background: #e2e6ea;
      color: #0d6efd;
    }
    .act-offer {
      width: auto;
      padding: 0 0.6rem;
      height: 32px;
      background: #198754;
      color: #fff;
      font-size: 0.78rem;
      font-weight: 600;
      gap: 0.28rem;
      white-space: nowrap;
      border: 1px solid #157347;
    }
    .act-offer:hover,
    .act-offer:focus {
      background: #157347;
      color: #fff;
    }
    .act-edit {
      background: #e7f1ff;
      color: #0d6efd;
      border-color: #b6d4fe;
    }
    .act-edit:hover {
      background: #cfe2ff;
      color: #0a58ca;
    }

    .empty {
      background: #fff;
      border-radius: 1rem;
      padding: 2rem 1rem;
      text-align: center;
      color: #6c757d;
      box-shadow: 0 2px 8px rgba(0,0,0,0.05);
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
      .wrap {
        padding: 0.45rem 0.55rem 0.75rem;
      }
      .dash-row {
        grid-template-columns: minmax(0, 1fr) auto;
        padding: 0.48rem 0.6rem;
        gap: 0.45rem;
      }
      .col-mid {
        display: none;
      }
      .toolbar-actions-row {
        gap: 0.22rem;
      }
      .toolbar-actions-row .btn-compact {
        font-size: 0.68rem;
        padding: 0.22rem 0.38rem;
      }
    }
  </style>
</head>
<body>
  <nav class="navbar lavache-navbar sticky-top" id="lavacheMainNavbar">
    <div class="container-fluid">
      <a class="navbar-brand" href="index.php" title="Accueil">
        <img src="vache.png" alt="LaVache">
      </a>

      <div class="nav-live-info" id="navLiveInfo">
        <span class="nav-live-sub">Hôtels inscrits</span>
        <span class="nav-live-date" id="navDateLine">Vendredi 4 décembre | 00:57:00</span>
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
  </nav>

  <div class="wrap" id="lavacheMainContent">
    <div id="hotelsList">
      <?php if (empty($hotels)): ?>
        <div class="empty">
          Aucun hôtel inscrit. <a href="ajouter-hotel.php" class="fw-semibold">Ajouter un hôtel</a>
        </div>
      <?php else: ?>
        <?php foreach ($hotels as $hotel): ?>
          <?php
            $hid    = (int) $hotel['id'];
            $nom    = trim($hotel['nom'] ?? '');
            $adr    = trim($hotel['adresse'] ?? '');
            $cp     = trim($hotel['code_postal'] ?? '');
            $ville  = trim($hotel['ville'] ?? '');
            $tel    = trim($hotel['telephone'] ?? '');
            $mail   = trim($hotel['email'] ?? ($hotel['hotelier_email'] ?? ''));

            $cpVille = trim($cp . ' ' . $ville);
            $addrParts = array_filter([$adr, $cpVille], static fn($v) => $v !== '');
            $addrLine = !empty($addrParts) ? implode(', ', $addrParts) : 'Adresse non renseignée';

            $searchBlob = mb_strtolower(trim($nom . ' ' . $adr . ' ' . $cp . ' ' . $ville . ' ' . $tel . ' ' . $mail), 'UTF-8');
          ?>
          <article class="dash-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>">
            <!-- Gauche (sans logo) : [Hôtel] [Étoiles] / [Adresse, CP Ville] -->
            <div class="col-left">
              <div class="hotel-info">
                <div class="hotel-line-1">
                  <span class="hotel"><?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?></span>
                  <?php if (!empty($hotel['etoiles'])): ?>
                    <span class="stars"><?= str_repeat('★', max(1, min(5, (int) $hotel['etoiles']))) ?></span>
                  <?php endif; ?>
                </div>
                <div class="addr" title="<?= htmlspecialchars($addrLine, ENT_QUOTES, 'UTF-8') ?>">
                  <?= htmlspecialchars($addrLine, ENT_QUOTES, 'UTF-8') ?>
                </div>
              </div>
            </div>

            <!-- Milieu : [Téléphone] / [Email] -->
            <div class="col-mid">
              <div class="contact-line">
                <?php if ($tel !== ''): ?>
                  <a href="tel:<?= htmlspecialchars($tel, ENT_QUOTES, 'UTF-8') ?>">
                    <i class="bi bi-telephone me-1"></i><?= htmlspecialchars($tel, ENT_QUOTES, 'UTF-8') ?>
                  </a>
                <?php else: ?>
                  <span class="text-muted">—</span>
                <?php endif; ?>
              </div>
              <div class="contact-line contact-mail" title="<?= htmlspecialchars($mail, ENT_QUOTES, 'UTF-8') ?>">
                <?php if ($mail !== ''): ?>
                  <a href="mailto:<?= htmlspecialchars($mail, ENT_QUOTES, 'UTF-8') ?>">
                    <i class="bi bi-envelope me-1"></i><?= htmlspecialchars($mail, ENT_QUOTES, 'UTF-8') ?>
                  </a>
                <?php else: ?>
                  <span>—</span>
                <?php endif; ?>
              </div>
            </div>

            <!-- Droite : [Offres] + [Modifier] -->
            <div class="actions">
              <a class="act act-offer"
                 href="admin-publier-offre.php?hotel_id=<?= $hid ?>"
                 title="Publier une offre pour cet hôtel">
                <i class="bi bi-tag"></i> Offre
              </a>
              <a class="act act-edit"
                 href="ajouter-hotel.php?id=<?= $hid ?>"
                 title="Modifier l'hôtel">
                <i class="bi bi-pencil"></i>
              </a>
            </div>
          </article>
        <?php endforeach; ?>

        <div id="noSearchResults" class="empty d-none">Aucun hôtel ne correspond à votre recherche.</div>

        <p class="text-muted small mt-3 mb-0 text-center">
          Bouton <strong>Offre</strong> : ouvre le formulaire avec l’hôtel déjà sélectionné.
        </p>
      <?php endif; ?>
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

    // Alternance stricte : 5 hôtels visibles -> 1 pub -> 5 hôtels visibles -> 1 pub...
    function refreshAdsLayout() {
      const list = document.getElementById('hotelsList');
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
      document.querySelectorAll('.dash-row').forEach(row => {
        const ok = textMatch(row.dataset.search || '', q);
        row.classList.toggle('is-hidden', !ok);
      });
      refreshAdsLayout();
    }

    refreshAdsLayout();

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