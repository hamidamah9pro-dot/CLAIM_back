// Navigation entre les pages de l'admin + formulaires de création
(function () {
    'use strict';

    const $ = (id) => document.getElementById(id);

    const NIVEAUX = [['L1', 'Licence 1'], ['L2', 'Licence 2'], ['L3', 'Licence 3'],
                     ['BTS1', 'BTS 1'], ['BTS2', 'BTS 2'], ['M1', 'Master 1'], ['M2', 'Master 2']];

    const VUES = {
        supervision: { titre: 'Supervision Admin',     sous: 'Gestion de toutes les réclamations' },
        etudiant:    { titre: 'Créer un étudiant',     sous: 'Ajoutez un étudiant à une filière' },
        prof:        { titre: 'Créer un professeur',   sous: 'Créez son compte et rattachez-le à une matière' },
        filiere:     { titre: 'Créer une filière',     sous: 'Ajoutez une filière à l\'établissement' },
        matiere:     { titre: 'Créer une matière',     sous: 'Ajoutez une matière à une filière' }
    };

    let options = { filieres: [], matieres: [], admin_filiere_id: null };

    /* ---------- Navigation ---------- */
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
    }
    window.addEventListener('hashchange', () => afficherVue(location.hash.slice(1)));

    /* ---------- Listes déroulantes ---------- */
    function remplirNiveaux() {
        ['etNiveau', 'pfNiveau'].forEach((id) => {
            const sel = $(id);
            sel.replaceChildren(new Option('Choisir un niveau', ''));
            NIVEAUX.forEach(([v, l]) => sel.append(new Option(l, v)));
        });
    }

    function remplirFilieres() {
        ['etFiliere', 'pfFiliere', 'mtFiliere'].forEach((id) => {
            const sel = $(id);
            const precedent = sel.value || (options.admin_filiere_id != null ? String(options.admin_filiere_id) : '');
            sel.replaceChildren(new Option('Choisir une filière', ''));
            options.filieres.forEach((f) => sel.append(new Option(f.nom, String(f.id))));
            sel.value = options.filieres.some((f) => String(f.id) === precedent) ? precedent : '';
        });
        remplirMatieres();
    }

    function remplirMatieres() {
        const sel = $('pfMatiere');
        const filiere = $('pfFiliere').value;
        const precedent = sel.value;
        sel.replaceChildren();
        if (!filiere) {
            sel.append(new Option('Choisissez d\'abord une filière', ''));
            sel.disabled = true;
            return;
        }
        const liste = options.matieres.filter((m) => String(m.filiere_id) === filiere);
        if (!liste.length) {
            sel.append(new Option('Aucune matière dans cette filière', ''));
            sel.disabled = true;
            return;
        }
        sel.disabled = false;
        sel.append(new Option('Choisir une matière', ''));
        liste.forEach((m) => sel.append(new Option(m.nom, String(m.id))));
        if (liste.some((m) => String(m.id) === precedent)) sel.value = precedent;
    }

    async function chargerOptions() {
        try {
            const res = await fetch('api/admin/options.php', { credentials: 'include' });
            if (res.status === 403) { location.href = 'login_admin.html'; return; }
            const data = await res.json();
            if (!data.success) return;
            options = { filieres: data.filieres, matieres: data.matieres, admin_filiere_id: data.admin_filiere_id };
            remplirFilieres();
        } catch (err) { console.error(err); }
    }

    /* ---------- Envoi des formulaires ---------- */
    function message(form, texte, type) {
        const box = form.querySelector('.form-message');
        box.className = 'form-message is-' + type;
        box.textContent = texte;
        box.hidden = false;
    }

    function effacerMessage(form) {
        form.querySelector('.form-message').hidden = true;
    }

    // lire() renvoie les données à envoyer (ou null si la saisie est incomplète)
    // apres() est appelé uniquement si la création a réussi
    function lierFormulaire(idForm, endpoint, lire, apres) {
        const form = $(idForm);
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            effacerMessage(form);
            const donnees = lire(form);
            if (donnees === null) return;

            const bouton = form.querySelector('button[type="submit"]');
            bouton.disabled = true;
            try {
                const res = await fetch(endpoint, {
                    method: 'POST',
                    credentials: 'include',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(donnees)
                });
                if (res.status === 403) {
                    alert('Session expirée');
                    location.href = 'login_admin.html';
                    return;
                }
                const data = await res.json();
                if (data.success) {
                    message(form, data.message, 'ok');
                    apres(form);
                } else {
                    message(form, data.message || 'La création a échoué.', 'err');
                }
            } catch (err) {
                message(form, 'Erreur réseau. Vérifiez votre connexion et réessayez.', 'err');
            } finally {
                bouton.disabled = false;
            }
        });
    }

    const val = (id) => $(id).value.trim();

    function viderChamps(ids, focusId) {
        ids.forEach((id) => { $(id).value = ''; });
        $(focusId).focus();
    }

    function initialiserFormulaires() {
        lierFormulaire('formEtudiant', 'api/admin/create_etudiant.php',
            () => ({
                nom: val('etNom'), prenom: val('etPrenom'), matricule: val('etMatricule'),
                email: val('etEmail'), niveau: val('etNiveau'), filiere_id: val('etFiliere')
            }),
            () => viderChamps(['etNom', 'etPrenom', 'etMatricule', 'etEmail'], 'etNom'));

        lierFormulaire('formProf', 'api/admin/create_prof.php',
            (form) => {
                if (!val('pfMatiere')) {
                    message(form, 'Choisissez une matière. Si la liste est vide, créez d\'abord la matière.', 'err');
                    return null;
                }
                return {
                    nom: val('pfNom'), prenom: val('pfPrenom'), email: val('pfEmail'),
                    password: $('pfPass').value, niveau: val('pfNiveau'),
                    filiere_id: val('pfFiliere'), matiere_id: val('pfMatiere')
                };
            },
            () => {
                viderChamps(['pfNom', 'pfPrenom', 'pfEmail', 'pfPass'], 'pfNom');
                definirVisibiliteMotDePasse(false);
            });

        lierFormulaire('formFiliere', 'api/admin/create_filiere.php',
            () => ({ nom: val('flNom') }),
            () => { viderChamps(['flNom'], 'flNom'); chargerOptions(); });

        lierFormulaire('formMatiere', 'api/admin/create_matiere.php',
            () => ({ nom: val('mtNom'), filiere_id: val('mtFiliere') }),
            () => { viderChamps(['mtNom'], 'mtNom'); chargerOptions(); });

        $('pfFiliere').addEventListener('change', remplirMatieres);
    }

    /* ---------- Mot de passe du professeur ---------- */
    function definirVisibiliteMotDePasse(visible) {
        const champ = $('pfPass');
        const bouton = $('pfVoir');
        champ.type = visible ? 'text' : 'password';
        bouton.setAttribute('aria-pressed', String(visible));
        bouton.setAttribute('aria-label', visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
        bouton.querySelector('i').className = visible ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
    }

    function genererMotDePasse() {
        // Sans caractères ambigus (0/O, 1/l/I) pour pouvoir le dicter ou le recopier
        const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        const tirage = new Uint32Array(12);
        crypto.getRandomValues(tirage);
        let mdp = '';
        tirage.forEach((n) => { mdp += alphabet[n % alphabet.length]; });
        $('pfPass').value = mdp;
        definirVisibiliteMotDePasse(true);
    }

    /* ---------- Démarrage ---------- */
    document.addEventListener('DOMContentLoaded', () => {
        remplirNiveaux();
        initialiserFormulaires();
        $('pfVoir').addEventListener('click', () => definirVisibiliteMotDePasse($('pfPass').type === 'password'));
        $('pfGenerer').addEventListener('click', genererMotDePasse);
        afficherVue(location.hash.slice(1));
        chargerOptions();
    });
})();
