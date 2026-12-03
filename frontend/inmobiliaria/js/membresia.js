(function () {
    'use strict';

    var I = window.Inmobiliaria;
    var paquetes = null;

    function $(id) { return document.getElementById(id); }

    var ESTADOS_PAGO = { aprobado: ['Aprobado', 'activo'], pendiente: ['Pendiente', 'pendiente'], rechazado: ['Rechazado', 'inactivo'], anulado: ['Anulado', 'inactivo'], error: ['Error', 'inactivo'] };

    async function cargar() {
        if (!paquetes) paquetes = window.PaquetesPublicacion.montar($('paquetes'), {
            api: I.api, toast: I.toast, alCambiar: function () { cargarPagos(1).catch(function (e) { I.toast(e.message); }); }
        });
        await cargarPagos();
    }

    var paginaPagos = 1;

    async function cargarPagos(nueva) {
        if (nueva) paginaPagos = nueva;
        var f = $('d-pagos-filtros');
        var err = $('d-pagos-error');
        err.hidden = true;
        if (f.desde.value && f.hasta.value && f.hasta.value < f.desde.value) {
            err.textContent = 'La fecha final debe ser igual o posterior a la inicial.';
            err.hidden = false;
            return;
        }
        var q = ['pagina=' + paginaPagos, 'por_pagina=10'];
        ['estado', 'propiedad_id', 'desde', 'hasta'].forEach(function (k) {
            if (f[k].value) q.push(k + '=' + encodeURIComponent(f[k].value));
        });
        var r = await I.api('/membresia/pagos?' + q.join('&'));
        if (!r.data.length && paginaPagos > 1) return cargarPagos(paginaPagos - 1);

        var sel = f.propiedad_id;
        if (sel.options.length <= 2 && r.publicaciones.length) {
            sel.insertAdjacentHTML('beforeend', r.publicaciones.map(function (p) {
                return '<option value="' + p.id + '">' + I.esc(p.titulo) + '</option>';
            }).join(''));
        }

        $('d-pagos-total').textContent = r.meta.total + (r.meta.total === 1 ? ' pago' : ' pagos') +
            ' · Aprobado: ' + I.cop(r.total_aprobado);
        $('d-pagos').innerHTML = r.data.length
            ? '<table class="i-tabla"><thead><tr><th>Fecha</th><th>Publicación</th><th>Plan</th><th class="der">Valor</th><th>Medio</th><th>Referencia</th><th>Estado</th></tr></thead><tbody>' +
              r.data.map(function (x) {
                  var e = ESTADOS_PAGO[x.estado] || [x.estado, 'pendiente'];
                  return '<tr><td>' + I.esc(I.fecha(x.fecha)) + '</td>' +
                      '<td>' + I.esc(x.publicacion || (/^(Paquete|Individual)/.test(x.plan) ? 'Paquete de publicaciones' : 'Toda la cuenta')) + '</td><td>' + I.esc(x.plan) + '</td>' +
                      '<td class="der">' + I.cop(x.monto) + '</td><td>' + I.esc(x.metodo || '—') + '</td><td>' + I.esc(x.referencia) + '</td>' +
                      '<td><span class="v-insignia ' + e[1] + '">' + e[0] + '</span></td></tr>';
              }).join('') + '</tbody></table>'
            : '<div class="v-vacio"><i class="fa-solid fa-receipt"></i>No hay pagos con estos filtros.</div>';

        if (window.PanelExtra) window.PanelExtra.paginador($('d-pagos-paginador'), r.meta, function (n) {
            cargarPagos(n).then(function () { $('d-pagos').scrollIntoView({ behavior: 'smooth', block: 'start' }); })
                .catch(function (e) { I.toast(e.message); });
        });
    }

    $('d-pagos-filtros').addEventListener('change', function () { cargarPagos(1).catch(function (e) { I.toast(e.message); }); });
    $('d-pagos-filtros').addEventListener('submit', function (e) { e.preventDefault(); });
    $('d-pagos-limpiar').addEventListener('click', function () {
        $('d-pagos-filtros').reset();
        cargarPagos(1).catch(function (e) { I.toast(e.message); });
    });

    (async function () {
        if (!await I.iniciar('membresia')) return;
        try {
            await cargar();
            $('d-cargando').hidden = true;
            $('d-panel').hidden = false;
            var hashReal = (window.UMBRAL_RUTA || location).hash;
            var destino = hashReal && document.getElementById(hashReal.slice(1));
            if (destino) destino.scrollIntoView({ block: 'start' });
        } catch (err) {
            $('d-cargando').innerHTML = '<i class="fa-solid fa-triangle-exclamation"></i>' + I.esc(err.message);
        }
    })();
})();
