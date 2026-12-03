/* UMBRAL — Pantalla "Membresías" del administrador: paquetes de publicación.
   API: GET/POST /api/v1/admin/membresias/paquetes-publicacion           (catálogo: 1, 10, 20, 100...)
        PUT/DELETE /api/v1/admin/membresias/paquetes-publicacion/{id}    (editar, activar/desactivar, borrar)
        GET /api/v1/admin/membresias/paquetes-publicacion/compras?rol=&page=  (quién compró y cuánto le queda)
        GET/PUT /api/v1/admin/membresias/gratis                          (publicaciones gratis de cuentas nuevas)
        GET /api/v1/admin/membresias                                     (cifras e historial de pagos anteriores)
        POST /api/v1/admin/membresias/{id}/cancelar
        GET /api/v1/admin/membresias/compras-paquetes?page=              (compras del sistema anterior) */
(function () {
    'use strict';

    var P = window.PanelAdmin;
    var tabla = document.getElementById('tabla-membresias');
    var tablaVacia = document.getElementById('tabla-vacia');
    var paginaActual = 1;
    var temporizador = null;

    var ESTADOS = {
        vigente:    { texto: 'Vigente',    clase: 'bg-emerald-500/10 text-emerald-300', punto: 'bg-emerald-400' },
        por_vencer: { texto: 'Por vencer', clase: 'bg-amber-500/10 text-amber-300',     punto: 'bg-amber-400' },
        vencida:    { texto: 'Vencida',    clase: 'bg-red-500/10 text-red-300',         punto: 'bg-red-400' },
        cancelada:  { texto: 'Cancelada',  clase: 'bg-slate-500/10 text-slate-400',     punto: 'bg-slate-500' }
    };

    function conPuntos(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
    function pesos(n) { return '$' + conPuntos(n); }

    function fecha(texto) {           // 2026-10-21 → 21/10/2026
        var p = String(texto || '').split('-');
        return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : '—';
    }

    // Notificación flotante en la parte de abajo (solo colores de la paleta: morado y dorado)
    var temporizadorAviso = null;
    function mostrarAviso(texto, correcto) {
        if (!document.getElementById('estilo-notificacion')) {
            var estilo = document.createElement('style');
            estilo.id = 'estilo-notificacion';
            estilo.textContent =
                '.notif { position: fixed; right: 20px; bottom: 20px; z-index: 80; display: flex; align-items: flex-start; gap: 10px; max-width: 360px; padding: 12px 14px; border: 1px solid var(--ad-borde); border-left: 4px solid var(--notif-color); border-radius: 14px; background: var(--ad-card); color: var(--ad-text); box-shadow: var(--ad-sombra); font-size: .85rem; line-height: 1.35; cursor: pointer; animation: notif-sube .22s ease-out; }' +
                '.notif i { margin-top: 2px; color: var(--notif-color); }' +
                '@keyframes notif-sube { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }' +
                '@media (max-width: 520px) { .notif { left: 12px; right: 12px; bottom: 12px; max-width: none; } }';
            document.head.appendChild(estilo);
        }
        var previo = document.getElementById('notificacion');
        if (previo) previo.remove();
        clearTimeout(temporizadorAviso);

        var caja = document.createElement('div');
        caja.id = 'notificacion';
        caja.className = 'notif';
        caja.setAttribute('role', 'status');
        caja.setAttribute('aria-live', 'polite');
        caja.style.setProperty('--notif-color', correcto ? 'var(--ad-primary)' : 'var(--pq-oro, #d4af37)');
        caja.innerHTML = '<i class="fa-solid ' + (correcto ? 'fa-circle-check' : 'fa-circle-exclamation') + '"></i><span></span>';
        caja.lastChild.textContent = texto;
        caja.addEventListener('click', function () { caja.remove(); });
        document.body.appendChild(caja);

        // Entre más largo el mensaje, más tiempo se queda (máximo 14 s)
        var duracion = Math.min(14000, Math.max(correcto ? 4500 : 7000, 2500 + String(texto).length * 70));
        temporizadorAviso = setTimeout(function () { caja.remove(); }, duracion);
    }

    /* ----- Cifras ----- */
    function pintarResumen(r) {
        document.getElementById('valor-vigentes').textContent = conPuntos(r.vigentes);
        document.getElementById('valor-por-vencer').textContent = conPuntos(r.por_vencer);
        document.getElementById('valor-vencidas').textContent = conPuntos(r.vencidas);
        document.getElementById('valor-ingresos-mes').textContent = pesos(r.ingresos_mes);
    }

    /* ----- Tabla ----- */
    function vigencia(m) {
        var extra = '';
        if (m.estado === 'por_vencer') extra = ' · ' + (m.dias_restantes === 0 ? 'vence hoy' : 'faltan ' + m.dias_restantes + ' d');
        if (m.estado === 'vigente') extra = ' · faltan ' + m.dias_restantes + ' d';
        return fecha(m.fecha_inicio) + ' → ' + fecha(m.fecha_fin) + '<span class="text-slate-600">' + extra + '</span>';
    }

    function dibujarFilas(lista) {
        tabla.innerHTML = lista.map(function (m) {
            var e = ESTADOS[m.estado] || ESTADOS.vigente;
            var puedeCancelar = m.estado === 'vigente' || m.estado === 'por_vencer' || m.estado === 'vencida';
            return '<tr class="transition-colors hover:bg-slate-800/40">' +
                '<td class="px-5 py-3.5"><p class="truncate font-semibold text-slate-200">' + P.esc(m.usuario) + '</p>' +
                    '<p class="truncate text-xs text-slate-500">' + P.esc(m.correo || '') + (m.rol ? ' · ' + P.esc(m.rol) : '') + '</p></td>' +
                '<td class="px-5 py-3.5 text-slate-300">' + P.esc(m.nombre_plan) + '</td>' +
                '<td class="px-5 py-3.5"><p class="font-semibold text-slate-200">' + pesos(m.precio) + '</p>' +
                    '<p class="text-xs text-slate-500">' + P.esc(m.referencia || 'Sin referencia') + '</p></td>' +
                '<td class="px-5 py-3.5 text-xs text-slate-400">' + vigencia(m) + '</td>' +
                '<td class="px-5 py-3.5"><span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ' + e.clase + '">' +
                    '<span class="h-1.5 w-1.5 rounded-full ' + e.punto + '"></span>' + e.texto + '</span></td>' +
                '<td class="px-5 py-3.5 text-right">' + (puedeCancelar
                    ? '<button type="button" data-cancelar="' + m.id + '" title="Cancelar membresía" class="grid h-8 w-8 place-items-center rounded-lg text-slate-500 transition-all hover:bg-red-500/10 hover:text-red-400" style="margin-left:auto"><i class="fa-solid fa-ban text-xs"></i></button>'
                    : '') + '</td>' +
            '</tr>';
        }).join('');
    }

    function dibujarPaginacion(d) {
        document.getElementById('paginacion-info').textContent =
            d.total === 0 ? 'Sin resultados' : 'Mostrando ' + d.desde + '–' + d.hasta + ' de ' + d.total + ' membresías';

        var contenedor = document.getElementById('paginacion-botones');
        contenedor.innerHTML = '';
        if (d.ultima_pagina <= 1) return;

        function boton(texto, pagina, activo, deshabilitado) {
            var b = document.createElement('button');
            b.type = 'button';
            b.innerHTML = texto;
            b.disabled = deshabilitado;
            b.className = 'grid h-8 min-w-[2rem] place-items-center rounded-lg px-2 text-xs font-medium transition-all ' +
                (activo ? 'bg-violet-600 text-white shadow shadow-violet-600/30'
                        : 'border border-slate-800 text-slate-400 hover:bg-slate-800 hover:text-slate-200') +
                (deshabilitado ? ' cursor-not-allowed opacity-40' : '');
            if (!deshabilitado && !activo) b.addEventListener('click', function () { cargar(pagina); });
            contenedor.appendChild(b);
        }

        boton('<i class="fa-solid fa-chevron-left"></i>', d.pagina_actual - 1, false, d.pagina_actual <= 1);
        var inicio = Math.max(1, d.pagina_actual - 1);
        var fin = Math.min(d.ultima_pagina, inicio + 2);
        for (var p = inicio; p <= fin; p++) boton(p, p, p === d.pagina_actual, false);
        boton('<i class="fa-solid fa-chevron-right"></i>', d.pagina_actual + 1, false, d.pagina_actual >= d.ultima_pagina);
    }

    async function cargar(pagina) {
        paginaActual = pagina || 1;
        tabla.style.opacity = '0.45';
        var parametros = new URLSearchParams({
            page: paginaActual,
            q: document.getElementById('buscar').value.trim(),
            estado: document.getElementById('filtro-estado').value,
            plan: document.getElementById('filtro-plan').value,
            desde: document.getElementById('filtro-desde').value,
            hasta: document.getElementById('filtro-hasta').value,
            monto_min: document.getElementById('filtro-monto-min').value,
            monto_max: document.getElementById('filtro-monto-max').value
        });
        try {
            var d = await P.api('/membresias?' + parametros.toString());
            pintarResumen(d.resumen);
            dibujarFilas(d.datos);
            dibujarPaginacion(d);
            tablaVacia.classList.toggle('hidden', d.datos.length > 0);
        } catch (e) {
            if (e.estado !== 401) mostrarAviso(e.message || 'No se pudieron cargar las membresías.', false);
        } finally {
            tabla.style.opacity = '1';
        }
    }

    /* ----- Paquetes de publicación (catálogo que ven vendedores e inmobiliarias) ----- */
    function $(id) { return document.getElementById(id); }
    var plural = function (n, uno, varios) { return conPuntos(n) + ' ' + (n === 1 ? uno : varios); };

    var paquetes = [];
    var editando = null;
    var fondo = $('pp-fondo');
    var CAMPOS = ['nombre', 'cantidad', 'dias', 'precio'];

    function buscarPaquete(id) { return paquetes.filter(function (q) { return String(q.id) === String(id); })[0]; }

    function pintarPaquetes() {
        var cont = $('paquetes-pub');
        if (!paquetes.length) {
            cont.innerHTML = '<p class="pq-vacio" style="grid-column:1/-1">Aún no hay paquetes. Crea el primero con «Nuevo paquete».</p>';
            return;
        }
        cont.innerHTML = paquetes.map(function (q) {
            var unidad = q.cantidad > 0 ? Math.round(q.precio / q.cantidad) : 0;
            return '<div class="pq-card' + (q.activo ? '' : ' pq-off') + '">' +
                '<span class="pq-ico"><i class="fa-solid ' + (q.cantidad === 1 ? 'fa-house' : 'fa-layer-group') + '"></i></span>' +
                '<div class="pq-cuerpo">' +
                    '<p class="pq-nombre">' + P.esc(q.nombre) + '<span class="pq-chip' + (q.activo ? '' : ' off') + '">' + (q.activo ? 'Activo' : 'Inactivo') + '</span></p>' +
                    '<p class="pq-meta">' + plural(q.cantidad, 'propiedad', 'propiedades') + ' · ' + q.dias + ' días cada una</p>' +
                    '<p class="pq-meta">' + (q.cantidad > 1 ? pesos(unidad) + ' por propiedad' : 'Una sola propiedad') + '</p>' +
                '</div>' +
                '<p class="pq-precio">' + pesos(q.precio) + '</p>' +
                '<div class="pq-pie">' +
                    '<span class="pq-meta">' + (q.activo ? 'Visible para vendedores e inmobiliarias' : 'Oculto: no se puede comprar') + '</span>' +
                    '<div class="pq-acc">' +
                        '<button type="button" class="pq-btn" data-editar="' + q.id + '" title="Editar"><i class="fa-solid fa-pen"></i></button>' +
                        '<button type="button" class="pq-btn" data-activar="' + q.id + '" title="' + (q.activo ? 'Desactivar' : 'Activar') + '"><i class="fa-solid ' + (q.activo ? 'fa-eye-slash' : 'fa-eye') + '"></i></button>' +
                        '<button type="button" class="pq-btn" data-borrar="' + q.id + '" title="Borrar"><i class="fa-solid fa-trash"></i></button>' +
                    '</div>' +
                '</div>' +
            '</div>';
        }).join('');
    }

    async function cargarPaquetes() {
        try {
            var r = await P.api('/membresias/paquetes-publicacion');
            paquetes = r.paquetes;
            pintarPaquetes();
        } catch (e) {
            if (e.estado !== 401) mostrarAviso(e.message || 'No se pudieron cargar los paquetes.', false);
        }
    }

    function precioUnidad() {
        var c = parseInt($('pp-cantidad').value, 10) || 0;
        var pr = parseInt($('pp-precio').value, 10) || 0;
        $('pp-unidad').textContent = c > 0 ? pesos(pr / c) : '$0';
    }

    function limpiarErrores() { CAMPOS.forEach(function (c) { $('pp-err-' + c).textContent = ''; }); }

    function abrir(q) {
        editando = q ? q.id : null;
        limpiarErrores();
        $('pp-titulo').textContent = q ? 'Editar paquete' : 'Nuevo paquete';
        $('pp-nombre').value = q ? q.nombre : '';
        $('pp-cantidad').value = q ? q.cantidad : '';
        $('pp-dias').value = q ? q.dias : 60;
        $('pp-precio').value = q ? q.precio : '';
        $('pp-activo').checked = q ? !!q.activo : true;
        precioUnidad();
        fondo.classList.add('abierto');
        $('pp-nombre').focus();
    }

    function cerrar() { fondo.classList.remove('abierto'); editando = null; }

    // El PUT pide todos los campos: para activar/desactivar se manda el paquete completo
    function cuerpoDe(q, cambios) {
        return Object.assign({ nombre: q.nombre, cantidad: q.cantidad, dias: q.dias, precio: q.precio, activo: q.activo, orden: q.orden }, cambios || {});
    }

    $('pp-form').addEventListener('submit', async function (evento) {
        evento.preventDefault();
        limpiarErrores();
        var boton = $('pp-guardar');
        var cuerpo = {
            nombre: $('pp-nombre').value.trim(), cantidad: $('pp-cantidad').value,
            dias: $('pp-dias').value, precio: $('pp-precio').value, activo: $('pp-activo').checked
        };
        boton.disabled = true;
        try {
            var r = editando
                ? await P.api('/membresias/paquetes-publicacion/' + editando, { metodo: 'PUT', cuerpo: cuerpo })
                : await P.api('/membresias/paquetes-publicacion', { metodo: 'POST', cuerpo: cuerpo });
            paquetes = r.paquetes;
            pintarPaquetes();
            cerrar();
            mostrarAviso(r.mensaje, true);
        } catch (e) {
            var errores = (e.datos && e.datos.errors) || {};
            var hubo = false;
            CAMPOS.forEach(function (c) {
                if (errores[c]) { $('pp-err-' + c).textContent = errores[c][0]; hubo = true; }
            });
            if (!hubo) mostrarAviso(e.message, false);
        } finally {
            boton.disabled = false;
        }
    });

    $('pp-nuevo').addEventListener('click', function () { abrir(null); });
    $('pp-cancelar').addEventListener('click', cerrar);
    fondo.addEventListener('mousedown', function (e) { if (e.target === fondo) cerrar(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && fondo.classList.contains('abierto')) cerrar(); });
    ['pp-cantidad', 'pp-precio'].forEach(function (id) { $(id).addEventListener('input', precioUnidad); });

    $('paquetes-pub').addEventListener('click', async function (evento) {
        var editar = evento.target.closest('[data-editar]');
        if (editar) { var q = buscarPaquete(editar.getAttribute('data-editar')); if (q) abrir(q); return; }

        var activar = evento.target.closest('[data-activar]');
        if (activar) {
            var a = buscarPaquete(activar.getAttribute('data-activar'));
            if (!a) return;
            activar.disabled = true;
            try {
                var r = await P.api('/membresias/paquetes-publicacion/' + a.id, { metodo: 'PUT', cuerpo: cuerpoDe(a, { activo: !a.activo }) });
                paquetes = r.paquetes; pintarPaquetes(); mostrarAviso(r.mensaje, true);
            } catch (e) { mostrarAviso(e.message, false); activar.disabled = false; }
            return;
        }

        var borrar = evento.target.closest('[data-borrar]');
        if (borrar) {
            var b = buscarPaquete(borrar.getAttribute('data-borrar'));
            if (!b) return;
            if (!window.confirm('¿Borrar el paquete «' + b.nombre + '»? Ya no se podrá comprar. Lo que las cuentas ya compraron no cambia.')) return;
            borrar.disabled = true;
            try {
                var rb = await P.api('/membresias/paquetes-publicacion/' + b.id, { metodo: 'DELETE' });
                paquetes = rb.paquetes; pintarPaquetes(); mostrarAviso(rb.mensaje, true);
            } catch (e) { mostrarAviso(e.message, false); borrar.disabled = false; }
        }
    });

    /* Compras de paquetes de publicación */
    var ROLES = { vendedor: 'Vendedor', inmobiliaria: 'Inmobiliaria' };

    async function cargarComprasPaquetes(pagina) {
        var cuerpo = $('tabla-compras-pp');
        try {
            var rol = $('pp-filtro-rol').value;
            var d = await P.api('/membresias/paquetes-publicacion/compras?page=' + (pagina || 1) + (rol ? '&rol=' + rol : ''));
            cuerpo.innerHTML = d.datos.map(function (c) {
                var agotado = c.restantes === 0;
                return '<tr class="transition-colors hover:bg-slate-800/40">' +
                    '<td class="px-5 py-3.5"><p class="truncate font-semibold text-slate-200">' + P.esc(c.usuario) + '</p>' +
                        '<p class="truncate text-xs text-slate-500">' + P.esc(c.correo || '') + (c.rol ? ' · ' + P.esc(ROLES[c.rol] || c.rol) : '') + '</p></td>' +
                    '<td class="px-5 py-3.5"><p class="font-semibold text-slate-200">' + P.esc(c.paquete) + '</p>' +
                        '<p class="text-xs text-slate-500">' + plural(c.cantidad, 'propiedad', 'propiedades') + ' · ' + c.dias + ' días</p></td>' +
                    '<td class="px-5 py-3.5"><p class="font-semibold text-slate-200">' + pesos(c.precio) + '</p>' +
                        '<p class="text-xs text-slate-500">' + P.esc(c.referencia || 'Sin referencia') + '</p></td>' +
                    '<td class="px-5 py-3.5 text-xs text-slate-400">' + fecha(c.comprado) + '</td>' +
                    '<td class="px-5 py-3.5"><span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ' +
                        (agotado ? 'bg-slate-500/10 text-slate-400' : 'bg-emerald-500/10 text-emerald-300') + '">' +
                        c.usadas + ' usadas · ' + c.restantes + ' disponibles</span></td>' +
                '</tr>';
            }).join('');
            $('compras-vacia-pp').classList.toggle('hidden', d.datos.length > 0);
            $('compras-info-pp').textContent = d.total === 0 ? 'Sin resultados' : 'Mostrando ' + d.desde + '–' + d.hasta + ' de ' + d.total + ' compras';

            var cont = $('compras-botones-pp');
            cont.innerHTML = '';
            if (d.ultima_pagina > 1) {
                [['<i class="fa-solid fa-chevron-left"></i>', d.pagina_actual - 1, d.pagina_actual <= 1],
                 ['<i class="fa-solid fa-chevron-right"></i>', d.pagina_actual + 1, d.pagina_actual >= d.ultima_pagina]].forEach(function (x) {
                    var b = document.createElement('button');
                    b.type = 'button'; b.innerHTML = x[0]; b.disabled = x[2];
                    b.className = 'grid h-8 min-w-[2rem] place-items-center rounded-lg border border-slate-800 px-2 text-xs font-medium text-slate-400 transition-all hover:bg-slate-800 hover:text-slate-200' + (x[2] ? ' cursor-not-allowed opacity-40' : '');
                    if (!x[2]) b.addEventListener('click', function () { cargarComprasPaquetes(x[1]); });
                    cont.appendChild(b);
                });
            }
        } catch (e) {
            if (e.estado !== 401) mostrarAviso(e.message || 'No se pudieron cargar las compras de paquetes.', false);
        }
    }
    $('pp-filtro-rol').addEventListener('change', function () { cargarComprasPaquetes(1); });

    /* ----- Compras de paquetes del sistema anterior (pestaña de historial) ----- */
    var ESTADOS_COMPRA = {
        vigente:    { texto: 'Vigente',    clase: 'bg-emerald-500/10 text-emerald-300', punto: 'bg-emerald-400' },
        por_vencer: { texto: 'Por vencer', clase: 'bg-amber-500/10 text-amber-300',     punto: 'bg-amber-400' },
        vencido:    { texto: 'Vencido',    clase: 'bg-slate-500/10 text-slate-400',     punto: 'bg-slate-500' }
    };

    async function cargarCompras(pagina, suf) {
        suf = suf || '';
        var cuerpo = document.getElementById('tabla-compras' + suf);
        try {
            var rol = suf === '-vend' ? '&rol=vendedor' : (suf === '-inmo' ? '&rol=inmobiliaria' : '');
            var d = await P.api('/membresias/compras-paquetes?page=' + (pagina || 1) + rol);
            cuerpo.innerHTML = d.datos.map(function (c) {
                var e = ESTADOS_COMPRA[c.estado] || ESTADOS_COMPRA.vigente;
                var extra = c.estado === 'vencido' ? '' : ' · faltan ' + c.dias_restantes + ' d';
                return '<tr class="transition-colors hover:bg-slate-800/40">' +
                    '<td class="px-5 py-3.5"><p class="truncate font-semibold text-slate-200">' + P.esc(c.usuario) + '</p>' +
                        '<p class="truncate text-xs text-slate-500">' + P.esc(c.correo || '') + '</p></td>' +
                    '<td class="px-5 py-3.5"><p class="font-semibold text-slate-200">' + P.esc(c.paquete) + '</p>' +
                        '<p class="text-xs text-slate-500">' + (c.zona ? 'Zona ' + P.esc(c.zona) + ' · ' : '') + 'Plan ' + P.esc(c.plan.toLowerCase()) + '</p></td>' +
                    '<td class="px-5 py-3.5"><p class="font-semibold text-slate-200">' + pesos(c.precio) + '</p>' +
                        '<p class="text-xs text-slate-500">' + P.esc(c.referencia || 'Sin referencia') + '</p></td>' +
                    '<td class="px-5 py-3.5 text-xs text-slate-400">' + fecha(c.fecha_inicio) + ' → ' + fecha(c.fecha_fin) + '<span class="text-slate-600">' + extra + '</span></td>' +
                    '<td class="px-5 py-3.5 text-slate-300">' + c.usados + ' de ' + c.cupos + '</td>' +
                    '<td class="px-5 py-3.5"><span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ' + e.clase + '">' +
                        '<span class="h-1.5 w-1.5 rounded-full ' + e.punto + '"></span>' + e.texto + '</span></td>' +
                '</tr>';
            }).join('');
            document.getElementById('compras-vacia' + suf).classList.toggle('hidden', d.datos.length > 0);
            document.getElementById('compras-info' + suf).textContent =
                d.total === 0 ? 'Sin resultados' : 'Mostrando ' + d.desde + '–' + d.hasta + ' de ' + d.total + ' compras';

            var cont = document.getElementById('compras-botones' + suf);
            cont.innerHTML = '';
            if (d.ultima_pagina > 1) {
                [['<i class="fa-solid fa-chevron-left"></i>', d.pagina_actual - 1, d.pagina_actual <= 1],
                 ['<i class="fa-solid fa-chevron-right"></i>', d.pagina_actual + 1, d.pagina_actual >= d.ultima_pagina]].forEach(function (x) {
                    var b = document.createElement('button');
                    b.type = 'button'; b.innerHTML = x[0]; b.disabled = x[2];
                    b.className = 'grid h-8 min-w-[2rem] place-items-center rounded-lg border border-slate-800 px-2 text-xs font-medium text-slate-400 transition-all hover:bg-slate-800 hover:text-slate-200' + (x[2] ? ' cursor-not-allowed opacity-40' : '');
                    if (!x[2]) b.addEventListener('click', function () { cargarCompras(x[1], suf); });
                    cont.appendChild(b);
                });
            }
        } catch (e) {
            if (e.estado !== 401) mostrarAviso(e.message || 'No se pudieron cargar las compras de paquetes.', false);
        }
    }

    /* ----- Propiedades gratuitas (cuentas nuevas) ----- */
    (async function () {
        var campo = document.getElementById('gratis-nuevas');
        var boton = document.getElementById('gratis-guardar');
        if (!campo || !boton) return;
        try {
            var g = await P.api('/membresias/gratis');
            campo.value = g.nuevas;
        } catch (e) {
            if (e.estado !== 401) mostrarAviso(e.message || 'No se pudo cargar el número de publicaciones gratis.', false);
        }
        boton.addEventListener('click', async function () {
            boton.disabled = true;
            try {
                var r = await P.api('/membresias/gratis', { metodo: 'PUT', cuerpo: { nuevas: campo.value } });
                campo.value = r.nuevas;
                mostrarAviso(r.mensaje, true);
            } catch (e) {
                if (e.estado !== 401) mostrarAviso((e.datos && e.datos.errors && e.datos.errors.nuevas ? e.datos.errors.nuevas[0] : e.message) || 'No se pudo guardar.', false);
            } finally {
                boton.disabled = false;
            }
        });
    })();

    /* ----- Pestañas ----- */
    document.querySelector('.tb-barra').addEventListener('click', function (e) {
        var b = e.target.closest('[data-tab]');
        if (!b) return;
        document.querySelectorAll('.tb-tab').forEach(function (t) { t.classList.toggle('activo', t === b); });
        document.querySelectorAll('.tb-panel').forEach(function (p) {
            p.classList.toggle('activo', p.id === 'tab-' + b.getAttribute('data-tab'));
        });
    });

    /* ----- Eventos ----- */
    document.getElementById('buscar').addEventListener('input', function () {
        clearTimeout(temporizador);
        temporizador = setTimeout(function () { cargar(1); }, 350);
    });

    // Cada filtro vuelve a cargar la tabla cuando cambia
    ['filtro-estado', 'filtro-plan', 'filtro-desde', 'filtro-hasta', 'filtro-monto-min', 'filtro-monto-max'].forEach(function (id) {
        document.getElementById(id).addEventListener('change', function () { cargar(1); });
    });

    // Botón "Limpiar filtros"
    document.getElementById('filtro-limpiar').addEventListener('click', function () {
        ['buscar', 'filtro-estado', 'filtro-plan', 'filtro-desde', 'filtro-hasta', 'filtro-monto-min', 'filtro-monto-max']
            .forEach(function (id) { document.getElementById(id).value = ''; });
        cargar(1);
    });

    document.addEventListener('click', async function (evento) {
        var cancelar = evento.target.closest('[data-cancelar]');
        if (cancelar) {
            if (!window.confirm('¿Cancelar esta membresía? La cuenta dejará de tener posicionamiento. Esta acción no se puede deshacer.')) return;
            cancelar.disabled = true;
            try {
                var r = await P.api('/membresias/' + cancelar.getAttribute('data-cancelar') + '/cancelar', { metodo: 'POST' });
                mostrarAviso(r.mensaje, true);
                cargar(paginaActual);
            } catch (e) {
                mostrarAviso(e.message, false);
                cancelar.disabled = false;
            }
        }
    });

    // Cuando el panel confirma la sesión, pedimos los datos
    P.listo.then(function () { cargar(1); cargarPaquetes(); cargarComprasPaquetes(1); cargarCompras(1); }).catch(function () {});
})();