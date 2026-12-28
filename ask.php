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
            $tokenVoyageur = bin2hex(random_bytes(8)); // lien court /v-… : page de réponse pour le voyageur
            $pdo->prepare('INSERT INTO demandes_dispo (hotel_id, date_souhaitee, email_voyageur, message, token_hash, token_voyageur, ip_hash, created_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$hotelId, $v['date'], $v['email'], $v['message'] !== '' ? $v['message'] : null, hash('sha256', $token), $tokenVoyageur, $ipHash, $maintenant->format('Y-m-d H:i:s')]);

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
            $lignesMail = [['Hôtel', $hotel['nom']], ['Nuit du', $dateFr]];
            if ($v['message'] !== '') { $lignesMail[] = ['Message du voyageur', $v['message']]; }
            $html = lavacheMailHtml('Un voyageur demande une chambre',
                'Un voyageur a utilisé lavache.app pour demander si votre hôtel a une chambre. Répondez en un clic (oui avec un tarif, ou non) :', $lignesMail,
                'Répondre à la demande', $lienReponse,
                'LaVache est un site d\'offres d\'hôtels de dernière minute (lavache.app). Le voyageur ne connaît pas votre adresse : LaVache lui transmet votre réponse. Ce lien est personnel et valable jusqu\'à la date demandée. Pour ne plus recevoir ces demandes, utilisez « Ne plus recevoir de demandes » en bas de la page de réponse.');
            $envoye = lavacheEnvoyerMailHtml(trim((string) $hotel['email']), 'Demande de chambre pour le ' . $dateFr . ' - LaVache', $corps, $html);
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
    :root { --encre:#1f2937; --vert:#198754; --rouge:#dc3545; }
    html, body { min-height:100%; }
    body {
      margin:0; color:var(--encre);
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      background-color:#eef0f3;
      background-image:
        linear-gradient(180deg, rgba(255,255,255,.55), rgba(238,240,243,.85)),
        url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='120' height='120' viewBox='0 0 120 120'%3E%3Cg fill='none' stroke='%239aa5b4' stroke-width='1' stroke-linecap='round' opacity='.55'%3E%3Cpath d='M30 18v14M23 25h14M25 20l10 10M35 20L25 30'/%3E%3Cpath d='M88 78v10M83 83h10'/%3E%3Cpath d='M92 22l2 5 5 2-5 2-2 5-2-5-5-2 5-2z'/%3E%3Cpath d='M28 88l1.5 4 4 1.5-4 1.5-1.5 4-1.5-4-4-1.5 4-1.5z'/%3E%3Ccircle cx='60' cy='58' r='2'/%3E%3Ccircle cx='8' cy='60' r='1.5'/%3E%3Ccircle cx='112' cy='50' r='1.5'/%3E%3C/g%3E%3C/svg%3E");
      background-attachment: fixed;
    }
    .serif { font-family: "Cormorant Garamond", "Playfair Display", Georgia, "Times New Roman", serif; }
    .barre-haut { max-width:540px; margin:0 auto; display:flex; align-items:center; justify-content:space-between; }
    .marque { display:flex; align-items:center; gap:.5rem; font-size:1.15rem; color:inherit; text-decoration:none; }
    .lang { display:inline-flex; border:1px solid #cfd6de; background:rgba(255,255,255,.7); border-radius:.35rem; overflow:hidden; }
    .lang button { border:0; background:transparent; padding:.3rem .8rem; font-size:.8rem; letter-spacing:.12em; color:#6b7280; }
    .lang button.on { background:#e5e9ee; color:#111827; font-weight:700; }
    .carte {
      max-width:540px; margin:0 auto;
      background:rgba(255,255,255,.88);
      -webkit-backdrop-filter:blur(3px); backdrop-filter:blur(3px);
      border:1px solid #e2e8f0; border-radius:.9rem;
      box-shadow:0 6px 24px rgba(15,23,42,.10);
    }
    .accueil { text-align:center; padding:1.6rem 1.2rem 1.1rem; }
    .accueil .titre { font-style:italic; font-size:clamp(1.05rem, 6vw, 2.1rem); line-height:1.1; margin:0 0 .5rem; white-space:nowrap; }
    .accueil .hotel-nom { font-size:1.25rem; letter-spacing:.14em; text-transform:uppercase; margin:0; }
    .accueil .etoiles { color:#d9822b; letter-spacing:.1em; font-size:1rem; margin-top:.15rem; }
    .accueil .hotel-adr { font-size:.78rem; letter-spacing:.16em; text-transform:uppercase; color:#6b7280; margin:.4rem 0 0; }
    .filet { width:64px; height:2px; background:var(--encre); margin:.9rem auto; border:0; opacity:1; }
    .accueil .texte { font-size:1.12rem; line-height:1.55; color:#374151; margin:0 auto; max-width:28rem; }
    .corps { padding:0 1.2rem 1.3rem; }
    .form-label { font-size:.78rem; font-weight:500; color:#374151; margin-bottom:.2rem; }
    .form-control { border-radius:.6rem; background-color:rgba(255,255,255,.9); }
    .note { font-size:.74rem; color:#6b7280; }
    .btn-envoyer { background:var(--vert); border-color:var(--vert); color:#fff; border-radius:.6rem; font-weight:600; letter-spacing:.02em; }
    .btn-envoyer:hover, .btn-envoyer:focus { background:#157347; border-color:#146c43; color:#fff; }
    .piege { position:absolute; left:-9999px; height:0; overflow:hidden; }
    .pied { max-width:540px; margin:.8rem auto 0; text-align:center; font-size:.72rem; color:#6b7280; }
    @media (max-width:576px) {
      .accueil .hotel-nom { font-size:1.05rem; letter-spacing:.1em; }
      .accueil .texte { font-size:1.02rem; }
    }
  </style>
  <?php include __DIR__ . '/pwa-head.php'; ?>
</head>
<body>
<div class="container py-3">
  <div class="barre-haut mb-3">
    <a class="marque" href="index.php"><img src="vache.png" alt="LaVache" width="44" height="44"><span>LaVache</span></a>
    <div class="lang" role="group" aria-label="Langue / Language">
      <button type="button" id="langFr" class="on">FR</button>
      <button type="button" id="langEn">EN</button>
    </div>
  </div>

  <div class="carte">
  <?php if (!$hotel): ?>
    <div class="accueil">
      <h1 class="serif titre" data-fr="Hôtel introuvable" data-en="Hotel not found">Hôtel introuvable</h1>
      <hr class="filet">
      <p class="texte serif"><span data-fr="Ce lien n'est pas valide." data-en="This link is not valid.">Ce lien n'est pas valide.</span> <a href="index.php" data-fr="Retour aux offres" data-en="Back to offers">Retour aux offres</a></p>
    </div>
  <?php elseif ($fait): ?>
    <div class="accueil">
      <div class="fs-1">📨</div>
      <h1 class="serif titre" data-fr="Demande envoyée" data-en="Request sent">Demande envoyée</h1>
      <p class="hotel-nom serif"><?= $h($hotel['nom']) ?></p>
      <hr class="filet">
      <p class="texte serif" data-fr="Nous avons transmis votre demande à l'hôtel. S'il a une chambre, il vous répond à l'adresse que vous avez indiquée. Pensez à regarder vos courriers indésirables." data-en="We have passed your request to the hotel. If it has a room, it will reply to the address you gave. Please check your spam folder.">Nous avons transmis votre demande à l'hôtel. S'il a une chambre, il vous répond à l'adresse que vous avez indiquée. Pensez à regarder vos courriers indésirables.</p>
    </div>
    <div class="corps text-center">
      <?php if ($lienDev !== ''): ?>
        <div class="alert alert-warning small text-start">Test local : aucun email n'est envoyé. Lien de réponse de l'hôtel :<br><a href="<?= $h($lienDev) ?>"><?= $h($lienDev) ?></a></div>
      <?php endif; ?>
      <a class="btn btn-sm btn-outline-secondary" href="index.php" data-fr="Voir les offres du jour" data-en="See today's offers">Voir les offres du jour</a>
    </div>
  <?php elseif ($opposition): ?>
    <div class="accueil">
      <h1 class="serif hotel-nom"><?= $h($hotel['nom']) ?></h1>
      <hr class="filet">
      <p class="texte serif" data-fr="Cet hôtel ne reçoit pas de demandes par LaVache." data-en="This hotel does not receive requests through LaVache.">Cet hôtel ne reçoit pas de demandes par LaVache.</p>
    </div>
  <?php elseif ($injoignable): ?>
    <div class="accueil">
      <h1 class="serif hotel-nom"><?= $h($hotel['nom']) ?></h1>
      <hr class="filet">
      <p class="texte serif mb-3" data-fr="Nous n'avons pas d'adresse email pour cet hôtel." data-en="We have no email address for this hotel.">Nous n'avons pas d'adresse email pour cet hôtel.</p>
      <?php if (trim((string) $hotel['telephone']) !== ''): ?>
        <a class="btn btn-envoyer btn-sm px-3" href="tel:<?= $h(preg_replace('/[^0-9+]/', '', $hotel['telephone'])) ?>" data-fr="Appeler l'hôtel" data-en="Call the hotel">Appeler l'hôtel</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="accueil">
      <h1 class="serif titre" data-fr="Avez-vous une disponibilité ?" data-en="Do you have an availability?">Avez-vous une disponibilité ?</h1>
      <p class="hotel-nom serif"><?= $h($hotel['nom']) ?></p>
      <?php if ((int) $hotel['etoiles'] > 0): ?><div class="etoiles"><?= str_repeat('★', (int) $hotel['etoiles']) ?></div><?php endif; ?>
      <?php $adr = trim($hotel['code_postal'] . ' ' . $hotel['ville']); if ($adr !== ''): ?><p class="hotel-adr"><?= $h($adr) ?></p><?php endif; ?>
      <hr class="filet">
      <p class="texte serif" data-fr="Choisissez une date : l'hôtel vous répond s'il peut vous proposer une chambre et à quel tarif." data-en="Pick a date: the hotel will reply if it can offer you a room, and at what rate.">Choisissez une date : l'hôtel vous répond s'il peut vous proposer une chambre et à quel tarif.</p>
    </div>
    <div class="corps">
    <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= $h($error) ?></div><?php endif; ?>
    <form method="POST" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="h" value="<?= (int) $hotelId ?>">
      <div class="piege" aria-hidden="true"><label>Site <input type="text" name="site" tabindex="-1" autocomplete="off"></label></div>
      <div class="mb-2">
        <label class="form-label" for="date" data-fr="Date de la nuit *" data-en="Night of *">Date de la nuit *</label>
        <input type="date" id="date" name="date" class="form-control" value="<?= $h($v['date']) ?>" min="<?= $h($today) ?>" max="<?= $h($max) ?>" required>
      </div>
      <div class="mb-2">
        <label class="form-label" for="email" data-fr="Votre email (pour recevoir la réponse) *" data-en="Your email (to receive the reply) *">Votre email (pour recevoir la réponse) *</label>
        <input type="email" id="email" name="email" class="form-control" value="<?= $h($v['email']) ?>" required maxlength="190" autocomplete="email">
      </div>
      <div class="mb-3">
        <label class="form-label" for="message" data-fr="Message (facultatif)" data-en="Message (optional)">Message (facultatif)</label>
        <textarea id="message" name="message" class="form-control" rows="2" maxlength="300" data-fr-ph="Ex. 2 adultes, 1 enfant" data-en-ph="E.g. 2 adults, 1 child" placeholder="Ex. 2 adultes, 1 enfant"><?= $h($v['message']) ?></textarea>
      </div>
      <button class="btn btn-envoyer w-100" type="submit" data-fr="Envoyer ma demande" data-en="Send my request">Envoyer ma demande</button>
      <p class="note mt-2 mb-0" data-fr="Votre email n'est transmis qu'à LaVache, qui vous relaie la réponse de l'hôtel. Il n'est utilisé que pour cette demande." data-en="Your email is only passed to LaVache, which relays the hotel's reply. It is used only for this request.">Votre email n'est transmis qu'à LaVache, qui vous relaie la réponse de l'hôtel. Il n'est utilisé que pour cette demande.</p>
    </form>
    </div>
  <?php endif; ?>
  </div>
  <div class="pied">lavache.app</div>
</div>
<script>
(function () {
  function appliquer(lang) {
    document.documentElement.lang = lang;
    document.querySelectorAll('[data-fr]').forEach(function (el) {
      var t = el.getAttribute('data-' + lang);
      if (t !== null) { el.textContent = t; }
    });
    document.querySelectorAll('[data-fr-ph]').forEach(function (el) {
      el.setAttribute('placeholder', el.getAttribute('data-' + lang + '-ph') || '');
    });
    document.getElementById('langFr').classList.toggle('on', lang === 'fr');
    document.getElementById('langEn').classList.toggle('on', lang === 'en');
    try { localStorage.setItem('lavacheLangAsk', lang); } catch (e) {}
  }
  document.getElementById('langFr').addEventListener('click', function () { appliquer('fr'); });
  document.getElementById('langEn').addEventListener('click', function () { appliquer('en'); });
  var l = 'fr';
  try { l = localStorage.getItem('lavacheLangAsk') || ((navigator.language || 'fr').slice(0, 2) === 'fr' ? 'fr' : 'en'); } catch (e) {}
  if (l !== 'fr') { appliquer('en'); }
})();
</script>
</body>
</html>