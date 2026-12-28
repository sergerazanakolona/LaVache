<?php
// =============================================
// contact.php - Formulaire « Nous contacter » (réponse JSON).
// L'adresse de destination reste côté serveur : elle n'apparaît pas dans la page.
// =============================================
require_once 'config.php';
require_once 'lavache-mail.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

const LAVACHE_CONTACT_DEST = 'serge.razanakolona@lavache.app';

function contactRepondre(bool $ok, string $message, int $code = 200): void
{
    if (($_POST['lang'] ?? '') === 'en') {
        $en = [
            'Méthode non autorisée.' => 'Method not allowed.',
            'Session expirée. Rechargez la page.' => 'Session expired. Please reload the page.',
            'Merci, votre message a été envoyé.' => 'Thank you, your message has been sent.',
            'Veuillez réessayer dans quelques secondes.' => 'Please try again in a few seconds.',
            "Un message vient déjà d'être envoyé. Patientez une minute." => 'A message was just sent. Please wait a minute.',
            'Indiquez votre nom.' => 'Please enter your name.',
            'Adresse e-mail invalide.' => 'Invalid e-mail address.',
            'Écrivez votre message (3000 caractères maximum).' => 'Please write your message (3000 characters max).',
            'Envoi impossible pour le moment. Réessayez plus tard.' => 'Unable to send right now. Please try again later.',
            'Merci, votre message a été envoyé. Nous vous répondons rapidement.' => 'Thank you, your message has been sent. We will reply shortly.',
        ];
        $message = $en[$message] ?? $message;
    }
    header('Content-Type: application/json; charset=UTF-8');
    http_response_code($code);
    echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------------------------------------------------------------------
// GET : page « Nous contacter » (même style que ask.php)
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    $_SESSION['contact_ouvert'] = time();
    $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    header('Content-Type: text/html; charset=UTF-8');
    ?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Nous contacter - LaVache</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body {
      color:#1f2937;
      background-color:#eef0f3;
      background-image:
        linear-gradient(180deg, rgba(255,255,255,.55), rgba(238,240,243,.85)),
        url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='120' height='120' viewBox='0 0 120 120'%3E%3Cg fill='none' stroke='%239aa5b4' stroke-width='1' stroke-linecap='round' opacity='.55'%3E%3Cpath d='M30 18v14M23 25h14M25 20l10 10M35 20L25 30'/%3E%3Cpath d='M88 78v10M83 83h10'/%3E%3Cpath d='M92 22l2 5 5 2-5 2-2 5-2-5-5-2 5-2z'/%3E%3Cpath d='M28 88l1.5 4 4 1.5-4 1.5-1.5 4-1.5-4-4-1.5 4-1.5z'/%3E%3Ccircle cx='60' cy='58' r='2'/%3E%3Ccircle cx='8' cy='60' r='1.5'/%3E%3Ccircle cx='112' cy='50' r='1.5'/%3E%3C/g%3E%3C/svg%3E");
      background-attachment: fixed;
    }
    .carte { max-width:460px; margin:0 auto; background:rgba(255,255,255,.88); border:1px solid #e2e8f0; border-radius:.9rem; box-shadow:0 6px 24px rgba(15,23,42,.10); }
    .entete { display:flex; align-items:center; justify-content:center; gap:.6rem; padding:.8rem 1rem .2rem; }
    .lang-chip { margin-left: .5cm; border: 0; border-radius: .3rem; padding: .05rem .45rem; background: #efe9dc; color: #7a4a2b; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .8rem; font-weight: 400; line-height: 1.4; cursor: pointer; vertical-align: middle; }
    .lang-chip:hover, .lang-chip:focus { background: #e6dcc7; }
    .deco { text-align:center; padding-bottom:.2rem; }
    .lang { display:inline-flex; border:1px solid #cfd6de; background:rgba(255,255,255,.7); border-radius:.35rem; overflow:hidden; }
    .lang button { border:0; background:transparent; padding:.12rem .5rem; line-height:1.2; font-size:.7rem; letter-spacing:.1em; color:#6b7280; }
    .lang button.on { background:#e5e9ee; color:#111827; font-weight:700; }
    .entete img { width:44px; height:44px; border-radius:.6rem; object-fit:cover; }
    .nav-live-date { font-size:.85rem; color:#6b7280; font-variant-numeric:tabular-nums; white-space:nowrap; }
    .corps { padding:.8rem 1rem 1.1rem; }
    .form-control { border-radius:.6rem; background-color:rgba(255,255,255,.9); }
    .piege { position:absolute; left:-9999px; height:0; overflow:hidden; }
    .pied { max-width:460px; margin:.8rem auto 0; text-align:center; font-size:.72rem; color:#6b7280; }
  </style>
</head>
<body>
<div class="container px-2 py-3">
  <div class="carte">
    <div class="entete">
      <a href="index.php"><img src="vache.png" alt=""></a>
      <div style="line-height:1.25">
        <div class="d-flex align-items-center"><span style="font-weight:600;font-size:1.05rem" data-fr="Nous contacter" data-en="Contact us">Nous contacter</span><button type="button" class="lang-chip" id="langBtn" title="English version">.eng&gt;</button></div>
        <span class="nav-live-date" id="navDateLine">&nbsp;</span>
      </div>
    </div>
    <div class="deco"><svg class="deco-vert" width="96" height="10" viewBox="0 0 96 10" aria-hidden="true"><g fill="none" stroke="#198754" stroke-width="1" stroke-linecap="round"><path d="M2 5h38M56 5h38"/><path d="M48 1.5l3.5 3.5-3.5 3.5-3.5-3.5z"/></g></svg></div>
    <div class="corps">
      <form id="formContact" novalidate>
        <input type="hidden" name="lang" id="contactLang" value="fr">
        <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>">
        <div class="piege" aria-hidden="true"><input type="text" name="site" tabindex="-1" autocomplete="off"></div>
        <div class="mb-2"><input type="text" class="form-control form-control-sm" name="nom" placeholder="Votre nom *" data-ph-fr="Votre nom *" data-ph-en="Your name *" maxlength="120" required></div>
        <div class="mb-2"><input type="text" class="form-control form-control-sm" name="hotel" placeholder="Votre hôtel" data-ph-fr="Votre hôtel" data-ph-en="Your hotel" maxlength="160"></div>
        <div class="mb-2"><input type="email" class="form-control form-control-sm" name="email" placeholder="Votre e-mail *" data-ph-fr="Votre e-mail *" data-ph-en="Your e-mail *" maxlength="190" required></div>
        <div class="mb-2"><textarea class="form-control form-control-sm" name="message" rows="5" placeholder="Votre message *" data-ph-fr="Votre message *" data-ph-en="Your message *" maxlength="3000" required></textarea></div>
        <div id="contactRetour" class="small mb-2" role="status"></div>
        <div class="text-end"><button type="submit" class="btn btn-success btn-sm" id="contactEnvoyer"><i class="bi bi-send"></i> <span data-fr="Envoyer" data-en="Send">Envoyer</span></button></div>
      </form>
    </div>
  </div>
  <div class="pied">lavache.app</div>
</div>
<script>
  (function () {
    var langue = 'fr';
    function horloge() {
      var loc = langue === 'en' ? 'en-GB' : 'fr-FR';
      var now = new Date();
      var d = now.toLocaleDateString(loc, { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'Europe/Paris' });
      var t = now.toLocaleTimeString(loc, { hour12: false, timeZone: 'Europe/Paris' });
      document.getElementById('navDateLine').textContent = d.charAt(0).toUpperCase() + d.slice(1) + ' | ' + t;
    }
    function setLangue(l) {
      langue = l; document.documentElement.lang = l;
      document.querySelectorAll('[data-fr]').forEach(function (e) { e.textContent = e.getAttribute('data-' + l); });
      document.querySelectorAll('[data-ph-fr]').forEach(function (e) { e.placeholder = e.getAttribute('data-ph-' + l); });
      document.getElementById('contactLang').value = l;
      var chip = document.getElementById('langBtn');
      chip.textContent = l === 'fr' ? '.eng>' : '.fra>';
      chip.title = l === 'fr' ? 'English version' : 'Version française';
      horloge();
    }
    document.getElementById('langBtn').addEventListener('click', function () { setLangue(langue === 'fr' ? 'en' : 'fr'); });
    if (new URLSearchParams(location.search).get('lang') === 'en') { setLangue('en'); }
    horloge(); setInterval(horloge, 1000);
    var f = document.getElementById('formContact');
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var retour = document.getElementById('contactRetour'), bt = document.getElementById('contactEnvoyer');
      retour.className = 'small mb-2'; retour.textContent = ''; bt.disabled = true;
      fetch('contact.php', { method: 'POST', body: new FormData(f), credentials: 'same-origin' })
        .then(function (r) { return r.json().catch(function () { return { ok: false, message: langue === 'en' ? 'Error. Please try again.' : 'Erreur. Réessayez.' }; }); })
        .then(function (d) {
          retour.className = 'small mb-2 ' + (d.ok ? 'text-success' : 'text-danger');
          retour.textContent = d.message || '';
          if (d.ok) { f.reset(); setTimeout(function () { bt.disabled = false; }, 60000); } else { bt.disabled = false; }
        })
        .catch(function () { retour.className = 'small mb-2 text-danger'; retour.textContent = langue === 'en' ? 'Connection error. Please try again.' : 'Erreur de connexion. Réessayez.'; bt.disabled = false; });
    });
  })();
</script>
</body>
</html>
<?php
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    contactRepondre(false, 'Méthode non autorisée.', 405);
}
$csrf = (string) ($_POST['csrf_token'] ?? '');
if ($csrf === '' || empty($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], $csrf)) {
    contactRepondre(false, 'Session expirée. Rechargez la page.', 403);
}
// Piège à robots : champ caché qui doit rester vide, et délai minimal avant l'envoi
if (trim((string) ($_POST['site'] ?? '')) !== '') {
    contactRepondre(true, 'Merci, votre message a été envoyé.');
}
$ouvert = (int) ($_SESSION['contact_ouvert'] ?? 0);
if ($ouvert > 0 && time() - $ouvert < 3) {
    contactRepondre(false, 'Veuillez réessayer dans quelques secondes.', 429);
}
// Une seule demande par minute et par visiteur
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$verrou = sys_get_temp_dir() . '/lavache_contact_' . md5($ip);
if ((int) ($_SESSION['contact_dernier'] ?? 0) > time() - 60 || (is_file($verrou) && filemtime($verrou) > time() - 60)) {
    contactRepondre(false, 'Un message vient déjà d\'être envoyé. Patientez une minute.', 429);
}

$nom     = trim((string) ($_POST['nom'] ?? ''));
$hotel   = trim((string) ($_POST['hotel'] ?? ''));
$email   = trim((string) ($_POST['email'] ?? ''));
$message = trim((string) ($_POST['message'] ?? ''));

if ($nom === '' || mb_strlen($nom) > 120 || mb_strlen($hotel) > 160) {
    contactRepondre(false, 'Indiquez votre nom.', 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190 || preg_match('/[\r\n]/', $email)) {
    contactRepondre(false, 'Adresse e-mail invalide.', 422);
}
if (mb_strlen($message) < 5 || mb_strlen($message) > 3000) {
    contactRepondre(false, 'Écrivez votre message (3000 caractères maximum).', 422);
}

$texte = "Message reçu via le formulaire « Nous contacter » de lavache.app\n\n"
       . "Nom : $nom\n"
       . "Hôtel : " . ($hotel !== '' ? $hotel : '(non précisé)') . "\n"
       . "E-mail : $email\n\n"
       . "Message :\n$message\n";
$sujet = 'Contact lavache.app : ' . str_replace(["\r", "\n"], ' ', mb_substr($nom, 0, 80));

if (!lavacheEnvoyerMail(LAVACHE_CONTACT_DEST, $sujet, $texte, $email)) {
    contactRepondre(false, 'Envoi impossible pour le moment. Réessayez plus tard.', 500);
}
$_SESSION['contact_dernier'] = time();
@touch($verrou);
contactRepondre(true, 'Merci, votre message a été envoyé. Nous vous répondons rapidement.');