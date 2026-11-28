/* Shared helpers: API calls with CSRF, toasts, formatting */
(function () {
  const meta = (n) => document.querySelector(`meta[name="${n}"]`)?.content || '';
  const BASE = meta('base-path');

  window.appUrl = (p) => BASE + '/' + String(p).replace(/^\//, '');

  window.api = async function (path, body, method) {
    const opts = {
      method: method || (body ? 'POST' : 'GET'),
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': meta('csrf-token') },
      credentials: 'same-origin',
    };
    if (body) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
    let res, data;
    try {
      res = await fetch(appUrl(path), opts);
      data = await res.json();
    } catch (e) {
      throw new Error('Connection problem. Please check your internet and try again.');
    }
    if (res.status === 401) { location.reload(); }
    if (!res.ok || data.ok === false) throw new Error(data.error || 'Something went wrong.');
    return data;
  };

  window.toast = function (msg, isErr) {
    const wrap = document.getElementById('toasts');
    if (!wrap) return alert(msg);
    const t = document.createElement('div');
    t.className = 'toast' + (isErr ? ' err' : '');
    t.textContent = msg;
    wrap.appendChild(t);
    setTimeout(() => t.remove(), isErr ? 5000 : 3000);
  };

  window.peso = (n) => '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: Number(n) % 1 ? 2 : 0, maximumFractionDigits: 2 });
  window.fmtTimer = (s) => { s = Math.max(0, Math.floor(s)); const m = Math.floor(s / 60); return String(m).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); };
  window.esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  window.uuid = () => (crypto.randomUUID ? crypto.randomUUID() :
    'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => { const r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16); }));
})();
