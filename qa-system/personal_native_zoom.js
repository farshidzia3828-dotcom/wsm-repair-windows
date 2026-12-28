/* Packaged Personal Build only: the native top-level webview starts at 100%. */
(() => {
  'use strict';
  if (window.top !== window.self || !window.__TAURI_INTERNALS__) return;
  const api = window.__TAURI__?.webview;
  if (!api || typeof api.getCurrentWebview !== 'function') {
    document.documentElement.dataset.wsmNativeZoom = 'unavailable';
    return;
  }
  try {
    const view = api.getCurrentWebview();
    if (!['main', 'wsm-pos-window', 'wsm-attendance-window'].includes(view.label)) return;
    document.documentElement.dataset.wsmNativeZoom = 'pending';
    Promise.resolve(view.setZoom(1)).then(
      () => { document.documentElement.dataset.wsmNativeZoom = 'applied'; },
      () => { document.documentElement.dataset.wsmNativeZoom = 'failed'; }
    );
  } catch (_) {
    document.documentElement.dataset.wsmNativeZoom = 'failed';
  }
})();
