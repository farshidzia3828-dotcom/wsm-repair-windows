(function () {
  'use strict';
  var cfg = window.WSM_AI_PUBLIC || {};
  if (!cfg.restBase) return;

  var body, input, sendBtn, sessionId = '';

  function msg(role, text, img) {
    var d = document.createElement('div');
    d.className = 'wsm-ai-public-msg ' + role;
    d.textContent = text;
    body.appendChild(d);
    if (img) {
      var i = document.createElement('img');
      i.src = img;
      i.className = 'wsm-ai-public-img';
      body.appendChild(i);
    }
    body.scrollTop = body.scrollHeight;
  }

  var fab = document.createElement('div');
  fab.className = 'wsm-ai-public-fab';
  fab.textContent = '💬';
  fab.setAttribute('aria-label', 'دستیار محصولات');
  document.body.appendChild(fab);

  var panel = document.createElement('div');
  panel.className = 'wsm-ai-public-panel';
  panel.innerHTML =
    '<div class="wsm-ai-public-header">دستیار محصولات</div>' +
    '<div class="wsm-ai-public-body"></div>' +
    '<div class="wsm-ai-public-input">' +
    '  <input type="text" placeholder="نام کالا را بپرسید..." />' +
    '  <button type="button">ارسال</button>' +
    '</div>';
  document.body.appendChild(panel);

  body = panel.querySelector('.wsm-ai-public-body');
  input = panel.querySelector('input');
  sendBtn = panel.querySelector('button');

  if (cfg.welcome) msg('assistant', cfg.welcome);

  function send() {
    var text = input.value.trim();
    if (!text) return;
    msg('user', text);
    input.value = '';
    sendBtn.disabled = true;
    fetch(cfg.restBase + 'chat', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ message: text, session_id: sessionId })
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        sendBtn.disabled = false;
        if (!res || res.code) {
          msg('assistant', 'خطا: ' + ((res && (res.message || res.code)) ? (res.message || res.code) : 'نامشخص'));
          return;
        }
        if (res.session_id) sessionId = res.session_id;
        var img = (res.product && res.product.image) ? res.product.image : '';
        var extra = '';
        if (res.product && res.product.stock_quantity !== undefined && res.product.stock_quantity !== null) {
          extra = '\nتعداد موجودی: ' + res.product.stock_quantity;
        }
        msg('assistant', (res.reply || 'پاسخی دریافت نشد.') + extra, img);
      })
      .catch(function () { sendBtn.disabled = false; msg('assistant', 'خطای شبکه.'); });
  }

  fab.addEventListener('click', function () { panel.classList.toggle('open'); });
  sendBtn.addEventListener('click', send);
  input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); send(); } });
})();