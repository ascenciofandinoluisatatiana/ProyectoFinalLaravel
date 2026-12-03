/* UMBRAL — Página "Recupera tu correo" (se abre desde "¿Olvidaste tu correo?" en el inicio de sesión).
   A) Recordar el correo: se envía al correo de respaldo.
   B) Cambiar el correo sin poder entrar: código al respaldo → código al correo nuevo.
   Habla con /api/v1/olvide-correo y /api/v1/recuperar-correo/... Todo en español (las cuentas de rol son de Colombia).
   Después de pedir un correo o un código hay que esperar unos minutos para pedir otro: la cuenta regresiva se guarda
   en el navegador (no se reinicia al recargar) y el servidor también lo exige. */
(function () {
    'use strict';

    var API = '/api/v1';
    var ESPERA = 120;        // segundos de espera por defecto (el servidor manda el valor real)
    var permiso = '';        // permiso temporal que entrega el servidor tras el primer código
    var respaldo = '';       // correo de respaldo que escribió la persona

    function porId(id) { return document.getElementById(id); }

    /* ---------- Flecha de arriba: a qué lugar vuelve en cada paso ---------- */
    var ATRAS = {
        'p-inicio': '/index.html?login=1',
        'p-recordar': 'p-inicio',
        'p-cambiar-1': 'p-inicio',
        'p-cambiar-2': 'p-cambiar-1',
        'p-cambiar-3': 'p-cambiar-1',
        'p-cambiar-4': 'p-cambiar-3',
        'p-listo': null
    };
    var actual = 'p-inicio';
    var flecha = porId('atras');

    function ir(id) {
        actual = id;
        [].forEach.call(document.querySelectorAll('.paso'), function (p) { p.hidden = p.id !== id; });
        flecha.hidden = ATRAS[id] === null;
        if (id === 'p-recordar') porId('r-iniciar').hidden = restante('recordar') <= 0;
        if (id === 'p-cambiar-1') porId('c-tengo').hidden = restante('cambiar-1') <= 0;
        pintar();
        var primero = porId(id).querySelector('input');
        if (primero) setTimeout(function () { primero.focus(); }, 50);
    }

    flecha.addEventListener('click', function (e) {
        var destino = ATRAS[actual];
        if (!destino || destino.charAt(0) === '/') return;   // en el inicio es un enlace normal al login
        e.preventDefault();
        ir(destino);
    });

    /* ---------- Cuenta regresiva (se guarda en el navegador) ---------- */
    var PREFIJO = 'umbral_rc_espera_';
    var botones = {};   // tipo -> [botones]

    function finDe(t) { try { return Number(localStorage.getItem(PREFIJO + t)) || 0; } catch (e) { return 0; } }
    function restante(t) { return Math.max(0, Math.ceil((finDe(t) - Date.now()) / 1000)); }
    function formato(s) { var m = Math.floor(s / 60), r = s % 60; return m + ':' + (r < 10 ? '0' : '') + r; }

    function empezar(t, segundos) {
        try { localStorage.setItem(PREFIJO + t, String(Date.now() + (segundos || ESPERA) * 1000)); } catch (e) { /* sin almacenamiento: queda solo el bloqueo del servidor */ }
        porId('r-iniciar').hidden = restante('recordar') <= 0;
        porId('c-tengo').hidden = restante('cambiar-1') <= 0;
        pintar();
    }

    function pintar() {
        Object.keys(botones).forEach(function (t) {
            var r = restante(t);
            botones[t].forEach(function (b) {
                var txt = b.querySelector('.txt');
                if (r > 0) {
                    b.disabled = true;
                    b.classList.add('en-espera');
                    txt.textContent = b.getAttribute('data-pre') + ' ' + formato(r);
                } else if (b.classList.contains('en-espera')) {
                    b.disabled = false;
                    b.classList.remove('en-espera');
                    txt.textContent = b.getAttribute('data-texto');
                }
            });
        });
    }

    [].forEach.call(document.querySelectorAll('[data-espera]'), function (b) {
        var t = b.getAttribute('data-espera');
        (botones[t] = botones[t] || []).push(b);
    });
    setInterval(pintar, 1000);

    /* ---------- Mensajes y envío ---------- */
    function aviso(formulario, texto, tipo) {
        var m = formulario.querySelector('.mensaje');
        m.textContent = texto;
        m.className = 'mensaje ' + (tipo || 'error');
        m.hidden = !texto;
    }

    function correoValido(c) { return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(c); }

    async function enviar(ruta, cuerpo) {
        var r = await fetch(API + ruta, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(cuerpo)
        });
        var d = await r.json().catch(function () { return {}; });
        if (!r.ok) {
            var primero = null;
            Object.keys(d.errors || {}).forEach(function (k) { if (!primero) primero = d.errors[k][0]; });
            var e = new Error(primero || d.message || (r.status === 429 ? 'Hiciste muchos intentos. Espera un momento.' : 'No se pudo completar. Intenta de nuevo.'));
            e.estado = r.status;
            e.segundos = d.segundos || 0;
            throw e;
        }
        return d;
    }

    // Botones "ir a ..."
    [].forEach.call(document.querySelectorAll('[data-ir]'), function (b) {
        b.addEventListener('click', function () { ir(b.getAttribute('data-ir')); });
    });

    function manejar(nombre, accion) {
        var f = document.querySelector('[data-form="' + nombre + '"]');
        f.addEventListener('submit', async function (e) {
            e.preventDefault();
            aviso(f, '');
            var boton = f.querySelector('.boton');
            var tipo = boton.getAttribute('data-espera');
            boton.disabled = true;
            try { await accion(f); }
            catch (err) {
                if (tipo && err.estado === 429 && err.segundos) empezar(tipo, err.segundos);
                aviso(f, err.message);
            }
            finally { if (!tipo || restante(tipo) <= 0) boton.disabled = false; }
        });
    }

    // A) Recordar el correo
    manejar('recordar', async function (f) {
        var c = porId('r-respaldo').value.trim().toLowerCase();
        if (!correoValido(c)) { aviso(f, 'Escribe un correo de respaldo válido.'); return; }
        var r = await enviar('/olvide-correo', { correo_respaldo: c });
        empezar('recordar', r.segundos);
        aviso(f, r.message, 'ok');
    });

    // B-1) Código al respaldo
    manejar('cambiar-1', async function (f) {
        var c = porId('c-respaldo').value.trim().toLowerCase();
        if (!correoValido(c)) { aviso(f, 'Escribe un correo de respaldo válido.'); return; }
        var r = await enviar('/recuperar-correo/solicitar', { correo_respaldo: c });
        respaldo = c;
        empezar('cambiar-1', r.segundos);
        porId('c-codigo1').value = '';
        ir('p-cambiar-2');
    });

    // Ya hay un código pedido hace poco: se puede pasar directo a escribirlo
    porId('c-tengo').addEventListener('click', function () {
        var f = document.querySelector('[data-form="cambiar-1"]');
        var c = porId('c-respaldo').value.trim().toLowerCase();
        if (!correoValido(c)) { aviso(f, 'Escribe tu correo de respaldo para continuar.'); return; }
        respaldo = c;
        porId('c-codigo1').value = '';
        ir('p-cambiar-2');
    });

    // B-2) Reenviar el código (solo cuando termina la espera)
    document.querySelector('[data-reenviar]').addEventListener('click', async function () {
        var f = document.querySelector('[data-form="cambiar-2"]');
        var b = this;
        aviso(f, '');
        if (!respaldo) { ir('p-cambiar-1'); return; }
        b.disabled = true;
        try {
            var r = await enviar('/recuperar-correo/solicitar', { correo_respaldo: respaldo });
            empezar('cambiar-1', r.segundos);
            aviso(f, 'Te enviamos un código nuevo.', 'ok');
        } catch (err) {
            if (err.estado === 429 && err.segundos) empezar('cambiar-1', err.segundos);
            aviso(f, err.message);
        } finally { if (restante('cambiar-1') <= 0) b.disabled = false; }
    });

    // B-2) Verificar el código del respaldo
    manejar('cambiar-2', async function (f) {
        var codigo = porId('c-codigo1').value.replace(/\D+/g, '');
        if (codigo.length !== 6) { aviso(f, 'Escribe el código de 6 dígitos.'); return; }
        var r = await enviar('/recuperar-correo/verificar', { correo_respaldo: respaldo, codigo: codigo });
        permiso = r.permiso;
        ir('p-cambiar-3');
    });

    // B-3) Correo nuevo
    manejar('cambiar-3', async function (f) {
        var c = porId('c-nuevo').value.trim().toLowerCase();
        if (!correoValido(c)) { aviso(f, 'Escribe un correo nuevo válido.'); return; }
        await enviar('/recuperar-correo/nuevo', { permiso: permiso, correo_nuevo: c });
        porId('c-aviso-4').textContent = 'Escribe el código que enviamos a ' + c + '.';
        porId('c-codigo2').value = '';
        ir('p-cambiar-4');
    });

    // B-4) Confirmar
    manejar('cambiar-4', async function (f) {
        var codigo = porId('c-codigo2').value.replace(/\D+/g, '');
        if (codigo.length !== 6) { aviso(f, 'Escribe el código de 6 dígitos.'); return; }
        var r = await enviar('/recuperar-correo/confirmar', { permiso: permiso, codigo: codigo });
        permiso = '';
        porId('listo-texto').textContent = r.message;
        ir('p-listo');
    });

    ir('p-inicio');
})();
