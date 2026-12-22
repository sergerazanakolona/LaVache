<?php
// =============================================
// hotel-offre.php - Page personnelle de l'hôtelier (lien reçu par message)
// Fiche hôtel pré-remplie (corrigeable) + offre Saint-Sylvestre.
// Accès : ?t=<jeton>. Seule l'empreinte du jeton est en base.
// =============================================
require_once 'config.php';
require_once 'offres-lib.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

$token = (string) ($_GET['t'] ?? $_POST['t'] ?? '');
$hotel = null;
$invitationId = 0;

if (preg_match('/^(?:[0-9a-f]{16}|[0-9a-f]{48})$/', $token)) {
    $stmt = $pdo->prepare("
        SELECT i.id AS inv_id, h.id, h.nom, h.etoiles, h.adresse, h.code_postal, h.ville, h.telephone, h.email, h.url
        FROM hotel_invitations i JOIN hotels h ON h.id = i.hotel_id
        WHERE i.token_hash = ? AND i.expire_le >= ? LIMIT 1
    ");
    $stmt->execute([hash('sha256', $token), (new DateTime('now', new DateTimeZone('Europe/Paris')))->format('Y-m-d H:i:s')]);
    $hotel = $stmt->fetch() ?: null;
    if ($hotel) {
        $invitationId = (int) $hotel['inv_id'];
    }
}

if (!$hotel) {
    usleep(400000); // ralentit les essais au hasard
    http_response_code(404);
    ?><!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lien invalide - LaVache</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
    <body class="bg-light"><div class="container py-5 text-center" style="max-width:480px">
    <img src="vache.png" width="64" alt="LaVache"><h1 class="h5 mt-3">Ce lien n'est plus valable</h1>
    <p class="text-muted small">Il a expiré ou a été remplacé. Demandez-nous un nouveau lien.</p></div></body></html><?php
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$typesChambre = ['Simple', 'Double', 'Triple', 'Familliale', 'Suite'];
$sylvestre = lavacheDatesSpeciales()['31-12']['date'];
$hotelId = (int) $hotel['id'];

$error = '';
$succes = null;
$v = [
    'nom' => $hotel['nom'], 'etoiles' => (int) $hotel['etoiles'], 'adresse' => $hotel['adresse'],
    'code_postal' => $hotel['code_postal'], 'ville' => $hotel['ville'], 'telephone' => $hotel['telephone'],
    'email' => $hotel['email'], 'url' => $hotel['url'], 'type_chambre' => '', 'prix' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['nom', 'adresse', 'code_postal', 'ville', 'telephone', 'email', 'url', 'type_chambre'] as $k) {
        $v[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    $v['etoiles'] = max(1, min(5, (int) ($_POST['etoiles'] ?? 3)));
    $v['prix'] = trim((string) ($_POST['prix'] ?? ''));
    $prix = (float) str_replace(',', '.', $v['prix']);
    $url = $v['url'];

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'Jeton de sécurité invalide. Rechargez la page.';
    } elseif ($v['nom'] === '' || $v['adresse'] === '') {
        $error = "Le nom et l'adresse de l'hôtel sont obligatoires.";
    } elseif ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $error = "L'adresse email n'est pas valide.";
    } elseif ($url !== '' && !preg_match('#^https?://[^\s]+$#i', $url)) {
        $error = 'Le site web doit commencer par https:// (ou http://).';
    } elseif (!in_array($v['type_chambre'], $typesChambre, true)) {
        $error = 'Choisissez un type de chambre.';
    } elseif ($prix < LAVACHE_PRIX_MIN) {
        $error = 'Le tarif minimum est de ' . number_format(LAVACHE_PRIX_MIN, 0, ',', ' ') . ' €.';
    } elseif (mb_strlen($v['nom']) > 150 || mb_strlen($v['adresse']) > 255 || mb_strlen($url) > 255) {
        $error = 'Un des champs est trop long.';
    } else {
        $upd = $pdo->prepare("
            UPDATE hotels SET nom = ?, etoiles = ?, adresse = ?, code_postal = ?, ville = ?, telephone = ?, email = ?, url = ?
            WHERE id = ?
        ");
        $upd->execute([$v['nom'], $v['etoiles'], $v['adresse'], $v['code_postal'], $v['ville'], $v['telephone'], $v['email'], $url, $hotelId]);

        $res = lavachePublierOffre($pdo, $hotelId, $v['type_chambre'], $prix, $url !== '' ? $url : null, 'active', true, 0, $sylvestre);
        if ($res['ok']) {
            $pdo->prepare('UPDATE hotel_invitations SET derniere_utilisation = ? WHERE id = ?')
                ->execute([(new DateTime('now', new DateTimeZone('Europe/Paris')))->format('Y-m-d H:i:s'), $invitationId]);
            $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'lavache.app';
            $dir = (strpos($host, 'lavache.app') !== false) ? '' : rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
            $succes = [
                'type' => $v['type_chambre'], 'prix' => $prix, 'code' => $res['code'],
                'lien' => lavacheLienCourt($proto . '://' . $host . $dir, (string) $res['code']),
            ];
        } else {
            $error = $res['message'];
        }
    }
}

$moisFr = [1=>'janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
$dSyl = new DateTime($sylvestre);
$dateLongue = (int) $dSyl->format('j') . ' ' . $moisFr[(int) $dSyl->format('n')] . ' ' . $dSyl->format('Y');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Votre offre Saint-Sylvestre - LaVache</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background:#f0f2f5; }
    .carte { max-width:680px; margin:0 auto; background:#fff; border:1px solid #e2e8f0; border-radius:.9rem; box-shadow:0 3px 12px rgba(15,23,42,.05); }
    .form-label { font-size:.78rem; font-weight:500; color:#374151; margin-bottom:.2rem; }
    .titre-section { font-size:.78rem; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:#0d6efd; margin-bottom:.5rem; }
    .bloc-offre { border:2px solid #dc3545; border-radius:.75rem; padding:.9rem 1rem; background:#fff7f7; }
  </style>
  <?php include __DIR__ . '/pwa-head.php'; ?>
</head>
<body>
<div class="container py-3">
  <div class="d-flex align-items-center justify-content-center gap-2 mb-3">
    <img src="vache.png" alt="LaVache" width="44" height="44">
    <span class="fs-5">LaVache</span>
  </div>

  <div class="carte p-3 p-sm-4">
  <?php if ($succes): ?>
    <div class="text-center py-3">
      <div class="fs-1">✅</div>
      <h1 class="h5">Votre offre est publiée</h1>
      <p class="mb-1"><strong><?= $h($v['nom']) ?></strong></p>
      <p class="mb-1">Chambre <?= $h($succes['type']) ?> · <strong><?= number_format($succes['prix'], 0, ',', ' ') ?> €</strong> · nuit du <?= $h($dateLongue) ?></p>
      <p class="text-muted small mb-3">Code promo : <strong><?= $h($succes['code']) ?></strong></p>
      <div class="input-group input-group-sm mb-2">
        <input type="text" id="lienOffre" class="form-control" value="<?= $h($succes['lien']) ?>" readonly>
        <button class="btn btn-primary" type="button" id="copierOffre">Copier</button>
      </div>
      <p class="text-muted small mb-3">Partagez ce lien : il ouvre directement votre offre.</p>
      <a class="btn btn-sm btn-outline-secondary" href="hotel-offre.php?t=<?= $h($token) ?>">Modifier</a>
    </div>
  <?php else: ?>
    <h1 class="h5 mb-1">Bonjour, publiez votre offre Saint-Sylvestre</h1>
    <p class="text-muted small mb-3">Vérifiez les informations de votre hôtel (corrigez-les si besoin), puis saisissez votre offre. Elle est valable jusqu'à minuit le <?= $h($dateLongue) ?>.</p>
    <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= $h($error) ?></div><?php endif; ?>

    <form method="POST" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="t" value="<?= $h($token) ?>">

      <div class="titre-section">Votre hôtel</div>
      <div class="row g-2">
        <div class="col-sm-8">
          <label class="form-label">Nom de l'hôtel *</label>
          <input type="text" name="nom" class="form-control" value="<?= $h($v['nom']) ?>" required maxlength="150">
        </div>
        <div class="col-sm-4">
          <label class="form-label">Étoiles</label>
          <select name="etoiles" class="form-select">
            <?php for ($i = 1; $i <= 5; $i++): ?>
              <option value="<?= $i ?>"<?= (int) $v['etoiles'] === $i ? ' selected' : '' ?>><?= $i ?> ★</option>
            <?php endfor; ?>
          </select>
        </div>
        <div class="col-12">
          <label class="form-label">Adresse *</label>
          <input type="text" name="adresse" class="form-control" value="<?= $h($v['adresse']) ?>" required maxlength="255">
        </div>
        <div class="col-4 col-sm-3">
          <label class="form-label">Code postal</label>
          <input type="text" name="code_postal" class="form-control" value="<?= $h($v['code_postal']) ?>" maxlength="10">
        </div>
        <div class="col-8 col-sm-5">
          <label class="form-label">Ville</label>
          <input type="text" name="ville" class="form-control" value="<?= $h($v['ville']) ?>" maxlength="100">
        </div>
        <div class="col-12 col-sm-4">
          <label class="form-label">Téléphone</label>
          <input type="tel" name="telephone" class="form-control" value="<?= $h($v['telephone']) ?>" maxlength="30">
        </div>
        <div class="col-sm-6">
          <label class="form-label">Email</label>
          <input type="email" name="email" class="form-control" value="<?= $h($v['email']) ?>" maxlength="150">
        </div>
        <div class="col-sm-6">
          <label class="form-label">Site web (bouton « Réserver »)</label>
          <input type="url" name="url" class="form-control" value="<?= $h($v['url']) ?>" placeholder="https://www.votrehotel.fr" maxlength="255">
        </div>
      </div>

      <div class="bloc-offre mt-3">
        <div class="titre-section" style="color:#dc3545">Votre offre · nuit du <?= $h($dateLongue) ?></div>
        <div class="row g-2">
          <div class="col-7">
            <label class="form-label">Type de chambre *</label>
            <select name="type_chambre" class="form-select" required>
              <option value="">Choisir…</option>
              <?php foreach ($typesChambre as $t): ?>
                <option value="<?= $h($t) ?>"<?= $v['type_chambre'] === $t ? ' selected' : '' ?>><?= $h($t) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-5">
            <label class="form-label">Prix (€) *</label>
            <input type="number" name="prix" class="form-control" min="<?= (int) LAVACHE_PRIX_MIN ?>" step="1" value="<?= $h($v['prix']) ?>" placeholder="min <?= (int) LAVACHE_PRIX_MIN ?>" required inputmode="numeric">
          </div>
        </div>
        <div class="text-muted mt-2" style="font-size:.74rem">Tarif minimum <?= (int) LAVACHE_PRIX_MIN ?> €. Une offre = une nuit. En la renvoyant, vous remplacez votre offre précédente pour cette date.</div>
      </div>

      <button type="submit" class="btn btn-primary w-100 mt-3">Publier mon offre</button>
    </form>
  <?php endif; ?>
  </div>
</div>
<script>
  document.getElementById('copierOffre')?.addEventListener('click', function () {
    var el = document.getElementById('lienOffre'); el.select();
    navigator.clipboard ? navigator.clipboard.writeText(el.value) : document.execCommand('copy');
    this.textContent = 'Copié ✓';
  });
</script>
</body>
</html>