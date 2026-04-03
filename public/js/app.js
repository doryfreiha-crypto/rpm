// public/js/app.js

// Auto-dismiss flash messages after 5s
document.querySelectorAll('.alert').forEach(el => {
  setTimeout(() => {
    el.style.transition = 'opacity .5s';
    el.style.opacity = '0';
    setTimeout(() => el.remove(), 500);
  }, 5000);
});

// Confirm dangerous actions
document.querySelectorAll('[data-confirm]').forEach(el => {
  el.addEventListener('click', e => {
    if (!confirm(el.dataset.confirm)) e.preventDefault();
  });
});

// Poll for new notifications every 60s and update sidebar badge
(function pollNotifications() {
  /** App root path (e.g. "/rpm") so /api works when not hosted at domain root */
  function rpmAppBase() {
    const cs = document.currentScript;
    if (cs && cs.src) {
      try {
        const pathname = new URL(cs.src, window.location.href).pathname;
        const i = pathname.indexOf('/public/');
        if (i >= 0) return pathname.slice(0, i);
      } catch (_) { /* ignore */ }
    }
    const w = typeof window !== 'undefined' ? window.__RPM_APP_PATH__ : null;
    if (w != null && String(w) !== '') return String(w).replace(/\/$/, '');
    const scripts = document.querySelectorAll('script[src*="js/app.js"]');
    for (let j = 0; j < scripts.length; j++) {
      const el = scripts[j];
      if (!el.src) continue;
      try {
        const pathname = new URL(el.src, window.location.href).pathname;
        const i = pathname.indexOf('/public/');
        if (i >= 0) return pathname.slice(0, i);
      } catch (_) { /* ignore */ }
    }
    return '';
  }
  const base = rpmAppBase();
  async function check() {
    try {
      const res  = await fetch(`${base}/api/alerts.php?unread`);
      const data = await res.json();
      const count = data.unread_count ?? 0;
      document.querySelectorAll('.alert-badge').forEach(el => {
        el.textContent = count;
        el.style.display = count > 0 ? '' : 'none';
      });
    } catch(_) {}
  }
  check();
  setInterval(check, 60000);
})();
