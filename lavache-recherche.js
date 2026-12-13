// lavache-recherche.js : recherche d'hôtels commune à toutes les pages.
// Règle : si la saisie contient le nom d'une ville connue (ex. « Grenoble »),
// on ne garde que les hôtels de CETTE ville, pas ceux dont la rue porte ce nom.
(function (w) {
  function norm(s) {
    return (s || '').toLowerCase()
      .normalize('NFD').replace(/[̀-ͯ]/g, '')
      .replace(/œ/g, 'oe').replace(/æ/g, 'ae')
      .replace(/[^a-z0-9\s]/g, ' ').replace(/\s+/g, ' ').trim();
  }

  // cards : éléments avec data-ville (ville) et data-search (texte complet)
  // retourne une fonction (saisie) => (carte) => booléen
  w.lavacheCreerFiltre = function (cards) {
    const villes = new Set();
    cards.forEach(function (c) {
      const v = norm(c.dataset.ville || '');
      if (v) villes.add(v);
    });

    return function (saisie) {
      const q = norm(saisie);
      if (!q) return function () { return true; };
      const termes = q.split(' ');

      const parTexte = function (c) {
        const hay = norm(c.dataset.search || '');
        return termes.every(function (t) { return hay.includes(t); });
      };

      // Ville la plus longue trouvée dans la saisie (mots entiers)
      const padded = ' ' + q + ' ';
      let ville = '';
      villes.forEach(function (v) {
        if (v.length > ville.length && padded.includes(' ' + v + ' ')) ville = v;
      });

      if (ville) {
        const reste = padded.replace(' ' + ville + ' ', ' ').trim().split(' ').filter(Boolean);
        const parVille = function (c) {
          if (norm(c.dataset.ville || '') !== ville) return false;
          const hay = norm(c.dataset.search || '');
          return reste.every(function (t) { return hay.includes(t); });
        };
        // Si cette ville n'a aucun résultat avec le reste de la saisie : recherche classique
        if (cards.some(parVille)) return parVille;
      }
      return parTexte;
    };
  };
})(window);