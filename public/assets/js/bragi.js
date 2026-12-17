/*
 * Urdi · Bragi, a ajuda: o painel com a ficha da tela ("?") ou de um conceito ("i"), a busca
 * e a dica da primeira visita. Qualquer elemento com data-ajuda="chave" abre a ficha.
 */
(function () {
    'use strict';
    var Urdi = window.Urdi = window.Urdi || {};

    document.addEventListener('DOMContentLoaded', function () {
        var painel = document.getElementById('urdi-bragi');
        if (!painel) { return; }
        var corpo = painel.querySelector('[data-ficha]');
        var busca = painel.querySelector('form');

        function el(nome, texto, classe) {
            var e = document.createElement(nome);
            if (texto) { e.textContent = texto; }
            if (classe) { e.className = classe; }
            return e;
        }

        function lista(titulo, fichas) {
            corpo.appendChild(el('h3', titulo, 'h6 mt-4'));
            var ul = el('ul', null, 'list-unstyled');
            fichas.forEach(function (f) {
                var li = el('li', null, 'mb-2');
                var b = el('button', f.titulo, 'btn btn-link p-0 text-start');
                b.type = 'button';
                b.setAttribute('data-ajuda', f.chave);
                li.appendChild(b);
                if (f.resumo) { li.appendChild(el('div', f.resumo, 'small text-body-secondary')); }
                ul.appendChild(li);
            });
            corpo.appendChild(ul);
        }

        function mostrar(ficha) {
            corpo.textContent = '';
            corpo.appendChild(el('h2', ficha.titulo, 'h5'));
            corpo.appendChild(el('p', ficha.resumo, 'fw-semibold'));
            var texto = el('div');
            texto.innerHTML = ficha.html; // montado e escapado pelo servidor (Fichas::paraHtml)
            corpo.appendChild(texto);
            if (ficha.exemplo) {
                var exemplo = el('div', null, 'urdi-exemplo');
                exemplo.appendChild(el('strong', Urdi.t('ajuda.exemplo')));
                exemplo.appendChild(el('p', ficha.exemplo, 'mb-0'));
                corpo.appendChild(exemplo);
            }
            if (ficha.relacionadas.length) { lista(Urdi.t('ajuda.relacionadas'), ficha.relacionadas); }
            corpo.scrollTop = 0;
        }

        function abrir() {
            // No celular, folha de baixo; no computador, painel ao lado.
            var estreito = window.matchMedia('(max-width: 575.98px)').matches;
            painel.classList.toggle('offcanvas-bottom', estreito);
            painel.classList.toggle('offcanvas-end', !estreito);
            bootstrap.Offcanvas.getOrCreateInstance(painel, { scroll: true }).show();
        }

        document.addEventListener('click', function (ev) {
            var alvo = ev.target.closest ? ev.target.closest('[data-ajuda]') : null;
            if (!alvo) { return; }
            ev.preventDefault();
            Urdi.pronto.then(function () {
                return Urdi.api('GET', '/app/v1/ajuda/' + encodeURIComponent(alvo.getAttribute('data-ajuda')));
            }).then(function (r) { mostrar(r.dados); abrir(); }).catch(Urdi.recadoDeErro);
        });

        busca.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var q = busca.elements.q.value.trim();
            if (q === '') { return; }
            Urdi.api('GET', '/app/v1/ajuda?q=' + encodeURIComponent(q)).then(function (r) {
                corpo.textContent = '';
                if (r.dados.length) { lista(Urdi.t('ajuda.encontradas'), r.dados); } else { corpo.appendChild(el('p', Urdi.t('ajuda.nada_encontrado'))); }
            }).catch(Urdi.recadoDeErro);
        });

        // Dica da primeira visita: aparecer já conta como vista. Ela não volta, mesmo sem dispensar.
        var dica = document.querySelector('[data-dica]');
        if (dica) {
            Urdi.api('POST', '/app/v1/ajuda/' + encodeURIComponent(dica.getAttribute('data-dica')) + '/vista', {}).catch(function () {});
            dica.querySelector('[data-dispensar]').addEventListener('click', function () {
                dica.remove();
                document.getElementById('conteudo').focus({ preventScroll: true });
            });
        }
    });
})();
