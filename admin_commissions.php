<?php
// =============================================
// admin_commissions.php - Suivi des commissions (21 €)
// Rendu carte compacte harmonisé avec utilisateur.php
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

$flashMessage = null;
$flashType = 'success';

// Vérifie la présence de la table `commissions`
$hasCommissionsTable = false;
$commissionCols = [];
try {
    $tblStmt = $pdo->query("SHOW TABLES LIKE 'commissions'");
    $hasCommissionsTable = (bool) $tblStmt->fetchColumn();
    if ($hasCommissionsTable) {
        $colStmt = $pdo->query("SHOW COLUMNS FROM commissions");
        foreach ($colStmt->fetchAll() as $col) {
            $commissionCols[$col['Field']] = true;
        }
    }
} catch (Throwable $e) {
    $hasCommissionsTable = false;
}

// Traitement du marquage "payée" en POST + CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hasCommissionsTable) {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $flashMessage = "Jeton de sécurité invalide. Veuillez réessayer.";
        $flashType = 'danger';
    } else {
        $action = $_POST['action'] ?? '';
        $commissionId = isset($_POST['commission_id']) ? (int) $_POST['commission_id'] : 0;

        if ($action === 'marquer_payee' && $commissionId > 0) {
            try {
                if (!empty($commissionCols['payee_at'])) {
                    $upd = $pdo->prepare("
                        UPDATE commissions
                        SET statut = 'payee', payee_at = NOW()
                        WHERE id = :id
                    ");
                } else {
                    $upd = $pdo->prepare("
                        UPDATE commissions
                        SET statut = 'payee'
                        WHERE id = :id
                    ");
                }
                $upd->execute([':id' => $commissionId]);
                $flashMessage = "Commission #{$commissionId} marquée comme payée.";
            } catch (Throwable $e) {
                $flashMessage = "Impossible de mettre à jour la commission.";
                $flashType = 'danger';
            }
        }
    }
}

$statutFilter = $_GET['statut'] ?? 'tous';
if (!in_array($statutFilter, ['tous', 'a_payer', 'payee'], true)) {
    $statutFilter = 'tous';
}

$commissions = [];
$totalAPayer = 0.0;
$totalPayee  = 0.0;
$nbAPayer    = 0;
$nbPayee     = 0;

if ($hasCommissionsTable) {
    try {
        $montantExpr = !empty($commissionCols['montant']) ? "c.montant" : "21.00";
        $statutExpr  = !empty($commissionCols['statut']) ? "c.statut" : "'a_payer'";
        $dateExpr    = !empty($commissionCols['created_at']) ? "c.created_at" : "NULL";

        $sumSql = "
            SELECT
                COALESCE(SUM(CASE WHEN {$statutExpr} = 'payee' THEN {$montantExpr} ELSE 0 END), 0) AS total_payee,
                COALESCE(SUM(CASE WHEN {$statutExpr} <> 'payee' THEN {$montantExpr} ELSE 0 END), 0) AS total_a_payer,
                COALESCE(SUM(CASE WHEN {$statutExpr} = 'payee' THEN 1 ELSE 0 END), 0) AS nb_payee,
                COALESCE(SUM(CASE WHEN {$statutExpr} <> 'payee' THEN 1 ELSE 0 END), 0) AS nb_a_payer
            FROM commissions c
        ";
        $totals = $pdo->query($sumSql)->fetch();
        $totalPayee  = (float) ($totals['total_payee'] ?? 0);
        $totalAPayer = (float) ($totals['total_a_payer'] ?? 0);
        $nbPayee     = (int) ($totals['nb_payee'] ?? 0);
        $nbAPayer    = (int) ($totals['nb_a_payer'] ?? 0);

        $whereClause = '';
        $params = [];
        if ($statutFilter === 'payee') {
            $whereClause = "WHERE {$statutExpr} = 'payee'";
        } elseif ($statutFilter === 'a_payer') {
            $whereClause = "WHERE {$statutExpr} <> 'payee'";
        }

        $orderBy = !empty($commissionCols['created_at']) ? "c.created_at DESC, c.id DESC" : "c.id DESC";
        $listSql = "
            SELECT
                c.id,
                {$montantExpr} AS montant,
                {$statutExpr} AS statut,
                {$dateExpr} AS created_at,
                h.nom AS hotel_nom,
                h.etoiles AS hotel_etoiles,
                h.adresse AS hotel_adresse,
                h.code_postal AS hotel_cp,
                h.ville AS hotel_ville,
                h.logo AS hotel_logo,
                o.type_chambre,
                o.prix AS prix_offre
            FROM commissions c
            LEFT JOIN hotels h ON h.id = c.hotel_id
            LEFT JOIN offres o ON o.id = c.offre_id
            {$whereClause}
            ORDER BY {$orderBy}
        ";
        $stmt = $pdo->prepare($listSql);
        $stmt->execute($params);
        $commissions = $stmt->fetchAll();
    } catch (Throwable $e) {
        $flashMessage = "Erreur lors du chargement des commissions : " . $e->getMessage();
        $flashType = 'danger';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
  <title>LaVache Admin – Commissions</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --row-max: 960px;
      --nav-height: 44px;
    }
    body {
      background-color: #e9ecef;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }
    /* Masquer uniquement le bouton sandwich de nav.php */
    .navbar .navbar-toggler {
      display: none !important;
    }
    .page-wrap {
      max-width: var(--row-max);
      margin: 0.75rem auto;
      padding: 0 0.85rem 2.5rem;
    }

    /* Toolbar en haut avec titre + sous-titre + recherche + menu */
    .top-toolbar {
      position: sticky;
      top: var(--nav-height);
      z-index: 1020;
      background: #e8f1ff;
      border: 1px solid #c5d9f7;
      border-radius: 0.9rem;
      padding: 0.55rem 0.75rem;
      margin-bottom: 0.85rem;
      display: flex;
      flex-wrap: nowrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem 0.75rem;
      box-shadow: 0 3px 10px rgba(0, 0, 0, 0.06);
    }
    .toolbar-brand {
      display: inline-flex;
      align-items: center;
      gap: 0.55rem;
      min-width: 0;
      flex: 1 1 auto;
    }
    .toolbar-logo {
      width: 36px;
      height: 36px;
      border-radius: 0.55rem;
      object-fit: contain;
      background: #fff;
      border: 1px solid #d5e3f8;
      padding: 3px;
      flex-shrink: 0;
    }
    .toolbar-titles {
      min-width: 0;
      line-height: 1.15;
    }
    .toolbar-title {
      font-size: 0.96rem;
      font-weight: 700;
      color: #dc3545;
      margin: 0;
      font-variant: small-caps;
      letter-spacing: 0.02em;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .toolbar-subtitle {
      font-size: 0.72rem;
      color: #4b5563;
      margin-top: 0.12rem;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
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
      gap: 0.35rem;
      min-height: 34px;
      padding: 0.18rem 0.38rem;
      border-radius: 0.55rem;
      border: 1px solid #dee2e6;
      background: #fff;
    }
    .search-loupe {
      color: #6c757d;
      font-size: 0.9rem;
    }
    .filter-search {
      border: 1px solid #dee2e6;
      border-radius: 0.4rem;
      background: #f8f9fa;
      font-size: 0.8rem;
      min-height: 28px;
      padding: 0 0.5rem;
      width: 155px;
      max-width: 38vw;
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
      border-radius: 0.4rem;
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

    /* 3 cases KPI toujours côte à côte sur 1 ligne */
    .stat-card {
      border: none;
      border-radius: 0.9rem;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
    }
    .kpi-value-row {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 0.25rem 0.35rem;
      margin-bottom: 0.2rem;
    }
    .kpi-value {
      font-size: 0.96rem;
      line-height: 1.2;
      white-space: nowrap;
    }
    .kpi-filter-link {
      display: inline-flex;
      align-items: center;
      gap: 0.15rem;
      font-size: 0.72rem;
      font-weight: 600;
      text-decoration: none;
      line-height: 1.1;
      padding: 0.1rem 0.28rem;
      border-radius: 0.35rem;
      border: 1px solid currentColor;
      white-space: nowrap;
    }
    .kpi-filter-link.is-active {
      background-color: currentColor;
    }
    .kpi-filter-link.is-active span,
    .kpi-filter-link.is-active i {
      color: #ffffff;
    }
    .kpi-meta {
      font-size: 0.7rem;
      line-height: 1.15;
    }
    @media (min-width: 576px) {
      .toolbar-title { font-size: 1.05rem; }
      .toolbar-subtitle { font-size: 0.76rem; }
      .kpi-value { font-size: 1.25rem; }
      .kpi-filter-link { font-size: 0.78rem; }
      .kpi-meta { font-size: 0.78rem; }
    }
    @media (min-width: 768px) {
      .kpi-value { font-size: 1.45rem; }
    }

    /* Cartes commissions compactes */
    .dash-row {
      display: grid;
      grid-template-columns: minmax(0, 1fr) auto;
      align-items: center;
      gap: 0.5rem 0.75rem;
      background: #fff;
      border-radius: 0.85rem;
      padding: 0.55rem 0.7rem;
      margin-bottom: 0.55rem;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
      border: 1px solid rgba(0, 0, 0, 0.05);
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
      line-height: 1.26;
    }
    .hotel-line-1 {
      display: flex;
      align-items: center;
      gap: 0.35rem;
      min-width: 0;
    }
    .hotel {
      font-size: 0.93rem;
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
      font-size: 0.7rem;
      color: #ffc107;
      flex-shrink: 0;
    }
    .addr {
      font-size: 0.72rem;
      color: #6c757d;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .col-right {
      display: inline-flex;
      align-items: center;
      justify-content: flex-end;
      gap: 0.25rem;
      white-space: nowrap;
      flex-shrink: 0;
    }
    .price {
      font-size: 0.98rem;
      font-weight: 600;
      color: #198754;
    }
    .price.is-paid {
      color: #6c757d;
    }
    .arrow-pay {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      border: none;
      background: transparent;
      color: #198754;
      font-size: 1.05rem;
      font-weight: 700;
      line-height: 1;
      padding: 0 0.15rem;
      cursor: pointer;
    }
    .arrow-pay:hover {
      color: #157347;
    }
    .empty {
      background: #fff;
      border-radius: 1rem;
      padding: 2rem 1rem;
      text-align: center;
      color: #6c757d;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
    }

    @media (max-width: 576px) {
      .toolbar-title {
        font-size: 0.84rem;
      }
      .toolbar-subtitle {
        font-size: 0.66rem;
      }
      .dash-row {
        padding: 0.45rem 0.55rem;
        gap: 0.4rem;
      }
      .filter-search {
        width: 96px;
        font-size: 0.74rem;
        padding: 0 0.38rem;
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
    <!-- Toolbar en haut -->
    <div class="top-toolbar">
      <div class="toolbar-brand">
        <img src="vache.png" alt="LaVache" class="toolbar-logo">
        <div class="toolbar-titles">
          <h1 class="toolbar-title">Commissions partenaires</h1>
          <div class="toolbar-subtitle">Suivi par chambre vendue via LaVache</div>
        </div>
      </div>

      <div class="toolbar-right">
        <div class="case-search">
          <span class="search-loupe"><i class="bi bi-search"></i></span>
          <input type="search" id="searchInput" class="filter-search" placeholder="Hôtel, ville, chambre…" autocomplete="off">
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

    <?php if ($flashMessage !== null): ?>
      <div class="alert alert-<?= htmlspecialchars($flashType, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show py-2" role="alert">
        <?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
      </div>
    <?php endif; ?>

    <!-- Les 3 cases toujours alignées sur une seule ligne -->
    <div class="row g-2 g-md-3 mb-3 flex-nowrap">
      <div class="col-4">
        <div class="card stat-card h-100">
          <div class="card-body p-2 p-md-3">
            <div class="kpi-value-row">
              <span class="fw-bold text-warning kpi-value"><?= number_format($totalAPayer, 2, ',', ' ') ?> €</span>
              <a href="admin_commissions.php?statut=a_payer"
                 class="kpi-filter-link text-warning <?= $statutFilter === 'a_payer' ? 'is-active' : '' ?>"
                 title="Filtrer : à payer">
                <span>à payer</span>
                <i class="bi bi-arrow-down"></i>
              </a>
            </div>
            <div class="text-muted kpi-meta"><?= $nbAPayer ?> commission(s)</div>
          </div>
        </div>
      </div>
      <div class="col-4">
        <div class="card stat-card h-100">
          <div class="card-body p-2 p-md-3">
            <div class="kpi-value-row">
              <span class="fw-bold text-success kpi-value"><?= number_format($totalPayee, 2, ',', ' ') ?> €</span>
              <a href="admin_commissions.php?statut=payee"
                 class="kpi-filter-link text-success <?= $statutFilter === 'payee' ? 'is-active' : '' ?>"
                 title="Filtrer : Payées">
                <span>Payées</span>
                <i class="bi bi-arrow-down"></i>
              </a>
            </div>
            <div class="text-muted kpi-meta"><?= $nbPayee ?> commission(s)</div>
          </div>
        </div>
      </div>
      <div class="col-4">
        <div class="card stat-card h-100">
          <div class="card-body p-2 p-md-3">
            <div class="kpi-value-row">
              <span class="fw-bold text-primary kpi-value"><?= number_format($totalAPayer + $totalPayee, 2, ',', ' ') ?> €</span>
              <a href="admin_commissions.php?statut=tous"
                 class="kpi-filter-link text-primary <?= $statutFilter === 'tous' ? 'is-active' : '' ?>"
                 title="Filtrer : Toutes">
                <span>Toutes</span>
                <i class="bi bi-arrow-down"></i>
              </a>
            </div>
            <div class="text-muted kpi-meta"><?= $nbAPayer + $nbPayee ?> vente(s) confirmée(s)</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Liste des commissions en cartes compactes (.dash-row) -->
    <?php if (!$hasCommissionsTable): ?>
      <div class="empty">
        La table <code>commissions</code> n'existe pas encore en base de données.
      </div>
    <?php elseif (empty($commissions)): ?>
      <div class="empty">
        Aucune commission enregistrée pour ce filtre.
      </div>
    <?php else: ?>
      <?php foreach ($commissions as $com): ?>
        <?php
          $cid        = (int) $com['id'];
          $isPaid     = (($com['statut'] ?? '') === 'payee');
          $hotelNom   = trim((string) ($com['hotel_nom'] ?? 'Hôtel #' . $cid));
          $hotelVille = trim((string) ($com['hotel_ville'] ?? ''));
          $hotelCp    = trim((string) ($com['hotel_cp'] ?? ''));
          $hotelAdr   = trim((string) ($com['hotel_adresse'] ?? ''));
          $chambre    = trim((string) ($com['type_chambre'] ?? ''));
          $montantCom = number_format((float) ($com['montant'] ?? 21), 2, ',', ' ') . ' €';
          $dateText   = !empty($com['created_at'])
              ? date('d/m/Y H:i', strtotime((string) $com['created_at']))
              : '';

          $locParts = array_filter([$hotelAdr, trim($hotelCp . ' ' . $hotelVille)], static fn($v) => $v !== '');
          $metaParts = array_filter([
              '#' . $cid,
              !empty($locParts) ? implode(', ', $locParts) : '',
              $dateText,
          ], static fn($v) => $v !== '');
          $subLine = implode(' • ', $metaParts);

          $searchBlob = mb_strtolower(trim($cid . ' ' . $hotelNom . ' ' . $hotelVille . ' ' . $hotelCp . ' ' . $hotelAdr . ' ' . $chambre), 'UTF-8');
        ?>
        <article class="dash-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>">
          <div class="col-left">
            <img class="logo" src="<?= htmlspecialchars((string) ($com['hotel_logo'] ?? 'vache.png'), ENT_QUOTES, 'UTF-8') ?>" alt="">
            <div class="hotel-info">
              <div class="hotel-line-1">
                <span class="hotel"><?= htmlspecialchars($hotelNom, ENT_QUOTES, 'UTF-8') ?></span>
                <?php if (!empty($com['hotel_etoiles'])): ?>
                  <span class="stars"><?= str_repeat('★', max(1, min(5, (int) $com['hotel_etoiles']))) ?></span>
                <?php endif; ?>
              </div>
              <div class="addr" title="<?= htmlspecialchars($subLine, ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($subLine, ENT_QUOTES, 'UTF-8') ?>
              </div>
            </div>
          </div>

          <div class="col-right">
            <span class="price <?= $isPaid ? 'is-paid' : '' ?>"><?= $montantCom ?></span>
            <?php if (!$isPaid): ?>
              <form method="post" action="admin_commissions.php" class="d-inline m-0" onsubmit="return confirm('Confirmer le règlement de cette commission ?');">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="marquer_payee">
                <input type="hidden" name="commission_id" value="<?= $cid ?>">
                <button type="submit" class="arrow-pay" title="Marquer payée">&#8594;</button>
              </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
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
      document.querySelectorAll('.dash-row').forEach(row => {
        const ok = textMatch(row.dataset.search || '', q);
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