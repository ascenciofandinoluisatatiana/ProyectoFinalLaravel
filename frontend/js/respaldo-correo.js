/* ============================================================================
   UMBRAL · Correo de respaldo (panel de administrador, inmobiliaria, vendedor y agente)
   Lo carga cada panel desde su archivo principal. Hace dos cosas:
   1) Si la persona todavía no tiene correo de respaldo, muestra un aviso arriba del panel
      (franja a todo el ancho, sin X: desaparece solo cuando lo agrega). Va dentro del contenido principal.
   2) En la página de perfil, dibuja la tarjeta "Correo de respaldo" donde esté <div id="respaldo-correo">.
      Para agregarlo o cambiarlo se pide la contraseña actual.
   Habla con la API: GET y POST /api/v1/{panel}/cuenta/respaldo
   ============================================================================ */
(function () {
    'use strict';

    if (window.__umbralRespaldo) return;
    window.__umbralRespaldo = true;

    // Con la ruta escondida de la barra, la dirección real está en UMBRAL_RUTA
    var ruta = (window.UMBRAL_RUTA || window.location).pathname;
    var seccion = ruta.split('/')[1] || '';
    var PANELES = {
        'panel-admin': '/api/v1/admin',
        'inmobiliaria': '/api/v1/inmobiliaria',
        'vendedor': '/api/v1/vendedor',
        'agente': '/api/v1/agente'
    };
    var base = PANELES[seccion];
    if (!base || /login\.html$/.test(ruta)) return;

    var URL_API = base + '/cuenta/respaldo';
    var URL_PERFIL = '/' + seccion + '/perfil.html';
    var enPerfil = /\/perfil\.html$/.test(ruta);
    var estado = null;      // { tiene, correo, principal }

    function leerCookie(nombre) {
        var m = document.cookie.match(new RegExp('(?:^|; )' + nombre + '=([^;]*)'));
        return m ? decodeURIComponent(m[1]) : '';
    }

    async function pedir(metodo, cuerpo, url) {
        var cabeceras = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        if (metodo !== 'GET') {
            cabeceras['Content-Type'] = 'application/json';
            var xsrf = leerCookie('XSRF-TOKEN');
            if (xsrf) cabeceras['X-XSRF-TOKEN'] = xsrf;
        }
        var r = await fetch(url || URL_API, {
            method: metodo,
            credentials: 'same-origin',
            headers: cabeceras,
            body: cuerpo ? JSON.stringify(cuerpo) : undefined
        });
        var datos = await r.json().catch(function () { return {}; });
        if (!r.ok) {
            var e = new Error(datos.message || 'No se pudo completar la acción.');
            e.estado = r.status;
            e.errores = datos.errors || {};
            throw e;
        }
        return datos;
    }

    /* ---------- Estilos (solo para este componente; toman los colores de cada panel) ---------- */
    function estilos() {
        if (document.getElementById('rc-estilos')) return;
        var s = document.createElement('style');
        s.id = 'rc-estilos';
        var campo = 'var(--campo,var(--ad-bg,rgba(147,51,234,.06)))';
        var borde = 'var(--campo-borde,var(--ad-borde2,rgba(147,51,234,.35)))';
        var texto = 'var(--texto,var(--ad-text,inherit))';
        var suave = 'var(--texto-suave,var(--ad-text2,inherit))';
        var acento = 'var(--acento,var(--ad-primary2,#9333ea))';
        s.textContent =
            '.rc-aviso{position:relative;display:flex;align-items:center;justify-content:center;flex-wrap:wrap;gap:4px 8px;min-height:60px;margin:0;padding:8px 20px;' +
            'background:linear-gradient(100deg,#2a1259,#4c1d95 55%,#2a1259);color:#fff;font:600 15px/1.5 system-ui,-apple-system,Segoe UI,sans-serif;text-align:center}' +
            '[data-theme="dark"] .rc-aviso{background:linear-gradient(100deg,#a87a1f,#c4952c 50%,#a87a1f);color:#000}' +
            '.rc-aviso a,.rc-aviso button{display:inline-block;padding:0;border:0;background:none;color:#e3c985;font:800 15px/1.5 inherit;font-family:inherit;text-decoration:underline;text-underline-offset:3px;text-decoration-thickness:1.5px;cursor:pointer}' +
            '[data-theme="dark"] .rc-aviso a,[data-theme="dark"] .rc-aviso button{color:#fff;text-shadow:0 1px 2px rgba(0,0,0,.35)}' +
            '.rc-aviso a:hover,.rc-aviso button:hover{color:#fff1c2}' +
            '.rc-aviso a:focus-visible,.rc-aviso button:focus-visible{outline:3px solid #e3c985;outline-offset:3px;border-radius:4px}' +
            '@media (max-width:600px){.rc-aviso{min-height:74px;font-size:14px}}' +

            '.rc-card{margin:20px 0;padding:22px;border-radius:20px;border:1px solid rgba(147,51,234,.32);color:' + texto + ';' +
            'background:linear-gradient(135deg,rgba(147,51,234,.10),rgba(212,176,98,.07) 70%,rgba(147,51,234,.03))}' +
            '.rc-cab{display:flex;align-items:flex-start;gap:14px;margin:0 0 16px}' +
            '.rc-ico{flex:none;display:grid;place-items:center;width:46px;height:46px;border-radius:14px;color:#fff;background:linear-gradient(135deg,#7e22ce,#9333ea);box-shadow:0 8px 18px rgba(126,34,206,.28)}' +
            '.rc-ico svg{width:24px;height:24px}' +
            '.rc-tit{min-width:0;flex:1}' +
            '.rc-card h2{margin:0;font-size:1.15rem;font-weight:700;line-height:1.25}' +
            '.rc-sub{margin:4px 0 0;font-size:.88rem;line-height:1.45;color:' + suave + '}' +
            '.rc-sub b{color:' + texto + ';word-break:break-all}' +
            '.rc-estado{flex:none;align-self:flex-start;padding:5px 12px;border-radius:999px;font-size:.76rem;font-weight:800;white-space:nowrap}' +
            '.rc-estado.ok{color:#8a6a1c;background:rgba(212,176,98,.18);border:1px solid rgba(212,176,98,.7)}' +
            '[data-theme="dark"] .rc-estado.ok{color:#e3c985}' +
            '.rc-estado.falta{color:#7e22ce;background:rgba(147,51,234,.12);border:1px solid rgba(147,51,234,.45)}' +
            '[data-theme="dark"] .rc-estado.falta{color:#c997f6}' +
            '.rc-actual{display:flex;align-items:center;gap:10px;margin:0 0 16px;padding:11px 14px;border-radius:14px;border:1px dashed rgba(212,176,98,.8);background:rgba(212,176,98,.10);font-size:.92rem;font-weight:700;word-break:break-all}' +
            '.rc-actual svg{flex:none;width:18px;height:18px;color:#c4952c}' +
            '.rc-actual small{display:block;font-size:.72rem;font-weight:700;color:' + suave + '}' +
            '.rc-card form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;align-items:end}' +
            '.rc-card label{display:block;font-size:.78rem;font-weight:700;margin:0 0 6px;color:' + suave + '}' +
            '.rc-card input{width:100%;box-sizing:border-box;padding:11px 13px;border-radius:12px;border:1px solid ' + borde + ';background:' + campo + ';color:' + texto + ';font:inherit;font-size:.9rem;outline:none;transition:border-color .2s,box-shadow .2s}' +
            '.rc-card input::placeholder{color:' + suave + ';opacity:.6}' +
            '.rc-card input:focus{border-color:' + acento + ';box-shadow:0 0 0 3px rgba(147,51,234,.18)}' +
            // El autocompletado de Chrome pinta los campos de azul: se pinta con los colores de la página
            '.rc-card input:-webkit-autofill,.rc-card input:-webkit-autofill:hover,.rc-card input:-webkit-autofill:focus{-webkit-text-fill-color:' + texto + ';caret-color:' + texto + ';transition:background-color 99999s ease-in-out 0s}' +
            '.rc-card .rc-error,.rc-card .rc-ok{grid-column:1/-1;margin:0;padding:10px 14px;border-radius:12px;font-size:.86rem;font-weight:700}' +
            '.rc-card .rc-error{color:#7e22ce;background:rgba(147,51,234,.12);border:1px solid rgba(147,51,234,.4)}' +
            '[data-theme="dark"] .rc-card .rc-error{color:#d8b4fe}' +
            '.rc-card .rc-ok{color:#8a6a1c;background:rgba(212,176,98,.16);border:1px solid rgba(212,176,98,.6)}' +
            '[data-theme="dark"] .rc-card .rc-ok{color:#e3c985}' +
            '.rc-pie{grid-column:1/-1;display:flex;justify-content:flex-end}' +
            '.rc-card button{padding:11px 22px;border-radius:999px;border:0;background:linear-gradient(100deg,#7e22ce,#9333ea);color:#fff;font:700 .9rem/1 inherit;font-family:inherit;cursor:pointer;box-shadow:0 8px 18px rgba(126,34,206,.28);transition:transform .15s,filter .15s}' +
            '.rc-card button:hover{filter:brightness(1.08);transform:translateY(-1px)}' +
            '.rc-card button.rc-volver{background:none;box-shadow:none;color:' + acento + ';border:1px solid ' + borde + ';margin-right:10px}' +
            '.rc-card button[disabled]{opacity:.6;cursor:wait;transform:none}' +
            '.rc-card [hidden]{display:none!important}' +
            '@media (max-width:640px){.rc-card{padding:18px}.rc-card form{grid-template-columns:minmax(0,1fr)}.rc-cab{flex-wrap:wrap}.rc-pie button{width:100%}}';
        document.head.appendChild(s);
    }

    /* ---------- Aviso de arriba ---------- */
    function pintarAviso() {
        var existente = document.getElementById('rc-aviso');
        if (estado && estado.tiene) { if (existente) existente.remove(); return; }
        if (existente || !document.body) return;

        var caja = document.createElement('div');
        caja.id = 'rc-aviso';
        caja.className = 'rc-aviso';
        caja.setAttribute('role', 'status');
        caja.innerHTML =
            '<span>Agrega tu correo de respaldo para poder recuperar tu cuenta si algún día olvidas tu correo.</span>';

        var accion;
        if (enPerfil && document.getElementById('respaldo-correo')) {
            accion = document.createElement('button');
            accion.type = 'button';
            accion.addEventListener('click', function () {
                var t = document.getElementById('respaldo-correo');
                t.scrollIntoView({ behavior: 'smooth', block: 'center' });
                var campo = t.querySelector('input');
                if (campo) setTimeout(function () { campo.focus(); }, 350);
            });
        } else {
            accion = document.createElement('a');
            accion.href = URL_PERFIL;
        }
        accion.textContent = 'Agregar ahora';
        caja.appendChild(accion);
        // Dentro del contenido principal (no encima del menú lateral); si la página no tiene <main>, arriba de todo
        var principal = document.querySelector('main');
        if (principal) {
            // Justo antes del <main>, en su columna: así ocupa todo el ancho aunque el <main> tenga márgenes
            caja.style.margin = '0';
            principal.parentNode.insertBefore(caja, principal);
        }
        else document.body.insertBefore(caja, document.body.firstChild);
    }

    /* ---------- Fila "Correo de respaldo" dentro de los datos de la cuenta ---------- */
    function pintarDato() {
        if (!estado) return;
        var correo = document.getElementById('p-correo') || document.getElementById('dato-correo');
        if (!correo) return;
        var texto = estado.tiene ? estado.correo : 'Sin agregar';
        var fila = document.getElementById('rc-dato');

        if (!fila) {
            var base = correo.closest('.pf-dato, .v-dato, .v-campo');
            if (!base) return;
            fila = base.cloneNode(true);
            fila.id = 'rc-dato';
            [].forEach.call(fila.querySelectorAll('[id]'), function (n) { n.removeAttribute('id'); });
            [].forEach.call(fila.querySelectorAll('[for]'), function (n) { n.removeAttribute('for'); });
            var etiqueta = fila.querySelector('dt, small, label');
            if (etiqueta) etiqueta.textContent = 'Correo de respaldo';
            var icono = fila.querySelector('i');
            if (icono) icono.className = 'fa-solid fa-shield-halved';
            var valor = fila.querySelector('dd, b, input');
            if (valor) valor.setAttribute('data-rc-valor', '');
            base.parentNode.insertBefore(fila, base.nextSibling);
        }

        var v = fila.querySelector('[data-rc-valor]');
        if (!v) return;
        if (v.tagName === 'INPUT') v.value = texto; else v.textContent = texto;
    }

    /* ---------- Tarjeta del perfil ---------- */
    var ICONO_ESCUDO = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4 6v6c0 4.5 3.2 8.2 8 9 4.8-.8 8-4.5 8-9V6l-8-3Z"/><path d="m9 12 2 2 4-4"/></svg>';
    var ICONO_SOBRE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>';

    function pintarTarjeta() {
        var sitio = document.getElementById('respaldo-correo');
        if (!sitio || !estado) return;
        estilos();

        var tiene = estado.tiene;
        sitio.innerHTML = '';
        var tarjeta = document.createElement('section');
        tarjeta.className = 'rc-card';
        tarjeta.setAttribute('aria-labelledby', 'rc-titulo');

        // Los campos llevan nombres y autocomplete propios para que el navegador no los llene
        // con el correo o la contraseña con los que la persona inicia sesión.
        tarjeta.innerHTML =
            '<div class="rc-cab">' +
              '<span class="rc-ico">' + ICONO_ESCUDO + '</span>' +
              '<div class="rc-tit"><h2 id="rc-titulo">Correo de respaldo</h2>' +
              '<p class="rc-sub">Si algún día olvidas tu correo o pierdes el acceso a él, te ayudaremos a recuperarlo con este otro correo. Debe ser distinto de <b></b>.</p></div>' +
              '<span class="rc-estado"></span>' +
            '</div>' +
            '<div class="rc-actual" hidden>' + ICONO_SOBRE + '<div><small>Tu correo de respaldo actual</small><span></span></div></div>' +
            '<form novalidate autocomplete="off">' +
              '<div><label for="rc-correo"></label><input id="rc-correo" name="respaldo_alterno" type="text" inputmode="email" maxlength="255" autocomplete="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore placeholder="otro@correo.com"></div>' +
              '<div><label for="rc-clave">Tu contraseña (para confirmar)</label><input id="rc-clave" name="confirmar_clave" type="password" autocomplete="new-password" data-lpignore="true" data-1p-ignore></div>' +
              '<p class="rc-error" role="alert" hidden></p>' +
              '<p class="rc-ok" role="status" hidden></p>' +
              '<div class="rc-pie"><button type="submit"></button></div>' +
            '</form>';

        tarjeta.querySelector('.rc-sub b').textContent = estado.principal || 'tu correo principal';
        var chip = tarjeta.querySelector('.rc-estado');
        chip.className = 'rc-estado ' + (tiene ? 'ok' : 'falta');
        chip.textContent = tiene ? 'Configurado' : 'Pendiente';
        var actual = tarjeta.querySelector('.rc-actual');
        if (tiene) { actual.hidden = false; actual.querySelector('span').textContent = estado.correo; }
        tarjeta.querySelector('label[for="rc-correo"]').textContent = tiene ? 'Nuevo correo de respaldo' : 'Correo de respaldo';
        tarjeta.querySelector('button').textContent = tiene ? 'Cambiar correo de respaldo' : 'Guardar correo de respaldo';

        var formulario = tarjeta.querySelector('form');
        var campoCorreo = tarjeta.querySelector('#rc-correo');
        var campoClave = tarjeta.querySelector('#rc-clave');
        var error = tarjeta.querySelector('.rc-error');
        var ok = tarjeta.querySelector('.rc-ok');
        var boton = tarjeta.querySelector('button');

        // Chrome puede llenar el campo después de pintarlo: se vacía si no lo escribió la persona
        var escrito = false;
        campoCorreo.addEventListener('input', function () { escrito = true; });
        setTimeout(function () { if (!escrito) campoCorreo.value = ''; }, 400);
        setTimeout(function () { if (!escrito) campoCorreo.value = ''; }, 1500);

        formulario.addEventListener('submit', async function (e) {
            e.preventDefault();
            error.hidden = true; ok.hidden = true;
            var correo = campoCorreo.value.trim();
            var clave = campoClave.value;

            if (!correo) { error.textContent = 'Escribe tu correo de respaldo.'; error.hidden = false; campoCorreo.focus(); return; }
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(correo)) { error.textContent = 'Escribe un correo de respaldo válido.'; error.hidden = false; campoCorreo.focus(); return; }
            if (!clave) { error.textContent = 'Escribe tu contraseña para confirmar el cambio.'; error.hidden = false; campoClave.focus(); return; }

            boton.disabled = true;
            try {
                var r = await pedir('POST', { correo_respaldo: correo, password: clave });
                estado = { tiene: true, correo: r.correo, principal: estado.principal };
                pintarAviso();
                pintarDato();
                pintarTarjeta();
                var nuevo = document.querySelector('#respaldo-correo .rc-ok');
                nuevo.textContent = r.message || 'Guardamos tu correo de respaldo.';
                nuevo.hidden = false;
            } catch (err) {
                var primero = null;
                Object.keys(err.errores || {}).forEach(function (k) { if (!primero) primero = err.errores[k][0]; });
                error.textContent = primero || err.message;
                error.hidden = false;
                campoClave.value = '';
            } finally {
                boton.disabled = false;
            }
        });

        sitio.appendChild(tarjeta);
        pintarCorreoPrincipal();
    }

    /* ---------- Tarjeta "Correo principal" (administrador, inmobiliaria y vendedor; el agente lo cambia su inmobiliaria) ---------- */
    function pintarCorreoPrincipal() {
        var sitio = document.getElementById('respaldo-correo');
        if (!sitio || !estado || seccion === 'agente' || document.getElementById('rc-principal')) return;
        estilos();

        var URL_SOLICITAR = base + '/cuenta/correo/solicitar';
        var URL_CONFIRMAR = base + '/cuenta/correo/confirmar';

        var tarjeta = document.createElement('section');
        tarjeta.id = 'rc-principal';
        tarjeta.className = 'rc-card';
        tarjeta.setAttribute('aria-labelledby', 'rc-principal-titulo');
        tarjeta.innerHTML =
            '<div class="rc-cab">' +
              '<span class="rc-ico">' + ICONO_SOBRE + '</span>' +
              '<div class="rc-tit"><h2 id="rc-principal-titulo">Correo principal</h2>' +
              '<p class="rc-sub">Es el correo con el que inicias sesión. Para cambiarlo escribe el correo nuevo y tu contraseña: te enviamos un código a ese correo. Tu contraseña no cambia.</p></div>' +
            '</div>' +
            '<div class="rc-actual">' + ICONO_SOBRE + '<div><small>Tu correo principal actual</small><span></span></div></div>' +
            '<form class="rc-paso1" novalidate autocomplete="off">' +
              '<div><label for="rc-nuevo-correo">Correo nuevo</label><input id="rc-nuevo-correo" name="principal_nuevo" type="text" inputmode="email" maxlength="150" autocomplete="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore placeholder="nuevo@correo.com"></div>' +
              '<div><label for="rc-nuevo-clave">Tu contraseña (para confirmar)</label><input id="rc-nuevo-clave" name="principal_clave" type="password" autocomplete="new-password" data-lpignore="true" data-1p-ignore></div>' +
              '<p class="rc-error" role="alert" hidden></p>' +
              '<div class="rc-pie"><button type="submit">Enviar código</button></div>' +
            '</form>' +
            '<form class="rc-paso2" novalidate autocomplete="off" hidden>' +
              '<p class="rc-ok rc-aviso-codigo" role="status"></p>' +
              '<div><label for="rc-codigo">Código de 6 dígitos</label><input id="rc-codigo" name="principal_codigo" type="text" inputmode="numeric" maxlength="6" autocomplete="one-time-code" placeholder="000000"></div>' +
              '<p class="rc-error" role="alert" hidden></p>' +
              '<div class="rc-pie"><button type="button" class="rc-volver">Usar otro correo</button><button type="submit">Confirmar cambio</button></div>' +
            '</form>' +
            '<p class="rc-ok rc-final" role="status" hidden></p>';

        tarjeta.querySelector('.rc-actual span').textContent = estado.principal || '';
        var f1 = tarjeta.querySelector('.rc-paso1'), f2 = tarjeta.querySelector('.rc-paso2');
        var e1 = f1.querySelector('.rc-error'), e2 = f2.querySelector('.rc-error');
        var campoNuevo = f1.querySelector('#rc-nuevo-correo'), campoClave = f1.querySelector('#rc-nuevo-clave');

        var escrito = false;
        campoNuevo.addEventListener('input', function () { escrito = true; });
        setTimeout(function () { if (!escrito) campoNuevo.value = ''; }, 400);
        setTimeout(function () { if (!escrito) campoNuevo.value = ''; }, 1500);

        function primerError(err) {
            var primero = null;
            Object.keys(err.errores || {}).forEach(function (k) { if (!primero) primero = err.errores[k][0]; });
            return primero || err.message;
        }

        f1.addEventListener('submit', async function (e) {
            e.preventDefault();
            e1.hidden = true;
            var correo = campoNuevo.value.trim().toLowerCase(), clave = campoClave.value;
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(correo)) { e1.textContent = 'Escribe un correo nuevo válido.'; e1.hidden = false; campoNuevo.focus(); return; }
            if (!clave) { e1.textContent = 'Escribe tu contraseña para confirmar.'; e1.hidden = false; campoClave.focus(); return; }
            var boton = f1.querySelector('button'); boton.disabled = true;
            try {
                var r = await pedir('POST', { correo_nuevo: correo, password: clave }, URL_SOLICITAR);
                f1.hidden = true; f2.hidden = false;
                f2.querySelector('.rc-aviso-codigo').textContent = r.message;
                f2.querySelector('#rc-codigo').focus();
            } catch (err) { e1.textContent = primerError(err); e1.hidden = false; campoClave.value = ''; }
            finally { boton.disabled = false; }
        });

        f2.querySelector('.rc-volver').addEventListener('click', function () {
            f2.hidden = true; f1.hidden = false; e2.hidden = true; campoClave.value = ''; f2.querySelector('#rc-codigo').value = '';
        });

        f2.addEventListener('submit', async function (e) {
            e.preventDefault();
            e2.hidden = true;
            var codigo = f2.querySelector('#rc-codigo').value.replace(/\D+/g, '');
            if (codigo.length !== 6) { e2.textContent = 'Escribe el código de 6 dígitos.'; e2.hidden = false; return; }
            var boton = f2.querySelector('button[type=submit]'); boton.disabled = true;
            try {
                var r = await pedir('POST', { codigo: codigo }, URL_CONFIRMAR);
                // Se actualiza el correo guardado en el navegador y se recarga para que todo muestre el nuevo
                try {
                    var u = JSON.parse(localStorage.getItem('umbral-usuario') || 'null');
                    if (u) { u.email = r.correo; localStorage.setItem('umbral-usuario', JSON.stringify(u)); }
                } catch (x) { /* sin almacenamiento: no pasa nada */ }
                estado.principal = r.correo;
                f2.hidden = true;
                var fin = tarjeta.querySelector('.rc-final');
                fin.textContent = r.message; fin.hidden = false;
                tarjeta.querySelector('.rc-actual span').textContent = r.correo;
                setTimeout(function () { location.reload(); }, 2500);
            } catch (err) { e2.textContent = primerError(err); e2.hidden = false; }
            finally { boton.disabled = false; }
        });

        var respaldo = sitio.querySelector('.rc-card');
        sitio.insertBefore(tarjeta, respaldo || null);
    }

    async function iniciar() {
        try {
            estado = await pedir('GET');
        } catch (e) {
            return;   // sin sesión o sin acceso: no se muestra nada
        }
        estilos();
        pintarAviso();
        pintarDato();
        pintarTarjeta();
        pintarCorreoPrincipal();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
    else iniciar();
})();
