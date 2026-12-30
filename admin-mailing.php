<?php
// =============================================
// admin-mailing.php - Invitations aux hôteliers, par petits lots (admin uniquement)
//  - crée le lien personnel /p-… de chaque hôtel (même principe que le bouton ✈ / ♥ de hotels.php)
//  - envoie le mail (texte + HTML) avec identification de l'expéditeur et ligne « stop »
//  - mémorise les envois (jamais deux fois au même hôtel pour la même occasion) et la liste « stop »
//  - plafonds par heure et par jour (réputation du domaine / limites OVH)
// En local (XAMPP) : simulation uniquement, aucun mail et aucun lien créé.
// =============================================
require_once 'auth.php';
require_once __DIR__ . '/offres-lib.php';
require_once __DIR__ . '/lavache-mail.php';
requireRoles(['admin']);

$configPath = file_exists(__DIR__ . '/../../config.php') ? __DIR__ . '/../../config.php' : __DIR__ . '/config.php';
require_once $configPath;

if (session_status() === PHP_SESSION_NONE) { session_start(); }
$userRole = strtolower((string) ($_SESSION['user_role'] ?? $_SESSION['role'] ?? ''));
$isAdmin  = function_exists('isAdmin') ? (bool) isAdmin() : ($userRole === 'admin');
if (!$isAdmin) { http_response_code(403); exit('Accès réservé à l\'administrateur.'); }
if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }
set_time_limit(180);

// ---------- Réglages (à augmenter progressivement, jamais d'un coup) ----------
const MAILING_MAX_LOT   = 30;    // mails par clic
const MAILING_MAX_HEURE = 100;   // OVH : environ 200 par heure et par compte, on reste bien en dessous
const MAILING_MAX_JOUR  = 150;   // montée en puissance : 150 le premier jour, puis davantage
const MAILING_PAUSE_US  = 1200000; // 1,2 s entre deux mails
const MAILING_EXPEDITEUR = 'contact@lavache.app';
const MAILING_NOM        = 'Serge Razanakolona - LaVache';

$simulation = lavacheEstLocal();
$tz    = new DateTimeZone('Europe/Paris');
$now   = new DateTime('now', $tz);
$today = $now->format('Y-m-d');

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

