<?php
// =============================================
// admin_commissions.php - Suivi des commissions (21 €)
// =============================================

require_once 'auth.php';
requireRole('admin');
require_once 'config.php';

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
                h.ville AS hotel_ville,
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
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>LaVache Admin – Commissions (21 €)</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root { --row-max: 1200px; }
    body { background-color: #f0f2f5; }
    .page-wrap {
      max-width: var(--row-max);
      margin: 1.25rem auto;
      padding: 0 0.85rem 2.5rem;
    }
    .stat-card {
      border: none;
      border-radius: 1rem;
      box-shadow: 0 0.25rem 0.75rem rgba(0, 0, 0, 0.06);
    }
  </style>
</head>
<body>
  <?php require_once 'nav.php'; ?>

  <div class="page-wrap">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <h1 class="h4 fw-bold mb-0">Commissions partenaires</h1>
        <div class="text-muted small">Commission fixe de 21,00 € par chambre vendue via LaVache</div>
      </div>
      <div class="d-flex gap-2">
        <a href="admin.php" class="btn btn-outline-secondary btn-sm">
          <i class="bi bi-speedometer2 me-1"></i>Tableau de bord
        </a>
        <a href="mes-reservations.php" class="btn btn-primary btn-sm">
          <i class="bi bi-calendar-check me-1"></i>Réservations à confirmer
        </a>
      </div>
    </div>

    <?php if ($flashMessage !== null): ?>
      <div class="alert alert-<?= htmlspecialchars($flashType, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
      </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
      <div class="col-md-4">
        <div class="card stat-card">
          <div class="card-body">
            <div class="text-muted small">À encaisser / à payer</div>
            <div class="fs-3 fw-bold text-warning"><?= number_format($totalAPayer, 2, ',', ' ') ?> €</div>
            <div class="small text-muted"><?= $nbAPayer ?> commission(s)</div>
          </div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="card stat-card">
          <div class="card-body">
            <div class="text-muted small">Commissions réglées</div>
            <div class="fs-3 fw-bold text-success"><?= number_format($totalPayee, 2, ',', ' ') ?> €</div>
            <div class="small text-muted"><?= $nbPayee ?> commission(s)</div>
          </div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="card stat-card">
          <div class="card-body">
            <div class="text-muted small">Volume total généré</div>
            <div class="fs-3 fw-bold text-primary"><?= number_format($totalAPayer + $totalPayee, 2, ',', ' ') ?> €</div>
            <div class="small text-muted"><?= $nbAPayer + $nbPayee ?> vente(s) confirmée(s)</div>
          </div>
        </div>
      </div>
    </div>

    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold"><i class="bi bi-percent me-1"></i>Détail des commissions</span>
        <div class="btn-group btn-group-sm" role="group" aria-label="Filtrer par statut">
          <a href="admin_commissions.php?statut=tous" class="btn <?= $statutFilter === 'tous' ? 'btn-primary' : 'btn-outline-primary' ?>">Toutes</a>
          <a href="admin_commissions.php?statut=a_payer" class="btn <?= $statutFilter === 'a_payer' ? 'btn-primary' : 'btn-outline-primary' ?>">À payer</a>
          <a href="admin_commissions.php?statut=payee" class="btn <?= $statutFilter === 'payee' ? 'btn-primary' : 'btn-outline-primary' ?>">Payées</a>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>#ID</th>
              <th>Date</th>
              <th>Hôtel</th>
              <th>Offre</th>
              <th class="text-end">Tarif chambre</th>
              <th class="text-end">Commission</th>
              <th class="text-center">Statut</th>
              <th class="text-end">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$hasCommissionsTable): ?>
              <tr>
                <td colspan="8" class="text-center text-muted py-4">
                  La table <code>commissions</code> n'existe pas encore en base de données.
                </td>
              </tr>
            <?php elseif (empty($commissions)): ?>
              <tr>
                <td colspan="8" class="text-center text-muted py-4">
                  Aucune commission enregistrée pour ce filtre.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($commissions as $com): ?>
                <?php
                  $cid = (int) $com['id'];
                  $isPaid = (($com['statut'] ?? '') === 'payee');
                ?>
                <tr>
                  <td>#<?= $cid ?></td>
                  <td class="small text-muted">
                    <?= !empty($com['created_at']) ? htmlspecialchars(date('d/m/Y H:i', strtotime((string) $com['created_at'])), ENT_QUOTES, 'UTF-8') : '—' ?>
                  </td>
                  <td>
                    <div class="fw-semibold"><?= htmlspecialchars((string) ($com['hotel_nom'] ?? 'Hôtel #' . $cid), ENT_QUOTES, 'UTF-8') ?></div>
                    <?php if (!empty($com['hotel_ville'])): ?>
                      <div class="small text-muted"><?= htmlspecialchars((string) $com['hotel_ville'], ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                  </td>
                  <td><?= htmlspecialchars((string) ($com['type_chambre'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="text-end">
                    <?= isset($com['prix_offre']) && $com['prix_offre'] !== null ? number_format((float) $com['prix_offre'], 0, ',', ' ') . ' €' : '—' ?>
                  </td>
                  <td class="text-end fw-bold text-success">
                    <?= number_format((float) ($com['montant'] ?? 21), 2, ',', ' ') ?> €
                  </td>
                  <td class="text-center">
                    <?php if ($isPaid): ?>
                      <span class="badge bg-success">Payée</span>
                    <?php else: ?>
                      <span class="badge bg-warning text-dark">À payer</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-end text-nowrap">
                    <?php if (!$isPaid): ?>
                      <form method="post" action="admin_commissions.php" class="d-inline m-0" onsubmit="return confirm('Confirmer le règlement de cette commission ?');">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="marquer_payee">
                        <input type="hidden" name="commission_id" value="<?= $cid ?>">
                        <button type="submit" class="btn btn-sm btn-success">
                          <i class="bi bi-check2 me-1"></i>Marquer payée
                        </button>
                      </form>
                    <?php else: ?>
                      <span class="text-muted small">Réglée</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>