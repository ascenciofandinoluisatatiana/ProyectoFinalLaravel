/* Botón "A" del encabezado: cambia el tamaño de la letra del portal en 3 pasos (normal, grande, muy grande).
   Pensado para personas mayores. Se guarda en este navegador (clave 'umbral-letra'). La letra se agranda con
   letra.css, que solo actúa cuando <html> tiene data-letra. */
(function () {
    var NIVELES = [1, 1.15, 1.3];
    var ROTULO = {
        es: 'Tamaño de letra', en: 'Text size', pt: 'Tamanho da letra', fr: 'Taille du texte', ar: 'حجم الخط', de: 'Schriftgröße',
        it: 'Dimensione del testo', zh: '字体大小', ja: '文字サイズ', ko: '글자 크기', ru: 'Размер текста', hi: 'अक्षर का आकार'
    };
    var nivel = 0;
    try { nivel = parseInt(localStorage.getItem('umbral-letra'), 10) || 0; } catch (e) { }
    if (nivel < 0 || nivel > 2) nivel = 0;

    function aplicar() {
        var h = document.documentElement;
        if (nivel === 0) { h.removeAttribute('data-letra'); h.style.removeProperty('--letra'); }
        else { h.setAttribute('data-letra', String(nivel)); h.style.setProperty('--letra', NIVELES[nivel]); }
    }
    function idioma() {
        var l = 'es';
        try { l = (localStorage.getItem('umbral-idioma') || localStorage.getItem('umbral_lang') || document.documentElement.lang || 'es'); } catch (e) { }
        l = String(l).slice(0, 2).toLowerCase();
        return ROTULO[l] ? l : 'es';
    }
    function pintar(b) {
        var t = ROTULO[idioma()];
        b.setAttribute('title', t);
        b.setAttribute('aria-label', t + ': ' + (nivel === 0 ? '100%' : Math.round(NIVELES[nivel] * 100) + '%'));
        b.innerHTML = '<span aria-hidden="true" style="font-weight:800;line-height:1;letter-spacing:-1px"><span style="font-size:' +
            (nivel === 2 ? 22 : 17) + 'px">A</span><span style="font-size:' + (nivel === 0 ? 11 : 13) + 'px">' +
            (nivel === 0 ? '+' : (nivel === 1 ? '++' : '−')) + '</span></span>';
    }
    aplicar();

    function montar() {
        if (document.getElementById('letraBtn')) return;
        var tema = document.getElementById('themeBtn');
        if (!tema || !tema.parentNode) return;
        var b = document.createElement('button');
        b.type = 'button'; b.id = 'letraBtn'; b.className = tema.className;
        pintar(b);
        b.onclick = function () {
            nivel = (nivel + 1) % NIVELES.length;
            try { localStorage.setItem('umbral-letra', String(nivel)); } catch (e) { }
            aplicar(); pintar(b);
        };
        tema.parentNode.insertBefore(b, tema);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', montar); else montar();
})();
