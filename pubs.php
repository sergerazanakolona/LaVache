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
        ['image' => 'pub/AFRIQUE DU SUD.png', 'lien' => '', 'alt' => 'Afrique du Sud', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/AUSTRALIE.png', 'lien' => '', 'alt' => 'Australie', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/COMORES.png', 'lien' => '', 'alt' => 'Comores', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/EMIRATS ARABES UNIS.png', 'lien' => '', 'alt' => 'Emirats Arabes Unis', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/INDE.png', 'lien' => '', 'alt' => 'Inde', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/INDONESIE.png', 'lien' => '', 'alt' => 'Indonesie', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/KENYA.png', 'lien' => '', 'alt' => 'Kenya', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/LA REUNION.png', 'lien' => '', 'alt' => 'La Reunion', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/MADAGASCAR.png', 'lien' => '', 'alt' => 'Madagascar', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/MALAISIE.png', 'lien' => '', 'alt' => 'Malaisie', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/MALDIVES.png', 'lien' => '', 'alt' => 'Maldives', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/MAURICE.png', 'lien' => '', 'alt' => 'Maurice', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/MOZAMBIQUE.png', 'lien' => '', 'alt' => 'Mozambique', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/OMAN.png', 'lien' => '', 'alt' => 'Oman', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/SEYCHELLES.png', 'lien' => '', 'alt' => 'Seychelles', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/SINGAPOUR.png', 'lien' => '', 'alt' => 'Singapour', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/SRI LANKA.png', 'lien' => '', 'alt' => 'Sri Lanka', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/TANZANIE.png', 'lien' => '', 'alt' => 'Tanzanie', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/TASMANIE.png', 'lien' => '', 'alt' => 'Tasmanie', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/THAILANDE.png', 'lien' => '', 'alt' => 'Thailande', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/ZANZIBAR.png', 'lien' => '', 'alt' => 'Zanzibar', 'debut' => '', 'fin' => '', 'actif' => true],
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
