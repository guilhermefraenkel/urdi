/* Urdi · Fase 1: demonstração do esqueleto (data pelo JavaScript e proteção CSRF). */
(function () {
    'use strict';
    Urdi.pronto.then(function () {
        var data = document.getElementById('data-js');
        if (data) { data.textContent = Urdi.formato.dataHora(data.getAttribute('data-momento')); }

        var resultado = document.getElementById('csrf-resultado');
        function mostrar(promessa) {
            promessa.then(function (r) { resultado.textContent = r.mensagem; })
                .catch(function (e) { resultado.textContent = e.mensagem + ' (' + e.codigo + ')'; });
        }
        var comToken = document.getElementById('csrf-js');
        var semToken = document.getElementById('csrf-sem');
        if (comToken) { comToken.addEventListener('click', function () { mostrar(Urdi.api('POST', '/dev/eco', {})); }); }
        if (semToken) { semToken.addEventListener('click', function () { mostrar(Urdi.api('POST', '/dev/eco', {}, { semCsrf: true })); }); }
    });
})();
