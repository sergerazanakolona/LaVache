<?php
// =============================================
// offres-lib.php - Fonctions communes de publication d'offre
// Règles : 1 seule offre par hôtel et par date d'offre (date_offre), valable jusqu'à minuit (Europe/Paris),
//          code de suivi unique LAVACHE-XXXXXXXX généré à la publication.
// Utilisation : require_once __DIR__ . '/offres-lib.php';
// =============================================

/** Date du jour à Paris (AAAA-MM-JJ), indépendante du fuseau du serveur MySQL. */
function lavacheAujourdhui(): string
{
    return (new DateTime('now', new DateTimeZone('Europe/Paris')))->format('Y-m-d');
}

/**
 * Dates « spéciales » proposées en plus d'aujourd'hui (publication à l'avance + boutons d'index.php).
 * Clé = code court (utilisé dans l'URL ?d=), valeur = [mois, jour, libellé].
 * La date retenue est la prochaine occurrence (cette année, ou l'an prochain si déjà passée).
 *
 * @return array<string, array{date:string, label:string}>
 */
function lavacheDatesSpeciales(): array
{
    $defs = [
        '31-12' => [12, 31, 'Offre 31 décembre'],
        '14-02' => [2, 14, 'Offre 14 février (Saint-Valentin)'],
    ];
    $tz = new DateTimeZone('Europe/Paris');
    $today = new DateTime('today', $tz);
    $out = [];
    foreach ($defs as $code => [$mois, $jour, $label]) {
        $d = new DateTime(sprintf('%04d-%02d-%02d', (int) $today->format('Y'), $mois, $jour), $tz);
        if ($d < $today) {
            $d->modify('+1 year');
        }
        $out[$code] = ['date' => $d->format('Y-m-d'), 'label' => $label];
    }
    return $out;
}

/** Date d'offre autorisée : aujourd'hui ou l'une des dates spéciales. Sinon null. */
function lavacheDateOffreValide(?string $date): ?string
{
    $today = lavacheAujourdhui();
    $date = trim((string) $date);
    if ($date === '' || $date === $today) {
        return $today;
    }
    foreach (lavacheDatesSpeciales() as $s) {
        if ($s['date'] === $date) {
            return $date;
        }
    }
    return null;
}

/** Code de suivi : LAVACHE- + 8 caractères hexadécimaux majuscules. */
function lavacheGenererCode(): string
{
    return 'LAVACHE-' . strtoupper(bin2hex(random_bytes(4)));
}

/** Tarif minimum affiché pour une offre (en euros). */
const LAVACHE_PRIX_MIN = 120.0;

/**
 * Publie (ou remplace) l'offre d'un hôtel pour une date (aujourd'hui par défaut,
 * ou une date spéciale : voir lavacheDatesSpeciales()).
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
    int $userId,
    ?string $dateOffre = null
): array {
    if ($prix < LAVACHE_PRIX_MIN) {
        return ['ok' => false, 'message' => "Le tarif minimum est de " . number_format(LAVACHE_PRIX_MIN, 0, ',', ' ') . " €.", 'offre_id' => null, 'code' => null];
    }
    $statut = ($statut === 'inactive') ? 'inactive' : 'active';
    $today  = lavacheAujourdhui();
    $dateOffre = lavacheDateOffreValide($dateOffre);
    if ($dateOffre === null) {
        return ['ok' => false, 'message' => "Date d'offre non autorisée.", 'offre_id' => null, 'code' => null];
    }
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

        // Une offre déjà vendue pour cette date : pas de nouvelle offre le même jour.
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM offres WHERE hotel_id = ? AND statut = 'reservee' AND date_offre = ?");
        $stmt->execute([$hotelId, $dateOffre]);
        if ((int) $stmt->fetchColumn() > 0) {
            $pdo->rollBack();
            $quand = ($dateOffre === $today) ? "aujourd'hui" : 'à cette date';
            return ['ok' => false, 'message' => "Une offre de cet hôtel a déjà été vendue {$quand}.", 'offre_id' => null, 'code' => null];
        }

        // L'offre précédente de la MÊME date (active ou inactive) est remplacée, sans être effacée.
        $stmt = $pdo->prepare("UPDATE offres SET statut = 'supprimee' WHERE hotel_id = ? AND date_offre = ? AND statut IN ('active','inactive')");
        $stmt->execute([$hotelId, $dateOffre]);

        // Insertion avec un code unique (3 essais en cas de collision).
        $sql = "INSERT INTO offres (hotel_id, type_chambre, prix, url_offre, code_suivi, expire_le, date_offre, statut, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $insert = $pdo->prepare($sql);
        $offreId = null;
        $code = null;
        for ($i = 0; $i < 3 && $offreId === null; $i++) {
            $code = lavacheGenererCode();
            try {
                $insert->execute([$hotelId, $typeChambre, $prix, $urlOffre, $code, $dateOffre, $dateOffre, $statut, $now]);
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
 * Modifie une offre déjà publiée (non vendue, date d'offre pas encore passée).
 * Le code de suivi et la date restent inchangés.
 *
 * @return array ['ok' => bool, 'message' => string, 'code' => string|null]
 */
