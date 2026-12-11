// Portal SaaS: confirmaciones, copiar al portapapeles y slug automático en el registro
(function () {
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy]');
    if (!btn) return;
    var el = document.querySelector(btn.getAttribute('data-copy'));
    if (!el || !navigator.clipboard) return;
    navigator.clipboard.writeText(el.textContent.trim()).then(function () {
      var old = btn.innerHTML;
      btn.textContent = 'Copiado';
      setTimeout(function () { btn.innerHTML = old; }, 1500);
    });
  });

  // Barras de progreso y gráficas: la CSP no permite style="" en el HTML, se fija por CSSOM
  document.querySelectorAll('[data-pct]').forEach(function (el) {
    var pct = Math.max(0, Math.min(100, parseFloat(el.getAttribute('data-pct')) || 0));
    el.style[el.hasAttribute('data-vertical') ? 'height' : 'width'] = pct + '%';
  });

  var name = document.getElementById('business_name');
  var slug = document.getElementById('slug');
  if (name && slug) {
    var touched = slug.value !== '';
    slug.addEventListener('input', function () { touched = true; });
    name.addEventListener('input', function () {
      if (touched) return;
      slug.value = name.value.toLowerCase()
        .normalize('NFD').replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40);
    });
  }
})();
