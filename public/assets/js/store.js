/* Student storefront: server-side cart, ulam picker, checkout drawer */
(function () {
  const S = window.STORE;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  let busy = false;
  let idemKey = null;

  // ---------- Cart rendering ----------
  function renderCart(cart) {
    S.cart = cart;
    $$('[data-cart-count]').forEach((el) => (el.textContent = cart.count));
    $$('[data-cart-total]').forEach((el) => (el.textContent = peso(cart.total)));
    $$('[data-checkout]').forEach((b) => (b.disabled = !cart.count));
    const html = cart.lines.length
      ? cart.lines.map((l) => `
        <div class="c-line">
          <img src="${esc(l.image)}" alt="">
          <div class="info">
            <div class="nm">${esc(l.name)}</div>
            ${l.components.length ? `<div class="comps">${l.components.map(esc).join(' + ')} · rice, fruit, drink</div>` : ''}
            ${l.sold_out ? '<div class="warn">Sold out — please remove</div>' : ''}
            <div class="qty">
              <button type="button" data-qty="${l.id}" data-d="-1" aria-label="Decrease">−</button>
              <span>${l.qty}</span>
              <button type="button" data-qty="${l.id}" data-d="1" aria-label="Increase">+</button>
            </div>
          </div>
          <div class="amt">${peso(l.line_total)}</div>
        </div>`).join('')
      : '<div class="empty" style="padding:26px 6px">Your cart is empty.<br><span class="small">Add a ₱80 meal, snack or drink.</span></div>';
    $$('[data-cart-lines]').forEach((el) => (el.innerHTML = html));
  }
  renderCart(S.cart);

  async function cartCall(body, okMsg) {
    if (busy) return;
    busy = true;
    try {
      const r = await api('api/cart.php', body);
      renderCart(r.cart);
      if (okMsg) toast(okMsg);
    } catch (e) { toast(e.message, true); }
    finally { busy = false; }
  }

  document.addEventListener('click', (ev) => {
    const add = ev.target.closest('[data-add]');
    if (add) { cartCall({ action: 'add', product_id: +add.dataset.add, qty: 1 }, 'Added to cart'); return; }
    const meal = ev.target.closest('[data-meal]');
    if (meal) { openPicker(+meal.dataset.meal); return; }
    const q = ev.target.closest('[data-qty]');
    if (q) {
      const line = S.cart.lines.find((l) => l.id === +q.dataset.qty);
      if (line) cartCall({ action: 'set', line_id: line.id, qty: line.qty + +q.dataset.d });
      return;
    }
    if (ev.target.closest('[data-checkout]')) openDrawer();
  });

  // ---------- Ulam picker ----------
  let mealId = null; let picked = [];
  function openPicker(id) {
    mealId = id; picked = [];
    $('#ulamGrid').innerHTML = S.components.map((c) => `
      <button type="button" class="ulam" data-ulam="${c.id}" ${c.can_order ? '' : 'disabled'}>
        <img src="${esc(c.image)}" alt="">
        <span><b>${esc(c.name)}</b><small>${c.can_order ? esc(c.description || '') : 'Sold out'}</small></span>
      </button>`).join('') || '<p class="muted">No ulam available right now.</p>';
    updatePick();
    $('#picker').classList.add('open'); $('#pickerOverlay').classList.add('open');
  }
  function closePicker() { $('#picker').classList.remove('open'); $('#pickerOverlay').classList.remove('open'); }
  function updatePick() {
    $$('.ulam').forEach((b) => b.classList.toggle('sel', picked.includes(+b.dataset.ulam)));
    $('#pickCount').textContent = `${picked.length} of 2 selected`;
    $('#addMeal').disabled = picked.length !== 2;
  }
  $('#ulamGrid').addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-ulam]'); if (!b || b.disabled) return;
    const id = +b.dataset.ulam;
    if (picked.includes(id)) picked = picked.filter((x) => x !== id);
    else if (picked.length < 2) picked.push(id);
    else toast('You can only choose two ulam. Tap one to remove it first.', true);
    updatePick();
  });
  $('#addMeal').addEventListener('click', async () => {
    if (picked.length !== 2) return;
    await cartCall({ action: 'add', product_id: mealId, qty: 1, components: picked }, 'Meal added to cart');
    closePicker();
  });
  $$('[data-close-picker]').forEach((b) => b.addEventListener('click', closePicker));
  $('#pickerOverlay').addEventListener('click', closePicker);

  // ---------- Drawer / checkout ----------
  function openDrawer() {
    if (!S.cart.count) return toast('Your cart is empty.', true);
    idemKey = idemKey || uuid();         // one key per checkout attempt — prevents duplicates
    $('#drawer').classList.add('open'); $('#drawerOverlay').classList.add('open');
  }
  function closeDrawer() { $('#drawer').classList.remove('open'); $('#drawerOverlay').classList.remove('open'); }
  $('#openCart').addEventListener('click', openDrawer);
  $('#mCartBar').addEventListener('click', openDrawer);
  $$('[data-close-drawer]').forEach((b) => b.addEventListener('click', closeDrawer));
  $('#drawerOverlay').addEventListener('click', closeDrawer);

  const placeBtn = $('#placeOrder');
  placeBtn.addEventListener('click', async () => {
    if (!$('#coAgree').checked) return toast('Please tick the box to confirm you will claim within the time limit.', true);
    if (placeBtn.disabled) return;
    placeBtn.disabled = true; placeBtn.textContent = 'Placing order…';
    try {
      const r = await api('api/checkout.php', { idempotency_key: idemKey, notes: $('#coNotes').value });
      location.href = appUrl('order.php?id=' + r.order.id);
    } catch (e) {
      toast(e.message, true);
      placeBtn.disabled = false; placeBtn.textContent = 'Place order';
      // refresh cart so stale items are visible
      api('api/cart.php').then((r) => renderCart(r.cart)).catch(() => {});
    }
  });

  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { closePicker(); closeDrawer(); } });

  // ---------- Active order countdown ----------
  $$('[data-countdown]').forEach((el) => {
    let s = +el.dataset.countdown;
    const end = Date.now() + s * 1000;
    const tick = () => { s = Math.round((end - Date.now()) / 1000); el.textContent = fmtTimer(s); if (s <= 0) { clearInterval(t); setTimeout(() => location.reload(), 1500); } };
    const t = setInterval(tick, 1000);
  });
})();
