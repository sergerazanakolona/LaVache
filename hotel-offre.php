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
    <body class="bg-light"><div class="container py-5 text-center" style="max-width:540px">
    <img src="vache.png" width="64" alt=""><h1 class="h5 mt-3">Ce lien n'est plus valable</h1>
    <p class="text-muted small">Il a expiré ou a été remplacé. Demandez-nous un nouveau lien.</p></div></body></html><?php
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$typesChambre = ['Simple', 'Double', 'Triple', 'Familliale', 'Suite'];
// Occasion : 31-12 (Saint-Sylvestre, défaut) ou 14-02 (Saint-Valentin), choisie par le lien (?d=14-02)
$occasions = [
    '31-12' => ['fr' => 'Saint-Sylvestre', 'en' => "New Year's Eve", 'titre' => 'Saint-Sylvestre'],
    '14-02' => ['fr' => 'Saint-Valentin', 'en' => "Valentine's Day", 'titre' => 'Saint-Valentin'],
];
$occCode = (string) ($_POST['d'] ?? $_GET['d'] ?? '31-12');
if (!isset($occasions[$occCode])) {
    $occCode = '31-12';
}
$occ = $occasions[$occCode];
$sylvestre = lavacheDatesSpeciales()[$occCode]['date'];
$hotelId = (int) $hotel['id'];

