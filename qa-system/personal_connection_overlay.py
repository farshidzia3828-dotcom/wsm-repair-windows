#!/usr/bin/env python3
"""Prepare the connection page in an isolated, canonical Personal build copy."""
from __future__ import annotations
import base64
import hashlib
import json
import os
import platform
import re
import subprocess
import sys
import tempfile
from pathlib import Path
from overlay_failure_evidence import OverlayObserver

HERE = Path(__file__).resolve().parent
PROTECTED = (HERE.parent/'source68'/'wp-store-manager').resolve()
EXPECTED = 'ab1de68bfd96ef417030f0e01d8fdd1c4c5d808b44eb997b6bd1d7c1dd223ae2'
API = 'https://rointansupplement.ir/wp-json/wsm/v1/'
SCOPE = [{'url':API}, {'url':API+'**'}, {'url':API+'handshake'}]
CHILD_CLOSE_CAPABILITY = {'identifier':'wsm-child-close','windows':['wsm-pos-window','wsm-attendance-window'],'permissions':['core:window:allow-close']}
ZOOM_CAPABILITY = {'identifier':'wsm-native-zoom','windows':['main','wsm-pos-window','wsm-attendance-window'],'permissions':['core:webview:allow-set-webview-zoom']}
AUDITED_FILES = ('wsm-app/dist/connect.html', 'wsm-app/dist/personal-connection-bundle.js',
                 'src-tauri/Cargo.toml', 'src-tauri/capabilities/default.json', 'src-tauri/capabilities/wsm-rust-native.json', 'src-tauri/capabilities/wsm-child-close.json', 'src-tauri/capabilities/wsm-native-zoom.json', 'src-tauri/permissions/wsm-rust-native.toml', 'src-tauri/src/wsm_rust_native.rs', 'src-tauri/src/lib.rs', 'wsm-app/dist/personal-ui-runtime-repair.js', 'wsm-app/dist/personal-native-zoom.js', 'wsm-app/dist/index.html', 'wsm-app/dist/desktop.html')


def replace_once(text, old, new, code='CONNECTION_SCRIPT_MISSING'):
    if text.count(old) != 1: raise ValueError(code)
    return text.replace(old, new, 1)


def choose_esbuild(node_modules: Path, platform_name=None, machine=None, node_executable=None):
    """Prefer the exact platform package binary; optional node fallback is explicit."""
    root = Path(node_modules).resolve()
    system = sys.platform if platform_name is None else platform_name
    arch = (platform.machine() if machine is None else machine).lower()
    arch = {'amd64':'x64','x86_64':'x64','aarch64':'arm64','arm64':'arm64','i386':'ia32','i686':'ia32'}.get(arch,arch)
    os_name = 'win32' if system.startswith('win') else ('darwin' if system == 'darwin' else ('linux' if system.startswith('linux') else None))
    if os_name is None or arch not in ('x64','arm64','ia32'):
        raise ValueError('ESBUILD_EXECUTABLE_MISSING')
    binary = root / ('@esbuild/'+os_name+'-'+arch) / ('esbuild.exe' if os_name == 'win32' else 'bin/esbuild')
    if binary.is_file() and (os_name == 'win32' or os.access(binary,os.X_OK)):
        return [str(binary)], binary
    entry = root/'esbuild/bin/esbuild'
    node = node_executable if node_executable is not None else os.environ.get('WSM_NODE_EXECUTABLE')
    if entry.is_file() and node:
        with entry.open('rb') as stream: prefix = stream.read(160)
        node = Path(node)
        if (node.is_absolute() and node.is_file() and node.suffix.lower() not in ('.cmd','.bat')
                and (os_name != 'win32' or node.suffix.lower() == '.exe')
                and prefix.startswith(b'#!') and b'node' in prefix.split(b'\n',1)[0].lower()):
            return [str(node), str(entry)], entry
    raise ValueError('ESBUILD_EXECUTABLE_MISSING')


def run_overlay_process(observer, category, command, entry, **kwargs):
    executable = Path(command[0]).is_absolute() and Path(command[0]).is_file()
    entry_exists = Path(entry).is_file()
    if not Path(command[0]).is_absolute() or Path(command[0]).suffix.lower() in ('.cmd', '.bat'):
        observer.record_process(category, executable, entry_exists, None, None, None)
        raise ValueError('ESBUILD_EXECUTABLE_MISSING')
    # Never expose raw process output or arguments to evidence or exceptions.
    kwargs.setdefault('timeout', 120)
    with tempfile.TemporaryFile() as stdout, tempfile.TemporaryFile() as stderr:
        try:
            result = subprocess.run(command, shell=False, check=False, stdout=stdout, stderr=stderr, **kwargs)
            stdout.seek(0); stderr.seek(0)
            out = stdout.read(4097).decode('utf-8',errors='replace')
            err = stderr.read(4097).decode('utf-8',errors='replace')
            observer.record_process(category, executable, entry_exists, result.returncode, out, err)
            if result.returncode:
                raise subprocess.CalledProcessError(result.returncode, '<redacted>')
            return subprocess.CompletedProcess('<redacted>',result.returncode,out if len(out)<=4096 else '', '')
        except (OSError, subprocess.TimeoutExpired) as exc:
            observer.record_process(category, executable, entry_exists, None, None, None)
            raise


