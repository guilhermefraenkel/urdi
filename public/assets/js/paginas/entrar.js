/* Urdi · entrar: o campo do código aceita só dígitos (colar "123 456" também funciona). */
(function () {
    'use strict';
    var campo = document.getElementById('codigo');
    if (!campo) { return; }
    campo.addEventListener('input', function () {
        var limpo = campo.value.replace(/\D/g, '');
        if (limpo !== campo.value) { campo.value = limpo; }
    });
})();
