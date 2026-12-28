<?php
require_once 'auth.php';
require_once __DIR__ . '/offres-lib.php';
requireRoles(['admin', 'hotelier']);

// Chargement de config.php (compatible depuis lavache/hotels/hotels.php ou la racine)
$configPath = file_exists(__DIR__ . '/../../config.php')
    ? __DIR__ . '/../../config.php'
    : __DIR__ . '/config.php';
require_once $configPath;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLoggedIn = !empty($_SESSION['user_id']);
$userRole   = strtolower((string) ($_SESSION['user_role'] ?? $_SESSION['role'] ?? ''));
$isAdmin    = function_exists('isAdmin') ? (bool) isAdmin() : ($userRole === 'admin');
$userLabel  = trim((string) ($_SESSION['user_name'] ?? $_SESSION['username'] ?? $_SESSION['email'] ?? ''));
if ($userLabel === '' && $isLoggedIn) {
    $userLabel = $isAdmin ? 'Admin' : 'Compte';
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flashMessage = null;
$flashType = 'success';

// Invitation Saint-Sylvestre : crée le lien personnel /p-… d'un hôtel (admin uniquement, réponse JSON)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'creer_invitation') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    $sortie = static function (int $code, array $data): void {
        http_response_code($code);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };
    if (empty($isAdmin)) {
        $sortie(403, ['ok' => false, 'message' => 'Réservé à l\'administrateur.']);
    }
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $sortie(400, ['ok' => false, 'message' => 'Jeton de sécurité invalide. Rechargez la page.']);
    }
    $hotelIdInv = (int) ($_POST['hotel_id'] ?? 0);
    $occInv = (($_POST['d'] ?? '') === '14-02') ? '14-02' : '31-12'; // Saint-Valentin ou Saint-Sylvestre
    $stInv = $pdo->prepare('SELECT id, nom, ville FROM hotels WHERE id = ? LIMIT 1');
    $stInv->execute([$hotelIdInv]);
    $hotelInv = $stInv->fetch();
    if (!$hotelInv) {
        $sortie(404, ['ok' => false, 'message' => 'Hôtel introuvable.']);
    }
    try {
        $jetonInv = bin2hex(random_bytes(8)); // 16 caractères : lien court /p-…
        $maintenantInv = new DateTime('now', new DateTimeZone('Europe/Paris'));
        $expireInv = (clone $maintenantInv)->modify('+21 days');
        if ($occInv === '14-02') { // le lien Saint-Valentin vit jusqu'à minuit le jour de la Saint-Valentin
            $expireInv = new DateTime(lavacheDatesSpeciales()['14-02']['date'] . ' 23:59:59', new DateTimeZone('Europe/Paris'));
        }
        $pdo->prepare('INSERT INTO hotel_invitations (hotel_id, token_hash, expire_le, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$hotelIdInv, hash('sha256', $jetonInv), $expireInv->format('Y-m-d H:i:s'), $maintenantInv->format('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        error_log('hotels.php creer_invitation : ' . $e->getMessage());
        $sortie(500, ['ok' => false, 'message' => 'Impossible de créer le lien (table hotel_invitations absente ?).']);
    }
    $protoInv = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $hoteInv = $_SERVER['HTTP_HOST'] ?? 'lavache.app';
    $dirInv = (strpos($hoteInv, 'lavache.app') !== false) ? '' : rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    $lienInv = $protoInv . '://' . $hoteInv . $dirInv . '/p-' . $jetonInv . ($occInv === '14-02' ? '?d=14-02' : '');

    $sortie(200, [
        'ok' => true,
        'hotel' => (string) $hotelInv['nom'],
        'ville' => (string) $hotelInv['ville'],
        'lien' => $lienInv,
        'expire' => $expireInv->format('d/m/Y'),
    ]);
}

$typesChambreAutorises = ['Simple', 'Double', 'Triple', 'Familliale', 'Suite'];

