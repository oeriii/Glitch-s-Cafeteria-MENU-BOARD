/* Manager dashboard interactions */
(function () {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  // ---------- Two-tap confirm for destructive forms (no browser dialogs) ----------
  $$('form[data-confirm]').forEach((f) => {
    f.addEventListener('submit', (e) => {
      if (f.dataset.armed === '1') return;
      e.preventDefault();
      f.dataset.armed = '1';
      toast(f.dataset.confirm + ' Tap again to confirm.', true);
      const b = f.querySelector('button'); b.classList.add('btn-confirm');
      setTimeout(() => { f.dataset.armed = '0'; b.classList.remove('btn-confirm'); }, 4000);
    });
  });

  // ---------- Availability toggles (menu + availability pages) ----------
  document.addEventListener('change', async (e) => {
    const t = e.target.closest('[data-toggle]'); if (!t) return;
    t.disabled = true;
    try {
      await api('api/availability.php', { type: t.dataset.toggle, id: +t.dataset.id, available: t.checked });
      const pill = t.closest('tr')?.querySelector('[data-state]');
      if (pill) { pill.className = 'pill ' + (t.checked ? 'pill-green' : 'pill-red'); pill.textContent = t.checked ? 'AVAILABLE' : 'SOLD OUT'; }
      toast(t.checked ? 'Marked available' : 'Marked sold out');
    } catch (err) { t.checked = !t.checked; toast(err.message, true); }
    t.disabled = false;
  });
  $$('form[data-stock]').forEach((f) => f.addEventListener('submit', async (e) => {
    e.preventDefault();
    const v = f.stock.value;
    if (v === '') return toast('Enter a stock number (use Menu > Edit to stop tracking stock).', true);
    const toggle = f.closest('tr').querySelector('[data-toggle]');
    try {
      await api('api/availability.php', { type: f.dataset.stock, id: +f.dataset.id, available: toggle.checked, stock: +v });
      toast('Stock updated'); setTimeout(() => location.reload(), 500);
    } catch (err) { toast(err.message, true); }
  }));

  // ---------- Menu search ----------
  $('#menuSearch')?.addEventListener('input', (e) => {
    const q = e.target.value.toLowerCase();
    $$('#menuTable tbody tr[data-name]').forEach((r) => (r.style.display = r.dataset.name.includes(q) ? '' : 'none'));
  });

  // ---------- Modals (menu) ----------
  const overlay = $('#mOverlay');
  function openModal(id) { $(id).classList.add('open'); overlay?.classList.add('open'); }
  function closeModals() { $$('.modal').forEach((m) => m.classList.remove('open')); overlay?.classList.remove('open'); }
  $$('[data-close-modal]').forEach((b) => b.addEventListener('click', closeModals));
  overlay?.addEventListener('click', closeModals);

  function fillProduct(p) {
    $('#pmTitle').textContent = p ? 'Edit item' : 'New item';
    $('#pmId').value = p?.id || '';
    $('#pmName').value = p?.name || '';
    $('#pmDesc').value = p?.description || '';
    $('#pmCat').value = p?.category_id || $('#pmCat').options[0].value;
    $('#pmPrice').value = p?.price ?? '';
    $('#pmStock').value = p?.stock_qty ?? '';
    $('#pmAvail').checked = p ? !!p.is_available : true;
    $('#pmFeat').checked = p ? !!p.is_featured : false;
    const std = !!p?.standard;
    $('#pmPrice').readOnly = std; $('#pmCat').disabled = std;
    $('#pmStdNote').classList.toggle('hidden', !std);
    openModal('#productModal');
  }
  $$('[data-new-product]').forEach((b) => b.addEventListener('click', () => fillProduct(null)));
  $$('[data-edit-product]').forEach((b) => b.addEventListener('click', () => fillProduct(JSON.parse(b.dataset.editProduct))));
  // disabled selects aren't submitted — re-enable on submit
  $('#productModal form')?.addEventListener('submit', () => { $('#pmCat').disabled = false; });

  function fillComponent(c) {
    $('#cmTitle').textContent = c ? 'Edit ulam' : 'Add ulam';
    $('#cmId').value = c?.id || ''; $('#cmName').value = c?.name || ''; $('#cmDesc').value = c?.description || '';
    $('#cmStock').value = c?.stock_qty ?? ''; $('#cmAvail').checked = c ? !!c.is_available : true;
    openModal('#componentModal');
  }
  $$('[data-new-component]').forEach((b) => b.addEventListener('click', () => fillComponent(null)));
  $$('[data-edit-component]').forEach((b) => b.addEventListener('click', () => fillComponent(JSON.parse(b.dataset.editComponent))));

  // ---------- Order drawer (orders page) ----------
  const drawer = $('#drawer');
  if (!drawer) return;
  const dOverlay = $('#drawerOverlay');
  const close = () => { drawer.classList.remove('open'); dOverlay.classList.remove('open'); };
  $$('[data-close]', drawer).forEach((b) => b.addEventListener('click', close));
  dOverlay.addEventListener('click', close);

  async function openOrder(id) {
    drawer.classList.add('open'); dOverlay.classList.add('open');
    $('#dBody').innerHTML = '<p class="muted">Loading…</p>';
    try { renderOrder((await api('api/admin-order.php?id=' + id)).order); }
    catch (e) { $('#dBody').innerHTML = `<div class="alert alert-error">${esc(e.message)}</div>`; }
  }

  function renderOrder(o) {
    $('#dTitle').textContent = 'Order ' + o.code;
    const active = ['NEW', 'READY'].includes(o.status);
    $('#dBody').innerHTML = `
      <p><span class="pill st-${o.status}">${esc(o.status_label)}</span> ${active ? `<span class="small muted">· expires ${esc(o.expires_label)}</span>` : ''}</p>
      <dl class="kv">
        <dt>Customer</dt><dd>${esc(o.customer)}</dd>
        <dt>Student no.</dt><dd>${esc(o.student_number)}</dd>
        <dt>Email</dt><dd>${esc(o.email || '—')}</dd>
        <dt>Payment</dt><dd>${o.paid_amount !== null ? 'Cash at counter · ' + peso(o.paid_amount) : 'Not paid'}</dd>
      </dl>
      <div class="section-title">Items</div>
      ${o.items.map((i) => `<div class="line-item"><span class="q">${i.qty}×</span><div><b>${esc(i.name)}</b>
        ${i.components.length ? `<div class="comps">Ulam: ${i.components.map(esc).join(' + ')}</div>` : ''}<div class="comps">${peso(i.unit_price)} each</div></div>
        <span class="amt">${peso(i.line_total)}</span></div>`).join('')}
      ${o.notes ? `<p class="small muted">Note: ${esc(o.notes)}</p>` : ''}
      <div class="total-row"><span>Total</span><span>${peso(o.total)}</span></div>
      <div class="section-title" style="margin-top:20px">Timeline</div>
      ${o.timeline.map((t) => `<div class="line-item"><span>${esc(t[0])}</span><span class="amt small muted">${esc(t[1])}</span></div>`).join('')}
      ${active ? `<div class="section-title" style="margin-top:20px">Actions</div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px">
          <button class="btn btn-danger" data-oa="cancel">Cancel</button>
          <button class="btn btn-ghost" data-oa="ready" ${o.status === 'READY' ? 'disabled' : ''}>Ready</button>
          <button class="btn btn-primary" data-oa="claim">Claimed</button>
        </div>` : ''}
      <div class="card card-pad" style="margin-top:24px;border-color:#f1c7bf">
        <div class="section-title" style="color:var(--red)">Permanently delete (manager only)</div>
        <p class="small muted" style="margin-top:0">Cancelled, expired and claimed orders normally stay in history. Deletion cannot be undone and is written to the audit log.</p>
        <label class="field"><span>Reason</span><input class="input" id="delReason" maxlength="200" placeholder="e.g. duplicate test order"></label>
        <label class="field"><span>Manager authorization code</span><input class="input" id="delCode" type="password" autocomplete="off"></label>
        <button class="btn btn-danger-solid btn-block" data-oa="delete">Delete order ${esc(o.code)} permanently</button>
      </div>`;
    let armed = null;
    $$('[data-oa]', $('#dBody')).forEach((b) => b.addEventListener('click', async () => {
      const act = b.dataset.oa;
      const body = { id: o.id, action: act };
      if (act === 'claim' || act === 'cancel' || act === 'delete') {
        if (armed !== act) { armed = act; b.textContent = act === 'claim' ? `Confirm ${peso(o.total)} paid` : 'Tap again to confirm'; b.classList.add('btn-confirm'); return; }
      }
      if (act === 'claim') body.payment_confirmed = true;
      if (act === 'delete') { body.code = $('#delCode').value; body.reason = $('#delReason').value; }
      b.disabled = true;
      try {
        const r = await api('api/admin-order.php', body);
        if (r.deleted) { toast('Order deleted permanently.'); setTimeout(() => location.reload(), 700); return; }
        renderOrder(r.order); toast('Order updated.');
      } catch (e) { toast(e.message, true); b.disabled = false; armed = null; b.classList.remove('btn-confirm'); b.textContent = { cancel: 'Cancel', claim: 'Claimed', delete: `Delete order ${o.code} permanently` }[act] || b.textContent; }
    }));
  }
  $$('tr[data-order]').forEach((r) => r.addEventListener('click', () => openOrder(r.dataset.order)));
  const deep = new URLSearchParams(location.search).get('open'); if (deep) openOrder(deep);
})();