function lavacheModifierOffre(
    PDO $pdo,
    int $offreId,
    string $typeChambre,
    float $prix,
    ?string $urlOffre,
    string $statut,
    bool $isAdmin,
    int $userId
): array {
    if ($prix < LAVACHE_PRIX_MIN) {
        return ['ok' => false, 'message' => "Le tarif minimum est de " . number_format(LAVACHE_PRIX_MIN, 0, ',', ' ') . " €.", 'code' => null];
    }
    $statut = ($statut === 'inactive') ? 'inactive' : 'active';
    $today  = lavacheAujourdhui();

    try {
        $pdo->beginTransaction();
        $sql = "SELECT o.id, o.code_suivi, o.statut, o.date_offre, h.user_id
                FROM offres o JOIN hotels h ON h.id = o.hotel_id
                WHERE o.id = ? FOR UPDATE";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$offreId]);
        $o = $stmt->fetch();
        if (!$o || (!$isAdmin && (int) $o['user_id'] !== $userId)) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => "Offre introuvable ou non rattachée à votre compte.", 'code' => null];
        }
        if (!in_array($o['statut'], ['active', 'inactive'], true)) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => "Cette offre ne peut plus être modifiée (vendue ou retirée).", 'code' => null];
        }
        if ((string) $o['date_offre'] < $today) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => "Cette offre est expirée.", 'code' => null];
        }
        $up = $pdo->prepare("UPDATE offres SET type_chambre = ?, prix = ?, url_offre = ?, statut = ? WHERE id = ?");
        $up->execute([$typeChambre, $prix, $urlOffre, $statut, $offreId]);
        $pdo->commit();
        return ['ok' => true, 'message' => '', 'code' => (string) $o['code_suivi']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('lavacheModifierOffre : ' . $e->getMessage());
        return ['ok' => false, 'message' => "Erreur lors de la modification. Réessayez.", 'code' => null];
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

// ---------------------------------------------------------------------
// Recherche : si la saisie contient le nom d'une ville connue (« Grenoble »),
// on ne renvoie que les hôtels de cette ville (pas ceux d'une « rue de Grenoble »).
// ---------------------------------------------------------------------
function lavacheNormaliserTexte(string $s): string
{
    $s = mb_strtolower($s, 'UTF-8');
    $s = strtr($s, [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'å' => 'a',
        'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ì' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ò' => 'o', 'õ' => 'o',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
        'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae',
    ]);
    return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $s));
}

/** @return array{ville:string,variantes:string[],termes:string[]}|null */
function lavacheDetecterVille(PDO $pdo, string $recherche): ?array
{
    $q = lavacheNormaliserTexte($recherche);
    if (strlen($q) < 3) {
        return null;
    }
    try {
        $villes = $pdo->query("SELECT DISTINCT ville FROM hotels WHERE ville IS NOT NULL AND ville <> ''")
                      ->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        return null;
    }

    $padded = ' ' . $q . ' ';
    $best = '';
    $variantes = [];
    foreach ($villes as $v) {
        $n = lavacheNormaliserTexte((string) $v);
        if ($n === '' || strpos($padded, ' ' . $n . ' ') === false) {
            continue;
        }
        if (strlen($n) > strlen($best)) {
            $best = $n;
            $variantes = [(string) $v];
        } elseif ($n === $best) {
            $variantes[] = (string) $v;
        }
    }
    if ($best === '') {
        return null;
    }
    $reste = trim(str_replace(' ' . $best . ' ', ' ', $padded));
    $termes = $reste === '' ? [] : array_values(array_filter(explode(' ', $reste)));

    return ['ville' => $best, 'variantes' => $variantes, 'termes' => $termes];
}

/**
 * Condition SQL « hôtel de cette ville + les autres mots de la saisie ».
 * @return array{0:string,1:array<string,string>}  [fragment SQL, paramètres]
 */
function lavacheFiltreVille(array $vi, bool $avecTypeChambre = false): array
{
    $params = [];
    $in = [];
    foreach ($vi['variantes'] as $i => $v) {
        $k = ':vil' . $i;
        $in[] = $k;
        $params[$k] = $v;
    }
    $sql = '(h.ville IN (' . implode(',', $in) . '))';

    foreach ($vi['termes'] as $i => $t) {
        $champs = ['h.nom', 'h.adresse', 'h.code_postal'];
        if ($avecTypeChambre) {
            $champs[] = 'o.type_chambre';
        }
        $ors = [];
        foreach ($champs as $j => $col) {
            $k = ':t' . $i . '_' . $j;
            $ors[] = $col . ' LIKE ' . $k;
            $params[$k] = '%' . $t . '%';
        }
        $sql .= ' AND (' . implode(' OR ', $ors) . ')';
    }
    return [$sql, $params];
}

/** Lien court d'une offre : https://lavache.app/lavache-69E7DBF4 (à partir du code de suivi « LAVACHE-69E7DBF4 »). */
function lavacheLienCourt(string $baseUrl, string $codeSuivi): string
{
    if (!preg_match('/^LAVACHE-([0-9A-F]{8})$/i', trim($codeSuivi), $m)) {
        return '';
    }
    return rtrim($baseUrl, '/') . '/lavache-' . strtoupper($m[1]);
}