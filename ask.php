<?php
// =============================================
// ask.php - Le voyageur demande à un hôtel s'il a une chambre pour une date.
// Accès : ask.php?h=<id hôtel> (ou /ask-<id>). Pas de compte voyageur.
// Le voyageur ne voit jamais l'email de l'hôtel, l'hôtel ne voit jamais l'email du voyageur.
// =============================================
require_once 'config.php';
require_once 'offres-lib.php';
require_once 'lavache-mail.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('X-Robots-Tag: noindex, nofollow');

$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$tz = new DateTimeZone('Europe/Paris');
$maintenant = new DateTime('now', $tz);
$today = lavacheAujourdhui();
$max = (new DateTime('today', $tz))->modify('+365 days')->format('Y-m-d');

$hotelId = (int) ($_GET['h'] ?? $_POST['h'] ?? 0);
$hotel = null;
if ($hotelId > 0) {
    $st = $pdo->prepare('SELECT id, nom, etoiles, adresse, code_postal, ville, telephone, email FROM hotels WHERE id = ? LIMIT 1');
    $st->execute([$hotelId]);
    $hotel = $st->fetch() ?: null;
}
if (!$hotel) {
    http_response_code(404);
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$fait = false;
$lienDev = '';
$v = ['date' => $today, 'email' => '', 'message' => ''];

// Hôtel sans email exploitable, ou opposé aux demandes : pas de formulaire.
$injoignable = false;
$opposition = false;
if ($hotel) {
    $injoignable = !filter_var(trim((string) $hotel['email']), FILTER_VALIDATE_EMAIL);
    $q = $pdo->prepare('SELECT 1 FROM demandes_dispo_stop WHERE hotel_id = ?');
    $q->execute([$hotelId]);
    $opposition = (bool) $q->fetchColumn();
}

if ($hotel && !$injoignable && !$opposition && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $v['date'] = trim((string) ($_POST['date'] ?? ''));
    $v['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));
    $v['message'] = trim((string) ($_POST['message'] ?? ''));
    $v['message'] = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $v['message']);
    $dateOk = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['date']) && $v['date'] >= $today && $v['date'] <= $max
        && DateTime::createFromFormat('Y-m-d', $v['date']) !== false;
    $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|lavache-ask');

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'Jeton de sécurité invalide. Rechargez la page.';
    } elseif (trim((string) ($_POST['site'] ?? '')) !== '') {
        // Champ piège rempli par les robots : on fait semblant que tout va bien.
        $fait = true;
    } elseif (!$dateOk) {
        $error = "Choisissez une date à partir d'aujourd'hui (dans l'année qui vient).";
    } elseif (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['email']) > 190) {
        $error = "Votre adresse email n'est pas valide.";
    } elseif (mb_strlen($v['message']) > 300) {
        $error = 'Le message est limité à 300 caractères.';
    } else {
        $limite = (clone $maintenant)->modify('-1 hour')->format('Y-m-d H:i:s');
        $s1 = $pdo->prepare('SELECT COUNT(*) FROM demandes_dispo WHERE ip_hash = ? AND created_at >= ?');
        $s1->execute([$ipHash, $limite]);
        $jour = (clone $maintenant)->modify('-24 hours')->format('Y-m-d H:i:s');
        $s2 = $pdo->prepare('SELECT COUNT(*) FROM demandes_dispo WHERE hotel_id = ? AND created_at >= ?');
        $s2->execute([$hotelId, $jour]);
        $s3 = $pdo->prepare('SELECT COUNT(*) FROM demandes_dispo WHERE hotel_id = ? AND date_souhaitee = ? AND email_voyageur = ?');
        $s3->execute([$hotelId, $v['date'], $v['email']]);

        if ((int) $s1->fetchColumn() >= 3) {
            $error = 'Trop de demandes en peu de temps. Réessayez dans une heure.';
        } elseif ((int) $s2->fetchColumn() >= 5) {
            $error = "Cet hôtel a déjà reçu beaucoup de demandes aujourd'hui. Réessayez demain.";
        } elseif ((int) $s3->fetchColumn() > 0) {
            $error = 'Vous avez déjà envoyé cette demande à cet hôtel pour cette date.';
        } else {
            $token = bin2hex(random_bytes(8)); // 16 caractères : lien court /r-…
            $pdo->prepare('INSERT INTO demandes_dispo (hotel_id, date_souhaitee, email_voyageur, message, token_hash, ip_hash, created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$hotelId, $v['date'], $v['email'], $v['message'] !== '' ? $v['message'] : null, hash('sha256', $token), $ipHash, $maintenant->format('Y-m-d H:i:s')]);

            $lienReponse = lavacheBaseUrl() . '/r-' . $token;
            $dateFr = lavacheDateLongueFr($v['date']);
            $corps = "Bonjour,\n\n"
                . "Un voyageur demande si l'hôtel « {$hotel['nom']} » a une chambre pour la nuit du {$dateFr}.\n"
                . ($v['message'] !== '' ? "\nSon message : " . $v['message'] . "\n" : '')
                . "\nRépondez en un clic (oui avec un tarif, ou non) :\n{$lienReponse}\n\n"
                . "Le voyageur ne connaît pas votre adresse email : LaVache lui transmet votre réponse.\n"
                . "Ce lien est personnel et valable jusqu'à la date demandée.\n\n"
                . "LaVache - offres d'hôtels de dernière minute (https://lavache.app)\n"
                . "Vous ne souhaitez plus recevoir ces demandes ? Cliquez sur « Ne plus recevoir de demandes » en bas de la page ci-dessus.\n";
            $envoye = lavacheEnvoyerMail(trim((string) $hotel['email']), 'Demande de chambre pour le ' . $dateFr . ' - LaVache', $corps);
            if (!$envoye) {
                error_log('ask.php : email non envoyé pour la demande hôtel ' . $hotelId);
            }
            if (lavacheEstLocal()) {
                $lienDev = $lienReponse; // test local uniquement : aucun email n'est envoyé
            }
            $fait = true;
            $v = ['date' => $today, 'email' => '', 'message' => ''];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Demander une chambre - LaVache</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background:#f0f2f5; }
    .carte { max-width:520px; margin:0 auto; background:#fff; border:1px solid #e2e8f0; border-radius:.9rem; box-shadow:0 3px 12px rgba(15,23,42,.05); }
    .form-label { font-size:.78rem; font-weight:500; color:#374151; margin-bottom:.2rem; }
    .piege { position:absolute; left:-9999px; height:0; overflow:hidden; }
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
  <?php if (!$hotel): ?>
    <h1 class="h5">Hôtel introuvable</h1>
    <p class="text-muted small mb-0">Ce lien n'est pas valide. <a href="index.php">Retour aux offres</a></p>
  <?php elseif ($fait): ?>
    <div class="text-center py-3">
      <div class="fs-1">📨</div>
      <h1 class="h5">Demande envoyée</h1>
      <p class="mb-2">Nous avons transmis votre demande à <strong><?= $h($hotel['nom']) ?></strong>.</p>
      <p class="text-muted small mb-3">Si l'hôtel a une chambre, il vous répond à l'adresse que vous avez indiquée. Pensez à regarder vos courriers indésirables.</p>
      <?php if ($lienDev !== ''): ?>
        <div class="alert alert-warning small text-start">Test local : aucun email n'est envoyé. Lien de réponse de l'hôtel :<br><a href="<?= $h($lienDev) ?>"><?= $h($lienDev) ?></a></div>
      <?php endif; ?>
      <a class="btn btn-sm btn-outline-secondary" href="index.php">Voir les offres du jour</a>
    </div>
  <?php elseif ($opposition): ?>
    <h1 class="h5"><?= $h($hotel['nom']) ?></h1>
    <p class="text-muted small mb-0">Cet hôtel ne reçoit pas de demandes par LaVache.</p>
  <?php elseif ($injoignable): ?>
    <h1 class="h5"><?= $h($hotel['nom']) ?></h1>
    <p class="text-muted small mb-2">Nous n'avons pas d'adresse email pour cet hôtel.</p>
    <?php if (trim((string) $hotel['telephone']) !== ''): ?>
      <a class="btn btn-sm btn-primary" href="tel:<?= $h(preg_replace('/[^0-9+]/', '', $hotel['telephone'])) ?>">Appeler l'hôtel</a>
    <?php endif; ?>
  <?php else: ?>
    <h1 class="h5 mb-1">Avez-vous une chambre ?</h1>
    <p class="mb-1"><strong><?= $h($hotel['nom']) ?></strong><?= (int) $hotel['etoiles'] > 0 ? ' <span class="text-warning">' . str_repeat('★', (int) $hotel['etoiles']) . '</span>' : '' ?></p>
    <p class="text-muted small mb-3"><?= $h(trim($hotel['code_postal'] . ' ' . $hotel['ville'])) ?> · Choisissez une date : l'hôtel vous répond s'il peut vous proposer une chambre et à quel tarif.</p>
    <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= $h($error) ?></div><?php endif; ?>
    <form method="POST" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="h" value="<?= (int) $hotelId ?>">
      <div class="piege" aria-hidden="true"><label>Site <input type="text" name="site" tabindex="-1" autocomplete="off"></label></div>
      <div class="mb-2">
        <label class="form-label" for="date">Date de la nuit *</label>
        <input type="date" id="date" name="date" class="form-control" value="<?= $h($v['date']) ?>" min="<?= $h($today) ?>" max="<?= $h($max) ?>" required>
      </div>
      <div class="mb-2">
        <label class="form-label" for="email">Votre email (pour recevoir la réponse) *</label>
        <input type="email" id="email" name="email" class="form-control" value="<?= $h($v['email']) ?>" required maxlength="190" autocomplete="email">
      </div>
      <div class="mb-3">
        <label class="form-label" for="message">Message (facultatif)</label>
        <textarea id="message" name="message" class="form-control" rows="2" maxlength="300" placeholder="Ex. 2 adultes, 1 enfant"><?= $h($v['message']) ?></textarea>
      </div>
      <button class="btn btn-danger w-100" type="submit">Envoyer ma demande</button>
      <p class="text-muted mt-2 mb-0" style="font-size:.72rem">Votre email n'est transmis qu'à LaVache, qui vous relaie la réponse de l'hôtel. Il n'est utilisé que pour cette demande.</p>
    </form>
  <?php endif; ?>
  </div>
</div>
</body>
</html>
