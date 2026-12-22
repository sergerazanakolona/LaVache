<?php
// =============================================
// inviter-hotel.php - Créer le lien personnel d'un hôtel (Admin)
// Saisir le n° SQL de l'hôtel -> lien à envoyer : hotel-offre.php?t=...
// =============================================
require_once 'auth.php';
requireRole('admin');
require_once 'config.php';
require_once 'offres-lib.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

const LAVACHE_INVITATION_JOURS = 21;

$message = '';
$error = '';
$lien = '';
$hotelCree = null;

$proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$base = $proto . '://' . ($_SERVER['HTTP_HOST'] ?? 'lavache.app');
$dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
if (strpos($base, 'lavache.app') !== false) {
    $dir = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'Jeton de sécurité invalide. Rechargez la page.';
    } elseif (($_POST['action'] ?? '') === 'revoquer') {
        $stmt = $pdo->prepare('DELETE FROM hotel_invitations WHERE id = ?');
        $stmt->execute([(int) ($_POST['invitation_id'] ?? 0)]);
        $message = 'Lien révoqué : il ne fonctionne plus.';
    } else {
        $hotelId = (int) ($_POST['hotel_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id, nom, ville FROM hotels WHERE id = ? LIMIT 1');
        $stmt->execute([$hotelId]);
        $hotelCree = $stmt->fetch();
        if (!$hotelCree) {
            $error = 'Aucun hôtel avec ce numéro.';
        } else {
            $token = bin2hex(random_bytes(8)); // 16 caractères, lien court /p-…
            $now = new DateTime('now', new DateTimeZone('Europe/Paris'));
            $exp = (clone $now)->modify('+' . LAVACHE_INVITATION_JOURS . ' days');
            $ins = $pdo->prepare('INSERT INTO hotel_invitations (hotel_id, token_hash, expire_le, created_at) VALUES (?, ?, ?, ?)');
            $ins->execute([$hotelId, hash('sha256', $token), $exp->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s')]);
            $lien = $base . $dir . '/p-' . $token;
            $message = 'Lien créé. Copiez-le maintenant : il ne sera plus affiché (vous pourrez en créer un autre).';
        }
    }
}

$liste = $pdo->query("
    SELECT i.id, i.hotel_id, i.expire_le, i.created_at, i.derniere_utilisation, h.nom, h.ville
    FROM hotel_invitations i LEFT JOIN hotels h ON h.id = i.hotel_id
    ORDER BY i.id DESC LIMIT 30
")->fetchAll();
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex">
  <title>Inviter un hôtel - LaVache</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <?php include __DIR__ . '/pwa-head.php'; ?>
</head>
<body style="background:#f0f2f5">
<div class="container" style="max-width:760px">
  <div class="d-flex align-items-center gap-2 py-3">
    <a href="index.php"><img src="vache.png" alt="LaVache" width="40" height="40"></a>
    <h1 class="h5 mb-0">Inviter un hôtel</h1>
    <a href="hotels.php" class="btn btn-sm btn-outline-secondary ms-auto">Hôtels</a>
  </div>

  <?php if ($message): ?><div class="alert alert-success py-2 small"><?= $h($message) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= $h($error) ?></div><?php endif; ?>

  <?php if ($lien && $hotelCree): ?>
    <div class="card mb-3"><div class="card-body">
      <div class="fw-semibold mb-1"><?= $h($hotelCree['nom']) ?> <span class="text-muted fw-normal">(n° <?= (int) $hotelCree['id'] ?>, <?= $h($hotelCree['ville']) ?>)</span></div>
      <label class="form-label small mb-1">Lien personnel (valable <?= LAVACHE_INVITATION_JOURS ?> jours)</label>
      <div class="input-group input-group-sm mb-2">
        <input type="text" class="form-control" id="lienInv" value="<?= $h($lien) ?>" readonly>
        <button class="btn btn-primary" type="button" id="copierLien"><i class="bi bi-clipboard"></i> Copier</button>
      </div>
      <label class="form-label small mb-1">Message prêt à envoyer</label>
      <textarea class="form-control form-control-sm" id="msgInv" rows="5" readonly>Bonjour,

LaVache vous propose de publier une offre de dernière minute pour la Saint-Sylvestre. Vérifiez vos informations et saisissez votre offre en 2 minutes :
<?= $h($lien) ?>

Ce lien est personnel, merci de ne pas le partager.</textarea>
      <button class="btn btn-sm btn-outline-primary mt-2" type="button" id="copierMsg"><i class="bi bi-clipboard"></i> Copier le message</button>
    </div></div>
  <?php endif; ?>

  <div class="card mb-3"><div class="card-body">
    <form method="POST" class="row g-2 align-items-end">
      <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>">
      <div class="col-8 col-sm-6">
        <label class="form-label small mb-1">N° SQL de l'hôtel</label>
        <input type="number" name="hotel_id" class="form-control" min="1" placeholder="ex. 4352" required>
      </div>
      <div class="col-4 col-sm-6">
        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-link-45deg"></i> Créer le lien</button>
      </div>
    </form>
  </div></div>

  <div class="card mb-4"><div class="card-body">
    <div class="small fw-semibold mb-2">Derniers liens créés</div>
    <?php if (!$liste): ?><div class="text-muted small">Aucun pour l'instant.</div><?php endif; ?>
    <?php foreach ($liste as $r): ?>
      <form method="POST" class="d-flex align-items-center gap-2 border-top py-1 small">
        <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="revoquer">
        <input type="hidden" name="invitation_id" value="<?= (int) $r['id'] ?>">
        <div class="flex-grow-1">
          <strong>#<?= (int) $r['hotel_id'] ?></strong> <?= $h($r['nom']) ?> <span class="text-muted"><?= $h($r['ville']) ?></span><br>
          <span class="text-muted">expire le <?= $h(date('d/m/Y', strtotime($r['expire_le']))) ?> ·
          <?= $r['derniere_utilisation'] ? 'utilisé le ' . $h(date('d/m H:i', strtotime($r['derniere_utilisation']))) : 'pas encore utilisé' ?></span>
        </div>
        <button class="btn btn-sm btn-outline-danger" type="submit" onclick="return confirm('Révoquer ce lien ?')">Révoquer</button>
      </form>
    <?php endforeach; ?>
  </div></div>
</div>
<script>
  function copier(id, btn) {
    var el = document.getElementById(id);
    el.select();
    navigator.clipboard ? navigator.clipboard.writeText(el.value) : document.execCommand('copy');
    btn.textContent = 'Copié ✓';
  }
  document.getElementById('copierLien')?.addEventListener('click', function () { copier('lienInv', this); });
  document.getElementById('copierMsg')?.addEventListener('click', function () { copier('msgInv', this); });
</script>
</body>
</html>