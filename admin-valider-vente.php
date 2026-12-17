<?php
// =============================================
// admin-valider-vente.php - Valider une vente à partir de l'email de confirmation
// L'offre est retrouvée par hôtel + date d'arrivée (1 offre par hôtel et par jour).
// Commission = 21 € x nombre de nuits. Le couple (hôtel, référence) est unique.
// =============================================

require_once 'auth.php';
requireRole('admin');
require_once 'config.php';
require_once __DIR__ . '/offres-lib.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

const TARIF_NUIT = 21.00;

$today = lavacheAujourdhui();
$flash = null;
$flashType = 'success';
$old = ['hotel_id' => '', 'arrivee' => $today, 'nuits' => '1', 'reference' => '', 'prix' => '', 'code' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = [
        'hotel_id'  => (string) ($_POST['hotel_id'] ?? ''),
        'arrivee'   => trim((string) ($_POST['arrivee'] ?? '')),
        'nuits'     => trim((string) ($_POST['nuits'] ?? '1')),
        'reference' => trim((string) ($_POST['reference'] ?? '')),
        'prix'      => trim((string) ($_POST['prix'] ?? '')),
        'code'      => strtoupper(trim((string) ($_POST['code'] ?? ''))),
    ];

    $hotelId   = (int) $old['hotel_id'];
    $nuits     = (int) $old['nuits'];
    $reference = $old['reference'];
    $prixResa  = (float) str_replace(',', '.', $old['prix']);
    $arrivee   = $old['arrivee'];
    $dt        = DateTime::createFromFormat('Y-m-d', $arrivee);

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $flash = "Jeton de sécurité invalide. Rechargez la page.";
        $flashType = 'danger';
    } elseif ($hotelId <= 0 || !$dt || $dt->format('Y-m-d') !== $arrivee
        || $nuits < 1 || $nuits > 30 || $reference === '' || mb_strlen($reference) > 40 || $prixResa <= 0) {
        $flash = "Vérifiez les champs : hôtel, date d'arrivée, nuits (1 à 30), référence et prix sont obligatoires.";
        $flashType = 'danger';
    } else {
        try {
            $pdo->beginTransaction();

            // Offre de cet hôtel pour ce jour (hors offres supprimées)
            $stmt = $pdo->prepare("
                SELECT o.id, o.prix, o.statut, o.code_suivi
                FROM offres o
                WHERE o.hotel_id = ? AND o.date_offre = ? AND o.statut <> 'supprimee'
                ORDER BY o.id DESC LIMIT 1 FOR UPDATE
            ");
            $stmt->execute([$hotelId, $arrivee]);
            $offre = $stmt->fetch();

            if (!$offre) {
                $pdo->rollBack();
                $flash = "Aucune offre LaVache de cet hôtel à cette date. Vente non validée.";
                $flashType = 'danger';
            } elseif ($old['code'] !== '' && strcasecmp($old['code'], (string) $offre['code_suivi']) !== 0) {
                $pdo->rollBack();
                $flash = "Le code saisi ne correspond pas à l'offre de cet hôtel ce jour-là.";
                $flashType = 'danger';
            } else {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM commissions WHERE offre_id = ?");
                $stmt->execute([(int) $offre['id']]);
                if ((int) $stmt->fetchColumn() > 0) {
                    $pdo->rollBack();
                    $flash = "Cette offre a déjà une commission : vente déjà validée.";
                    $flashType = 'warning';
                } else {
                    // Dernier clic en attente de cette offre (facultatif)
                    $stmt = $pdo->prepare("SELECT id FROM clics_reservation WHERE offre_id = ? AND statut = 'clic' ORDER BY id DESC LIMIT 1");
                    $stmt->execute([(int) $offre['id']]);
                    $clicId = $stmt->fetchColumn();
                    $clicId = $clicId ? (int) $clicId : null;

                    $stmt = $pdo->prepare("UPDATE offres SET statut = 'reservee' WHERE id = ?");
                    $stmt->execute([(int) $offre['id']]);

                    if ($clicId !== null) {
                        $stmt = $pdo->prepare("UPDATE clics_reservation SET statut = 'vendue', confirme_at = NOW() WHERE id = ?");
                        $stmt->execute([$clicId]);
                    }

                    $montant = TARIF_NUIT * $nuits;
                    $stmt = $pdo->prepare("
                        INSERT INTO commissions
                          (clic_id, hotel_id, offre_id, montant, nuits, valide_par, reference_hotel, prix_reservation, statut)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'a_payer')
                    ");
                    $stmt->execute([
                        $clicId, $hotelId, (int) $offre['id'], $montant, $nuits,
                        (int) $_SESSION['user_id'], $reference, $prixResa,
                    ]);
                    $pdo->commit();

                    $flash = "Vente validée : commission de " . number_format($montant, 2, ',', ' ') . " € ({$nuits} nuit(s)).";
                    if (abs($prixResa - (float) $offre['prix']) > 0.01) {
                        $flash .= " Attention : prix réservé " . number_format($prixResa, 2, ',', ' ')
                                . " € différent du prix de l'offre " . number_format((float) $offre['prix'], 2, ',', ' ') . " €.";
                        $flashType = 'warning';
                    }
                    $old = ['hotel_id' => '', 'arrivee' => $today, 'nuits' => '1', 'reference' => '', 'prix' => '', 'code' => ''];
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                $flash = "Cette référence est déjà enregistrée pour cet hôtel : vente déjà validée.";
                $flashType = 'warning';
            } else {
                error_log('admin-valider-vente.php : ' . $e->getMessage());
                $flash = "Erreur technique. Rien n'a été enregistré.";
                $flashType = 'danger';
            }
        }
    }
}

// Hôtels ayant une offre non supprimée sur les 7 derniers jours (liste courte et utile)
$hotels = $pdo->query("
    SELECT DISTINCT h.id, h.nom, h.ville
    FROM hotels h
    JOIN offres o ON o.hotel_id = h.id
    WHERE o.statut <> 'supprimee' AND o.date_offre >= (CURDATE() - INTERVAL 7 DAY)
    ORDER BY h.nom ASC
")->fetchAll();

$dernieres = $pdo->query("
    SELECT c.reference_hotel, c.nuits, c.montant, c.prix_reservation, c.created_at, h.nom
    FROM commissions c
    JOIN hotels h ON h.id = c.hotel_id
    WHERE c.reference_hotel IS NOT NULL
    ORDER BY c.id DESC LIMIT 10
")->fetchAll();

function hv($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Valider une vente – LaVache</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>body { background:#e9ecef; }</style>
  <?php include __DIR__ . '/pwa-head.php'; ?>
</head>
<body>
  <?php require_once 'nav.php'; ?>

  <div class="container py-4" style="max-width: 640px;">
    <h1 class="h5 mb-3"><i class="bi bi-check2-circle me-1"></i>Valider une vente</h1>

    <?php if ($flash): ?>
      <div class="alert alert-<?= hv($flashType) ?> py-2"><?= hv($flash) ?></div>
    <?php endif; ?>

    <form method="post" class="bg-white rounded-3 shadow-sm p-3">
      <input type="hidden" name="csrf_token" value="<?= hv($_SESSION['csrf_token']) ?>">

      <div class="mb-3">
        <label class="form-label" for="hotel_id">Hôtel</label>
        <select class="form-select" name="hotel_id" id="hotel_id" required>
          <option value="">— choisir —</option>
          <?php foreach ($hotels as $h): ?>
            <option value="<?= (int) $h['id'] ?>" <?= (string) $h['id'] === $old['hotel_id'] ? 'selected' : '' ?>>
              <?= hv($h['nom']) ?> (<?= hv($h['ville']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
        <div class="form-text">Hôtels ayant publié une offre ces 7 derniers jours.</div>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-6">
          <label class="form-label" for="arrivee">Date d'arrivée</label>
          <input type="date" class="form-control" name="arrivee" id="arrivee" value="<?= hv($old['arrivee']) ?>" required>
        </div>
        <div class="col-6">
          <label class="form-label" for="nuits">Nombre de nuits</label>
          <input type="number" class="form-control" name="nuits" id="nuits" min="1" max="30" value="<?= hv($old['nuits']) ?>" required>
        </div>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-6">
          <label class="form-label" for="reference">Référence de l'hôtel</label>
          <input type="text" class="form-control" name="reference" id="reference" maxlength="40" value="<?= hv($old['reference']) ?>" placeholder="112VL3" required>
        </div>
        <div class="col-6">
          <label class="form-label" for="prix">Prix de la réservation (€)</label>
          <input type="text" inputmode="decimal" class="form-control" name="prix" id="prix" value="<?= hv($old['prix']) ?>" placeholder="265" required>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label" for="code">Code LAVACHE <span class="text-muted">(facultatif)</span></label>
        <input type="text" class="form-control" name="code" id="code" maxlength="20" value="<?= hv($old['code']) ?>" placeholder="LAVACHE-XXXXXXXX">
      </div>

      <button type="submit" class="btn btn-success w-100"
              onclick="return confirm('Valider cette vente et créer la commission ?');">Valider la vente</button>
      <p class="text-muted small mt-2 mb-0">Commission : 21 € × nombre de nuits. N'enregistrez ni le nom du voyageur ni ses coordonnées.</p>
    </form>

    <?php if ($dernieres): ?>
      <h2 class="h6 mt-4">Dernières validations</h2>
      <div class="table-responsive bg-white rounded-3 shadow-sm">
        <table class="table table-sm mb-0 align-middle">
          <thead><tr><th>Hôtel</th><th>Réf.</th><th>Nuits</th><th>Prix</th><th>Commission</th></tr></thead>
          <tbody>
          <?php foreach ($dernieres as $d): ?>
            <tr>
              <td><?= hv($d['nom']) ?></td>
              <td><?= hv($d['reference_hotel']) ?></td>
              <td><?= (int) $d['nuits'] ?></td>
              <td><?= number_format((float) $d['prix_reservation'], 2, ',', ' ') ?> €</td>
              <td><?= number_format((float) $d['montant'], 2, ',', ' ') ?> €</td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
