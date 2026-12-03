/* Botones de acceso y franja animada del portal del invitado.
   Textos en los 12 idiomas del portal; la franja se puede cerrar (se recuerda en la sesión). */
(function () {
  var LANGS = ['es', 'en', 'pt', 'fr', 'ar', 'de', 'it', 'zh', 'ja', 'ko', 'ru', 'hi'];
  var TX = {
    // {w} = la palabra que cambia (casa, local, apartamento, lote, finca)
    frase: ['¿Quieres publicar tu {w}?', 'Want to list your {w}?', 'Quer anunciar {w}?', 'Vous voulez publier {w} ?',
      'هل تريد نشر {w}؟', 'Möchten Sie {w} inserieren?', 'Vuoi pubblicare {w}?', '想发布您的{w}吗？', '{w}を掲載しませんか？',
      '내 {w} 등록하시겠어요?', 'Хотите разместить {w}?', 'क्या आप {w} प्रकाशित करना चाहते हैं?'],
    palabras: [
      ['casa', 'local', 'apartamento', 'lote', 'finca'],
      ['house', 'shop', 'apartment', 'lot', 'farm'],
      ['sua casa', 'seu ponto comercial', 'seu apartamento', 'seu terreno', 'sua fazenda'],
      ['votre maison', 'votre local', 'votre appartement', 'votre terrain', 'votre ferme'],
      ['منزلك', 'محلّك', 'شقتك', 'أرضك', 'مزرعتك'],
      ['Ihr Haus', 'Ihr Geschäft', 'Ihre Wohnung', 'Ihr Grundstück', 'Ihr Landgut'],
      ['la tua casa', 'il tuo locale', 'il tuo appartamento', 'il tuo lotto', 'la tua tenuta'],
      ['房子', '商铺', '公寓', '地块', '农庄'],
      ['お住まい', '店舗', 'マンション', '土地', '農園'],
      ['집', '상가', '아파트', '토지', '농장'],
      ['дом', 'помещение', 'квартиру', 'участок', 'ферму'],
      ['अपना घर', 'अपनी दुकान', 'अपना अपार्टमेंट', 'अपना प्लॉट', 'अपना फ़ार्म']
    ],
    cta: ['Empieza aquí', 'Start here', 'Comece aqui', 'Commencez ici', 'ابدأ من هنا', 'Hier starten', 'Inizia da qui',
      '从这里开始', 'ここから始める', '여기서 시작하기', 'Начните здесь', 'यहाँ से शुरू करें'],
    crear: ['Crear cuenta', 'Sign up', 'Criar conta', 'Créer un compte', 'إنشاء حساب', 'Registrieren', 'Crea account',
      '创建账户', '新規登録', '회원가입', 'Регистрация', 'खाता बनाएँ'],
    menu: ['Conocer UMBRAL', 'About UMBRAL', 'Conhecer a UMBRAL', 'Découvrir UMBRAL', 'تعرّف على UMBRAL', 'UMBRAL entdecken', 'Scopri UMBRAL',
      '了解 UMBRAL', 'UMBRALについて', 'UMBRAL 알아보기', 'О UMBRAL', 'UMBRAL के बारे में'],
    conocer: ['¿Quieres conocer más sobre UMBRAL?', 'Want to know more about UMBRAL?', 'Quer saber mais sobre a UMBRAL?',
      'Envie d\'en savoir plus sur UMBRAL ?', 'هل تريد معرفة المزيد عن UMBRAL؟', 'Möchten Sie mehr über UMBRAL erfahren?',
      'Vuoi saperne di più su UMBRAL?', '想了解更多关于 UMBRAL 吗？', 'UMBRALについてもっと知りたいですか？', 'UMBRAL이 궁금하신가요?',
      'Хотите узнать больше об UMBRAL?', 'UMBRAL के बारे में और जानना चाहते हैं?'],
    mas: ['Recibe más información', 'Get more information', 'Receba mais informações', 'Plus d\'informations', 'احصل على مزيد من المعلومات',
      'Mehr Informationen', 'Ricevi più informazioni', '获取更多信息', '詳しく見る', '더 알아보기', 'Подробнее', 'अधिक जानकारी पाएँ'],
    salir: ['Salir', 'Exit', 'Sair', 'Quitter', 'خروج', 'Verlassen', 'Esci', '退出', '終了', '나가기', 'Выйти', 'बाहर निकलें'],
    filtros: ['Filtros', 'Filters', 'Filtros', 'Filtres', 'تصفية', 'Filter', 'Filtri', '筛选', '絞り込み', '필터', 'Фильтры', 'फ़िल्टर'],
    cerrar: ['Cerrar', 'Close', 'Fechar', 'Fermer', 'إغلاق', 'Schließen', 'Chiudi', '关闭', '閉じる', '닫기', 'Закрыть', 'बंद करें']
  };
  var CLAVE = 'umbral-franja-cerrada';
  var VEL = 55, VEL_BORRAR = 22;               // milisegundos por letra al escribir / borrar
  var PAUSA_PALABRA = 3000;                    // cuánto se ve cada palabra (casa, local...) antes de cambiar
  var PAUSA_ANUNCIO = 10000;                   // cuánto se queda cada anuncio ya escrito, para que se lea
  var reducir = false;
  try { reducir = window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (_) { }
  var franja, linea, cursor, run = 0;

  function idioma() {
    var l = null;
    try { l = localStorage.getItem('umbral-idioma') || localStorage.getItem('umbral_lang'); } catch (_) { }
    if (LANGS.indexOf(l) < 0) { var n = (navigator.language || 'es').slice(0, 2); l = LANGS.indexOf(n) >= 0 ? n : 'es'; }
    return LANGS.indexOf(l);
  }
  /* El anuncio sale cada vez que se entra o se recarga la página. La X solo lo oculta mientras se está en esa página. */
  function cerrada() { try { localStorage.removeItem(CLAVE); } catch (_) { } return false; }
  function recordarCierre() { }

  /* Barra inferior del celular: ponerle nombre a "Filtros" y a "Umbra" (el asistente) */
  function etiquetasBarra() {
    var k = idioma();
    [].forEach.call(document.querySelectorAll('#bnav .bn-extra'), function (b) {
      var s = b.querySelector('.bn-lbl');
      if (!s) { s = document.createElement('span'); s.className = 'bn-lbl'; b.insertBefore(s, b.querySelector('em')); }
      s.textContent = b.getAttribute('data-bnx') === 'umbra' ? 'Umbra' : TX.filtros[k];
    });
  }
  function vigilarBarra() {
    etiquetasBarra();
    var nav = document.getElementById('bnav');
    if (nav && window.MutationObserver) new MutationObserver(function () { if (nav.querySelector('.bn-extra:not(:has(.bn-lbl))')) etiquetasBarra(); }).observe(nav, { childList: true });
  }

  /* Menú de compartir: se coloca dentro de la pantalla (arriba o abajo del botón) para que no se corte */
  function colocarCompartir() {
    var abierto = document.querySelector('.pshare.open');
    var m = document.querySelector('body > .sh-menu.sh-fijo');
    if (m && (!abierto || m._box !== abierto)) {          // se cerró: el menú vuelve a su tarjeta
      m.classList.remove('sh-fijo'); m.style.left = m.style.top = '';
      if (m._box) m._box.appendChild(m);
      m = null;
    }
    if (!abierto) return;
    if (!m) { m = abierto.querySelector('.sh-menu'); if (!m) return; m._box = abierto; document.body.appendChild(m); m.classList.add('sh-fijo'); }
    var t = abierto.querySelector('.sh-toggle') || abierto;
    m.style.left = '0px'; m.style.top = '0px';
    var r = t.getBoundingClientRect(), w = m.offsetWidth, h = m.offsetHeight, vw = document.documentElement.clientWidth, vh = window.innerHeight;
    var left = Math.min(Math.max(8, r.right - w), vw - w - 8);
    var top = r.top - h - 8; if (top < 8) top = r.bottom + 8;
    if (top + h > vh - 8) top = Math.max(8, vh - h - 8);
    m.style.left = left + 'px'; m.style.top = top + 'px';
  }
  function cerrarCompartir() { [].forEach.call(document.querySelectorAll('.pshare.open'), function (n) { n.classList.remove('open'); }); colocarCompartir(); }

  function textosBotones() {
    var k = idioma();
    [].forEach.call(document.querySelectorAll('[data-acc]'), function (e) {
      var t = TX[e.getAttribute('data-acc')][k];
      e.textContent = t;
      var a = e.closest('a');           // los botones sin texto visible conservan nombre y tooltip
      if (a) { a.setAttribute('aria-label', t); a.title = t; }
    });
    var sal = document.querySelector('.acc-salir'); if (sal) sal.title = TX.salir[k];
    var login = document.querySelector('.acc-login');
    if (login) login.title = login.getAttribute('aria-label') || '';
  }

  /* ---------- efecto de máquina de escribir ---------- */
  function esperar(ms, mi) { return new Promise(function (r) { setTimeout(function () { r(mi === run); }, ms); }); }
  function ponerCursor(el) { if (cursor && el && el.parentNode) el.parentNode.insertBefore(cursor, el.nextSibling); }
  function mk(tag, clase) { var e = document.createElement(tag); if (clase) e.className = clase; return e; }

  async function escribir(el, texto, mi) {
    var cs = Array.from(texto);
    if (reducir) { el.textContent = texto; return mi === run; }
    for (var n = 1; n <= cs.length; n++) {
      if (mi !== run) return false;
      el.textContent = cs.slice(0, n).join('');
      ponerCursor(el);
      if (!(await esperar(VEL, mi))) return false;
    }
    return true;
  }
  async function borrar(el, mi) {
    var cs = Array.from(el.textContent);
    if (reducir) { el.textContent = ''; return mi === run; }
    for (var n = cs.length - 1; n >= 0; n--) {
      if (mi !== run) return false;
      el.textContent = cs.slice(0, n).join('');
      ponerCursor(el);
      if (!(await esperar(VEL_BORRAR, mi))) return false;
    }
    return true;
  }
  function enlace(href) {
    var a = mk('a', 'franja-cta');
    a.href = href; a.hidden = true;
    a.appendChild(mk('span'));
    return a;
  }

  /* anuncio 1: "¿Quieres publicar tu [casa]? Crea tu cuenta" (la palabra cambia) */
  async function anuncio1(mi, k, instante) {
    var partes = TX.frase[k].split('{w}');
    linea.textContent = '';
    var pre = mk('span'), pal = mk('span', 'franja-palabra'), post = mk('span'), a = enlace('/index.html?auth=register');
    linea.appendChild(pre); linea.appendChild(pal); linea.appendChild(post); linea.appendChild(a);
    linea.appendChild(cursor);
    if (instante) {            // al entrar a la página el primer anuncio aparece completo, sin escribirse
      pre.textContent = partes[0]; pal.textContent = TX.palabras[k][0]; post.textContent = partes[1] || '';
      a.hidden = false; a.querySelector('span').textContent = TX.cta[k];
      ponerCursor(a.querySelector('span'));
    } else {
      if (!(await escribir(pre, partes[0], mi))) return false;
      if (!(await escribir(pal, TX.palabras[k][0], mi))) return false;
      if (!(await escribir(post, partes[1] || '', mi))) return false;
      a.hidden = false;
      if (!(await escribir(a.querySelector('span'), TX.cta[k], mi))) return false;
    }
    for (var w = 1; w < 5; w++) {
      if (!(await esperar(PAUSA_PALABRA, mi))) return false;
      if (!(await borrar(pal, mi))) return false;
      if (!(await escribir(pal, TX.palabras[k][w], mi))) return false;
    }
    if (!(await esperar(PAUSA_ANUNCIO, mi))) return false;
    return await vaciar([a.querySelector('span'), post, pal, pre], mi);
  }

  /* anuncio 2: "¿Quieres conocer más sobre UMBRAL? Recibe más información" */
  async function anuncio2(mi, k) {
    linea.textContent = '';
    var txt = mk('span'), a = enlace('/index.html');
    linea.appendChild(txt); linea.appendChild(a); linea.appendChild(cursor);
    if (!(await escribir(txt, TX.conocer[k], mi))) return false;
    a.hidden = false;
    if (!(await escribir(a.querySelector('span'), TX.mas[k], mi))) return false;
    if (!(await esperar(PAUSA_ANUNCIO, mi))) return false;
    return await vaciar([a.querySelector('span'), txt], mi);
  }
  async function vaciar(els, mi) {
    for (var n = 0; n < els.length; n++) { if (!(await borrar(els[n], mi))) return false; }
    return true;
  }

  async function ciclo(mi) {
    var primera = true;
    while (mi === run) {
      var k = idioma();
      if (!(await anuncio1(mi, k, primera))) return;
      primera = false;
      if (!(await esperar(600, mi))) return;
      if (!(await anuncio2(mi, k))) return;
      if (!(await esperar(600, mi))) return;
    }
  }
  function arrancar() { run++; ciclo(run); }

  function crearFranja() {
    var main = document.querySelector('.main');
    if (!main || cerrada()) return;
    franja = mk('div', 'franja-acceso');
    franja.setAttribute('role', 'region');
    franja.innerHTML = '<div class="franja-linea" aria-live="off"></div>' +
      '<button type="button" class="franja-x" aria-label="Cerrar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>';
    main.insertBefore(franja, main.firstChild);
    linea = franja.querySelector('.franja-linea');
    cursor = mk('span', 'franja-cursor');
    cursor.setAttribute('aria-hidden', 'true');
    if (reducir) cursor.style.display = 'none';
    franja.querySelector('.franja-x').setAttribute('aria-label', TX.cerrar[idioma()]);
    franja.querySelector('.franja-x').addEventListener('click', function () {
      run++; franja.hidden = true;
      recordarCierre();
    });
    arrancar();
  }

  function alCambiarIdioma() {
    textosBotones(); etiquetasBarra();
    if (franja && !franja.hidden) { franja.querySelector('.franja-x').setAttribute('aria-label', TX.cerrar[idioma()]); arrancar(); }
  }

  function iniciar() {
    textosBotones();
    vigilarBarra();
    document.addEventListener('click', function () { setTimeout(colocarCompartir, 0); }, true);
    window.addEventListener('scroll', function () { if (document.querySelector('.pshare.open')) colocarCompartir(); }, true);
    window.addEventListener('resize', function () { if (document.querySelector('.pshare.open')) colocarCompartir(); });
    crearFranja();
    var sel = document.getElementById('lang');
    if (sel) sel.addEventListener('change', function () { setTimeout(alCambiarIdioma, 0); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar); else iniciar();
})();
