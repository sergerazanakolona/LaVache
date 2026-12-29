<?php
// =============================================
// hotels-offres.php - Tous les hôtels pour une date : aujourd'hui, 31 décembre ou 14 février.
//   hotels-offres.php            -> offres du jour
//   hotels-offres.php?d=31-12    -> Saint-Sylvestre
//   hotels-offres.php?d=14-02    -> Saint-Valentin
// Chaque ligne : nom/étoiles/adresse + [prix de l'offre ou « Ask »] + [réserver].
// Une publicité toutes les 5 lignes (pubs.php), comme plus-hotels-rooms.php.
// =============================================
require_once __DIR__ . '/offres-lib.php';
require_once __DIR__ . '/pubs.php';

$configPath = file_exists(__DIR__ . '/../../config.php')
    ? __DIR__ . '/../../config.php'
    : __DIR__ . '/config.php';
require_once $configPath;

$today    = lavacheAujourdhui();
$speciales = lavacheDatesSpeciales();

// Onglets : code => [libellé court, titre, date]
$cas = [
    'today' => ['Aujourd\'hui', 'Offres du jour', $today],
    '31-12' => ['Saint Sylvestre', 'Saint-Sylvestre', $speciales['31-12']['date']],
    '14-02' => ['Saint Valentin', 'Saint-Valentin', $speciales['14-02']['date']],
];
$code = (string) ($_GET['d'] ?? 'today');
if (!isset($cas[$code])) { $code = 'today'; }
[$libelleCourt, $titre, $dateOffre] = $cas[$code];

$moisFr = ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
$dt = new DateTime($dateOffre, new DateTimeZone('Europe/Paris'));
$dateTxt = (int) $dt->format('j') . ' ' . $moisFr[(int) $dt->format('n') - 1] . ' ' . $dt->format('Y');

