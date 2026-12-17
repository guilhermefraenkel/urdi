/*
 * Urdi · Huginn, a captura rápida: um campo e Enter, em qualquer tela (botão flutuante ou Alt+Shift+H).
 * Na v1 só captura: Fuga com um bloco em execução, ROE fora dele (quem decide é o servidor).
 * Preparado para a v3: Urdi.huginn.enviar recebe o texto e pode ser trocado por um "pedido à Urdi".
 */
(function () {
    'use strict';
    var Urdi = window.Urdi = window.Urdi || {};

    Urdi.huginn = {
        enviar: function (texto, chave) {
            return Urdi.api('POST', '/app/v1/pomodoro/capturar', { texto: texto }, { idempotencia: chave });
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        var caixa = document.getElementById('urdi-huginn');
        if (!caixa) { return; }
        var form = caixa.querySelector('form');
        var campo = caixa.querySelector('input');
        var chave = null;
        var enviando = false;

        function abrir() { if (!caixa.open) { caixa.showModal(); campo.focus(); } }

        document.querySelector('[data-abrir-huginn]').addEventListener('click', abrir);
        caixa.querySelector('[data-fechar]').addEventListener('click', function () { caixa.close(); });
        caixa.addEventListener('click', function (ev) { if (ev.target === caixa) { caixa.close(); } });
        document.addEventListener('keydown', function (ev) {
            if (ev.altKey && ev.shiftKey && ev.code === 'KeyH') { ev.preventDefault(); abrir(); }
        });

        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var texto = campo.value.trim();
            if (texto === '' || enviando) { return; }
            enviando = true;
            chave = chave || Urdi.novaChave();
            Urdi.pronto.then(function () { return Urdi.huginn.enviar(texto, chave); }).then(function (r) {
                chave = null;
                campo.value = '';
                caixa.close();
                Urdi.recado({
                    texto: Urdi.t(r.dados.lugar === 'roe' ? 'huginn.guardada_no_roe' : 'huginn.guardada_como_fuga'),
                    acoes: [{ rotulo: Urdi.t('geral.desfazer'), fazer: function () { Urdi.desfazer([r.auditoria_id]); } }]
                });
                // Nas telas que mostram ações, a captura aparece logo; nas outras nada muda de lugar.
                return document.querySelector('[data-mostra-acoes]') ? Urdi.recarregar() : null;
            }).catch(function (erro) {
                if (erro && erro.status) { chave = null; }
                caixa.close(); // o texto continua no campo
                Urdi.recadoDeErro(erro);
            }).then(function () { enviando = false; });
        });
    });
})();