def overlay(copy: Path, node_modules: Path, observer=None):
    import prepare_personal_build as prep
    observer = observer if observer is not None else OverlayObserver()
    observer.set_stage('O00_START')
    copy, node_modules = copy.resolve(strict=True), node_modules.resolve(strict=True)
    if copy == PROTECTED or PROTECTED in copy.parents or copy in PROTECTED.parents:
        raise ValueError('SOURCE_ISOLATION_FAILURE')
    if any(p.is_symlink() for p in copy.rglob('*')): raise ValueError('SYMLINK_FORBIDDEN')
    observer.set_stage('O01_SOURCE_CANONICAL')
    before = prep.manifest(copy)
    if len(before) != 568 or prep.aggregate(before) != EXPECTED: raise ValueError('NONCANONICAL_COPY')
    observer.set_stage('O02_DEPENDENCIES_VALIDATED')
    versions = tuple(json.loads((node_modules/p/'package.json').read_text(encoding='utf-8-sig'))['version']
                     for p in ('@tauri-apps/plugin-http', '@tauri-apps/api', 'esbuild'))
    if versions != ('2.10.0','2.13.0','0.25.12'): raise ValueError('UNEXPECTED_DEPENDENCY_VERSIONS')
    observer.set_stage('O03_ESBUILD_VALIDATED')
    esbuild_command, esbuild_entry = choose_esbuild(node_modules)
    version = run_overlay_process(observer,'ESBUILD_VERSION',esbuild_command+['--version'],esbuild_entry).stdout.strip()
    if version != '0.25.12': raise ValueError('ESBUILD_VERSION_MISMATCH')
    observer.set_stage('O04_CARGO_PATCHED')
    cargo_path = copy/'src-tauri/Cargo.toml'
    cargo = replace_once(cargo_path.read_text(encoding='utf-8-sig'), 'tauri-plugin-http = "2"',
      'tauri-plugin-http = { version = "=2.10.0", default-features = false, features = ["rustls-tls-native-roots", "http2", "charset", "system-proxy"] }', 'CARGO_ANCHOR_MISSING')
    # Tauri CLI normalizes its managed feature lists before invoking Cargo.
    # Normalize the isolated manifest before hashing it, rather than allowing
    # the build tool to mutate an already-audited input later.
    cargo = replace_once(cargo, 'tauri-build = { version = "2" }', 'tauri-build = { version = "2", features = [] }', 'CARGO_ANCHOR_MISSING')
    cargo = replace_once(cargo, 'tauri = { version = "2" }', 'tauri = { version = "2", features = [] }', 'CARGO_ANCHOR_MISSING')
    observer.set_stage('O05_HTML_PATCHED')
    ui_source = (HERE/'personal_ui_runtime_repair.js').read_text(encoding='utf-8')
    ui_path = copy/'wsm-app/dist/personal-ui-runtime-repair.js'
    ui_path.write_text(ui_source,encoding='utf-8',newline='\n')
    app_index_path = copy/'wsm-app/dist/index.html'
    app_index = app_index_path.read_text(encoding='utf-8')
    ui_tag = '  <script src="./personal-ui-runtime-repair.js"></script>\n'
    head, anchor, tail = app_index.rpartition('</body>')
    if not anchor or 'personal-ui-runtime-repair.js' in app_index: raise ValueError('UI_REPAIR_ANCHOR_MISSING')
    app_index = head + ui_tag + anchor + tail
    zoom_tag = '  <script src="./personal-native-zoom.js"></script>\n'
    def inject_zoom(document):
        head, end, tail = document.rpartition('</body>')
        if not end or zoom_tag in document: raise ValueError('UI_ZOOM_ANCHOR_MISSING')
        return head + zoom_tag + end + tail
    app_index_path.write_text(inject_zoom(app_index),encoding='utf-8',newline='\n')
    desktop_path = copy/'wsm-app/dist/desktop.html'
    desktop = desktop_path.read_text(encoding='utf-8')
    desktop_path.write_text(inject_zoom(desktop), encoding='utf-8', newline='\n')
    (copy/'wsm-app/dist/personal-native-zoom.js').write_text((HERE/'personal_native_zoom.js').read_text(encoding='utf-8'), encoding='utf-8', newline='\n')
    path = copy/'wsm-app/dist/connect.html'
    original = path.read_text(encoding='utf-8')
    html = replace_once(original, '  <script>\n    (function () {',
                        '  <script src="./personal-connection-bundle.js"></script>\n  <script>\n    (function () {')
    html = re.sub(r'\bbusy\b', 'requestInFlight', html)
    html = replace_once(html, '<div class="status" id="wsm-status"', '<section><h2>گزارش دقیق اتصال امن</h2><pre id="wsm-secure-report" aria-live="polite"></pre><button id="wsm-save-report" type="button">ذخیره گزارش امن</button><button id="wsm-manual-again" type="button">تلاش مجدد دستی</button><button id="wsm-direct-handshake" type="button" hidden>آزمایش مستقیم اتصال امن</button><span id="wsm-direct-explanation" hidden>تست عمومی ناموفق بود. با انتخاب این گزینه، فقط یک درخواست handshake امن با کلید واردشده ارسال می‌شود.</span><label>بررسی نسخه گزارش <input id="wsm-report-import" type="file" accept="application/json"></label><span id="wsm-report-version"></span></section><pre id="wsm-transport-results" aria-live="polite"></pre><button id="wsm-copy-report" type="button">کپی گزارش امن</button><div class="status" id="wsm-status"')
    html = replace_once(html, 'id="wsm-test-internet" type="button">تست اینترنت</button>',
                        'id="wsm-test-internet" type="button">تست API فروشگاه</button>')
    html = replace_once(html, "        lastSite = normalizeSite(siteInput.value);\n        return lastSite;",
      "        var rest;\n        try { rest = window.WsmConnection.normalizeStoreUrl(siteInput.value); }\n        catch (error) { throw new Error('نشانی فروشگاه معتبر نیست؛ نشانی HTTPS فروشگاه را وارد کنید.'); }\n        lastSite = {site: new URL(rest).origin, rest: rest};\n        return lastSite;")
    html = replace_once(html, "        if (!accessKey) { setStatus('کلید دسترسی را وارد کنید.', 'error'); keyInput.focus(); return; }",
      "        keyInfo = {key_present:!!accessKey, key_length:accessKey.length, key_format_valid:/^wsm_ak_[a-f0-9]{64}$/.test(accessKey)};\n        if (!keyInfo.key_format_valid) { transportReport = []; addSafeRecord({transport:'none',stage:'key_validation',category:'ACCESS_KEY_FORMAT_INVALID',elapsed_ms:0,keyInfo:keyInfo}); setStatus('قالب کلید معتبر نیست؛ کلید کامل را بررسی کنید.', 'error'); keyInput.focus(); return; }")
    anchor = '      function requestJson(url, options, timeoutMs) {\n'
    injection = """      var transportReport = [];
      var keyInfo = null;
      var secureAttempt = null;
      var publicCache = null;
      var directRequested = false, failedMatrix = null;
      var nativeGate = window.WsmRustNative.createGate(window.WsmRustInvoke, crypto);
      var directButton = document.getElementById('wsm-direct-handshake');
      var directExplanation = document.getElementById('wsm-direct-explanation');
      window.WsmRustNative.wireDirect(directButton, function(){ return !requestInFlight && !!failedMatrix && typeof window.WsmRustInvoke === 'function'; }, function(){ directRequested=true; try { form.requestSubmit(); } finally { directRequested=false; } });
      var secureStart = 0;
      var secureNode = document.getElementById('wsm-secure-report');
      var stages = ['H00_INPUT_RECEIVED','H01_INPUT_VALIDATED','H02_PREFLIGHT_STARTED','H03_PREFLIGHT_COMPLETED','H04_REQUEST_CREATED','H05_REQUEST_DISPATCHED','H06_RESPONSE_HEADERS_RECEIVED','H07_RESPONSE_BODY_RECEIVED','H08_JSON_PARSE_COMPLETED','H09_RESPONSE_CLASSIFIED','H10_SUCCESS_SCHEMA_VALIDATED','H11_UI_TRANSITION_ATTEMPTED','H12_COMPLETED'];
      function secureText() { return window.WsmRustNative.serializeReport(secureAttempt); }
      function secureRender() {
        if (!secureAttempt) return;
        secureAttempt.elapsed_ms = Math.max(0, Date.now()-secureStart);
        var verdict = secureAttempt.network_dispatch_confirmed === true ? 'ارسال شبکه تأیید شد' : secureAttempt.network_dispatch_confirmed === false ? 'درخواست به transport تحویل نشد' : 'تلاش برای ارسال انجام شد، اما لایه فعلی ارسال شبکه را تأیید نمی‌کند';
        var messages = {ACCESS_KEY_INVALID_REVOKED_OR_EXPIRED:'سرور کلید دسترسی را نامعتبر، باطل یا منقضی تشخیص داد.',ACCESS_KEY_OWNER_NOT_ALLOWED:'مالک کلید برای استفاده از برنامه مجاز یا فعال نیست.',IP_TEMPORARILY_BLOCKED:'سرور این اتصال را موقتاً محدود کرده است.',SERVER_CRYPTO_UNAVAILABLE:'سرویس رمزنگاری لازم در سرور در دسترس نیست.',SERVER_WOOCOMMERCE_UNAVAILABLE:'WooCommerce یا سرویس لازم فروشگاه در سرور آماده نیست.',SERVER_SECURITY_OR_WAF_RESPONSE:'پاسخ امنیتی غیر JSON دریافت شد؛ بررسی امنیت سرور لازم است.',TRANSPORT_OUTCOME_UNKNOWN_NO_RESPONSE:'تلاش برای ارسال انجام شد اما پاسخی در دسترس برنامه قرار نگرفت.',MALFORMED_SUCCESS_SCHEMA:'سرور پاسخ موفق داد، اما ساختار پاسخ با قرارداد برنامه سازگار نبود.',HANDSHAKE_BOOTSTRAP_SUCCESS:'اتصال امن برقرار شد؛ ورود کارمند را ادامه دهید.'};
        secureAttempt.safe_message = secureAttempt.diagnostic_category === 'PREFLIGHT_FAILURE' ? 'هیچ مسیر عمومی موفق نبود؛ handshake انجام نشد. جزئیات هر مسیر را بررسی کنید.' : messages[secureAttempt.diagnostic_category] || 'گزارش امن را برای بررسی نگه دارید.';
        function routeLine(label, route) { return label + ': ' + (!route ? 'NOT_ATTEMPTED' : ('در دسترس: ' + (route.available ? 'بله' : 'خیر') + ' / ' + route.error_category + ' / ' + route.preflight_stage + ' / ' + route.elapsed_ms + ' ms / HTTP ' + (route.http_status || '—') + (route.source === 'cache' ? ' / نتیجه ثبت‌شده قبلی' : ''))); }
        var choiceMessages = {BOTH_FAILED:'هیچ‌یک از دو مسیر عمومی موفق نشد؛ handshake اجرا نشد.', NO_TRANSPORT_AVAILABLE:'هیچ مسیر اتصال عمومی در دسترس نبود؛ handshake اجرا نشد.', PREFLIGHT_INTERNAL_ERROR:'بررسی داخلی یک یا هر دو مسیر کامل نشد؛ گزارش امن را بررسی کنید.', WEBVIEW_FAILED_NATIVE_SELECTED:'WebView ناموفق بود؛ Native انتخاب شد.', NATIVE_FAILED_WEBVIEW_SELECTED:'Native ناموفق بود؛ WebView انتخاب شد.', BOTH_SUCCEEDED_NATIVE_PREFERRED:'هر دو مسیر عمومی موفق بودند؛ Native انتخاب شد.', NATIVE_SELECTED:'مسیر Native انتخاب شد.', WEBVIEW_SELECTED:'مسیر WebView انتخاب شد.', RUST_NATIVE_SELECTED:'مسیر محدود Rust انتخاب شد.', RUST_NATIVE_DIAGNOSTIC_FAILED:'تشخیص Native موفق نبود؛ handshake اجرا نشد.'};
        var rd = secureAttempt.preflight_rust_native, re = rd && rd.safe_error;
        var rustLine = rd ? '\\nRust Native Diagnostic: accepted=' + rd.invocation_accepted + ' / response=' + rd.response_received + ' / ' + rd.elapsed_ms + ' ms / HTTP ' + (rd.http_status || '—') + ' / stage=' + (re.safe_error_stage || '—') + ' / kind=' + (re.safe_error_kind || '—') + ' / flags=' + [re.is_builder,re.is_request,re.is_connect,re.is_timeout,re.is_body,re.is_decode,re.is_redirect].join(',') + ' / schema=' + rd.schema_category + '\\n' : '';
        var routeDetails = rustLine + routeLine('WebView API',secureAttempt.preflight_webview) + '\\n' + routeLine('Native API',secureAttempt.preflight_native) + '\\nنتیجه انتخاب: ' + secureAttempt.preflight_selection_reason + '\\n' + (choiceMessages[secureAttempt.preflight_selection_reason] || '') + '\\n';
        secureNode.textContent = routeDetails + 'شناسه تلاش: ' + secureAttempt.request_id + '\\nتست عمومی سایت: ' + secureAttempt.public_preflight + '\\nاتصال امن: ' + secureAttempt.handshake + '\\nمسیر اتصال: ' + secureAttempt.transport + '\\n' + verdict + '\\nآخرین مرحله موفق: ' + secureAttempt.last_successful_stage + '\\nمرحله شکست: ' + (secureAttempt.failed_stage || '—') + '\\nHTTP: ' + (secureAttempt.http_status || '—') + '\\nنوع پاسخ: ' + secureAttempt.content_type_category + '\\nکد امن سرور: ' + (secureAttempt.wp_error_code || '—') + '\\nدسته: ' + (secureAttempt.diagnostic_category || '—') + '\\nساختار: ' + secureAttempt.schema_category + '\\nاقدام: ' + secureAttempt.safe_message;
      }
      function secureBegin() {
        var bytes = new Uint8Array(16); crypto.getRandomValues(bytes);
        secureStart = Date.now();
        secureAttempt = Object.assign(window.WsmRustNative.createReport(),{app_version:'2.3.0.159', diagnostic_version:'2', request_id:Array.from(bytes,function(x){return x.toString(16).padStart(2,'0');}).join(''), public_preflight:'NOT_RUN', preflight_attempt_order:[], preflight_attempt_count:0, preflight_total_elapsed_ms:0, preflight_selection_reason:'NO_TRANSPORT_AVAILABLE', preflight_cache_used:false, preflight_webview:null, preflight_native:null, selected_transport:'none', handshake:'NOT_STARTED', transport:'none', current_stage:null, last_successful_stage:null, failed_stage:null, request_created:false, transport_invocation_started:false, transport_invocation_returned:false, network_dispatch_confirmed:false, response_received:false, http_status:null, content_type_category:'UNKNOWN', redirect_detected:false, redirect_host_same:null, json_parse_result:'NOT_ATTEMPTED', wp_error_code:null, schema_category:'NO_RESPONSE', schema_valid:false, missing_field_count:0, ui_transition_attempted:false, ui_transition_success:'unknown', diagnostic_category:null});
        secureAdvance('H00_INPUT_RECEIVED',{});
      }
      function secureAdvance(stage, data) {
        if (!secureAttempt) return;
        if (stage === 'TRANSPORT_INVOCATION_RETURNED') { secureAttempt.transport_invocation_returned = true; secureRender(); return; }
        if (stage === 'REDIRECT_DETECTED') { secureAttempt.redirect_detected = true; secureAttempt.redirect_host_same = data.redirect_host_same === true ? true : data.redirect_host_same === false ? false : null; secureRender(); return; }
        var next = stages.indexOf(stage), previous = stages.indexOf(secureAttempt.current_stage);
        if (next < 0 || next <= previous) return;
        if (stage === 'H05_REQUEST_DISPATCHED' && !secureAttempt.request_created) return;
        if (stage === 'H06_RESPONSE_HEADERS_RECEIVED' && !secureAttempt.transport_invocation_started) return;
        if (stage === 'H07_RESPONSE_BODY_RECEIVED' && !secureAttempt.response_received) return;
        if (stage === 'H08_JSON_PARSE_COMPLETED' && previous < stages.indexOf('H07_RESPONSE_BODY_RECEIVED')) return;
        if (stage === 'H09_RESPONSE_CLASSIFIED' && previous < stages.indexOf('H07_RESPONSE_BODY_RECEIVED')) return;
        if (stage === 'H10_SUCCESS_SCHEMA_VALIDATED' && previous < stages.indexOf('H09_RESPONSE_CLASSIFIED')) return;
        if (stage === 'H11_UI_TRANSITION_ATTEMPTED' && previous < stages.indexOf('H10_SUCCESS_SCHEMA_VALIDATED')) return;
        if (stage === 'H12_COMPLETED' && !secureAttempt.ui_transition_attempted) return;
        if (stage === 'H06_RESPONSE_HEADERS_RECEIVED' && (!data || !Number.isInteger(data.http_status) || data.http_status < 100 || data.http_status > 599)) return;
        secureAttempt.current_stage = stage; secureAttempt.last_successful_stage = stage;
        if (stage === 'H04_REQUEST_CREATED') secureAttempt.request_created = true;
        if (stage === 'H05_REQUEST_DISPATCHED') { secureAttempt.transport_invocation_started = true; secureAttempt.network_dispatch_confirmed = 'unknown'; }
        if (stage === 'H06_RESPONSE_HEADERS_RECEIVED') { secureAttempt.transport_invocation_returned = true; secureAttempt.response_received = true; secureAttempt.network_dispatch_confirmed = true; secureAttempt.http_status = data.http_status; }
        if (stage === 'H11_UI_TRANSITION_ATTEMPTED') secureAttempt.ui_transition_attempted = true;
        if (stage === 'H08_JSON_PARSE_COMPLETED' && ['SUCCESS','FAILURE','NOT_ATTEMPTED'].includes(data.json_parse_result)) secureAttempt.json_parse_result = data.json_parse_result;
        if (stage === 'H09_RESPONSE_CLASSIFIED') {
          if (['JSON_DECLARED','JSON_DETECTED','HTML_DECLARED','HTML_DETECTED','TEXT','EMPTY','UNKNOWN'].includes(data.content_type_category)) secureAttempt.content_type_category = data.content_type_category;
          if (['BOOTSTRAP_LOGIN_REQUIRED','PERSONAL_LOGIN_READY','WP_REST_ERROR','MALFORMED_SUCCESS','UNKNOWN_JSON','NON_JSON','NO_RESPONSE'].includes(data.schema_category)) secureAttempt.schema_category = data.schema_category;
          if (['wsm_invalid_key','wsm_user_invalid','wsm_ip_blocked','wsm_crypto_unavailable','wsm_woo_missing','wsm_client_id_invalid','wsm_device_blocked','wsm_device_pending','wsm_device_unavailable','wsm_device_schema_unavailable','wsm_bootstrap_random_failed','wsm_signing_key_failed','rest_invalid_param','rest_missing_callback_param','WP_ERROR_UNKNOWN'].includes(data.wp_error_code)) secureAttempt.wp_error_code = data.wp_error_code;
          if (typeof data.diagnostic_category === 'string' && /^[A-Z_]{3,64}$/.test(data.diagnostic_category)) secureAttempt.diagnostic_category = data.diagnostic_category;
          secureAttempt.schema_valid = data.schema_valid === true;
          if (Number.isInteger(data.missing_field_count) && data.missing_field_count >= 0 && data.missing_field_count < 10) secureAttempt.missing_field_count = data.missing_field_count;
        }
        secureRender();
      }
      function secureFail(category) {
        if (!secureAttempt) return;
        secureAttempt.handshake = category === 'PREFLIGHT_FAILURE' ? 'NOT_STARTED' : 'FAIL';
        secureAttempt.failed_stage = stages[Math.min(stages.indexOf(secureAttempt.current_stage)+1,stages.length-1)];
        if (category === 'PREFLIGHT_FAILURE') { secureAttempt.failed_stage = 'H03_PREFLIGHT_COMPLETED'; secureAttempt.last_successful_stage = 'H02_PREFLIGHT_STARTED'; }
        if (category === 'HANDSHAKE_UI_TRANSITION_FAILURE') secureAttempt.failed_stage = 'H11_UI_TRANSITION_ATTEMPTED';
        if (secureAttempt.current_stage === 'H09_RESPONSE_CLASSIFIED') { secureAttempt.failed_stage = 'H09_RESPONSE_CLASSIFIED'; secureAttempt.last_successful_stage = secureAttempt.json_parse_result === 'NOT_ATTEMPTED' ? 'H07_RESPONSE_BODY_RECEIVED' : 'H08_JSON_PARSE_COMPLETED'; }
        if (category === 'HANDSHAKE_REDIRECT_REJECTED') secureAttempt.failed_stage = 'H09_RESPONSE_CLASSIFIED';
        secureAttempt.diagnostic_category = category;
        if (category === 'HANDSHAKE_REDIRECT_REJECTED') secureAttempt.redirect_detected = true;
        secureRender();
      }
      document.getElementById('wsm-save-report').addEventListener('click',function(){
        if (!secureAttempt) return;
        var url = null, link = null;
        try {
          var blob = new Blob([secureText()],{type:'application/json'}); link = document.createElement('a');
          url = URL.createObjectURL(blob); link.href=url; link.download='wsm-handshake-diagnostic-'+secureAttempt.request_id+'.json';
          document.body.appendChild(link); link.click(); setStatus('گزارش امن برای ذخیره آماده شد.', 'ok');
        } catch (_) { setStatus('ذخیره گزارش امن انجام نشد.', 'error'); }
        finally { if (link) link.remove(); if (url) URL.revokeObjectURL(url); }
      });
      document.getElementById('wsm-manual-again').addEventListener('click',function(){ if (!requestInFlight) form.requestSubmit(); });
      document.getElementById('wsm-report-import').addEventListener('change',function(event){
        var input = event.target, file = input.files && input.files[0], result = document.getElementById('wsm-report-version');
        if (!file || file.size > 65536) { result.textContent = 'INVALID_REPORT'; input.value = ''; return; }
        var reader = new FileReader(); reader.onload = function(){ try { result.textContent = window.WsmTransportMatrix.reportVersion(JSON.parse(reader.result)); } catch (_) { result.textContent = 'INVALID_REPORT'; } input.value = ''; };
        reader.onerror = function(){ result.textContent = 'INVALID_REPORT'; input.value = ''; }; reader.readAsText(file);
      });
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
        var report = secureText();
        if (!navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') { var field = document.createElement('textarea'); field.value = report; document.body.appendChild(field); field.select(); var copied = false; try { copied = document.execCommand('copy'); } catch (_) {} field.remove(); setStatus(copied ? 'گزارش امن کپی شد.' : 'کپی امن در این محیط در دسترس نیست.', copied ? 'ok' : 'error'); return; }
        navigator.clipboard.writeText(report).then(function () { setStatus('گزارش امن کپی شد.', 'ok'); }, function () { setStatus('کپی گزارش امن ناموفق بود.', 'error'); });
      });
      function safeRoute(r, source) {
        var categories = ['WEBVIEW_NOT_AVAILABLE','WEBVIEW_NOT_ATTEMPTED','WEBVIEW_INVOCATION_FAILURE','WEBVIEW_FETCH_REJECTED','WEBVIEW_TIMEOUT','WEBVIEW_ABORTED','WEBVIEW_HTTP_ERROR','WEBVIEW_REDIRECT','WEBVIEW_NON_JSON_RESPONSE','WEBVIEW_MALFORMED_JSON','WEBVIEW_SCHEMA_MISMATCH','WEBVIEW_PUBLIC_API_SUCCESS','WEBVIEW_UNKNOWN_FAILURE','NATIVE_PLUGIN_UNAVAILABLE','NATIVE_RUNTIME_UNAVAILABLE','NATIVE_NOT_ATTEMPTED','NATIVE_INVOCATION_FAILURE','NATIVE_COMMAND_REJECTED','NATIVE_TRANSPORT_FAILURE','NATIVE_TIMEOUT','NATIVE_HTTP_ERROR','NATIVE_REDIRECT','NATIVE_NON_JSON_RESPONSE','NATIVE_MALFORMED_JSON','NATIVE_SCHEMA_MISMATCH','NATIVE_PUBLIC_API_SUCCESS','NATIVE_UNKNOWN_FAILURE'];
        var codes = ['TIMEOUT','ABORTED','IPC_MISSING_CLIENT_CONFIG','IPC_INVALID_ARGS','PERMISSION_OR_SCOPE_DENIED','IPC_COMMAND_NOT_FOUND','PLUGIN_UNAVAILABLE','TRANSPORT_SEND_FAILURE','CERTIFICATE_MENTIONED','TLS_MENTIONED','DNS_MENTIONED','TIMEOUT_MENTIONED','FETCH_FAILED','FETCH_TYPE_ERROR','UNKNOWN_FAILURE'];
        var names = ['String','TypeError','Error','SyntaxError','AbortError','Unknown'];
        var result = {available:r.available === true, attempted:source === 'cache' ? false : r.attempted === true ? true : r.attempted === false ? false : 'unknown',
          invocation_started:source === 'cache' ? false : r.invocation_started === true ? true : r.invocation_started === false ? false : 'unknown', invocation_returned:source === 'cache' ? false : r.invocation_returned === true ? true : r.invocation_returned === false ? false : 'unknown',
          network_dispatch_confirmed:source === 'cache' ? 'unknown' : r.network_dispatch_confirmed === true ? true : r.network_dispatch_confirmed === false ? false : 'unknown',
          response_received:source !== 'cache' && r.response_received === true, elapsed_ms:Number.isFinite(r.elapsed_ms) ? Math.max(0,Math.round(r.elapsed_ms)) : 0,
          http_status:Number.isInteger(r.http_status) && r.http_status >= 100 && r.http_status <= 599 ? r.http_status : null,
          content_type_category:['JSON_DECLARED','JSON_DETECTED','HTML_DECLARED','TEXT','UNKNOWN'].includes(r.content_type_category) ? r.content_type_category : 'UNKNOWN',
          redirect_detected:r.redirect_detected === true, json_parse_result:['SUCCESS','FAILURE','INCOMPLETE','NOT_ATTEMPTED'].includes(r.json_parse_result) ? r.json_parse_result : 'NOT_ATTEMPTED',
          error_category:categories.includes(r.error_category) ? r.error_category : (r.transport === 'native' ? 'NATIVE_UNKNOWN_FAILURE' : 'WEBVIEW_UNKNOWN_FAILURE'),
          safe_error_code:codes.includes(r.safe_error_code) ? r.safe_error_code : null, safe_error_name:names.includes(r.safe_error_name) ? r.safe_error_name : null,
          safe_message:r.success ? 'public API available' : 'public API request failed', preflight_stage:['NOT_ATTEMPTED','INVOCATION','RESPONSE','JSON','COMPLETE'].includes(r.preflight_stage) ? r.preflight_stage : 'NOT_ATTEMPTED', source:source};
        result.stage = result.preflight_stage;
        if (r.transport === 'native') { result.plugin_available = r.plugin_available === true; result.tauri_runtime_available = r.tauri_runtime_available === true; }
        if (source === 'cache') { result.cached_result = {success:r.success === true,http_status:result.http_status,elapsed_ms:result.elapsed_ms,error_category:result.error_category}; result.http_status = null; result.elapsed_ms = 0; result.content_type_category = 'UNKNOWN'; result.redirect_detected = false; result.json_parse_result = 'NOT_ATTEMPTED'; result.error_category = r.transport === 'native' ? 'NATIVE_NOT_ATTEMPTED' : 'WEBVIEW_NOT_ATTEMPTED'; result.preflight_stage = 'NOT_ATTEMPTED'; result.stage = 'NOT_ATTEMPTED'; result.safe_error_code = null; result.safe_error_name = null; result.safe_message = 'cached preflight result'; result.network_dispatch_confirmed = false; }
        return result;
      }
      async function runTransportMatrix(site) {
        var start = Date.now(), runtime = window.WsmConnection.detectRuntime(window), runtimeAvailable = !!(window.__TAURI_INTERNALS__ && typeof window.__TAURI_INTERNALS__.invoke === 'function'), webAvailable = typeof window.fetch === 'function', nativeAvailable = !!runtime && typeof window.WsmNativeFetch === 'function';
        if (publicCache && publicCache.site === site && Date.now()-publicCache.time < 60000 && publicCache.webAvailable === webAvailable && publicCache.nativeAvailable === nativeAvailable && publicCache.runtimeAvailable === runtimeAvailable) {
          displayMatrix(publicCache.result.web, publicCache.result.native, publicCache.result.selected, 'انجام نشده');
          return {web:publicCache.result.web,native:publicCache.result.native,rust:publicCache.result.rust || null,selected:publicCache.result.selected,source:'cache',cache_age_ms:Math.max(0,Date.now()-publicCache.time),attempt_order:[],total_ms:Math.max(0,Date.now()-start)};
        }
        transportReport = [];
        var web, native, internalError = false;
        try { web = await window.WsmTransportMatrix.measurePublic(site, 'webview', window.fetch && window.fetch.bind(window)); }
        catch (_) { internalError = true; web = {transport:'webview',available:webAvailable,success:false,category:'WEBVIEW_UNKNOWN_FAILURE',error_category:'WEBVIEW_UNKNOWN_FAILURE',elapsed_ms:0,attempted:'unknown',invocation_started:'unknown',invocation_returned:'unknown',network_dispatch_confirmed:webAvailable?'unknown':false}; }
        addSafeRecord(web);
        try { native = await window.WsmTransportMatrix.measurePublic(site, 'native', window.WsmConnection.detectRuntime(window) ? window.WsmNativeFetch : undefined, Date.now, {plugin_available:typeof window.WsmNativeFetch === 'function',tauri_runtime_available:runtimeAvailable}); }
        catch (_) { internalError = true; native = {transport:'native',available:nativeAvailable,success:false,category:'NATIVE_UNKNOWN_FAILURE',error_category:'NATIVE_UNKNOWN_FAILURE',elapsed_ms:0,attempted:'unknown',invocation_started:'unknown',invocation_returned:'unknown',network_dispatch_confirmed:nativeAvailable?'unknown':false}; }
        addSafeRecord(native);
        var rust = null;
        var selected = window.WsmTransportMatrix.selectTransport(web, native);
        displayMatrix(web, native, selected, 'انجام نشده');
        var order = []; if (web.attempted === true) order.push('webview'); if (native.attempted === true) order.push('native');
        var result = {web:web, native:native, rust:rust, selected:selected, source:'live', internal_error:internalError, attempt_order:order, total_ms:Math.max(0,Date.now()-start)};
        if (selected && !rust) publicCache = {site:site,time:Date.now(),webAvailable:webAvailable,nativeAvailable:nativeAvailable,runtimeAvailable:runtimeAvailable,result:result};
        return result;
      }
      function requestJson(url, options, timeoutMs) {
        options = options || {};
        var desktop = window.WsmConnection.detectRuntime(window);
        var deps = {isTauri:desktop, nativeFetch:window.WsmNativeFetch, webFetch:window.fetch && window.fetch.bind(window), timeout:timeoutMs};
        var method = String(options.method || 'GET').toUpperCase();
        if (method === 'GET') return window.WsmConnection.publicStoreTest(url, deps);
        secureAttempt.public_preflight = 'IN_PROGRESS'; secureAdvance('H02_PREFLIGHT_STARTED',{});
        var directMode = directRequested && !!failedMatrix;
        var attemptId = nativeGate.begin();
        if (!attemptId) { secureFail('PREFLIGHT_FAILURE'); return Promise.reject(new Error('NATIVE_DIAGNOSTIC_REQUIRED')); }
        return nativeGate.diagnose(attemptId).then(async function (nativeResult) {
          var matrix = directMode ? failedMatrix : await runTransportMatrix(url.replace(/handshake$/, ''));
          matrix.rust = nativeResult.diagnostic;
          matrix.selected = nativeResult.passed ? 'rust_native' : null;
          matrix.attempt_order = ['rust_native'].concat(matrix.attempt_order);
          displayMatrix(matrix.web, matrix.native, matrix.selected, 'انجام نشده');
          secureAttempt.preflight_cache_used = matrix.source === 'cache';
          secureAttempt.preflight_attempt_order = matrix.attempt_order; secureAttempt.preflight_attempt_count = matrix.attempt_order.length; secureAttempt.preflight_attempt_count_complete = matrix.source === 'cache' || (matrix.web.attempted !== 'unknown' && matrix.native.attempted !== 'unknown');
          secureAttempt.preflight_total_elapsed_ms = matrix.total_ms; secureAttempt.preflight_selection_reason = matrix.selected === 'rust_native' ? 'RUST_NATIVE_SELECTED' : 'RUST_NATIVE_DIAGNOSTIC_FAILED';
          secureAttempt.preflight_webview = safeRoute(matrix.web,matrix.source); secureAttempt.preflight_native = safeRoute(matrix.native,matrix.source);
          secureAttempt.preflight_rust_native = matrix.rust ? window.WsmRustNative.safeMetadata(matrix.rust) : null;
          if (matrix.source === 'cache') secureAttempt.preflight_cache_age_ms = matrix.cache_age_ms;
          secureAttempt.selected_transport = matrix.selected || 'none';
          secureAttempt.public_preflight = matrix.selected ? 'PASS' : 'FAIL'; secureAdvance('H03_PREFLIGHT_COMPLETED',{});
          if (!matrix.selected) { failedMatrix=matrix; directButton.hidden=false; directExplanation.hidden=false; secureFail('PREFLIGHT_FAILURE'); addSafeRecord({transport:'none', stage:'selection', success:false, elapsed_ms:0, category:'BOTH_TRANSPORTS_FAILED', keyInfo:keyInfo}); throw new Error('اتصال ممکن نیست. کد: BOTH_TRANSPORTS_FAILED'); }
          var chosenTransport = 'rust_native';
          if (chosenTransport === 'rust_native') { deps.transport='native'; deps.isTauri=true; } else { deps.transport=chosenTransport; }
          secureAttempt.selected_transport = chosenTransport;
          directButton.hidden=true; directExplanation.hidden=true; failedMatrix=null;
          secureAttempt.transport = chosenTransport; secureAttempt.handshake = 'IN_PROGRESS';
          deps.observe = secureAdvance;
          deps.handshakeDiagnostics = true;
          var requestId = secureAttempt.request_id;
          var started = Date.now();
          try {
            var result = await nativeGate.handshake(attemptId,options.body,secureAdvance,function(d){secureAttempt.rust_handshake=d;});
            var envelope = result.payload || {};
            var data = envelope && envelope.data && typeof envelope.data === 'object' ? envelope.data : envelope;
            var schema = window.WsmConnection.classifyHandshakeSchema(data);
            if (!schema.schema_valid) throw {category:'INVALID_RESPONSE',httpStatus:result.response.status};
            addSafeRecord({transport:chosenTransport, stage:'handshake', success:true, elapsed_ms:Math.max(0,Date.now()-started), http_status:result.response.status, request_id:requestId, keyInfo:keyInfo});
            secureAttempt.handshake = 'SUCCESS'; secureRender();
            displayMatrix(matrix.web, matrix.native, chosenTransport, 'موفق — شناسه محلی: ' + requestId);
            return result;
          } catch (error) {
            var safe = window.WsmConnection.redactDiagnostic(error);
            var category = safe.category === 'INVALID_RESPONSE' ? 'API_RESPONSE_INVALID' : safe.category;
            if (!secureAttempt.transport_invocation_started) category = 'HANDSHAKE_NOT_DISPATCHED';
            secureFail(category);
            var guidance = {ACCESS_KEY_INVALID_OR_EXPIRED:'کلید ممکن است نامعتبر، باطل یا منقضی باشد؛ کلید را در وردپرس بررسی کنید.',
              ACCESS_KEY_OWNER_NOT_ALLOWED:'وضعیت و دسترسی مالک کلید را بررسی کنید.',
              SERVER_SECURITY_OR_WAF_BLOCK:'سرور درخواست را رد کرد؛ تنظیمات امنیتی یا مجوزها را بررسی کنید.',
              HANDSHAKE_RATE_LIMITED_OR_IP_BLOCKED:'محدودیت درخواست یا مسدودی موقت را بررسی کنید.',
              SERVER_CRYPTO_UNAVAILABLE:'وضعیت رمزنگاری سرور را بررسی کنید.',
              HANDSHAKE_TRANSPORT_FAILURE:'پاسخ HTTP در دسترس برنامه قرار نگرفت؛ علت انتقال را بررسی کنید.'};
            addSafeRecord({transport:chosenTransport, stage:'handshake', success:false, elapsed_ms:Math.max(0,Date.now()-started), category:category, http_status:safe.httpStatus, server_code:safe.serverCode, request_id:requestId, keyInfo:keyInfo});
            displayMatrix(matrix.web, matrix.native, chosenTransport, 'ناموفق (' + category + (safe.httpStatus ? ' HTTP ' + safe.httpStatus : '') + (safe.serverCode ? ' / ' + safe.serverCode : '') + ') — شناسه محلی: ' + requestId);
            throw new Error('اتصال امن ناموفق بود. کد: ' + category + (safe.httpStatus ? ' HTTP ' + safe.httpStatus : '') + (safe.serverCode ? ' / ' + safe.serverCode : '') + ' — شناسه محلی: ' + requestId + (guidance[category] ? ' — ' + guidance[category] : ''));
          }
        });
"""
    html = replace_once(html, anchor, injection)
    html = replace_once(html, "      form.addEventListener('submit', function (event) {\n        event.preventDefault();\n        if (requestInFlight) return;\n        var target;\n        try { target = currentTarget(); }\n        catch (error) { setStatus(error.message || 'نشانی سایت معتبر نیست.', 'error'); return; }", "      form.addEventListener('submit', function (event) {\n        event.preventDefault();\n        if (requestInFlight) return;\n        secureBegin();\n        var target;\n        try { target = currentTarget(); }\n        catch (error) { secureFail('INPUT_INVALID'); setStatus('نشانی سایت معتبر نیست.', 'error'); return; }")
    html = replace_once(html, "if (!keyInfo.key_format_valid) { transportReport = [];", "if (!keyInfo.key_format_valid) { secureFail('INPUT_INVALID'); transportReport = [];")
    html = replace_once(html, "        var info = platformInfo();", "        secureAdvance('H01_INPUT_VALIDATED',{});\n        keyInput.value = '';\n        var info = platformInfo();")
    html = replace_once(html, "            throw new Error('اطلاعات اتصال در حافظهٔ برنامه ذخیره نشد. دسترسی ذخیره‌سازی WebView را بررسی و دوباره تلاش کنید.');", "            secureFail('HANDSHAKE_UI_TRANSITION_FAILURE'); throw new Error('اطلاعات اتصال در حافظه برنامه ذخیره نشد.');")
    html = replace_once(html, "          location.replace(destination);", "          secureAdvance('H11_UI_TRANSITION_ATTEMPTED',{});\n          try { location.replace(destination); secureAdvance('H12_COMPLETED',{}); } catch (_) { secureAttempt.ui_transition_success = false; secureFail('HANDSHAKE_UI_TRANSITION_FAILURE'); throw new Error('انتقال به مرحله بعد انجام نشد.'); }")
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
    if not old_match or not new_match: raise ValueError('CONNECTION_SCRIPT_MISSING')
    def digest(document, match):
        value = document[match.start()+len('<script>'):match.end()-len('</script>')]
        return "'sha256-"+base64.b64encode(hashlib.sha256(value.encode()).digest()).decode()+"'"
    old_hash, new_hash = digest(original,old_match), digest(html,new_match)
    observer.set_stage('O06_CONFIG_PATCHED')
    config_path = copy/'src-tauri/tauri.conf.json'
    config = json.loads(config_path.read_text(encoding='utf-8-sig'))
    for window in config['app']['windows']:
        window['zoomHotkeysEnabled'] = False
    config['app']['security']['csp'] = replace_once(config['app']['security']['csp'],old_hash,old_hash+' '+new_hash, 'CSP_HASH_MISSING')
    if config['app']['security'].get('capabilities') != ['default']: raise ValueError('CAPABILITY_BASELINE_MISMATCH')
    config['app']['security']['capabilities'].extend(['wsm-rust-native','wsm-child-close','wsm-native-zoom'])
    plugins = config.setdefault('plugins',{})
    if not isinstance(plugins,dict) or 'http' in plugins: raise ValueError('CARGO_PLUGIN_CONFIG_MISMATCH')
    plugins['http'] = {'scopeRedirects':True}
    observer.set_stage('O07_CAPABILITY_PATCHED')
    cap_path = copy/'src-tauri/capabilities/default.json'
    capability = json.loads(cap_path.read_text(encoding='utf-8-sig'))
    matches = [p for p in capability['permissions'] if isinstance(p,dict) and p.get('identifier') == 'http:default']
    if matches != [{'identifier':'http:default','allow':[{'url':'https://rointansupplement.ir/wp-json/**'}]}]: raise ValueError('HTTP_SCOPE_MISMATCH')
    matches[0]['allow'] = SCOPE
    observer.set_stage('O08_RUST_SOURCE_WRITTEN')
    rust_path = copy/'src-tauri/src/wsm_rust_native.rs'
    rust_path.write_bytes((HERE/'rust_native_diagnostic.rs').read_bytes())
    observer.set_stage('O09_COMMANDS_REGISTERED')
    lib_path = copy/'src-tauri/src/lib.rs'
    lib = lib_path.read_text(encoding='utf-8')
    if 'invoke_handler(' in lib or 'mod wsm_rust_native;' in lib: raise ValueError('LIB_REGISTRATION_ANCHOR_MISSING')
    lib = 'mod wsm_rust_native;\n' + replace_once(lib, '    let app = tauri::Builder::default()\n', '    let app = tauri::Builder::default()\n        .invoke_handler(tauri::generate_handler![wsm_rust_native::wsm_diagnostic_public_get, wsm_rust_native::wsm_diagnostic_handshake_post])\n', 'LIB_REGISTRATION_ANCHOR_MISSING')
    lib_path.write_text(lib,encoding='utf-8', newline='\n')
    observer.set_stage('O10_PERMISSIONS_WRITTEN')
    custom = {'identifier':'wsm-rust-native','windows':['main'],'permissions':['allow-wsm-diagnostic-public-get','allow-wsm-diagnostic-handshake-post']}
    (copy/'src-tauri/capabilities/wsm-rust-native.json').write_text(json.dumps(custom,ensure_ascii=False,indent=2)+'\n',encoding='utf-8', newline='\n')
    (copy/'src-tauri/capabilities/wsm-child-close.json').write_text(json.dumps(CHILD_CLOSE_CAPABILITY,ensure_ascii=False,indent=2)+'\n',encoding='utf-8', newline='\n')
    (copy/'src-tauri/capabilities/wsm-native-zoom.json').write_text(json.dumps(ZOOM_CAPABILITY,ensure_ascii=False,indent=2)+'\n',encoding='utf-8', newline='\n')
    permissions = copy/'src-tauri/permissions/wsm-rust-native.toml'
    permissions.parent.mkdir(parents=True,exist_ok=True)
    permissions.write_text('[[permission]]\nidentifier = "allow-wsm-diagnostic-public-get"\ncommands.allow = ["wsm_diagnostic_public_get"]\n\n[[permission]]\nidentifier = "allow-wsm-diagnostic-handshake-post"\ncommands.allow = ["wsm_diagnostic_handshake_post"]\n',encoding='utf-8', newline='\n')
    observer.set_stage('O11_BUNDLE_CREATED')
    with tempfile.TemporaryDirectory(prefix='wsm-connection-build-') as folder:
        entry, output = Path(folder)/'entry.js', Path(folder)/'bundle.js'
        entry.write_text("import { fetch as nativeFetch } from '@tauri-apps/plugin-http';\nimport engine from ENGINE;\nimport matrix from MATRIX;\nimport bridge from BRIDGE;\nimport { invoke } from '@tauri-apps/api/core';\nwindow.WsmConnection=engine;window.WsmTransportMatrix=matrix;window.WsmNativeFetch=nativeFetch;window.WsmRustNative=bridge;window.WsmRustInvoke=invoke;\n".replace('ENGINE',json.dumps(str(HERE/'personal_connection_engine.js'))).replace('MATRIX',json.dumps(str(HERE/'personal_transport_matrix.js'))).replace('BRIDGE',json.dumps(str(HERE/'rust_native_bridge.js'))),encoding='utf-8', newline='\n')
        run_overlay_process(observer,'ESBUILD_BUNDLE',esbuild_command+[str(entry),'--bundle','--format=iife','--platform=browser','--outfile='+str(output)], esbuild_entry, env=dict(os.environ,NODE_PATH=str(node_modules)))
        bundle = output.read_bytes()
    (path.parent/'personal-connection-bundle.js').write_bytes(bundle)
    path.write_text(html,encoding='utf-8', newline='\n')
    cargo_path.write_text(cargo,encoding='utf-8', newline='\n')
    config_path.write_text(json.dumps(config,ensure_ascii=False,indent=2)+'\n',encoding='utf-8', newline='\n')
    cap_path.write_text(json.dumps(capability,ensure_ascii=False,indent=2)+'\n',encoding='utf-8', newline='\n')
    observer.set_stage('O12_ASSET_AUDIT_PASS')
    with tempfile.TemporaryDirectory(prefix='wsm-asset-audit-') as folder:
        output = Path(folder)/'assets.json'
        run_overlay_process(observer,'ASSET_AUDIT',[sys.executable,str(HERE/'prepare_packaged_assets.py'),'--dist',str(copy/'wsm-app/dist'),'--output',str(output)], Path(sys.executable))
        if not json.loads(output.read_text(encoding='utf-8')).get('passed'): raise ValueError('ASSET_PREPARATION_FAILURE')
    observer.set_stage('O13_OVERLAY_VERIFY_PASS')
    audited = verify_experimental_overlay(copy)
    observer.set_stage('O14_COMPLETE')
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
        if not candidate.is_relative_to(copy): raise ValueError('OVERLAY_INPUT_OUTSIDE_COPY')
    # Only the packaged frontend is relevant; dependencies and compiler outputs
    # commonly contain test material but are not shipped as frontend assets.
    if prep.check_no_qa_tooling(copy/'wsm-app/dist'): raise ValueError('ASSET_HYGIENE_FAILURE')
    hashes = {name:hashlib.sha256((copy/name).read_bytes()).hexdigest() for name in AUDITED_FILES}
    if expected_hashes is not None and hashes != expected_hashes: raise ValueError('AUDITED_HASH_MISMATCH')
    config = json.loads((copy/'src-tauri/tauri.conf.json').read_text(encoding='utf-8-sig'))
    csp = config['app']['security']['csp']
    if not isinstance(csp,str) or 'unsafe-eval' in csp or '9222' in csp: raise ValueError('UNSAFE_CSP')
    html = (copy/'wsm-app/dist/connect.html').read_text(encoding='utf-8')
    if '<script src="./personal-connection-bundle.js"></script>' not in html or 'requestInFlight' not in html: raise ValueError('CONNECTION_PAGE_INCOMPLETE')
    match = re.search(r'<script>\s*(\(function \(\) \{.*?\}\)\(\);\s*)</script>',html,re.S)
    if not match: raise ValueError('CONNECTION_SCRIPT_MISSING')
    code = html[match.start()+len('<script>'):match.end()-len('</script>')]
    digest = "'sha256-"+base64.b64encode(hashlib.sha256(code.encode()).digest()).decode()+"'"
    if digest not in csp: raise ValueError('CSP_HASH_MISSING')
    original = json.loads((PROTECTED/'src-tauri/tauri.conf.json').read_text(encoding='utf-8'))['app']['security']['csp']
    old_html = (PROTECTED/'wsm-app/dist/connect.html').read_text(encoding='utf-8')
    old_match = re.search(r'<script>\s*(\(function \(\) \{.*?\}\)\(\);\s*)</script>',old_html,re.S)
    if not old_match: raise ValueError('CONNECTION_SCRIPT_MISSING')
    old_code = old_html[old_match.start()+len('<script>'):old_match.end()-len('</script>')]
    old_digest = "'sha256-"+base64.b64encode(hashlib.sha256(old_code.encode()).digest()).decode()+"'"
    if csp != replace_once(original,old_digest,old_digest+' '+digest, 'CSP_HASH_MISSING'): raise ValueError('CSP_CHANGED_UNEXPECTEDLY')
    if config.get('plugins',{}).get('http') != {'scopeRedirects':True}: raise ValueError('REDIRECT_SCOPE_DISABLED')
    if json.loads((copy/'src-tauri/capabilities/wsm-rust-native.json').read_text()) != {'identifier':'wsm-rust-native','windows':['main'],'permissions':['allow-wsm-diagnostic-public-get','allow-wsm-diagnostic-handshake-post']}: raise ValueError('NATIVE_CAPABILITY_MISMATCH')
    if json.loads((copy/'src-tauri/capabilities/wsm-child-close.json').read_text(encoding='utf-8')) != CHILD_CLOSE_CAPABILITY: raise ValueError('CAPABILITY_BASELINE_MISMATCH')
    if json.loads((copy/'src-tauri/capabilities/wsm-native-zoom.json').read_text(encoding='utf-8')) != ZOOM_CAPABILITY: raise ValueError('CAPABILITY_BASELINE_MISMATCH')
    if any(w.get('zoomHotkeysEnabled') is not False for w in config['app']['windows']): raise ValueError('ZOOM_HOTKEYS_ENABLED')
    cap = json.loads((copy/'src-tauri/capabilities/default.json').read_text(encoding='utf-8-sig'))
    baseline = json.loads((PROTECTED/'src-tauri/capabilities/default.json').read_text(encoding='utf-8'))
    for p in baseline['permissions']:
        if isinstance(p,dict) and p.get('identifier') == 'http:default': p['allow'] = SCOPE
    if cap != baseline or config['app']['security'].get('capabilities') != ['default','wsm-rust-native','wsm-child-close','wsm-native-zoom']: raise ValueError('CAPABILITY_BASELINE_MISMATCH')
    cargo = tomllib.loads((copy/'src-tauri/Cargo.toml').read_text(encoding='utf-8'))
    if cargo['dependencies']['tauri-plugin-http'] != {'version':'=2.10.0','default-features':False,'features':['rustls-tls-native-roots','http2','charset','system-proxy']}: raise ValueError('CARGO_PLUGIN_CONFIG_MISMATCH')
    if 'reqwest' in cargo['dependencies']: raise ValueError('CARGO_PLUGIN_CONFIG_MISMATCH')
    lib = (copy/'src-tauri/src/lib.rs').read_text(encoding='utf-8')
    if '.plugin(tauri_plugin_http::init())' not in lib: raise ValueError('PLUGIN_REGISTRATION_MISSING')
    expected_lib = 'mod wsm_rust_native;\n' + replace_once((PROTECTED/'src-tauri/src/lib.rs').read_text(encoding='utf-8'), '    let app = tauri::Builder::default()\n', '    let app = tauri::Builder::default()\n        .invoke_handler(tauri::generate_handler![wsm_rust_native::wsm_diagnostic_public_get, wsm_rust_native::wsm_diagnostic_handshake_post])\n')
    if lib != expected_lib: raise ValueError('LIB_REGISTRATION_ANCHOR_MISSING')
    if (copy/'src-tauri/src/wsm_rust_native.rs').read_bytes() != (HERE/'rust_native_diagnostic.rs').read_bytes(): raise ValueError('NATIVE_SOURCE_MISMATCH')
    permissions = tomllib.loads((copy/'src-tauri/permissions/wsm-rust-native.toml').read_text(encoding='utf-8'))
    if permissions != {'permission':[{'identifier':'allow-wsm-diagnostic-public-get','commands':{'allow':['wsm_diagnostic_public_get']}},{'identifier':'allow-wsm-diagnostic-handshake-post','commands':{'allow':['wsm_diagnostic_handshake_post']}}]}: raise ValueError('NATIVE_PERMISSION_MISMATCH')
    bundle = (copy/'wsm-app/dist/personal-connection-bundle.js').read_text(encoding='utf-8')
    if 'plugin:http|fetch' not in bundle or 'WsmConnection' not in bundle: raise ValueError('NATIVE_BUNDLE_MARKER_MISSING')
    return hashes

