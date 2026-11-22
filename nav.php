<?php
// =============================================
// nav.php - Barre de navigation partagée LaVache
// =============================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$isLoggedIn = !empty($_SESSION['user_id']);
$role       = strtolower(trim((string) ($_SESSION['role'] ?? '')));
$userNom    = (string) ($_SESSION['user_nom'] ?? $_SESSION['email'] ?? 'Compte');
$currentPage = basename((string) ($_SERVER['PHP_SELF'] ?? ''));

$navMax = isset($navMaxWidth) && trim((string) $navMaxWidth) !== ''
    ? (string) $navMaxWidth
    : 'var(--row-max, 1200px)';
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm mb-3">
  <div class="container-fluid" style="max-width: <?= htmlspecialchars($navMax, ENT_QUOTES, 'UTF-8') ?>;">
    <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="index.php">
      <img src="vache.png" alt="LaVache" width="28" height="28" style="object-fit: contain;">
      <span>LaVache</span>
    </a>

    <button
      class="navbar-toggler"
      type="button"
      data-bs-toggle="collapse"
      data-bs-target="#lavacheNavbar"
      aria-controls="lavacheNavbar"
      aria-expanded="false"
      aria-label="Afficher ou masquer le menu"
    >
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="lavacheNavbar">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
          <a
            class="nav-link<?= $currentPage === 'utilisateur.php' ? ' active' : '' ?>"
            href="utilisateur.php"
          >
            Offres du jour
          </a>
        </li>

        <?php if ($isLoggedIn && ($role === 'hotelier' || $role === 'admin')): ?>
          <li class="nav-item">
            <a
              class="nav-link<?= $currentPage === 'hotelier.php' ? ' active' : '' ?>"
              href="hotelier.php"
            >
              Espace Hôtelier
            </a>
          </li>
          <li class="nav-item">
            <a
              class="nav-link<?= $currentPage === 'mes-reservations.php' ? ' active' : '' ?>"
              href="mes-reservations.php"
            >
              Réservations
            </a>
          </li>
        <?php endif; ?>

        <?php if ($isLoggedIn && $role === 'admin'): ?>
          <li class="nav-item dropdown">
            <a
              class="nav-link dropdown-toggle<?= in_array($currentPage, ['admin.php', 'hotels.php', 'ajouter-hotel.php', 'admin-publier-offre.php', 'admin_commissions.php'], true) ? ' active' : '' ?>"
              href="#"
              role="button"
              data-bs-toggle="dropdown"
              aria-expanded="false"
            >
              Admin
            </a>
            <ul class="dropdown-menu dropdown-menu-dark">
              <li>
                <a class="dropdown-item<?= $currentPage === 'admin.php' ? ' active' : '' ?>" href="admin.php">
                  Tableau de bord
                </a>
              </li>
              <li>
                <a class="dropdown-item<?= $currentPage === 'hotels.php' ? ' active' : '' ?>" href="hotels.php">
                  Hôtels
                </a>
              </li>
              <li>
                <a class="dropdown-item<?= $currentPage === 'ajouter-hotel.php' ? ' active' : '' ?>" href="ajouter-hotel.php">
                  Ajouter un hôtel
                </a>
              </li>
              <li>
                <a class="dropdown-item<?= $currentPage === 'admin-publier-offre.php' ? ' active' : '' ?>" href="admin-publier-offre.php">
                  Publier une offre
                </a>
              </li>
              <li>
                <a class="dropdown-item<?= $currentPage === 'admin_commissions.php' ? ' active' : '' ?>" href="admin_commissions.php">
                  Commissions (21 €)
                </a>
              </li>
            </ul>
          </li>
        <?php endif; ?>
      </ul>

      <div class="d-flex align-items-center gap-2">
        <?php if ($isLoggedIn): ?>
          <span class="navbar-text text-light small me-1">
            <i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($userNom, ENT_QUOTES, 'UTF-8') ?>
          </span>
          <form method="post" action="logout.php" class="m-0">
            <input
              type="hidden"
              name="csrf_token"
              value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
            >
            <button type="submit" class="btn btn-outline-light btn-sm">
              Déconnexion
            </button>
          </form>
        <?php else: ?>
          <a
            href="connexion.php"
            class="btn btn-primary btn-sm<?= $currentPage === 'connexion.php' ? ' active' : '' ?>"
          >
            Connexion
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>