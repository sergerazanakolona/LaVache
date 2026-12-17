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

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flashMessage = null;
$flashType = 'success';

// Retrait d'une offre du jour (avant minuit) : POST + CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'retirer_offre') {
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $flashMessage = "Jeton de sécurité invalide. Veuillez réessayer.";
        $flashType = 'danger';
    } else {
        $stmt = $pdo->prepare("
            UPDATE offres SET statut = 'supprimee'
            WHERE id = ? AND statut IN ('active','inactive') AND date_offre >= CURDATE()
        ");
        $stmt->execute([(int) ($_POST['offre_id'] ?? 0)]);
        if ($stmt->rowCount() > 0) {
            $flashMessage = "Offre retirée.";
        } else {
            $flashMessage = "Cette offre ne peut plus être retirée (vendue, expirée ou déjà retirée).";
            $flashType = 'warning';
        }
    }
}

$nbHotels       = (int) $pdo->query("SELECT COUNT(*) FROM hotels")->fetchColumn();
$nbOffres       = (int) $pdo->query("SELECT COUNT(*) FROM offres WHERE statut = 'active' AND date_offre = CURDATE()")->fetchColumn();
$nbUsers        = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$nbReservations = (int) $pdo->query("SELECT COUNT(*) FROM commissions WHERE DATE(created_at) = CURDATE()")->fetchColumn();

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
    SELECT o.*, h.nom, h.etoiles, h.adresse, h.code_postal, h.ville, h.logo, h.telephone, h.email
    FROM offres o
    JOIN hotels h ON o.hotel_id = h.id
    ORDER BY {$orderBy}
    LIMIT 500
");
$dernieresOffres = $stmt->fetchAll();

