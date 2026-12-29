<?php
// =============================================
// saint-sylvestre.php - Tous les hôtels ; ceux qui participent affichent leur prix (offre du 31 décembre)
// =============================================
require_once __DIR__ . '/offres-lib.php';

$configPath = file_exists(__DIR__ . '/../../config.php')
    ? __DIR__ . '/../../config.php'
    : __DIR__ . '/config.php';
require_once $configPath;

const SYLVESTRE_DATE = '2026-12-31';          // date de l'offre (valable jusqu'à minuit, Paris)
$today = lavacheAujourdhui();
$termine = ($today > SYLVESTRE_DATE);

// Colonnes disponibles dans `hotels`
$hotelColumns = [];
try {
    foreach ($pdo->query("SHOW COLUMNS FROM hotels")->fetchAll() as $col) {
        $hotelColumns[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $hotelColumns = [];
}

$hotels = [];
if (!$termine) {
    try {
        $stmt = $pdo->prepare("
            SELECT h.id, h.nom, h.adresse, h.code_postal, h.ville,
                   " . (!empty($hotelColumns['etoiles']) ? "h.etoiles" : "0") . " AS etoiles,
                   o.id AS offre_id, o.prix, o.type_chambre
            FROM hotels h
            LEFT JOIN offres o
                   ON o.id = (SELECT o2.id FROM offres o2
                              WHERE o2.hotel_id = h.id AND o2.statut = 'active' AND o2.date_offre = :d
                              ORDER BY o2.id DESC LIMIT 1)
            ORDER BY (o.id IS NULL) ASC, o.prix ASC, h.nom ASC
            LIMIT 500
        ");
        $stmt->execute([':d' => SYLVESTRE_DATE]);
        $hotels = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('saint-sylvestre.php : ' . $e->getMessage());
        $hotels = [];
    }
}
$nbParticipants = 0;
foreach ($hotels as $h) {
    if (!empty($h['offre_id'])) { $nbParticipants++; }
}

function sylvTxt(string $s): string
{
    return htmlspecialchars(trim((string) preg_replace('/\s+/', ' ', $s)), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Offres Saint-Sylvestre – LaVache</title>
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
    .search { width:100%; border:1px solid #dee2e6; border-radius:.55rem; padding:.45rem .7rem; font-size:.9rem; margin-bottom:.6rem; background:#fff; }
    .search:focus { outline:none; border-color:#198754; }
    .card-h { background:#fff; border:1px solid #e5e7eb; border-radius:.65rem; padding:.65rem .85rem; margin-bottom:.15rem;
              display:flex; align-items:center; justify-content:space-between; gap:.6rem; box-shadow:0 1px 2px rgba(0,0,0,.03); }
    .card-h.is-off-hotel { opacity:.78; }
    .card-h.is-hidden { display:none !important; }
    .card-h.participe { border-color:#198754; }
    .info { min-width:0; flex:1 1 auto; overflow:hidden; }
    .l1 { font-size:.98rem; font-weight:600; line-height:1.25; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .nom { text-transform:lowercase; font-variant:small-caps; letter-spacing:.03em; }
    .stars { color:#ffc107; font-size:.85rem; margin-left:.3rem; }
    .l2 { font-size:.82rem; color:#4b5563; margin-top:.15rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .l3 { font-size:.75rem; color:#6b7280; margin-top:.1rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .actions { display:inline-flex; align-items:center; gap:.4rem; flex-shrink:0; }
    .prix { font-family:Verdana,Geneva,sans-serif; font-size:14px; color:#dc3545; border:1px solid #f1aeb5; border-radius:.45rem; padding:.2rem .5rem; white-space:nowrap; }
    .btn-res { display:inline-flex; align-items:center; height:30px; padding:0 .65rem; border-radius:.45rem; background:#198754; border:1px solid #198754; color:#fff; font-size:.78rem; font-variant:small-caps; letter-spacing:.02em; text-decoration:none; white-space:nowrap; }
    .btn-res:hover { background:#157347; color:#fff; }
    .pas-offre { font-size:.78rem; color:#6b7280; white-space:nowrap; }
    .ico { width:30px; height:30px; border-radius:.45rem; border:1px solid #dee2e6; background:#f8fafc; color:#111827; display:inline-flex; align-items:center; justify-content:center; text-decoration:none; font-size:.85rem; }
    .ico:hover { background:#e9ecef; color:#000; }
    .intro { font-size:.88rem; color:#4b5563; margin:.2rem 0 .7rem; }
    @media (max-width:576px) {
      .bar-sub { font-size:.72rem; }
      .card-h { padding:.55rem .65rem; gap:.4rem; }
      .ico, .btn-res { height:27px; }
      .ico { width:27px; }
    }
  </style>
  <?php if (file_exists(__DIR__ . '/pwa-head.php')) { include __DIR__ . '/pwa-head.php'; } ?>
</head>
<body>
  <div class="top-line" aria-hidden="true"></div>
  <div class="bar">
    <a href="index.php" title="Accueil"><img src="vache.png" alt="LaVache"></a>
    <div class="bar-info">
      <div class="bar-title">Offres Saint-Sylvestre</div>
      <div class="bar-sub" id="dateLine">31 décembre 2026</div>
    </div>
  </div>
  <div class="bottom-line" aria-hidden="true"></div>

  <div class="wrap">
  <?php if ($termine): ?>
    <div class="alert alert-info">
      Les offres de la Saint-Sylvestre sont terminées.
      <a href="plus-hotels-rooms.php" class="alert-link">Voir tous les hôtels</a>
    </div>
  <?php elseif (empty($hotels)): ?>
    <div class="alert alert-info">Aucun hôtel disponible pour le moment.</div>
  <?php else: ?>
    <p class="intro">
      <?= (int) $nbParticipants ?> hôtel<?= $nbParticipants > 1 ? 's' : '' ?> participant<?= $nbParticipants > 1 ? 's' : '' ?> sur <?= count($hotels) ?>.
      Offres valables jusqu'à minuit le 31 décembre.
    </p>
    <input type="search" class="search" id="q" placeholder="Hôtel, ville, code postal…" autocomplete="off">

    <?php foreach ($hotels as $h): ?>
      <?php
        $hid  = (int) $h['id'];
        $nom  = sylvTxt((string) $h['nom']);
        $et   = max(0, min(5, (int) ($h['etoiles'] ?? 0)));
        $cp   = trim((string) ($h['code_postal'] ?? ''));
        $ville = trim((string) ($h['ville'] ?? ''));
        $adr  = trim((string) ($h['adresse'] ?? ''));
        $addr = sylvTxt($adr . (($cp !== '' || $ville !== '') ? ', ' : '') . trim($cp . ' ' . $ville));
        $offreId = (int) ($h['offre_id'] ?? 0);
        $blob = mb_strtolower(strip_tags(html_entity_decode($nom . ' ' . $addr, ENT_QUOTES, 'UTF-8')), 'UTF-8');
      ?>
      <div class="card-h <?= $offreId > 0 ? 'participe' : 'is-off-hotel' ?>" data-s="<?= htmlspecialchars($blob, ENT_QUOTES, 'UTF-8') ?>">
        <div class="info">
          <div class="l1"><span class="nom"><?= $nom ?></span><?php if ($et > 0): ?><span class="stars"><?= str_repeat('★', $et) ?></span><?php endif; ?></div>
          <div class="l2"><?= $addr ?></div>
          <?php if ($offreId > 0 && trim((string) $h['type_chambre']) !== ''): ?>
            <div class="l3"><?= sylvTxt((string) $h['type_chambre']) ?></div>
          <?php endif; ?>
        </div>
        <div class="actions">
          <?php if ($offreId > 0): ?>
            <span class="prix"><?= number_format((float) $h['prix'], 0, ',', ' ') ?> €</span>
            <a class="btn-res" href="offres-voyageur.php?go=<?= $offreId ?>" target="_blank" rel="noopener">réserver</a>
          <?php else: ?>
            <span class="pas-offre">pas encore d'offre</span>
            <a class="ico" href="ask.php?h=<?= $hid ?>" title="Demander une chambre pour une date"><i class="bi bi-calendar-check"></i></a>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
    <div id="vide" class="bg-white rounded-3 p-4 text-center text-muted shadow-sm d-none">Aucun hôtel ne correspond à votre recherche.</div>
  <?php endif; ?>
  </div>

  <script>
    (function () {
      var n = function (s) { return (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9\s]/g, ' ').replace(/\s+/g, ' ').trim(); };
      var q = document.getElementById('q');
      if (q) {
        q.addEventListener('input', function () {
          var t = n(q.value).split(' ').filter(Boolean), vis = 0;
          document.querySelectorAll('.card-h').forEach(function (c) {
            var h = n(c.getAttribute('data-s')), ok = t.every(function (p) { return h.indexOf(p) !== -1; });
            c.classList.toggle('is-hidden', !ok); if (ok) vis++;
          });
          var v = document.getElementById('vide'); if (v) v.classList.toggle('d-none', vis > 0);
        });
      }
    })();
  </script>
</body>
</html>