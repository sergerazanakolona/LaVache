<?php
// =============================================
// vedette.php — Hôtels mis en tête de liste
// Utilisé par index.php et plus-hotels-rooms.php
//
// Pour mettre un hôtel en première ligne : ajouter un bloc ci-dessous.
//   hotel_id : numéro SQL de l'hôtel (colonne id de la table hotels)
//   debut / fin : dates 'AAAA-MM-JJ' (facultatif ; '' = sans limite)
//   actif : false pour suspendre sans supprimer
// Plusieurs hôtels : ils s'affichent dans l'ordre de cette liste.
// Pendant une recherche (champ « recherche »), l'ordre normal est conservé.
// Sur index.php, seuls les hôtels ayant une offre ce jour-là apparaissent.
// =============================================

/** @return int[] Numéros des hôtels à placer en tête aujourd'hui. */
function lavacheVedettesIds(): array
{
    $vedettes = [
        ['hotel_id' => 1114, 'debut' => '', 'fin' => '', 'actif' => true],
    ];

    $today = (new DateTime('today', new DateTimeZone('Europe/Paris')))->format('Y-m-d');
    $ids = [];
    foreach ($vedettes as $v) {
        if (empty($v['actif'])) { continue; }
        if (!empty($v['debut']) && $today < $v['debut']) { continue; }
        if (!empty($v['fin'])   && $today > $v['fin'])   { continue; }
        $id = (int) ($v['hotel_id'] ?? 0);
        if ($id > 0 && !in_array($id, $ids, true)) { $ids[] = $id; }
    }
    return $ids;
}

/**
 * Place les hôtels en vedette en tête d'une liste de lignes.
 * $cle = nom de la colonne qui contient le numéro d'hôtel ('hotel_id' ou 'id').
 */
function lavacheMettreEnTete(array $rows, string $cle, array $ids): array
{
    if (!$ids || !$rows) { return $rows; }
    $tete = [];
    foreach ($ids as $id) {
        foreach ($rows as $k => $r) {
            if ((int) ($r[$cle] ?? 0) === $id) {
                $tete[] = $r;
                unset($rows[$k]);
                break;
            }
        }
    }
    return array_merge($tete, array_values($rows));
}