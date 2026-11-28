<?php
// =============================================
// index.php - Hôtels & Publication de chambres (Admin)
// =============================================

require_once 'auth.php';
requireRole('admin');

// Chargement de config.php selon l'emplacement du fichier
$configPath = file_exists(__DIR__ . '/../../config.php')
    ? __DIR__ . '/../../config.php'
    : __DIR__ . '/config.php';
require_once $configPath;

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flashMessage = null;
$flashType = 'success';

// Détection dynamique des colonnes optionnelles sur `offres` pour éviter toute erreur SQL
$offreColumns = [];
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM offres");
    foreach ($colStmt->fetchAll() as $col) {
        $offreColumns[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $offreColumns = ['hotel_id' => true, 'type_chambre' => true, 'prix' => true, 'statut' => true];
}

function mbLen(string $str): int
{
    return function_exists('mb_strlen') ? mb_strlen($str, 'UTF-8') : strlen($str);
}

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

/**
 * Formate un nom d'hôtel en Title Case français :
 * première lettre de chaque mot en majuscule, sauf articles/prépositions courants
 * (de, du, des, la, le, les, l', d', au, aux, en, et, sur) en minuscules.
 */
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

/**
 * Découpe le nom d'hôtel en 2 lignes maximum de 21 caractères chacune,
 * sans couper les mots et en supprimant l'excédent si le nom est trop long.
 */
function splitHotelNameTwoLines(string $formattedName, int $maxPerLine = 21): array
{
    $clean = preg_replace('/\s+/u', ' ', trim($formattedName));
    if ($clean === '') {
        return ['', ''];
    }

    $words = explode(' ', $clean);
    $line1 = '';
    $line2 = '';
    $currentLine = 1;

    foreach ($words as $word) {
        $wordLen = mbLen($word);

        if ($currentLine === 1) {
            if ($line1 === '') {
                if ($wordLen <= $maxPerLine) {
                    $line1 = $word;
                } else {
                    break;
                }
            } else {
                $candidate = $line1 . ' ' . $word;
                if (mbLen($candidate) <= $maxPerLine) {
                    $line1 = $candidate;
                } else {
                    $currentLine = 2;
                    if ($wordLen <= $maxPerLine) {
                        $line2 = $word;
                    } else {
                        break;
                    }
                }
            }
        } else {
            $candidate = ($line2 === '') ? $word : ($line2 . ' ' . $word);
            if (mbLen($candidate) <= $maxPerLine) {
                $line2 = $candidate;
            } else {
                break;
            }
        }
    }

    return [$line1, $line2];
}

/**
 * Supprime le mot "chambre" (insensible à la casse) pour ne garder que le type d'offre.
 */
function formatOffreType(?string $rawOffre): string
{
    $offre = trim((string) $rawOffre);
    if ($offre === '') {
        return '';
    }

    $cleaned = preg_replace('/\bchambres?\b/iu', '', $offre);
    $cleaned = preg_replace('/\s{2,}/u', ' ', trim((string) $cleaned));
    return $cleaned !== '' ? mbUcfirst(mbLower($cleaned)) : '';
}

/**
 * Formate le prix avec € collé sans espace : ex. 79€
 */
function formatCompactPrice($rawPrice): string
{
    $num = (float) ($rawPrice ?? 0);
    $formatted = (floor($num) == $num)
        ? number_format($num, 0, '', '')
        : rtrim(rtrim(number_format($num, 2, ',', ''), '0'), ',');
    return $formatted . '€';
}

// Traitement des actions POST (publier une chambre, basculer statut, supprimer)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $flashMessage = "Jeton de sécurité invalide. Veuillez réessayer.";
        $flashType = 'danger';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'publier_chambre') {
            $hotelId     = isset($_POST['hotel_id']) ? (int) $_POST['hotel_id'] : 0;
            $typeChambre = trim($_POST['type_chambre'] ?? '');
            $prixRaw     = str_replace(',', '.', trim($_POST['prix'] ?? '0'));
            $prix        = (float) $prixRaw;
            $statut      = ($_POST['statut'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            $description = trim($_POST['description'] ?? '');
            $stock       = max(1, (int) ($_POST['stock'] ?? 1));

            // Vérifier que l'hôtel existe
            $stmtHotel = $pdo->prepare("SELECT id, nom FROM hotels WHERE id = :id LIMIT 1");
            $stmtHotel->execute([':id' => $hotelId]);
            $hotelCible = $stmtHotel->fetch();

            if (!$hotelCible) {
                $flashMessage = "Hôtel introuvable.";
                $flashType = 'danger';
            } elseif ($typeChambre === '' || $prix <= 0) {
                $flashMessage = "Veuillez renseigner un type de chambre et un prix supérieur à 0€.";
                $flashType = 'warning';
            } else {
                $fields = ['hotel_id', 'type_chambre', 'prix', 'statut'];
                $placeholders = [':hotel_id', ':type_chambre', ':prix', ':statut'];
                $params = [
                    ':hotel_id'     => $hotelId,
                    ':type_chambre' => $typeChambre,
                    ':prix'         => $prix,
                    ':statut'       => $statut,
                ];

                if (!empty($offreColumns['description'])) {
                    $fields[] = 'description';
                    $placeholders[] = ':description';
                    $params[':description'] = $description !== '' ? $description : null;
                }
                if (!empty($offreColumns['stock'])) {
                    $fields[] = 'stock';
                    $placeholders[] = ':stock';
                    $params[':stock'] = $stock;
                }
                if (!empty($offreColumns['created_at'])) {
                    $fields[] = 'created_at';
                    $placeholders[] = 'NOW()';
                }

                $sqlInsert = "INSERT INTO offres (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $placeholders) . ")";
                $stmtInsert = $pdo->prepare($sqlInsert);
                $stmtInsert->execute($params);

                $hotelAffiche = formatFrenchHotelName($hotelCible['nom']);
                $offreAffichee = formatOffreType($typeChambre);
                $prixAffiche = formatCompactPrice($prix);

                $flashMessage = "Chambre <strong>" . htmlspecialchars($offreAffichee !== '' ? $offreAffichee : $typeChambre, ENT_QUOTES, 'UTF-8')
                    . "</strong> (" . htmlspecialchars($prixAffiche, ENT_QUOTES, 'UTF-8') . ") publiée pour <strong>"
                    . htmlspecialchars($hotelAffiche, ENT_QUOTES, 'UTF-8') . "</strong>.";
            }
        } elseif ($action === 'toggle_statut') {
            $offreId = isset($_POST['offre_id']) ? (int) $_POST['offre_id'] : 0;
            if ($offreId > 0) {
                $stmtToggle = $pdo->prepare("
                    UPDATE offres
                    SET statut = CASE WHEN statut = 'active' THEN 'inactive' ELSE 'active' END
                    WHERE id = :id
                ");
                $stmtToggle->execute([':id' => $offreId]);
                $flashMessage = "Statut de l'offre #{$offreId} mis à jour.";
            }
        } elseif ($action === 'supprimer_offre') {
            $offreId = isset($_POST['offre_id']) ? (int) $_POST['offre_id'] : 0;
            if ($offreId > 0) {
                $stmtDel = $pdo->prepare("DELETE FROM offres WHERE id = :id");
                $stmtDel->execute([':id' => $offreId]);
                $flashMessage = "Offre #{$offreId} supprimée.";
            }
        }
    }
}

