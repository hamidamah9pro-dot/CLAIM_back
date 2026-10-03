// Espace administrateur : supervision des réclamations + CRUD (étudiants, professeurs, filières, matières)
(function () {
    'use strict';

    /* ================= Outils ================= */
    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g,
        (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const num = (v) => Number(v) || 0;
    const norm = (s) => String(s == null ? '' : s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const pluriel = (n, mot) => n + ' ' + mot + (n > 1 ? 's' : '');
    // "2026-05-04 08:34:26" (PostgreSQL) -> Date lisible par tous les navigateurs
    const horodatage = (s) => new Date(String(s).replace(' ', 'T'));

    const NIVEAUX = [['L1', 'Licence 1'], ['L2', 'Licence 2'], ['L3', 'Licence 3'],
                     ['BTS1', 'BTS 1'], ['BTS2', 'BTS 2'], ['M1', 'Master 1'], ['M2', 'Master 2']];

    const etat = {
        filieres: [], matieres: [], adminFiliereId: null,
        etudiants: [], profs: [], reclamations: []
    };

    async function api(url, corps) {
        const opts = { credentials: 'include' };
        if (corps !== undefined) {
            opts.method = 'POST';
            opts.headers = { 'Content-Type': 'application/json' };
            opts.body = JSON.stringify(corps);
        }
        const res = await fetch(url, opts);
        if (res.status === 403) {
            alert('Session expirée');
            location.href = 'login_admin.html';
            throw new Error('Session expirée');
        }
        try { return await res.json(); }
        catch (e) { return { success: false, message: 'Réponse invalide du serveur.' }; }
    }

    let minuteurToast = null;
    function notifier(texte, erreur) {
        const t = $('toast');
        t.textContent = texte;
        t.className = 'toast' + (erreur ? ' is-err' : '');
        t.hidden = false;
        clearTimeout(minuteurToast);
        minuteurToast = setTimeout(() => { t.hidden = true; }, 4500);
    }

    function ouvrir(id) { $(id).style.display = 'flex'; }
    function fermer(id) { $(id).style.display = 'none'; }

    function remplirSelect(sel, premier, items) {
        const precedent = sel.value;
        sel.replaceChildren(new Option(premier, ''));
        items.forEach(([v, l]) => sel.append(new Option(l, String(v))));
        if (items.some(([v]) => String(v) === precedent)) sel.value = precedent;
    }

    /* ================= Navigation ================= */
    const VUES = {
        supervision: { titre: 'Supervision Admin', sous: 'Gestion de toutes les réclamations' },
        etudiant:    { titre: 'Étudiants',         sous: 'Liste, ajout, modification et suppression des étudiants' },
        prof:        { titre: 'Professeurs',       sous: 'Comptes des professeurs et matières enseignées' },
        filiere:     { titre: 'Filières',          sous: 'Filières de l\'établissement' },
        matiere:     { titre: 'Matières',          sous: 'Matières rattachées aux filières' }
    };

    function afficherVue(nom) {
        if (!VUES[nom]) nom = 'supervision';
        document.querySelectorAll('.view').forEach((v) => { v.hidden = v.id !== 'view-' + nom; });
        document.querySelectorAll('.sidebar-nav .nav-item[data-vue]').forEach((a) => {
            const actif = a.dataset.vue === nom;
            a.classList.toggle('active', actif);
            if (actif) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
        });
        $('vueTitre').textContent = VUES[nom].titre;
        $('vueSousTitre').textContent = VUES[nom].sous;
        window.scrollTo(0, 0);
        if (nom === 'supervision') chargerReclamations();
        else chargerEntite(ENTITES[nom]);
    }

    /* ================= Listes déroulantes partagées ================= */
    async function chargerOptions() {
        const data = await api('api/admin/options.php');
        if (!data.success) return;
        etat.filieres = data.filieres;
        etat.matieres = data.matieres;
        etat.adminFiliereId = data.admin_filiere_id;
        const fil = etat.filieres.map((f) => [f.id, f.nom]);
        ['fEtFiliere', 'fPfFiliere', 'fMtFiliere'].forEach((id) => remplirSelect($(id), 'Toutes les filières', fil));
        remplirSelect($('fPfMatiere'), 'Toutes les matières', etat.matieres.map((m) => [m.id, m.nom]));
    }

    /* ================= CRUD générique ================= */
    // champs : décrivent le formulaire ; filtrer / ligne : affichage de la liste
    const ENTITES = {
        etudiant: {
            cle: 'etudiants', libelle: 'étudiant', article: 'cet étudiant', genre: 'm',
            liste: 'api/admin/list_etudiants.php', create: 'api/admin/create_etudiant.php',
            update: 'api/admin/update_etudiant.php', suppr: 'api/admin/delete_etudiant.php',
            tbody: 'tbodyEtudiant', pg: 'pgEtudiant', compteur: 'count-etudiant',
            filtres: ['fEtRecherche', 'fEtNiveau', 'fEtFiliere'],
            champs: [
                { id: 'nom', label: 'Nom', max: 100 },
                { id: 'prenom', label: 'Prénom', max: 100 },
                { id: 'matricule', label: 'Matricule', max: 50, placeholder: 'Ex : 25INF01234S' },
                { id: 'email', label: 'Email', type: 'email', max: 225, placeholder: 'prenom@iua.ci' },
                { id: 'niveau', label: 'Niveau', type: 'select', options: () => NIVEAUX },
                { id: 'filiere_id', label: 'Filière', type: 'select', defaut: () => etat.adminFiliereId,
                  options: () => etat.filieres.map((f) => [f.id, f.nom]) }
            ],
            nomAffiche: (e) => e.nom + ' ' + e.prenom,
            avertissement: (e) => num(e.nb_reclamations)
                ? 'Ses ' + pluriel(num(e.nb_reclamations), 'réclamation') + ' (et leurs pièces jointes) seront aussi supprimées.' : '',
            filtrer: (e) => {
                const q = norm($('fEtRecherche').value.trim());
                const niv = $('fEtNiveau').value, fil = $('fEtFiliere').value;
                return (!q || norm([e.nom, e.prenom, e.matricule, e.email].join(' ')).includes(q))
                    && (!niv || e.niveau === niv) && (!fil || String(e.filiere_id) === fil);
            },
            ligne: (e) => `<tr>
                <td class="cell-main" data-label="Étudiant"><strong>${esc(e.nom)} ${esc(e.prenom)}</strong></td>
                <td data-label="Matricule">${esc(e.matricule)}</td>
                <td data-label="Email">${esc(e.email)}</td>
                <td data-label="Niveau"><span class="badge badge-blue">${esc(e.niveau)}</span></td>
                <td data-label="Filière">${esc(e.filiere)}</td>
                <td data-label="Réclamations">${num(e.nb_reclamations)}</td>
                ${actions(e.id)}</tr>`
        },
        prof: {
            cle: 'profs', libelle: 'professeur', article: 'ce professeur', genre: 'm',
            liste: 'api/admin/list_profs.php', create: 'api/admin/create_prof.php',
            update: 'api/admin/update_prof.php', suppr: 'api/admin/delete_prof.php',
            tbody: 'tbodyProf', pg: 'pgProf', compteur: 'count-prof',
            filtres: ['fPfRecherche', 'fPfNiveau', 'fPfFiliere', 'fPfMatiere'],
            champs: [
                { id: 'nom', label: 'Nom', max: 100 },
                { id: 'prenom', label: 'Prénom', max: 100 },
                { id: 'email', label: 'Email (identifiant de connexion)', type: 'email', max: 150, placeholder: 'nom@iua.ci' },
                { id: 'password', label: 'Mot de passe', type: 'password', max: 72 },
                { id: 'niveau', label: 'Niveau', type: 'select', options: () => NIVEAUX },
                { id: 'filiere_id', label: 'Filière', type: 'select', defaut: () => etat.adminFiliereId,
                  options: () => etat.filieres.map((f) => [f.id, f.nom]) },
                { id: 'matiere_id', label: 'Matière enseignée', type: 'select', depend: 'filiere_id',
                  options: (v) => etat.matieres.filter((m) => String(m.filiere_id) === String(v.filiere_id)).map((m) => [m.id, m.nom]),
                  vide: 'Choisissez d\'abord une filière', aucune: 'Aucune matière dans cette filière' }
            ],
            nomAffiche: (p) => p.nom + ' ' + p.prenom,
            avertissement: (p) => num(p.nb_reclamations)
                ? 'Les ' + pluriel(num(p.nb_reclamations), 'réclamation') + ' qui lui sont adressées (et leurs pièces jointes) seront aussi supprimées.' : '',
            filtrer: (p) => {
                const q = norm($('fPfRecherche').value.trim());
                const niv = $('fPfNiveau').value, fil = $('fPfFiliere').value, mat = $('fPfMatiere').value;
                return (!q || norm([p.nom, p.prenom, p.email].join(' ')).includes(q))
                    && (!niv || p.niveau === niv) && (!fil || String(p.filiere_id) === fil) && (!mat || String(p.matiere_id) === mat);
            },
            ligne: (p) => `<tr>
                <td class="cell-main" data-label="Professeur"><strong>${esc(p.nom)} ${esc(p.prenom)}</strong></td>
                <td data-label="Email">${esc(p.email)}</td>
                <td data-label="Niveau"><span class="badge badge-blue">${esc(p.niveau)}</span></td>
                <td data-label="Filière">${esc(p.filiere)}</td>
                <td data-label="Matière">${esc(p.matiere)}</td>
                <td data-label="Réclamations">${num(p.nb_reclamations)}</td>
                ${actions(p.id)}</tr>`
        },
        filiere: {
            cle: 'filieres', libelle: 'filière', article: 'cette filière', genre: 'f',
            liste: 'api/admin/list_filieres.php', create: 'api/admin/create_filiere.php',
            update: 'api/admin/update_filiere.php', suppr: 'api/admin/delete_filiere.php',
            tbody: 'tbodyFiliere', pg: 'pgFiliere', compteur: 'count-filiere',
            filtres: ['fFlRecherche'],
            champs: [{ id: 'nom', label: 'Nom de la filière', max: 225, placeholder: 'Ex : GI' }],
            nomAffiche: (f) => f.nom,
            avertissement: () => '',
            filtrer: (f) => { const q = norm($('fFlRecherche').value.trim()); return !q || norm(f.nom).includes(q); },
            ligne: (f) => `<tr>
                <td class="cell-main" data-label="Filière"><strong>${esc(f.nom)}</strong></td>
                <td data-label="Matières">${num(f.nb_matieres)}</td>
                <td data-label="Étudiants">${num(f.nb_etudiants)}</td>
                <td data-label="Professeurs">${num(f.nb_profs)}</td>
                ${actions(f.id)}</tr>`
        },
        matiere: {
            cle: 'matieres', libelle: 'matière', article: 'cette matière', genre: 'f',
            liste: 'api/admin/list_matieres.php', create: 'api/admin/create_matiere.php',
            update: 'api/admin/update_matiere.php', suppr: 'api/admin/delete_matiere.php',
            tbody: 'tbodyMatiere', pg: 'pgMatiere', compteur: 'count-matiere',
            filtres: ['fMtRecherche', 'fMtFiliere'],
            champs: [
                { id: 'nom', label: 'Nom de la matière', max: 100, placeholder: 'Ex : ALGÈBRE' },
                { id: 'filiere_id', label: 'Filière', type: 'select', defaut: () => etat.adminFiliereId,
                  options: () => etat.filieres.map((f) => [f.id, f.nom]) }
            ],
            nomAffiche: (m) => m.nom,
            avertissement: () => '',
            filtrer: (m) => {
                const q = norm($('fMtRecherche').value.trim()), fil = $('fMtFiliere').value;
                return (!q || norm(m.nom).includes(q)) && (!fil || String(m.filiere_id) === fil);
            },
            ligne: (m) => `<tr>
                <td class="cell-main" data-label="Matière"><strong>${esc(m.nom)}</strong></td>
                <td data-label="Filière">${esc(m.filiere)}</td>
                <td data-label="Professeurs">${num(m.nb_profs)}</td>
                <td data-label="Réclamations">${num(m.nb_reclamations)}</td>
                ${actions(m.id)}</tr>`
        }
    };

    function actions(id) {
        return `<td class="cell-action" data-label="Actions"><div class="row-actions">
            <button type="button" class="btn btn-primary btn-sm" data-act="edit" data-id="${id}" title="Modifier"><i class="fa-solid fa-pen"></i> Modifier</button>
            <button type="button" class="btn btn-danger btn-sm" data-act="del" data-id="${id}" title="Supprimer" aria-label="Supprimer"><i class="fa-solid fa-trash"></i></button>
        </div></td>`;
    }

    function rendreEntite(ent) {
        const liste = etat[ent.cle].filter(ent.filtrer);
        const page = ent.paginateur.decouper(liste);
        $(ent.compteur).textContent = liste.length;
        const colonnes = $(ent.tbody).closest('table').querySelectorAll('thead th').length;
        $(ent.tbody).innerHTML = page.length
            ? page.map(ent.ligne).join('')
            : `<tr><td colspan="${colonnes}" class="cell-vide">${etat[ent.cle].length ? 'Aucun résultat pour ces filtres' : 'Aucun(e) ' + ent.libelle + ' pour le moment'}</td></tr>`;
    }

    async function chargerEntite(ent) {
        try {
            const data = await api(ent.liste);
            if (!data.success) { notifier(data.message || 'Chargement impossible.', true); return; }
            etat[ent.cle] = data[ent.cle] || [];
            rendreEntite(ent);
        } catch (e) { /* session expirée : déjà géré */ }
    }

    function trouver(ent, id) { return etat[ent.cle].find((x) => String(x.id) === String(id)); }

    /* ---------- Formulaire créer / modifier ---------- */
    let entCourante = null;
    let itemCourant = null;

    function lireValeurs() {
        const v = {};
        entCourante.champs.forEach((c) => {
            const el = $('f_' + c.id);
            v[c.id] = c.type === 'password' ? el.value : el.value.trim();
        });
        return v;
    }

    function remplirDependant(c, garder) {
        const sel = $('f_' + c.id);
        const v = lireValeurs();
        const precedent = garder !== undefined ? garder : sel.value;
        sel.replaceChildren();
        if (!v[c.depend]) { sel.append(new Option(c.vide, '')); sel.disabled = true; return; }
        const items = c.options(v);
        if (!items.length) { sel.append(new Option(c.aucune, '')); sel.disabled = true; return; }
        sel.disabled = false;
        sel.append(new Option('Choisir…', ''));
        items.forEach(([val, lab]) => sel.append(new Option(lab, String(val))));
        if (items.some(([val]) => String(val) === String(precedent))) sel.value = String(precedent);
    }

    function basculerMotDePasse(visible) {
        const champ = $('f_password');
        if (!champ) return;
        champ.type = visible ? 'text' : 'password';
        const b = $('pwVoir');
        b.setAttribute('aria-pressed', String(visible));
        b.setAttribute('aria-label', visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
        b.querySelector('i').className = visible ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
    }

    function genererMotDePasse() {
        // Sans caractères ambigus (0/O, 1/l/I) pour pouvoir le dicter ou le recopier
        const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        const tirage = new Uint32Array(12);
        crypto.getRandomValues(tirage);
        let mdp = '';
        tirage.forEach((n) => { mdp += alphabet[n % alphabet.length]; });
        $('f_password').value = mdp;
        basculerMotDePasse(true);
    }

    function ouvrirFormulaire(ent, item) {
        entCourante = ent;
        itemCourant = item || null;
        $('formTitre').textContent = item ? 'Modifier ' + ent.article.replace(/^c(et|ette) /, (m, x) => (x === 'et' ? 'l\'' : 'la ')) + ' — ' + ent.nomAffiche(item)
                                          : (ent.genre === 'f' ? 'Nouvelle ' : /^[aeiouyéèê]/i.test(ent.libelle) ? 'Nouvel ' : 'Nouveau ') + ent.libelle;
        $('formMessage').hidden = true;
        const grille = $('formChamps');
        grille.replaceChildren();

        ent.champs.forEach((c) => {
            const groupe = document.createElement('div');
            groupe.className = 'form-group';
            const label = document.createElement('label');
            label.className = 'form-label';
            label.htmlFor = 'f_' + c.id;
            label.textContent = c.label;
            groupe.append(label);

            const initial = item ? item[c.id] : (c.defaut ? c.defaut() : '');
            let champ;
            if (c.type === 'select') {
                champ = document.createElement('select');
                champ.className = 'form-control';
                if (!c.depend) {
                    champ.append(new Option('Choisir…', ''));
                    c.options({}).forEach(([v, l]) => champ.append(new Option(l, String(v))));
                    champ.value = initial == null ? '' : String(initial);
                }
            } else {
                champ = document.createElement('input');
                champ.className = 'form-control';
                champ.type = c.type || 'text';
                champ.maxLength = c.max || 255;
                champ.autocomplete = c.type === 'password' ? 'new-password' : 'off';
                if (c.placeholder) champ.placeholder = c.placeholder;
                if (c.type !== 'password') champ.value = initial == null ? '' : initial;
            }
            champ.id = 'f_' + c.id;

            if (c.type === 'password') {
                champ.minLength = 8;
                champ.placeholder = item ? 'Laisser vide pour conserver l\'actuel' : '8 caractères minimum';
                const bloc = document.createElement('div');
                bloc.className = 'input-group';
                const voir = document.createElement('button');
                voir.type = 'button'; voir.id = 'pwVoir'; voir.className = 'btn btn-ghost';
                voir.setAttribute('aria-pressed', 'false');
                voir.setAttribute('aria-label', 'Afficher le mot de passe');
                voir.innerHTML = '<i class="fa-solid fa-eye"></i>';
                voir.addEventListener('click', () => basculerMotDePasse(champ.type === 'password'));
                const gen = document.createElement('button');
                gen.type = 'button'; gen.className = 'btn btn-ghost';
                gen.innerHTML = '<i class="fa-solid fa-wand-magic-sparkles"></i> Générer';
                gen.addEventListener('click', genererMotDePasse);
                bloc.append(champ, voir, gen);
                groupe.append(bloc);
                const aide = document.createElement('p');
                aide.className = 'form-hint';
                aide.textContent = item ? 'Renseignez-le uniquement pour changer le mot de passe.'
                                        : 'Notez-le avant d\'enregistrer : il ne sera plus affiché.';
                groupe.append(aide);
            } else {
                groupe.append(champ);
            }
            grille.append(groupe);
        });

        // Listes dépendantes (matière selon la filière)
        ent.champs.filter((c) => c.depend).forEach((c) => {
            remplirDependant(c, item ? item[c.id] : '');
            $('f_' + c.depend).addEventListener('change', () => remplirDependant(c, ''));
        });

        ouvrir('formModal');
        const premier = grille.querySelector('input, select');
        if (premier) premier.focus();
    }

    function messageFormulaire(texte, type) {
        const box = $('formMessage');
        box.className = 'form-message is-' + type;
        box.textContent = texte;
        box.hidden = false;
    }

    async function envoyerFormulaire(e) {
        e.preventDefault();
        const ent = entCourante;
        const v = lireValeurs();
        $('formMessage').hidden = true;

        for (const c of ent.champs) {
            const optionnel = c.type === 'password' && itemCourant;
            if (!optionnel && !v[c.id]) { messageFormulaire('Le champ « ' + c.label + ' » est obligatoire.', 'err'); $('f_' + c.id).focus(); return; }
        }
        if (v.password && v.password.length < 8) { messageFormulaire('Le mot de passe doit contenir au moins 8 caractères.', 'err'); return; }

        const corps = itemCourant ? Object.assign({ id: itemCourant.id }, v) : v;
        const bouton = $('formValider');
        bouton.disabled = true;
        try {
            const data = await api(itemCourant ? ent.update : ent.create, corps);
            if (data.success) {
                fermer('formModal');
                notifier(data.message || 'Enregistré.');
                await chargerOptions();
                await chargerEntite(ent);
            } else {
                messageFormulaire(data.message || 'L\'enregistrement a échoué.', 'err');
            }
        } catch (err) {
            if (err.message !== 'Session expirée') messageFormulaire('Erreur réseau. Vérifiez votre connexion et réessayez.', 'err');
        } finally { bouton.disabled = false; }
    }

    /* ---------- Suppression ---------- */
    let actionSuppression = null;

    function demanderSuppression(texte, avertissement, executer) {
        $('confirmTexte').textContent = texte;
        const av = $('confirmAvert');
        av.textContent = avertissement || '';
        av.hidden = !avertissement;
        $('confirmMessage').hidden = true;
        actionSuppression = executer;
        ouvrir('confirmModal');
    }

    async function confirmerSuppression() {
        if (!actionSuppression) return;
        const bouton = $('confirmValider');
        bouton.disabled = true;
        try {
            const data = await actionSuppression();
            if (data.success) {
                fermer('confirmModal');
                notifier(data.message || 'Supprimé.');
            } else {
                const box = $('confirmMessage');
                box.className = 'form-message is-err';
                box.textContent = data.message || 'La suppression a échoué.';
                box.hidden = false;
            }
        } catch (err) { /* session expirée */ }
        finally { bouton.disabled = false; }
    }

    function supprimerEntite(ent, item) {
        demanderSuppression(
            'Supprimer ' + ent.article + ' : ' + ent.nomAffiche(item) + ' ? Cette action est définitive.',
            ent.avertissement(item),
            async () => {
                const data = await api(ent.suppr, { id: item.id });
                if (data.success) { await chargerOptions(); await chargerEntite(ent); }
                return data;
            });
    }

    function brancherEntite(nom) {
        const ent = ENTITES[nom];
        ent.paginateur = new Paginateur(ent.pg, { taille: 10, onChange: () => rendreEntite(ent) });

        ent.filtres.forEach((id) => {
            $(id).addEventListener($(id).tagName === 'SELECT' ? 'change' : 'input', () => { ent.paginateur.reset(); rendreEntite(ent); });
        });
        document.querySelector('[data-reset="' + nom + '"]').addEventListener('click', () => {
            ent.filtres.forEach((id) => { $(id).value = ''; });
            ent.paginateur.reset();
            rendreEntite(ent);
        });
        document.querySelector('[data-ajouter="' + nom + '"]').addEventListener('click', () => ouvrirFormulaire(ent, null));

        $(ent.tbody).addEventListener('click', (e) => {
            const b = e.target.closest('button[data-act]');
            if (!b) return;
            const item = trouver(ent, b.dataset.id);
            if (!item) return;
            if (b.dataset.act === 'edit') ouvrirFormulaire(ent, item);
            else supprimerEntite(ent, item);
        });
    }

    /* ================= Supervision des réclamations ================= */
    let paginateurRecla = null;
    let reclaOuverte = null;

    async function chargerReclamations() {
        try {
            const data = await api('api/reclamations/get_filiere_reclamations.php');
            if (!Array.isArray(data)) { notifier((data && (data.error || data.message)) || 'Chargement impossible.', true); return; }
            etat.reclamations = data;
            rendreReclamations();
        } catch (e) { /* session expirée */ }
    }

    function reclamationsFiltrees() {
        const nom = norm($('filterNom').value.trim());
        const niveau = $('filterNiveau').value, statut = $('filterStatut').value, type = $('filterType').value;
        const debut = $('dateDebut').value ? new Date($('dateDebut').value + 'T00:00:00') : null;
        const fin = $('dateFin').value ? new Date($('dateFin').value + 'T23:59:59.999') : null;

        return etat.reclamations.filter((r) => {
            if (nom && !norm(r.nom + ' ' + r.prenom).includes(nom)) return false;
            if (niveau && r.niveau !== niveau) return false;
            if (statut && r.statut !== statut) return false;
            if (type && r.type !== type) return false;
            const d = horodatage(r.date_reclamation);
            if (debut && d < debut) return false;
            if (fin && d > fin) return false;
            return true;
        }).sort((a, b) => horodatage(a.date_reclamation) - horodatage(b.date_reclamation));
    }

    function rendreReclamations() {
        const liste = reclamationsFiltrees();
        const tbody = $('admin_table_body');
        const attente = liste.filter((r) => r.statut === 'EN_ATTENTE').length;
        $('stat_total').textContent = liste.length;
        $('stat_pending').textContent = attente;
        $('stat_done').textContent = liste.length - attente;

        const page = paginateurRecla.decouper(liste);
        if (!page.length) {
            tbody.innerHTML = '<tr><td colspan="8" class="cell-vide">Aucune réclamation</td></tr>';
            return;
        }
        tbody.innerHTML = page.map((r) => {
            const typeBadge = r.type === 'EXAMEN' ? '<span class="badge badge-purple">Examen</span>' : '<span class="badge badge-blue">Note</span>';
            const statBadge = r.statut === 'EN_ATTENTE' ? 'badge-warning' : r.statut === 'ACCEPTEE' ? 'badge-success' : 'badge-danger';
            return `<tr>
                <td class="cell-main" data-label="Étudiant"><strong>${esc(r.nom)} ${esc(r.prenom)}</strong></td>
                <td data-label="Niveau">${esc(r.niveau || '—')}</td>
                <td data-label="Matière"><span class="badge badge-blue">${esc(r.matiere)}</span></td>
                <td data-label="Professeur"><i class="fa-solid fa-user-tie" style="color:var(--blue-mid)"></i> M. ${esc(r.prof)}</td>
                <td data-label="Type">${typeBadge}</td>
                <td data-label="Date">${horodatage(r.date_reclamation).toLocaleDateString('fr-FR')}</td>
                <td data-label="Statut"><span class="badge ${statBadge}">${esc(r.statut)}</span></td>
                <td class="cell-action" data-label="Action"><div class="row-actions">
                    <button type="button" class="btn btn-primary btn-sm" data-act="voir" data-id="${r.id}"><i class="fa-solid fa-eye"></i> Voir</button>
                    <button type="button" class="btn btn-danger btn-sm" data-act="suppr" data-id="${r.id}" title="Supprimer" aria-label="Supprimer"><i class="fa-solid fa-trash"></i></button>
                </div></td></tr>`;
        }).join('');
    }

    function ouvrirReclamation(r) {
        reclaOuverte = r;
        $('mNom').textContent = r.nom + ' ' + r.prenom;
        $('mNiveau').textContent = r.niveau || '—';
        $('mMatiere').textContent = r.matiere;
        $('mProf').textContent = 'M. ' + r.prof;
        $('mType').textContent = r.type === 'EXAMEN' ? 'Examen' : 'Note / Moyenne';
        const classe = r.statut === 'EN_ATTENTE' ? 'badge-warning' : r.statut === 'ACCEPTEE' ? 'badge-success' : 'badge-danger';
        $('mStatut').innerHTML = `<span class="badge ${classe}">${esc(r.statut)}</span>`;
        $('mNoteActuelle').textContent = r.note_actuelle;
        $('mNoteReclamee').textContent = r.note_reclamee;
        $('mMotif').textContent = r.motif || '—';

        const pjZone = $('mPjZone'), pj = $('mPjContenu');
        pj.replaceChildren();
        if (r.fichiers) {
            pjZone.style.display = 'block';
            const ext = r.fichiers.split('.').pop().toLowerCase();
            const url = 'api/reclamations/fichier.php?f=' + encodeURIComponent(r.fichiers);
            if (['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(ext)) {
                const img = document.createElement('img');
                img.src = url; img.alt = 'Pièce jointe';
                img.style.cssText = 'max-width:100%;border-radius:8px;border:1px solid #eee;';
                pj.append(img);
            } else {
                const a = document.createElement('a');
                a.href = url; a.target = '_blank'; a.rel = 'noopener'; a.className = 'btn btn-ghost btn-sm';
                a.innerHTML = '<i class="fa-solid fa-file"></i> Voir le fichier';
                pj.append(a);
            }
        } else { pjZone.style.display = 'none'; }

        const rz = $('mRetourZone');
        if (r.retour_prof && r.retour_prof.trim()) { rz.style.display = 'block'; $('mRetour').textContent = r.retour_prof; }
        else { rz.style.display = 'none'; }
        ouvrir('adminModal');
    }

    function supprimerReclamation(r) {
        demanderSuppression(
            'Supprimer la réclamation de ' + r.nom + ' ' + r.prenom + ' (' + r.matiere + ') ? Cette action est définitive.',
            'La pièce jointe éventuelle sera aussi supprimée.',
            async () => {
                const data = await api('api/admin/delete_reclamation.php', { id: r.id });
                if (data.success) { fermer('adminModal'); await chargerReclamations(); }
                return data;
            });
    }

    function brancherSupervision() {
        paginateurRecla = new Paginateur('pgRecla', { taille: 10, onChange: rendreReclamations });
        remplirSelect($('filterNiveau'), 'Tous les niveaux', NIVEAUX);

        const filtrer = () => { paginateurRecla.reset(); rendreReclamations(); };
        $('filterNom').addEventListener('input', filtrer);
        ['filterNiveau', 'filterStatut', 'filterType', 'dateDebut', 'dateFin'].forEach((id) => $(id).addEventListener('change', filtrer));
        $('btnReset').addEventListener('click', () => {
            ['filterNom', 'filterNiveau', 'filterStatut', 'filterType', 'dateDebut', 'dateFin'].forEach((id) => { $(id).value = ''; });
            filtrer();
        });

        $('admin_table_body').addEventListener('click', (e) => {
            const b = e.target.closest('button[data-act]');
            if (!b) return;
            const r = etat.reclamations.find((x) => String(x.id) === b.dataset.id);
            if (!r) return;
            if (b.dataset.act === 'voir') ouvrirReclamation(r); else supprimerReclamation(r);
        });
        $('mSupprimer').addEventListener('click', () => { if (reclaOuverte) supprimerReclamation(reclaOuverte); });
    }

    /* ================= Démarrage ================= */
    document.addEventListener('DOMContentLoaded', () => {
        brancherSupervision();
        remplirSelect($('fEtNiveau'), 'Tous les niveaux', NIVEAUX);
        remplirSelect($('fPfNiveau'), 'Tous les niveaux', NIVEAUX);
        Object.keys(ENTITES).forEach(brancherEntite);

        // Fermeture des fenêtres : bouton, clic sur le fond, touche Échap
        document.querySelectorAll('[data-fermer]').forEach((b) => b.addEventListener('click', () => fermer(b.dataset.fermer)));
        document.querySelectorAll('.modal-overlay').forEach((o) => o.addEventListener('mousedown', (e) => { if (e.target === o) fermer(o.id); }));
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') document.querySelectorAll('.modal-overlay').forEach((o) => { o.style.display = 'none'; });
        });

        $('formEntite').addEventListener('submit', envoyerFormulaire);
        $('confirmValider').addEventListener('click', confirmerSuppression);

        window.addEventListener('hashchange', () => afficherVue(location.hash.slice(1)));
        chargerOptions().then(() => afficherVue(location.hash.slice(1)));
    });
})();
