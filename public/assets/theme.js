(function () {
  const KEY = 'theme';
  const root = document.documentElement;

  const apply = (t) => {
    root.dataset.theme = t;
    localStorage.setItem(KEY, t);
    document.dispatchEvent(new CustomEvent('themechange', { detail: { theme: t }}));
  };

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-action="toggle-theme"]');
    if (!btn) return;
    apply(root.dataset.theme === 'dark' ? 'light' : 'dark');
  });

  window.addEventListener('storage', (e) => {
    if (e.key === KEY && e.newValue) {
      root.dataset.theme = e.newValue;
      document.dispatchEvent(new CustomEvent('themechange', { detail: { theme: e.newValue }}));
    }
  });

  const mm = matchMedia('(prefers-color-scheme: dark)');
  const onSys = () => { if (!localStorage.getItem(KEY)) apply(mm.matches ? 'dark' : 'light'); };
  (mm.addEventListener ? mm.addEventListener('change', onSys) : mm.addListener(onSys));

  const setFabIcon = (t) => {
    const el = document.querySelector('.fab-theme .icon');
    if (el) el.textContent = (t === 'dark') ? '🌙' : '☀️';
  };
  document.addEventListener('themechange', (e) => setFabIcon(e.detail.theme));

  setTimeout(() => setFabIcon(root.dataset.theme || 'light'));
})();