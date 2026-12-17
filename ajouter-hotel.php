<?php
// =============================================
// ajouter-hotel.php - Préenregistrer un hôtel (Admin)
// =============================================

require_once 'auth.php';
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

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Jeton de sécurité invalide. Veuillez recharger la page.';
    } else {
        $nom         = trim($_POST['nom'] ?? '');
        $etoiles     = intval($_POST['etoiles'] ?? 3);
        $adresse     = trim($_POST['adresse'] ?? '');
        $code_postal = trim($_POST['code_postal'] ?? '');
        $ville       = trim($_POST['ville'] ?? '');
        $telephone   = trim($_POST['telephone'] ?? '');
        $email_hotel = trim($_POST['email_hotel'] ?? '');
        $url         = trim($_POST['url'] ?? '');
        $logo        = trim($_POST['logo'] ?? 'vache.png');

        // Compte hôtelier (optionnel)
        $email_user  = trim($_POST['email_user'] ?? '');
        $nom_user    = trim($_POST['nom_user'] ?? '');
        $prenom_user = trim($_POST['prenom_user'] ?? '');
        $password    = (string) ($_POST['password'] ?? '');
        $mdpGenere   = false;

        if ($nom === '' || $adresse === '') {
            $error = 'Le nom et l\'adresse de l\'hôtel sont obligatoires.';
        } elseif ($email_user !== '' && !filter_var($email_user, FILTER_VALIDATE_EMAIL)) {
            $error = 'L\'email de connexion n\'est pas valide.';
        } elseif ($email_user !== '' && $password !== '' && strlen($password) < 10) {
            $error = 'Le mot de passe doit contenir au moins 10 caractères (ou laissez vide pour en générer un).';
        } elseif ($url !== '' && !preg_match('#^https?://#i', $url)) {
            $error = 'Le site web doit commencer par http:// ou https://.';
        } else {
            try {
                $pdo->beginTransaction();

                $user_id = null;

                // Créer le compte hôtelier si email fourni
                if ($email_user !== '') {
                    if ($password === '') {
                        $password = substr(strtr(base64_encode(random_bytes(12)), '+/=', 'abc'), 0, 12);
                        $mdpGenere = true;
                    }
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("
                        INSERT INTO users (email, password, role, nom, prenom, telephone)
                        VALUES (?, ?, 'hotelier', ?, ?, ?)
                    ");
                    $stmt->execute([$email_user, $hash, $nom_user, $prenom_user, $telephone]);
                    $user_id = $pdo->lastInsertId();
                } else {
                    // Sans compte hôtelier : l'hôtel est rattaché à l'admin connecté
                    $user_id = (int) $_SESSION['user_id'];
                }

                $stmt = $pdo->prepare("
                    INSERT INTO hotels (user_id, nom, etoiles, adresse, code_postal, ville, telephone, email, url, logo)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $user_id, $nom, $etoiles, $adresse, $code_postal, $ville,
                    $telephone, $email_hotel, $url, $logo
                ]);

                $pdo->commit();
                $message = 'Hôtel préenregistré avec succès.';
                if ($email_user !== '' && $mdpGenere) {
                    $message .= ' Mot de passe généré (à transmettre à l\'hôtelier, il ne sera plus affiché) : ' . $password;
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e->getCode() === '23000') {
                    $error = 'Cet email de connexion existe déjà. Rien n\'a été enregistré.';
                } else {
                    error_log('ajouter-hotel.php : ' . $e->getMessage());
                    $error = 'Erreur technique. Rien n\'a été enregistré.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Préenregistrer un Hôtel - LaVache</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --row-max: 760px;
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

    /* Carte compacte et épurée (hauteur réduite ~2/3) */
    .page-wrap {
      max-width: var(--row-max);
      margin: 0.75rem auto;
      padding: 0 0.75rem 1.5rem;
    }

    .hotel-form-card {
      border: 1px solid #e2e8f0;
      border-radius: 0.9rem;
      background: #ffffff;
      box-shadow: 0 3px 12px rgba(15, 23, 42, 0.05);
    }

    .hotel-form-card .card-body {
      padding: 1rem 1.2rem !important;
    }

    .section-tag {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      font-size: 0.78rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: #0d6efd;
      margin-bottom: 0.55rem;
    }

    .hotel-form-card .form-label {
      font-size: 0.78rem;
      font-weight: 500;
      color: #374151;
      margin-bottom: 0.2rem;
    }

    .hotel-form-card .form-control,
    .hotel-form-card .form-select {
      font-size: 0.84rem;
      padding: 0.32rem 0.55rem;
      border-radius: 0.48rem;
      border-color: #cbd5e1;
    }

    .hotel-form-card .form-control:focus,
    .hotel-form-card .form-select:focus {
      border-color: #0d6efd;
      box-shadow: 0 0 0 0.16rem rgba(13, 110, 253, 0.14);
    }

    .hotel-form-card .row.g-compact {
      --bs-gutter-x: 0.65rem;
      --bs-gutter-y: 0.5rem;
    }

    .form-divider {
      border: 0;
      border-top: 1px solid #e5e7eb;
      margin: 0.75rem 0;
    }

    .field-highlight {
      outline: 2px solid #0d6efd !important;
      background-color: #eff6ff !important;
      transition: background-color 0.4s ease;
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
        margin: 0.5rem auto;
        padding: 0 0.55rem 1.2rem;
      }
      .hotel-form-card .card-body {
        padding: 0.8rem 0.85rem !important;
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
        <span class="nav-live-sub">Préenregistrer un Hôtel</span>
        <span class="nav-live-date" id="navDateLine">Vendredi 4 décembre | 01:03:00</span>
      </div>

      <div class="lavache-nav-right">
        <div class="case-search" id="lavacheCaseSearch">
          <span class="search-loupe"><i class="bi bi-search"></i></span>
          <input type="search" id="searchInput" class="filter-search"
                 placeholder="Champ, hôtel, ville…" autocomplete="off">
          <button type="button" class="search-play" id="searchPlay" title="Aller au champ">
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
    <?php if ($message): ?>
      <div class="alert alert-success py-2 px-3 small mb-2"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert alert-danger py-2 px-3 small mb-2"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="card hotel-form-card">
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

          <div class="section-tag"><i class="bi bi-building"></i> Informations hôtel</div>
          <div class="row g-compact">
            <div class="col-sm-6">
              <label class="form-label">Nom de l'hôtel *</label>
              <input type="text" name="nom" class="form-control" placeholder="Ex. Hôtel du Parc" required>
            </div>
            <div class="col-sm-3">
              <label class="form-label">Étoiles</label>
              <select name="etoiles" class="form-select">
                <option value="1">1 ★</option>
                <option value="2">2 ★★</option>
                <option value="3" selected>3 ★★★</option>
                <option value="4">4 ★★★★</option>
                <option value="5">5 ★★★★★</option>
              </select>
            </div>
            <div class="col-sm-3">
              <label class="form-label">Logo (fichier)</label>
              <input type="text" name="logo" class="form-control" value="vache.png">
            </div>

            <div class="col-sm-6">
              <label class="form-label">Adresse *</label>
              <input type="text" name="adresse" class="form-control" placeholder="12 rue de la Paix" required>
            </div>
            <div class="col-sm-2">
              <label class="form-label">CP</label>
              <input type="text" name="code_postal" class="form-control" placeholder="75002">
            </div>
            <div class="col-sm-4">
              <label class="form-label">Ville</label>
              <input type="text" name="ville" class="form-control" placeholder="Paris">
            </div>

            <div class="col-sm-4">
              <label class="form-label">Téléphone</label>
              <input type="text" name="telephone" class="form-control" placeholder="01 42 00 00 00">
            </div>
            <div class="col-sm-4">
              <label class="form-label">Email hôtel</label>
              <input type="email" name="email_hotel" class="form-control" placeholder="contact@hotel.fr">
            </div>
            <div class="col-sm-4">
              <label class="form-label">Site web (Réserver)</label>
              <input type="url" name="url" class="form-control" placeholder="https://www.hotel.fr">
            </div>
          </div>

          <hr class="form-divider">

          <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2 mb-1">
            <span class="section-tag mb-0"><i class="bi bi-person-badge"></i> Compte hôtelier</span>
            <span class="text-muted" style="font-size: 0.73rem;">Optionnel : crée un accès dédié si l'email est renseigné.</span>
          </div>
          <div class="row g-compact">
            <div class="col-sm-4">
              <label class="form-label">Email de connexion</label>
              <input type="email" name="email_user" class="form-control" placeholder="hotelier@exemple.fr">
            </div>
            <div class="col-sm-3">
              <label class="form-label">Mot de passe</label>
              <input type="text" name="password" class="form-control" placeholder="vide = généré" autocomplete="off">
            </div>
            <div class="col-sm-3">
              <label class="form-label">Nom</label>
              <input type="text" name="nom_user" class="form-control">
            </div>
            <div class="col-sm-2">
              <label class="form-label">Prénom</label>
              <input type="text" name="prenom_user" class="form-control">
            </div>
          </div>

          <div class="d-flex align-items-center justify-content-end gap-2 mt-3 pt-1">
            <a href="hotels.php" class="btn btn-sm btn-outline-secondary px-3">Retour à la liste</a>
            <button type="submit" class="btn btn-sm btn-primary px-3">
              <i class="bi bi-plus-circle me-1"></i>Préenregistrer
            </button>
          </div>
        </form>
      </div>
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

    function focusMatchingField() {
      const raw = (document.getElementById('searchInput')?.value || '').trim().toLowerCase();
      if (!raw) return;
      const fields = document.querySelectorAll('form input, form select');
      for (const el of fields) {
        if (el.type === 'hidden') continue;
        const wrapper = el.closest('[class*="col-"]');
        const labelText = (wrapper?.querySelector('.form-label')?.textContent || '').toLowerCase();
        const nameAttr = (el.name || '').toLowerCase();
        const valAttr = (el.value || '').toLowerCase();
        if (labelText.includes(raw) || nameAttr.includes(raw) || valAttr.includes(raw)) {
          el.scrollIntoView({ behavior: 'smooth', block: 'center' });
          el.focus();
          el.classList.add('field-highlight');
          setTimeout(() => el.classList.remove('field-highlight'), 1400);
          break;
        }
      }
    }

    document.getElementById('searchPlay')?.addEventListener('click', focusMatchingField);
    document.getElementById('searchInput')?.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        focusMatchingField();
      }
    });
  </script>
</body>
</html>