// Regrouper l'historique complet par hotel_id pour la modale
$historiqueParHotel = [];
foreach ($dernieresOffres as $row) {
    $hid = (int) ($row['hotel_id'] ?? 0);
    if ($hid <= 0) {
        continue;
    }
    $dateRaw = trim((string) ($row['created_at'] ?? $row['date_publication'] ?? $row['expire_le'] ?? ''));
    $dateFmt = $dateRaw !== '' ? $dateRaw : '—';
    if ($dateRaw !== '' && strtotime($dateRaw) !== false) {
        $dateFmt = date('d/m/Y H:i', strtotime($dateRaw));
    }

    $historiqueParHotel[$hid][] = [
        'id'     => (int) ($row['id'] ?? 0),
        'type'   => trim((string) ($row['type_chambre'] ?? '')),
        'prix'   => number_format((float) ($row['prix'] ?? 0), 0, ',', ' ') . ' €',
        'statut' => trim((string) ($row['statut'] ?? '')),
        'date'   => $dateFmt,
    ];
}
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
      --nav-height: 66px;
    }
    body {
      background-color: #f0f2f5;
      margin: 0;
    }

    /* Masquer toute ancienne navbar résiduelle */
    body > nav.navbar:not(.lavache-navbar) {
      display: none !important;
    }

    /* Navbar unifiée issue de lavache.php */
    .navbar.lavache-navbar {
      min-height: 66px;
      padding: max(0.55rem, env(safe-area-inset-top)) 1rem 0.55rem 1rem !important;
      background-color: #ffffff;
      border-bottom: 2px solid #cbd5e1;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
      z-index: 1030;
    }

    .lavache-navbar .container-fluid {
      display: flex;
      align-items: center;
      justify-content: flex-start !important;
      gap: 0.75rem;
    }

    .lavache-navbar .navbar-brand {
      display: inline-flex;
      align-items: center;
      gap: 0.65rem;
      margin: 0 !important;
      padding: 0;
      font-size: 1.38rem;
      font-weight: 400 !important;
      color: #111827;
      letter-spacing: -0.01em;
      text-decoration: none;
      flex-shrink: 0;
    }

    .lavache-navbar .navbar-brand:hover {
      color: #0d6efd;
    }

    .lavache-navbar .navbar-brand img {
      width: 44px !important;
      height: 44px !important;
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
    }

    .nav-live-sub {
      font-size: 1.04rem;
      font-weight: 400 !important;
      color: #dc3545 !important;
      font-variant: small-caps;
      letter-spacing: 0.03em;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .nav-live-date {
      font-size: 0.85rem;
      font-weight: 400 !important;
      color: #6b7280;
      font-variant-numeric: tabular-nums;
      margin-top: 0.12rem;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .lavache-nav-right {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      flex-shrink: 0;
    }

    /* Champ de recherche intégré dans le navbar */
    .case-search {
      display: inline-flex;
      align-items: center;
      gap: 0.3rem;
      min-height: 34px;
      padding: 0.15rem 0.35rem;
      border-radius: 0.55rem;
      border: 1px solid #dee2e6;
      background: #f8fafc;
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
      background: #ffffff;
      font-size: 0.8rem;
      min-height: 26px;
      padding: 0 0.45rem;
      width: 150px;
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

    /* Bouton sandwich et menu flottant */
    .toolbar-menu-wrap {
      position: relative;
      flex-shrink: 0;
    }

    .nav-title-row {
      display: flex;
      align-items: center;
      gap: 0.55rem;
      min-width: 0;
    }

    .toolbar-toggler {
      width: 32px;
      height: 16px;
      padding: 0;
      border: 1px solid #d0d7de;
      border-radius: 0.4rem;
      background: #fff;
      color: #1f2328;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.85rem;
      line-height: 1;
      cursor: pointer;
      flex-shrink: 0;
    }

    .toolbar-toggler:hover,
    .toolbar-toggler:focus,
    .toolbar-toggler[aria-expanded="true"] {
      background: #f6f8fa;
      color: #000;
      border-color: #adb5bd;
    }

    .toolbar-menu-panel {
      display: none;
      position: absolute;
      top: calc(100% + 0.35rem);
      left: 0;
      right: auto;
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

    .sidebar {
      width: 240px;
      min-height: calc(100vh - var(--nav-height));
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

    /* Encadré publicitaire (alternance stricte 5 hôtels -> 1 pub) */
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
    .act-eye:hover {
      background: #d0e3ff;
      color: #0a58ca;
    }
    .act-del {
      background: #fff5f5;
      color: #dc3545;
      border-color: #f5c2c7;
    }

    /* Modale compacte historique hôtel + icônes Share, Call, Mail */
    .modal-compact .modal-dialog {
      max-width: 360px;
      margin: 0.75rem auto;
    }
    .modal-compact .modal-content {
      border-radius: 0.95rem;
      box-shadow: 0 10px 28px rgba(0,0,0,0.24);
      background-color: #ffffff;
      color: #111;
    }
    .modal-compact .modal-header {
      position: relative;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 0.6rem 1.8rem 0.25rem;
    }
    .modal-compact .modal-date {
      font-size: 0.72rem;
      color: #495057;
      font-weight: 600;
      font-variant-numeric: tabular-nums;
      text-align: center;
      white-space: nowrap;
    }
    .modal-compact .btn-close {
      position: absolute;
      right: 0.55rem;
      top: 50%;
      transform: translateY(-50%);
      margin: 0;
      font-size: 0.62rem;
      padding: 0.3rem;
    }
    .modal-compact .modal-body {
      padding: 0.25rem 0.9rem 0.85rem;
      text-align: center;
      line-height: 1.3;
    }
    .modal-compact .modal-hotel-line {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.3rem;
      flex-wrap: wrap;
    }
    .modal-compact .modal-hotel {
      font-size: 0.98rem;
      font-weight: 600;
      color: #000;
      text-transform: lowercase;
      font-variant: small-caps;
      letter-spacing: 0.03em;
    }
    .modal-compact .modal-addr {
      font-size: 0.73rem;
      color: #6c757d;
      margin-top: 0.15rem;
    }
    .modal-compact .modal-contact-icons {
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 0.6rem;
      margin: 0.6rem 0;
    }
    .modal-compact .modal-icon-btn {
      width: 34px;
      height: 34px;
      border-radius: 0.55rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: #f1f3f5;
      color: #212529;
      font-size: 0.92rem;
      text-decoration: none;
      border: 1px solid #dee2e6;
      cursor: pointer;
      transition: background 0.15s ease;
    }
    .modal-compact .modal-icon-btn:hover {
      background: #e2e6ea;
      color: #000;
    }
    .modal-compact .modal-icon-btn.is-off {
      opacity: 0.35;
      pointer-events: none;
    }
    .modal-history-title {
      font-size: 0.74rem;
      font-weight: 700;
      color: #0d6efd;
      text-transform: uppercase;
      letter-spacing: 0.03em;
      text-align: left;
      margin: 0.45rem 0 0.35rem;
    }
    .modal-history-list {
      max-height: 220px;
      overflow-y: auto;
      display: flex;
      flex-direction: column;
      gap: 0.32rem;
      text-align: left;
    }
    .modal-history-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.4rem;
      padding: 0.35rem 0.5rem;
      border-radius: 0.5rem;
      background: #f8f9fa;
      border: 1px solid #e9ecef;
      font-size: 0.75rem;
    }
    .modal-history-left {
      min-width: 0;
    }
    .modal-history-type {
      font-weight: 600;
      color: #212529;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .modal-history-date {
      font-size: 0.66rem;
      color: #6c757d;
    }
    .modal-history-right {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      flex-shrink: 0;
    }
    .modal-history-price {
      font-weight: 700;
      color: #dc3545;
      white-space: nowrap;
    }

    @media (max-width: 767.98px) {
      .sidebar {
        display: none;
      }
    }
    @media (max-width: 576px) {
      .navbar.lavache-navbar {
        min-height: 58px;
        padding: 0.45rem 0.75rem !important;
      }
      .lavache-navbar .container-fluid {
        gap: 0.45rem;
      }
      .lavache-navbar .navbar-brand img {
        width: 36px !important;
        height: 36px !important;
      }
      .nav-live-info {
        padding-left: 0.5rem;
      }
      .nav-live-sub {
        font-size: 0.88rem;
      }
      .nav-live-date {
        font-size: 0.72rem;
      }
      .filter-search {
        width: 88px;
        font-size: 0.74rem;
      }
      .toolbar-toggler {
        width: 30px;
        height: 15px;
        font-size: 0.8rem;
      }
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
  <?php include __DIR__ . '/pwa-head.php'; ?>
</head>
<body>
  <nav class="navbar lavache-navbar sticky-top" id="lavacheMainNavbar">
    <div class="container-fluid">
      <a class="navbar-brand" href="index.php" title="Accueil">
        <img src="vache.png" alt="LaVache">
      </a>

      <div class="nav-live-info" id="navLiveInfo">
        <div class="nav-title-row">
          <span class="nav-live-sub">Tableau de Bord</span>
          <div class="toolbar-menu-wrap" id="toolbarMenuWrap">
            <button type="button" class="toolbar-toggler" id="toolbarMenuToggle"
                    aria-label="Ouvrir le menu" aria-expanded="false" aria-controls="toolbarMenuPanel">
              <i class="bi bi-three-dots"></i>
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
        <span class="nav-live-date" id="navDateLine">Jeudi 3 décembre | 23:32:00</span>
      </div>

      <div class="lavache-nav-right">
        <div class="case-search">
          <span class="search-loupe"><i class="bi bi-search"></i></span>
          <input type="search" id="searchInput" class="filter-search" placeholder="Hôtel, chambre, ville…" autocomplete="off">
          <button type="button" class="search-play" id="searchPlay" title="Rechercher">
            <i class="bi bi-play-fill"></i>
          </button>
        </div>
      </div>
    </div>
  </nav>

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
        <a class="nav-link" href="admin-valider-vente.php"><i class="bi bi-check2-circle me-2"></i> Valider une vente</a>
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
      <!-- 4 cases compactes sur une même ligne (icône uniquement sur Utilisateurs) -->
      <div class="stats-strip">
        <div class="stat-mini">
          <div class="stat-mini-label">Hôtels inscrits</div>
          <div class="stat-mini-val"><?= $nbHotels ?></div>
        </div>
        <div class="stat-mini">
          <div class="stat-mini-label">Offres actives (aujourd'hui)</div>
          <div class="stat-mini-val"><?= $nbOffres ?></div>
        </div>
        <div class="stat-mini">
          <div class="stat-mini-label">Ventes du jour</div>
          <div class="stat-mini-val"><?= $nbReservations ?></div>
        </div>
        <div class="stat-mini">
          <div class="stat-mini-label">Utilisateurs</div>
          <div class="stat-mini-val"><i class="bi bi-people text-info"></i><?= $nbUsers ?></div>
        </div>
      </div>

      <?php if ($flashMessage !== null): ?>
        <div class="alert alert-<?= htmlspecialchars($flashType, ENT_QUOTES, 'UTF-8') ?> py-2 small"><?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <div id="offersList">
        <?php if (empty($dernieresOffres)): ?>
          <div class="bg-white rounded-3 p-4 text-center text-muted shadow-sm">Aucune offre</div>
        <?php else: ?>
          <?php foreach ($dernieresOffres as $offre): ?>
            <?php
              $oid     = (int) $offre['id'];
              $hid     = (int) ($offre['hotel_id'] ?? 0);
              $nom     = trim((string) ($offre['nom'] ?? ''));
              $etoiles = max(0, min(5, (int) ($offre['etoiles'] ?? 0)));
              $type    = trim((string) ($offre['type_chambre'] ?? ''));
              $prix    = number_format((float) ($offre['prix'] ?? 0), 0, ',', ' ');
              $ville   = trim((string) ($offre['ville'] ?? ''));
              $cp      = trim((string) ($offre['code_postal'] ?? ''));
              $adr     = trim((string) ($offre['adresse'] ?? ''));
              $exp     = trim((string) ($offre['expire_le'] ?? 'Minuit'));
              $stat    = trim((string) ($offre['statut'] ?? ''));
              $tel     = preg_replace('/[^0-9+]/', '', (string) ($offre['telephone'] ?? ''));
              $email   = trim((string) ($offre['email'] ?? ''));

              $locLine = trim($adr . ($ville !== '' ? ', ' . $ville : '') . ($cp !== '' ? ' ' . $cp : ''));
              $subLine = $locLine !== '' ? ($locLine . ' • Exp. ' . $exp) : ('Expire : ' . $exp);
              $codeSuivi = trim((string) ($offre['code_suivi'] ?? ''));
              if ($codeSuivi !== '') {
                  $subLine .= ' • ' . $codeSuivi;
              }
              $creeAujourdhui = substr((string) ($offre['created_at'] ?? ''), 0, 10) === date('Y-m-d');
              $retirable = $creeAujourdhui && in_array($stat, ['active', 'inactive'], true);
              $searchBlob = mb_strtolower(trim($nom . ' ' . $type . ' ' . $ville . ' ' . $cp . ' ' . $adr . ' ' . $stat), 'UTF-8');

              $telLink  = $tel !== '' ? 'tel:' . $tel : '';
              $mailLink = $email !== '' ? 'mailto:' . $email . '?subject=' . rawurlencode("LaVache Admin - {$nom}") : '';
              $historyJson = json_encode($historiqueParHotel[$hid] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
            ?>
            <article class="dash-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>">
              <div class="col-left">
                <img class="logo" src="<?= htmlspecialchars($offre['logo'] ?? 'vache.png', ENT_QUOTES, 'UTF-8') ?>" alt="">
                <div class="hotel-info">
                  <div class="hotel-line-1">
                    <span class="hotel"><?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if ($etoiles > 0): ?>
                      <span class="stars"><?= str_repeat('★', $etoiles) ?></span>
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
                <button type="button"
                        class="act act-eye btn-open-history"
                        title="Historique de l'hôtel"
                        data-bs-toggle="modal"
                        data-bs-target="#modalHotelHistory"
                        data-hotel="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
                        data-etoiles="<?= $etoiles ?>"
                        data-addr="<?= htmlspecialchars($locLine, ENT_QUOTES, 'UTF-8') ?>"
                        data-tel="<?= htmlspecialchars($telLink, ENT_QUOTES, 'UTF-8') ?>"
                        data-mail="<?= htmlspecialchars($mailLink, ENT_QUOTES, 'UTF-8') ?>"
                        data-history="<?= htmlspecialchars($historyJson ?: '[]', ENT_QUOTES, 'UTF-8') ?>">
                  <i class="bi bi-eye"></i>
                </button>
                <?php if ($retirable): ?>
                  <form method="post" class="m-0" onsubmit="return confirm('Retirer cette offre ?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="retirer_offre">
                    <input type="hidden" name="offre_id" value="<?= $oid ?>">
                    <button type="submit" class="act act-del" title="Retirer l'offre">
                      <i class="bi bi-trash"></i>
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
          <div id="noSearchResults" class="bg-white rounded-3 p-4 text-center text-muted shadow-sm d-none">
            Aucune offre ne correspond à votre recherche.
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Modale Historique de l'hôtel + Share, Phone, Mail -->
  <div class="modal fade modal-compact" id="modalHotelHistory" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header border-0">
          <span class="modal-date" id="mDate">— | 00:00:00</span>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <div class="modal-hotel-line">
            <span class="modal-hotel" id="mHotel"></span>
            <span class="stars" id="mStars"></span>
          </div>
          <div class="modal-addr" id="mAddr"></div>

          <div class="modal-contact-icons">
            <button type="button" id="mShareBtn" class="modal-icon-btn" title="Partager le contenu">
              <i class="bi bi-share"></i>
            </button>
            <a id="mCallLink" href="#" class="modal-icon-btn" title="Appeler l'hôtel">
              <i class="bi bi-telephone"></i>
            </a>
            <a id="mMailLink" href="#" class="modal-icon-btn" title="Envoyer un e-mail">
              <i class="bi bi-envelope"></i>
            </a>
          </div>

          <div class="modal-history-title">Historique de l'hôtel</div>
          <div class="modal-history-list" id="mHistoryList"></div>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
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
      const nav = document.getElementById('lavacheMainNavbar') || document.querySelector('.navbar');
      if (!nav) return;
      document.documentElement.style.setProperty('--nav-height', nav.offsetHeight + 'px');
    }

    function updateClocks() {
      const formatted = getFormattedFrenchDateTime();
      const navDateEl = document.getElementById('navDateLine');
      if (navDateEl) navDateEl.textContent = formatted;

      const modalEl = document.getElementById('modalHotelHistory');
      const mDateEl = document.getElementById('mDate');
      if (modalEl && modalEl.classList.contains('show') && mDateEl) {
        mDateEl.textContent = formatted;
      }
    }

    syncNavHeight();
    updateClocks();
    setInterval(updateClocks, 1000);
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

    // Alternance stricte 5 hôtels -> pub -> 5 hôtels (refreshAdsLayout)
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

    function applySearch() {
      const q = normalize(document.getElementById('searchInput')?.value || '');
      document.querySelectorAll('.dash-row').forEach(row => {
        const hay = normalize(row.dataset.search || '');
        const ok = !q || q.split(' ').filter(Boolean).every(part => hay.includes(part));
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

    // Modale Historique de l'hôtel + Share, Phone, Mail
    let currentModalShareText = '';
    let currentModalTitle = '';

    function escapeHtml(str) {
      return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    }

    document.querySelectorAll('.btn-open-history').forEach(btn => {
      btn.addEventListener('click', function () {
        const hotel = this.dataset.hotel || '';
        const etoiles = parseInt(this.dataset.etoiles || '0', 10);
        const addr = this.dataset.addr || '';
        const tel = this.dataset.tel || '';
        const mail = this.dataset.mail || '';
        let history = [];
        try {
          history = JSON.parse(this.dataset.history || '[]');
        } catch (e) {
          history = [];
        }

        const starsStr = etoiles > 0 ? '★'.repeat(etoiles) : '';
        document.getElementById('mDate').textContent = getFormattedFrenchDateTime();
        document.getElementById('mHotel').textContent = hotel;
        document.getElementById('mStars').textContent = starsStr;
        document.getElementById('mAddr').textContent = addr;

        const callLink = document.getElementById('mCallLink');
        if (tel) {
          callLink.href = tel;
          callLink.classList.remove('is-off');
        } else {
          callLink.href = '#';
          callLink.classList.add('is-off');
        }

        const mailLink = document.getElementById('mMailLink');
        if (mail) {
          mailLink.href = mail;
          mailLink.classList.remove('is-off');
        } else {
          mailLink.href = '#';
          mailLink.classList.add('is-off');
        }

        const listEl = document.getElementById('mHistoryList');
        if (!history.length) {
          listEl.innerHTML = '<div class="text-muted small text-center py-2">Aucun historique disponible pour cet hôtel.</div>';
        } else {
          listEl.innerHTML = history.map(item => {
            const isActive = (item.statut || '').toLowerCase() === 'active';
            const badgeClass = isActive ? 'bg-success' : 'bg-secondary';
            const badgeLabel = isActive ? 'Active' : (item.statut || 'Archivée');
            return `
              <div class="modal-history-item">
                <div class="modal-history-left">
                  <div class="modal-history-type">${escapeHtml(item.type || 'Offre')}</div>
                  <div class="modal-history-date">${escapeHtml(item.date || '')}</div>
                </div>
                <div class="modal-history-right">
                  <span class="modal-history-price">${escapeHtml(item.prix || '')}</span>
                  <span class="badge ${badgeClass}" style="font-size:0.64rem;">${escapeHtml(badgeLabel)}</span>
                </div>
              </div>
            `;
          }).join('');
        }

        const historyLines = history.map(item =>
          `• ${item.type || 'Offre'} : ${item.prix || ''} (${item.statut || '—'}) - ${item.date || ''}`
        ).join('\n');

        currentModalTitle = `Historique - ${hotel}`;
        currentModalShareText = [
          `${hotel}${starsStr ? ' ' + starsStr : ''}`,
          addr,
          '',
          'Historique des offres :',
          historyLines || 'Aucune offre enregistrée.'
        ].filter((line, i) => i !== 1 || line !== '').join('\n');
      });
    });

    document.getElementById('mShareBtn')?.addEventListener('click', async function () {
      if (!currentModalShareText) return;
      if (navigator.share) {
        try {
          await navigator.share({
            title: currentModalTitle,
            text: currentModalShareText
          });
          return;
        } catch (err) {
          if (err && err.name === 'AbortError') return;
        }
      }
      window.open('https://wa.me/?text=' + encodeURIComponent(currentModalShareText), '_blank', 'noopener');
    });
  </script>
</body>
</html>