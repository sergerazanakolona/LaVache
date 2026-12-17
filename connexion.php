<?php
// =============================================
// connexion.php
// Page de connexion unifiée LaVache (avec nav.php)
// =============================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function sanitizeRedirectTarget(string $raw): string
{
    $candidate = trim($raw);
    if ($candidate === '') {
        return '';
    }

    // Bloque les schémas externes (http:, https:, //, javascript:, etc.)
    if (preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $candidate)) {
        return '';
    }

    $parts = parse_url($candidate);
    if ($parts === false) {
        return '';
    }

    $path = basename((string) ($parts['path'] ?? ''));
    if ($path === '' || $path === '.' || $path === '..') {
        return '';
    }

    $safe = $path;
    if (!empty($parts['query'])) {
        $safe .= '?' . $parts['query'];
    }

    return $safe;
}

$redirectTarget = sanitizeRedirectTarget((string) ($_GET['redirect'] ?? $_POST['redirect'] ?? ''));
$errorParam     = trim((string) ($_GET['error'] ?? ''));
$loggedOut      = !empty($_GET['logout']);

$errorMessage = '';
if ($errorParam !== '') {
    $errorMessages = [
        'invalid' => 'Adresse e-mail ou mot de passe incorrect.',
        'empty'   => 'Veuillez renseigner votre adresse e-mail et votre mot de passe.',
        'session' => 'Votre session a expiré. Veuillez vous reconnecter.',
        'csrf'    => 'Jeton de sécurité invalide. Veuillez réessayer.',
    ];
    $errorMessage = $errorMessages[$errorParam] ?? 'Connexion impossible. Veuillez vérifier vos identifiants.';
}

$loginAction = 'login.php' . ($redirectTarget !== '' ? '?redirect=' . urlencode($redirectTarget) : '');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0d6efd">
  <title>LaVache – Connexion</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --row-max: 440px;
    }
    body {
      background-color: #f0f2f5;
      min-height: 100vh;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }
    .login-wrap {
      max-width: var(--row-max);
      margin: 2rem auto;
      padding: 0 0.85rem 2.5rem;
    }
    .login-card {
      border: none;
      border-radius: 1rem;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
    }
    .brand-logo {
      width: 56px;
      height: 56px;
      object-fit: contain;
      border-radius: 14px;
      background: #f8f9fa;
      border: 1px solid #dee2e6;
      padding: 6px;
    }
    .brand-title {
      font-weight: 700;
      color: #dc3545;
      text-transform: lowercase;
      font-variant: small-caps;
      letter-spacing: 0.03em;
    }
  </style>
  <?php include __DIR__ . "/pwa-head.php"; ?>
</head>
<body>
  <?php require_once 'nav.php'; ?>

  <div class="login-wrap">
    <div class="card login-card">
      <div class="card-body p-4">
        <div class="text-center mb-4">
          <img src="vache.png" alt="LaVache" class="brand-logo mb-2">
          <h1 class="h4 brand-title mb-1">LaVache</h1>
          <div class="text-muted small">Connexion à votre espace</div>
        </div>

        <?php if ($loggedOut): ?>
          <div class="alert alert-info py-2 small rounded-3" role="alert">
            <i class="bi bi-info-circle me-1"></i>Vous avez bien été déconnecté.
          </div>
        <?php endif; ?>

        <?php if ($errorMessage !== ''): ?>
          <div class="alert alert-danger py-2 small rounded-3" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-1"></i><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php endif; ?>

        <form method="post" action="<?= htmlspecialchars($loginAction, ENT_QUOTES, 'UTF-8') ?>">
          <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
          >
          <input
            type="hidden"
            name="redirect"
            value="<?= htmlspecialchars($redirectTarget, ENT_QUOTES, 'UTF-8') ?>"
          >

          <div class="mb-3">
            <label for="email" class="form-label fw-semibold">Adresse e-mail</label>
            <input
              type="email"
              class="form-control"
              id="email"
              name="email"
              placeholder="nom@exemple.fr"
              autocomplete="email"
              required
              autofocus
            >
          </div>

          <div class="mb-3">
            <label for="password" class="form-label fw-semibold">Mot de passe</label>
            <input
              type="password"
              class="form-control"
              id="password"
              name="password"
              placeholder="••••••••"
              autocomplete="current-password"
              required
            >
          </div>

          <div class="d-grid mt-4">
            <button type="submit" class="btn btn-primary btn-lg fw-semibold">
              <i class="bi bi-box-arrow-in-right me-1"></i>Se connecter
            </button>
          </div>
        </form>

        <hr class="my-4">

        <div class="text-center">
          <a href="utilisateur.php" class="text-decoration-none small">
            <i class="bi bi-arrow-left me-1"></i>Retour aux offres du jour
          </a>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>