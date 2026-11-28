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
  <title>LaVache Admin – Hôtels inscrits</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --row-max: 860px;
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
    /* Masquer uniquement le bouton sandwich de nav.php */
    .navbar .navbar-toggler {
      display: none !important;
    }
    .wrap {
      max-width: var(--row-max);
      margin: 0 auto;
      padding: 0.85rem;
    }

    /* Toolbar sur une seule ligne */
    .toolbar {
      position: sticky;
      top: var(--nav-height);
      z-index: 1020;
      display: flex;
      flex-wrap: nowrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem;
      margin-bottom: 1rem;
      padding: 0.6rem 0.7rem;
      background: #e8f1ff;
      border-radius: 1rem;
      border: 1px solid #c5d9f7;
      box-shadow: 0 4px 14px rgba(0,0,0,0.08);
    }
    .toolbar-left {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      min-width: 0;
      flex-shrink: 1;
    }
    .toolbar-logo {
      width: 40px;
      height: 40px;
      object-fit: contain;
      border-radius: 0.6rem;
      background: #fff;
      border: 1px solid #dee2e6;
      padding: 3px;
      flex-shrink: 0;
    }
    .toolbar-title {
      font-size: 0.98rem;
      line-height: 1.15;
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
      margin-top: 0.15rem;
      font-size: 0.72rem;
      font-weight: 500;
      color: #6c757d;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .toolbar-right {
      display: flex;
      flex-wrap: nowrap;
      align-items: center;
      gap: 0.4rem;
      flex-shrink: 0;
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
      padding: 0.24rem 0.52rem;
      line-height: 1.15;
      border-radius: 0.45rem;
      text-align: center;
    }
    .case-search {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      min-height: 36px;
      padding: 0.2rem 0.38rem;
      border-radius: 0.55rem;
      border: 1px solid #dee2e6;
      background: #fff;
    }
    .search-loupe {
      color: #6c757d;
      font-size: 0.95rem;
      line-height: 1;
    }
    .filter-search {
      border: 1px solid #dee2e6;
      border-radius: 0.42rem;
      background: #f8f9fa;
      font-size: 0.82rem;
      min-height: 30px;
      padding: 0 0.55rem;
      width: 165px;
    }
    .filter-search:focus {
      outline: none;
      border-color: #0d6efd;
      background: #fff;
    }
    .search-play {
      width: 30px;
      height: 30px;
      border: none;
      border-radius: 0.42rem;
      background: #198754;
      color: #fff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      font-size: 0.95rem;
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

    /* Carte hôtel compacte (rendu utilisateur.php) */
    .dash-row {
      display: grid;
      grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr) auto;
      align-items: center;
      gap: 0.5rem 0.75rem;
      background: #fff;
      border-radius: 0.85rem;
      padding: 0.55rem 0.7rem;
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

    .col-left {
      display: flex;
      align-items: center;
      gap: 0.55rem;
      min-width: 0;
    }
    .logo {
      width: 40px;
      height: 40px;
      border-radius: 9px;
      object-fit: contain;
      background: #f1f3f5;
      padding: 3px;
      flex-shrink: 0;
    }
    .hotel-info {
      min-width: 0;
      line-height: 1.28;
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

    @media (max-width: 640px) {
      .dash-row {
        grid-template-columns: minmax(0, 1fr) auto;
        padding: 0.45rem 0.55rem;
        gap: 0.45rem;
      }
      .col-mid {
        display: none;
      }
      .toolbar {
        padding: 0.45rem 0.5rem;
        gap: 0.32rem;
      }
      .toolbar-logo {
        width: 32px;
        height: 32px;
      }
      .toolbar-title {
        font-size: 0.8rem;
      }
      .toolbar-title span {
        font-size: 0.62rem;
      }
      .filter-search {
        width: 96px;
        font-size: 0.74rem;
        padding: 0 0.35rem;
      }
      .search-play,
      .toolbar-toggler {
        width: 28px;
        height: 28px;
      }
      .toolbar-actions-row {
        gap: 0.22rem;
      }
      .toolbar-actions-row .btn-compact {
        font-size: 0.68rem;
        padding: 0.2rem 0.38rem;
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

  <?php require_once 'nav.php'; ?>

  <div class="wrap">
    <!-- Toolbar sur une seule ligne -->
    <div class="toolbar">
      <div class="toolbar-left">
        <img src="vache.png" alt="LaVache" class="toolbar-logo">
        <div class="toolbar-title">
          <div class="toolbar-title-sub">Hôtels inscrits</div>
          <span id="hotelCountLine"><?= $nbHotels ?> hôtel(s)</span>
        </div>
      </div>

      <div class="toolbar-right">
        <div class="case-search">
          <span class="search-loupe"><i class="bi bi-search"></i></span>
          <input type="search" id="searchInput" class="filter-search"
                 placeholder="Hôtel, ville, CP…" autocomplete="off">
          <button type="button" class="search-play" id="searchPlay" title="Rechercher">
            <i class="bi bi-play-fill"></i>
          </button>
        </div>

        <div class="toolbar-actions-row">
          <a href="ajouter-hotel.php" class="btn btn-primary btn-compact" title="Ajouter un hôtel">Ajouter</a>
          <a href="admin-publier-offre.php" class="btn btn-danger btn-compact" title="Publier une offre">Publier</a>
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
          <!-- Gauche : Logo + [Hôtel] [Étoiles] / [Adresse, CP Ville] -->
          <div class="col-left">
            <img class="logo" src="<?= htmlspecialchars($hotel['logo'] ?? 'vache.png', ENT_QUOTES, 'UTF-8') ?>" alt="">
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

      <p class="text-muted small mt-3 mb-0 text-center">
        Bouton <strong>Offre</strong> : ouvre le formulaire avec l’hôtel déjà sélectionné.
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
      document.querySelectorAll('.dash-row').forEach(row => {
        const ok = textMatch(row.dataset.search || '', q);
        row.classList.toggle('is-hidden', !ok);
        if (ok) visible++;
      });
      const countLine = document.getElementById('hotelCountLine');
      if (countLine) {
        countLine.textContent = visible + ' hôtel(s) affiché(s)';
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