def verify_resolved_http_features(payload):
    """Fail closed on plugin Cargo feature unification, using resolved metadata.

    Inspect the reqwest instance directly linked by the pinned HTTP plugin.
    Its version is reported, not pinned; runtime verification remains required.
    """
    if not isinstance(payload, dict):
        raise ValueError('CARGO_METADATA_INVALID')
    packages = payload.get('packages')
    resolve = payload.get('resolve')
    if not isinstance(packages, list) or not isinstance(resolve, dict) or not isinstance(resolve.get('nodes'), list):
        raise ValueError('CARGO_METADATA_UNRESOLVED')
    matches = [p for p in packages if isinstance(p, dict) and p.get('name') == 'tauri-plugin-http']
    if len(matches) != 1 or matches[0].get('version') != '2.10.0':
        raise ValueError('HTTP_PLUGIN_VERSION_MISMATCH')
    package_id = matches[0].get('id')
    nodes = [n for n in resolve['nodes'] if isinstance(n, dict) and n.get('id') == package_id]
    if not isinstance(package_id, str) or len(nodes) != 1 or not isinstance(nodes[0].get('features'), list):
        raise ValueError('HTTP_PLUGIN_FEATURES_MISSING')
    features = nodes[0]['features']
    if any(not isinstance(x, str) for x in features) or len(features) != len(set(features)):
        raise ValueError('HTTP_PLUGIN_FEATURES_INVALID')
    enabled = set(features)
    required = {'rustls-tls-native-roots', 'http2', 'charset', 'system-proxy'}
    forbidden = {'cookies', 'default', 'dangerous-settings', 'unsafe-headers', 'trust-dns', 'rustls-tls', 'rustls-tls-webpki-roots'}
    if enabled != required or enabled & forbidden or any(x.startswith('native-tls') for x in enabled):
        raise ValueError('HTTP_PLUGIN_FEATURES_UNSAFE')
    reqwest_packages = {p.get('id'):p for p in packages if isinstance(p,dict) and p.get('name') == 'reqwest' and isinstance(p.get('id'),str)}
    plugin_deps = nodes[0].get('dependencies')
    if not isinstance(plugin_deps,list) or any(not isinstance(dep,str) for dep in plugin_deps):
        raise ValueError('REQWEST_RESOLUTION_MISMATCH')
    plugin_reqwest = set(plugin_deps) & reqwest_packages.keys()
    if len(plugin_reqwest)!=1:
        raise ValueError('REQWEST_RESOLUTION_MISMATCH')
    reqwest_id = next(iter(plugin_reqwest))
    reqwest_version = reqwest_packages[reqwest_id].get('version')
    if not isinstance(reqwest_version,str) or not re.fullmatch(r'\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?',reqwest_version):
        raise ValueError('REQWEST_RESOLUTION_MISMATCH')
    reqwest_nodes = [n for n in resolve['nodes'] if isinstance(n,dict) and n.get('id') == reqwest_id]
    if len(reqwest_nodes)!=1 or not isinstance(reqwest_nodes[0].get('features'),list):
        raise ValueError('REQWEST_RESOLUTION_MISMATCH')
    reqwest_features = reqwest_nodes[0]['features']
    if any(not isinstance(x,str) for x in reqwest_features) or len(reqwest_features)!=len(set(reqwest_features)):
        raise ValueError('REQWEST_FEATURES_UNSAFE')
    if 'rustls-tls-native-roots' not in reqwest_features or any(x in {'default','default-tls','rustls-tls-webpki-roots','rustls-tls'} or x.startswith('native-tls') for x in reqwest_features):
        raise ValueError('REQWEST_FEATURES_UNSAFE')
    return {'plugin_version': '2.10.0', 'features': sorted(enabled), 'reqwest_version':reqwest_version,
            'reqwest_features':sorted(reqwest_features)}


