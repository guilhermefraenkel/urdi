/* Urdi · página inicial provisória: copiar o link do convite. */
(function () {
    'use strict';
    document.querySelectorAll('[data-copiar]').forEach(function (botao) {
        botao.addEventListener('click', function () {
            var campo = document.getElementById(botao.getAttribute('data-copiar'));
            if (!campo) { return; }
            var mostrar = function () {
                var original = botao.textContent;
                botao.textContent = botao.getAttribute('data-copiado');
                setTimeout(function () { botao.textContent = original; }, 2000);
            };
            if (navigator.clipboard) {
                navigator.clipboard.writeText(campo.value).then(mostrar);
            } else {
                campo.select();
                document.execCommand('copy');
                mostrar();
            }
        });
    });
})();
