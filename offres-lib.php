<?php
// =============================================
// offres-lib.php - Fonctions communes de publication d'offre
// Règles : 1 seule offre par hôtel et par jour, valable jusqu'à minuit (Europe/Paris),
//          code de suivi unique LAVACHE-XXXXXXXX généré à la publication.
// Utilisation : require_once __DIR__ . '/offres-lib.php';
// =============================================

/** Date du jour à Paris (AAAA-MM-JJ), indépendante du fuseau du serveur MySQL. */
function lavacheAujourdhui(): string
{
    return (new DateTime('now', new DateTimeZone('Europe/Paris')))->format('Y-m-d');
}

/** Code de suivi : LAVACHE- + 8 caractères hexadécimaux majuscules. */
function lavacheGenererCode(): string
{
    return 'LAVACHE-' . strtoupper(bin2hex(random_bytes(4)));
}

/**
 * Publie (ou remplace) l'offre du jour d'un hôtel.
 *
 * @return array ['ok' => bool, 'message' => string, 'offre_id' => int|null, 'code' => string|null]
 */
function lavachePublierOffre(
    PDO $pdo,
    int $hotelId,
    string $typeChambre,
    float $prix,
    ?string $urlOffre,
    string $statut,
    bool $isAdmin,
    int $userId
): array {
    $statut = ($statut === 'inactive') ? 'inactive' : 'active';
    $today  = lavacheAujourdhui();
    $now    = (new DateTime('now', new DateTimeZone('Europe/Paris')))->format('Y-m-d H:i:s');

    try {
        $pdo->beginTransaction();

        // Verrouille la ligne de l'hôtel : deux publications simultanées s'enchaînent.
        if ($isAdmin) {
            $stmt = $pdo->prepare("SELECT id, nom FROM hotels WHERE id = ? FOR UPDATE");
            $stmt->execute([$hotelId]);
        } else {
            $stmt = $pdo->prepare("SELECT id, nom FROM hotels WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmt->execute([$hotelId, $userId]);
        }
        $hotel = $stmt->fetch();
        if (!$hotel) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => "Hôtel introuvable ou non rattaché à votre compte.", 'offre_id' => null, 'code' => null];
        }

        // Une offre déjà vendue aujourd'hui : pas de nouvelle offre le même jour.
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM offres WHERE hotel_id = ? AND statut = 'reservee' AND DATE(created_at) = ?");
        $stmt->execute([$hotelId, $today]);
        if ((int) $stmt->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => "Une offre de cet hôtel a déjà été vendue aujourd'hui.", 'offre_id' => null, 'code' => null];
        }

        // L'offre précédente (active ou inactive) est remplacée, sans être effacée.
        $stmt = $pdo->prepare("UPDATE offres SET statut = 'supprimee' WHERE hotel_id = ? AND statut IN ('active','inactive')");
        $stmt->execute([$hotelId]);

        // Insertion avec un code unique (3 essais en cas de collision).
        $sql = "INSERT INTO offres (hotel_id, type_chambre, prix, url_offre, code_suivi, expire_le, statut, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $insert = $pdo->prepare($sql);
        $offreId = null;
        $code = null;
        for ($i = 0; $i < 3 && $offreId === null; $i++) {
            $code = lavacheGenererCode();
            try {
                $insert->execute([$hotelId, $typeChambre, $prix, $urlOffre, $code, $today, $statut, $now]);
                $offreId = (int) $pdo->lastInsertId();
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000' || $i === 2) {
                    throw $e;
                }
            }
        }

        $pdo->commit();
        return ['ok' => true, 'message' => (string) $hotel['nom'], 'offre_id' => $offreId, 'code' => $code];

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('lavachePublierOffre : ' . $e->getMessage());
        return ['ok' => false, 'message' => "Erreur lors de la publication. Réessayez.", 'offre_id' => null, 'code' => null];
    }
}

/**
 * Enregistre un clic « Réserver » (sortie vers le site de l'hôtel).
 * Un même visiteur (IP) n'est compté qu'une fois par offre et par tranche de 10 minutes.
 */
function lavacheEnregistrerClic(PDO $pdo, int $offreId, int $hotelId): void
{
    try {
        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $now = (new DateTime('now', new DateTimeZone('Europe/Paris')));
        $limite = (clone $now)->modify('-10 minutes')->format('Y-m-d H:i:s');

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM clics_reservation WHERE offre_id = ? AND ip_address = ? AND created_at >= ?");
        $stmt->execute([$offreId, $ip, $limite]);
        if ((int) $stmt->fetchColumn() > 0) {
            return;
        }

        $stmt = $pdo->prepare("
            INSERT INTO clics_reservation (offre_id, hotel_id, statut, ip_address, user_agent, created_at)
            VALUES (?, ?, 'clic', ?, ?, ?)
        ");
        $stmt->execute([$offreId, $hotelId, $ip, $ua, $now->format('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        error_log('lavacheEnregistrerClic : ' . $e->getMessage());
    }
}
