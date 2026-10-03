// Pagination d'affichage partagée (admin, professeur, étudiant).
// Usage :
//   const pg = new Paginateur('pagination', { taille: 10, onChange: rendre });
//   const page = pg.decouper(listeFiltree);   // renvoie uniquement les lignes de la page courante
//   pg.reset();                               // à appeler quand un filtre change
(function () {
    'use strict';

    const TAILLES = [10, 25, 50, 100];

    function Paginateur(idConteneur, options) {
        options = options || {};
        this.el = document.getElementById(idConteneur);
        this.taille = options.taille || 10;
        this.onChange = options.onChange || function () {};
        this.courante = 1;
    }

    Paginateur.prototype.reset = function () { this.courante = 1; };

    Paginateur.prototype.decouper = function (liste) {
        const total = liste.length;
        const pages = Math.max(1, Math.ceil(total / this.taille));
        if (this.courante > pages) this.courante = pages;
        const debut = (this.courante - 1) * this.taille;
        this.dessiner(total, pages, debut);
        return liste.slice(debut, debut + this.taille);
    };

    Paginateur.prototype.aller = function (page) {
        this.courante = page;
        this.onChange();
    };

    // 1 … 4 5 [6] 7 8 … 20
    function numeros(courante, pages) {
        const out = [];
        for (let p = 1; p <= pages; p++) {
            if (p === 1 || p === pages || Math.abs(p - courante) <= 1) out.push(p);
            else if (out[out.length - 1] !== '…') out.push('…');
        }
        return out;
    }

    Paginateur.prototype.dessiner = function (total, pages, debut) {
        const el = this.el;
        if (!el) return;
        el.replaceChildren();
        el.hidden = total === 0;
        if (total === 0) return;

        const self = this;
        const info = document.createElement('div');
        info.className = 'pagination-info';
        info.textContent = (debut + 1) + '–' + Math.min(debut + this.taille, total) + ' sur ' + total;

        const nav = document.createElement('div');
        nav.className = 'pagination-pages';

        const bouton = (contenu, page, opts) => {
            opts = opts || {};
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn-page' + (opts.actif ? ' active' : '');
            if (opts.label) b.setAttribute('aria-label', opts.label);
            if (opts.actif) b.setAttribute('aria-current', 'page');
            if (typeof contenu === 'string') b.textContent = contenu; else b.append(contenu);
            b.disabled = !!opts.desactive;
            if (!opts.desactive && !opts.actif) b.addEventListener('click', () => self.aller(page));
            return b;
        };
        const icone = (classe) => { const i = document.createElement('i'); i.className = classe; return i; };

        nav.append(bouton(icone('fa-solid fa-chevron-left'), this.courante - 1,
            { label: 'Page précédente', desactive: this.courante === 1 }));
        numeros(this.courante, pages).forEach((n) => {
            if (n === '…') {
                const s = document.createElement('span');
                s.className = 'pagination-ellipsis';
                s.textContent = '…';
                nav.append(s);
            } else {
                nav.append(bouton(String(n), n, { actif: n === this.courante, label: 'Page ' + n }));
            }
        });
        nav.append(bouton(icone('fa-solid fa-chevron-right'), this.courante + 1,
            { label: 'Page suivante', desactive: this.courante === pages }));

        const taille = document.createElement('label');
        taille.className = 'pagination-taille';
        taille.append('Par page ');
        const sel = document.createElement('select');
        TAILLES.forEach((t) => sel.append(new Option(String(t), String(t))));
        sel.value = String(this.taille);
        sel.addEventListener('change', () => {
            self.taille = parseInt(sel.value, 10);
            self.courante = 1;
            self.onChange();
        });
        taille.append(sel);

        el.append(info, nav, taille);
    };

    window.Paginateur = Paginateur;
})();
