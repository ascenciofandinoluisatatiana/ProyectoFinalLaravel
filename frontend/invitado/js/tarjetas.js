    /* ============ render ============ */
    function card(p, i) {
      const s = SELLERS[p.seller], rent = p.op === 'arriendo', fav = favs.includes(p.id);
      return `<article class="pcard${p.paga ? ' is-dest' : ''}" style="--i:${i || 0}">
    <div class="pimg" style="${imgStyle(p)}" data-open="${p.id}">${icon(p)}
      <div class="badges"><span class="b ${rent ? 'b-rent' : 'b-sale'}">${t(rent ? 'rental' : 'sale')}</span>${p.paga ? `<span class="b b-dest" title="${t('featured_tip')}"><i class="fa-solid fa-star"></i>${t('featured')}</span>` : ''}
      ${p.ver ? `<span class="b b-ver"><i class="fa-solid fa-circle-check"></i>${t('verified')}</span>` : ''}</div>
      <button class="fav ${fav ? 'on' : ''}" data-fav="${p.id}"><i class="${fav ? 'fa-solid' : 'fa-regular'} fa-heart"></i></button>
    </div>
    <div class="pbody">
      <div class="price">${cop(p.price)}${rent ? `<small> ${t('per_month')}</small>` : ''}</div>
      <div class="ptitle">${esc(title(p))}</div>
      <div class="loc"><i class="fa-solid fa-location-dot"></i>${esc(ubic(p))}</div>
      <div class="specs">
        ${p.beds ? `<span><i class="fa-solid fa-bed"></i>${p.beds}</span>` : ''}
        ${p.baths ? `<span><i class="fa-solid fa-bath"></i>${p.baths}</span>` : ''}
        ${p.park ? `<span><i class="fa-solid fa-car"></i>${p.park}</span>` : ''}
        <span><i class="fa-solid fa-ruler-combined"></i>${p.area.toLocaleString('es-CO')} ${t('m2')}</span>
      </div>
      <div class="mini-seller"><div class="avatar" translate="no">${esc(s.ini)}</div><div><b>${esc(s.name)}</b><small>${t(s.kind === 'agency' ? 'agency' : 'person')}</small></div></div>
      <div class="pactions">
        <button class="btn btn-ghost btn-sm" data-open="${p.id}"><i class="fa-solid fa-eye"></i>${t('details')}</button>
        <button class="btn btn-primary btn-sm" data-contact="${p.id}"><i class="fa-solid fa-comments"></i>${t('contact_cta')}</button>
      </div>
    </div></article>`;
    }
    function ubic(p) {
      const n = x => String(x || '').toLowerCase().normalize('NFD').replace(/[^a-z]/g, '');
      return p.barrio + ' · ' + p.city + (p.dept && n(p.dept) !== n(p.city) ? ', ' + p.dept : '')
    }
    function filtersActive() { return !!(S.q || S.type || S.dept || S.city || S.barrio || S.max || S.beds || S.seller !== null || S.favOnly) }
    function skeletonHTML() { return Array.from({ length: 8 }, () => `<article class="pcard sk"><div class="pimg sk-b"></div><div class="pbody"><span class="sk-l w60"></span><span class="sk-l w90"></span><span class="sk-l w40"></span><div class="pactions"><span class="sk-b sk-btn"></span><span class="sk-b sk-btn"></span></div></div></article>`).join('') }
    // Carrusel viejo de la zona premium: ya no existe (se deja para quien todavía la llame)
    function premNavUpdate() {}
    function cardsHTML(r) {
      if (typeof LOADING !== 'undefined' && LOADING) return skeletonHTML();
      return r.map((p, i) => card(p, i)).join('');
    }

    function render() {
      const r = filtered();
      $('#count').textContent = `${r.length} ${t('n_found')}`;
      $('#cards').innerHTML = r.length ? cardsHTML(r) : `<div class="empty"><i class="fa-regular fa-face-frown"></i><p>${t('no_results')}</p></div>`;
      $('#s1').textContent = P.length; $('#s2').textContent = new Set(P.map(p => p.city)).size;
      $('#s3').textContent = SELLERS.length; $('#s4').textContent = P.filter(p => p.ver).length;
      const chip = $('#sellerChip');
      if (S.seller !== null) { chip.style.display = 'inline-flex'; chip.innerHTML = `<i class="fa-solid fa-user"></i>${esc(SELLERS[S.seller].name)} <button id="chipX"><i class="fa-solid fa-xmark"></i></button>` }
      else chip.style.display = 'none';
      if (S.view === 'map') renderMap(r);
    }
    function renderSellers() {
      $('#sellers').innerHTML = SELLERS.map((s, i) => `<div class="scard">
    <div class="top"><div class="avatar" translate="no">${esc(s.ini)}</div><div><h4>${esc(s.name)}</h4><small>${t(s.kind === 'agency' ? 'agency' : 'person')} · ${P.filter(p => p.seller === i).length} ${t('props_n')}</small>
    </div></div>
    <ul><li><i class="fa-solid fa-phone"></i>${esc(s.phone)}</li><li><i class="fa-solid fa-envelope"></i>${esc(s.email)}</li></ul>
    <button class="btn btn-ghost btn-sm" style="width:100%" data-seller="${i}"><i class="fa-solid fa-house"></i>${t('see_props')}</button></div>`).join('');
    }
