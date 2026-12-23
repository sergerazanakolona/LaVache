<?php
// =============================================
// pubs.php — Liste des publicités (une seule à modifier)
// Utilisée par index.php et plus-hotels-rooms.php
//
// Pour ajouter une pub : copier un bloc ci-dessous.
//   image  : chemin de l'image (ex. 'pub/restaurant.jpg')
//   lien   : adresse ouverte au clic ('' = image non cliquable)
//   alt    : texte alternatif
//   debut / fin : dates 'AAAA-MM-JJ' (facultatif ; '' = sans limite)
//   actif  : false pour la suspendre sans la supprimer
// Les pubs s'affichent à tour de rôle toutes les 5 lignes.
// =============================================

function lavachePubsActives(): array
{
    $pubs = [
        ['image' => 'pub/AFRIQUE DU SUD.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-afrique-du-sud/', 'alt' => 'Afrique du Sud', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/AUSTRALIE.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-australie/', 'alt' => 'Australie', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/COMORES.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-comores/', 'alt' => 'Comores', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/EMIRATS ARABES UNIS.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-les-eau/', 'alt' => 'Emirats Arabes Unis', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/INDE.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-inde/', 'alt' => 'Inde', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/INDONESIE.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-indonesie/', 'alt' => 'Indonésie', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/KENYA.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-kenya/', 'alt' => 'Kenya', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/LA REUNION.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-la-reunion/', 'alt' => 'La Réunion', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/MADAGASCAR.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-madagascar/', 'alt' => 'Madagascar', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/MALAISIE.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-malaisie/', 'alt' => 'Malaisie', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/MALDIVES.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-maldives/', 'alt' => 'Maldives', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/MAURICE.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-maurice/', 'alt' => 'Maurice', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/MOZAMBIQUE.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-mozambique/', 'alt' => 'Mozambique', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/OMAN.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-oman/', 'alt' => 'Oman', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/SEYCHELLES.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-seychelles/', 'alt' => 'Seychelles', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/SINGAPOUR.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-singapour/', 'alt' => 'Singapour', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/SRI LANKA.jpg', 'lien' => 'https://www.tourismer.org/voyage-sri-lanka/', 'alt' => 'Sri Lanka', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/TANZANIE.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-tanzanie/', 'alt' => 'Tanzanie', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/TASMANIE.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-tasmanie/', 'alt' => 'Tasmanie', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/THAILANDE.jpg', 'lien' => 'https://www.tourismer.org/voyage-responsable-thailande/', 'alt' => 'Thaïlande', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        ['image' => 'pub/ZANZIBAR.jpg', 'lien' => 'https://www.tourismer.org/voyage-zanzibar/', 'alt' => 'Zanzibar', 'debut' => '2026-12-23', 'fin' => '2027-01-05', 'actif' => true],
        // ['image' => 'pub/exemple.jpg', 'lien' => 'https://www.exemple.fr', 'alt' => 'Exemple', 'debut' => '2026-12-20', 'fin' => '2027-01-05', 'actif' => true],
    ];

    $today = (new DateTime('today', new DateTimeZone('Europe/Paris')))->format('Y-m-d');
    $out = [];
    foreach ($pubs as $p) {
        if (empty($p['actif'])) { continue; }
        if (!empty($p['debut']) && $today < $p['debut']) { continue; }
        if (!empty($p['fin'])   && $today > $p['fin'])   { continue; }
        if (!is_file(__DIR__ . '/' . $p['image'])) { continue; }
        $lien = (string) ($p['lien'] ?? '');
        if ($lien !== '' && !preg_match('#^https?://#i', $lien)) { $lien = ''; }
        $out[] = ['image' => (string) $p['image'], 'lien' => $lien, 'alt' => (string) ($p['alt'] ?? 'Publicité')];
    }
    return $out;
}
