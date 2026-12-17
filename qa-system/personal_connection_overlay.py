#!/usr/bin/env python3
"""Prepare the connection page in an isolated, canonical Personal build copy."""
from __future__ import annotations
import base64
import hashlib
import json
import os
import re
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
PROTECTED = (HERE.parent/'source68'/'wp-store-manager').resolve()
EXPECTED = '7048ae25216273ba2b38305ab99ffbc166a7d6bd423f46abc5788d979151a654'
API = 'https://rointansupplement.ir/wp-json/wsm/v1/'
SCOPE = [{'url':API}, {'url':API+'handshake'}]
AUDITED_FILES = ('wsm-app/dist/connect.html', 'wsm-app/dist/personal-connection-bundle.js',
                 'src-tauri/Cargo.toml', 'src-tauri/capabilities/default.json', 'src-tauri/src/lib.rs')


def replace_once(text, old, new):
    if text.count(old) != 1: raise ValueError('unexpected connection-page anchor')
    return text.replace(old, new, 1)


def overlay(copy: Path, node_modules: Path):
    import prepare_personal_build as prep
    copy, node_modules = copy.resolve(strict=True), node_modules.resolve(strict=True)
    if copy == PROTECTED or PROTECTED in copy.parents or copy in PROTECTED.parents:
        raise ValueError('source is not an isolated copy')
    if any(p.is_symlink() for p in copy.rglob('*')): raise ValueError('symlinks not allowed')
    before = prep.manifest(copy)
    if len(before) != 567 or prep.aggregate(before) != EXPECTED: raise ValueError('noncanonical copy')
    versions = tuple(json.loads((node_modules/p/'package.json').read_text(encoding='utf-8'))['version']
                     for p in ('@tauri-apps/plugin-http', '@tauri-apps/api', 'esbuild'))
    if versions != ('2.10.0','2.13.0','0.25.12'): raise ValueError('unexpected dependency versions')
    esbuild = node_modules/'esbuild/bin/esbuild'
    version = subprocess.run(['node',str(esbuild),'--version'],capture_output=True,text=True,check=True).stdout.strip()
    if version != '0.25.12': raise ValueError('unexpected bundler version')
    cargo_path = copy/'src-tauri/Cargo.toml'
    cargo = replace_once(cargo_path.read_text(encoding='utf-8'), 'tauri-plugin-http = "2"',
      'tauri-plugin-http = { version = "=2.10.0", default-features = false, features = ["rustls-tls", "http2", "charset", "system-proxy"] }')
    path = copy/'wsm-app/dist/connect.html'
    original = path.read_text(encoding='utf-8')
    html = replace_once(original, '  <script>\n    (function () {',
                        '  <script src="./personal-connection-bundle.js"></script>\n  <script>\n    (function () {')
    html = re.sub(r'\bbusy\b', 'requestInFlight', html)
    html = replace_once(html, "        lastSite = normalizeSite(siteInput.value);\n        return lastSite;",
      "        var rest = window.WsmConnection.normalizeStoreUrl(siteInput.value);\n        lastSite = {site: new URL(rest).origin, rest: rest};\n        return lastSite;")
    anchor = '      function requestJson(url, options, timeoutMs) {\n'
    injection = """      function requestJson(url, options, timeoutMs) {
        options = options || {};
        var desktop = window.WsmConnection.detectRuntime(window);
        var deps = {isTauri:desktop, nativeFetch:window.WsmNativeFetch, webFetch:window.fetch && window.fetch.bind(window), timeout:timeoutMs};
        var method = String(options.method || 'GET').toUpperCase();
        if (method === 'GET') return window.WsmConnection.publicStoreTest(url, deps).catch(function () { throw new Error('آزمون API فروشگاه ناموفق بود.'); });
        if (desktop) return window.WsmConnection.connectStore(url.replace(/handshake$/, ''), options.body, deps).catch(function () { throw new Error('اتصال امن به فروشگاه ناموفق بود.'); });
"""
    html = replace_once(html, anchor, injection)
    html = replace_once(html, "          redirect: 'follow'", "          redirect: 'error'")
    start = html.index("      testInternetButton.addEventListener('click', function () {")
    end = html.index("      testSiteButton.addEventListener('click', function () {", start)
    html = html[:start] + "      testInternetButton.addEventListener('click', function () { if (!requestInFlight) testSiteButton.click(); });\n\n" + html[end:]
    html = replace_once(html, "        return payload && typeof payload.message === 'string' && payload.message.trim() ? payload.message : fallback;", '        return fallback;')
    html = html.replace('دکمهٔ تست اینترنت برای خواندن IP به <span dir="ltr">api.ipify.org</span> وصل می‌شود.', 'آزمون اتصال، API فروشگاه را بررسی می‌کند.')
    # Hash the actual inline script exactly as Chromium does.
    pattern = re.compile(r'<script>\s*(\(function \(\) \{.*?\}\)\(\);\s*)</script>', re.S)
    old_match, new_match = pattern.search(original), pattern.search(html)
    if not old_match or not new_match: raise ValueError('connection script missing')
    def digest(document, match):
        value = document[match.start()+len('<script>'):match.end()-len('</script>')]
        return "'sha256-"+base64.b64encode(hashlib.sha256(value.encode()).digest()).decode()+"'"
    old_hash, new_hash = digest(original,old_match), digest(html,new_match)
    config_path = copy/'src-tauri/tauri.conf.json'
    config = json.loads(config_path.read_text(encoding='utf-8-sig'))
    config['app']['security']['csp'] = replace_once(config['app']['security']['csp'],old_hash,old_hash+' '+new_hash)
    plugins = config.setdefault('plugins',{})
    if not isinstance(plugins,dict) or 'http' in plugins: raise ValueError('unexpected plugin config')
    plugins['http'] = {'scopeRedirects':True}
    cap_path = copy/'src-tauri/capabilities/default.json'
    capability = json.loads(cap_path.read_text(encoding='utf-8-sig'))
    matches = [p for p in capability['permissions'] if isinstance(p,dict) and p.get('identifier') == 'http:default']
    if matches != [{'identifier':'http:default','allow':[{'url':'https://rointansupplement.ir/wp-json/**'}]}]: raise ValueError('unexpected HTTP scope')
    matches[0]['allow'] = SCOPE
    with tempfile.TemporaryDirectory(prefix='wsm-connection-build-') as folder:
        entry, output = Path(folder)/'entry.js', Path(folder)/'bundle.js'
        entry.write_text("import { fetch as nativeFetch } from '@tauri-apps/plugin-http';\nimport engine from ENGINE;\nwindow.WsmConnection=engine;window.WsmNativeFetch=nativeFetch;\n".replace('ENGINE',json.dumps(str(HERE/'personal_connection_engine.js'))),encoding='utf-8')
        subprocess.run(['node',str(esbuild),str(entry),'--bundle','--format=iife','--platform=browser','--outfile='+str(output)],
                       check=True,capture_output=True,env=dict(os.environ,NODE_PATH=str(node_modules)))
        bundle = output.read_bytes()
    (path.parent/'personal-connection-bundle.js').write_bytes(bundle)
    path.write_text(html,encoding='utf-8')
    cargo_path.write_text(cargo,encoding='utf-8')
    config_path.write_text(json.dumps(config,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
    cap_path.write_text(json.dumps(capability,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
    with tempfile.TemporaryDirectory(prefix='wsm-asset-audit-') as folder:
        output = Path(folder)/'assets.json'
        subprocess.run([sys.executable,str(HERE/'prepare_packaged_assets.py'),'--dist',str(copy/'wsm-app/dist'),'--output',str(output)],check=True,capture_output=True)
        if not json.loads(output.read_text(encoding='utf-8')).get('passed'): raise ValueError('asset preparation failed')
    audited = verify_experimental_overlay(copy)
    return {'status':'CONNECTION_OVERLAY_PREPARED','plugin_http_js':versions[0], 'tauri_api_js':versions[1],
            'esbuild_js':versions[2], 'source_copy_hash_before':prep.aggregate(before), 'audited_hashes':audited}


def verify_experimental_overlay(copy: Path, expected_hashes=None):
    import tomllib
    import prepare_personal_build as prep
    copy = Path(copy)
    if prep.check_no_qa_tooling(copy): raise ValueError('test tooling in build copy')
    hashes = {name:hashlib.sha256((copy/name).read_bytes()).hexdigest() for name in AUDITED_FILES}
    if expected_hashes is not None and hashes != expected_hashes: raise ValueError('audited files changed')
    config = json.loads((copy/'src-tauri/tauri.conf.json').read_text(encoding='utf-8-sig'))
    csp = config['app']['security']['csp']
    if not isinstance(csp,str) or 'unsafe-eval' in csp or '9222' in csp: raise ValueError('unsafe CSP')
    html = (copy/'wsm-app/dist/connect.html').read_text(encoding='utf-8')
    if '<script src="./personal-connection-bundle.js"></script>' not in html or 'requestInFlight' not in html: raise ValueError('connection page incomplete')
    match = re.search(r'<script>\s*(\(function \(\) \{.*?\}\)\(\);\s*)</script>',html,re.S)
    if not match: raise ValueError('connection script missing')
    code = html[match.start()+len('<script>'):match.end()-len('</script>')]
    digest = "'sha256-"+base64.b64encode(hashlib.sha256(code.encode()).digest()).decode()+"'"
    if digest not in csp: raise ValueError('CSP hash missing')
    original = json.loads((PROTECTED/'src-tauri/tauri.conf.json').read_text(encoding='utf-8'))['app']['security']['csp']
    old_html = (PROTECTED/'wsm-app/dist/connect.html').read_text(encoding='utf-8')
    old_match = re.search(r'<script>\s*(\(function \(\) \{.*?\}\)\(\);\s*)</script>',old_html,re.S)
    if not old_match: raise ValueError('canonical connection script missing')
    old_code = old_html[old_match.start()+len('<script>'):old_match.end()-len('</script>')]
    old_digest = "'sha256-"+base64.b64encode(hashlib.sha256(old_code.encode()).digest()).decode()+"'"
    if csp != replace_once(original,old_digest,old_digest+' '+digest): raise ValueError('CSP changed unexpectedly')
    if config.get('plugins',{}).get('http') != {'scopeRedirects':True}: raise ValueError('redirect scope disabled')
    cap = json.loads((copy/'src-tauri/capabilities/default.json').read_text(encoding='utf-8-sig'))
    baseline = json.loads((PROTECTED/'src-tauri/capabilities/default.json').read_text(encoding='utf-8'))
    for p in baseline['permissions']:
        if isinstance(p,dict) and p.get('identifier') == 'http:default': p['allow'] = SCOPE
    if cap != baseline or config['app']['security'].get('capabilities') != ['default']: raise ValueError('capability mismatch')
    cargo = tomllib.loads((copy/'src-tauri/Cargo.toml').read_text(encoding='utf-8'))
    if cargo['dependencies']['tauri-plugin-http'] != {'version':'=2.10.0','default-features':False,'features':['rustls-tls','http2','charset','system-proxy']}: raise ValueError('unexpected plugin')
    if '.plugin(tauri_plugin_http::init())' not in (copy/'src-tauri/src/lib.rs').read_text(encoding='utf-8'): raise ValueError('plugin not registered')
    bundle = (copy/'wsm-app/dist/personal-connection-bundle.js').read_text(encoding='utf-8')
    if 'plugin:http|fetch' not in bundle or 'WsmConnection' not in bundle: raise ValueError('native package missing')
    return hashes

def verify_resolved_http_features(payload):
    """Fail closed on plugin Cargo feature unification, using resolved metadata.

    This checks the plugin node only. It is not proof of binary behavior or
    of the feature set of every transitive dependency.
    """
    if not isinstance(payload, dict):
        raise ValueError('invalid cargo metadata')
    packages = payload.get('packages')
    resolve = payload.get('resolve')
    if not isinstance(packages, list) or not isinstance(resolve, dict) or not isinstance(resolve.get('nodes'), list):
        raise ValueError('unresolved cargo metadata')
    matches = [p for p in packages if isinstance(p, dict) and p.get('name') == 'tauri-plugin-http']
    if len(matches) != 1 or matches[0].get('version') != '2.10.0':
        raise ValueError('unexpected resolved HTTP plugin version')
    package_id = matches[0].get('id')
    nodes = [n for n in resolve['nodes'] if isinstance(n, dict) and n.get('id') == package_id]
    if not isinstance(package_id, str) or len(nodes) != 1 or not isinstance(nodes[0].get('features'), list):
        raise ValueError('HTTP plugin features missing')
    features = nodes[0]['features']
    if any(not isinstance(x, str) for x in features) or len(features) != len(set(features)):
        raise ValueError('invalid HTTP plugin features')
    enabled = set(features)
    required = {'rustls-tls', 'http2', 'charset', 'system-proxy'}
    forbidden = {'cookies', 'default', 'dangerous-settings', 'unsafe-headers'}
    if not required.issubset(enabled) or enabled & forbidden or any(x.startswith('native-tls') for x in enabled):
        raise ValueError('unsafe or missing HTTP plugin features')
    return {'plugin_version': '2.10.0', 'features': sorted(enabled)}
