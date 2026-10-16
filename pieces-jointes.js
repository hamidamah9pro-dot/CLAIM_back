/**
 * Affichage des pièces jointes d'une réclamation (panels professeur et administrateur).
 * La colonne reclamation.fichiers contient un ou plusieurs noms séparés par des virgules.
 *
 * Utilisation :
 *   rendrePiecesJointes(zoneElement, contenuElement, r.fichiers);
 * -> affiche/masque la zone, remplit une galerie et retourne le nombre de pièces jointes.
 */
(function () {
    'use strict';

    const EXT_IMAGES = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    const URL_FICHIER = 'api/reclamations/fichier.php?f=';

    function listeFichiers(valeur) {
        if (typeof valeur !== 'string') return [];
        return valeur.split(',').map(n => n.trim()).filter(Boolean);
    }

    function extension(nom) { return nom.split('.').pop().toLowerCase(); }

    function tuileFichier(url, numero, icone, libelle) {
        const a = document.createElement('a');
        a.href = url; a.target = '_blank'; a.rel = 'noopener';
        a.className = 'pj-item pj-doc';
        a.title = libelle + ' (ouvrir dans un nouvel onglet)';
        const i = document.createElement('i');
        i.className = icone;
        const t = document.createElement('span');
        t.textContent = libelle;
        a.append(i, t);
        return a;
    }

    function tuileImage(url, numero) {
        const a = document.createElement('a');
        a.href = url; a.target = '_blank'; a.rel = 'noopener';
        a.className = 'pj-item pj-img';
        a.title = 'Photo ' + numero + ' (ouvrir en grand)';

        const img = document.createElement('img');
        img.loading = 'lazy';
        img.alt = 'Pièce jointe ' + numero;
        img.src = url;
        // Image introuvable : on garde un lien cliquable plutôt qu'une case cassée
        img.onerror = function () { a.replaceWith(tuileFichier(url, numero, 'fa-solid fa-image', 'Photo ' + numero)); };

        const n = document.createElement('span');
        n.className = 'pj-num';
        n.textContent = numero;
        a.append(img, n);
        return a;
    }

    window.rendrePiecesJointes = function (zone, contenu, valeur) {
        const noms = listeFichiers(valeur);
        contenu.replaceChildren();

        if (noms.length === 0) {
            zone.style.display = 'none';
            return 0;
        }
        zone.style.display = 'block';

        const label = zone.querySelector('.form-label');
        if (label) label.textContent = noms.length > 1 ? 'Pièces jointes (' + noms.length + ')' : 'Pièce jointe';

        const grille = document.createElement('div');
        grille.className = 'pj-grid';
        noms.forEach(function (nom, idx) {
            const url = URL_FICHIER + encodeURIComponent(nom);
            const numero = idx + 1;
            if (EXT_IMAGES.indexOf(extension(nom)) !== -1) {
                grille.append(tuileImage(url, numero));
            } else {
                grille.append(tuileFichier(url, numero, 'fa-solid fa-file-pdf', 'Document ' + numero));
            }
        });
        contenu.append(grille);

        if (noms.length > 1) {
            const aide = document.createElement('small');
            aide.className = 'pj-hint';
            aide.textContent = 'Cliquez sur une pièce jointe pour l’ouvrir en grand.';
            contenu.append(aide);
        }
        return noms.length;
    };
})();
