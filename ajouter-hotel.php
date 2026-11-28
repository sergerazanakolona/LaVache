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
        $ville       = trim($_POST['ville'] ?? 'Paris');
        $telephone   = trim($_POST['telephone'] ?? '');
        $email_hotel = trim($_POST['email_hotel'] ?? '');
        $url         = trim($_POST['url'] ?? '');
        $logo        = trim($_POST['logo'] ?? 'vache.png');

        // Compte hôtelier (optionnel)
        $email_user  = trim($_POST['email_user'] ?? '');
        $nom_user    = trim($_POST['nom_user'] ?? '');
        $prenom_user = trim($_POST['prenom_user'] ?? '');
        $password    = $_POST['password'] ?? 'password';

        if ($nom === '' || $adresse === '') {
            $error = 'Le nom et l\'adresse de l\'hôtel sont obligatoires.';
        } else {
            try {
                $pdo->beginTransaction();

                $user_id = null;

                // Créer le compte hôtelier si email fourni
                if ($email_user !== '') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("
                        INSERT INTO users (email, password, role, nom, prenom, telephone)
                        VALUES (?, ?, 'hotelier', ?, ?, ?)
                    ");
                    $stmt->execute([$email_user, $hash, $nom_user, $prenom_user, $telephone]);
                    $user_id = $pdo->lastInsertId();
                } else {
                    // Sinon rattacher à un hôtelier existant (id=2 par défaut en test)
                    $user_id = 2;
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
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = 'Erreur : ' . $e->getMessage();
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
  <title>LaVache - Préenregistrer un hôtel</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --row-max: 900px;
      --nav-height: 44px;
    }
    body { background-color: #f0f2f5; }
    .navbar {
      padding-top: max(0.35rem, env(safe-area-inset-top));
      z-index: 1030;
    }
    /* Masquer uniquement le bouton sandwich de nav.php */
    .navbar .navbar-toggler {
      display: none !important;
    }
    .page-wrap {
      max-width: var(--row-max);
      margin: 1.25rem auto;
      padding: 0 0.85rem 2.5rem;
    }

    .page-header-bar {
      position: sticky;
      top: var(--nav-height);
      z-index: 1020;
      display: flex;
      flex-wrap: nowrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem 0.65rem;
      margin-bottom: 1rem;
      padding: 0.55rem 0.7rem;
      background: #e8f1ff;
      border-radius: 0.85rem;
      border: 1px solid #c5d9f7;
      box-shadow: 0 3px 10px rgba(0, 0, 0, 0.06);
    }
    .page-brand {
      display: inline-flex;
      align-items: center;
      gap: 0.55rem;
      min-width: 0;
    }
    .page-logo {
      width: 38px;
      height: 38px;
      object-fit: contain;
      border-radius: 0.6rem;
      background: #ffffff;
      border: 1px solid #dee2e6;
      padding: 3px;
      flex-shrink: 0;
    }
    .page-heading {
      font-weight: 700;
      font-size: 1.05rem;
      color: #dc3545;
      margin: 0;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .page-header-right {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      flex-shrink: 0;
    }

    .case-search {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      min-height: 34px;
      padding: 0.18rem 0.38rem;
      border-radius: 0.55rem;
      border: 1px solid #dee2e6;
      background: #fff;
      flex-shrink: 0;
    }
    .search-loupe {
      color: #6c757d;
      font-size: 0.92rem;
      line-height: 1;
    }
    .filter-search {
      border: 1px solid #dee2e6;
      border-radius: 0.42rem;
      background: #f8f9fa;
      font-size: 0.82rem;
      min-height: 28px;
      padding: 0 0.5rem;
      width: 155px;
    }
    .filter-search:focus {
      outline: none;
      border-color: #0d6efd;
      background: #fff;
    }
    .search-play {
      width: 28px;
      height: 28px;
      border: none;
      border-radius: 0.42rem;
      background: #198754;
      color: #fff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      font-size: 0.9rem;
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

    @media (max-width: 600px) {
      .page-heading {
        font-size: 0.92rem;
      }
      .filter-search {
        width: 96px;
        font-size: 0.75rem;
        padding: 0 0.4rem;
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
    }
  </style>
</head>
<body>
  <?php require_once 'nav.php'; ?>

  <div class="page-wrap">
    <div class="page-header-bar">
      <div class="page-brand">
        <img src="vache.png" alt="LaVache" class="page-logo">
        <h4 class="page-heading">Préenregistrer un hôtel</h4>
      </div>

      <div class="page-header-right">
        <div class="case-search">
          <span class="search-loupe"><i class="bi bi-search"></i></span>
          <input type="search" id="searchInput" class="filter-search"
                 placeholder="Champ, hôtel, ville…" autocomplete="off">
          <button type="button" class="search-play" id="searchPlay" title="Rechercher / Filtrer les champs">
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

    <?php if ($message): ?>
      <div class="alert alert-success"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="card shadow-sm">
      <div class="card-body p-4">
        <form method="POST">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
          <h5 class="mb-3">Informations hôtel</h5>
          <div class="row g-3">
            <div class="col-md-8">
              <label class="form-label">Nom de l'hôtel *</label>
              <input type="text" name="nom" class="form-control" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Étoiles</label>
              <select name="etoiles" class="form-select">
                <option value="1">1</option>
                <option value="2">2</option>
                <option value="3" selected>3</option>
                <option value="4">4</option>
                <option value="5">5</option>
              </select>
            </div>
            <div class="col-md-12">
              <label class="form-label">Adresse *</label>
              <input type="text" name="adresse" class="form-control" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Code postal</label>
              <input type="text" name="code_postal" class="form-control">
            </div>
            <div class="col-md-4">
              <label class="form-label">Ville</label>
              <input type="text" name="ville" class="form-control" value="Paris">
            </div>
            <div class="col-md-4">
              <label class="form-label">Téléphone</label>
              <input type="text" name="telephone" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Email hôtel</label>
              <input type="email" name="email_hotel" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">URL site web (pour Réserver)</label>
              <input type="url" name="url" class="form-control" placeholder="https://www.hotel.fr">
            </div>
            <div class="col-md-6">
              <label class="form-label">Logo (nom fichier)</label>
              <input type="text" name="logo" class="form-control" value="vache.png">
            </div>
          </div>

          <hr class="my-4">
          <h5 class="mb-3">Compte hôtelier (optionnel)</h5>
          <p class="text-muted small">Si tu remplis ces champs, un compte hôtelier est créé automatiquement.</p>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Email de connexion</label>
              <input type="email" name="email_user" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Mot de passe</label>
              <input type="text" name="password" class="form-control" value="password">
            </div>
            <div class="col-md-6">
              <label class="form-label">Nom</label>
              <input type="text" name="nom_user" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Prénom</label>
              <input type="text" name="prenom_user" class="form-control">
            </div>
          </div>

          <div class="mt-4">
            <button type="submit" class="btn btn-primary">
              <i class="bi bi-plus-circle"></i> Préenregistrer l'hôtel
            </button>
            <a href="hotels.php" class="btn btn-outline-secondary">Retour à la liste</a>
          </div>
        </form>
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

    // Recherche rapide dans les champs du formulaire (focus / surbrillance)
    function focusMatchingField() {
      const raw = (document.getElementById('searchInput')?.value || '').trim().toLowerCase();
      if (!raw) return;
      const fields = document.querySelectorAll('form input, form select');
      for (const el of fields) {
        if (el.type === 'hidden') continue;
        const labelText = (el.closest('.col-md-4, .col-md-6, .col-md-8, .col-md-12')?.querySelector('.form-label')?.textContent || '').toLowerCase();
        const nameAttr = (el.name || '').toLowerCase();
        const valAttr = (el.value || '').toLowerCase();
        if (labelText.includes(raw) || nameAttr.includes(raw) || valAttr.includes(raw)) {
          el.scrollIntoView({ behavior: 'smooth', block: 'center' });
          el.focus();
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