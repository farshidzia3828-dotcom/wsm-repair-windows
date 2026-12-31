(function () {
  'use strict';
  var cfg = window.WSM_AI_ADMIN || {};
  var root = document.getElementById('wsm-ai-admin-root');
  if (!root) return;

  root.innerHTML = '' +
    '<div class="wsm-ai-tabs">' +
    '  <button class="wsm-ai-tab active" data-tab="chat">چت</button>' +
    '  <button class="wsm-ai-tab" data-tab="settings">تنظیمات</button>' +
    '  <button class="wsm-ai-tab" data-tab="providers">Providerها</button>' +
    '  <button class="wsm-ai-tab" data-tab="access">دسترسی</button>' +
    '  <button class="wsm-ai-tab" data-tab="public">دستیار عمومی</button>' +
    '  <button class="wsm-ai-tab" data-tab="audit">گزارش</button>' +
    '  <button class="wsm-ai-tab" data-tab="history">تاریخچه</button>' +
    '  <button class="wsm-ai-tab" data-tab="snippets">Snippetها</button>' +
    '</div>' +
    '<div class="wsm-ai-tabpanel" id="tab-chat">' +
    '  <div class="wsm-ai-messages" id="wsm-ai-messages"></div>' +
    '  <div class="wsm-ai-input-row">' +
    '    <textarea id="wsm-ai-input" rows="3" placeholder="درخواست خود را به فارسی بنویسید..."></textarea>' +
    '    <button id="wsm-ai-send" class="button button-primary">ارسال</button>' +
    '  </div>' +
    '  <div class="wsm-ai-confirm" id="wsm-ai-confirm" style="display:none;"></div>' +
    '</div>' +
    '<div class="wsm-ai-tabpanel" id="tab-settings" style="display:none;">' +
    '  <h3>تنظیمات کلی دستیار</h3>' +
    '  <label>فعال: <input type="checkbox" id="wsm-ai-enabled"></label><br>' +
    '  <label>حداکثر توکن: <input type="number" id="wsm-ai-maxtokens" min="100" max="8000"></label><br>' +
    '  <label>Timeout (ثانیه): <input type="number" id="wsm-ai-timeout" min="5" max="120"></label><br>' +
    '  <label>تعداد تلاش مجدد: <input type="number" id="wsm-ai-retry" min="0" max="5"></label><br>' +
    '  <label>محدودیت درخواست/دقیقه: <input type="number" id="wsm-ai-ratelimit" min="1" max="100"></label><br>' +
    '  <label>حداکثر تاریخچه: <input type="number" id="wsm-ai-history" min="1" max="100"></label><br>' +
    '  <label>روزهای نگهداری: <input type="number" id="wsm-ai-retention" min="1" max="365"></label><br>' +
    '  <label>محافظت از PII: <input type="checkbox" id="wsm-ai-pii"></label><br>' +
    '  <label>Endpoint سفارشی مجاز: <input type="checkbox" id="wsm-ai-custom"></label><br>' +
    '  <label>Allowlist Endpointها (هر خط یک آدرس): <textarea id="wsm-ai-allowlist" rows="3" style="width:100%"></textarea></label><br>' +
    '  <button id="wsm-ai-settings-save" class="button button-secondary">ذخیره تنظیمات</button>' +
    '  <span id="wsm-ai-settings-msg"></span>' +
    '</div>' +
    '<div class="wsm-ai-tabpanel" id="tab-providers" style="display:none;">' +
    '  <h3>Providerهای AI</h3>' +
    '  <label>Provider فعال: <select id="wsm-ai-active-provider"></select></label><br>' +
    '  <label>Provider fallback: <select id="wsm-ai-fallback-provider"></select></label><br>' +
    '  <div id="wsm-ai-provider-list"></div>' +
    '  <button id="wsm-ai-provider-save" class="button button-secondary">ذخیره Providerها</button>' +
    '  <span id="wsm-ai-provider-msg"></span>' +
    '</div>' +
    '<div class="wsm-ai-tabpanel" id="tab-access" style="display:none;">' +
    '  <h3>مدیریت دسترسی کاربران</h3>' +
    '  <div id="wsm-ai-access-list"></div>' +
    '  <button id="wsm-ai-access-save" class="button button-secondary">ذخیره دسترسی‌ها</button>' +
    '  <span id="wsm-ai-access-msg"></span>' +
    '</div>' +
    '<div class="wsm-ai-tabpanel" id="tab-public" style="display:none;">' +
    '  <h3>تنظیمات دستیار عمومی</h3>' +
    '  <label><input type="checkbox" id="wsm-pa-enabled"> فعال</label><br>' +
    '  <label>پیام خوش‌آمد: <textarea id="wsm-pa-welcome" rows="2"></textarea></label><br>' +
    '  <div>فیلدهای مجاز:' +
    '    <label><input type="checkbox" class="wsm-pa-field" value="name"> نام</label>' +
    '    <label><input type="checkbox" class="wsm-pa-field" value="price"> قیمت</label>' +
    '    <label><input type="checkbox" class="wsm-pa-field" value="stock_status"> موجودی</label>' +
    '    <label><input type="checkbox" class="wsm-pa-field" value="description"> توضیح</label>' +
    '    <label><input type="checkbox" class="wsm-pa-field" value="sku"> SKU</label>' +
    '    <label><input type="checkbox" class="wsm-pa-field" value="image"> تصویر</label>' +
    '  </div>' +
    '  <label><input type="checkbox" id="wsm-pa-stockqty"> نمایش تعداد موجودی</label><br>' +
    '  <label>محدودیت درخواست/دقیقه: <input type="number" id="wsm-pa-ratelimit" min="1" max="100"></label><br>' +
    '  <button id="wsm-pa-save" class="button button-secondary">ذخیره تنظیمات عمومی</button>' +
    '  <span id="wsm-pa-msg"></span>' +
    '</div>' +
    '<div class="wsm-ai-tabpanel" id="tab-audit" style="display:none;">' +
    '  <h3>گزارش Audit</h3>' +
    '  <button id="wsm-ai-audit-load" class="button">بارگذاری</button>' +
    '  <div id="wsm-ai-audit-list"></div>' +
    '</div>' +
    '<div class="wsm-ai-tabpanel" id="tab-history" style="display:none;">' +
    '  <h3>تاریخچه مکالمات</h3>' +
    '  <button id="wsm-ai-history-load" class="button">بارگذاری</button>' +
    '  <button id="wsm-ai-history-clear" class="button">پاک کردن</button>' +
    '  <div id="wsm-ai-history-list"></div>' +
    '</div>' +
    '<div class="wsm-ai-tabpanel" id="tab-snippets" style="display:none;">' +
    '  <h3>Snippetها (CSS/JS/HTML)</h3>' +
    '  <div id="wsm-ai-snippets-list"></div>' +
    '  <h4>افزودن/ویرایش Snippet</h4>' +
    '  <label>نام: <input type="text" id="wsm-snippet-name"></label><br>' +
    '  <label>نوع: <select id="wsm-snippet-type"><option value="css">CSS</option><option value="js">JS</option><option value="html">HTML</option></select></label><br>' +
    '  <label>کد: <textarea id="wsm-snippet-code" rows="5" style="width:100%"></textarea></label><br>' +
    '  <label>فعال: <input type="checkbox" id="wsm-snippet-active"></label><br>' +
    '  <label>اولویت: <input type="number" id="wsm-snippet-priority" value="10" min="1" max="100"></label><br>' +
    '  <button id="wsm-snippet-save" class="button button-secondary">ذخیره</button>' +
    '  <span id="wsm-snippet-msg"></span>' +
    '</div>';

  var msgs = document.getElementById('wsm-ai-messages');
  var input = document.getElementById('wsm-ai-input');
  var sendBtn = document.getElementById('wsm-ai-send');
  var confirmBox = document.getElementById('wsm-ai-confirm');
  var conversationId = '';

  // Tab switching
  document.querySelectorAll('.wsm-ai-tab').forEach(function (tab) {
    tab.addEventListener('click', function () {
      document.querySelectorAll('.wsm-ai-tab').forEach(function (t) { t.classList.remove('active'); });
      document.querySelectorAll('.wsm-ai-tabpanel').forEach(function (p) { p.style.display = 'none'; });
      tab.classList.add('active');
      document.getElementById('tab-' + tab.dataset.tab).style.display = 'block';
    });
  });

  function addMessage(role, text) {
    var div = document.createElement('div');
    div.className = 'wsm-ai-msg wsm-ai-msg-' + role;
    div.textContent = text;
    msgs.appendChild(div);
    msgs.scrollTop = msgs.scrollHeight;
  }

  function request(path, method, body) {
    return fetch(cfg.restBase + path, {
      method: method || 'GET',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
      credentials: 'same-origin',
      body: body ? JSON.stringify(body) : undefined
    }).then(function (r) { return r.json(); });
  }

  function showConfirm(conf) {
    if (!conf) { confirmBox.style.display = 'none'; confirmBox.innerHTML = ''; return; }
    var preview = conf.preview || {};
    var changes = (preview.changes || []).map(function (c) { return (c.field || '') + ': ' + (c.before === null ? '' : c.before) + ' → ' + (c.after === null ? '' : c.after); }).join('\n');
    var warns = (preview.warnings || []).join('\n');
    confirmBox.style.display = 'block';
    confirmBox.innerHTML = '' +
      '<div class="wsm-ai-confirm-card">' +
      '  <h3>' + (preview.title || conf.tool || '') + '</h3>' +
      '  <p>' + (preview.summary || '') + '</p>' +
      (changes ? '<pre>' + changes + '</pre>' : '') +
      (warns ? '<div class="wsm-ai-warn">' + warns + '</div>' : '') +
      '  <div class="wsm-ai-confirm-actions">' +
      '    <button id="wsm-ai-approve" class="button button-primary">تأیید و اجرا</button>' +
      '    <button id="wsm-ai-reject" class="button">لغو</button>' +
      '  </div>' +
      '  <textarea id="wsm-ai-reason" placeholder="دلیل (برای عملیات حساس الزامی)"></textarea>' +
      '</div>';
    document.getElementById('wsm-ai-approve').onclick = function () {
      var reason = document.getElementById('wsm-ai-reason').value || '';
      request('confirm', 'POST', { token: conf.token, decision: 'approve', reason: reason }).then(function (res) {
        if (res && res.ok) { addMessage('assistant', res.message || 'انجام شد.'); if (res.result) addMessage('assistant', JSON.stringify(res.result, null, 2)); }
        else { addMessage('assistant', (res && res.message) ? res.message : 'خطا در اجرا.'); }
        confirmBox.style.display = 'none';
      });
    };
    document.getElementById('wsm-ai-reject').onclick = function () {
      request('cancel', 'POST', { token: conf.token }).then(function () { addMessage('assistant', 'لغو شد.'); confirmBox.style.display = 'none'; });
    };
  }

  // --- Settings tab ---
  function loadSettings() {
    request('settings', 'GET').then(function (res) {
      if (!res || !res.settings) return;
      var s = res.settings;
      document.getElementById('wsm-ai-enabled').checked = !!s.enabled;
      document.getElementById('wsm-ai-maxtokens').value = s.max_tokens || 1400;
      document.getElementById('wsm-ai-timeout').value = s.timeout || 25;
      document.getElementById('wsm-ai-retry').value = s.retry || 1;
      document.getElementById('wsm-ai-ratelimit').value = s.rate_limit_per_minute || 12;
      document.getElementById('wsm-ai-history').value = s.history_limit || 12;
      document.getElementById('wsm-ai-retention').value = s.retention_days || 7;
      document.getElementById('wsm-ai-pii').checked = !!s.protect_pii;
      document.getElementById('wsm-ai-custom').checked = !!s.allow_custom_endpoint;
      document.getElementById('wsm-ai-allowlist').value = (s.custom_endpoint_allowlist || []).join('\n');
      // providers
      loadProviders(s);
    });
  }
  function saveSettings() {
    var payload = {
      enabled: document.getElementById('wsm-ai-enabled').checked,
      max_tokens: parseInt(document.getElementById('wsm-ai-maxtokens').value) || 1400,
      timeout: parseInt(document.getElementById('wsm-ai-timeout').value) || 25,
      retry: parseInt(document.getElementById('wsm-ai-retry').value) || 1,
      rate_limit_per_minute: parseInt(document.getElementById('wsm-ai-ratelimit').value) || 12,
      history_limit: parseInt(document.getElementById('wsm-ai-history').value) || 12,
      retention_days: parseInt(document.getElementById('wsm-ai-retention').value) || 7,
      protect_pii: document.getElementById('wsm-ai-pii').checked,
      allow_custom_endpoint: document.getElementById('wsm-ai-custom').checked,
      custom_endpoint_allowlist: document.getElementById('wsm-ai-allowlist').value.split('\n').map(function (x) { return x.trim(); }).filter(Boolean)
    };
    request('settings', 'POST', payload).then(function (res) {
      var msg = document.getElementById('wsm-ai-settings-msg');
      msg.textContent = (res && res.ok) ? 'ذخیره شد.' : 'خطا.';
    });
  }
  document.getElementById('wsm-ai-settings-save').addEventListener('click', saveSettings);

  // --- Providers tab ---
  function loadProviders(s) {
    var activeSel = document.getElementById('wsm-ai-active-provider');
    var fallbackSel = document.getElementById('wsm-ai-fallback-provider');
    var listDiv = document.getElementById('wsm-ai-provider-list');
    activeSel.innerHTML = '';
    fallbackSel.innerHTML = '<option value="">--</option>';
    var providers = s.providers || {};
    var active = s.active_provider || '';
    var fallback = s.fallback_provider || '';
    var keys = Object.keys(providers);
    keys.forEach(function (pk) {
      var opt = document.createElement('option');
      opt.value = pk;
      opt.textContent = providers[pk].label || pk;
      if (pk === active) opt.selected = true;
      activeSel.appendChild(opt);
      var opt2 = document.createElement('option');
      opt2.value = pk;
      opt2.textContent = providers[pk].label || pk;
      if (pk === fallback) opt2.selected = true;
      fallbackSel.appendChild(opt2);
    });
    // Build provider config cards
    listDiv.innerHTML = '';
    keys.forEach(function (pk) {
      var p = providers[pk];
      var card = document.createElement('div');
      card.className = 'wsm-ai-provider-card';
      var freeBadge = p.free_tier ? ' <span style="color:green;font-size:12px;">(رایگان)</span>' : '';
      card.innerHTML = '' +
        '<h4>' + (p.label || pk) + freeBadge + ' <small>(' + (p.type || '') + ')</small></h4>' +
        '<label>فعال: <input type="checkbox" data-provider="' + pk + '" data-field="enabled" ' + (p.enabled ? 'checked' : '') + '></label><br>' +
        '<label>API Key: <input type="password" data-provider="' + pk + '" data-field="key" placeholder="کلید API جدید (خالی = تغییر نده)" style="width:300px;"></label><br>' +
        (pk === 'cloudflare' ? '<small style="color:#666;">Cloudflare: Base URL باید شامل Account ID باشد: https://api.cloudflare.com/client/v4/accounts/{ACCOUNT_ID}/ai/v1</small><br>' : '') +
        '<button class="button wsm-ai-test-provider" data-provider="' + pk + '">تست کلید</button>' +
        '<span class="wsm-ai-test-result" data-provider="' + pk + '"></span><br>' +
        '<details style="margin-top:8px;"><summary style="cursor:pointer;color:#555;">تنظیمات پیشرفته</summary>' +
        '<label>Base URL: <input type="text" data-provider="' + pk + '" data-field="base_url" value="' + (p.base_url || '') + '" style="width:300px;"></label><br>' +
        '<label>Model: <input type="text" data-provider="' + pk + '" data-field="model" value="' + (p.model || '') + '"></label><br>' +
        '<label>API Version (Azure): <input type="text" data-provider="' + pk + '" data-field="api_version" value="' + (p.api_version || '') + '"></label><br>' +
        '<label>Timeout: <input type="number" data-provider="' + pk + '" data-field="timeout" value="' + (p.timeout || 25) + '" min="5" max="120"></label><br>' +
        '</details>';
      listDiv.appendChild(card);
    });
    // Test provider buttons
    listDiv.querySelectorAll('.wsm-ai-test-provider').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var pk = btn.dataset.provider;
        var span = listDiv.querySelector('.wsm-ai-test-result[data-provider="' + pk + '"]');
        span.textContent = 'در حال ذخیره و تست...';
        // First save the provider (including any new key), then test
        var card = btn.closest('.wsm-ai-provider-card');
        var enabled = card.querySelector('[data-field="enabled"]').checked;
        var base_url = card.querySelector('[data-field="base_url"]').value;
        var model = card.querySelector('[data-field="model"]').value;
        var api_version = card.querySelector('[data-field="api_version"]').value;
        var key = card.querySelector('[data-field="key"]').value;
        var timeout = parseInt(card.querySelector('[data-field="timeout"]').value) || 25;
        var cfg = { enabled: enabled, base_url: base_url, model: model, api_version: api_version, timeout: timeout };
        if (key && key.trim() !== '') { cfg.key = key.trim(); }
        var payload = { providers: {} };
        payload.providers[pk] = cfg;
        request('settings', 'POST', payload).then(function (saveRes) {
          if (!saveRes || !saveRes.ok) { span.textContent = '❌ خطای ذخیره: ' + ((saveRes && saveRes.message) ? saveRes.message : ''); return; }
          span.textContent = 'در حال تست...';
          request('providers/test', 'POST', { provider: pk }).then(function (res) {
            if (res && res.ok) { span.textContent = '✅ کلید صحیح است (' + (res.latency_ms || 0) + 'ms)'; }
            else { span.textContent = '❌ کلید نادرست: ' + ((res && res.error) ? res.error : 'خطا'); }
          });
        });
      });
    });
  }
  function saveProviders() {
    var active = document.getElementById('wsm-ai-active-provider').value;
    var fallback = document.getElementById('wsm-ai-fallback-provider').value;
    var providers = {};
    document.querySelectorAll('.wsm-ai-provider-card').forEach(function (card) {
      // find provider key from first input
      var pk = card.querySelector('[data-provider]').dataset.provider;
      var enabled = card.querySelector('[data-field="enabled"]').checked;
      var base_url = card.querySelector('[data-field="base_url"]').value;
      var model = card.querySelector('[data-field="model"]').value;
      var api_version = card.querySelector('[data-field="api_version"]').value;
      var key = card.querySelector('[data-field="key"]').value;
      var timeout = parseInt(card.querySelector('[data-field="timeout"]').value) || 25;
      var cfg = { enabled: enabled, base_url: base_url, model: model, api_version: api_version, timeout: timeout };
      if (key && key.trim() !== '') { cfg.key = key.trim(); }
      providers[pk] = cfg;
    });
    var payload = { active_provider: active, fallback_provider: fallback, providers: providers };
    request('settings', 'POST', payload).then(function (res) {
      var msg = document.getElementById('wsm-ai-provider-msg');
      msg.textContent = (res && res.ok) ? 'ذخیره شد.' : 'خطا: ' + ((res && res.message) ? res.message : '');
    });
  }
  document.getElementById('wsm-ai-provider-save').addEventListener('click', saveProviders);

  // --- Access tab ---
  function loadAccess() {
    request('access', 'GET').then(function (res) {
      if (!res || !res.users) return;
      var div = document.getElementById('wsm-ai-access-list');
      div.innerHTML = '';
      var toolNames = (res.tools || []).map(function (t) { return t.name; });
      var toolTitles = {};
      (res.tools || []).forEach(function (t) { toolTitles[t.name] = t.title || t.name; });
      res.users.forEach(function (u) {
        var row = document.createElement('div');
        row.className = 'wsm-ai-access-row';
        var toolsHtml = '';
        if (!u.all_tools) {
          toolsHtml = '<div class="wsm-ai-access-tools">';
          toolNames.forEach(function (tn) {
            var checked = (u.tools || []).indexOf(tn) !== -1 ? 'checked' : '';
            toolsHtml += '<label><input type="checkbox" class="wsm-ai-user-tool" data-user="' + u.id + '" data-tool="' + tn + '" ' + checked + '> ' + (toolTitles[tn] || tn) + '</label> ';
          });
          toolsHtml += '</div>';
        }
        row.innerHTML = '' +
          '<strong>' + u.name + '</strong> (' + u.role + ') ' + (u.is_admin ? '[مدیر]' : '') + '<br>' +
          '<label><input type="checkbox" class="wsm-ai-user-enabled" data-user="' + u.id + '" ' + (u.enabled ? 'checked' : '') + '> فعال</label> ' +
          '<label><input type="checkbox" class="wsm-ai-user-alltools" data-user="' + u.id + '" ' + (u.all_tools ? 'checked' : '') + '> همه ابزارها</label>' +
          toolsHtml;
        div.appendChild(row);
      });
    });
  }
  function saveAccess() {
    var items = [];
    document.querySelectorAll('.wsm-ai-access-row').forEach(function (row) {
      var enabledCb = row.querySelector('.wsm-ai-user-enabled');
      var allToolsCb = row.querySelector('.wsm-ai-user-alltools');
      var uid = parseInt(enabledCb.dataset.user);
      var tools = [];
      row.querySelectorAll('.wsm-ai-user-tool:checked').forEach(function (cb) { tools.push(cb.dataset.tool); });
      items.push({ user_id: uid, enabled: enabledCb.checked, all_tools: allToolsCb.checked, tools: tools });
    });
    request('access', 'POST', { items: items }).then(function (res) {
      var msg = document.getElementById('wsm-ai-access-msg');
      msg.textContent = (res && res.ok) ? 'ذخیره شد.' : 'خطا.';
    });
  }
  document.getElementById('wsm-ai-access-save').addEventListener('click', saveAccess);

  // --- Public tab ---
  function loadPublicSettings() {
    request('settings', 'GET').then(function (res) {
      if (!res || !res.settings || !res.settings.public_assistant) return;
      var pa = res.settings.public_assistant;
      document.getElementById('wsm-pa-enabled').checked = !!pa.enabled;
      document.getElementById('wsm-pa-welcome').value = pa.welcome || '';
      document.getElementById('wsm-pa-stockqty').checked = !!pa.show_stock_quantity;
      document.getElementById('wsm-pa-ratelimit').value = pa.rate_limit_per_minute || 10;
      var fields = pa.allowed_fields || [];
      document.querySelectorAll('.wsm-pa-field').forEach(function (cb) { cb.checked = fields.indexOf(cb.value) !== -1; });
    });
  }
  function savePublicSettings() {
    var fields = [];
    document.querySelectorAll('.wsm-pa-field:checked').forEach(function (cb) { fields.push(cb.value); });
    var payload = { public_assistant: {
      enabled: document.getElementById('wsm-pa-enabled').checked,
      welcome: document.getElementById('wsm-pa-welcome').value,
      allowed_fields: fields,
      show_stock_quantity: document.getElementById('wsm-pa-stockqty').checked,
      rate_limit_per_minute: parseInt(document.getElementById('wsm-pa-ratelimit').value) || 10
    } };
    request('settings', 'POST', payload).then(function (res) {
      var msg = document.getElementById('wsm-pa-msg');
      msg.textContent = (res && res.ok) ? 'ذخیره شد.' : 'خطا.';
    });
  }
  document.getElementById('wsm-pa-save').addEventListener('click', savePublicSettings);

  // --- Audit tab ---
  function loadAudit() {
    request('audit', 'GET').then(function (res) {
      var div = document.getElementById('wsm-ai-audit-list');
      if (!res || !res.items) { div.innerHTML = 'خطا در بارگذاری.'; return; }
      div.innerHTML = '';
      res.items.forEach(function (row) {
        var d = document.createElement('div');
        d.className = 'wsm-ai-audit-row';
        d.textContent = (row.created_at || '') + ' | ' + (row.tool || '') + ' | ' + (row.result || '') + ' | ' + (row.risk || '');
        div.appendChild(d);
      });
    });
  }
  document.getElementById('wsm-ai-audit-load').addEventListener('click', loadAudit);

  // --- History tab ---
  function loadHistory() {
    request('history', 'GET').then(function (res) {
      var div = document.getElementById('wsm-ai-history-list');
      if (!res || !res.items) { div.innerHTML = 'خطا.'; return; }
      div.innerHTML = '';
      res.items.forEach(function (row) {
        var d = document.createElement('div');
        d.className = 'wsm-ai-audit-row';
        d.textContent = (row.created_at || '') + ' | ' + (row.role || '') + ' | ' + (row.content || '').substring(0, 80);
        div.appendChild(d);
      });
    });
  }
  document.getElementById('wsm-ai-history-load').addEventListener('click', loadHistory);
  document.getElementById('wsm-ai-history-clear').addEventListener('click', function () {
    request('history', 'DELETE', {}).then(function (res) {
      document.getElementById('wsm-ai-history-list').innerHTML = 'پاک شد.';
    });
  });

  // --- Snippets tab ---
  function loadSnippets() {
    request('snippets', 'GET').then(function (res) {
      var div = document.getElementById('wsm-ai-snippets-list');
      if (!res || !res.items) { div.innerHTML = 'خطا.'; return; }
      div.innerHTML = '';
      res.items.forEach(function (item) {
        var d = document.createElement('div');
        d.className = 'wsm-ai-audit-row';
        d.textContent = (item.id || '') + ' | ' + (item.name || '') + ' | ' + (item.type || '') + ' | ' + (item.active ? 'فعال' : 'غیرفعال');
        div.appendChild(d);
      });
    });
  }
  loadSnippets();
  document.getElementById('wsm-snippet-save').addEventListener('click', function () {
    var payload = {
      name: document.getElementById('wsm-snippet-name').value,
      type: document.getElementById('wsm-snippet-type').value,
      code: document.getElementById('wsm-snippet-code').value,
      active: document.getElementById('wsm-snippet-active').checked,
      priority: parseInt(document.getElementById('wsm-snippet-priority').value) || 10
    };
    request('snippets', 'POST', payload).then(function (res) {
      var msg = document.getElementById('wsm-snippet-msg');
      msg.textContent = (res && res.ok) ? 'ذخیره شد.' : 'خطا.';
      loadSnippets();
    });
  });

  // --- Chat ---
  function send() {
    var text = input.value.trim();
    if (!text) return;
    addMessage('user', text);
    input.value = '';
    sendBtn.disabled = true;
    request('chat', 'POST', { message: text, conversation_id: conversationId }).then(function (res) {
      sendBtn.disabled = false;
      if (!res || res.code) { addMessage('assistant', 'خطا: ' + (res && (res.message || res.code) ? (res.message || res.code) : 'نامشخص')); return; }
      if (res.conversation_id) conversationId = res.conversation_id;
      if (res.reply) addMessage('assistant', res.reply);
      if (res.requires_confirmation && res.confirmation) showConfirm(res.confirmation);
      else showConfirm(null);
    }).catch(function (e) { sendBtn.disabled = false; addMessage('assistant', 'خطای شبکه.'); });
  }
  sendBtn.addEventListener('click', send);
  input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); send(); } });

  request('status', 'GET').then(function (res) {
    if (res && res.ok) {
      addMessage('assistant', 'سلام! دستیار آماده است. ابزارهای مجاز: ' + (res.tool_count || 0) + '. Provider فعال: ' + (res.active_provider || 'هیچ'));
    }
  });

  // Load settings on init
  loadSettings();
  loadPublicSettings();
  loadAccess();
})();