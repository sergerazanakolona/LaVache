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
                        WHERE id = :id AND statut = 'a_payer'
                    ");
                } else {
                    $upd = $pdo->prepare("
                        UPDATE commissions
                        SET statut = 'payee'
                        WHERE id = :id AND statut = 'a_payer'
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
$financeParHotel = [];
$totalAPayer = 0.0;
$totalPayee  = 0.0;
$nbAPayer    = 0;
$nbPayee     = 0;

if ($hasCommissionsTable) {
    try {
        $montantExpr = !empty($commissionCols['montant']) ? "c.montant" : "21.00";
        $statutExpr  = !empty($commissionCols['statut']) ? "c.statut" : "'a_payer'";
        $dateExpr    = !empty($commissionCols['created_at']) ? "c.created_at" : "NULL";
        $nuitsExpr   = !empty($commissionCols['nuits']) ? "c.nuits" : "1";
        $refExpr     = !empty($commissionCols['reference_hotel']) ? "c.reference_hotel" : "NULL";
        $prixResaExpr = !empty($commissionCols['prix_reservation']) ? "c.prix_reservation" : "NULL";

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

        $orderBy = !empty($commissionCols['created_at']) ? "c.created_at DESC, c.id DESC" : "c.id DESC";
        $allSql = "
            SELECT
                c.id,
                c.hotel_id,
                {$montantExpr} AS montant,
                {$statutExpr} AS statut,
                {$dateExpr} AS created_at,
                {$nuitsExpr} AS nuits,
                {$refExpr} AS reference_hotel,
                {$prixResaExpr} AS prix_reservation,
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
            ORDER BY {$orderBy}
        ";
        $allRows = $pdo->query($allSql)->fetchAll();

        foreach ($allRows as $r) {
            $hid = (int) ($r['hotel_id'] ?? 0);
            $key = $hid > 0 ? (string) $hid : ('row_' . (int) $r['id']);

            if (!isset($financeParHotel[$key])) {
                $locParts = array_filter([
                    trim((string) ($r['hotel_adresse'] ?? '')),
                    trim(trim((string) ($r['hotel_cp'] ?? '')) . ' ' . trim((string) ($r['hotel_ville'] ?? '')))
                ], static fn($v) => $v !== '');

                $financeParHotel[$key] = [
                    'hotel'      => trim((string) ($r['hotel_nom'] ?? 'Hôtel #' . (int) $r['id'])),
                    'etoiles'    => max(0, min(5, (int) ($r['hotel_etoiles'] ?? 0))),
                    'addr'       => implode(', ', $locParts),
                    'a_payer'    => 0.0,
                    'nb_a_payer' => 0,
                    'payee'      => 0.0,
                    'nb_payee'   => 0,
                    'toutes'     => 0.0,
                    'nb_toutes'  => 0,
                    'items'      => [],
                ];
            }

            $m = (float) ($r['montant'] ?? 21);
            $paid = (($r['statut'] ?? '') === 'payee');

            if ($paid) {
                $financeParHotel[$key]['payee'] += $m;
                $financeParHotel[$key]['nb_payee']++;
            } else {
                $financeParHotel[$key]['a_payer'] += $m;
                $financeParHotel[$key]['nb_a_payer']++;
            }
            $financeParHotel[$key]['toutes'] += $m;
            $financeParHotel[$key]['nb_toutes']++;

            $financeParHotel[$key]['items'][] = [
                'id'      => (int) $r['id'],
                'chambre' => trim((string) ($r['type_chambre'] ?? 'Chambre'))
                    . ((int) ($r['nuits'] ?? 1) > 1 ? ' x' . (int) $r['nuits'] . ' nuits' : '')
                    . (!empty($r['reference_hotel']) ? ' - réf. ' . $r['reference_hotel'] : ''),
                'montant' => number_format($m, 2, ',', ' ') . ' €',
                'statut'  => $paid ? 'payee' : 'a_payer',
                'date'    => !empty($r['created_at']) ? date('d/m/Y H:i', strtotime((string) $r['created_at'])) : '—',
            ];
        }

        if ($statutFilter === 'payee') {
            $commissions = array_values(array_filter($allRows, static fn($r) => ($r['statut'] ?? '') === 'payee'));
        } elseif ($statutFilter === 'a_payer') {
            $commissions = array_values(array_filter($allRows, static fn($r) => ($r['statut'] ?? '') !== 'payee'));
        } else {
            $commissions = $allRows;
        }
    } catch (Throwable $e) {
        error_log('admin_commissions.php : ' . $e->getMessage());
        $flashMessage = "Erreur lors du chargement des commissions.";
        $flashType = 'danger';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
  <title>Commissions – LaVache Admin</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --row-max: 960px;
      --nav-height: 66px;
    }

    body {
      background-color: #e9ecef;
      color: #111827;
      margin: 0;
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

    .page-wrap {
      max-width: var(--row-max);
      margin: 0.65rem auto 0;
      padding: 0 0.85rem 2.5rem;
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
    .logo-btn {
      padding: 0;
      border: none;
      background: transparent;
      border-radius: 9px;
      cursor: pointer;
      flex-shrink: 0;
      line-height: 0;
      transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .logo-btn:hover,
    .logo-btn:focus {
      transform: scale(1.05);
      box-shadow: 0 0 0 2px #0d6efd;
    }
    .logo {
      width: 38px;
      height: 38px;
      border-radius: 9px;
      object-fit: contain;
      background: #f1f3f5;
      padding: 3px;
      display: block;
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

    /* Modale situation financière de l'hôtel */
    .modal-compact .modal-dialog {
      max-width: 375px;
      margin: 0.75rem auto;
    }
    .modal-compact .modal-content {
      border-radius: 0.95rem;
      box-shadow: 0 10px 28px rgba(0, 0, 0, 0.24);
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
      padding: 0.25rem 0.9rem 0.9rem;
      text-align: center;
      line-height: 1.3;
    }
    .modal-hotel-line {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.3rem;
      flex-wrap: wrap;
    }
    .modal-hotel {
      font-size: 1rem;
      font-weight: 600;
      color: #000;
      text-transform: lowercase;
      font-variant: small-caps;
      letter-spacing: 0.03em;
    }
    .modal-addr {
      font-size: 0.73rem;
      color: #6c757d;
      margin-top: 0.12rem;
    }
    .modal-fin-grid {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 0.4rem;
      margin: 0.65rem 0 0.55rem;
    }
    .modal-fin-box {
      border-radius: 0.65rem;
      padding: 0.45rem 0.3rem;
      background: #f8f9fa;
      border: 1px solid #e9ecef;
      text-align: center;
    }
    .modal-fin-label {
      font-size: 0.66rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.02em;
      margin-bottom: 0.15rem;
    }
    .modal-fin-val {
      font-size: 0.92rem;
      font-weight: 700;
      font-variant-numeric: tabular-nums;
      line-height: 1.15;
    }
    .modal-fin-count {
      font-size: 0.64rem;
      color: #6c757d;
      margin-top: 0.1rem;
    }
    .modal-fin-list-title {
      font-size: 0.72rem;
      font-weight: 700;
      color: #0d6efd;
      text-transform: uppercase;
      letter-spacing: 0.03em;
      text-align: left;
      margin: 0.4rem 0 0.3rem;
    }
    .modal-fin-list {
      max-height: 185px;
      overflow-y: auto;
      display: flex;
      flex-direction: column;
      gap: 0.3rem;
      text-align: left;
    }
    .modal-fin-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.4rem;
      padding: 0.32rem 0.48rem;
      border-radius: 0.5rem;
      background: #f8f9fa;
      border: 1px solid #e9ecef;
      font-size: 0.74rem;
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
        padding: 0 0.55rem 2rem;
      }
      .dash-row {
        padding: 0.45rem 0.55rem;
        gap: 0.4rem;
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
        <span class="nav-live-sub">Commissions</span>
        <span class="nav-live-date" id="navDateLine">Vendredi 4 décembre | 00:47:00</span>
      </div>

      <div class="lavache-nav-right">
        <div class="case-search" id="lavacheCaseSearch">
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
          $hid        = (int) ($com['hotel_id'] ?? 0);
          $finKey     = $hid > 0 ? (string) $hid : ('row_' . $cid);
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
          $nbNuits = (int) ($com['nuits'] ?? 1);
          $refHotel = trim((string) ($com['reference_hotel'] ?? ''));
          $metaParts = array_filter([
              '#' . $cid,
              $nbNuits > 1 ? $nbNuits . ' nuits' : '',
              $refHotel !== '' ? 'réf. ' . $refHotel : '',
              !empty($locParts) ? implode(', ', $locParts) : '',
              $dateText,
          ], static fn($v) => $v !== '');
          $subLine = implode(' • ', $metaParts);

          $searchBlob = mb_strtolower(trim($cid . ' ' . $refHotel . ' ' . $hotelNom . ' ' . $hotelVille . ' ' . $hotelCp . ' ' . $hotelAdr . ' ' . $chambre), 'UTF-8');

          $finData = $financeParHotel[$finKey] ?? [
              'hotel'      => $hotelNom,
              'etoiles'    => (int) ($com['hotel_etoiles'] ?? 0),
              'addr'       => implode(', ', $locParts),
              'a_payer'    => $isPaid ? 0.0 : (float) ($com['montant'] ?? 21),
              'nb_a_payer' => $isPaid ? 0 : 1,
              'payee'      => $isPaid ? (float) ($com['montant'] ?? 21) : 0.0,
              'nb_payee'   => $isPaid ? 1 : 0,
              'toutes'     => (float) ($com['montant'] ?? 21),
              'nb_toutes'  => 1,
              'items'      => [],
          ];
          $finJson = json_encode($finData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
          $logoSrc = trim((string) ($com['hotel_logo'] ?? ''));
          if ($logoSrc === '') {
              $logoSrc = 'vache.png';
          }
        ?>
        <article class="dash-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>">
          <div class="col-left">
            <button type="button"
                    class="logo-btn btn-hotel-finance"
                    title="Situation financière de l'hôtel"
                    data-bs-toggle="modal"
                    data-bs-target="#modalHotelFinance"
                    data-finance="<?= htmlspecialchars($finJson ?: '{}', ENT_QUOTES, 'UTF-8') ?>">
              <img class="logo" src="<?= htmlspecialchars($logoSrc, ENT_QUOTES, 'UTF-8') ?>" alt="Situation financière">
            </button>
            <div class="hotel-info">
              <div class="hotel-line-1">
                <span class="hotel"><?= htmlspecialchars($hotelNom, ENT_QUOTES, 'UTF-8') ?></span>
                <?php if (!empty($com['hotel_etoiles'])): ?>
                  <span class="stars"><?= str_repeat('★', max(1, min(5, (int) $com['hotel_etoiles']))) ?></span>
                <?php endif; ?>
              </div>
              <div class="addr"><?= htmlspecialchars($subLine, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
          </div>

          <div class="col-right">
            <span class="price <?= $isPaid ? 'is-paid' : '' ?>"><?= htmlspecialchars($montantCom, ENT_QUOTES, 'UTF-8') ?></span>
            <?php if (!$isPaid): ?>
              <button type="button"
                      class="arrow-pay btn-pay-commission"
                      data-cid="<?= $cid ?>"
                      data-hotel="<?= htmlspecialchars($hotelNom, ENT_QUOTES, 'UTF-8') ?>"
                      data-montant="<?= htmlspecialchars($montantCom, ENT_QUOTES, 'UTF-8') ?>"
                      title="Marquer comme payée">→</button>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
      <div id="noSearchResults" class="empty d-none">
        Aucune commission ne correspond à votre recherche.
      </div>
    <?php endif; ?>
  </div>

  <!-- Modale de situation financière de l'hôtel -->
  <div class="modal fade modal-compact" id="modalHotelFinance" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <div class="modal-date" id="finModalDate"></div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <div class="modal-hotel-line">
            <span class="modal-hotel" id="finHotelNom"></span>
            <span class="stars" id="finHotelStars"></span>
          </div>
          <div class="modal-addr" id="finHotelAddr"></div>

          <div class="modal-fin-grid">
            <div class="modal-fin-box">
              <div class="modal-fin-label text-warning">À payer</div>
              <div class="modal-fin-val text-warning" id="finAPayer">0,00 €</div>
              <div class="modal-fin-count" id="finNbAPayer">0 comm.</div>
            </div>
            <div class="modal-fin-box">
              <div class="modal-fin-label text-success">Payées</div>
              <div class="modal-fin-val text-success" id="finPayee">0,00 €</div>
              <div class="modal-fin-count" id="finNbPayee">0 comm.</div>
            </div>
            <div class="modal-fin-box">
              <div class="modal-fin-label text-primary">Toutes</div>
              <div class="modal-fin-val text-primary" id="finToutes">0,00 €</div>
              <div class="modal-fin-count" id="finNbToutes">0 comm.</div>
            </div>
          </div>

          <div class="modal-fin-list-title">Détail des commissions</div>
          <div class="modal-fin-list" id="finItemsList"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Formulaire caché POST + CSRF pour marquer une commission comme payée -->
  <form id="payCommissionForm" method="post" action="admin_commissions.php?statut=<?= htmlspecialchars($statutFilter, ENT_QUOTES, 'UTF-8') ?>" class="d-none">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="action" value="marquer_payee">
    <input type="hidden" name="commission_id" id="payCommissionId" value="">
  </form>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    function syncLavacheNavHeight() {
      const nav = document.getElementById('lavacheMainNavbar');
      if (nav) {
        document.documentElement.style.setProperty('--nav-height', nav.offsetHeight + 'px');
      }
    }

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

    function updateLavacheClock() {
      const el = document.getElementById('navDateLine');
      if (el) {
        el.textContent = getFormattedFrenchDateTime();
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

    // Confirmation marquage "payée" via →
    document.querySelectorAll('.btn-pay-commission').forEach(btn => {
      btn.addEventListener('click', function () {
        const cid = this.getAttribute('data-cid');
        const hotel = this.getAttribute('data-hotel') || '';
        const montant = this.getAttribute('data-montant') || '21,00 €';
        if (!cid) return;

        const msg = `Confirmer le paiement de ${montant} pour ${hotel} (commission #${cid}) ?`;
        if (window.confirm(msg)) {
          document.getElementById('payCommissionId').value = cid;
          document.getElementById('payCommissionForm').submit();
        }
      });
    });

    // Modale situation financière de l'hôtel au clic sur le logo
    function formatEur(val) {
      const num = Number(val || 0);
      return num.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
    }

    document.querySelectorAll('.btn-hotel-finance').forEach(btn => {
      btn.addEventListener('click', function () {
        let data = {};
        try {
          data = JSON.parse(this.getAttribute('data-finance') || '{}');
        } catch (e) {
          data = {};
        }

        document.getElementById('finModalDate').textContent = getFormattedFrenchDateTime();
        document.getElementById('finHotelNom').textContent = data.hotel || 'Hôtel';
        const stars = Math.max(0, Math.min(5, parseInt(data.etoiles || 0, 10)));
        document.getElementById('finHotelStars').textContent = stars > 0 ? '★'.repeat(stars) : '';
        document.getElementById('finHotelAddr').textContent = data.addr || '';

        const nbAPayer = parseInt(data.nb_a_payer || 0, 10);
        const nbPayee = parseInt(data.nb_payee || 0, 10);
        const nbToutes = parseInt(data.nb_toutes || 0, 10);

        document.getElementById('finAPayer').textContent = formatEur(data.a_payer);
        document.getElementById('finNbAPayer').textContent = `${nbAPayer} comm.`;

        document.getElementById('finPayee').textContent = formatEur(data.payee);
        document.getElementById('finNbPayee').textContent = `${nbPayee} comm.`;

        document.getElementById('finToutes').textContent = formatEur(data.toutes);
        document.getElementById('finNbToutes').textContent = `${nbToutes} comm.`;

        const listEl = document.getElementById('finItemsList');
        listEl.innerHTML = '';
        const items = Array.isArray(data.items) ? data.items : [];
        if (items.length === 0) {
          listEl.innerHTML = '<div class="text-muted small text-center py-2">Aucune commission enregistrée.</div>';
        } else {
          items.forEach(item => {
            const row = document.createElement('div');
            row.className = 'modal-fin-item';
            const badgeClass = item.statut === 'payee' ? 'bg-success' : 'bg-warning text-dark';
            const badgeLabel = item.statut === 'payee' ? 'Payée' : 'À payer';
            row.innerHTML = `
              <div>
                <strong>#${item.id}</strong> · ${item.chambre || 'Chambre'}
                <div class="text-muted" style="font-size: 0.66rem;">${item.date || ''}</div>
              </div>
              <div class="text-end">
                <div class="fw-bold">${item.montant}</div>
                <span class="badge ${badgeClass}" style="font-size: 0.62rem;">${badgeLabel}</span>
              </div>
            `;
            listEl.appendChild(row);
          });
        }
      });
    });

    // Recherche floue en temps réel
    function normalize(str) {
      return (str || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9\s]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
    }

    function applyFilter() {
      const q = normalize(document.getElementById('searchInput')?.value || '');
      const terms = q ? q.split(' ').filter(Boolean) : [];
      const rows = Array.from(document.querySelectorAll('.dash-row'));
      let visibleCount = 0;

      rows.forEach(row => {
        const hay = normalize(row.dataset.search || '');
        const ok = terms.length === 0 || terms.every(term => hay.includes(term));
        row.classList.toggle('is-hidden', !ok);
        if (ok) visibleCount += 1;
      });

      const emptyEl = document.getElementById('noSearchResults');
      if (emptyEl) {
        emptyEl.classList.toggle('d-none', !(rows.length > 0 && visibleCount === 0));
      }
    }

    const searchInput = document.getElementById('searchInput');
    const searchPlay = document.getElementById('searchPlay');

    searchInput?.addEventListener('input', applyFilter);
    searchInput?.addEventListener('search', applyFilter);
    searchInput?.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        applyFilter();
      }
    });
    searchPlay?.addEventListener('click', function (e) {
      e.preventDefault();
      applyFilter();
      searchInput?.focus();
    });
  </script>
</body>
</html>