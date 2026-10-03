// Menu latéral coulissant (mobile) – partagé par admin.html et prof.html
(function () {
    var sidebar  = document.getElementById('sidebar');
    var backdrop = document.getElementById('sidebarBackdrop');
    var btn      = document.getElementById('menuToggle');
    if (!sidebar || !backdrop || !btn) return;

    function setOpen(open) {
        sidebar.classList.toggle('open', open);
        backdrop.classList.toggle('show', open);
        document.body.classList.toggle('nav-open', open);
        btn.setAttribute('aria-expanded', String(open));
        btn.setAttribute('aria-label', open ? 'Fermer le menu' : 'Ouvrir le menu');
    }

    btn.addEventListener('click', function () { setOpen(!sidebar.classList.contains('open')); });
    backdrop.addEventListener('click', function () { setOpen(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
    sidebar.addEventListener('click', function (e) { if (e.target.closest('a')) setOpen(false); });
    window.matchMedia('(min-width: 769px)').addEventListener('change', function (e) { if (e.matches) setOpen(false); });
})();
