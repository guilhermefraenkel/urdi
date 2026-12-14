/*
 * Urdi · componente único de títulos, lado do navegador.
 * Segue as mesmas regras de app/Suporte/Idioma/Titulos.php:
 *  both:         título · alternativo   (dica: descrição)
 *  titles:       título — descrição     (dica: alternativo)
 *  alternatives: alternativo            (dica: título — descrição)
 * O rótulo acessível traz sempre as três camadas. Dica no mouse, no foco e no toque longo.
 */
(function () {
    'use strict';
    var Urdi = window.Urdi = window.Urdi || {};
    var MODOS = ['both', 'titles', 'alternatives'];

    function partes(chave, modo) {
        if (MODOS.indexOf(modo) < 0) { modo = MODOS.indexOf(Urdi.config.modoNomes) >= 0 ? Urdi.config.modoNomes : 'both'; }
        var p = {
            titulo: Urdi.t('nomes.' + chave + '.titulo'),
            alternativo: Urdi.t('nomes.' + chave + '.alternativo'),
            descricao: Urdi.t('nomes.' + chave + '.descricao')
        };
        var r = { chave: chave, modo: modo, titulo: p.titulo, alternativo: p.alternativo, descricao: p.descricao };
        if (modo === 'titles') {
            r.principal = p.titulo; r.secundario = p.descricao; r.separador = Urdi.t('titulos.separador_descricao'); r.dica = p.alternativo;
        } else if (modo === 'alternatives') {
            r.principal = p.alternativo; r.secundario = null; r.separador = null; r.dica = Urdi.t('titulos.dica_titulo', p);
        } else {
            r.principal = p.titulo; r.secundario = p.alternativo; r.separador = Urdi.t('titulos.separador_alternativo'); r.dica = p.descricao;
        }
        r.rotulo = Urdi.t('titulos.rotulo', p);
        return r;
    }

    function span(classe, texto, oculto) {
        var s = document.createElement('span');
        s.className = classe;
        s.textContent = texto;
        if (oculto) { s.setAttribute('aria-hidden', 'true'); }
        return s;
    }

    function criar(chave, modo, focavel) {
        var p = partes(chave, modo);
        var raiz = document.createElement('span');
        raiz.className = 'urdi-titulo urdi-titulo--' + p.modo;
        raiz.setAttribute('data-urdi-chave', chave);
        raiz.setAttribute('data-bs-toggle', 'tooltip');
        raiz.setAttribute('data-bs-title', p.dica);
        if (focavel !== false) { raiz.tabIndex = 0; }
        raiz.appendChild(span('visually-hidden', p.rotulo, false));
        raiz.appendChild(span('urdi-titulo__principal', p.principal, true));
        if (p.secundario !== null) {
            raiz.appendChild(span('urdi-titulo__sep', p.separador, true));
            raiz.appendChild(span('urdi-titulo__sec', p.secundario, true));
        }
        ativar(raiz);
        return raiz;
    }

    // Dica: mouse e foco (Bootstrap) e toque longo (meio segundo).
    function ativar(el) {
        if (el.getAttribute('data-urdi-ativo')) { return; }
        el.setAttribute('data-urdi-ativo', '1');
        var dica = window.bootstrap ? bootstrap.Tooltip.getOrCreateInstance(el, { trigger: 'hover focus' }) : null;
        var espera = null;
        el.addEventListener('touchstart', function () {
            espera = setTimeout(function () {
                if (dica) { dica.show(); setTimeout(function () { dica.hide(); }, 2500); }
            }, 500);
        }, { passive: true });
        ['touchend', 'touchmove', 'touchcancel'].forEach(function (ev) {
            el.addEventListener(ev, function () { clearTimeout(espera); }, { passive: true });
        });
    }

    function iniciar(raiz) {
        raiz = raiz || document;
        raiz.querySelectorAll('[data-urdi-titulo]').forEach(function (alvo) {
            var el = criar(alvo.getAttribute('data-urdi-titulo'), alvo.getAttribute('data-modo'), alvo.getAttribute('data-focavel') !== 'nao');
            alvo.replaceWith(el);
        });
        raiz.querySelectorAll('.urdi-titulo').forEach(ativar);
    }

    Urdi.titulos = { MODOS: MODOS, partes: partes, criar: criar, iniciar: iniciar };

    document.addEventListener('DOMContentLoaded', function () {
        (Urdi.pronto || Promise.resolve()).then(function () { iniciar(document); });
    });
})();