// ---------- Tables (créées au premier passage) ----------
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS mailing_envois (
        id INT AUTO_INCREMENT PRIMARY KEY,
        hotel_id INT NOT NULL,
        occasion VARCHAR(5) NOT NULL,
        email VARCHAR(190) NOT NULL,
        statut VARCHAR(10) NOT NULL,
        erreur VARCHAR(190) NULL,
        envoye_le DATETIME NOT NULL,
        UNIQUE KEY uq_hotel_occ (hotel_id, occasion),
        KEY idx_envoye (envoye_le)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mailing_stop (
        email VARCHAR(190) NOT NULL PRIMARY KEY,
        ajoute_le DATETIME NOT NULL,
        note VARCHAR(190) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Throwable $e) {
    error_log('admin-mailing tables : ' . $e->getMessage());
    exit('Impossible de créer les tables du mailing (droits MySQL ?).');
}

// ---------- Paramètres de la page ----------
$occasions = [
    '31-12' => 'Saint-Sylvestre',
    '14-02' => 'Saint-Valentin',
];
$speciales = lavacheDatesSpeciales();
$occ = (string) ($_REQUEST['occ'] ?? '31-12');
if (!isset($occasions[$occ])) { $occ = '31-12'; }
$dateOcc   = $speciales[$occ]['date'];
$ville     = trim((string) ($_REQUEST['ville'] ?? ''));
$lot       = max(1, min(MAILING_MAX_LOT, (int) ($_REQUEST['n'] ?? 20)));
$exclurePublic = !isset($_REQUEST['filtre']) || !empty($_REQUEST['public']); // coché par défaut
$occTermine = ($occ === '31-12' && $today > '2026-12-31');

$flash = [];

// ---------- Contenu des mails ----------
function mailingDateTexte(string $ymd): string
{
    $mois = [1=>'janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
    $d = new DateTime($ymd, new DateTimeZone('Europe/Paris'));
    return (int) $d->format('j') . ' ' . $mois[(int) $d->format('n')] . ' ' . $d->format('Y');
}

/** @return array{0:string,1:string,2:string} [objet, texte, html] */
function mailingConstruire(string $occ, string $dateOcc, string $lien): array
{
    $dateTxt = mailingDateTexte($dateOcc);
    if ($occ === '14-02') {
        $nom = 'Saint-Valentin';
        $objet = 'Saint-Valentin : publiez votre offre sur LaVache';
        $intro = "Nous vous invitons à publier votre offre spéciale Saint-Valentin sur {LV}, le site des offres de dernière minute des hôtels.";
        $puces = [
            'Publication gratuite de votre offre',
            "Réservations directes : les clients sont redirigés vers le site officiel de votre hôtel",
            "Votre hôtel figure parmi les offres de dernière minute de la Saint-Valentin",
        ];
    } else {
        $nom = 'Saint-Sylvestre';
        $objet = 'Saint-Sylvestre : publiez gratuitement votre offre sur LaVache';
        $intro = "Nous vous invitons à rejoindre {LV} et à publier votre offre spéciale Saint-Sylvestre.";
        $puces = [
            "Offre 100 % gratuite : accès en avant-première, avant l'ouverture officielle prévue en janvier 2027",
            "Réservations directes et sans commission pour cette avant-première : les clients sont redirigés vers le site officiel de votre hôtel",
            "Votre hôtel figure parmi les offres de dernière minute de la Saint-Sylvestre",
        ];
    }
    $validite = "Attention : l'offre est valable jusqu'au {$dateTxt} à minuit.";

    $introTxt  = str_replace('{LV}', 'LaVache (https://lavache.app)', $intro);
    $introHtml = str_replace('{LV}', '<a href="https://lavache.app" style="color:#198754;">LaVache</a>', h($intro));

    // --- texte brut ---
    $t  = "Chers hôteliers,\n\n{$introTxt}\n\nPourquoi participer ?\n";
    foreach ($puces as $p) { $t .= "- {$p}\n"; }
    $t .= "\nComment participer ? En 2 minutes :\n";
    $t .= "1. Cliquez sur votre lien personnel : {$lien}\n";
    $t .= "2. Vérifiez les détails de votre établissement (corrigez-les si besoin)\n";
    $t .= "3. Saisissez votre offre {$nom}\n\n";
    $t .= "{$validite}\n\nNous restons à votre disposition pour toute question.\n\nBien cordialement,\n\n";
    $t .= "Serge Razanakolona\nLaVache : les offres de dernière minute des hôtels\nhttps://lavache.app · contact@lavache.app\n\n";
    $t .= "Vous ne souhaitez plus être contacté ? Répondez « stop » à ce message.\n";

    // --- HTML ---
    $li = '';
    foreach ($puces as $p) { $li .= '<li style="margin:0 0 6px;">' . h($p) . '</li>'; }
    $lienH = h($lien);
    $html = '<!DOCTYPE html><html lang="fr"><body style="margin:0;padding:0;background:#ffffff;">'
      . '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1f2937;max-width:560px;padding:16px;">'
      . '<p>Chers hôteliers,</p>'
      . '<p>' . $introHtml . '</p>'
      . '<p style="margin-bottom:6px;"><strong>Pourquoi participer ?</strong></p>'
      . '<ul style="margin:0 0 14px 18px;padding:0;">' . $li . '</ul>'
      . '<p style="margin-bottom:6px;"><strong>Comment participer ? En 2 minutes :</strong></p>'
      . '<ol style="margin:0 0 14px 18px;padding:0;">'
      . '<li style="margin:0 0 6px;">Cliquez sur votre lien personnel : <a href="' . $lienH . '" style="color:#198754;font-weight:bold;">Publier mon offre</a></li>'
      . '<li style="margin:0 0 6px;">Vérifiez les détails de votre établissement (corrigez-les si besoin)</li>'
      . '<li style="margin:0 0 6px;">Saisissez votre offre ' . h($nom) . '</li></ol>'
      . '<p><strong>' . h($validite) . '</strong></p>'
      . '<p>Nous restons à votre disposition pour toute question.</p>'
      . '<p>Bien cordialement,</p>'
      . '<table cellpadding="0" cellspacing="0" style="font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#374151;border-top:1px solid #198754;padding-top:8px;margin-top:8px;"><tr>'
      . '<td style="padding-right:10px;vertical-align:middle;"><img src="https://lavache.app/vache.png" width="44" height="44" alt="LaVache" style="border-radius:8px;display:block;"></td>'
      . '<td style="vertical-align:middle;line-height:1.4;"><strong style="font-size:14px;color:#111827;">Serge Razanakolona</strong><br>'
      . 'LaVache : les offres de dernière minute des hôtels<br>'
      . '<a href="https://lavache.app" style="color:#198754;text-decoration:none;">lavache.app</a> &nbsp;·&nbsp; '
      . '<a href="mailto:contact@lavache.app" style="color:#198754;text-decoration:none;">contact@lavache.app</a></td></tr></table>'
      . '<p style="font-size:11px;color:#6b7280;margin-top:10px;">Vous ne souhaitez plus être contacté ? Répondez « stop » à ce message.</p>'
      . '</div></body></html>';

    return [$objet, $t, $html];
}

/** Envoi multipart (texte + HTML). Retourne [ok, erreur]. */
function mailingEnvoyer(string $to, string $objet, string $texte, string $html): array
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to . $objet)) {
        return [false, 'adresse invalide'];
    }
    $b = 'lv_' . bin2hex(random_bytes(8));
    $headers = [
        'From: ' . MAILING_NOM . ' <' . MAILING_EXPEDITEUR . '>',
        'Reply-To: ' . MAILING_EXPEDITEUR,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $b . '"',
        'List-Unsubscribe: <mailto:' . MAILING_EXPEDITEUR . '?subject=stop>',
        'X-Mailer: LaVache',
    ];
    $corps  = "--{$b}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
    $corps .= chunk_split(base64_encode($texte)) . "\r\n";
    $corps .= "--{$b}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
    $corps .= chunk_split(base64_encode($html)) . "\r\n--{$b}--\r\n";
    $sujetEnc = '=?UTF-8?B?' . base64_encode($objet) . '?=';
    $ok = @mail($to, $sujetEnc, $corps, implode("\r\n", $headers), '-f' . MAILING_EXPEDITEUR);
    return [$ok, $ok ? '' : 'refusé par le serveur'];
}

