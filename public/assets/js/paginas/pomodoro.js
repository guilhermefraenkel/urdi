/*
 * Urdi · cronômetro do bloco e da pausa. Só avisa: nada se encerra sozinho.
 * Usa a hora do servidor (data-agora) para não depender do relógio do aparelho.
 * O aviso (som da própria Urdi e notificação, se permitida) sai uma vez por fim previsto,
 * mesmo com várias abas abertas ou com a tela recarregada.
 */
(function () {
    'use strict';
    var Urdi = window.Urdi = window.Urdi || {};
    var relogio = null;
    var tituloOriginal = document.title;

    function dois(n) { return (n < 10 ? '0' : '') + n; }
    function tempo(segundos) {
        var h = Math.floor(segundos / 3600);
        return (h > 0 ? h + ':' : '') + dois(Math.floor(segundos / 60) % 60) + ':' + dois(segundos % 60);
    }

    function primeiroAviso(chave) {
        try {
            if (localStorage.getItem('urdi-avisado') === chave) { return false; }
            localStorage.setItem('urdi-avisado', chave);
        } catch (e) { /* sem armazenamento, avisa do mesmo jeito */ }
        return true;
    }

    function avisar(el) {
        if (!primeiroAviso(el.getAttribute('data-chave') + '|' + el.getAttribute('data-fim'))) { return; }
        var som = new Audio('/assets/sons/aviso.wav');
        som.play().catch(function () {}); // o navegador pode não deixar tocar sem um toque antes
        var texto = el.getAttribute('data-aviso');
        if ('Notification' in window && Notification.permission === 'granted') {
            try { new Notification(Urdi.t('marca.nome'), { body: texto, tag: 'urdi-pomodoro' }); } catch (e) { /* alguns celulares não aceitam */ }
        }
        Urdi.recado({ texto: texto });
    }

    function iniciar() {
        clearInterval(relogio);
        tituloOriginal = document.title;
        var el = document.querySelector('[data-cronometro]');
        mostrarPermissao();
        if (!el) { return; }
        var diferenca = Date.parse(el.getAttribute('data-agora')) - Date.now();
        var fim = Date.parse(el.getAttribute('data-fim'));
        var mostrador = el.querySelector('[data-mostrador]');
        var passou = el.querySelector('[data-passou]');
        var avisado = false;
        function bater() {
            var falta = Math.round((fim - Date.now() - diferenca) / 1000);
            var texto = falta >= 0 ? tempo(falta) : '+' + tempo(-falta);
            mostrador.textContent = texto;
            document.title = texto + ' · ' + tituloOriginal;
            if (passou) { passou.hidden = falta > 0; }
            if (falta <= 0 && !avisado) {
                avisado = true;
                Urdi.pronto.then(function () { avisar(el); });
            }
        }
        bater();
        relogio = setInterval(bater, 1000);
    }

    function mostrarPermissao() {
        var botao = document.querySelector('[data-pedir-aviso]');
        if (!botao || !('Notification' in window) || Notification.permission !== 'default') { return; }
        botao.hidden = false;
        botao.addEventListener('click', function () {
            Notification.requestPermission().then(function () { botao.hidden = true; });
        });
    }

    document.addEventListener('DOMContentLoaded', iniciar);
    document.addEventListener('urdi:recarregado', iniciar);
})();
