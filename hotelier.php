<?php
// =============================================
// hotelier.php / Liste & gestion des hôtels
// =============================================

require_once 'auth.php';
requireRole('admin');
require_once 'config.php';

$stmt = $pdo->query("
    SELECT h.*, u.email AS hotelier_email
    FROM hotels h
    LEFT JOIN users u ON u.id = h.user_id
    ORDER BY h.nom ASC
");
$hotels = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>LaVache Admin – Hôtels</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root { --row-max: 1400px; }
    body { background-color: #f0f2f5; }
    .sidebar {
      width: 260px;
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
      width: 40px;
      height: 40px;
      object-fit: contain;
    }
    .logo-row {
      width: 36px;
      height: 36px;
      object-fit: contain;
      border-radius: 8px;
      background: #f8f9fa;
      padding: 2px;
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
        <a class="nav-link" href="admin.php">
          <i class="bi bi-speedometer2 me-2"></i> Tableau de bord
        </a>
        <a class="nav-link active" href="hotels.php">
          <i class="bi bi-building me-2"></i> Hôtels
        </a>
        <a class="nav-link" href="ajouter-hotel.php">
          <i class="bi bi-plus-circle me-2"></i> Ajouter un hôtel
        </a>
        <a class="nav-link" href="admin-publier-offre.php">
          <i class="bi bi-tag me-2"></i> Publier une offre
        </a>
        <a class="nav-link" href="admin_commissions.php">
          <i class="bi bi-percent me-2"></i> Commissions
        </a>
        <a class="nav-link" href="utilisateur.php">
          <i class="bi bi-card-list me-2"></i> Offres du jour
        </a>
        <hr class="border-light my-3">
        <form method="post" action="logout.php" class="m-0">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
          <button type="submit" class="nav-link w-100 text-start border-0 bg-transparent">
            <i class="bi bi-box-arrow-left me-2"></i> Déconnexion
          </button>
        </form>
      </nav>
    </div>

    <!-- Contenu -->
    <div class="flex-grow-1 p-4">
      <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="mb-0">Hôtels inscrits</h4>
        <div class="d-flex gap-2">
          <a href="ajouter-hotel.php" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg"></i> Ajouter un hôtel
          </a>
          <a href="admin-publier-offre.php" class="btn btn-success btn-sm">
            <i class="bi bi-tag"></i> Publier une offre
          </a>
        </div>
      </div>

      <div class="card shadow-sm">
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th style="width:52px;"></th>
                  <th>Nom</th>
                  <th>Étoiles</th>
                  <th>Adresse</th>
                  <th>CP / Ville</th>
                  <th>Téléphone</th>
                  <th>Email</th>
                  <th>Hôtelier</th>
                  <th class="text-end">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($hotels)): ?>
                  <tr>
                    <td colspan="9" class="text-center text-muted py-4">
                      Aucun hôtel. <a href="ajouter-hotel.php">Ajouter un hôtel</a>
                    </td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($hotels as $hotel): ?>
                    <tr>
                      <td>
                        <img
                          src="<?= htmlspecialchars($hotel['logo'] ?? 'vache.png', ENT_QUOTES, 'UTF-8') ?>"
                          alt=""
                          class="logo-row">
                      </td>
                      <td class="fw-semibold"><?= htmlspecialchars($hotel['nom'], ENT_QUOTES, 'UTF-8') ?></td>
                      <td>
                        <?php if (!empty($hotel['etoiles'])): ?>
                          <span class="text-warning">
                            <?= str_repeat('★', max(1, min(5, (int)$hotel['etoiles']))) ?>
                          </span>
                        <?php else: ?>
                          <span class="text-muted">—</span>
                        <?php endif; ?>
                      </td>
                      <td class="small"><?= htmlspecialchars($hotel['adresse'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="small">
                        <?= htmlspecialchars(trim(($hotel['code_postal'] ?? '') . ' ' . ($hotel['ville'] ?? '')), ENT_QUOTES, 'UTF-8') ?: '—' ?>
                      </td>
                      <td class="small"><?= htmlspecialchars($hotel['telephone'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="small"><?= htmlspecialchars($hotel['email'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="small text-muted">
                        <?= htmlspecialchars($hotel['hotelier_email'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                      </td>
                      <td class="text-end text-nowrap">
                        <!-- Publier une offre pour CET hôtel -->
                        <a class="btn btn-sm btn-success"
                           href="admin-publier-offre.php?hotel_id=<?= (int)$hotel['id'] ?>"
                           title="Publier une offre">
                          <i class="bi bi-tag"></i> Offre
                        </a>
                        <a class="btn btn-sm btn-outline-primary"
                           href="ajouter-hotel.php?id=<?= (int)$hotel['id'] ?>"
                           title="Modifier">
                          <i class="bi bi-pencil"></i>
                        </a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <p class="text-muted small mt-3 mb-0">
        <?= count($hotels) ?> hôtel(s) —
        bouton <strong>Offre</strong> : ouvre le formulaire avec l’hôtel déjà sélectionné.
      </p>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>