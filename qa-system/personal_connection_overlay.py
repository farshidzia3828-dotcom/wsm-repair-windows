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
SCOPE = [{'url':API}, {'url':API+'**'}, {'url':API+'handshake'}]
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
    # Tauri CLI normalizes its managed feature lists before invoking Cargo.
    # Normalize the isolated manifest before hashing it, rather than allowing
    # the build tool to mutate an already-audited input later.
    cargo = replace_once(cargo, 'tauri-build = { version = "2" }', 'tauri-build = { version = "2", features = [] }')
    cargo = replace_once(cargo, 'tauri = { version = "2" }', 'tauri = { version = "2", features = [] }')
    path = copy/'wsm-app/dist/connect.html'
    original = path.read_text(encoding='utf-8')
    html = replace_once(original, '  <script>\n    (function () {',
                        '  <script src="./personal-connection-bundle.js"></script>\n  <script>\n    (function () {')
    html = re.sub(r'\bbusy\b', 'requestInFlight', html)
    html = replace_once(html, '<div class="status" id="wsm-status"', '<pre id="wsm-transport-results" aria-live="polite"></pre><button id="wsm-copy-report" type="button">کپی گزارش امن</button><div class="status" id="wsm-status"')
    html = replace_once(html, 'id="wsm-test-internet" type="button">تست اینترنت</button>',
                        'id="wsm-test-internet" type="button">تست API فروشگاه</button>')
    html = replace_once(html, "        lastSite = normalizeSite(siteInput.value);\n        return lastSite;",
      "        var rest;\n        try { rest = window.WsmConnection.normalizeStoreUrl(siteInput.value); }\n        catch (error) { throw new Error('نشانی فروشگاه معتبر نیست؛ نشانی HTTPS فروشگاه را وارد کنید.'); }\n        lastSite = {site: new URL(rest).origin, rest: rest};\n        return lastSite;")
    html = replace_once(html, "        if (!accessKey) { setStatus('کلید دسترسی را وارد کنید.', 'error'); keyInput.focus(); return; }",
      "        keyInfo = {key_present:!!accessKey, key_length:accessKey.length, key_format_valid:/^wsm_ak_[a-f0-9]{64}$/.test(accessKey)};\n        if (!keyInfo.key_format_valid) { transportReport = []; addSafeRecord({transport:'none',stage:'key_validation',category:'ACCESS_KEY_FORMAT_INVALID',elapsed_ms:0,keyInfo:keyInfo}); setStatus('قالب کلید معتبر نیست؛ کلید کامل را بررسی کنید.', 'error'); keyInput.focus(); return; }")
    anchor = '      function requestJson(url, options, timeoutMs) {\n'
    injection = """      var transportReport = [];
      var keyInfo = null;
      var reportNode = document.getElementById('wsm-transport-results');
      function displayMatrix(web, native, selected, handshake) {
        var line = function (x) { return x.success ? 'موفق' : 'ناموفق (' + x.category + (x.safe_error_code ? ' / ' + x.safe_error_code : '') + (x.http_status ? ' HTTP ' + x.http_status : '') + ')'; };
        reportNode.textContent = 'WebView API: ' + line(web) + '\\nNative API: ' + line(native) + '\\nTransport: ' + (selected || 'none') + '\\nHandshake: ' + (handshake || 'انجام نشده');
      }
      function addSafeRecord(record) {
        var origin = String(window.location.origin || 'unknown');
        if (!/^(?:https?:\\/\\/tauri\\.localhost|tauri:\\/\\/localhost)$/.test(origin)) origin = 'unknown';
        var item = {app_version:'2.3.0.159', origin:origin, transport:record.transport, stage:record.stage,
          category:record.category || (record.success ? 'OK' : 'NETWORK_FAILURE'), elapsed_ms:record.elapsed_ms};
        if (Number.isInteger(record.http_status)) item.http_status = record.http_status;
        if (record.server_code) item.server_code = record.server_code;
        if (record.request_id && /^[a-f0-9-]{32,36}$/.test(record.request_id)) item.request_id = record.request_id;
        if (record.keyInfo) { item.key_present = !!record.keyInfo.key_present; item.key_length = record.keyInfo.key_length; item.key_format_valid = !!record.keyInfo.key_format_valid; }
        if (record.stage === 'public_get') {
          item.request_started = 'unknown';
          if (typeof record.response_received === 'boolean') item.response_received = record.response_received;
          if (record.safe_error_code) { item.error_name = record.error_name; item.safe_error_code = record.safe_error_code; item.sanitized_message = record.sanitized_message; }
          if (record.transport === 'native') {
            item.plugin_available = typeof window.WsmNativeFetch === 'function';
            item.tauri_runtime_available = !!(window.__TAURI_INTERNALS__ && typeof window.__TAURI_INTERNALS__.invoke === 'function');
            item.capability_expected = 'main/default/http:default';
          }
        }
        transportReport.push(item);
      }
      document.getElementById('wsm-copy-report').addEventListener('click', function () {
        var report = JSON.stringify(transportReport);
        if (!navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') { setStatus('کپی امن در این محیط در دسترس نیست.', 'error'); return; }
        navigator.clipboard.writeText(report).then(function () { setStatus('گزارش امن کپی شد.', 'ok'); }, function () { setStatus('کپی گزارش امن ناموفق بود.', 'error'); });
      });
      async function runTransportMatrix(site) {
        transportReport = [];
        var web = await window.WsmTransportMatrix.measurePublic(site, 'webview', window.fetch && window.fetch.bind(window));
        addSafeRecord(web);
        var native = await window.WsmTransportMatrix.measurePublic(site, 'native', window.WsmConnection.detectRuntime(window) ? window.WsmNativeFetch : undefined);
        addSafeRecord(native);
        var selected = window.WsmTransportMatrix.selectTransport(web, native);
        displayMatrix(web, native, selected, 'انجام نشده');
        return {web:web, native:native, selected:selected};
      }
      function requestJson(url, options, timeoutMs) {
        options = options || {};
        var desktop = window.WsmConnection.detectRuntime(window);
        var deps = {isTauri:desktop, nativeFetch:window.WsmNativeFetch, webFetch:window.fetch && window.fetch.bind(window), timeout:timeoutMs};
        var method = String(options.method || 'GET').toUpperCase();
        if (method === 'GET') return window.WsmConnection.publicStoreTest(url, deps);
        return runTransportMatrix(url.replace(/handshake$/, '')).then(async function (matrix) {
          if (!matrix.selected) { addSafeRecord({transport:'none', stage:'selection', success:false, elapsed_ms:0, category:'BOTH_TRANSPORTS_FAILED', keyInfo:keyInfo}); throw new Error('اتصال ممکن نیست. کد: BOTH_TRANSPORTS_FAILED'); }
          deps.transport = matrix.selected;
          var idBytes = new Uint8Array(16); crypto.getRandomValues(idBytes);
          var requestId = Array.from(idBytes, function (n) { return n.toString(16).padStart(2,'0'); }).join('');
          var started = Date.now();
          try {
            var result = await window.WsmConnection.connectStore(url.replace(/handshake$/, ''), options.body, deps);
            var envelope = result.payload || {};
            var data = envelope && envelope.data && typeof envelope.data === 'object' ? envelope.data : envelope;
            if (!data || !data.token) throw {category:'INVALID_RESPONSE',httpStatus:result.response.status};
            addSafeRecord({transport:matrix.selected, stage:'handshake', success:true, elapsed_ms:Math.max(0,Date.now()-started), http_status:result.response.status, request_id:requestId, keyInfo:keyInfo});
            displayMatrix(matrix.web, matrix.native, matrix.selected, 'موفق — شناسه محلی: ' + requestId);
            return result;
          } catch (error) {
            var safe = window.WsmConnection.redactDiagnostic(error);
            var category = safe.category === 'INVALID_RESPONSE' ? 'API_RESPONSE_INVALID' : safe.category;
            var guidance = {ACCESS_KEY_INVALID_OR_EXPIRED:'کلید ممکن است نامعتبر، باطل یا منقضی باشد؛ کلید را در وردپرس بررسی کنید.',
              ACCESS_KEY_OWNER_NOT_ALLOWED:'وضعیت و دسترسی مالک کلید را بررسی کنید.',
              SERVER_SECURITY_OR_WAF_BLOCK:'سرور درخواست را رد کرد؛ تنظیمات امنیتی یا مجوزها را بررسی کنید.',
              HANDSHAKE_RATE_LIMITED_OR_IP_BLOCKED:'محدودیت درخواست یا مسدودی موقت را بررسی کنید.',
              SERVER_CRYPTO_UNAVAILABLE:'وضعیت رمزنگاری سرور را بررسی کنید.',
              HANDSHAKE_TRANSPORT_FAILURE:'پاسخ HTTP در دسترس برنامه قرار نگرفت؛ علت انتقال را بررسی کنید.'};
            addSafeRecord({transport:matrix.selected, stage:'handshake', success:false, elapsed_ms:Math.max(0,Date.now()-started), category:category, http_status:safe.httpStatus, server_code:safe.serverCode, request_id:requestId, keyInfo:keyInfo});
            displayMatrix(matrix.web, matrix.native, matrix.selected, 'ناموفق (' + category + (safe.httpStatus ? ' HTTP ' + safe.httpStatus : '') + (safe.serverCode ? ' / ' + safe.serverCode : '') + ') — شناسه محلی: ' + requestId);
            throw new Error('اتصال امن ناموفق بود. کد: ' + category + (safe.httpStatus ? ' HTTP ' + safe.httpStatus : '') + (safe.serverCode ? ' / ' + safe.serverCode : '') + ' — شناسه محلی: ' + requestId + (guidance[category] ? ' — ' + guidance[category] : ''));
          }
        });
"""
    html = replace_once(html, anchor, injection)
    html = replace_once(html, "          redirect: 'follow'", "          redirect: 'error'")
    start = html.index("      testInternetButton.addEventListener('click', function () {")
    end = html.index("      form.addEventListener('submit', function (event) {", start)
    html = html[:start] + """      testInternetButton.addEventListener('click', function () { if (!requestInFlight) testSiteButton.click(); });
      testSiteButton.addEventListener('click', function () {
        if (requestInFlight) return;
        var target; try { target = currentTarget(); } catch (error) { setStatus(error.message, 'error'); return; }
        setBusy(true); setStatus('در حال بررسی دو مسیر API…', 'info');
        runTransportMatrix(target.rest).then(function (matrix) {
          setStatus(matrix.selected ? 'آزمون API پایان یافت.' : 'هر دو مسیر ناموفق بودند. کد: BOTH_TRANSPORTS_FAILED', matrix.selected ? 'ok' : 'error');
        }).catch(function () { setStatus('آزمون API ناموفق بود. کد: NETWORK_FAILURE', 'error'); }).finally(function () { setBusy(false); });
      });

""" + html[end:]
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
        entry.write_text("import { fetch as nativeFetch } from '@tauri-apps/plugin-http';\nimport engine from ENGINE;\nimport matrix from MATRIX;\nwindow.WsmConnection=engine;window.WsmTransportMatrix=matrix;window.WsmNativeFetch=nativeFetch;\n".replace('ENGINE',json.dumps(str(HERE/'personal_connection_engine.js'))).replace('MATRIX',json.dumps(str(HERE/'personal_transport_matrix.js'))),encoding='utf-8')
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
    copy = Path(copy).resolve(strict=True)
    # Resolve each input before reading it, including all parent directories.
    # A link that escapes the isolated tree is never an acceptable input.
    for name in (*AUDITED_FILES, 'src-tauri/tauri.conf.json', 'package.json', 'wsm-app/dist'):
        candidate = (copy/name).resolve(strict=True)
        if not candidate.is_relative_to(copy): raise ValueError('overlay input outside build copy: '+name)
    # Only the packaged frontend is relevant; dependencies and compiler outputs
    # commonly contain test material but are not shipped as frontend assets.
    if prep.check_no_qa_tooling(copy/'wsm-app/dist'): raise ValueError('test tooling in packaged assets')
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


