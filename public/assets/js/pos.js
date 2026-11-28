/* Staff POS: live order queue with always-visible actions */
(function () {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const grid = $('#grid');
  let tab = 'active';
  let data = { orders: [], history: [], counts: { NEW: 0, READY: 0 } };
  const ends = {};            // order id -> local timestamp when it expires (server-synced)
  const ui = {};              // order id -> 'claim' | 'cancel' (inline confirmation state)
  const known = new Set();    // ids already seen (for new-order alert)
  let first = true;
  let soundOn = false;

  // ---------- Clock ----------
  const clock = () => ($('#clock').textContent = new Date().toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' }));
  clock(); setInterval(clock, 10000);

  // ---------- Sound ----------
  let ctx;
  $('#soundBtn').addEventListener('click', () => {
    if (!POS.sound) return toast('New-order sound is turned off in Settings.', true);
    ctx = ctx || new (window.AudioContext || window.webkitAudioContext)();
    soundOn = !soundOn;
    $('#soundBtn').textContent = soundOn ? '🔔 Sound on' : '🔕 Sound off';
    if (soundOn) beep();
  });
  function beep() {
    if (!soundOn || !ctx) return;
    [0, 0.18].forEach((t) => {
      const o = ctx.createOscillator(); const g = ctx.createGain();
      o.frequency.value = 880; o.connect(g); g.connect(ctx.destination);
      g.gain.setValueAtTime(0.25, ctx.currentTime + t); g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + t + 0.15);
      o.start(ctx.currentTime + t); o.stop(ctx.currentTime + t + 0.16);
    });
  }

  // ---------- Rendering ----------
  function itemsHtml(o) {
    return o.items.map((i) => `
      <div class="o-item"><span class="q">${i.qty}×</span>
        <div><div class="nm">${esc(i.name)}</div>
          ${i.components.length ? `<div class="ulam">${i.components.map((c) => `<span>${esc(c)}</span>`).join('')}</div>` : ''}
        </div></div>`).join('');
  }

  function cardHtml(o) {
    const st = ui[o.id];
    const isReady = o.status === 'READY';
    return `
      <div class="o-head">
        <div>
          <div class="o-code">${esc(o.code)}</div>
          <div class="o-who">${esc(o.customer)}</div>
          <div class="o-sn">Student no. ${esc(o.student_number)}</div>
        </div>
        <div class="right">
          <div class="o-timer" data-timer="${o.id}">--:--</div>
          <div class="o-sub">left to claim</div>
          <div class="o-sub">Placed ${esc(o.created_time)}</div>
        </div>
      </div>
      <div class="o-status"><span class="pill st-${o.status}">${esc(o.status_label)}</span><span class="small muted">#${o.id}</span></div>
      <div class="o-items">${itemsHtml(o)}</div>
      ${o.notes ? `<div class="o-note">📝 ${esc(o.notes)}</div>` : ''}
      <div class="o-total"><span>Total <small>· cash at counter</small></span><span>${peso(o.total)}</span></div>
      <div class="o-confirm-row ${st === 'cancel' ? 'show' : ''}">
        <input data-reason="${o.id}" placeholder="Reason for cancelling (optional)" maxlength="200">
      </div>
      <div class="o-actions">
        <button class="btn btn-cancel ${st === 'cancel' ? 'btn-confirm' : ''}" data-act="cancel" data-id="${o.id}">${st === 'cancel' ? 'CONFIRM CANCEL' : 'CANCEL ORDER'}</button>
        <button class="btn btn-ready" data-act="ready" data-id="${o.id}" ${isReady ? 'disabled' : ''}>${isReady ? 'READY ✓' : 'READY FOR PICKUP'}</button>
        <button class="btn btn-claim ${st === 'claim' ? 'btn-confirm' : ''}" data-act="claim" data-id="${o.id}">${st === 'claim' ? `CONFIRM ${peso(o.total)} PAID` : 'CLAIMED'}</button>
      </div>`;
  }

  function historyHtml(o) {
    return `<div class="o-head"><div><div class="o-code" style="font-size:30px">${esc(o.code)}</div><div class="o-who">${esc(o.customer)}</div><div class="o-sn">Student no. ${esc(o.student_number)}</div></div>
      <div class="right"><span class="pill st-${o.status}">${esc(o.status_label)}</span><div class="o-sub">${esc(o.updated_time)}</div></div></div>
      <div class="o-items">${itemsHtml(o)}</div>
      <div class="o-total"><span>Total</span><span>${peso(o.total)}</span></div>`;
  }

  function visible() {
    const q = $('#search').value.trim().toUpperCase();
    let list = tab === 'history' ? data.history : data.orders;
    if (tab === 'NEW' || tab === 'READY') list = list.filter((o) => o.status === tab);
    if (q) list = list.filter((o) => o.code.includes(q) || o.customer.toUpperCase().includes(q));
    return list;
  }

  function render() {
    $('#cAll').textContent = data.orders.length;
    $('#cNew').textContent = data.counts.NEW;
    $('#cReady').textContent = data.counts.READY;
    if (tab === 'avail') return;
    const list = visible();
    const wanted = new Set(list.map((o) => String(o.id)));
    $$('.o-card', grid).forEach((c) => { if (!wanted.has(c.dataset.id)) c.remove(); });
    $('.pos-empty', grid)?.remove();
    list.forEach((o, idx) => {
      let card = grid.querySelector(`.o-card[data-id="${o.id}"]`);
      const sig = o.status + '|' + (ui[o.id] || '') + '|' + tab;
      if (!card) {
        card = document.createElement('article');
        card.className = 'o-card';
        card.dataset.id = o.id;
        if (!first && !known.has(o.id) && tab !== 'history') card.classList.add('fresh');
      }
      if (card.dataset.sig !== sig) {
        const reason = card.querySelector('[data-reason]')?.value || '';
        card.innerHTML = tab === 'history' ? historyHtml(o) : cardHtml(o);
        const r = card.querySelector('[data-reason]'); if (r) r.value = reason;
        card.dataset.sig = sig;
      }
      card.classList.remove('NEW', 'READY', 'CLAIMED', 'CANCELLED', 'EXPIRED');
      card.classList.add(o.status);
      if (grid.children[idx] !== card) grid.insertBefore(card, grid.children[idx] || null);
    });
    if (!list.length) {
      grid.insertAdjacentHTML('beforeend', `<div class="pos-empty"><b>${tab === 'history' ? 'No finished orders yet today' : 'No orders waiting'}</b>${tab === 'history' ? '' : 'New orders appear here automatically.'}</div>`);
    }
    tickTimers();
  }

  function tickTimers() {
    $$('[data-timer]').forEach((el) => {
      const s = Math.max(0, Math.round((ends[el.dataset.timer] - Date.now()) / 1000));
      el.textContent = fmtTimer(s);
      const warn = POS.expiryWarn;
      el.classList.toggle('warn', warn && s <= 600 && s > 180);
      el.classList.toggle('crit', warn && s <= 180);
      el.closest('.o-card')?.classList.toggle('urgent', warn && s <= 180);
    });
  }
  setInterval(tickTimers, 1000);

  // ---------- Polling (no page refresh needed) ----------
  async function poll() {
    try {
      const r = await api('api/pos-orders.php');
      data = r;
      let fresh = 0;
      r.orders.forEach((o) => {
        ends[o.id] = Date.now() + o.seconds_left * 1000;
        if (!known.has(o.id)) { if (!first) fresh++; }
      });
      render();
      r.orders.forEach((o) => known.add(o.id));
      if (fresh) { beep(); toast(`${fresh} new order${fresh > 1 ? 's' : ''} received`); }
      first = false;
      $('#live').className = 'live'; $('#live').innerHTML = '<span class="dot"></span> Live';
      $('#pausedBanner').classList.toggle('hidden', r.accepting);
    } catch (e) {
      $('#live').className = 'live off'; $('#live').innerHTML = '<span class="dot"></span> Reconnecting…';
    }
  }
  poll();
  setInterval(poll, 3000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });

  // ---------- Actions ----------
  const timers = {};
  function arm(id, state) {
    ui[id] = state; render();
    clearTimeout(timers[id]);
    timers[id] = setTimeout(() => { if (ui[id] === state) { delete ui[id]; render(); } }, state === 'cancel' ? 15000 : 8000);
  }

  grid.addEventListener('click', async (ev) => {
    const b = ev.target.closest('[data-act]'); if (!b || b.disabled) return;
    const id = +b.dataset.id; const act = b.dataset.act;
    const body = { id, action: act };
    if (act === 'claim') {
      if (ui[id] !== 'claim') return arm(id, 'claim');      // 1st tap → confirm payment received
      body.payment_confirmed = true;
    }
    if (act === 'cancel') {
      if (ui[id] !== 'cancel') return arm(id, 'cancel');    // 1st tap → reason + confirm
      body.reason = grid.querySelector(`[data-reason="${id}"]`)?.value || '';
    }
    b.disabled = true;
    try {
      const r = await api('api/pos-action.php', body);
      delete ui[id];
      toast({ ready: `Order ${r.order.code} is ready for pickup`, claim: `Order ${r.order.code} claimed · ${peso(r.order.total)} received`, cancel: `Order ${r.order.code} cancelled` }[act]);
      await poll();
    } catch (e) { toast(e.message, true); delete ui[id]; poll(); }
  });

  // ---------- Tabs / search ----------
  $$('.pos-tab').forEach((t) => t.addEventListener('click', () => {
    $$('.pos-tab').forEach((x) => x.classList.toggle('active', x === t));
    tab = t.dataset.tab;
    grid.innerHTML = '';
    grid.classList.toggle('hidden', tab === 'avail');
    $('#avail').classList.toggle('hidden', tab !== 'avail');
    $('#searchWrap').classList.toggle('hidden', tab === 'avail');
    if (tab === 'avail') loadAvail(); else render();
  }));
  $('#search').addEventListener('input', () => { grid.innerHTML = ''; render(); });

  // ---------- Availability ----------
  function avRow(type, it) {
    const stock = it.stock === null ? 'Stock not tracked' : `${it.stock} left`;
    const soldOut = !it.available || it.stock === 0;
    return `<div class="row"><img src="${esc(it.image)}" alt=""><div class="grow"><b>${esc(it.name)}</b><small>${esc(it.category)} · ${stock}</small></div>
      <button class="av-btn ${soldOut ? 'off' : 'on'}" data-av="${type}" data-id="${it.id}" data-next="${it.available ? 0 : 1}">${soldOut ? (it.available ? 'OUT OF STOCK' : 'SOLD OUT') : 'AVAILABLE'}</button></div>`;
  }
  async function loadAvail(r) {
    try {
      r = r || await api('api/availability.php');
      $('#avProducts').innerHTML = r.products.map((p) => avRow('product', p)).join('');
      $('#avComponents').innerHTML = r.components.map((c) => avRow('component', c)).join('');
    } catch (e) { toast(e.message, true); }
  }
  $('#avail').addEventListener('click', async (ev) => {
    const b = ev.target.closest('[data-av]'); if (!b) return;
    b.disabled = true;
    try {
      const r = await api('api/availability.php', { type: b.dataset.av, id: +b.dataset.id, available: b.dataset.next === '1' });
      loadAvail(r);
      toast(b.dataset.next === '1' ? 'Marked AVAILABLE' : 'Marked SOLD OUT');
    } catch (e) { toast(e.message, true); b.disabled = false; }
  });
})();
