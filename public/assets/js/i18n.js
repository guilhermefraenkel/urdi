/*
 * Urdi · traduções no navegador. Usa o mesmo catálogo do servidor (lang/{idioma}),
 * entregue por /i18n/{idioma}.json, com pt-BR como reserva já aplicada.
 * Urdi.t(chave, parametros) entende {nome} e os blocos ICU plural e select.
 * Urdi.formato.dataHora / numero seguem a língua e o fuso da pessoa.
 */
(function () {
    'use strict';
    var Urdi = window.Urdi = window.Urdi || {};
    var elemento = document.getElementById('urdi-config');
    var config = Urdi.config = elemento ? JSON.parse(elemento.textContent) : { idioma: 'pt-BR', locale: 'pt-BR', fuso: 'UTC', modoNomes: 'both' };
    var catalogo = {};

    Urdi.pronto = (config.i18nUrl
        ? fetch(config.i18nUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (dados) { catalogo = dados.mensagens || {}; })
        : Promise.resolve()
    ).then(function () {
        document.dispatchEvent(new CustomEvent('urdi:pronto'));
        return Urdi;
    });

    Urdi.existe = function (chave) { return Object.prototype.hasOwnProperty.call(catalogo, chave); };

    Urdi.t = function (chave, parametros) {
        if (!Urdi.existe(chave)) {
            if (window.console) { console.warn('[urdi] chave sem tradução: ' + chave); }
            return chave;
        }
        return formatar(catalogo[chave], parametros || {});
    };

    // ---- formato ICU (subconjunto): {nome}, {n, plural, one {...} other {...}}, {x, select, a {...} other {...}} ----
    function formatar(mensagem, p) {
        var saida = '';
        var i = 0;
        while (i < mensagem.length) {
            var c = mensagem.charAt(i);
            if (c === '{') {
                var fim = fechamento(mensagem, i);
                saida += bloco(mensagem.slice(i + 1, fim), p);
                i = fim + 1;
            } else {
                saida += c;
                i++;
            }
        }
        return saida;
    }

    function fechamento(texto, inicio) {
        var nivel = 0;
        for (var i = inicio; i < texto.length; i++) {
            if (texto.charAt(i) === '{') { nivel++; }
            if (texto.charAt(i) === '}') { nivel--; if (nivel === 0) { return i; } }
        }
        return texto.length - 1;
    }

    function bloco(conteudo, p) {
        var partes = conteudo.split(',');
        var nome = partes[0].trim();
        if (partes.length < 3) {
            var valor = p[nome];
            if (typeof valor === 'number') { return Urdi.formato.numero(valor); }
            return valor === undefined ? '{' + nome + '}' : String(valor);
        }
        var tipo = partes[1].trim();
        var opcoesTexto = conteudo.slice(conteudo.indexOf(',', conteudo.indexOf(',') + 1) + 1);
        var opcoes = {};
        var re = /\s*(=?[\w-]+)\s*\{/g;
        var m;
        while ((m = re.exec(opcoesTexto)) !== null) {
            var abre = m.index + m[0].length - 1;
            var fecha = fechamento(opcoesTexto, abre);
            opcoes[m[1]] = opcoesTexto.slice(abre + 1, fecha);
            re.lastIndex = fecha + 1;
        }
        var v = p[nome];
        var escolhido;
        if (tipo === 'plural') {
            escolhido = opcoes['=' + v];
            if (escolhido === undefined) {
                var categoria = new Intl.PluralRules(config.locale).select(Number(v));
                escolhido = opcoes[categoria] !== undefined ? opcoes[categoria] : opcoes.other;
            }
            return formatar((escolhido || '').replace(/#/g, Urdi.formato.numero(Number(v))), p);
        }
        escolhido = opcoes[String(v)] !== undefined ? opcoes[String(v)] : opcoes.other;
        return formatar(escolhido || '', p);
    }

    Urdi.formato = {
        dataHora: function (momento, opcoes) {
            var data = momento instanceof Date ? momento : new Date(momento);
            return new Intl.DateTimeFormat(config.locale, Object.assign({ dateStyle: 'full', timeStyle: 'short', timeZone: config.fuso }, opcoes || {})).format(data);
        },
        numero: function (valor, casas) {
            var o = casas === undefined ? {} : { minimumFractionDigits: casas, maximumFractionDigits: casas };
            return new Intl.NumberFormat(config.locale, o).format(valor);
        }
    };
})();
