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
    ['image' => 'pub/tourismer1.jpg',
     'lien'  => 'https://www.tourismer.org/en/',
     'alt'   => 'Responsible Tourism Indian Ocean',
     'debut' => '2026-12-21',
     'fin'   => '2026-12-30',
     'actif' => true],
    ['image' => 'pub/sergeessai.png',
     'lien'  => 'https://www.tourismer.org/en/',
     'alt'   => 'Responsible Tourism Indian Ocean',
     'debut' => '2026-12-21',
     'fin'   => '2026-12-30',
     'actif' => true],
];
        // ['image' => 'pub/exemple.jpg', 'lien' => 'https://www.exemple.fr', 'alt' => 'Exemple', 'debut' => '2026-12-20', 'fin' => '2027-01-05', 'actif' => true],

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