// Récupération des hôtels et du nombre d'offres par hôtel
$sqlHotels = "
    SELECT
        h.id,
        h.nom,
        h.adresse,
        h.code_postal,
        h.ville,
        h.telephone,
        h.email,
        h.url,
        COUNT(o.id) AS total_offres,
        SUM(CASE WHEN o.statut = 'active' THEN 1 ELSE 0 END) AS offres_actives
    FROM hotels h
    LEFT JOIN offres o ON o.hotel_id = h.id
    GROUP BY h.id, h.nom, h.adresse, h.code_postal, h.ville, h.telephone, h.email, h.url
    ORDER BY h.nom ASC
";
$hotels = $pdo->query($sqlHotels)->fetchAll();

// Liste des chambres / offres publiées
$filterHotelId = isset($_GET['hotel_id']) && $_GET['hotel_id'] !== '' ? (int) $_GET['hotel_id'] : 0;
$sqlOffres = "
    SELECT
        o.id,
        o.hotel_id,
        o.type_chambre,
        o.prix,
        o.statut,
        " . (!empty($offreColumns['description']) ? "o.description," : "NULL AS description,") . "
        " . (!empty($offreColumns['stock']) ? "o.stock," : "1 AS stock,") . "
        " . (!empty($offreColumns['created_at']) ? "o.created_at," : "NULL AS created_at,") . "
        h.nom AS hotel_nom,
        h.ville AS hotel_ville
    FROM offres o
    JOIN hotels h ON h.id = o.hotel_id
    " . ($filterHotelId > 0 ? "WHERE o.hotel_id = :hotel_id" : "") . "
    ORDER BY o.id DESC
