#!/usr/bin/env python3
"""R22 Gate 2 runtime-state diagnostics (no production/source mutation)."""
from __future__ import annotations
import json, time
from pathlib import Path

DIAGNOSTIC_JS = """() => ({
  url: location.href,
  title: document.title,
  pathname: location.pathname,
  hash: location.hash,
  innerWidth: window.innerWidth,
  innerHeight: window.innerHeight,
  outerWidth: window.outerWidth,
  outerHeight: window.outerHeight,
  devicePixelRatio: window.devicePixelRatio,
  screen: {w: screen.width, h: screen.height, aw: screen.availWidth, ah: screen.availHeight},
  visualViewport: window.visualViewport ? {w: visualViewport.width, h: visualViewport.height, scale: visualViewport.scale} : null,
  docEl: {clientW: document.documentElement.clientWidth, clientH: document.documentElement.clientHeight, scrollW: document.documentElement.scrollWidth, scrollH: document.documentElement.scrollHeight},
  body: document.body ? {clientW: document.body.clientWidth, clientH: document.body.clientHeight, textLength: (document.body.innerText || '').length} : null,
  fontsStatus: document.fonts ? document.fonts.status : null,
  readyState: document.readyState,
  appButtons: document.querySelectorAll('[data-app-id]').length,
  hasTauri: !!window.__TAURI__,
  hasTauriInternals: !!window.__TAURI_INTERNALS__,
  currentLabel: window.__TAURI__?.webviewWindow?.getCurrentWebviewWindow?.().label || null,
  storageKeys: Object.keys(localStorage).sort().slice(0, 30),
  hasToken: !!localStorage.getItem('wsm_token'),
  hasCaptureToken: localStorage.getItem('wsm_token') === 'capture-token',
  frameCount: window.frames.length,
  frameSources: [...document.querySelectorAll('iframe')].map(f => f.src),
  background: document.body ? getComputedStyle(document.body).backgroundColor : null
})"""

def capture_runtime_diagnostic(engine: str, page, scenario_key: str, out_root: Path) -> dict:
    data = page.evaluate(DIAGNOSTIC_JS)
    data.update({"engine": engine, "scenario": scenario_key, "captured_at_unix": time.time()})
    path = out_root / engine / f"{scenario_key}.json"
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(data, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    return data
