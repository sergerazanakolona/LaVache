<?php
// =============================================
// offres-voyageur.php - Catalogue public voyageur & suivi de clic
// =============================================

$configPath = file_exists(__DIR__ . '/../../config.php')
    ? __DIR__ . '/../../config.php'
    : __DIR__ . '/config.php';
require_once $configPath;

function mbLower(string $str): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($str, 'UTF-8') : strtolower($str);
}

function mbUcfirst(string $str): string
{
    if ($str === '') {
        return '';
    }
    if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
        return mb_strtoupper(mb_substr($str, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($str, 1, null, 'UTF-8');
    }
    return ucfirst($str);
}

function formatFrenchHotelName(?string $rawName): string
{
    $name = trim((string) $rawName);
    if ($name === '') {
        return '';
    }

    $lower = mbLower($name);
    $minorWords = ['de', 'du', 'des', 'la', 'le', 'les', 'au', 'aux', 'en', 'et', 'sur', 'a', 'à'];

    $lower = preg_replace_callback(
        "/\b([ld])['’]([^\s]+)/iu",
        static function (array $m): string {
            return mbLower($m[1]) . "'" . mbLower($m[2]);
        },
        $lower
    );

    $parts = preg_split('/(\s+|-)/u', $lower, -1, PREG_SPLIT_DELIM_CAPTURE);
    $isFirstWord = true;

    foreach ($parts as $idx => $token) {
        if ($token === '' || preg_match('/^(\s+|-)$/u', $token)) {
            continue;
        }

        if (preg_match("/^([ld])['’](.+)$/iu", $token, $elision)) {
            $prefix = mbLower($elision[1]) . "'";
            $rest   = $elision[2];
            $parts[$idx] = $prefix . ($isFirstWord ? mbUcfirst($rest) : mbLower($rest));
            $isFirstWord = false;
            continue;
        }

        $tokenLower = mbLower($token);
        if (!$isFirstWord && in_array($tokenLower, $minorWords, true)) {
            $parts[$idx] = $tokenLower;
        } else {
            $parts[$idx] = mbUcfirst($tokenLower);
        }
        $isFirstWord = false;
    }

    return implode('', $parts);
}

function formatCompactPrice($rawPrice): string
{
    $num = (float) ($rawPrice ?? 0);
    $formatted = (floor($num) == $num)
        ? number_format($num, 0, '', '')
        : rtrim(rtrim(number_format($num, 2, ',', ''), '0'), ',');
    return $formatted . '€';
}

function isSafeExternalUrl(?string $url): bool
{
    $u = trim((string) $url);
    if ($u === '' || !filter_var($u, FILTER_VALIDATE_URL)) {
        return false;
    }
    $scheme = strtolower((string) parse_url($u, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true);
}

// Détection dynamique des colonnes de `offres` et `clics_reservation`
$offreCols = [];
try {
    foreach ($pdo->query("SHOW COLUMNS FROM offres")->fetchAll() as $col) {
        $offreCols[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $offreCols = ['hotel_id' => true, 'type_chambre' => true, 'prix' => true, 'statut' => true];
}

$clicCols = [];
try {
    foreach ($pdo->query("SHOW COLUMNS FROM clics_reservation")->fetchAll() as $col) {
        $clicCols[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $clicCols = [];
}

// Traitement d'un clic sortant vers l'hôtel (?go=ID_OFFRE)
$goOffreId = isset($_GET['go']) ? (int) $_GET['go'] : 0;
if ($goOffreId > 0) {
    $sqlTarget = "
        SELECT
            o.id AS offre_id,
            o.hotel_id,
            o.prix,
            h.url AS hotel_url
        FROM offres o
        JOIN hotels h ON h.id = o.hotel_id
        WHERE o.id = :offre_id
          AND o.statut = 'active'
        LIMIT 1
    ";
    $stmtTarget = $pdo->prepare($sqlTarget);
    $stmtTarget->execute([':offre_id' => $goOffreId]);
    $target = $stmtTarget->fetch();

    if ($target && isSafeExternalUrl($target['hotel_url'] ?? '')) {
        try {
            if (!empty($clicCols)) {
                $fields = [];
                $placeholders = [];
                $params = [];

                if (!empty($clicCols['hotel_id'])) {
                    $fields[] = 'hotel_id';
                    $placeholders[] = ':hotel_id';
                    $params[':hotel_id'] = (int) $target['hotel_id'];
                }
                if (!empty($clicCols['offre_id'])) {
                    $fields[] = 'offre_id';
                    $placeholders[] = ':offre_id';
                    $params[':offre_id'] = (int) $target['offre_id'];
                }
                if (!empty($clicCols['statut'])) {
                    $fields[] = 'statut';
                    $placeholders[] = ':statut';
                    $params[':statut'] = 'clic';
                }
                if (!empty($clicCols['prix'])) {
                    $fields[] = 'prix';
                    $placeholders[] = ':prix';
                    $params[':prix'] = (float) ($target['prix'] ?? 0);
                }
                if (!empty($clicCols['ip_address'])) {
                    $fields[] = 'ip_address';
                    $placeholders[] = ':ip_address';
                    $params[':ip_address'] = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
                }
                if (!empty($clicCols['user_agent'])) {
                    $fields[] = 'user_agent';
                    $placeholders[] = ':user_agent';
                    $params[':user_agent'] = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
                }
                if (!empty($clicCols['created_at'])) {
                    $fields[] = 'created_at';
                    $placeholders[] = 'NOW()';
                }

                if (!empty($fields)) {
                    $sqlClic = "INSERT INTO clics_reservation (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $placeholders) . ")";
                    $stmtClic = $pdo->prepare($sqlClic);
                    $stmtClic->execute($params);
                }
            }
        } catch (Throwable $e) {
            error_log('Erreur tracage clic voyageur (offre_id=' . $goOffreId . '): ' . $e->getMessage());
        }

        header('Location: ' . trim((string) $target['hotel_url']), true, 302);
        exit;
    }
}

// Liste des villes disponibles pour les offres actives
$villes = [];
try {
    $stmtVilles = $pdo->query("
        SELECT DISTINCT TRIM(h.ville) AS ville
        FROM offres o
        JOIN hotels h ON h.id = o.hotel_id
        WHERE o.statut = 'active'
          AND h.ville IS NOT NULL
          AND TRIM(h.ville) <> ''
        ORDER BY ville ASC
    ");
    $villes = $stmtVilles->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    $villes = [];
}

$selectedVille = trim((string) ($_GET['ville'] ?? ''));
$searchQuery   = trim((string) ($_GET['q'] ?? ''));

$where = ["o.statut = 'active'"];
$params = [];

if ($selectedVille !== '') {
    $where[] = "LOWER(TRIM(h.ville)) = LOWER(:ville)";
    $params[':ville'] = $selectedVille;
}

if ($searchQuery !== '') {
    $where[] = "(h.nom LIKE :q OR h.ville LIKE :q OR o.type_chambre LIKE :q)";
    $params[':q'] = '%' . $searchQuery . '%';
}

$sqlCatalog = "
    SELECT
        o.id,
        o.type_chambre,
        o.prix,
        " . (!empty($offreCols['description']) ? "o.description," : "NULL AS description,") . "
        " . (!empty($offreCols['stock']) ? "o.stock," : "NULL AS stock,") . "
        h.nom AS hotel_nom,
        h.adresse,
        h.code_postal,
        h.ville,
        h.url AS hotel_url
    FROM offres o
    JOIN hotels h ON h.id = o.hotel_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY o.prix ASC, o.id DESC
";
$stmtCatalog = $pdo->prepare($sqlCatalog);
$stmtCatalog->execute($params);
$offresActives = $stmtCatalog->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>LaVache – Chambres disponibles en dernière minute</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background-color: #f8f9fa; color: #212529; }
    .hero-banner {
      background: linear-gradient(135deg, #198754 0%, #146c43 100%);
      color: #fff;
      border-radius: 1rem;
    }
    .offer-card {
      border: none;
      border-radius: 0.85rem;
      box-shadow: 0 0.2rem 0.65rem rgba(0, 0, 0, 0.06);
      transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .offer-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 0.45rem 1rem rgba(0, 0, 0, 0.09);
    }
    .price-tag {
      font-size: 1.35rem;
      font-weight: 700;
      color: #dc3545;
      white-space: nowrap;
    }
  </style>
</head>
<body>
  <div class="container py-4 pb-5" style="max-width: 1080px;">
    <div class="hero-banner p-4 mb-4 shadow-sm">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
          <span class="badge bg-light text-success mb-2">LaVache • Dernière minute</span>
          <h1 class="h3 fw-bold mb-1">Chambres d'hôtel disponibles</h1>
          <p class="mb-0 text-white-50">
            Choisissez une offre et finalisez votre réservation et votre paiement directement sur le site de l'hôtel.
          </p>
        </div>
        <div class="text-md-end">
          <span class="badge bg-white text-dark fs-6 px-3 py-2">
            <?= count($offresActives) ?> offre<?= count($offresActives) > 1 ? 's' : '' ?>
          </span>
        </div>
      </div>
    </div>

    <form method="get" class="card border-0 shadow-sm mb-4">
      <div class="card-body py-3">
        <div class="row g-2 align-items-center">
          <div class="col-md-5">
            <label for="q" class="visually-hidden">Rechercher un hôtel ou une chambre</label>
            <input
              type="text"
              id="q"
              name="q"
              value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>"
              class="form-control"
              placeholder="Rechercher un hôtel, une ville, un type de chambre..."
            >
          </div>
          <div class="col-md-4">
            <label for="ville" class="visually-hidden">Filtrer par ville</label>
            <select id="ville" name="ville" class="form-select">
              <option value="">Toutes les villes</option>
              <?php foreach ($villes as $v): ?>
                <option value="<?= htmlspecialchars($v, ENT_QUOTES, 'UTF-8') ?>" <?= mbLower($selectedVille) === mbLower($v) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($v, ENT_QUOTES, 'UTF-8') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-success w-100">
              <i class="bi bi-search me-1"></i>Filtrer
            </button>
            <?php if ($selectedVille !== '' || $searchQuery !== ''): ?>
              <a href="offres-voyageur.php" class="btn btn-outline-secondary" title="Réinitialiser">
                <i class="bi bi-x-lg"></i>
              </a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </form>

    <?php if (empty($offresActives)): ?>
      <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-5 text-muted">
          <i class="bi bi-door-closed fs-2 d-block mb-2"></i>
          Aucune chambre active ne correspond à votre recherche pour le moment.
        </div>
      </div>
    <?php else: ?>
      <div class="row g-3">
        <?php foreach ($offresActives as $offre): ?>
          <?php
            $oid        = (int) $offre['id'];
            $hotelNom   = formatFrenchHotelName($offre['hotel_nom'] ?? 'Hôtel partenaire');
            $ville      = trim((string) ($offre['ville'] ?? ''));
            $adresse    = trim((string) ($offre['adresse'] ?? ''));
            $cp         = trim((string) ($offre['code_postal'] ?? ''));
            $locText    = trim($adresse . ($adresse !== '' && ($cp !== '' || $ville !== '') ? ' — ' : '') . trim($cp . ' ' . $ville));
            $typeChb    = trim((string) ($offre['type_chambre'] ?? 'Chambre'));
            $prixText   = formatCompactPrice($offre['prix'] ?? 0);
            $hasUrl     = isSafeExternalUrl($offre['hotel_url'] ?? '');
          ?>
          <div class="col-md-6">
            <div class="card offer-card h-100">
              <div class="card-body d-flex flex-column justify-content-between">
                <div>
                  <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                    <h2 class="h5 fw-bold mb-0"><?= htmlspecialchars($hotelNom, ENT_QUOTES, 'UTF-8') ?></h2>
                    <span class="price-tag"><?= htmlspecialchars($prixText, ENT_QUOTES, 'UTF-8') ?></span>
                  </div>
                  <?php if ($locText !== ''): ?>
                    <div class="small text-muted mb-2">
                      <i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($locText, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                  <?php endif; ?>

                  <div class="fw-semibold mb-1"><?= htmlspecialchars($typeChb, ENT_QUOTES, 'UTF-8') ?></div>
                  <?php if (!empty($offre['description'])): ?>
                    <p class="small text-muted mb-2"><?= htmlspecialchars((string) $offre['description'], ENT_QUOTES, 'UTF-8') ?></p>
                  <?php endif; ?>
                  <?php if (isset($offre['stock']) && (int) $offre['stock'] > 0): ?>
                    <div class="small text-success mb-3">
                      <i class="bi bi-check-circle me-1"></i><?= (int) $offre['stock'] ?> chambre<?= (int) $offre['stock'] > 1 ? 's' : '' ?> disponible<?= (int) $offre['stock'] > 1 ? 's' : '' ?>
                    </div>
                  <?php endif; ?>
                </div>

                <div class="pt-2 border-top d-flex justify-content-between align-items-center gap-2">
                  <span class="small text-muted">Paiement direct à l'hôtel</span>
                  <?php if ($hasUrl): ?>
                    <a
                      href="offres-voyageur.php?go=<?= $oid ?>"
                      target="_blank"
                      rel="noopener noreferrer"
                      class="btn btn-success btn-sm px-3"
                    >
                      Réserver chez l'hôtel <i class="bi bi-box-arrow-up-right ms-1"></i>
                    </a>
                  <?php else: ?>
                    <span class="badge bg-secondary">Lien indisponible</span>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>