def audit_experimental_overlay(copy: Path, expected_hashes):
    """Run independent, fail-closed checks without traversing build dependencies.

    Successful checks are static evidence; they do not prove a network connection.
    The existing verifier remains an additional required check.
    """
    import traceback
    import prepare_personal_build as prep
    root = Path(copy).resolve()
    checks = []
    def check(identifier, relative, operation):
        record = {'id': identifier, 'passed': False, 'file': str(relative),
                  'evidence': {}, 'problem': None, 'remediation': None}
        try:
            result = operation()
            if result is not True:
                record['problem'] = 'check did not pass'
                record['remediation'] = 'Inspect the indicated build input.'
            else:
                record['passed'] = True
        except Exception as exc:
            # Input is a local build tree. Never serialize file content or command bodies.
            record['problem'] = 'STATIC_GATE_INTERNAL_ERROR'
            record['remediation'] = 'Inspect the exception and affected input.'
            record['evidence'] = {'exception_type': type(exc).__name__,
                                  'exception_repr': repr(exc), 'traceback': traceback.format_exc()}
        checks.append(record)
    def path(name):
        candidate = (root / name).resolve(strict=True)
        if not candidate.is_relative_to(root):
            raise ValueError('overlay input outside build copy: ' + name)
        return candidate
    def text(name): return path(name).read_text(encoding='utf-8-sig')
    def parse(name): return json.loads(text(name))
    def hashes():
        if not isinstance(expected_hashes,dict) or set(expected_hashes) != set(AUDITED_FILES):
            return False
        return all(hashlib.sha256(path(name).read_bytes()).hexdigest() == expected_hashes[name] for name in AUDITED_FILES)
    def capability():
        cap = parse('src-tauri/capabilities/default.json')
        baseline = json.loads((PROTECTED/'src-tauri/capabilities/default.json').read_text(encoding='utf-8'))
        for entry in baseline['permissions']:
            if isinstance(entry,dict) and entry.get('identifier') == 'http:default': entry['allow'] = SCOPE
        return cap == baseline
    def config():
        data = parse('src-tauri/tauri.conf.json')
        csp = data['app']['security']['csp']
        return isinstance(csp,str) and bool(csp.strip()) and 'unsafe-eval' not in csp and '9222' not in csp
    def plugin():
        return '.plugin(tauri_plugin_http::init())' in text('src-tauri/src/lib.rs')
    def assets():
        dist = path('wsm-app/dist')
        # Do not allow hidden content or traversal through linked assets.
        for directory, dirs, files in os.walk(dist, followlinks=False):
            for name in dirs + files:
                if (Path(directory)/name).is_symlink(): return False
        return not prep.check_no_qa_tooling(dist)
    def package_inputs():
        current = parse('src-tauri/tauri.conf.json')
        baseline = json.loads((PROTECTED/'src-tauri/tauri.conf.json').read_text(encoding='utf-8'))
        return (current.get('build',{}).get('frontendDist') == baseline.get('build',{}).get('frontendDist')
                and current.get('bundle',{}).get('resources') == baseline.get('bundle',{}).get('resources'))
    def source():
        current = prep.manifest(PROTECTED)
        return len(current) == 567 and prep.aggregate(current) == EXPECTED
    check('audited_file_integrity','overlay manifest',hashes)
    # Report every audited input separately so a build-time change can be
    # diagnosed without weakening the comparison or exposing file contents.
    for name in AUDITED_FILES:
        observed = {}
        def compare_file(name=name):
            expected = expected_hashes.get(name) if isinstance(expected_hashes,dict) else None
            if not isinstance(expected,str) or re.fullmatch(r'[0-9a-f]{64}',expected) is None:
                return False
            observed['expected_sha256'] = expected
            observed['actual_sha256'] = hashlib.sha256(path(name).read_bytes()).hexdigest()
            return observed['actual_sha256'] == expected
        check('file_integrity:' + name, name, compare_file)
        checks[-1]['evidence'].update(observed)
    bundle_name = 'wsm-app/dist/personal-connection-bundle.js'
    page_name = 'wsm-app/dist/connect.html'
    def bundle_section(start, end):
        bundle = text(bundle_name)
        a = bundle.index(start)
        return bundle[a:bundle.index(end,a)]
    def public_section(): return bundle_section('async function publicStoreTest(', 'async function connectStore(')
    def sensitive_section(): return bundle_section('async function connectStore(', 'return Object.freeze(')
    def url_section(): return bundle_section('function normalizeStoreUrl(', 'function detectRuntime(')
    check('connection_asset',bundle_name,
          lambda: all(x in text(bundle_name) for x in ('WsmConnection','plugin:http|fetch')))
    check('desktop_native_transport',bundle_name,
          lambda: 'window.WsmNativeFetch = fetch' in text(bundle_name) and 'deps.nativeFetch' in sensitive_section() and 'sender(url, init)' in sensitive_section())
    check('browser_fetch_transport',page_name,
          lambda: 'window.fetch && window.fetch.bind(window)' in text(page_name) and 'deps.webFetch' in public_section())
    check('public_get_without_credentials',bundle_name,
          lambda: all(x in public_section() for x in ('method: "GET"', 'credentials: "omit"', 'sender(url, init)'))
          and not re.search(r'Authorization|access_key|api_key|\bbody\s*:', public_section(), re.I))
    check('single_sensitive_request',bundle_name,
          lambda: sensitive_section().count('sender(url, init)') == 1 and 'method: "POST"' in sensitive_section())
    check('page_transport_selection_before_sensitive',page_name,
          lambda: "return runTransportMatrix(url.replace(/handshake$/, ''))" in text(page_name)
          and "if (!matrix.selected)" in text(page_name)
          and text(page_name).count("await window.WsmConnection.connectStore(url.replace(/handshake$/, ''), options.body, deps)") == 1
          and "measurePublic(site, 'webview'" in text(page_name)
          and "measurePublic(site, 'native'" in text(page_name)
          and 'window.WsmTransportMatrix' in text(bundle_name))
    check('safe_report_allowlist',page_name,
          lambda: all(x in text(page_name) for x in ("app_version:'2.3.0.159'", 'origin:origin', 'transport:record.transport',
              'stage:record.stage', 'category:record.category', 'elapsed_ms:record.elapsed_ms', 'item.http_status = record.http_status'))
          and 'navigator.clipboard.writeText(report)' in text(page_name))
    check('https_only',bundle_name,
          lambda: 'url.protocol !== "https:"' in url_section() and 'url.hostname !== HOST' in url_section())
    check('redirect_rejection',bundle_name,
          lambda: 'init.maxRedirections = 0' in sensitive_section() and 'REDIRECT_REJECTED' in sensitive_section() and '"error"' in sensitive_section())
    def page_logging_unchanged():
        current = text('wsm-app/dist/connect.html')
        canonical = (PROTECTED/'wsm-app/dist/connect.html').read_text(encoding='utf-8')
        lines = lambda value: [line.strip() for line in value.splitlines() if re.search(r'\bconsole\s*\.',line)]
        return lines(current) == lines(canonical)
    check('connection_page_logging','wsm-app/dist/connect.html',page_logging_unchanged)
    check('connection_no_debug_logging','wsm-app/dist/personal-connection-bundle.js',
          lambda: re.search(r'\bconsole\s*\.', text('wsm-app/dist/personal-connection-bundle.js')) is None)
    check('connection_no_experimental_bridge','wsm-app/dist/personal-connection-bundle.js',
          lambda: re.search(r'\b(?:Worker|SharedWorker|MessageChannel|postMessage|queue)\b',
                            text('wsm-app/dist/personal-connection-bundle.js'),re.I) is None)
    def page_bridges_unchanged():
        pattern = r'\b(?:Worker|SharedWorker|MessageChannel|postMessage|queue)\b'
        original = (PROTECTED/'wsm-app/dist/connect.html').read_text(encoding='utf-8')
        return re.findall(pattern,text(page_name),re.I) == re.findall(pattern,original,re.I)
    check('connection_page_no_new_bridge',page_name,page_bridges_unchanged)
    check('plugin_registration','src-tauri/src/lib.rs',plugin)
    check('capability_scope','src-tauri/capabilities/default.json',capability)
    check('production_csp','src-tauri/tauri.conf.json',config)
    check('packaged_asset_roots','src-tauri/tauri.conf.json',package_inputs)
    check('packaged_asset_hygiene','wsm-app/dist',assets)
    check('canonical_source','source68/wp-store-manager',source)
    check('package_json','package.json',lambda: isinstance(parse('package.json'),dict))
    check('overlay_security_invariants','connection overlay',lambda: bool(verify_experimental_overlay(root,expected_hashes)))
    return {'passed': all(c['passed'] for c in checks), 'checks': checks,
            'scope': 'Static checks of packaged inputs, not proof of real network or runtime behavior.'}