/** Première adresse valide d'un champ (séparateurs , ; espace), en minuscules. */
function mailingAdresse(string $brut): string
{
    foreach (preg_split('/[;,\s]+/', trim($brut)) as $a) {
        $a = strtolower(trim($a, " \t<>"));
        if ($a !== '' && filter_var($a, FILTER_VALIDATE_EMAIL)) { return $a; }
    }
    return '';
}

function mailingGrandPublic(string $email): bool
{
    $dom = substr(strrchr($email, '@') ?: '', 1);
    return (bool) preg_match('/^(gmail|googlemail|hotmail|outlook|live|msn|yahoo|ymail|aol|icloud|me|gmx|protonmail|proton)\.|^(orange|wanadoo|free|sfr|neuf|laposte|bbox|numericable|club-internet)\.(fr|net|com)$/i', $dom);
}

// ---------- Liste « stop » ----------
$stopSet = [];
foreach ($pdo->query("SELECT email FROM mailing_stop")->fetchAll(PDO::FETCH_COLUMN) as $e) { $stopSet[strtolower((string) $e)] = true; }

// ---------- Actions POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $flash[] = ['danger', 'Jeton de sécurité invalide. Rechargez la page.'];
        $action = '';
    }

    if ($action === 'stop_ajouter') {
        $n = 0;
        foreach (preg_split('/[\s,;]+/', (string) ($_POST['emails'] ?? '')) as $a) {
            $a = strtolower(trim($a));
            if ($a !== '' && filter_var($a, FILTER_VALIDATE_EMAIL)) {
                $pdo->prepare('INSERT IGNORE INTO mailing_stop (email, ajoute_le, note) VALUES (?, ?, ?)')
                    ->execute([$a, $now->format('Y-m-d H:i:s'), 'stop']);
                $stopSet[$a] = true; $n++;
            }
        }
        $flash[] = [$n ? 'success' : 'warning', $n ? "{$n} adresse(s) ajoutée(s) à la liste stop." : 'Aucune adresse valide.'];
    }

    if ($action === 'stop_retirer') {
        $pdo->prepare('DELETE FROM mailing_stop WHERE email = ?')->execute([strtolower((string) ($_POST['email'] ?? ''))]);
        unset($stopSet[strtolower((string) ($_POST['email'] ?? ''))]);
        $flash[] = ['success', 'Adresse retirée de la liste stop.'];
    }

    if ($action === 'test') {
        $dest = mailingAdresse((string) ($_POST['test_email'] ?? ''));
        if ($dest === '') {
            $flash[] = ['warning', 'Adresse de test invalide.'];
        } elseif ($simulation) {
            $flash[] = ['info', 'Simulation locale : aucun mail envoyé. Le test ne marche qu\'en ligne.'];
        } else {
            [$o, $t, $hh] = mailingConstruire($occ, $dateOcc, lavacheBaseUrl() . '/p-0000000000000000' . ($occ === '14-02' ? '?d=14-02' : ''));
            [$ok, $err] = mailingEnvoyer($dest, '[TEST] ' . $o, $t, $hh);
            $flash[] = [$ok ? 'success' : 'danger', $ok ? "Mail de test envoyé à {$dest} (lien factice, rien n'est enregistré)." : "Échec du test : {$err}"];
        }
    }
}

