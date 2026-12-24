<?php
// =============================================
// ask-reponse.php - Page personnelle de l'hôtel pour répondre à une demande « ask ».
// Accès : ?t=<jeton 16 car.> (lien court /r-…). Seule l'empreinte du jeton est en base.
// L'hôtel ne voit pas l'email du voyageur : LaVache relaie la réponse.
// =============================================
require_once 'config.php';
require_once 'offres-lib.php';
require_once 'lavache-mail.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$tz = new DateTimeZone('Europe/Paris');
$today = lavacheAujourdhui();
$typesChambre = ['Simple', 'Double', 'Triple', 'Familliale', 'Suite'];

$token = (string) ($_GET['t'] ?? $_POST['t'] ?? '');
$d = null;
if (preg_match('/^[0-9a-f]{16}$/', $token)) {
    $st = $pdo->prepare("
        SELECT d.*, h.nom AS hotel_nom, h.telephone AS hotel_tel, h.url AS hotel_url, h.adresse, h.code_postal, h.ville
        FROM demandes_dispo d JOIN hotels h ON h.id = d.hotel_id
        WHERE d.token_hash = ? AND d.date_souhaitee >= ? LIMIT 1
    ");
    $st->execute([hash('sha256', $token), $today]);
    $d = $st->fetch() ?: null;
}

if (!$d) {
    usleep(400000);
    http_response_code(404);
    ?><!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lien invalide - LaVache</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
    <body class="bg-light"><div class="container py-5 text-center" style="max-width:480px">
    <img src="vache.png" width="64" alt="LaVache"><h1 class="h5 mt-3">Ce lien n'est plus valable</h1>
    <p class="text-muted small">La date demandée est passée ou le lien est incorrect.</p></div></body></html><?php
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$resultat = null; // 'oui' | 'non' | 'stop' après réponse
$v = ['type' => 'Double', 'prix' => '', 'note' => ''];
$dateFr = lavacheDateLongueFr($d['date_souhaitee']);
$dejaRepondu = $d['statut'] !== 'en_attente';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$dejaRepondu) {
    $action = (string) ($_POST['action'] ?? '');
    $v['type'] = trim((string) ($_POST['type_chambre'] ?? ''));
    $v['prix'] = trim((string) ($_POST['prix'] ?? ''));
    $v['note'] = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', trim((string) ($_POST['note'] ?? '')));
    $prix = (float) str_replace(',', '.', $v['prix']);
    $now = (new DateTime('now', $tz))->format('Y-m-d H:i:s');

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'Jeton de sécurité invalide. Rechargez la page.';
    } elseif ($action === 'oui' && !in_array($v['type'], $typesChambre, true)) {
        $error = 'Choisissez un type de chambre.';
    } elseif ($action === 'oui' && $prix < LAVACHE_PRIX_MIN) {
        $error = 'Le tarif minimum est de ' . number_format(LAVACHE_PRIX_MIN, 0, ',', ' ') . ' €.';
    } elseif ($action === 'oui' && $prix > 5000) {
        $error = 'Tarif non valide.';
    } elseif (mb_strlen($v['note']) > 300) {
        $error = 'La note est limitée à 300 caractères.';
    } elseif (in_array($action, ['oui', 'non', 'stop'], true)) {
        $statut = ($action === 'oui') ? 'oui' : 'non';
        // Mise à jour atomique : une seule réponse possible par demande.
        $up = $pdo->prepare("UPDATE demandes_dispo SET statut = ?, type_chambre = ?, prix = ?, note_hotel = ?, repondu_le = ? WHERE id = ? AND statut = 'en_attente'");
        $up->execute([$statut, $action === 'oui' ? $v['type'] : null, $action === 'oui' ? $prix : null,
                      ($action === 'oui' && $v['note'] !== '') ? $v['note'] : null, $now, (int) $d['id']]);
        if ($up->rowCount() === 1) {
            $resultat = $action;
            if ($action === 'stop') {
                $pdo->prepare('INSERT IGNORE INTO demandes_dispo_stop (hotel_id, created_at) VALUES (?, ?)')->execute([(int) $d['hotel_id'], $now]);
            }
            // Réponse relayée au voyageur.
            $ref = 'Demande n° ' . (int) $d['id'];
            $lienVoyageur = (preg_match('/^[0-9a-f]{16}$/', (string) ($d['token_voyageur'] ?? '')))
                ? lavacheBaseUrl() . '/v-' . $d['token_voyageur'] : '';
            if ($action === 'oui') {
                $contact = '';
                if (trim((string) $d['hotel_tel']) !== '') { $contact .= "Téléphone : " . $d['hotel_tel'] . "\n"; }
                if ($lienVoyageur !== '') {
                    $corps = "Bonjour,\n\nBonne nouvelle : l'hôtel « {$d['hotel_nom']} » ({$d['code_postal']} {$d['ville']}) "
                        . "a une chambre pour la nuit du {$dateFr}, à " . number_format($prix, 0, ',', ' ') . " €.\n\n"
                        . "Voir l'offre et réserver :\n{$lienVoyageur}\n\n"
                        . "Référence à donner à l'hôtel : LaVache - {$ref}\n\nLaVache";
                } else {
                    if (trim((string) $d['hotel_url']) !== '') { $contact .= "Site : " . $d['hotel_url'] . "\n"; }
                    $corps = "Bonne nouvelle !\n\nL'hôtel « {$d['hotel_nom']} » ({$d['code_postal']} {$d['ville']}) vous propose une chambre {$v['type']} "
                        . "à " . number_format($prix, 0, ',', ' ') . " € pour la nuit du {$dateFr}.\n"
                        . ($v['note'] !== '' ? "\nMessage de l'hôtel : " . $v['note'] . "\n" : '')
                        . "\nPour réserver, contactez directement l'hôtel en indiquant « LaVache - {$ref} » :\n{$contact}\n"
                        . "L'offre dépend de la disponibilité au moment de votre appel.\n\nLaVache";
                }
                lavacheEnvoyerMail((string) $d['email_voyageur'], 'Une chambre pour le ' . $dateFr . ' - LaVache', $corps);
            } else {
                $corps = "Bonjour,\n\nL'hôtel « {$d['hotel_nom']} » n'a pas de chambre à vous proposer pour la nuit du {$dateFr}.\n\n"
                    . "Découvrez les offres du jour sur https://lavache.app\n\nLaVache\n";
                lavacheEnvoyerMail((string) $d['email_voyageur'], 'Réponse de l\'hôtel pour le ' . $dateFr . ' - LaVache', $corps);
            }
        } else {
            $dejaRepondu = true;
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
  <title>Demande d'un voyageur - LaVache</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background:#f0f2f5; }
    .carte { max-width:520px; margin:0 auto; background:#fff; border:1px solid #e2e8f0; border-radius:.9rem; box-shadow:0 3px 12px rgba(15,23,42,.05); }
    .form-label { font-size:.78rem; font-weight:500; color:#374151; margin-bottom:.2rem; }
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
  <?php if ($resultat): ?>
    <div class="text-center py-3">
      <div class="fs-1"><?= $resultat === 'oui' ? '✅' : '👍' ?></div>
      <h1 class="h5"><?= $resultat === 'oui' ? 'Votre proposition est envoyée' : ($resultat === 'stop' ? 'C\'est noté' : 'Réponse envoyée') ?></h1>
      <p class="text-muted small mb-0">
        <?php if ($resultat === 'oui'): ?>Le voyageur reçoit votre tarif et vos coordonnées par email.
        <?php elseif ($resultat === 'stop'): ?>Vous ne recevrez plus de demandes de voyageurs par LaVache.
        <?php else: ?>Le voyageur est prévenu que vous n'avez pas de chambre.<?php endif; ?>
      </p>
    </div>
  <?php elseif ($dejaRepondu): ?>
    <h1 class="h5">Demande déjà traitée</h1>
    <p class="text-muted small mb-0">Vous avez déjà répondu à cette demande (<?= $h($dateFr) ?>).</p>
  <?php else: ?>
    <h1 class="h5 mb-1">Un voyageur cherche une chambre</h1>
    <p class="mb-1"><strong><?= $h($d['hotel_nom']) ?></strong></p>
    <p class="mb-2">Nuit du <strong><?= $h($dateFr) ?></strong></p>
    <?php if (trim((string) $d['message']) !== ''): ?>
      <p class="small bg-light rounded p-2 mb-3">« <?= $h($d['message']) ?> »</p>
    <?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= $h($error) ?></div><?php endif; ?>
    <form method="POST" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="t" value="<?= $h($token) ?>">
      <div class="row g-2 mb-2">
        <div class="col-7">
          <label class="form-label">Type de chambre</label>
          <select name="type_chambre" class="form-select">
            <?php foreach ($typesChambre as $t): ?>
              <option value="<?= $h($t) ?>"<?= $v['type'] === $t ? ' selected' : '' ?>><?= $h($t) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-5">
          <label class="form-label">Tarif (€)</label>
          <input type="text" name="prix" inputmode="decimal" class="form-control" value="<?= $h($v['prix']) ?>" placeholder="min. <?= (int) LAVACHE_PRIX_MIN ?>">
        </div>
      </div>
      <div class="mb-3">
        <label class="form-label">Message au voyageur (facultatif)</label>
        <textarea name="note" class="form-control" rows="2" maxlength="300" placeholder="Ex. petit-déjeuner inclus"><?= $h($v['note']) ?></textarea>
      </div>
      <div class="d-grid gap-2">
        <button class="btn btn-success" type="submit" name="action" value="oui">Oui, je propose cette chambre</button>
        <button class="btn btn-outline-secondary" type="submit" name="action" value="non">Non, nous sommes complets</button>
      </div>
      <div class="text-center mt-3">
        <button class="btn btn-link btn-sm text-muted" type="submit" name="action" value="stop" onclick="return confirm('Ne plus recevoir de demandes de voyageurs par LaVache ?');">Ne plus recevoir de demandes</button>
      </div>
    </form>
  <?php endif; ?>
  </div>
</div>
</body>
</html>
