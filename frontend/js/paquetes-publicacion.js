/* UMBRAL — Paquetes de publicación (panel del vendedor y panel de la inmobiliaria).
   Muestra lo que la cuenta puede publicar (gratis y de paquete), los paquetes para comprar,
   cuándo se elimina cada propiedad publicada y las compras hechas.
   API (con el prefijo de cada panel): GET /paquetes-publicacion · POST /paquetes-publicacion/comprar {paquete_id}

   Uso: PaquetesPublicacion.montar(contenedor, { api: V.api, toast: V.toast, alCambiar: recargar })
        → devuelve { cargar } para volver a pedir los datos. */
(function () {
    'use strict';

    var CSS =
        '.pp-caja { display: grid; gap: 18px; padding: 22px 24px; }' +
        '.pp-cab { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; }' +
        '.pp-cab h2 { margin: 0; font-size: 1.15rem; }' +
        '.pp-cab p { margin: 4px 0 0; max-width: 60ch; }' +
        '.pp-saldo { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr)); gap: 12px; }' +
        '.pp-saldo div { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border: 1px solid var(--campo-borde); border-radius: 16px; background: var(--campo); }' +
        '.pp-saldo i { display: grid; place-items: center; flex: none; width: 40px; height: 40px; border-radius: 12px; color: #fff; background: linear-gradient(135deg, var(--op-1), var(--op-2)); }' +
        '.pp-saldo b { display: block; font-size: 1.35rem; line-height: 1.1; color: var(--texto); }' +
        '.pp-saldo small { color: var(--texto-suave); font-size: .78rem; }' +
        '.pp-lista { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(190px, 100%), 1fr)); gap: 12px; }' +
        '.pp-paq { display: grid; gap: 6px; align-content: start; padding: 16px; border: 1px solid var(--campo-borde); border-radius: 16px; background: var(--campo); }' +
        '.pp-paq h3 { margin: 0; font-size: .95rem; color: var(--texto); }' +
        '.pp-paq .pp-precio { font-size: 1.45rem; font-weight: 800; color: var(--texto); }' +
        '.pp-paq ul { margin: 0 0 6px; padding-left: 18px; display: grid; gap: 2px; font-size: .8rem; color: var(--texto-suave); }' +
        '.pp-paq .v-btn { justify-content: center; }' +
        '.pp-sub { margin: 0; font-size: .95rem; color: var(--texto); }' +
        '.pp-tabla-caja { overflow-x: auto; border: 1px solid var(--campo-borde); border-radius: 16px; }' +
        '.pp-tabla { width: 100%; min-width: 30rem; border-collapse: collapse; font-size: .84rem; }' +
        '.pp-tabla th, .pp-tabla td { padding: 10px 14px; text-align: left; border-bottom: 1px solid var(--campo-borde); color: var(--texto); }' +
        '.pp-tabla th { font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: var(--texto-suave); }' +
        '.pp-tabla tr:last-child td { border-bottom: 0; }' +
        '.pp-tabla .num { text-align: right; white-space: nowrap; }' +
        '.pp-chip { display: inline-flex; align-items: center; gap: 5px; padding: 2px 9px; border-radius: 999px; font-size: .72rem; font-weight: 700; color: var(--texto-suave); background: var(--neutro-fondo); }' +
        '.pp-chip.gratis { color: var(--ok); background: var(--ok-fondo); }' +
        '.pp-chip.pronto { color: var(--aviso); background: var(--aviso-fondo); }' +
        '.pp-vacio { padding: 14px; text-align: center; font-size: .84rem; color: var(--texto-suave); }';

    function estilos() {
        if (document.getElementById('pp-estilos')) return;
        var s = document.createElement('style');
        s.id = 'pp-estilos';
        s.textContent = CSS;
        document.head.appendChild(s);
    }

    function esc(t) {
        return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function cop(n) { return '$' + String(Math.round(Number(n) || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
    function fecha(iso) {
        return iso ? new Date(iso).toLocaleDateString('es-CO', { timeZone: 'America/Bogota', day: 'numeric', month: 'short', year: 'numeric' }) : '—';
    }
    function plural(n, uno, varios) { return Number(n) + ' ' + (Number(n) === 1 ? uno : varios); }

    function montar(cont, opts) {
        estilos();
        var datos = null;
        cont.classList.add('pp-caja');
        cont.innerHTML = '<p class="v-nota"><i class="fa-solid fa-spinner fa-spin"></i> Cargando paquetes…</p>';

        function htmlSaldo() {
            return '<div class="pp-saldo">' +
                '<div><i class="fa-solid fa-gift"></i><span><b>' + Number(datos.gratis_disponibles) + '</b>' +
                    '<small>' + (Number(datos.gratis_disponibles) === 1 ? 'publicación gratis' : 'publicaciones gratis') + ' · ' + Number(datos.dias_gratis) + ' días</small></span></div>' +
                '<div><i class="fa-solid fa-layer-group"></i><span><b>' + Number(datos.cupos_disponibles) + '</b>' +
                    '<small>' + (Number(datos.cupos_disponibles) === 1 ? 'publicación de paquete disponible' : 'publicaciones de paquete disponibles') + '</small></span></div>' +
                '<div><i class="fa-solid fa-house-circle-check"></i><span><b>' + datos.publicaciones.length + '</b>' +
                    '<small>' + (datos.publicaciones.length === 1 ? 'propiedad en el portal' : 'propiedades en el portal') + '</small></span></div>' +
            '</div>';
        }

        function htmlPaquetes() {
            if (!datos.paquetes.length) return '<div class="pp-vacio">Por ahora no hay paquetes disponibles.</div>';
            return '<div class="pp-lista">' + datos.paquetes.map(function (p) {
                var unidad = p.cantidad > 1 ? '<li>' + cop(p.precio / p.cantidad) + ' por propiedad</li>' : '';
                return '<article class="pp-paq">' +
                    '<h3>' + esc(p.nombre) + '</h3>' +
                    '<span class="pp-precio">' + cop(p.precio) + '</span>' +
                    '<ul><li>' + plural(p.cantidad, 'propiedad', 'propiedades') + '</li><li>' + Number(p.dias) + ' días publicada cada una</li>' + unidad + '</ul>' +
                    '<button type="button" class="v-btn v-btn-principal v-btn-mini" data-pp-comprar="' + p.id + '"><i class="fa-solid fa-cart-shopping"></i> Comprar</button>' +
                '</article>';
            }).join('') + '</div>';
        }

        function htmlPublicaciones() {
            var lista = datos.publicaciones;
            if (!lista.length) return '<div class="pp-vacio">Todavía no tienes propiedades publicadas.</div>';
            return '<div class="pp-tabla-caja"><table class="pp-tabla"><thead><tr><th>Propiedad</th><th>Tipo</th><th>Se elimina el</th><th class="num">Quedan</th></tr></thead><tbody>' +
                lista.map(function (x) {
                    var d = x.dias_restantes;
                    var quedan = d == null ? '—' : (d === 0 ? 'Hoy' : plural(d, 'día', 'días'));
                    return '<tr><td>' + esc(x.titulo) + (x.estado === 'pausada' ? ' <span class="pp-chip">Pausada</span>' : '') +
                        '<br><small class="v-nota">' + esc(x.ciudad || '') + '</small></td>' +
                        '<td>' + (x.es_gratis ? '<span class="pp-chip gratis"><i class="fa-solid fa-gift"></i>Gratis</span>' : '<span class="pp-chip"><i class="fa-solid fa-layer-group"></i>Paquete</span>') + '</td>' +
                        '<td>' + esc(fecha(x.publicada_hasta)) + '</td>' +
                        '<td class="num">' + (d != null && d <= 5 ? '<span class="pp-chip pronto">' + quedan + '</span>' : quedan) + '</td></tr>';
                }).join('') + '</tbody></table></div>';
        }

        function htmlCompras() {
            if (!datos.compras.length) return '';
            return '<h3 class="pp-sub">Tus compras</h3>' +
                '<div class="pp-tabla-caja"><table class="pp-tabla"><thead><tr><th>Paquete</th><th>Comprado</th><th class="num">Valor</th><th class="num">Usadas</th><th class="num">Quedan</th></tr></thead><tbody>' +
                datos.compras.map(function (c) {
                    return '<tr><td>' + esc(c.nombre) + '<br><small class="v-nota">' + Number(c.dias) + ' días cada propiedad</small></td>' +
                        '<td>' + esc(fecha(c.comprado_en)) + '</td><td class="num">' + cop(c.precio) + '</td>' +
                        '<td class="num">' + Number(c.usadas) + ' de ' + Number(c.cantidad) + '</td><td class="num">' + Number(c.restantes) + '</td></tr>';
                }).join('') + '</tbody></table></div>';
        }

        function pintar() {
            cont.innerHTML =
                '<div class="pp-cab"><div><h2><i class="fa-solid fa-layer-group"></i> Paquetes de publicación</h2>' +
                    '<p class="v-nota">La publicación gratis de tu cuenta dura ' + Number(datos.dias_gratis) + ' días y no se recupera al vencer. ' +
                    'Para publicar más, compra un paquete: cada propiedad que publiques gasta una publicación y queda en el portal los días del paquete. ' +
                    'Al vencer, la propiedad se elimina del portal y te avisamos.</p></div></div>' +
                htmlSaldo() +
                htmlPaquetes() +
                '<p class="v-nota"><i class="fa-solid fa-circle-info"></i> ' + (datos.simulado
                    ? 'Pago simulado (modo pruebas): el paquete se activa al instante.'
                    : 'El pago se hace en ' + esc(datos.pasarela || 'la pasarela de pagos') + ' con tarjeta, PSE o Nequi; el paquete se activa cuando el pago queda aprobado.') +
                    ' Si tienes propiedades en espera de pago, se publican solas al comprar.</p>' +
                '<h3 class="pp-sub">Tus propiedades en el portal</h3>' +
                htmlPublicaciones() +
                htmlCompras();
        }

        async function cargar() {
            try {
                datos = await opts.api('/paquetes-publicacion');
                pintar();
            } catch (e) {
                if (e.message !== 'Sin acceso') cont.innerHTML = '<p class="v-nota"><i class="fa-solid fa-triangle-exclamation"></i> ' + esc(e.message || 'No se pudieron cargar los paquetes.') + '</p>';
            }
            return datos;
        }

        cont.addEventListener('click', async function (e) {
            var b = e.target.closest('[data-pp-comprar]');
            if (!b || !datos) return;
            var p = datos.paquetes.filter(function (x) { return String(x.id) === b.getAttribute('data-pp-comprar'); })[0];
            if (!p) return;
            if (!window.confirm('¿Comprar ' + p.nombre + ' (' + plural(p.cantidad, 'propiedad', 'propiedades') + ', ' + p.dias + ' días cada una) por ' + cop(p.precio) + '?' +
                (datos.simulado ? '\n(Pago simulado: modo pruebas)' : '\nTe llevaremos a ' + (datos.pasarela || 'la pasarela de pagos') + ' para pagar.'))) return;
            b.disabled = true;
            try {
                var r = await opts.api('/paquetes-publicacion/comprar', { metodo: 'POST', datos: { paquete_id: p.id } });
                if (r.checkout_url) { opts.toast(r.message); window.location.href = r.checkout_url; return; }
                opts.toast(r.message);
                await cargar();
                if (opts.alCambiar) opts.alCambiar();
            } catch (err) {
                if (err.message !== 'Sin acceso') opts.toast(err.message);
                b.disabled = false;
            }
        });

        cargar();
        return { cargar: cargar };
    }

    window.PaquetesPublicacion = { montar: montar };
})();