// ---------- Hôtels éligibles ----------
$hotelColumns = [];
foreach ($pdo->query("SHOW COLUMNS FROM hotels")->fetchAll() as $c) { $hotelColumns[$c['Field']] = true; }
if (empty($hotelColumns['email'])) { exit('La table hotels n\'a pas de colonne email.'); }

$envoyesEmail = [];
foreach ($pdo->query("SELECT LOWER(email) FROM mailing_envois WHERE statut = 'envoye' AND occasion = " . $pdo->quote($occ))->fetchAll(PDO::FETCH_COLUMN) as $e) {
    $envoyesEmail[(string) $e] = true;
}

$sql = "SELECT h.id, h.nom, h.ville, h.email FROM hotels h
        WHERE h.email IS NOT NULL AND h.email <> ''
          AND NOT EXISTS (SELECT 1 FROM mailing_envois m WHERE m.hotel_id = h.id AND m.occasion = :occ AND m.statut = 'envoye')";
$pr = [':occ' => $occ];
if ($ville !== '') { $sql .= ' AND h.ville LIKE :v'; $pr[':v'] = '%' . $ville . '%'; }
$sql .= ' ORDER BY h.ville ASC, h.nom ASC LIMIT 20000';
$st = $pdo->prepare($sql);
$st->execute($pr);

$eligibles = [];
$vus = [];
$ecartes = ['invalide' => 0, 'stop' => 0, 'public' => 0, 'doublon' => 0];
foreach ($st->fetchAll() as $r) {
    $a = mailingAdresse((string) $r['email']);
    if ($a === '')                                { $ecartes['invalide']++; continue; }
    if (isset($stopSet[$a]))                      { $ecartes['stop']++; continue; }
    if ($exclurePublic && mailingGrandPublic($a)) { $ecartes['public']++; continue; }
    if (isset($envoyesEmail[$a]) || isset($vus[$a])) { $ecartes['doublon']++; continue; }
    $vus[$a] = true;
    $eligibles[] = ['id' => (int) $r['id'], 'nom' => (string) $r['nom'], 'ville' => (string) $r['ville'], 'email' => $a];
}

// ---------- Plafonds ----------
$stH = $pdo->prepare("SELECT COUNT(*) FROM mailing_envois WHERE statut = 'envoye' AND envoye_le >= ?");
$stH->execute([(clone $now)->modify('-1 hour')->format('Y-m-d H:i:s')]);
$envoyesHeure = (int) $stH->fetchColumn();
$stJ = $pdo->prepare("SELECT COUNT(*) FROM mailing_envois WHERE statut = 'envoye' AND envoye_le >= ?");
$stJ->execute([$today . ' 00:00:00']);
$envoyesJour = (int) $stJ->fetchColumn();
$resteHeure = max(0, MAILING_MAX_HEURE - $envoyesHeure);
$resteJour  = max(0, MAILING_MAX_JOUR - $envoyesJour);
$lotReel    = min($lot, $resteHeure, $resteJour, count($eligibles));

