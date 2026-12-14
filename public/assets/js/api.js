/*
 * Urdi · chamadas à API /api/v1 pelas telas: sessão (cookie) + token CSRF no cabeçalho.
 * Erros chegam como { codigo, mensagem } (mensagem já traduzida pelo servidor).
 */
(function () {
    'use strict';
    var Urdi = window.Urdi = window.Urdi || {};

    function tokenCsrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    Urdi.api = function (metodo, caminho, corpo, opcoes) {
        opcoes = opcoes || {};
        var cabecalhos = { Accept: 'application/json' };
        if (opcoes.semCsrf !== true) { cabecalhos['X-CSRF-Token'] = tokenCsrf(); }
        if (corpo !== undefined && corpo !== null) { cabecalhos['Content-Type'] = 'application/json'; }
        if (opcoes.idempotencia) { cabecalhos['Idempotency-Key'] = opcoes.idempotencia; }
        return fetch(caminho, {
            method: metodo,
            credentials: 'same-origin',
            headers: cabecalhos,
            body: corpo !== undefined && corpo !== null ? JSON.stringify(corpo) : undefined
        }).then(function (resposta) {
            return resposta.text().then(function (texto) {
                var dados = texto ? JSON.parse(texto) : null;
                if (!resposta.ok) {
                    var erro = (dados && dados.erro) || { codigo: 'erro_interno', mensagem: '' };
                    erro.status = resposta.status;
                    throw erro;
                }
                return dados;
            });
        });
    };

    /** Chave nova para Idempotency-Key (uma por intenção de criar algo). */
    Urdi.novaChave = function () {
        if (window.crypto && crypto.randomUUID) { return crypto.randomUUID(); }
        return String(Date.now()) + Math.random().toString(16).slice(2);
    };
})();