// Détection dynamique des colonnes optionnelles sur `offres` et `hotels`
$offreColumns = [];
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM offres");
    foreach ($colStmt->fetchAll() as $col) {
        $offreColumns[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $offreColumns = ['hotel_id' => true, 'type_chambre' => true, 'prix' => true, 'statut' => true];
}

$hotelColumns = [];
try {
    $hColStmt = $pdo->query("SHOW COLUMNS FROM hotels");
    foreach ($hColStmt->fetchAll() as $col) {
        $hotelColumns[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $hotelColumns = [];
}

// Traitement de la publication d'une offre depuis le pop-up
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'publier_offre') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $flashMessage = "Jeton de sécurité invalide. Veuillez réessayer.";
        $flashType = 'danger';
    } else {
        $hotelId     = isset($_POST['hotel_id']) ? (int) $_POST['hotel_id'] : 0;
        $typeChambre = trim((string) ($_POST['type_chambre'] ?? ''));
        $prixRaw     = str_replace(',', '.', trim((string) ($_POST['prix'] ?? '0')));
        $prix        = (float) $prixRaw;
        $statut      = ($_POST['statut'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $urlOffreRaw = trim((string) ($_POST['url_offre'] ?? ''));
        $dateOffrePost = lavacheDateOffreValide((string) ($_POST['date_offre'] ?? ''));

        $urlOffreValide = null;
        $urlOffreInvalide = false;
        if ($urlOffreRaw !== '') {
            $scheme = strtolower((string) parse_url($urlOffreRaw, PHP_URL_SCHEME));
            if (filter_var($urlOffreRaw, FILTER_VALIDATE_URL) && in_array($scheme, ['http', 'https'], true)) {
                $urlOffreValide = $urlOffreRaw;
            } else {
                $urlOffreInvalide = true;
            }
        }

        $stmtHotel = $pdo->prepare("SELECT id, nom FROM hotels WHERE id = :id LIMIT 1");
        $stmtHotel->execute([':id' => $hotelId]);
        $hotelCible = $stmtHotel->fetch();

        if (!$hotelCible) {
            $flashMessage = "Hôtel introuvable.";
            $flashType = 'danger';
        } elseif (!in_array($typeChambre, $typesChambreAutorises, true) || $prix < LAVACHE_PRIX_MIN) {
            $flashMessage = "Veuillez sélectionner un type de chambre valide et saisir un tarif d'au moins 120 €.";
            $flashType = 'warning';
        } elseif ($urlOffreInvalide) {
            $flashMessage = "Le lien vers l'offre doit être une URL valide commençant par http:// ou https://.";
            $flashType = 'warning';
        } else {
            $res = lavachePublierOffre(
                $pdo, $hotelId, $typeChambre, $prix, $urlOffreValide, $statut,
                !empty($isAdmin), (int) ($_SESSION['user_id'] ?? 0),
                $dateOffrePost
            );
            if ($res['ok']) {
                $flashMessage = "Offre <strong>" . htmlspecialchars($typeChambre, ENT_QUOTES, 'UTF-8') . "</strong> ("
                    . number_format($prix, 2, ',', ' ') . " €) publiée pour <strong>"
                    . htmlspecialchars((string) $hotelCible['nom'], ENT_QUOTES, 'UTF-8') . "</strong>."
                    . " Code de suivi : <strong>" . htmlspecialchars((string) $res['code'], ENT_QUOTES, 'UTF-8') . "</strong>";
            } else {
                $flashMessage = htmlspecialchars($res['message'], ENT_QUOTES, 'UTF-8');
                $flashType = 'danger';
            }
        }
    }
}

$shareBase = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
           . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
           . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');

// Récupération de la liste des hôtels
$etoilesSelect = !empty($hotelColumns['etoiles']) ? "etoiles" : "0 AS etoiles";
$hotels = $pdo->query("
    SELECT id, nom, adresse, code_postal, ville, telephone, email, {$etoilesSelect}
    FROM hotels
    ORDER BY nom ASC
")->fetchAll();

// Chargement des offres existantes par hôtel (pour badge + aperçu dans la modale)
$offresParHotel = [];
try {
    $urlSelect = !empty($offreColumns['url_offre']) ? "url_offre" : "NULL AS url_offre";
    $orderBy   = !empty($offreColumns['created_at']) ? "created_at DESC, id DESC" : "id DESC";
    $offresStmt = $pdo->query("
        SELECT id, hotel_id, type_chambre, prix, statut, {$urlSelect}
        FROM offres
        ORDER BY {$orderBy}
    ");
    foreach ($offresStmt->fetchAll() as $off) {
        $hId = (int) $off['hotel_id'];
        $offresParHotel[$hId][] = [
            'id'           => (int) $off['id'],
            'type_chambre' => (string) $off['type_chambre'],
            'prix'         => (float) $off['prix'],
            'statut'       => (string) $off['statut'],
            'url_offre'    => $off['url_offre'] !== null ? (string) $off['url_offre'] : '',
        ];
    }
} catch (Throwable $e) {
    $offresParHotel = [];
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Liste des Hôtels – LaVache</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --row-max: 900px;
      --nav-height: 66px;
    }

    body {
      background-color: #f0f2f5;
      color: #111827;
      margin: 0;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    }

    body > nav.navbar:not(.lavache-navbar) {
      display: none !important;
    }

    .navbar.lavache-navbar {
      min-height: 66px;
      padding: max(0.55rem, env(safe-area-inset-top)) 1rem 0.55rem 1rem;
      background-color: #ffffff;
      border-bottom: 2px solid #cbd5e1;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
      z-index: 1030;
    }

    .lavache-navbar .container-fluid {
      position: relative;
      display: flex;
      flex-wrap: nowrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.65rem;
      min-width: 0;
    }

    .lavache-navbar .navbar-brand {
      display: inline-flex;
      align-items: center;
      gap: 0.65rem;
      margin: 0;
      padding: 0;
      font-size: 1.38rem;
      font-weight: 400;
      color: #111827;
      letter-spacing: -0.01em;
      text-decoration: none;
      flex-shrink: 0;
      position: relative;
      z-index: 15;
    }

    .lavache-navbar .navbar-brand:hover {
      color: #0d6efd;
    }

    .lavache-navbar .navbar-brand img {
      width: 44px;
      height: 44px;
      object-fit: contain;
      border-radius: 0.65rem;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      padding: 3px;
      flex-shrink: 0;
    }

    .nav-live-info {
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: flex-start;
      line-height: 1.2;
      padding-left: 0.8rem;
      border-left: 1px solid #e5e7eb;
      margin-right: auto;
      min-width: 0;
      position: relative;
      z-index: 1;
    }

    .nav-live-sub {
      font-size: 1.04rem;
      font-weight: 400;
      color: #dc3545;
      font-variant: small-caps;
      letter-spacing: 0.03em;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .nav-live-date {
      font-size: 0.85rem;
      font-weight: 400;
      color: #6b7280;
      font-variant-numeric: tabular-nums;
      margin-top: 0.12rem;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .lavache-nav-right {
      display: inline-flex;
      flex-wrap: nowrap;
      align-items: center;
      gap: 0.4rem;
      flex-shrink: 0;
      z-index: 10;
    }

    .case-search {
      display: inline-flex;
      flex-wrap: nowrap;
      align-items: center;
      gap: 0.3rem;
      min-height: 34px;
      padding: 0.15rem 0.35rem;
      border-radius: 0.55rem;
      border: 1px solid #dee2e6;
      background: #f8fafc;
      flex-shrink: 0;
      position: relative;
      z-index: 10;
      transition: width 0.25s ease, box-shadow 0.25s ease, background-color 0.25s ease;
    }

    /* Après 2s : chevauche partiellement ce qui dépasse à gauche sans couvrir le logo */
    .case-search.is-partial-overlay {
      position: absolute;
      top: 50%;
      right: 54px;
      transform: translateY(-50%);
      width: 205px;
      max-width: calc(100% - 114px);
      background: rgba(255, 255, 255, 0.96);
      border-color: #cbd5e1;
      box-shadow: -4px 2px 12px rgba(15, 23, 42, 0.08);
      z-index: 12;
    }

    .search-loupe {
      color: #6c757d;
      font-size: 0.88rem;
      line-height: 1;
      flex-shrink: 0;
    }

    .filter-search {
      border: 1px solid #dee2e6;
      border-radius: 0.4rem;
      background: #ffffff;
      font-size: 0.8rem;
      min-height: 26px;
      padding: 0 0.45rem;
      width: 150px;
      min-width: 0;
      flex: 1 1 auto;
    }

    .case-search.is-partial-overlay .filter-search {
      width: 100%;
    }

    .filter-search:focus {
      outline: none;
      border-color: #0d6efd;
    }

    .search-play {
      width: 26px;
      height: 26px;
      border: none;
      border-radius: 0.4rem;
      background: #198754;
      color: #ffffff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      font-size: 0.85rem;
      flex-shrink: 0;
    }

    .toolbar-menu-wrap {
      position: relative;
      flex-shrink: 0;
      z-index: 25;
    }

    .toolbar-toggler {
      width: 34px;
      height: 34px;
      padding: 0;
      border: 1px solid #e2e8f0;
      border-radius: 0.65rem;
      background: #f8fafc;
      color: #2c2c2c;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.15rem;
      line-height: 1;
      cursor: pointer;
      flex-shrink: 0;
    }

    .toolbar-toggler:hover,
    .toolbar-toggler:focus,
    .toolbar-toggler[aria-expanded="true"] {
      background: #eff6ff;
      color: #1d4ed8;
      border-color: #bfdbfe;
    }

    .toolbar-menu-panel {
      display: none;
      position: absolute;
      top: calc(100% + 0.35rem);
      right: 0;
      width: max-content;
      min-width: 145px;
      max-width: 230px;
      background: rgba(255, 255, 255, 0.94);
      backdrop-filter: blur(6px);
      -webkit-backdrop-filter: blur(6px);
      color: #2c2c2c;
      border: 1px solid rgba(44, 44, 44, 0.2);
      border-radius: 0.75rem;
      box-shadow: 0 6px 18px rgba(0, 0, 0, 0.1);
      padding: 0.3rem 0.25rem;
      z-index: 1040;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }

    .toolbar-menu-panel.is-open {
      display: flex;
      flex-direction: column;
      align-items: flex-start;
    }

    .toolbar-menu-item,
    .toolbar-menu-link {
      width: 100%;
      border: none;
      background: transparent;
      color: #2c2c2c;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      justify-content: space-between;
      padding: 0.34rem 0.55rem;
      font-size: 0.88rem;
      font-weight: 400;
      line-height: 1.25;
      text-align: left;
      cursor: pointer;
      white-space: nowrap;
    }

    .toolbar-menu-item:hover,
    .toolbar-menu-item:focus,
    .toolbar-menu-link:hover,
    .toolbar-menu-link:focus {
      background: #eff6ff;
      border-radius: 0.5rem;
      color: #111827;
    }

    .toolbar-submenu {
      display: none;
      width: 100%;
      padding: 0.1rem 0 0.2rem 0.55rem;
    }

    .toolbar-submenu.is-open {
      display: flex;
      flex-direction: column;
      align-items: flex-start;
    }

    .toolbar-submenu-link {
      display: inline-flex;
      align-items: center;
      padding: 0.26rem 0.45rem;
      color: #374151;
      text-decoration: none;
      font-size: 0.83rem;
      font-weight: 400;
      line-height: 1.2;
      white-space: nowrap;
    }

    .toolbar-submenu-link:hover,
    .toolbar-submenu-link:focus {
      background: #eff6ff;
      border-radius: 0.4rem;
      color: #111827;
    }

    .toolbar-menu-divider {
      width: 100%;
      height: 1px;
      background: rgba(44, 44, 44, 0.14);
      margin: 0.2rem 0;
    }

    .toolbar-menu-account {
      display: flex;
      align-items: center;
      gap: 0.4rem;
      padding: 0.28rem 0.55rem;
      font-size: 0.82rem;
      color: #2c2c2c;
      white-space: nowrap;
    }

    .page-wrap {
      max-width: var(--row-max);
      margin: 1rem auto;
      padding: 0 0.85rem 2.5rem;
    }

    .hotel-row-card {
      background-color: #ffffff;
      border: 1px solid #e5e7eb;
      border-radius: 0.65rem;
      padding: 0.65rem 0.85rem;
      margin-bottom: 0.6rem;
      box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.6rem;
    }

    /* Comme plus-hotels-rooms.php : nom et adresse sur une ligne chacun, raccourcis avec …, icônes toujours sur la même ligne */
    .hotel-row-card { flex-wrap: nowrap; gap: 0.4rem; }
    .hotel-info { flex: 1 1 auto; min-width: 0; overflow: hidden; }
    .hotel-actions { display: inline-flex; align-items: center; gap: 0.2rem; flex: 0 0 auto; margin-left: auto; }
    .hotel-actions .btn-invite { margin-right: 0; }
    .row-icon-btn {
      width: 30px; height: 30px; border-radius: 0.45rem; border: 1px solid #dee2e6;
      background: #f8fafc; color: #111827; display: inline-flex; align-items: center;
      justify-content: center; font-size: 0.85rem; text-decoration: none; cursor: pointer;
      padding: 0; flex-shrink: 0; transition: background-color 0.15s ease, color 0.15s ease;
    }
    .row-icon-btn:hover, .row-icon-btn:focus { background: #e9ecef; color: #000; }
    .row-icon-btn.is-off { opacity: 0.35; pointer-events: none; }
    .btn-invite.btn-invite-valentin { color: #be185d; }
    .btn-invite.btn-invite-valentin:hover, .btn-invite.btn-invite-valentin:focus { background: #fdf2f8; border-color: #f472b6; color: #9d174d; }

    .hotel-row-card.is-hidden {
      display: none !important;
    }

    .lavache-ad-row {
      background-color: #ffffff;
      border: 1px solid #e5e7eb;
      border-radius: 0.65rem;
      padding: 0.45rem 0.65rem;
      margin-bottom: 0.6rem;
      box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);
      overflow: hidden;
    }

    .lavache-ad-row img {
      display: block;
      width: 100%;
      max-height: 135px;
      object-fit: cover;
      border-radius: 0.45rem;
    }

    .hotel-info {
      min-width: 0;
      flex: 1 1 auto;
      overflow: hidden;
    }

    .hotel-line-1 {
      font-size: 0.98rem;
      font-weight: 600;
      color: #111827;
      line-height: 1.25;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .hotel-name {
      text-transform: lowercase;
      font-variant: small-caps;
      font-variant-caps: small-caps;
      letter-spacing: 0.03em;
    }

    .hotel-stars {
      color: #f59f00;
      font-size: 0.85rem;
      margin-left: 0.3rem;
    }

    .hotel-line-2 {
      font-size: 0.82rem;
      color: #4b5563;
      line-height: 1.25;
      margin-top: 0.15rem;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .btn-publier-offre {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: auto;
      min-width: max-content;
      height: auto;
      background-color: #198754;
      border-color: #198754;
      color: #ffffff;
      font-size: 0.78rem;
      font-weight: 400;
      line-height: 1;
      padding: 0.35rem 0.6rem;
      white-space: nowrap !important;
      word-break: keep-all;
      text-transform: lowercase;
      font-variant: small-caps;
      font-variant-caps: small-caps;
      letter-spacing: 0.02em;
      flex: 0 0 auto !important;
    }

    /* Bouton « offre » : pastille ronde vide, contour vert fin, icône verte */
    .btn-publier-offre, .btn.btn-publier-offre {
      width: 27px; height: 27px; min-width: 27px !important;
      border-radius: 50% !important; padding: 0 !important;
      background: #ffffff !important; border: 1px solid #198754 !important; color: #198754 !important;
      font-size: 0.78rem; letter-spacing: 0;
    }
    /* Icônes de la ligne : un peu plus petites pour tenir sur une ligne */
    .hotel-actions { gap: 0.15rem; }
    .row-icon-btn, .btn-invite { width: 27px !important; height: 27px !important; font-size: 0.8rem !important; border-radius: 0.45rem; }
    .btn-publier-offre:hover,
    .btn-publier-offre:focus {
      background: #e8f5ee !important;
      border-color: #146c43 !important;
      color: #146c43 !important;
    }

    .modal-hotel-address {
      font-size: 0.84rem;
      color: #4b5563;
      margin-top: 0.2rem;
    }

    /* Modale réduite aux 2/3 (~330px vs 500px standard) et centrée */
    #modalPublierOffre .modal-dialog {
      max-width: 380px;
      width: calc(100% - 1.5rem);
      margin: 0.75rem auto;
    }
    #modalPublierOffre .modal-content {
      border-radius: 0.85rem;
      box-shadow: 0 10px 28px rgba(0, 0, 0, 0.22);
    }
    #modalPublierOffre .modal-header {
      position: relative;
      justify-content: center;
      text-align: center;
      padding: 0.65rem 2.2rem 0.45rem;
    }
    #modalPublierOffre .modal-header .btn-close {
      position: absolute;
      top: 0.7rem;
      right: 0.7rem;
      margin: 0;
    }
    #modalPublierOffre .modal-title {
      font-size: 0.98rem;
      line-height: 1.2;
    }
    #modalPublierOffre .modal-hotel-address {
      font-size: 0.76rem;
      color: #4b5563;
      margin-top: 0.15rem;
      line-height: 1.25;
    }
    #modalPublierOffre .modal-body {
      padding: 0.55rem 0.85rem 0.7rem;
      font-size: 0.85rem;
    }
    #modalPublierOffre .form-label {
      font-size: 0.78rem;
      margin-bottom: 0.25rem;
    }
    /* Champs : texte gris foncé, Verdana 12 px, contour comme l'ancien code promo */
    #modalPublierOffre .form-select,
    #modalPublierOffre .form-control {
      font-family: Verdana, Geneva, sans-serif;
      font-size: 12px;
      font-weight: 400;
      color: #495057;
      background-color: #f8f9fa;
      border: 1px dashed #ced4da;
      border-radius: 0.45rem;
      box-shadow: none;
      padding: 0.32rem 0.5rem;
    }
    #modalPublierOffre .form-select:focus,
    #modalPublierOffre .form-control:focus {
      border-color: #6c757d;
      box-shadow: none;
    }
    #modalPublierOffre .form-control::placeholder {
      font-family: Verdana, Geneva, sans-serif;
      font-size: 12px;
      font-weight: 400;
      color: #495057;
      opacity: 1;
    }
    #modalPublierOffre .form-select option {
      font-family: Verdana, Geneva, sans-serif;
      font-size: 12px;
      font-weight: 400;
      color: #212529;
    }
    #modalPublierOffre .modal-footer {
      padding: 0.45rem 0.85rem 0.65rem;
      gap: 0.4rem;
    }
    #modalPublierOffre .modal-footer .btn {
      font-size: 0.8rem;
      padding: 0.32rem 0.65rem;
    }

    /* Aperçu des offres existantes dans la modale */
    .existing-offers-box {
      margin-top: 0.65rem;
      padding-top: 0.55rem;
      border-top: 1px dashed #cbd5e1;
    }
    .existing-offers-title {
      font-size: 0.74rem;
      font-weight: 600;
      color: #374151;
      margin-bottom: 0.3rem;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .existing-offers-list {
      max-height: 110px;
      overflow-y: auto;
      display: flex;
      flex-direction: column;
      gap: 0.25rem;
    }
    .existing-offer-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.4rem;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 0.4rem;
      padding: 0.22rem 0.45rem;
      font-size: 0.74rem;
    }
    .existing-offer-status {
      font-size: 0.66rem;
      padding: 0.08rem 0.35rem;
      border-radius: 999px;
    }
    .existing-offer-status.active {
      background: #d1fae5;
      color: #065f46;
    }
    .existing-offer-status.inactive {
      background: #fee2e2;
      color: #991b1b;
    }

    .btn-invite {
      flex: 0 0 auto;
      width: 30px; height: 30px;
      display: inline-flex; align-items: center; justify-content: center;
      border: 1px solid #d1d5db; border-radius: 0.45rem;
      background: #ffffff; color: #b45309; padding: 0; line-height: 1;
      margin-right: 0.35rem;
    }
    .btn-invite:hover, .btn-invite:focus { background: #fff7ed; border-color: #f59f00; color: #92400e; }
    #modalInviter .lien-box { font-size: 0.82rem; }
    #modalInviter .modal-hotel-nom { color: #dc3545; font-weight: 700; text-transform: lowercase; font-variant: small-caps; }

    @media (max-width: 576px) {
      .navbar.lavache-navbar {
        min-height: 58px;
        padding: 0.45rem 0.65rem;
      }
      .lavache-navbar .container-fluid {
        gap: 0.4rem;
      }
      .lavache-navbar .navbar-brand img {
        width: 36px;
        height: 36px;
      }
      .nav-live-info {
        padding-left: 0.45rem;
      }
      .nav-live-sub {
        font-size: 0.88rem;
      }
      .nav-live-date {
        font-size: 0.72rem;
      }
      .filter-search {
        width: 82px;
        font-size: 0.74rem;
      }
      .case-search.is-partial-overlay {
        right: 44px;
        width: 156px;
        max-width: calc(100% - 94px);
      }
      .toolbar-toggler {
        width: 30px;
        height: 30px;
      }
      .lavache-ad-row img {
        max-height: 95px;
      }
    }
  </style>
  <?php include __DIR__ . '/pwa-head.php'; ?>
</head>
<body>
  <nav class="navbar lavache-navbar sticky-top" id="lavacheMainNavbar">
    <div class="container-fluid">
      <a class="navbar-brand" href="index.php" title="Accueil">
        <img src="vache.png" alt="LaVache">
      </a>

      <div class="nav-live-info" id="navLiveInfo">
        <span class="nav-live-sub">Liste des Hôtels</span>
        <span class="nav-live-date" id="navDateLine">Vendredi 4 décembre | 00:34:00</span>
      </div>

      <div class="lavache-nav-right">
        <div class="case-search" id="lavacheCaseSearch">
          <span class="search-loupe"><i class="bi bi-search"></i></span>
          <input type="search" id="searchInput" class="filter-search"
                 placeholder="Hôtel, ville, CP…" autocomplete="off">
          <button type="button" class="search-play" id="searchPlay" title="Rechercher">
            <i class="bi bi-play-fill"></i>
          </button>
        </div>

        <div class="toolbar-menu-wrap" id="toolbarMenuWrap">
          <button type="button" class="toolbar-toggler" id="toolbarMenuToggle"
                  aria-label="Ouvrir le menu" aria-expanded="false" aria-controls="toolbarMenuPanel">
            <i class="bi bi-list"></i>
          </button>

          <div class="toolbar-menu-panel" id="toolbarMenuPanel" role="menu">
            <a href="utilisateur.php" class="toolbar-menu-link" role="menuitem">Offres du jour</a>
            <a href="hotelier.php" class="toolbar-menu-link" role="menuitem">Espace Hôtelier</a>
            <a href="mes-reservations.php" class="toolbar-menu-link" role="menuitem">Réservations</a>

            <button type="button" class="toolbar-menu-item" id="adminSubmenuToggle"
                    aria-expanded="false" aria-controls="adminSubmenu">
              <span>Admin</span>
              <i class="bi bi-chevron-down ms-1" style="font-size: 0.72rem;"></i>
            </button>
            <div class="toolbar-submenu" id="adminSubmenu">
              <a href="admin.php" class="toolbar-submenu-link" role="menuitem">Tableau de bord</a>
              <a href="hotels.php" class="toolbar-submenu-link" role="menuitem">Hôtels</a>
              <a href="ajouter-hotel.php" class="toolbar-submenu-link" role="menuitem">Ajouter un hôtel</a>
              <a href="admin-publier-offre.php" class="toolbar-submenu-link" role="menuitem">Publier une offre</a>
              <a href="admin_commissions.php" class="toolbar-submenu-link" role="menuitem">Commissions</a>
              <a href="admin-valider-vente.php" class="toolbar-submenu-link" role="menuitem">Valider une vente</a>
            </div>

            <div class="toolbar-menu-divider"></div>

            <?php if ($isLoggedIn): ?>
              <div class="toolbar-menu-account">
                <i class="bi bi-person-circle"></i>
                <span><?= htmlspecialchars($userLabel, ENT_QUOTES, 'UTF-8') ?></span>
              </div>
              <a href="logout.php" class="toolbar-menu-link" role="menuitem">Déconnexion</a>
            <?php else: ?>
              <a href="login.php" class="toolbar-menu-link" role="menuitem">Connexion</a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </nav>

  <div class="page-wrap" id="lavacheMainContent">
    <?php if ($flashMessage !== null): ?>
      <div class="alert alert-<?= htmlspecialchars($flashType, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show py-2 small" role="alert">
        <?= $flashMessage ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
      </div>
    <?php endif; ?>

    <?php if (empty($hotels)): ?>
      <div class="alert alert-info">Aucun hôtel disponible pour le moment.</div>
    <?php else: ?>
      <?php foreach ($hotels as $h): ?>
        <?php
          $hid     = (int) $h['id'];
          $nom     = (string) $h['nom'];
          $etoiles = max(0, min(5, (int) ($h['etoiles'] ?? 0)));
          $addr    = trim(
              ($h['adresse'] ?? '') .
              ((!empty($h['code_postal']) || !empty($h['ville'])) ? ', ' : '') .
              ($h['code_postal'] ?? '') . ' ' . ($h['ville'] ?? '')
          );
          $searchBlob = mb_strtolower(trim($nom . ' ' . ($h['adresse'] ?? '') . ' ' . ($h['code_postal'] ?? '') . ' ' . ($h['ville'] ?? '')), 'UTF-8');
        ?>
        <div class="hotel-row-card dash-row" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>"
             data-ville="<?= htmlspecialchars(mb_strtolower(trim((string) ($h['ville'] ?? '')), 'UTF-8'), ENT_QUOTES, 'UTF-8') ?>">
          <div class="hotel-info">
            <div class="hotel-line-1">
              <span class="hotel-name"><?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?></span><?php if ($etoiles > 0): ?><span class="hotel-stars"><?= str_repeat('★', $etoiles) ?></span><?php endif; ?>
            </div>
            <div class="hotel-line-2"><?= htmlspecialchars($addr, ENT_QUOTES, 'UTF-8') ?></div>
          </div>

          <?php
            $tel      = trim((string) ($h['telephone'] ?? ''));
            $email    = trim((string) ($h['email'] ?? ''));
            $telLink  = $tel !== '' ? 'tel:' . preg_replace('/[^0-9+]/', '', $tel) : '';
            $mailLink = $email !== '' ? 'mailto:' . $email : '';
          ?>
          <div class="hotel-actions">
            <?php if (!empty($isAdmin)): ?>
              <button type="button" class="btn-invite btn-open-inviter" title="Lien d'invitation Saint-Sylvestre"
                      aria-label="Inviter cet hôtel (Saint-Sylvestre)" data-occ="31-12"
                      data-hotel-id="<?= $hid ?>"
                      data-hotel-nom="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-send"></i></button>
              <button type="button" class="btn-invite btn-invite-valentin btn-open-inviter" title="Lien d'invitation Saint-Valentin"
                      aria-label="Inviter cet hôtel (Saint-Valentin)" data-occ="14-02"
                      data-hotel-id="<?= $hid ?>"
                      data-hotel-nom="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-heart"></i></button>
            <?php endif; ?>

            <button type="button" class="row-icon-btn js-share-row" title="Partager (image)"
                    data-hotel-nom="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
                    data-hotel-etoiles="<?= $etoiles ?>"
                    data-hotel-adresse="<?= htmlspecialchars($addr, ENT_QUOTES, 'UTF-8') ?>"
                    data-hotel-id="<?= $hid ?>"
                    data-hotel-sharelink="<?= htmlspecialchars($shareBase . '/h-' . $hid, ENT_QUOTES, 'UTF-8') ?>"
                    data-hotel-tel="<?= htmlspecialchars($telLink, ENT_QUOTES, 'UTF-8') ?>"
                    data-hotel-mail="<?= htmlspecialchars($mailLink, ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-share"></i></button>
            <a href="<?= $telLink !== '' ? htmlspecialchars($telLink, ENT_QUOTES, 'UTF-8') : '#' ?>"
               class="row-icon-btn <?= $telLink === '' ? 'is-off' : '' ?>" title="Appeler"><i class="bi bi-telephone"></i></a>
            <a href="<?= $mailLink !== '' ? htmlspecialchars($mailLink, ENT_QUOTES, 'UTF-8') : '#' ?>"
               class="row-icon-btn <?= $mailLink === '' ? 'is-off' : '' ?>" title="Envoyer un e-mail"><i class="bi bi-envelope"></i></a>
            <a href="ask.php?h=<?= $hid ?>" class="row-icon-btn" title="Demander une chambre pour une date"><i class="bi bi-calendar-check"></i></a>

          <button
            type="button"
            class="btn btn-publier-offre btn-open-offre-modal"
            data-hotel-id="<?= $hid ?>"
            data-hotel-nom="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
            data-hotel-etoiles="<?= $etoiles ?>"
            data-hotel-adresse="<?= htmlspecialchars($addr, ENT_QUOTES, 'UTF-8') ?>"
            data-hotel-offres="<?= htmlspecialchars(json_encode($offresParHotel[$hid] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>"
            title="Publier une offre" aria-label="Publier une offre"><i class="bi bi-tag"></i></button>
          </div>
        </div>
      <?php endforeach; ?>
      <div id="noSearchResults" class="bg-white rounded-3 p-4 text-center text-muted shadow-sm d-none">
        Aucun hôtel ne correspond à votre recherche.
      </div>
    <?php endif; ?>
  </div>

  <!-- Modale de publication d'offre (réduite aux 2/3 et centrée) -->
  <div class="modal fade" id="modalPublierOffre" tabindex="-1" aria-labelledby="modalPublierOffreLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" action="hotels.php" class="modal-content">
        <div class="modal-header align-items-start">
          <div>
            <h5 class="modal-title mb-0" id="modalPublierOffreLabel">
              <span id="offreHotelNom" class="text-danger" style="text-transform: lowercase; font-variant: small-caps;"></span>
              <span id="offreHotelEtoiles" class="ms-1" style="color: #f59f00; font-size: 0.88rem;"></span>
            </h5>
            <div id="offreHotelAdresse" class="modal-hotel-address"></div>
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="publier_offre">
          <input type="hidden" name="hotel_id" id="offreHotelId" value="">

          <div class="mb-2">
            <select name="type_chambre" id="type_chambre" class="form-select" aria-label="Type de chambre" required>
              <option value="">Choisir un type de chambre...</option>
              <?php foreach ($typesChambreAutorises as $typeOpt): ?>
                <option value="<?= htmlspecialchars($typeOpt, ENT_QUOTES, 'UTF-8') ?>">
                  <?= htmlspecialchars($typeOpt, ENT_QUOTES, 'UTF-8') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="row g-2">
            <div class="col-6">
              <input type="number" step="0.01" min="120" name="prix" id="prix" class="form-control" aria-label="Tarif en euros (minimum 120 €)" placeholder="Tarif (€) * min. 120" required>
            </div>
            <div class="col-6">
              <select name="statut" id="statut" class="form-select" aria-label="Statut">
                <option value="active" selected>Statut : Active</option>
                <option value="inactive">Statut : Inactive</option>
              </select>
            </div>
          </div>
          <div class="mb-2">
            <select name="date_offre" id="date_offre" class="form-select" aria-label="Date de l'offre">
              <option value="">Offre du jour (aujourd'hui)</option>
              <?php foreach (lavacheDatesSpeciales() as $dsp): ?>
                <option value="<?= htmlspecialchars($dsp['date'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($dsp['label'], ENT_QUOTES, 'UTF-8') ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mt-2">
            <input
              type="url"
              name="url_offre"
              id="url_offre"
              class="form-control"
              aria-label="Lien vers l'offre"
              placeholder="Coller ici le lien vers la page de votre offre"
            >
          </div>

          <!-- Aperçu des offres existantes -->
          <div class="existing-offers-box" id="existingOffersBox">
            <div class="existing-offers-title">
              <span>Offres déjà enregistrées</span>
              <span class="text-muted fw-normal" id="existingOffersCount">0</span>
            </div>
            <div class="existing-offers-list" id="existingOffersList"></div>
          </div>
        </div>
        <div class="modal-footer justify-content-center">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
          <button type="submit" class="btn btn-success">Publier une offre</button>
        </div>
      </form>
    </div>
  </div>

  <?php if (!empty($isAdmin)): ?>
  <!-- Modale d'invitation Saint-Sylvestre : lien personnel + message prêt à envoyer -->
  <div class="modal fade" id="modalInviter" tabindex="-1" aria-labelledby="modalInviterLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header align-items-start">
          <div>
            <h5 class="modal-title mb-0" id="modalInviterLabel">Lien Saint-Sylvestre pour l'hôtel</h5>
            <div class="modal-hotel-nom" id="invHotelNom"></div>
            <div class="modal-hotel-address" id="invHotelVille"></div>
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <div id="invErreur" class="alert alert-danger py-2 small d-none"></div>
          <div id="invChargement" class="text-muted small">Création du lien…</div>
          <div id="invContenu" class="d-none">
            <label class="form-label small mb-1">Lien personnel (valable 21 jours)</label>
            <div class="input-group input-group-sm mb-3">
              <input type="text" class="form-control lien-box" id="invLien" readonly>
              <button class="btn btn-success" type="button" id="invCopierLien"><i class="bi bi-clipboard"></i> Copier</button>
            </div>
            <a class="btn btn-sm btn-outline-secondary" id="invOuvrir" href="#" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> Ouvrir la page</a>
            <div class="form-text mt-2">Ne partagez ce lien qu'avec l'hôtel concerné. Chaque clic crée un nouveau lien.</div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Modale d'invitation Saint-Valentin : lien personnel + message prêt à envoyer -->
  <div class="modal fade" id="modalInviterV" tabindex="-1" aria-labelledby="modalInviterLabelV" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header align-items-start">
          <div>
            <h5 class="modal-title mb-0" id="modalInviterLabelV">Lien Saint-Valentin pour l'hôtel</h5>
            <div class="modal-hotel-nom" id="invHotelNomV"></div>
            <div class="modal-hotel-address" id="invHotelVilleV"></div>
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body">
          <div id="invErreurV" class="alert alert-danger py-2 small d-none"></div>
          <div id="invChargementV" class="text-muted small">Création du lien…</div>
          <div id="invContenuV" class="d-none">
            <label class="form-label small mb-1">Lien personnel (valable jusqu'au 14 février <?= (int) substr(lavacheDatesSpeciales()['14-02']['date'], 0, 4) ?>)</label>
            <div class="input-group input-group-sm mb-3">
              <input type="text" class="form-control lien-box" id="invLienV" readonly>
              <button class="btn btn-success" type="button" id="invCopierLienV"><i class="bi bi-clipboard"></i> Copier</button>
            </div>
            <a class="btn btn-sm btn-outline-secondary" id="invOuvrirV" href="#" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> Ouvrir la page</a>
            <div class="form-text mt-2">Ne partagez ce lien qu'avec l'hôtel concerné. Chaque clic crée un nouveau lien.</div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="lavache-recherche.js"></script>
  <script src="lavache-partage.js"></script>
  <script>
    function syncLavacheNavHeight() {
      const nav = document.getElementById('lavacheMainNavbar');
      if (nav) {
        document.documentElement.style.setProperty('--nav-height', nav.offsetHeight + 'px');
      }
    }

    function updateLavacheClock() {
      const now = new Date();
      const dateStr = now.toLocaleDateString('fr-FR', {
        weekday: 'long',
        day: 'numeric',
        month: 'long'
      });
      const timeStr = now.toLocaleTimeString('fr-FR', { hour12: false });
      const el = document.getElementById('navDateLine');
      if (el) {
        el.textContent = dateStr.charAt(0).toUpperCase() + dateStr.slice(1) + ' | ' + timeStr;
      }
    }

    // 2 secondes après l'ouverture : chevauchement partiel uniquement sur ce qui dépasse à gauche
    function enablePartialSearchOverlay() {
      const searchBox = document.getElementById('lavacheCaseSearch');
      if (searchBox) {
        searchBox.classList.add('is-partial-overlay');
        syncLavacheNavHeight();
      }
    }

    syncLavacheNavHeight();
    updateLavacheClock();
    setInterval(updateLavacheClock, 1000);
    window.addEventListener('resize', syncLavacheNavHeight);
    window.addEventListener('load', function () {
      setTimeout(enablePartialSearchOverlay, 2000);
    });

    // Menu sandwich flottant + sous-menu Admin
    const menuToggle = document.getElementById('toolbarMenuToggle');
    const menuPanel = document.getElementById('toolbarMenuPanel');
    const adminToggle = document.getElementById('adminSubmenuToggle');
    const adminSubmenu = document.getElementById('adminSubmenu');

    menuToggle?.addEventListener('click', function (e) {
      e.stopPropagation();
      const isOpen = menuPanel?.classList.toggle('is-open');
      menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    adminToggle?.addEventListener('click', function (e) {
      e.stopPropagation();
      const isOpen = adminSubmenu?.classList.toggle('is-open');
      adminToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    document.addEventListener('click', function (e) {
      if (!document.getElementById('toolbarMenuWrap')?.contains(e.target)) {
        menuPanel?.classList.remove('is-open');
        menuToggle?.setAttribute('aria-expanded', 'false');
      }
    });

    const modalEl = document.getElementById('modalPublierOffre');
    const bsModal = modalEl ? new bootstrap.Modal(modalEl) : null;

    function renderExistingOffers(offres) {
      const countEl = document.getElementById('existingOffersCount');
      const listEl = document.getElementById('existingOffersList');
      if (!countEl || !listEl) return;

      listEl.innerHTML = '';
      countEl.textContent = offres.length;

      if (!offres.length) {
        const empty = document.createElement('div');
        empty.className = 'text-muted fst-italic';
        empty.style.fontSize = '0.73rem';
        empty.textContent = 'Aucune offre publiée pour cet hôtel.';
        listEl.appendChild(empty);
        return;
      }

      offres.forEach(function (off) {
        const row = document.createElement('div');
        row.className = 'existing-offer-item';

        const left = document.createElement('div');
        left.className = 'text-truncate';
        const prixFmt = Number(off.prix || 0).toLocaleString('fr-FR', {
          minimumFractionDigits: 2,
          maximumFractionDigits: 2
        });
        left.textContent = `${off.type_chambre} — ${prixFmt} €`;

        const right = document.createElement('div');
        right.className = 'd-inline-flex align-items-center gap-1 flex-shrink-0';

        if (off.url_offre) {
          const link = document.createElement('a');
          link.href = off.url_offre;
          link.target = '_blank';
          link.rel = 'noopener noreferrer';
          link.className = 'text-primary';
          link.title = 'Ouvrir le lien de l’offre';
          link.innerHTML = '<i class="bi bi-box-arrow-up-right"></i>';
          right.appendChild(link);
        }

        const badge = document.createElement('span');
        const isActive = off.statut === 'active';
        badge.className = 'existing-offer-status ' + (isActive ? 'active' : 'inactive');
        badge.textContent = isActive ? 'Active' : 'Inactive';
        right.appendChild(badge);

        row.appendChild(left);
        row.appendChild(right);
        listEl.appendChild(row);
      });
    }

    function openOfferModalFromBtn(btn) {
      const nbEtoiles = parseInt(btn.getAttribute('data-hotel-etoiles') || '0', 10);
      const adresse = btn.getAttribute('data-hotel-adresse') || '';
      let offres = [];
      try {
        offres = JSON.parse(btn.getAttribute('data-hotel-offres') || '[]');
      } catch (e) {
        offres = [];
      }

      document.getElementById('offreHotelId').value = btn.getAttribute('data-hotel-id') || '';
      document.getElementById('offreHotelNom').textContent = btn.getAttribute('data-hotel-nom') || '';
      document.getElementById('offreHotelEtoiles').textContent = nbEtoiles > 0 ? '★'.repeat(nbEtoiles) : '';
      document.getElementById('offreHotelAdresse').textContent = adresse !== '' ? adresse : 'Adresse non renseignée';
      document.getElementById('type_chambre').selectedIndex = 0;
      document.getElementById('prix').value = '';
      document.getElementById('statut').value = 'active';
      document.getElementById('date_offre').value = '';
      document.getElementById('url_offre').value = '';

      renderExistingOffers(offres);

      if (bsModal) bsModal.show();
      setTimeout(() => document.getElementById('type_chambre')?.focus(), 200);
    }

    document.querySelectorAll('.btn-open-offre-modal').forEach(function (btn) {
      btn.addEventListener('click', function () {
        openOfferModalFromBtn(btn);
      });
    });

    function createAdRow() {
      const adRow = document.createElement('div');
      adRow.className = 'lavache-ad-row';
      const img = document.createElement('img');
      img.src = 'pub.jpg';
      img.alt = 'Publicité';
      adRow.appendChild(img);
      return adRow;
    }

    // Alternance stricte : 5 hôtels visibles -> pub.jpg -> 5 hôtels visibles, uniquement s'il reste >= 1 résultat en dessous
    function refreshAdsLayout() {
      document.querySelectorAll('.lavache-ad-row').forEach(ad => ad.remove());

      const visibleRows = Array.from(document.querySelectorAll('#lavacheMainContent .dash-row')).filter(
        row => !row.classList.contains('is-hidden')
      );

      for (let i = 4; i < visibleRows.length - 1; i += 5) {
        visibleRows[i].insertAdjacentElement('afterend', createAdRow());
      }
    }

    function normalize(str) {
      return (str || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9\s]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
    }

    function applySearch() {
      const q = normalize(document.getElementById('searchInput')?.value || '');
      const terms = q ? q.split(' ').filter(Boolean) : [];
      const cards = Array.from(document.querySelectorAll('#lavacheMainContent .dash-row'));
      let visibleCount = 0;

      const textTest = window.lavacheCreerFiltre
        ? window.lavacheCreerFiltre(cards)(document.getElementById('searchInput')?.value || '')
        : null;

      cards.forEach(card => {
        const hay = normalize(card.dataset.search || '');
        const ok = terms.length === 0 || (textTest ? textTest(card) : terms.every(part => hay.includes(part)));
        card.classList.toggle('is-hidden', !ok);
        if (ok) visibleCount += 1;
      });

      const emptyEl = document.getElementById('noSearchResults');
      if (emptyEl) {
        emptyEl.classList.toggle('d-none', !(cards.length > 0 && visibleCount === 0));
      }

      refreshAdsLayout();
    }

    document.getElementById('searchPlay')?.addEventListener('click', applySearch);
    document.getElementById('searchInput')?.addEventListener('input', applySearch);
    document.getElementById('searchInput')?.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        applySearch();
      }
    });

    refreshAdsLayout();


    // Partage = image de la modale, comme sur index.php (lavache-partage.js)
    document.querySelectorAll('.js-share-row').forEach(function (b) {
      b.addEventListener('click', function (e) {
        e.preventDefault();
        const url = b.getAttribute('data-hotel-sharelink') || '';
        if (typeof window.lavachePartagerImage === 'function') {
          window.lavachePartagerImage({
            hotel: b.getAttribute('data-hotel-nom') || '',
            etoiles: parseInt(b.getAttribute('data-hotel-etoiles') || '0', 10),
            addr: b.getAttribute('data-hotel-adresse') || '',
            type: '', price: '', code: '',
            codeLibre: 'Code LaVache ' + (b.getAttribute('data-hotel-id') || ''),
            info: '',
            url: url,
            tel: (b.getAttribute('data-hotel-tel') || '') !== '',
            mail: (b.getAttribute('data-hotel-mail') || '') !== ''
          });
        } else if (navigator.share) {
          navigator.share({ title: b.getAttribute('data-hotel-nom') || '', url: url }).catch(function () {});
        }
      });
    });

    // ----- Invitation Saint-Sylvestre (admin) -----
    [['', '31-12'], ['V', '14-02']].forEach(function (cfg) {
      const sfx = cfg[0], occ = cfg[1];
      const modalEl = document.getElementById('modalInviter' + sfx);
      if (!modalEl) return;
      const csrf = <?= json_encode($_SESSION['csrf_token']) ?>;
      const $ = id => document.getElementById(id + sfx);
      let etat = null;

      function copier(texte, btn) {
        const fin = () => { const t = btn.innerHTML; btn.textContent = 'Copié ✓'; setTimeout(() => { btn.innerHTML = t; }, 1800); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(texte).then(fin); return; }
        const ta = document.createElement('textarea'); ta.value = texte; document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); } catch (e) {}
        ta.remove(); fin();
      }

      document.querySelectorAll('.btn-open-inviter[data-occ="' + occ + '"]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          $('invHotelNom').textContent = btn.getAttribute('data-hotel-nom') || '';
          $('invHotelVille').textContent = '';
          $('invErreur').classList.add('d-none');
          $('invContenu').classList.add('d-none');
          $('invChargement').classList.remove('d-none');
          etat = null;
          bootstrap.Modal.getOrCreateInstance(modalEl).show();

          const fd = new FormData();
          fd.append('action', 'creer_invitation');
          fd.append('csrf_token', csrf);
          fd.append('hotel_id', btn.getAttribute('data-hotel-id') || '');
          fd.append('d', occ);
          fetch('hotels.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json().catch(() => ({ ok: false, message: 'Réponse inattendue du serveur.' })))
            .then(function (d) {
              $('invChargement').classList.add('d-none');
              if (!d.ok) {
                $('invErreur').textContent = d.message || 'Erreur.';
                $('invErreur').classList.remove('d-none');
                return;
              }
              etat = d;
              $('invHotelVille').textContent = d.ville || '';
              $('invLien').value = d.lien;
              $('invOuvrir').href = d.lien;
              $('invContenu').classList.remove('d-none');
            })
            .catch(function () {
              $('invChargement').classList.add('d-none');
              $('invErreur').textContent = 'Connexion impossible. Réessayez.';
              $('invErreur').classList.remove('d-none');
            });
        });
      });

      $('invCopierLien').addEventListener('click', function () { if (etat) copier(etat.lien, this); });
    });
  </script>
</body>
</html>