def audit_experimental_overlay(copy: Path, expected_hashes):
    """Run independent, fail-closed checks without traversing build dependencies.

    Successful checks are static evidence; they do not prove a network connection.
    The existing verifier remains an additional required check.
    """
    from overlay_failure_evidence import _trace, _safe_type, _message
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
            audit_observer = OverlayObserver()
            audit_observer.set_stage('O13_OVERLAY_VERIFY_PASS')
            record['evidence'] = {'exception_type': _safe_type(exc),
                                  'safe_exception_message': _message(exc, audit_observer),
                                  'traceback_sanitized': _trace(exc)}
        checks.append(record)
    def path(name):
        candidate = (root / name).resolve(strict=True)
        if not candidate.is_relative_to(root):
            raise ValueError('OVERLAY_INPUT_OUTSIDE_COPY')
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
        return len(current) == 568 and prep.aggregate(current) == EXPECTED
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
          lambda: "window.WsmRustNative.createGate(window.WsmRustInvoke, crypto)" in text(page_name)
          and "nativeGate.diagnose(attemptId)" in text(page_name)
          and "matrix.selected = nativeResult.passed ? 'rust_native' : null" in text(page_name)
          and "if (!matrix.selected)" in text(page_name)
          and text(page_name).count("await nativeGate.handshake(attemptId,options.body,secureAdvance") == 1
          and "window.WsmRustNative.handshake(" not in text(page_name)
          and "window.WsmConnection.connectStore(url.replace(/handshake$/, ''), options.body" not in text(page_name)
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
    check('personal_ui_repair_asset','wsm-app/dist/personal-ui-runtime-repair.js',
          lambda: all(x in text('wsm-app/dist/personal-ui-runtime-repair.js') for x in
                      ('wsm-personal-desktop-layout-v1','grid-template-columns:minmax(0,1fr)','wsm-personal-window-close','currentNativeWindow')))
    check('personal_ui_repair_wired','wsm-app/dist/index.html',
          lambda: text('wsm-app/dist/index.html').count('<script src="./personal-ui-runtime-repair.js"></script>') == 1)
    check('child_window_close_permission','src-tauri/capabilities/wsm-child-close.json',
          lambda: parse('src-tauri/capabilities/wsm-child-close.json') == CHILD_CLOSE_CAPABILITY and 'core:window:allow-close' not in parse('src-tauri/capabilities/default.json')['permissions'])
    check('zoom_minimal_scope','src-tauri/capabilities/wsm-native-zoom.json', lambda: parse('src-tauri/capabilities/wsm-native-zoom.json') == ZOOM_CAPABILITY)
    check('zoom_wiring','wsm-app/dist/desktop.html', lambda: all(text(name).count('<script src="./personal-native-zoom.js"></script>') == 1 for name in ('wsm-app/dist/index.html','wsm-app/dist/desktop.html')))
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