$error = '';
$succes = null;
$v = [
    'nom' => $hotel['nom'], 'etoiles' => (int) $hotel['etoiles'], 'adresse' => $hotel['adresse'],
    'code_postal' => $hotel['code_postal'], 'ville' => $hotel['ville'], 'telephone' => $hotel['telephone'],
    'email' => $hotel['email'], 'url' => $hotel['url'], 'type_chambre' => '', 'prix' => '',
];
$infosOk = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['nom', 'adresse', 'code_postal', 'ville', 'telephone', 'email', 'url', 'type_chambre'] as $k) {
        $v[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    $v['etoiles'] = max(1, min(5, (int) ($_POST['etoiles'] ?? 3)));
    $v['prix'] = trim((string) ($_POST['prix'] ?? ''));
    $infosOk = (($_POST['infos_ok'] ?? '') === '1');
    $prix = (float) str_replace(',', '.', $v['prix']);
    $url = $v['url'];

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'Jeton de sécurité invalide. Rechargez la page.';
    } elseif (($_POST['infos_ok'] ?? '') !== '1') {
        $error = 'Veuillez cocher « Valider les informations de votre hôtel ».';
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
  <title>Votre offre <?= $h($occ['titre']) ?> - LaVache</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root { --or:#b08d4a; --encre:#1f2937; --vert:#198754; --rouge:#dc3545; }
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

    .lang-centre { margin:.6rem 0 0; }
    .lang-inline { margin-left:.6rem; white-space:nowrap; vertical-align:middle; }
    .carte { position:relative; }
    .lang-coin { position:absolute; top:.45rem; right:.55rem; margin:0; }
    .avec-coin .accueil { padding-top:1.7rem; }
    .lang-inline .lang button { padding:.08rem .4rem; font-size:.62rem; letter-spacing:.08em; }
    .barre-haut { padding:.7rem .8rem 0; display:grid; grid-template-columns:1fr auto; align-items:center; }
    .barre-haut .lang { justify-self:end; }
    .centre-entete { text-align:center; min-width:0; }
    .centre-entete .hotel-nom { margin:0; }
    .marque { display:flex; align-items:center; gap:.65rem; min-width:0; }
    .marque img { border-radius:.65rem; background:#f8fafc; border:1px solid #e2e8f0; padding:3px; object-fit:contain; flex-shrink:0; }
    .nav-live-info { display:flex; flex-direction:column; justify-content:center; align-items:flex-start; line-height:1.2; padding-left:.8rem; border-left:1px solid #e5e7eb; min-width:0; }
    .nav-live-sub { font-size:1.04rem; font-weight:400; color:#dc3545; font-variant:small-caps; letter-spacing:.03em; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:100%; }
    .nav-live-date { font-size:.85rem; font-weight:400; color:#6b7280; font-variant-numeric:tabular-nums; margin-top:.12rem; white-space:nowrap; }
    .lang { display:inline-flex; border:1px solid #cfd6de; background:rgba(255,255,255,.7); border-radius:.35rem; overflow:hidden; }
    .lang button { border:0; background:transparent; padding:.3rem .8rem; font-size:.8rem; letter-spacing:.12em; color:#6b7280; }
    .lang button.on { background:#e5e9ee; color:#111827; font-weight:700; }

    .carte {
      max-width:520px; margin:0 auto;
      background:rgba(255,255,255,.88);
      -webkit-backdrop-filter:blur(3px); backdrop-filter:blur(3px);
      border:1px solid #e2e8f0; border-radius:.9rem;
      box-shadow:0 6px 24px rgba(15,23,42,.10);
    }
    .accueil { text-align:center; padding:1rem .9rem .7rem; }
    .accueil .etoiles { color:#d9822b; letter-spacing:.1em; font-size:1rem; white-space:nowrap; text-transform:none; }
    .accueil .bienvenue { font-style:italic; font-size:2.1rem; line-height:1.1; margin:0 0 .5rem; }
    .accueil .hotel-nom, .centre-entete .hotel-nom { font-size:1.1rem; letter-spacing:.14em; text-transform:uppercase; margin:0; }
    .accueil .hotel-adr { font-size:.78rem; letter-spacing:.16em; text-transform:uppercase; color:#6b7280; margin:.5rem 0 0; }
    .filet { width:64px; height:2px; background:var(--encre); margin:.9rem auto; border:0; opacity:1; }
    .accueil .texte { font-size:1.12rem; line-height:1.55; color:#374151; margin:0 auto; max-width:30rem; }
    .accueil .texte b { color:var(--rouge); font-weight:700; }

    .corps { padding:0 1.2rem 1.3rem; }
    .form-label { font-size:.78rem; font-weight:500; color:#374151; margin-bottom:.2rem; }
    .form-control, .form-select { border-radius:.6rem; background-color:rgba(255,255,255,.9); }
    .titre-section { font-family:Verdana, Geneva, sans-serif; font-size:14px; font-weight:400; line-height:1.2; text-transform:lowercase; letter-spacing:0; color:#0d6efd; margin:0; }
    .titre-ligne { display:flex; flex-wrap:wrap; align-items:center; gap:.4rem .7rem; margin-bottom:.7rem; }
    .bloc-offre { border:1px solid var(--rouge); border-radius:.75rem; padding:.65rem .75rem; background:transparent; }
    .bloc-offre .titre-section { color:var(--rouge); }
    .note { font-size:.74rem; color:#6b7280; }
    .valider-pointille { position:relative; display:inline-flex; align-items:center; gap:.3rem; background:#f8f9fa; border:1px dashed #ced4da; border-radius:.4rem; padding:.2rem .6rem; color:#146c43; font-family:Verdana, Geneva, sans-serif; font-size:14px; line-height:1.2; cursor:pointer; user-select:none; margin:0; }
    .valider-pointille input { position:absolute; opacity:0; width:1px; height:1px; left:50%; bottom:0; }
    .valider-pointille .ok { display:none; }
    .valider-pointille .a-faire i { color:#146c43; }
    .valider-pointille:hover, .valider-pointille:focus-within { border-color:#146c43; }
    .valider-pointille:has(input:checked) { background:#e8f5ee; border:1px solid #146c43; }
    .valider-pointille:has(input:checked) .ok { display:inline; }
    .valider-pointille:has(input:checked) .a-faire { display:none; }
    .publier-pointille { display:inline-flex; align-items:center; gap:.3rem; background:#f8f9fa; border:1px dashed #ced4da; border-radius:.4rem; padding:.2rem .6rem; color:#146c43; font-family:Verdana, Geneva, sans-serif; font-size:14px; line-height:1.2; cursor:pointer; }
    .publier-pointille:hover, .publier-pointille:focus { border-color:#146c43; background:#f8f9fa; color:#146c43; outline:none; }
    .publier-pointille i { font-size:1em; }
    .btn-publier { background:var(--vert); border-color:var(--vert); color:#fff; border-radius:.6rem; font-weight:600; letter-spacing:.02em; }
    .btn-publier:hover, .btn-publier:focus { background:#157347; border-color:#146c43; color:#fff; }
    .pied { max-width:520px; margin:.8rem auto 0; text-align:center; font-size:.72rem; color:#6b7280; }
    @media (max-width:576px) {
      .accueil .bienvenue { font-size:1.8rem; }
      .accueil .hotel-nom, .centre-entete .hotel-nom { font-size:.92rem; letter-spacing:.08em; }
      .accueil .texte { font-size:1.02rem; }
    }
  </style>
  <?php include __DIR__ . '/pwa-head.php'; ?>
</head>
<body>
<div class="container px-2 py-2" style="max-width:540px">
  <div class="carte">
  <?php if ($succes): ?>
    <div class="accueil">
      <div class="fs-1">✅</div>
      <h1 class="serif bienvenue" data-fr="Votre offre est publiée" data-en="Your offer is live">Votre offre est publiée</h1>
      <p class="hotel-nom serif"><?= $h($v['nom']) ?></p>
      <div class="lang-centre">
        <div class="lang" role="group" aria-label="Langue / Language">
          <button type="button" id="langFr" class="on">FR</button>
          <button type="button" id="langEn">EN</button>
        </div>
      </div>
      <hr class="filet">
      <p class="texte mb-1"><span data-fr="Chambre" data-en="Room">Chambre</span> <?= $h($succes['type']) ?> · <b style="color:inherit"><?= number_format($succes['prix'], 0, ',', ' ') ?> €</b> · <span data-fr="nuit du" data-en="night of">nuit du</span> <span class="dl"><?= $h($dateLongue) ?></span></p>
      <p class="note mb-3"><span data-fr="Code promo :" data-en="Promo code:">Code promo :</span> <strong><?= $h($succes['code']) ?></strong></p>
    </div>
    <div class="corps text-center">
      <div class="input-group input-group-sm mb-2">
        <input type="text" id="lienOffre" class="form-control" value="<?= $h($succes['lien']) ?>" readonly>
        <button class="btn btn-publier" type="button" id="copierOffre" data-fr="Copier" data-en="Copy">Copier</button>
      </div>
      <p class="note mb-3" data-fr="Partagez ce lien : il ouvre directement votre offre." data-en="Share this link: it opens your offer directly.">Partagez ce lien : il ouvre directement votre offre.</p>
      <a class="btn btn-sm btn-outline-secondary" href="hotel-offre.php?t=<?= $h($token) ?>" data-fr="Modifier" data-en="Edit">Modifier</a>
    </div>
  <?php else: ?>
    <div class="accueil">
      <p class="hotel-nom serif"><?= $h($v['nom']) ?><?php if ((int) $v['etoiles'] > 0): ?> <span class="etoiles"><?= str_repeat('★', (int) $v['etoiles']) ?></span><?php endif; ?><span class="lang-inline"><span class="lang" role="group" aria-label="Langue / Language"><button type="button" id="langFr" class="on">FR</button><button type="button" id="langEn">EN</button></span></span></p>
      <p class="hotel-adr"><?= $h(trim($v['adresse'] . (trim($v['code_postal'] . ' ' . $v['ville']) !== '' ? ' · ' . trim($v['code_postal'] . ' ' . $v['ville']) : ''))) ?></p>
      <hr class="filet">
      <p class="texte serif">
        <span data-fr="Publiez votre " data-en="Publish your ">Publiez votre </span><span class="nav-live-sub" style="font-size:inherit;font-family:system-ui,-apple-system,&quot;Segoe UI&quot;,Roboto,sans-serif" data-fr="offre <?= $h($occ['fr']) ?>" data-en="<?= $h($occ['en']) ?> offer">offre <?= $h($occ['fr']) ?></span><span data-fr=". Vérifiez les détails de votre hôtel (corrigez-les si besoin), puis saisissez votre offre. Elle est valable jusqu'à minuit le " data-en=". Check your hotel details (edit them if needed), then enter your offer. It is valid until midnight on ">. Vérifiez les détails de votre hôtel (corrigez-les si besoin), puis saisissez votre offre. Elle est valable jusqu'à minuit le </span><span class="dl"><?= $h($dateLongue) ?></span>.
      </p>
    </div>

    <div class="corps">
    <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= $h($error) ?></div><?php endif; ?>

    <form method="POST" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="d" value="<?= $h($occCode) ?>">
      <input type="hidden" name="t" value="<?= $h($token) ?>">

      <div class="bloc-offre">
      <div class="titre-ligne">
        <div class="titre-section" data-fr="Informations sur votre hôtel" data-en="Information about your hotel">Informations sur votre hôtel</div>
      </div>
      <div class="row g-2">
        <div class="col-sm-8">
          <label class="form-label" data-fr="Nom de l'hôtel *" data-en="Hotel name *">Nom de l'hôtel *</label>
          <input type="text" name="nom" class="form-control" value="<?= $h($v['nom']) ?>" required maxlength="150">
        </div>
        <div class="col-sm-4">
          <label class="form-label" data-fr="Étoiles" data-en="Stars">Étoiles</label>
          <select name="etoiles" class="form-select">
            <?php for ($i = 1; $i <= 5; $i++): ?>
              <option value="<?= $i ?>"<?= (int) $v['etoiles'] === $i ? ' selected' : '' ?>><?= $i ?> ★</option>
            <?php endfor; ?>
          </select>
        </div>
        <div class="col-12">
          <label class="form-label" data-fr="Adresse *" data-en="Address *">Adresse *</label>
          <input type="text" name="adresse" class="form-control" value="<?= $h($v['adresse']) ?>" required maxlength="255">
        </div>
        <div class="col-4 col-sm-3">
          <label class="form-label" data-fr="Code postal" data-en="Postcode">Code postal</label>
          <input type="text" name="code_postal" class="form-control" value="<?= $h($v['code_postal']) ?>" maxlength="10">
        </div>
        <div class="col-8 col-sm-5">
          <label class="form-label" data-fr="Ville" data-en="City">Ville</label>
          <input type="text" name="ville" class="form-control" value="<?= $h($v['ville']) ?>" maxlength="100">
        </div>
        <div class="col-12 col-sm-4">
          <label class="form-label" data-fr="Téléphone" data-en="Phone">Téléphone</label>
          <input type="tel" name="telephone" class="form-control" value="<?= $h($v['telephone']) ?>" maxlength="30">
        </div>
        <div class="col-sm-6">
          <label class="form-label">Email</label>
          <input type="email" name="email" class="form-control" value="<?= $h($v['email']) ?>" maxlength="150">
        </div>
        <div class="col-sm-6">
          <label class="form-label" data-fr="Site web (bouton « Réserver »)" data-en="Website (“Book” button)">Site web (bouton « Réserver »)</label>
          <input type="url" name="url" class="form-control" value="<?= $h($v['url']) ?>" placeholder="https://www.votrehotel.fr" maxlength="255">
        </div>
      </div>
      <div class="text-center mt-3">
        <label class="valider-pointille">
          <input type="checkbox" name="infos_ok" value="1" required<?= $infosOk ? ' checked' : '' ?>>
          <span class="a-faire"><span data-fr="Valider les informations" data-en="Confirm the information">Valider les informations</span> <i class="bi bi-check-lg"></i></span>
          <span class="ok"><span data-fr="Informations validées" data-en="Information confirmed">Informations validées</span> <i class="bi bi-check-lg"></i></span>
        </label>
      </div>
      </div>

      <div class="bloc-offre mt-3">
        <div class="titre-ligne">
          <div class="titre-section"><span data-fr="Votre offre, nuit du" data-en="Your offer, night of">Votre offre, nuit du</span> <span class="dl"><?= $h($dateLongue) ?></span></div>
        </div>
        <div class="row g-2">
          <div class="col-7">
            <label class="form-label" data-fr="Type de chambre *" data-en="Room type *">Type de chambre *</label>
            <select name="type_chambre" class="form-select" required>
              <option value="" data-fr="Choisir…" data-en="Choose…">Choisir…</option>
              <?php foreach ($typesChambre as $t): ?>
                <option value="<?= $h($t) ?>"<?= $v['type_chambre'] === $t ? ' selected' : '' ?>><?= $h($t) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-5">
            <label class="form-label" data-fr="Prix (€) *" data-en="Price (€) *">Prix (€) *</label>
            <input type="number" name="prix" class="form-control" min="<?= (int) LAVACHE_PRIX_MIN ?>" step="1" value="<?= $h($v['prix']) ?>" placeholder="min <?= (int) LAVACHE_PRIX_MIN ?>" required inputmode="numeric">
          </div>
        </div>
        <div class="text-center mt-3">
          <button type="submit" class="publier-pointille"><span data-fr="Publier mon offre" data-en="Publish my offer">Publier mon offre</span> <i class="bi bi-play-fill"></i></button>
        </div>
      </div>

    </form>
    </div>
  <?php endif; ?>
  </div>

  <div class="pied">lavache.app</div>
</div>
<script>
(function () {
  var MOIS = {
    en: ['January','February','March','April','May','June','July','August','September','October','November','December']
  };
  var dateIso = <?= json_encode($sylvestre) ?>;
  var dateFr = <?= json_encode($dateLongue) ?>;
  function dateEn() {
    var p = dateIso.split('-');
    return MOIS.en[parseInt(p[1], 10) - 1] + ' ' + parseInt(p[2], 10) + ', ' + p[0];
  }
  function appliquer(lang) {
    document.documentElement.lang = lang;
    document.querySelectorAll('[data-fr]').forEach(function (el) {
      var t = el.getAttribute('data-' + lang);
      if (t !== null) { el.textContent = t; }
    });
    document.querySelectorAll('.dl').forEach(function (el) { el.textContent = (lang === 'en') ? dateEn() : dateFr; });
    document.getElementById('langFr').classList.toggle('on', lang === 'fr');
    document.getElementById('langEn').classList.toggle('on', lang === 'en');
    try { localStorage.setItem('lavacheLangHotelier', lang); } catch (e) {}
  }
  document.getElementById('langFr').addEventListener('click', function () { appliquer('fr'); });
  document.getElementById('langEn').addEventListener('click', function () { appliquer('en'); });
  var l = 'fr';
  try { l = localStorage.getItem('lavacheLangHotelier') || ((navigator.language || 'fr').slice(0, 2) === 'fr' ? 'fr' : 'en'); } catch (e) {}
  if (l !== 'fr') { appliquer('en'); }


  function horloge() {
    var loc = (document.documentElement.lang === 'en') ? 'en-GB' : 'fr-FR';
    var now = new Date();
    var d = now.toLocaleDateString(loc, { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'Europe/Paris' });
    var t = now.toLocaleTimeString(loc, { hour12: false, timeZone: 'Europe/Paris' });
    var el = document.getElementById('navDateLine');
    if (el) { el.textContent = d.charAt(0).toUpperCase() + d.slice(1) + ' | ' + t; }
  }
  horloge();

  // FR/EN : après les étoiles si la place le permet, sinon après l'adresse,
  // sinon dans le coin haut-droit de la carte : jamais de ligne en plus
  function placeLang() {
    var box = document.querySelector('.lang-inline'), nom = document.querySelector('.accueil .hotel-nom'), adr = document.querySelector('.accueil .hotel-adr'), carte = document.querySelector('.carte');
    if (!box || !nom || !adr) return;
    function haut(el) { return el.getBoundingClientRect().height; }
    box.classList.remove('lang-coin'); carte.classList.remove('avec-coin');
    box.remove(); var hNom0 = haut(nom), hAdr0 = haut(adr);
    nom.appendChild(box); var nNom = haut(nom); box.remove();
    adr.appendChild(box); var nAdr = haut(adr); box.remove();
    var nNomSans = hNom0, nAdrSans = hAdr0;
    if (nNom - nNomSans < 3) { nom.appendChild(box); }
    else if (nAdr - nAdrSans < 3) { adr.appendChild(box); }
    else { carte.appendChild(box); box.classList.add('lang-coin'); carte.classList.add('avec-coin'); }
  }
  placeLang();
  window.addEventListener('resize', placeLang);
  window.addEventListener('load', placeLang);
  setInterval(horloge, 1000);
  var cp = document.getElementById('copierOffre');
  if (cp) {
    cp.addEventListener('click', function () {
      var el = document.getElementById('lienOffre'); el.select();
      navigator.clipboard ? navigator.clipboard.writeText(el.value) : document.execCommand('copy');
      cp.textContent = (document.documentElement.lang === 'en') ? 'Copied ✓' : 'Copié ✓';
    });
  }
})();
</script>
</body>
</html>