// ---------- Envoi du lot ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'envoyer_lot'
    && hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
    if ($occTermine) {
        $flash[] = ['danger', "La date de l'offre est passée : envoi bloqué."];
    } elseif ($lotReel <= 0) {
        $flash[] = ['warning', $resteJour <= 0 ? 'Plafond du jour atteint.' : ($resteHeure <= 0 ? 'Plafond de l\'heure atteint : réessayez plus tard.' : 'Aucun hôtel à contacter avec ces filtres.')];
    } else {
        $ok = 0; $ko = 0; $erreurs = [];
        foreach (array_slice($eligibles, 0, $lotReel) as $hot) {
            if ($simulation) { $ok++; continue; }
            try {
                // lien personnel (même principe que hotels.php)
                $jeton  = bin2hex(random_bytes(8));
                $expire = ($occ === '14-02')
                    ? new DateTime($dateOcc . ' 23:59:59', $tz)
                    : (clone $now)->modify('+21 days');
                $pdo->prepare('INSERT INTO hotel_invitations (hotel_id, token_hash, expire_le, created_at) VALUES (?, ?, ?, ?)')
                    ->execute([$hot['id'], hash('sha256', $jeton), $expire->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s')]);
                $lien = lavacheBaseUrl() . '/p-' . $jeton . ($occ === '14-02' ? '?d=14-02' : '');

                [$o, $t, $hh] = mailingConstruire($occ, $dateOcc, $lien);
                [$sent, $err] = mailingEnvoyer($hot['email'], $o, $t, $hh);
            } catch (Throwable $e) {
                error_log('admin-mailing envoi : ' . $e->getMessage());
                $sent = false; $err = 'erreur interne';
            }
            $pdo->prepare("INSERT INTO mailing_envois (hotel_id, occasion, email, statut, erreur, envoye_le)
                           VALUES (?, ?, ?, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE email = VALUES(email), statut = VALUES(statut), erreur = VALUES(erreur), envoye_le = VALUES(envoye_le)")
                ->execute([$hot['id'], $occ, $hot['email'], $sent ? 'envoye' : 'echec', $sent ? null : $err, (new DateTime('now', $tz))->format('Y-m-d H:i:s')]);
            if ($sent) { $ok++; } else { $ko++; $erreurs[] = $hot['nom'] . ' (' . $err . ')'; }
            usleep(MAILING_PAUSE_US);
        }
        $flash[] = [$ko ? 'warning' : 'success',
            ($simulation ? 'SIMULATION locale : ' : '') . "{$ok} mail(s) " . ($simulation ? 'simulé(s)' : 'envoyé(s)') . ($ko ? ", {$ko} échec(s) : " . implode(' ; ', array_slice($erreurs, 0, 5)) : '') . '.'];
        // recalcul simple : on recharge la page pour des compteurs à jour
        $_SESSION['mailing_flash'] = $flash;
        header('Location: admin-mailing.php?' . http_build_query(['occ' => $occ, 'ville' => $ville, 'n' => $lot, 'filtre' => 1] + ($exclurePublic ? ['public' => 1] : [])));
        exit;
    }
}
if (!empty($_SESSION['mailing_flash'])) { $flash = array_merge($_SESSION['mailing_flash'], $flash); unset($_SESSION['mailing_flash']); }

// ---------- Statistiques et historique ----------
$totaux = $pdo->query("SELECT occasion, SUM(statut='envoye') AS ok, SUM(statut='echec') AS ko FROM mailing_envois GROUP BY occasion")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
$historique = $pdo->query("SELECT m.envoye_le, m.occasion, m.statut, m.erreur, m.email, h.nom FROM mailing_envois m LEFT JOIN hotels h ON h.id = m.hotel_id ORDER BY m.envoye_le DESC LIMIT 25")->fetchAll();
$stopListe = $pdo->query("SELECT email, ajoute_le FROM mailing_stop ORDER BY ajoute_le DESC LIMIT 30")->fetchAll();
$apercu = array_slice($eligibles, 0, $lotReel > 0 ? $lotReel : min($lot, 10));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Mailing hôteliers – LaVache</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background:#f0f2f5; color:#111827; }
    .bar { background:#fff; border-bottom:2px solid #cbd5e1; padding:.55rem 1rem; display:flex; align-items:center; gap:.75rem; }
    .bar img { width:38px; height:38px; object-fit:contain; border-radius:.6rem; border:1px solid #e2e8f0; padding:3px; background:#f8fafc; }
    .bar-title { color:#dc3545; font-variant:small-caps; letter-spacing:.03em; font-size:1.05rem; }
    .wrap { max-width:900px; margin:1rem auto; padding:0 .85rem 3rem; }
    .carte { background:#fff; border:1px solid #e5e7eb; border-radius:.65rem; padding:.8rem .9rem; margin-bottom:.8rem; }
    .carte h2 { font-size:.95rem; font-weight:600; margin:0 0 .6rem; }
    .chiffre { font-size:1.35rem; font-weight:600; line-height:1.1; }
    .petit { font-size:.8rem; color:#6b7280; }
    .tab-h td, .tab-h th { font-size:.8rem; padding:.25rem .4rem; }
  </style>
</head>
<body>
  <div class="bar">
    <a href="hotels.php" title="Liste des hôtels"><img src="vache.png" alt="LaVache"></a>
    <div><div class="bar-title">Mailing hôteliers</div>
      <div class="petit"><?= h($now->format('d/m/Y H:i')) ?><?= $simulation ? ' · <strong class="text-danger">SIMULATION locale (aucun envoi)</strong>' : '' ?></div></div>
  </div>

  <div class="wrap">
    <?php foreach ($flash as $f): ?>
      <div class="alert alert-<?= h($f[0]) ?> py-2 small"><?= h($f[1]) ?></div>
    <?php endforeach; ?>

    <div class="carte">
      <div class="row g-2 text-center">
        <div class="col-3"><div class="chiffre"><?= count($eligibles) ?></div><div class="petit">à contacter</div></div>
        <div class="col-3"><div class="chiffre"><?= (int) ($totaux[$occ]['ok'] ?? 0) ?></div><div class="petit">déjà envoyés</div></div>
        <div class="col-3"><div class="chiffre"><?= $envoyesHeure ?>/<?= MAILING_MAX_HEURE ?></div><div class="petit">cette heure</div></div>
        <div class="col-3"><div class="chiffre"><?= $envoyesJour ?>/<?= MAILING_MAX_JOUR ?></div><div class="petit">aujourd'hui</div></div>
      </div>
      <div class="petit mt-2">Écartés : <?= $ecartes['invalide'] ?> adresse(s) invalide(s), <?= $ecartes['stop'] ?> « stop », <?= $ecartes['public'] ?> grand public, <?= $ecartes['doublon'] ?> doublon(s).</div>
    </div>

    <div class="carte">
      <h2>1. Choisir le lot</h2>
      <form method="get" class="row g-2 align-items-end">
        <input type="hidden" name="filtre" value="1">
        <div class="col-6 col-md-3">
          <label class="form-label small mb-1">Occasion</label>
          <select name="occ" class="form-select form-select-sm">
            <?php foreach ($occasions as $k => $lib): ?>
              <option value="<?= h($k) ?>" <?= $k === $occ ? 'selected' : '' ?>><?= h($lib) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label small mb-1">Ville (contient)</label>
          <input type="text" name="ville" value="<?= h($ville) ?>" class="form-control form-control-sm" placeholder="ex. Lyon">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small mb-1">Taille du lot</label>
          <input type="number" name="n" min="1" max="<?= MAILING_MAX_LOT ?>" value="<?= $lot ?>" class="form-control form-control-sm">
        </div>
        <div class="col-6 col-md-4">
          <div class="form-check small">
            <input class="form-check-input" type="checkbox" name="public" value="1" id="pub" <?= $exclurePublic ? 'checked' : '' ?>>
            <label class="form-check-label" for="pub">Exclure gmail, hotmail, orange…</label>
          </div>
          <button class="btn btn-sm btn-outline-secondary mt-1" type="submit">Actualiser</button>
        </div>
      </form>
    </div>

    <div class="carte">
      <h2>2. Envoyer le prochain lot (<?= $lotReel ?> mail<?= $lotReel > 1 ? 's' : '' ?>)</h2>
      <?php if ($occTermine): ?>
        <div class="alert alert-danger py-2 small mb-2">La date de l'offre est passée : envoi bloqué.</div>
      <?php endif; ?>
      <?php if ($apercu): ?>
        <table class="table table-sm tab-h mb-2">
          <thead><tr><th>Hôtel</th><th>Ville</th><th>Adresse</th></tr></thead>
          <tbody>
          <?php foreach ($apercu as $a): ?>
            <tr><td><?= h($a['nom']) ?></td><td><?= h($a['ville']) ?></td><td><?= h($a['email']) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <div class="petit mb-2">Aucun hôtel à contacter avec ces filtres.</div>
      <?php endif; ?>
      <form method="post" onsubmit="return confirm('Envoyer <?= $lotReel ?> mail(s) maintenant ?');">
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="envoyer_lot">
        <input type="hidden" name="occ" value="<?= h($occ) ?>">
        <input type="hidden" name="ville" value="<?= h($ville) ?>">
        <input type="hidden" name="n" value="<?= $lot ?>">
        <input type="hidden" name="filtre" value="1">
        <?php if ($exclurePublic): ?><input type="hidden" name="public" value="1"><?php endif; ?>
        <button type="submit" class="btn btn-success btn-sm" <?= ($lotReel <= 0 || $occTermine) ? 'disabled' : '' ?>>
          <i class="bi bi-send"></i> Envoyer le prochain lot
        </button>
        <span class="petit ms-2">Une pause d'environ 1 s sépare chaque mail : comptez <?= max(1, (int) ceil($lotReel * 1.3)) ?> s. Ne fermez pas la page.</span>
      </form>
    </div>

    <div class="carte">
      <h2>Mail de test (sans enregistrement)</h2>
      <form method="post" class="row g-2">
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="test">
        <input type="hidden" name="occ" value="<?= h($occ) ?>">
        <div class="col-8"><input type="email" name="test_email" class="form-control form-control-sm" placeholder="votre adresse" required></div>
        <div class="col-4"><button type="submit" class="btn btn-sm btn-outline-success w-100">Envoyer un test</button></div>
      </form>
      <div class="petit mt-1">Le lien du test est factice. Envoyez-le d'abord à votre adresse Outlook et à une adresse Gmail pour vérifier l'affichage.</div>
    </div>

    <div class="carte">
      <h2>Liste « stop » (<?= count($stopSet) ?>)</h2>
      <form method="post" class="mb-2">
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="stop_ajouter">
        <input type="hidden" name="occ" value="<?= h($occ) ?>">
        <textarea name="emails" rows="2" class="form-control form-control-sm mb-1" placeholder="Adresses ayant répondu « stop » (une par ligne ou séparées par des virgules)"></textarea>
        <button type="submit" class="btn btn-sm btn-outline-secondary">Ajouter à la liste stop</button>
      </form>
      <?php foreach ($stopListe as $s): ?>
        <form method="post" class="d-flex align-items-center gap-2 mb-1">
          <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
          <input type="hidden" name="action" value="stop_retirer">
          <input type="hidden" name="email" value="<?= h((string) $s['email']) ?>">
          <span class="small flex-grow-1"><?= h((string) $s['email']) ?> <span class="petit"><?= h(substr((string) $s['ajoute_le'], 0, 10)) ?></span></span>
          <button type="submit" class="btn btn-sm btn-link text-danger p-0">retirer</button>
        </form>
      <?php endforeach; ?>
    </div>

    <div class="carte">
      <h2>Derniers envois</h2>
      <?php if (!$historique): ?><div class="petit">Aucun envoi pour le moment.</div><?php else: ?>
      <table class="table table-sm tab-h mb-0">
        <thead><tr><th>Date</th><th>Occ.</th><th>Hôtel</th><th>Adresse</th><th>État</th></tr></thead>
        <tbody>
        <?php foreach ($historique as $r): ?>
          <tr>
            <td><?= h(substr((string) $r['envoye_le'], 5, 11)) ?></td>
            <td><?= h((string) $r['occasion']) ?></td>
            <td><?= h((string) ($r['nom'] ?? '')) ?></td>
            <td><?= h((string) $r['email']) ?></td>
            <td><?= $r['statut'] === 'envoye' ? '<span class="text-success">envoyé</span>' : '<span class="text-danger" title="' . h((string) $r['erreur']) . '">échec</span>' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>