/* Order confirmation: big countdown synced to the server, live status */
(function () {
  const O = window.ORDER;
  const timer = document.getElementById('timer');
  const bar = document.getElementById('timerBar');
  const total = +timer.dataset.total;
  let end = Date.now() + (+timer.dataset.secs) * 1000;
  const order = ['NEW', 'READY', 'CLAIMED'];

  function paintSteps(status) {
    const idx = order.indexOf(status);
    document.querySelectorAll('[data-step]').forEach((el, i) => el.classList.toggle('done', idx >= i));
  }
  paintSteps(O.status);

  function tick() {
    const s = Math.max(0, Math.round((end - Date.now()) / 1000));
    if (!['NEW', 'READY'].includes(O.status)) { timer.textContent = '00:00'; bar.style.width = '0%'; return; }
    timer.textContent = fmtTimer(s);
    bar.style.width = (s / total * 100) + '%';
    timer.classList.toggle('warn', s <= 600 && s > 180);
    timer.classList.toggle('crit', s <= 180);
  }
  tick();
  setInterval(tick, 1000);

  async function poll() {
    try {
      const r = await api('api/my-order.php?id=' + O.id);
      const o = r.order;
      end = Date.now() + o.seconds_left * 1000;   // re-sync with server clock
      if (o.status !== O.status) {
        const wasActive = ['NEW', 'READY'].includes(O.status);
        O.status = o.status;
        paintSteps(o.status);
        if (o.status === 'READY') toast('Your order is ready for pickup!');
        if (!['NEW', 'READY'].includes(o.status) && wasActive) location.reload();
        else {
          const pill = document.getElementById('statusPill');
          pill.className = 'pill st-' + o.status; pill.textContent = o.status_label;
          document.getElementById('cancelBtn')?.remove();
        }
      }
    } catch (e) { /* keep last known state */ }
  }
  if (['NEW', 'READY'].includes(O.status)) setInterval(poll, 5000);

  const cancel = document.getElementById('cancelBtn');
  if (cancel) {
    let armed = false;
    cancel.addEventListener('click', async () => {
      if (!armed) { armed = true; cancel.textContent = 'Tap again to confirm cancellation'; setTimeout(() => { armed = false; cancel.textContent = 'Cancel this order'; }, 4000); return; }
      cancel.disabled = true;
      try { await api('api/my-order.php', { id: O.id, action: 'cancel' }); location.reload(); }
      catch (e) { toast(e.message, true); cancel.disabled = false; }
    });
  }
})();
