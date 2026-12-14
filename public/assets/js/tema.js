/* Urdi · tema claro/escuro: segue o sistema ou a escolha da pessoa (data-tema = sistema | claro | escuro). */
(function () {
    'use strict';
    var raiz = document.documentElement;
    var consulta = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    function aplicar() {
        var tema = raiz.getAttribute('data-tema') || 'sistema';
        var escuro = tema === 'escuro' || (tema === 'sistema' && consulta && consulta.matches);
        raiz.setAttribute('data-bs-theme', escuro ? 'dark' : 'light');
    }
    aplicar();
    if (consulta && consulta.addEventListener) { consulta.addEventListener('change', aplicar); }
})();
