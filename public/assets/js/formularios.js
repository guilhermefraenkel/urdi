/*
 * Urdi · formulários das telas que falam com a API das telas (/app/v1), sem trocar de página.
 *
 * <form method="post" data-api="/app/v1/..." [data-metodo="PATCH"] [data-ir="/destino"]
 *       [data-recado="texto"] [data-desfazer] [data-celebrar] [data-foco="id"]>
 * Campos: o nome vira a chave do corpo ("acoes[]" é lista; "atividades[0][texto]" é caminho).
 * data-tipo: numero | booleano | linhas (uma por linha) | vetor ("uc:7") | nulo (vazio = null) | opcional (vazio = não vai).
 * data-sem-vazios="atividades": tira da lista as entradas sem texto.
 * Depois de gravar, o conteúdo da página é buscado de novo e trocado no lugar (Urdi.recarregar).
 */
(function () {
    'use strict';
    var Urdi = window.Urdi = window.Urdi || {};

    function valorDe(campo) {
        var tipo = campo.getAttribute('data-tipo');
        var v = campo.value;
        if (tipo === 'booleano') { return campo.type === 'checkbox' ? campo.checked : v === '1'; }
        if (tipo === 'numero') { return v === '' ? null : Number(v); }
        if (tipo === 'nulo') { return v === '' ? null : v; }
        if (tipo === 'opcional') { return v === '' ? undefined : v; }
        if (tipo === 'linhas') { return v.split('\n').map(function (l) { return l.trim(); }).filter(Boolean); }
        if (tipo === 'vetor') { var p = v.split(':'); return { tipo: p[0], id: Number(p[1]) }; }
        return v;
    }

    function guardar(corpo, nome, valor) {
        var partes = nome.replace(/\]/g, '').split('[');
        var alvo = corpo;
        for (var i = 0; i < partes.length - 1; i++) {
            var lista = partes[i + 1] === '' || /^\d+$/.test(partes[i + 1]);
            if (alvo[partes[i]] === undefined) { alvo[partes[i]] = lista ? [] : {}; }
            alvo = alvo[partes[i]];
        }
        var ultima = partes[partes.length - 1];
        if (ultima === '') { alvo.push(valor); } else { alvo[ultima] = valor; }
    }

    function corpoDe(form, botao) {
        var corpo = {};
        // Listas sem nada marcado também valem: "nenhum" é uma resposta.
        (form.getAttribute('data-listas') || '').split(' ').filter(Boolean).forEach(function (nome) { corpo[nome] = []; });
        Array.prototype.forEach.call(form.elements, function (campo) {
            if (!campo.name || campo.disabled || campo.type === 'submit' || campo.type === 'button') { return; }
            if (campo.type === 'radio' && !campo.checked) { return; }
            if (campo.type === 'checkbox' && !campo.checked && campo.getAttribute('data-tipo') !== 'booleano') { return; }
            var valor = valorDe(campo);
            if (valor !== undefined) { guardar(corpo, campo.name, valor); }
        });
        if (botao && botao.name) { guardar(corpo, botao.name, valorDe(botao)); }
        var lista = form.getAttribute('data-sem-vazios');
        if (lista && Array.isArray(corpo[lista])) {
            corpo[lista] = corpo[lista].filter(function (e) { return e && String(e.texto || '').trim() !== ''; });
        }
        return corpo;
    }

    /** Busca a página de novo e troca só o conteúdo, sem perder o lugar de quem está usando. */
    Urdi.recarregar = function (foco, enviado) {
        var abertos = Array.prototype.map.call(document.querySelectorAll('#conteudo details[open][id]'), function (d) { return d.id; });
        return fetch(location.href, { credentials: 'same-origin', headers: { Accept: 'text/html' } }).then(function (r) {
            if (r.redirected || !r.ok) { location.assign(r.redirected ? r.url : location.href); return null; }
            return r.text();
        }).then(function (html) {
            if (html === null) { return; }
            var novo = new DOMParser().parseFromString(html, 'text/html');
            var conteudo = document.getElementById('conteudo');
            // O que foi escrito em outro campo e ainda não foi enviado continua lá.
            var escritos = Array.prototype.filter.call(conteudo.querySelectorAll('input[type="text"][id], textarea[id]'), function (c) {
                return c.value !== c.defaultValue && c.form !== enviado;
            }).map(function (c) { return [c.id, c.value]; });
            conteudo.innerHTML = novo.getElementById('conteudo').innerHTML;
            document.title = novo.title;
            var ajuda = document.querySelector('[data-ajuda-da-tela]');
            var ajudaNova = novo.querySelector('[data-ajuda-da-tela]');
            if (ajuda && ajudaNova) { ajuda.setAttribute('data-ajuda', ajudaNova.getAttribute('data-ajuda')); }
            escritos.forEach(function (e) { var c = document.getElementById(e[0]); if (c) { c.value = e[1]; } });
            abertos.forEach(function (id) { var d = document.getElementById(id); if (d) { d.open = true; } });
            if (Urdi.titulos) { Urdi.titulos.iniciar(conteudo); }
            var alvo = (foco && document.getElementById(foco)) || conteudo;
            alvo.focus({ preventScroll: true });
            document.dispatchEvent(new CustomEvent('urdi:recarregado'));
        });
    };

    function botoesDoAviso(aviso) {
        if (aviso.codigo !== 'concluir_mae') { return []; }
        return [{
            rotulo: Urdi.t('pomodoro.acao.concluir_mae'),
            fazer: function () {
                Urdi.api('POST', '/app/v1/pomodoro/acoes/' + aviso.acao_id + '/concluir-mae', {}).then(function (r) {
                    contarResultado(r, null);
                    return Urdi.recarregar();
                }).catch(Urdi.recadoDeErro);
            }
        }];
    }

    /** Os recados de uma gravação: o do formulário (com "desfazer") e os avisos do servidor. */
    function contarResultado(resposta, form) {
        var ids = resposta.auditoria_ids || (resposta.auditoria_id ? [resposta.auditoria_id] : []);
        if (form && form.getAttribute('data-recado') && ids.length) {
            Urdi.recado({
                texto: form.getAttribute('data-recado'),
                celebrar: form.hasAttribute('data-celebrar') && Urdi.config.celebracao,
                acoes: form.hasAttribute('data-desfazer')
                    ? [{ rotulo: Urdi.t('geral.desfazer'), fazer: function () { Urdi.desfazer(ids); } }] : []
            });
        }
        (resposta.avisos || []).forEach(function (aviso) {
            Urdi.recado({ texto: aviso.mensagem, acoes: botoesDoAviso(aviso) });
        });
    }

    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (!form.hasAttribute || !form.hasAttribute('data-api')) { return; }
        ev.preventDefault();
        if (form.getAttribute('aria-busy') === 'true') { return; }
        form.setAttribute('aria-busy', 'true');
        // A chave só muda depois de uma resposta: repetir por falha de rede não grava duas vezes.
        form.urdiChave = form.urdiChave || Urdi.novaChave();
        Urdi.pronto.then(function () {
            return Urdi.api(form.getAttribute('data-metodo') || 'POST', form.getAttribute('data-api'), corpoDe(form, ev.submitter), { idempotencia: form.urdiChave });
        }).then(function (resposta) {
            form.urdiChave = null;
            if (form.getAttribute('data-ir')) { location.assign(form.getAttribute('data-ir')); return null; }
            contarResultado(resposta, form);
            var gaveta = form.closest('details');
            if (gaveta) { gaveta.open = false; }
            return Urdi.recarregar(form.getAttribute('data-foco'), form);
        }).catch(function (erro) {
            if (erro && erro.status) { form.urdiChave = null; }
            Urdi.recadoDeErro(erro);
        }).then(function () { form.removeAttribute('aria-busy'); });
    });
})();
