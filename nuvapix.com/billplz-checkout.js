// Sambungkan butang "Choose Basic" / "Pro" ke Billplz.
// Letak selepas app.js dalam index.html:
//   <script src="billplz-checkout.js"></script>
(function () {
  function billing() {
    var on = document.querySelector('[data-bill].on');
    return on ? on.getAttribute('data-bill') : 'monthly';
  }

  function openLogin() {
    var b = document.querySelector('[data-auth-open="login"]') ||
            document.querySelector('[data-auth-open="register"]');
    if (b) b.click();
  }

  function toast(msg, ok) {
    var d = document.createElement('div');
    d.textContent = msg;
    d.style.cssText = 'position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:9999;' +
      'padding:12px 18px;border-radius:10px;font:14px/1.4 system-ui,sans-serif;color:#fff;' +
      'background:' + (ok ? '#1f7a4d' : '#a33') + ';box-shadow:0 6px 20px rgba(0,0,0,.2)';
    document.body.appendChild(d);
    setTimeout(function () { d.remove(); }, 6000);
  }

  document.addEventListener('click', async function (e) {
    var btn = e.target.closest('[data-plan="basic"], [data-plan="pro"]');
    if (!btn || btn.disabled) return;
    e.preventDefault();
    e.stopImmediatePropagation();

    var tier = btn.getAttribute('data-plan');
    var plan = tier === 'basic' ? 'basic_monthly'
             : (billing() === 'yearly' ? 'pro_yearly' : 'pro_monthly');

    var label = btn.textContent;
    btn.disabled = true;
    btn.textContent = '...';
    try {
      var r = await fetch('api/checkout.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-Nuvapix': '1' },
        body: JSON.stringify({ plan: plan })
      });
      if (r.status === 401) { openLogin(); return; }
      var j = {};
      try { j = await r.json(); } catch (_) {}
      if (j.url) { location.href = j.url; return; }
      var why = {
        not_configured: 'Pembayaran belum disediakan sepenuhnya. Sila hubungi kami.',
        gateway_auth: 'Pembayaran belum disediakan sepenuhnya. Sila hubungi kami.',
        gateway_error: 'Gerbang bayaran Billplz tidak memberi respons. Cuba lagi sebentar.',
        csrf: 'Sila muat semula halaman dan cuba lagi.'
      }[j.error];
      toast((why || 'Tak dapat buka halaman bayaran. Cuba lagi.') + (j.error ? ' (' + j.error + ')' : ''), false);
    } catch (err) {
      toast('Ralat sambungan. Cuba lagi.', false);
    } finally {
      btn.disabled = false;
      btn.textContent = label;
    }
  }, true);

  // Mesej selepas balik dari Billplz
  var p = new URLSearchParams(location.search).get('payment');
  if (p) {
    if (p === 'success') toast('Bayaran berjaya. Plan anda sudah aktif.', true);
    else toast('Bayaran tidak berjaya atau dibatalkan.', false);
    history.replaceState(null, '', location.pathname);
  }
})();