// Colonnes disponibles dans `hotels`
$hotelColumns = [];
try {
    foreach ($pdo->query("SHOW COLUMNS FROM hotels")->fetchAll() as $col) {
        $hotelColumns[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $hotelColumns = [];
}

// Ordre : hôtels avec offre d'abord (prix croissant), les autres mélangés (stable pendant la visite)
$graine = (int) sprintf('%u', crc32((session_id() ?: ($_SERVER['REMOTE_ADDR'] ?? '')) . '|' . $dateOffre));

$hotels = [];
try {
    $stmt = $pdo->prepare("
        SELECT h.id, h.nom, h.adresse, h.code_postal, h.ville,
               " . (!empty($hotelColumns['etoiles']) ? "h.etoiles" : "0") . " AS etoiles,
               " . (!empty($hotelColumns['url']) ? "h.url" : "''") . " AS url,
               o.id AS offre_id, o.prix
        FROM hotels h
        LEFT JOIN offres o
               ON o.id = (SELECT o2.id FROM offres o2
                          WHERE o2.hotel_id = h.id AND o2.statut = 'active' AND o2.date_offre = :d
                          ORDER BY o2.id DESC LIMIT 1)
        ORDER BY (o.id IS NULL) ASC, o.prix ASC, RAND({$graine})
        LIMIT 500
    ");
    $stmt->execute([':d' => $dateOffre]);
    $hotels = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('hotels-offres.php : ' . $e->getMessage());
}
$nbOffres = 0;
foreach ($hotels as $h) { if (!empty($h['offre_id'])) { $nbOffres++; } }

function hoTxt(string $s): string
{
    return htmlspecialchars(trim((string) preg_replace('/\s+/', ' ', $s)), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= hoTxt($titre) ?> – LaVache</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background:#f0f2f5; color:#111827; margin:0; font-family:system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif; }
    .top-line { height:2px; background:#94a3b8; }
    .bar { background:#fff; border-bottom:2px solid #cbd5e1; box-shadow:0 2px 10px rgba(15,23,42,.04); padding:.55rem 1rem; display:flex; align-items:center; gap:.75rem; position:sticky; top:0; z-index:10; }
    .bar img { width:40px; height:40px; object-fit:contain; border-radius:.65rem; background:#f8fafc; border:1px solid #e2e8f0; padding:3px; }
    .bar-info { line-height:1.2; padding-left:.75rem; border-left:1px solid #e5e7eb; min-width:0; }
    .bar-title { font-size:1.04rem; color:#dc3545; font-variant:small-caps; letter-spacing:.03em; white-space:nowrap; }
    .bar-sub { font-size:.8rem; color:#6b7280; white-space:nowrap; }
    .bottom-line { height:4px; background:#cbd5e1; }
    .wrap { max-width:900px; margin:1rem auto; padding:0 .85rem 2.5rem; }
    .pills { display:flex; gap:.4rem; margin-bottom:.6rem; flex-wrap:nowrap; overflow-x:auto; scrollbar-width:none; }
    .pills::-webkit-scrollbar { display:none; }
    .pill { padding:.25rem .8rem; border-radius:999px; border:1px solid #cbd5e1; background:#fff; color:#374151; font-size:.82rem; text-decoration:none; }
    .pill { white-space:nowrap; flex:0 0 auto; }
    .pill-contact { display:inline-flex; align-items:center; justify-content:center; padding:.25rem .6rem; color:#198754; border-color:#198754; }
    .pill-contact:hover { background:#198754; color:#fff; }
    .pill.on { background:#198754; border-color:#198754; color:#fff; }
    .search { width:100%; border:1px solid #dee2e6; border-radius:.55rem; padding:.45rem .7rem; font-size:.9rem; margin-bottom:.6rem; background:#fff; }
    .search:focus { outline:none; border-color:#198754; }
    .intro { font-size:.85rem; color:#4b5563; margin:.1rem 0 .6rem; }
    .card-h { background:#fff; border:1px solid #e5e7eb; border-radius:.65rem; padding:.65rem .85rem; margin-bottom:.12rem;
              display:flex; align-items:center; justify-content:space-between; gap:.6rem; box-shadow:0 1px 2px rgba(0,0,0,.03); }
    .card-h.is-hidden { display:none !important; }
    .info { min-width:0; flex:1 1 auto; overflow:hidden; }
    .l1 { font-size:.98rem; font-weight:600; line-height:1.25; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .nom { text-transform:lowercase; font-variant:small-caps; letter-spacing:.03em; }
    .stars { color:#ffc107; font-size:.85rem; margin-left:.3rem; }
    .l2 { font-size:.82rem; color:#4b5563; margin-top:.15rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .actions { display:inline-flex; align-items:center; gap:.4rem; flex-shrink:0; }
    .prix, .ask { display:inline-flex; align-items:center; justify-content:center; height:30px; padding:0 .55rem; border-radius:.45rem; white-space:nowrap; text-decoration:none; font-family:Verdana,Geneva,sans-serif; font-size:13px; }
    .prix { color:#dc3545; border:1px solid #f1aeb5; }
    .ask { color:#6b7280; border:1px dashed #ced4da; background:#f8f9fa; }
    .ask:hover { color:#111827; border-color:#198754; }
    .btn-res { display:inline-flex; align-items:center; height:30px; padding:0 .65rem; border-radius:.45rem; background:#198754; border:1px solid #198754; color:#fff; font-size:.78rem; font-variant:small-caps; letter-spacing:.02em; text-decoration:none; white-space:nowrap; }
    .btn-res:hover { background:#157347; color:#fff; }
    .lavache-ad-row { background:#fff; border:1px solid #e5e7eb; border-radius:.65rem; padding:.45rem .65rem; margin-bottom:.12rem; box-shadow:0 1px 2px rgba(0,0,0,.03); overflow:hidden; }
    .lavache-ad-row img { display:block; width:100%; max-height:135px; object-fit:cover; border-radius:.45rem; }
    @media (max-width:576px) {
      .bar-sub { font-size:.72rem; }
      .pill { padding:.22rem .6rem; font-size:.78rem; }
      .card-h { padding:.55rem .65rem; gap:.4rem; }
      .prix, .ask, .btn-res { height:27px; }
      .prix, .ask { font-size:12px; padding:0 .4rem; }
      .btn-res { padding:0 .5rem; font-size:.72rem; }
      .lavache-ad-row img { max-height:95px; }
    }
  </style>
  <?php if (file_exists(__DIR__ . '/pwa-head.php')) { include __DIR__ . '/pwa-head.php'; } ?>
</head>
<body>
  <div class="top-line" aria-hidden="true"></div>
  <div class="bar">
    <a href="index.php" title="Accueil"><img src="vache.png" alt="LaVache"></a>
    <div class="bar-info">
      <div class="bar-title"><?= hoTxt($titre) ?></div>
      <div class="bar-sub"><?= hoTxt($dateTxt) ?></div>
    </div>
  </div>
  <div class="bottom-line" aria-hidden="true"></div>

  <div class="wrap" id="lavacheMainContent">
    <div class="pills">
      <?php foreach ($cas as $k => $c): ?>
        <a class="pill <?= $k === $code ? 'on' : '' ?>" href="hotels-offres.php<?= $k === 'today' ? '' : '?d=' . $k ?>"><?= hoTxt($c[0]) ?></a>
      <?php endforeach; ?>
      <a class="pill pill-contact" href="contact.php" title="Nous contacter" aria-label="Nous contacter"><i class="bi bi-chat-dots"></i></a>
    </div>

    <?php if (empty($hotels)): ?>
      <div class="alert alert-info">Aucun hôtel disponible pour le moment.</div>
    <?php else: ?>
      <p class="intro"><?= (int) $nbOffres ?> offre<?= $nbOffres > 1 ? 's' : '' ?> publiée<?= $nbOffres > 1 ? 's' : '' ?> sur <?= count($hotels) ?> hôtels. Valables jusqu'à minuit.</p>
      <input type="search" class="search" id="q" placeholder="Hôtel, ville, code postal…" autocomplete="off">

      <?php foreach ($hotels as $h): ?>
        <?php
          $hid   = (int) $h['id'];
          $nom   = hoTxt((string) $h['nom']);
          $et    = max(0, min(5, (int) ($h['etoiles'] ?? 0)));
          $cp    = trim((string) ($h['code_postal'] ?? ''));
          $ville = trim((string) ($h['ville'] ?? ''));
          $adr   = trim((string) ($h['adresse'] ?? ''));
          $addr  = hoTxt($adr . (($cp !== '' || $ville !== '') ? ', ' : '') . trim($cp . ' ' . $ville));
          $offreId = (int) ($h['offre_id'] ?? 0);
          if ($offreId > 0) {
              $lienRes = 'offres-voyageur.php?go=' . $offreId;   // passe par le suivi de clic
          } else {
              $u = trim((string) ($h['url'] ?? ''));
              $sch = strtolower((string) parse_url($u, PHP_URL_SCHEME));
              $lienRes = ($u !== '' && filter_var($u, FILTER_VALIDATE_URL) && in_array($sch, ['http', 'https'], true))
                  ? $u : 'h-' . $hid;
          }
          $blob = mb_strtolower(html_entity_decode(strip_tags($nom . ' ' . $addr), ENT_QUOTES, 'UTF-8'), 'UTF-8');
        ?>
        <div class="card-h dash-row" data-s="<?= htmlspecialchars($blob, ENT_QUOTES, 'UTF-8') ?>">
          <div class="info">
            <div class="l1"><span class="nom"><?= $nom ?></span><?php if ($et > 0): ?><span class="stars"><?= str_repeat('★', $et) ?></span><?php endif; ?></div>
            <div class="l2"><?= $addr ?></div>
          </div>
          <div class="actions">
            <?php if ($offreId > 0): ?>
              <span class="prix"><?= number_format((float) $h['prix'], 0, ',', ' ') ?> €</span>
            <?php else: ?>
              <a class="ask" href="ask.php?h=<?= $hid ?>" title="Demander une disponibilité">Ask</a>
            <?php endif; ?>
            <a class="btn-res" href="<?= htmlspecialchars($lienRes, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">réserver</a>
          </div>
        </div>
      <?php endforeach; ?>
      <div id="vide" class="bg-white rounded-3 p-4 text-center text-muted shadow-sm d-none">Aucun hôtel ne correspond à votre recherche.</div>
    <?php endif; ?>
  </div>

  <script>
    // Pubs : liste dans pubs.php, affichées à tour de rôle (départ aléatoire)
    const LAVACHE_PUBS = <?= json_encode(lavachePubsActives(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    let pubDepart = Math.floor(Math.random() * Math.max(1, LAVACHE_PUBS.length));

    function creerPub(n) {
      if (!LAVACHE_PUBS.length) return document.createDocumentFragment();
      const pub = LAVACHE_PUBS[(pubDepart + n) % LAVACHE_PUBS.length];
      const row = document.createElement('div');
      row.className = 'lavache-ad-row';
      const img = document.createElement('img');
      img.src = pub.image; img.alt = pub.alt || 'Publicité';
      if (pub.lien) {
        const a = document.createElement('a');
        a.href = pub.lien; a.target = '_blank'; a.rel = 'noopener sponsored';
        a.appendChild(img); row.appendChild(a);
      } else { row.appendChild(img); }
      return row;
    }

    // Une pub toutes les 5 lignes visibles, uniquement s'il reste au moins une ligne en dessous
    function rafraichirPubs() {
      document.querySelectorAll('.lavache-ad-row').forEach(function (a) { a.remove(); });
      const vis = Array.from(document.querySelectorAll('#lavacheMainContent .dash-row')).filter(function (r) { return !r.classList.contains('is-hidden'); });
      let n = 0;
      for (let i = 4; i < vis.length - 1; i += 5) { vis[i].insertAdjacentElement('afterend', creerPub(n++)); }
    }

    const norm = function (s) { return (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9\s]/g, ' ').replace(/\s+/g, ' ').trim(); };
    const champ = document.getElementById('q');
    if (champ) {
      champ.addEventListener('input', function () {
        const t = norm(champ.value).split(' ').filter(Boolean);
        let nb = 0;
        document.querySelectorAll('#lavacheMainContent .dash-row').forEach(function (c) {
          const h = norm(c.getAttribute('data-s'));
          const ok = t.every(function (p) { return h.indexOf(p) !== -1; });
          c.classList.toggle('is-hidden', !ok); if (ok) nb++;
        });
        const v = document.getElementById('vide'); if (v) v.classList.toggle('d-none', nb > 0);
        rafraichirPubs();
      });
    }
    rafraichirPubs();
  </script>
</body>
</html>