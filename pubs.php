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
        ['image' => 'pub/AFRIQUE DU SUD.png', 'https://www.tourismer.org/voyage-responsable-afrique-du-sud/
' => '', 'alt' => 'Afrique du Sud', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/AUSTRALIE.png', 'https://www.tourismer.org/voyage-responsable-australie/
' => '', 'alt' => 'Australie', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/COMORES.png', 'https://www.tourismer.org/voyage-responsable-comores/
' => '', 'alt' => 'Comores', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/EMIRATS ARABES UNIS.png', 'https://www.tourismer.org/voyage-responsable-les-eau/
' => '', 'alt' => 'Emirats Arabes Unis', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/INDE.png', 'https://www.tourismer.org/voyage-responsable-inde/
' => '', 'alt' => 'Inde', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/INDONESIE.png', 'https://www.tourismer.org/voyage-responsable-indonesie/
' => '', 'alt' => 'Indonesie', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/KENYA.png', 'https://www.tourismer.org/voyage-responsable-kenya/
' => '', 'alt' => 'Kenya', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/LA REUNION.png', 'https://www.tourismer.org/voyage-responsable-la-reunion/
' => '', 'alt' => 'La Reunion', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/MADAGASCAR.png', 'https://www.tourismer.org/voyage-responsable-madagascar/
' => '', 'alt' => 'Madagascar', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/MALAISIE.png', 'https://www.tourismer.org/voyage-responsable-malaisie/
' => '', 'alt' => 'Malaisie', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/MALDIVES.png', 'https://www.tourismer.org/voyage-responsable-maldives/
' => '', 'alt' => 'Maldives', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/MAURICE.png', 'https://www.tourismer.org/voyage-responsable-maurice/
' => '', 'alt' => 'Maurice', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/MOZAMBIQUE.png', 'https://www.tourismer.org/voyage-responsable-mozambique/
' => '', 'alt' => 'Mozambique', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/OMAN.png', 'https://www.tourismer.org/voyage-responsable-oman/
' => '', 'alt' => 'Oman', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/SEYCHELLES.png', 'https://www.tourismer.org/voyage-responsable-seychelles/
' => '', 'alt' => 'Seychelles', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/SINGAPOUR.png', 'https://www.tourismer.org/voyage-responsable-singapour/
' => '', 'alt' => 'Singapour', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/SRI LANKA.png', 'https://www.tourismer.org/voyage-responsable-sri-lanka/
' => '', 'alt' => 'Sri Lanka', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/TANZANIE.png', 'https://www.tourismer.org/voyage-responsable-tanzanie/
' => '', 'alt' => 'Tanzanie', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/TASMANIE.png', 'https://www.tourismer.org/voyage-responsable-tasmanie/
' => '', 'alt' => 'Tasmanie', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/THAILANDE.png', 'https://www.tourismer.org/voyage-responsable-thailande/
' => '', 'alt' => 'Thailande', 'debut' => '', 'fin' => '', 'actif' => true],
        ['image' => 'pub/ZANZIBAR.png', 'https://www.tourismer.org/voyage-responsable-zanzibar/
' => '', 'alt' => 'Zanzibar', 'debut' => '', 'fin' => '', 'actif' => true],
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
