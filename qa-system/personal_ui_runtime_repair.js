/* Personal Windows UI repair: packaged build only; no credentials or network data. */
(() => {
  'use strict';
  const params = new URLSearchParams(location.search || '');
  if (params.get('desktop') !== '1') return;
  const installed = Symbol.for('wsm.personal.ui.repair.installed');
  if (window[installed]) return;
  window[installed] = true;

  const child = params.get('desktopChild') === '1';
  const route = () => new URLSearchParams((location.hash.split('?')[1] || '')).get('club') || '';
  const STYLE_ID = 'wsm-personal-desktop-layout-v1';
  const DOCUMENT_STYLE_ID = 'wsm-personal-document-layout-v1';
  const DOCUMENT_CSS = `
html,body,#root,#root>.w-full{box-sizing:border-box!important;width:100%!important;max-width:100%!important;min-width:0!important}
#root{overflow:hidden!important}
#root main.pb-28{box-sizing:border-box!important;width:100%!important;max-width:none!important;min-width:0!important}
#root main.pb-28>div{box-sizing:border-box!important;width:100%!important;max-width:none!important;min-width:0!important}
#root header.sticky,#root nav.fixed.inset-x-0.bottom-0{display:none!important}
`;
  const CSS = `
:host{display:block!important;box-sizing:border-box!important;width:100%!important;max-width:100%!important;height:100%!important;min-width:0!important;min-height:0!important;overflow:hidden!important;contain:layout style!important}
*,*::before,*::after{box-sizing:border-box}
.club-sidebar,.club-mobile-nav{display:none!important}
/* Desktop shell already exposes lockers; its floating web shortcut covers controls. */
:host(.wsm-personal-ui-desktop) .wsm-locker-tab,:host(.wsm-personal-ui-child) .wsm-locker-tab{display:none!important}
.club-workspace{display:grid!important;grid-template-columns:minmax(0,1fr)!important;grid-template-rows:minmax(0,1fr)!important;box-sizing:border-box!important;width:100%!important;max-width:100%!important;height:100%!important;min-width:0!important;min-height:0!important;margin:0!important;overflow:hidden!important}
.club-main{display:grid!important;grid-template-columns:minmax(0,1fr)!important;grid-template-rows:auto minmax(0,1fr)!important;box-sizing:border-box!important;width:100%!important;max-width:100%!important;height:100%!important;min-width:0!important;min-height:0!important;margin:0!important;overflow:hidden!important}
.club-topbar{box-sizing:border-box!important;width:100%!important;max-width:100%!important;min-width:0!important;flex:0 0 auto!important}
.club-view-host{box-sizing:border-box!important;width:100%!important;max-width:none!important;min-width:0!important;min-height:0!important;height:auto!important;margin:0!important;overflow-x:hidden!important;overflow-y:auto!important;overscroll-behavior:contain!important;scrollbar-gutter:stable!important;-webkit-overflow-scrolling:touch!important;touch-action:pan-y!important}
.club-view-host>.shell,.club-view-host .shell{box-sizing:border-box!important;width:100%!important;max-width:none!important;min-width:0!important;margin-inline:0!important}
.club-view-host :is(.grid,.formgrid,.toolbar,.row,.actions,.head,.card,.panel){min-width:0!important;max-width:100%}
.club-view-host .tablewrap{box-sizing:border-box!important;width:100%!important;max-width:100%!important;min-width:0!important;overflow:auto!important;overscroll-behavior:contain!important}
.club-view-host table{max-width:none}
.club-view-host :is(input,select,textarea,button){max-width:100%}
:host(.wsm-personal-ui-desktop) .club-view-host{padding:16px 18px 24px!important}
:host(.wsm-personal-ui-desktop) :is(.club-topbar,.top,.card,.panel){-webkit-backdrop-filter:none!important;backdrop-filter:none!important;box-shadow:none!important}
:host(.wsm-personal-ui-child) .club-topbar{padding-inline-end:70px!important}
:host(.wsm-personal-ui-child) .club-view-host{padding:12px 14px 18px!important}
:host(.wsm-personal-ui-pos) .club-main,:host(.wsm-personal-ui-attendance) .club-main{grid-template-rows:minmax(0,1fr)!important}
:host(.wsm-personal-ui-pos) .club-topbar,:host(.wsm-personal-ui-attendance) .club-topbar{display:none!important}
:host(.wsm-personal-ui-pos) .club-view-host{height:100%!important;padding:0!important;overflow:hidden!important;scrollbar-gutter:auto!important}
:host(.wsm-personal-ui-attendance) .club-view-host{height:100%!important;padding:12px 14px 18px!important;overflow-x:hidden!important;overflow-y:auto!important;overscroll-behavior:contain!important}
:host(.wsm-personal-ui-pos) .club-pos-page,:host(.wsm-personal-ui-attendance) .club-attendance-page{box-sizing:border-box!important;width:100%!important;max-width:100%!important;height:100%!important;min-width:0!important;min-height:0!important;margin:0!important;overflow:auto!important;overscroll-behavior:contain!important}
@media(max-width:900px){:host(.wsm-personal-ui-desktop) .club-view-host{padding:12px!important}.club-view-host .grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(max-width:620px){.club-view-host{scrollbar-gutter:auto!important}.club-view-host .grid,.club-view-host .formgrid{grid-template-columns:minmax(0,1fr)!important}.club-view-host .card{padding:12px!important}}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{scroll-behavior:auto!important;animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}}
`;

  function applyHostClasses(host) {
    const value = route();
    host.classList.toggle('wsm-personal-ui-desktop', !child);
    host.classList.toggle('wsm-personal-ui-child', child);
    host.classList.toggle('wsm-personal-ui-pos', value === 'pos');
    host.classList.toggle('wsm-personal-ui-attendance', value === 'attendance');
  }

  function syncRouteClass() {
    const value = route();
    // Document-level sizing is only required by these admin routes. Do not
    // alter otherwise healthy store pages such as products, orders or reports.
    const documentRoute = (location.hash.split('?')[0] || '').replace(/^#\/?/, '');
    const documentStyle = document.getElementById(DOCUMENT_STYLE_ID);
    if (documentStyle) documentStyle.textContent = ['users', 'security', 'activity'].includes(documentRoute) ? DOCUMENT_CSS : '';
    document.body.classList.toggle('wsm-personal-ui-pos', value === 'pos');
    document.body.classList.toggle('wsm-personal-ui-attendance', value === 'attendance');
    document.querySelectorAll('.wsm-club-host').forEach(applyHostClasses);
  }

  // The club renderer replaces shadowRoot.innerHTML during its lifecycle.
  // Observe each open root itself: document observers cannot see shadow DOM.
  const observedShadows = new WeakSet();
  function installShadow(host) {
    const root = host && host.shadowRoot;
    if (!root) return false;
    applyHostClasses(host);
    if (!observedShadows.has(root)) {
      observedShadows.add(root);
      new MutationObserver(() => {
        if (host.isConnected && host.shadowRoot === root && !root.getElementById(STYLE_ID)) installShadow(host);
      }).observe(root, { childList: true });
    }
    if (root.getElementById(STYLE_ID)) return false;
    const style = document.createElement('style');
    style.id = STYLE_ID;
    style.textContent = CSS;
    root.appendChild(style);
    requestAnimationFrame(() => window.dispatchEvent(new Event('resize')));
    return true;
  }

  function scan() {
    document.querySelectorAll('.wsm-club-host').forEach(installShadow);
  }

  // React may attach the open shadow root after the host insertion mutation has
  // already been observed. Preserve the pre-existing wrapper and native result.
  const attachShadow = Element.prototype.attachShadow;
  if (typeof attachShadow === 'function') {
    Element.prototype.attachShadow = function (options) {
      const root = attachShadow.call(this, options);
      if (options && options.mode === 'open' && this.classList && this.classList.contains('wsm-club-host')) {
        const host = this;
        Promise.resolve().then(() => { if (host.shadowRoot === root) installShadow(host); });
      }
      return root;
    };
  }

  function currentNativeWindow() {
    try {
      if (window.__TAURI__?.window?.getCurrentWindow) return window.__TAURI__.window.getCurrentWindow();
      if (window.__TAURI__?.webviewWindow?.getCurrentWebviewWindow) return window.__TAURI__.webviewWindow.getCurrentWebviewWindow();
    } catch (_) {}
    return null;
  }

  function expectedChildLabel() {
    const value = route();
    if (value === 'pos') return 'wsm-pos-window';
    if (value === 'attendance') return 'wsm-attendance-window';
    return '';
  }

  function trustedChildWindow() {
    if (!child) return null;
    const expected = expectedChildLabel();
    if (!expected) return null;
    const nativeWindow = currentNativeWindow();
    if (nativeWindow) return nativeWindow.label === expected ? nativeWindow : null;
    const tauriRuntime = !!window.__TAURI__ || !!window.__TAURI_INTERNALS__ || location.protocol === 'tauri:';
    if (tauriRuntime) return null;
    return window.opener && !window.opener.closed && window.name === expected ? { close: () => window.close() } : null;
  }

  let closing = false;
  async function closeChild(event) {
    if (closing) return;
    const nativeWindow = trustedChildWindow();
    if (!nativeWindow || typeof nativeWindow.close !== 'function') return;
    closing = true;
    const button = event && event.currentTarget;
    if (button) button.disabled = true;
    try { await nativeWindow.close(); }
    catch (_) { closing = false; if (button) button.disabled = false; }
  }

  function installChildClose() {
    if (!trustedChildWindow() || document.getElementById('wsm-personal-window-close')) return;
    const button = document.createElement('button');
    button.id = 'wsm-personal-window-close';
    button.type = 'button';
    button.setAttribute('aria-label', 'بستن پنجره');
    button.title = 'بستن پنجره';
    button.textContent = '×';
    button.style.cssText = 'position:fixed;top:10px;left:10px;z-index:2147483000;width:42px;height:42px;display:grid;place-items:center;border:1px solid rgba(255,255,255,.2);border-radius:11px;background:#20283a;color:#fff;font:700 25px/1 Tahoma;cursor:pointer;box-shadow:0 8px 22px rgba(0,0,0,.35)';
    button.addEventListener('click', closeChild);
    document.body.appendChild(button);
  }

  if (!document.getElementById(DOCUMENT_STYLE_ID)) {
    const documentStyle = document.createElement('style');
    documentStyle.id = DOCUMENT_STYLE_ID;
    documentStyle.textContent = DOCUMENT_CSS;
    document.head.appendChild(documentStyle);
  }
  document.body.classList.add(child ? 'wsm-personal-ui-child' : 'wsm-personal-ui-desktop');
  syncRouteClass();
  scan();
  installChildClose();
  addEventListener('hashchange', () => { syncRouteClass(); scan(); });
  addEventListener('resize', scan, { passive: true });
  // Coalesce unrelated app mutations into at most one scan per frame.
  let scanScheduled = false;
  new MutationObserver(() => {
    if (scanScheduled) return;
    scanScheduled = true;
    requestAnimationFrame(() => { scanScheduled = false; scan(); });
  }).observe(document.documentElement, { childList: true, subtree: true });
})();
