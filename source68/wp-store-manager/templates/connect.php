<?php
/**
 * صفحهٔ اتصال موبایل: /wsm-connect
 * کاربر کلید دسترسی را وارد می‌کند؛ پس از اعتبارسنجی، اپ برای ورود کارکنان باز می‌شود.
 */

if (!defined('ABSPATH')) {
    exit;
}

$wsm_connect_template_started = microtime(true);
$connect_settings = get_option('wsm_settings', array());
$connect_settings = is_array($connect_settings) ? $connect_settings : array();
$store_name = isset($connect_settings['store_name']) && is_scalar($connect_settings['store_name']) ? trim((string) $connect_settings['store_name']) : '';
$store = $store_name !== '' ? $store_name : get_bloginfo('name');
$built     = WSM_Util::app_built();
$app_url   = WSM_Util::app_url() . 'index.html';
$rest_url  = WSM_Util::rest_base();
$has_key   = (bool) get_option('wsm_access_key_hash');
$logo_url  = isset($connect_settings['store_logo']) && is_scalar($connect_settings['store_logo']) ? (string) $connect_settings['store_logo'] : '';
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<script src="<?php echo esc_url(WSM_Util::app_url().'diagnostics.js?ver=2.0.0'); ?>" data-wsm-api="<?php echo esc_url($rest_url); ?>" data-wsm-surface="browser"></script>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#070c17">
<meta name="robots" content="noindex, nofollow">
<title>اتصال به مدیر فروشگاه</title>
<style>
  *{box-sizing:border-box}
  html,body{margin:0;min-height:100%}
  body{font-family:Vazirmatn,Tahoma,system-ui,sans-serif;color:#e9efff;background:radial-gradient(1200px 600px at 50% -10%,#14305a 0%,#0a1224 45%,#070c17 100%);display:flex;align-items:center;justify-content:center;padding:24px 16px;min-height:100vh}
  .card{width:100%;max-width:420px;background:rgba(17,27,49,.82);border:1px solid #1c2b4c;border-radius:24px;padding:32px 24px;box-shadow:0 24px 70px -20px rgba(0,0,0,.65);text-align:center}
  .icon{width:76px;height:76px;margin:0 auto 18px;border-radius:22px;background:linear-gradient(135deg,#2dd4bf,#0d9488);display:flex;align-items:center;justify-content:center;box-shadow:0 0 40px rgba(45,212,191,.35)}
  .icon img{width:52px;height:52px;object-fit:contain;border-radius:12px}
  h1{font-size:20px;line-height:1.7;margin:0 0 6px;font-weight:700}
  .sub{color:#8ba0c6;font-size:13px;margin:0 0 22px}
  .alert{border-radius:14px;padding:14px 16px;font-size:13px;line-height:1.9;margin:0 0 16px;text-align:right}
  .alert-err{background:rgba(127,29,29,.25);border:1px solid rgba(248,113,113,.45);color:#fecaca}
  .alert-warn{background:rgba(120,53,15,.25);border:1px solid rgba(245,177,76,.45);color:#fde68a}
  .alert-ok{background:rgba(6,78,59,.3);border:1px solid rgba(65,217,154,.45);color:#a7f3d0}
  label{display:block;text-align:right;font-size:13px;color:#8ba0c6;margin:14px 0 6px}
  input{width:100%;padding:14px 14px;border-radius:14px;border:1px solid #1c2b4c;background:#0a1120;color:#e9efff;font-size:15px;outline:none;direction:ltr;text-align:left;font-family:ui-monospace,Menlo,Consolas,monospace}
  input:focus{border-color:#2dd4bf}
  button{margin-top:18px;width:100%;padding:15px;border:0;border-radius:14px;background:linear-gradient(135deg,#2dd4bf,#0d9488);color:#031f1d;font-size:16px;font-weight:700;cursor:pointer;font-family:inherit}
  button:disabled{opacity:.6;cursor:wait}
  .msg{min-height:20px;margin-top:14px;font-size:13px;line-height:1.8}
  .foot{margin-top:22px;font-size:12px;color:#5e6f94;line-height:1.8}
  a{color:#7dd3c4}
</style>
</head>
<body>
<main class="card">
  <div class="icon">
    <?php if ($logo_url) : ?>
      <img src="<?php echo esc_url($logo_url); ?>" alt="" decoding="async" fetchpriority="low">
    <?php else : ?>
      <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#031f1d" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9l1.5-5h15L21 9"/><path d="M3 9h18v0a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0z"/><path d="M5 12v8h14v-8"/><path d="M10 20v-4h4v4"/></svg>
    <?php endif; ?>
  </div>

  <h1><?php echo esc_html($store); ?></h1>
  <p class="sub">مدیریت فروشگاه از موبایل — بدون ورود به پیشخوان وردپرس</p>

  <?php if (!$built) : ?>
    <div class="alert alert-err">
      بیلد اپ هنوز در پوشهٔ <code>/wsm-app/</code> قرار نگرفته است.
      فایل <code>index.html</code> خروجی Vite را در
      <code>wp-content/plugins/wp-store-manager/wsm-app</code> کپی کنید.
    </div>
  <?php elseif (!$has_key) : ?>
    <div class="alert alert-warn">
      هنوز کلید دسترسی ساخته نشده است. از پیشخوان وردپرس بخش
      «مدیر فروشگاه ← کلید دسترسی» را باز کنید و کلید بسازید.
    </div>
  <?php endif; ?>

  <?php if ($built) : ?>
    <form id="wsm-form" autocomplete="off" novalidate>
      <label for="wsm-key">کلید دسترسی</label>
      <input id="wsm-key" name="access_key" type="password" placeholder="wsm_ak_..." spellcheck="false" autocapitalize="off" required>

      <label for="wsm-name">نام دستگاه (اختیاری)</label>
      <input id="wsm-name" name="device_name" type="text" maxlength="100" placeholder="مثلاً گوشی فروشگاه" style="direction:rtl;text-align:right;font-family:inherit">

      <button type="submit" id="wsm-btn">اتصال</button>
      <div class="msg" id="wsm-msg" role="status" aria-live="polite"></div>
    </form>
  <?php endif; ?>

  <p class="foot">
    کلید فقط یک‌بار نمایش داده می‌شود. اتصال هر دستگاه از پیشخوان قابل قطع یا مسدودسازی است.
  </p>
</main>

<script>
(function () {
  var REST = <?php echo wp_json_encode($rest_url); ?>;
  var APP  = <?php echo wp_json_encode($app_url); ?>;
  var form = document.getElementById('wsm-form');
  if (!form) { return; }

  var ua = navigator.userAgent || '';
  var platform = /Android/i.test(ua) ? 'Android' : (/iPhone|iPad|iPod/i.test(ua) ? 'iOS' : (/Windows/i.test(ua) ? 'Windows' : (/Mac/i.test(ua) ? 'macOS' : 'Web')));
  var osMatch = ua.match(/Android\s([\d.]+)|OS\s([\d_]+)/i);
  var osVersion = osMatch ? (osMatch[1] || (osMatch[2] || '').replace(/_/g, '.')) : '';
  var nameInput = document.getElementById('wsm-name');
  if (nameInput && !nameInput.value) { nameInput.placeholder = platform + ' — دستگاه من'; }

  function setMsg(text, kind) {
    var el = document.getElementById('wsm-msg');
    el.textContent = text;
    el.style.color = kind === 'ok' ? '#41d99a' : (kind === 'err' ? '#f87171' : '#8ba0c6');
  }

  function clearAppSession() {
    try {
      ['wsm_token', 'wsm_refresh', 'wsm_device_id', 'wsm_sign_key', 'wsm_store', 'wsm_role', 'wsm_pending_login'].forEach(function (key) { localStorage.removeItem(key); });
      Object.keys(localStorage).forEach(function (key) { if (key.indexOf('wsm_cache:') === 0) localStorage.removeItem(key); });
    } catch (err) {}
  }

  function getStableClientId() {
    try {
      var id = localStorage.getItem('wsm_client_id') || '';
      if (/^[A-Za-z0-9_-]{20,128}$/.test(id)) return id;
      if (!window.crypto || typeof window.crypto.getRandomValues !== 'function') return '';
      var bytes = new Uint8Array(24);
      window.crypto.getRandomValues(bytes);
      id = Array.from(bytes, function (v) { return v.toString(16).padStart(2, '0'); }).join('');
      localStorage.setItem('wsm_client_id', id);
      return id;
    } catch (err) {
      return '';
    }
  }

  function storeConnectionSession(data) {
    var keys = ['wsm_api', 'wsm_store', 'wsm_pending_login', 'wsm_token', 'wsm_refresh', 'wsm_device_id', 'wsm_sign_key', 'wsm_role'];
    var previous = {};
    try { keys.forEach(function (key) { previous[key] = localStorage.getItem(key); }); }
    catch (err) { return false; }
    var pendingLogin = data.login_required === true || String(data.device_id) === '0' || !data.signing_key;
    try {
      localStorage.setItem('wsm_api', REST);
      localStorage.setItem('wsm_store', data.store_name || '');
      if (pendingLogin) {
        localStorage.setItem('wsm_pending_login', '1');
        ['wsm_token', 'wsm_refresh', 'wsm_device_id', 'wsm_sign_key', 'wsm_role'].forEach(function (key) { localStorage.removeItem(key); });
      } else {
        localStorage.setItem('wsm_token', data.token);
        localStorage.setItem('wsm_refresh', data.refresh_token || '');
        localStorage.setItem('wsm_device_id', String(data.device_id));
        localStorage.setItem('wsm_sign_key', data.signing_key);
        localStorage.setItem('wsm_role', data.is_super_admin ? 'administrator' : (data.preset || data.role || 'custom'));
        localStorage.removeItem('wsm_pending_login');
      }
      if (localStorage.getItem('wsm_api') !== REST || localStorage.getItem('wsm_store') !== (data.store_name || '')) { throw new Error('connection_storage_verify_failed'); }
    } catch (err) {
      keys.forEach(function (key) {
        try {
          if (previous[key] === null) localStorage.removeItem(key);
          else localStorage.setItem(key, previous[key]);
        } catch (restoreError) {}
      });
      return false;
    }
    try { Object.keys(localStorage).forEach(function (key) { if (key.indexOf('wsm_cache:') === 0) localStorage.removeItem(key); }); }
    catch (cacheError) {}
    return true;
  }

  function apiRequest(path, options) {
    options = options || {};
    var isPublic = options.public === true;
    var init = {};
    Object.keys(options).forEach(function (key) { if (key !== 'public') init[key] = options[key]; });
    var headers = new Headers(options.headers || {});
    if (isPublic) {
      headers.delete('Authorization');
      headers.delete('X-WSM-Token');
    } else {
      var token = '';
      try { token = localStorage.getItem('wsm_token') || ''; } catch (err) {}
      if (token) {
        headers.set('Authorization', 'Bearer ' + token);
        headers.set('X-WSM-Token', token);
      } else {
        headers.delete('Authorization');
        headers.delete('X-WSM-Token');
      }
    }
    init.headers = headers;
    init.cache = 'no-store';
    return fetch(REST + path, init).then(function (response) {
      // A public handshake 401 means the submitted Access Key failed; it must not
      // destroy a different employee session already stored on this browser.
      if (response.status === 401 && !isPublic) clearAppSession();
      return response;
    });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var key = document.getElementById('wsm-key').value.trim();
    var btn = document.getElementById('wsm-btn');
    if (btn.disabled) { return; }
    if (!key) { setMsg('کلید دسترسی را وارد کنید.', 'err'); return; }
    var clientId = getStableClientId();
    if (!clientId) { setMsg('ذخیره‌سازی امن مرورگر یا تولید شناسهٔ تصادفی در دسترس نیست؛ دسترسی مرورگر را فعال کنید و دوباره تلاش کنید.', 'err'); return; }
    btn.disabled = true;
    setMsg('در حال اتصال…', 'info');
    var connectStarted = window.performance && performance.now ? performance.now() : Date.now();
    var handshakeTimerOpen = false;
    var connectTimedOut = false;
    var abortController = typeof window.AbortController === 'function' ? new window.AbortController() : null;
    var connectTimeoutId = null;
    var connectTimeoutPromise = new Promise(function (resolve, reject) {
      connectTimeoutId = window.setTimeout(function () {
        connectTimedOut = true;
        if (abortController) { try { abortController.abort(); } catch (err) {} }
        reject(new Error('wsm_connect_timeout'));
      }, 30000);
    });
    if (window.console && typeof console.time === 'function' && typeof console.timeEnd === 'function') {
      console.time('WSM connect: handshake request');
      handshakeTimerOpen = true;
    }
    function endHandshakeTimer() {
      if (handshakeTimerOpen && window.console && typeof console.timeEnd === 'function') {
        console.timeEnd('WSM connect: handshake request');
        handshakeTimerOpen = false;
      }
    }

    Promise.race([apiRequest('handshake', {
      method: 'POST',
      public: true,
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      signal: abortController ? abortController.signal : undefined,
      body: JSON.stringify({
        access_key: key,
        client_id: clientId,
        device_name: (nameInput && nameInput.value.trim()) || (platform + ' — دستگاه من'),
        platform: platform,
        os_version: osVersion,
        app_version: '1.0.0'
      })
    }).then(function (r) {
      endHandshakeTimer();
      var jsonTimerOpen = false;
      if (window.console && typeof console.time === 'function' && typeof console.timeEnd === 'function') {
        console.time('WSM connect: response JSON');
        jsonTimerOpen = true;
      }
      return r.json().catch(function () { return {}; }).then(function (data) {
        if (jsonTimerOpen && window.console && typeof console.timeEnd === 'function') console.timeEnd('WSM connect: response JSON');
        return { ok: r.ok, data: data };
      });
    }), connectTimeoutPromise]).then(function (res) {
      if (connectTimeoutId !== null) { window.clearTimeout(connectTimeoutId); connectTimeoutId = null; }
      if (!res.ok || !res.data.token) {
        var msg = (res.data && res.data.message) || 'اتصال انجام نشد. دوباره تلاش کنید.';
        setMsg(msg, 'err');
        btn.disabled = false;
        return;
      }
      // Access Key validates the site, not an employee session. Bootstrap tokens are never stored.
      // Store the new state first and restore the prior session if any write fails.
      if (!storeConnectionSession(res.data)) {
        setMsg('مرورگر اجازهٔ ذخیرهٔ اطلاعات را نمی‌دهد (حالت ناشناس؟). نشست قبلی حفظ شد.', 'err');
        btn.disabled = false;
        return;
      }
      setMsg('اتصال موفق بود. در حال باز کردن اپ…', 'ok');
      var connectElapsed = Math.round((window.performance && performance.now ? performance.now() : Date.now()) - connectStarted);
      if (window.console && typeof console.info === 'function') console.info('[WSM connect] ready_to_redirect_ms=' + connectElapsed);
      // A desktop browser may still have an older cache-first app Service Worker.
      // Redirecting immediately would render that stale shell once, which then
      // mistakes the freshly stored pending-login state for "not connected".
      // Unregister only this app's scoped worker; the fresh app registers it again.
      var appUrl = new URL(APP, window.location.href);
      var appScopePath = appUrl.pathname.replace(/index\.html(?:\/)?$/i, '');
      var freshUrl = new URL(APP, window.location.href);
      freshUrl.searchParams.set('wsm_connect_fresh', String(Date.now()));
      var redirectFresh = function () { window.location.replace(freshUrl.href); };
      if (navigator.serviceWorker && typeof navigator.serviceWorker.getRegistrations === 'function') {
        navigator.serviceWorker.getRegistrations().then(function (registrations) {
          return Promise.all((registrations || []).map(function (registration) {
            try {
              var scope = new URL(registration.scope, window.location.href);
              return scope.origin === appUrl.origin && scope.pathname.indexOf(appScopePath) === 0
                ? registration.unregister().catch(function () { return false; })
                : Promise.resolve(false);
            } catch (err) { return Promise.resolve(false); }
          }));
        }).then(redirectFresh).catch(redirectFresh);
      } else { redirectFresh(); }
    }).catch(function (error) {
      if (connectTimeoutId !== null) { window.clearTimeout(connectTimeoutId); connectTimeoutId = null; }
      endHandshakeTimer();
      setMsg(connectTimedOut || (error && error.message === 'wsm_connect_timeout')
        ? 'پاسخی از سرور دریافت نشد؛ اتصال بیش از حد طول کشید. دوباره تلاش کنید.'
        : 'ارتباط با سرور برقرار نشد. اینترنت را بررسی کنید.', 'err');
      btn.disabled = false;
    });
  });
})();
(function () {
  function reportNavigationTiming() {
    if (!window.performance || typeof performance.getEntriesByType !== 'function' || !window.console || typeof console.info !== 'function') return;
    var entries = performance.getEntriesByType('navigation');
    var nav = entries && entries.length ? entries[0] : null;
    if (!nav) return;
    console.info('[WSM connect] navigation_ms', {
      response_start: Math.round(nav.responseStart || 0),
      dom_interactive: Math.round(nav.domInteractive || 0),
      dom_content_loaded: Math.round(nav.domContentLoadedEventEnd || 0),
      load_event_end: Math.round(nav.loadEventEnd || 0)
    });
  }
  window.addEventListener('load', function () { window.setTimeout(reportNavigationTiming, 0); }, { once: true });
})();
</script>
</body>
</html>
<?php
if (defined('WP_DEBUG') && WP_DEBUG && isset($wsm_connect_template_started)) {
    $wsm_template_ms = round((microtime(true) - $wsm_connect_template_started) * 1000, 2);
    error_log('[WSM PERF] route=connect_template php_ms=' . $wsm_template_ms);
}
?>

