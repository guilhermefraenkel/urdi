/*
 * Urdi · recados discretos no canto da tela, com ações opcionais ("desfazer") por alguns segundos.
 * Urdi.recado({ texto, gentil, celebrar, acoes: [{ rotulo, fazer }] })
 * Urdi.desfazer([auditoria_id, ...]) desfaz do mais novo para o mais antigo.
 */
(function () {
    'use strict';
    var Urdi = window.Urdi = window.Urdi || {};
    var DURACAO = 5000;
    var DURACAO_COM_ACAO = 10000;

    Urdi.recado = function (opcoes) {
        var lugar = document.getElementById('urdi-recados');
        if (!lugar || !opcoes.texto) { return null; }
        var acoes = opcoes.acoes || [];
        var caixa = document.createElement('div');
        caixa.className = 'urdi-recado' + (opcoes.gentil ? ' urdi-recado--gentil' : '') + (opcoes.celebrar ? ' urdi-recado--celebra' : '');
        var texto = document.createElement('span');
        texto.textContent = opcoes.texto;
        caixa.appendChild(texto);

        var espera = null;
        function fechar() { clearTimeout(espera); caixa.remove(); }
        function contar() {
            clearTimeout(espera);
            espera = setTimeout(fechar, acoes.length || opcoes.gentil ? DURACAO_COM_ACAO : DURACAO);
        }
        acoes.forEach(function (acao) {
            var botao = document.createElement('button');
            botao.type = 'button';
            botao.className = 'btn btn-sm btn-outline-secondary';
            botao.textContent = acao.rotulo;
            botao.addEventListener('click', function () { fechar(); acao.fazer(); });
            caixa.appendChild(botao);
        });
        var fecha = document.createElement('button');
        fecha.type = 'button';
        fecha.className = 'btn-close';
        fecha.setAttribute('aria-label', Urdi.t('geral.fechar'));
        fecha.addEventListener('click', fechar);
        caixa.appendChild(fecha);

        // Quem está lendo ou vai tocar no botão não perde o recado no meio.
        ['mouseenter', 'focusin'].forEach(function (ev) { caixa.addEventListener(ev, function () { clearTimeout(espera); }); });
        ['mouseleave', 'focusout'].forEach(function (ev) { caixa.addEventListener(ev, contar); });
        while (lugar.children.length > 2) { lugar.firstChild.remove(); }
        lugar.appendChild(caixa);
        contar();
        return caixa;
    };

    Urdi.recadoDeErro = function (erro) {
        Urdi.recado({ texto: (erro && erro.mensagem) || Urdi.t('geral.sem_conexao'), gentil: true });
    };

    Urdi.desfazer = function (ids) {
        return ids.slice().reverse().reduce(function (antes, id) {
            return antes.then(function () { return Urdi.api('POST', '/app/v1/desfazer', { auditoria_id: id }); });
        }, Promise.resolve()).then(function () {
            Urdi.recado({ texto: Urdi.t('geral.desfeito') });
            return Urdi.recarregar();
        }).catch(Urdi.recadoDeErro);
    };
})();