";
$stmtOffres = $pdo->prepare($sqlOffres);
if ($filterHotelId > 0) {
    $stmtOffres->execute([':hotel_id' => $filterHotelId]);
} else {
    $stmtOffres->execute();
}
$offres = $stmtOffres->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>LaVache Admin – Hôtels &amp; Publication de chambres</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root { --row-max: 1180px; }
    body { background-color: #f8f9fa; }

    .index-wrap {
      max-width: var(--row-max);
      margin: 0 auto;
    }

    .compact-table th,
    .compact-table td {
      padding: 0.28rem 0.5rem;
      vertical-align: middle;
    }

    .compact-table th {
      font-size: 0.78rem;
      font-weight: 700;
      color: #212529;
      background-color: #f1f3f5;
      white-space: nowrap;
      line-height: 1.15;
    }

    .th-2l {
      display: inline-flex;
      flex-direction: column;
      align-items: center;
      line-height: 1.15;
    }

    .col-hotel {
      font-size: 0.85rem;
      font-weight: 500;
      line-height: 1.15;
      color: #212529;
      white-space: nowrap;
    }

    .hotel-line {
      display: block;
      white-space: nowrap;
    }

    .col-loc {
      font-size: 0.8rem;
      line-height: 1.15;
      color: #212529;
      white-space: nowrap;
      width: 170px;
      max-width: 170px;
    }

    .loc-line {
      display: block;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .col-offres-actives {
      width: 88px;
      min-width: 88px;
      max-width: 88px;
    }

    .col-lien-hotel {
      width: 56px;
      min-width: 56px;
      max-width: 56px;
    }

    .col-action {
      width: 82px;
      min-width: 82px;
      max-width: 82px;
    }

    .action-stack {
      display: inline-flex;
      flex-direction: column;
      align-items: stretch;
      gap: 0.14rem;
    }

    .btn-action-stack {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.69rem;
      line-height: 1.05;
      padding: 0.12rem 0.4rem;
      border-radius: 0.25rem;
      white-space: nowrap;
    }

    .col-offre {
      font-size: 0.84rem;
      color: #212529;
      max-width: 115px;
      width: 115px;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .col-prix {
      font-size: 0.86rem;
      font-weight: 600;
      white-space: nowrap;
      text-align: right;
      width: 68px;
      min-width: 68px;
      max-width: 68px;
    }

    .btn-compact {
      font-size: 0.72rem;
      line-height: 1.1;
      padding: 0.2rem 0.45rem;
      white-space: nowrap;
    }
  </style>
</head>
<body>
  <?php require_once 'nav.php'; ?>

  <div class="container py-4 pb-5 index-wrap">
    <?php if ($flashMessage !== null): ?>
      <div class="alert alert-<?= htmlspecialchars($flashType, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show py-2" role="alert">
        <?= $flashMessage ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
      </div>
    <?php endif; ?>

    <!-- Liste des hôtels avec bouton "Publier" dédié pour chaque hôtel -->
    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header bg-white fw-bold py-2 d-flex justify-content-between align-items-center">
        <span class="text-danger small-caps"><i class="bi bi-door-open me-1"></i> Hôtels Partenaires — Publier une chambre</span>
        <span class="badge bg-primary-subtle text-primary"><?= count($hotels) ?> hôtels</span>
      </div>
      <div class="table-responsive">
        <table class="table table-hover compact-table mb-0">
          <thead>
            <tr>
              <th>Hôtel</th>
              <th class="col-loc">Localisation</th>
              <th class="text-center col-offres-actives">
                <span class="th-2l">
                  <span>Offres</span>
                  <span>Actives</span>
                </span>
              </th>
              <th class="text-center col-lien-hotel">
                <span class="th-2l">
                  <span>Lien</span>
                  <span>Hôtel</span>
                </span>
              </th>
              <th class="text-start col-action">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($hotels)): ?>
              <tr>
                <td colspan="5" class="text-center py-4 text-muted">Aucun hôtel enregistré en base.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($hotels as $h): ?>
                <?php
                  $hid = (int) $h['id'];
                  $hotelFormatted = formatFrenchHotelName($h['nom'] ?? '');
                  [$hotelLine1, $hotelLine2] = splitHotelNameTwoLines($hotelFormatted, 21);
                  $hAdresse = trim((string) ($h['adresse'] ?? ''));
                  $hCpVille = trim((string) (($h['code_postal'] ?? '') . ' ' . ($h['ville'] ?? '')));
                  $locFullTitle = trim($hAdresse . ($hAdresse !== '' && $hCpVille !== '' ? ' — ' : '') . $hCpVille);
                ?>
                <tr>
                  <td class="col-hotel" title="<?= htmlspecialchars($hotelFormatted, ENT_QUOTES, 'UTF-8') ?>">
                    <span class="hotel-line"><?= htmlspecialchars($hotelLine1, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if ($hotelLine2 !== ''): ?>
                      <span class="hotel-line"><?= htmlspecialchars($hotelLine2, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                  </td>
                  <td class="col-loc" title="<?= htmlspecialchars($locFullTitle, ENT_QUOTES, 'UTF-8') ?>">
                    <?php if ($hAdresse !== ''): ?>
                      <span class="loc-line"><?= htmlspecialchars($hAdresse, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                    <?php if ($hCpVille !== ''): ?>
                      <span class="loc-line text-muted"><?= htmlspecialchars($hCpVille, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                  </td>
                  <td class="text-center text-nowrap col-offres-actives">
                    <span class="badge bg-success-subtle text-success">
                      <?= (int) $h['offres_actives'] ?> / <?= (int) $h['total_offres'] ?>
                    </span>
                  </td>
                  <td class="text-center text-nowrap small col-lien-hotel">
                    <?php if (!empty($h['url'])): ?>
                      <a href="<?= htmlspecialchars($h['url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="text-decoration-none" title="Ouvrir le site de l'hôtel">
                        <i class="bi bi-box-arrow-up-right"></i>
                      </a>
                    <?php else: ?>
                      <span class="text-muted">—</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-start text-nowrap col-action">
                    <div class="action-stack">
                      <button
                        type="button"
                        class="btn btn-primary btn-action-stack btn-publier-hotel"
                        data-bs-toggle="modal"
                        data-bs-target="#modalPublierChambre"
                        data-hotel-id="<?= $hid ?>"
                        data-hotel-nom="<?= htmlspecialchars($hotelFormatted, ENT_QUOTES, 'UTF-8') ?>"
                      >
                        Publier
                      </button>
                      <a href="?hotel_id=<?= $hid ?>" class="btn btn-outline-secondary btn-action-stack" title="Filtrer les offres de cet hôtel">
                        Offres
                      </a>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Chambres / offres déjà publiées -->
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold">
          <i class="bi bi-list-ul me-1"></i> Chambres publiées (<?= count($offres) ?>)
        </span>
        <?php if ($filterHotelId > 0): ?>
          <a href="index.php" class="btn btn-outline-secondary btn-compact">Afficher tous les hôtels</a>
        <?php endif; ?>
      </div>
      <div class="table-responsive">
        <table class="table table-striped table-hover compact-table mb-0 small">
          <thead>
            <tr>
              <th>#ID</th>
              <th>Hôtel</th>
              <th class="col-offre">Offre</th>
              <th class="col-prix">Tarif</th>
              <th class="text-center">Statut</th>
              <th class="text-end">Gestion</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($offres)): ?>
              <tr>
                <td colspan="6" class="text-center py-4 text-muted">Aucune chambre publiée pour le moment.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($offres as $o): ?>
                <?php
                  $oid = (int) $o['id'];
                  $isActive = (($o['statut'] ?? 'active') === 'active');
                  $hotelFormatted = formatFrenchHotelName($o['hotel_nom'] ?? '');
                  [$hotelLine1, $hotelLine2] = splitHotelNameTwoLines($hotelFormatted, 21);
                  $offreFormatted = formatOffreType($o['type_chambre'] ?? '');
                  $prixFormatted = formatCompactPrice($o['prix'] ?? 0);
                ?>
                <tr>
                  <td class="text-nowrap">#<?= $oid ?></td>
                  <td class="col-hotel" title="<?= htmlspecialchars($hotelFormatted, ENT_QUOTES, 'UTF-8') ?>">
                    <span class="hotel-line"><?= htmlspecialchars($hotelLine1, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if ($hotelLine2 !== ''): ?>
                      <span class="hotel-line"><?= htmlspecialchars($hotelLine2, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                    <?php if (!empty($o['hotel_ville'])): ?>
                      <div class="small text-muted"><?= htmlspecialchars($o['hotel_ville'], ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="col-offre" title="<?= htmlspecialchars($offreFormatted . (!empty($o['description']) ? ' — ' . $o['description'] : ''), ENT_QUOTES, 'UTF-8') ?>">
                    <div><?= htmlspecialchars($offreFormatted, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php if (!empty($o['description'])): ?>
                      <div class="small text-muted text-truncate"><?= htmlspecialchars($o['description'], ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="col-prix text-danger">
                    <?= htmlspecialchars($prixFormatted, ENT_QUOTES, 'UTF-8') ?>
                  </td>
                  <td class="text-center text-nowrap">
                    <?php if ($isActive): ?>
                      <span class="badge bg-success">Active</span>
                    <?php else: ?>
                      <span class="badge bg-secondary">Inactive</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-end text-nowrap">
                    <form method="post" class="d-inline">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                      <input type="hidden" name="action" value="toggle_statut">
                      <input type="hidden" name="offre_id" value="<?= $oid ?>">
                      <button type="submit" class="btn btn-outline-primary btn-compact">
                        <?= $isActive ? 'Désactiver' : 'Activer' ?>
                      </button>
                    </form>
                    <form method="post" class="d-inline" onsubmit="return confirm('Supprimer cette chambre ?');">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                      <input type="hidden" name="action" value="supprimer_offre">
                      <input type="hidden" name="offre_id" value="<?= $oid ?>">
                      <button type="submit" class="btn btn-outline-danger btn-compact" title="Supprimer">
                        <i class="bi bi-trash"></i>
                      </button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Modale de publication de chambre (pré-remplie par le bouton "Publier" de chaque hôtel) -->
  <div class="modal fade" id="modalPublierChambre" tabindex="-1" aria-labelledby="modalPublierLabel" aria-hidden="true">
    <div class="modal-dialog">
      <form method="post" class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="modalPublierLabel">
            Publier une chambre — <span id="modalHotelNom" class="text-primary"></span>
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="publier_chambre">
          <input type="hidden" name="hotel_id" id="modalHotelId" value="">

          <div class="mb-3">
            <label for="type_chambre" class="form-label fw-semibold">Type de chambre *</label>
            <input type="text" name="type_chambre" id="type_chambre" class="form-control" placeholder="Ex. Chambre Double Supérieure, Familiale..." required>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-sm-6">
              <label for="prix" class="form-label fw-semibold">Tarif dernière minute (€) *</label>
              <input type="number" step="0.01" min="1" name="prix" id="prix" class="form-control" placeholder="Ex. 79.00" required>
            </div>
            <div class="col-sm-6">
              <label for="statut" class="form-label fw-semibold">Statut de publication</label>
              <select name="statut" id="statut" class="form-select">
                <option value="active" selected>Active (visible sur La Vache)</option>
                <option value="inactive">Inactive (brouillon / masquée)</option>
              </select>
            </div>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-sm-4">
              <label for="stock" class="form-label fw-semibold">Stock indicatif</label>
              <input type="number" min="1" name="stock" id="stock" class="form-control" value="1">
            </div>
            <div class="col-sm-8">
              <label for="description" class="form-label fw-semibold">Précision / note courte</label>
              <input type="text" name="description" id="description" class="form-control" placeholder="Ex. Dernière chambre dispo ce soir">
            </div>
          </div>

          <div class="alert alert-light border small mb-0 text-muted">
            Réservation et paiement directs sur le site de l'hôtel. Commission de <strong>21€</strong> due par réservation conclue.
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-check2-circle me-1"></i>Publier la chambre
          </button>
        </div>
      </form>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.querySelectorAll('.btn-publier-hotel').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var hotelId = btn.getAttribute('data-hotel-id') || '';
        var hotelNom = btn.getAttribute('data-hotel-nom') || '';
        document.getElementById('modalHotelId').value = hotelId;
        document.getElementById('modalHotelNom').textContent = hotelNom;
        document.getElementById('type_chambre').focus();
      });
    });
  </script>
</body>
</html>