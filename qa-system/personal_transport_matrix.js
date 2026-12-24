/* Connection-only transport matrix; failures do not prove DNS or CORS causes. */
'use strict';
const engine = require('./personal_connection_engine.js');

function selectTransport(webview, native) {
  if (native && native.success === true) return 'native';
  if (webview && webview.success === true) return 'webview';
  return null;
}

function classify(webview, native, diagnostic, handshake) {
  const w = !!(webview && webview.success === true);
  const n = !!(native && native.success === true);
  if (handshake && handshake.attempted === true && handshake.success === false && (w || n))
    return 'HANDSHAKE_FAILURE';
  if (w && n) return 'PUBLIC_CONNECTIVITY_OK';
  if (w && !n) return 'NATIVE_PUBLIC_FAILURE';
  if (!w && n) return 'WEBVIEW_PUBLIC_FAILURE';
  if (diagnostic && diagnostic.dns === 'fail') return 'DNS_OR_NETWORK_POLICY_FAILURE';
  if (diagnostic && diagnostic.dns === 'pass' && diagnostic.tcp === 'fail') return 'TCP_443_FAILURE';
  if (diagnostic && diagnostic.tcp === 'pass' && diagnostic.tls === 'fail') return 'TLS_HANDSHAKE_FAILURE';
  return 'PUBLIC_CONNECTIVITY_FAILURE_UNDETERMINED';
}

async function measurePublic(site, transport, sender, clock = Date.now, details = {}) {
  if (!['webview', 'native'].includes(transport)) throw new Error('unknown transport');
  const start = clock(), native = transport === 'native';
  const available = typeof sender === 'function';
  const record = {transport, stage:'public_get', success:false, elapsed_ms:0,
    available, attempted:false, invocation_started:false, invocation_returned:false,
    network_dispatch_confirmed:false, response_received:false, http_status:null,
    content_type_category:'UNKNOWN', redirect_detected:false, json_parse_result:'NOT_ATTEMPTED',
    error_category:native?'NATIVE_NOT_ATTEMPTED':'WEBVIEW_NOT_ATTEMPTED',
    safe_error_code:null, safe_error_name:null, safe_message:'', preflight_stage:'NOT_ATTEMPTED'};
  if (native) { record.plugin_available = typeof details.plugin_available === 'boolean' ? details.plugin_available : available;
    record.tauri_runtime_available = typeof details.tauri_runtime_available === 'boolean' ? details.tauri_runtime_available : null; }
  let schemaMismatch = false, syncFailure = false;
  const observePublic = (event, data) => {
    if (event === 'invocation_started') { record.attempted = true; record.invocation_started = true; record.network_dispatch_confirmed = 'unknown'; record.preflight_stage = 'INVOCATION'; }
    else if (event === 'invocation_returned') record.invocation_returned = true;
    else if (event === 'invocation_sync_failure') syncFailure = true;
    else if (event === 'response_received') {
      record.response_received = true; record.preflight_stage = 'RESPONSE';
      if (data && Number.isInteger(data.status) && data.status >= 100 && data.status <= 599) { record.http_status = data.status; record.network_dispatch_confirmed = true; }
      if (data && ['JSON_DECLARED','HTML_DECLARED','TEXT','UNKNOWN'].includes(data.content_type_category)) record.content_type_category = data.content_type_category;
    } else if (event === 'json_success') { record.json_parse_result = 'SUCCESS'; if (record.content_type_category !== 'JSON_DECLARED') record.content_type_category = 'JSON_DETECTED'; record.preflight_stage = 'JSON'; }
    else if (event === 'json_failure') { record.json_parse_result = 'FAILURE'; record.preflight_stage = 'JSON'; }
    else if (event === 'json_incomplete') { record.json_parse_result = 'INCOMPLETE'; record.preflight_stage = 'JSON'; }
    else if (event === 'schema_mismatch') schemaMismatch = true;
  };
  try {
    if (!available) {
      record.error_category = native ? (record.tauri_runtime_available === false ? 'NATIVE_RUNTIME_UNAVAILABLE' : 'NATIVE_PLUGIN_UNAVAILABLE') : 'WEBVIEW_NOT_AVAILABLE';
      record.category = native ? 'NATIVE_UNAVAILABLE' : 'WEBVIEW_FETCH_FAILURE';
      record.safe_message = 'transport unavailable';
      return record;
    }
    const deps = native ? {isTauri:true, nativeFetch:sender, observePublic} : {isTauri:false, webFetch:sender, observePublic};
    const result = await engine.publicStoreTest(site, deps);
    record.success = true; record.response_received = true; record.http_status = result.response.status;
    record.network_dispatch_confirmed = true; record.namespace_routes_valid = true; record.preflight_stage = 'COMPLETE';
    record.error_category = native ? 'NATIVE_PUBLIC_API_SUCCESS' : 'WEBVIEW_PUBLIC_API_SUCCESS';
    record.safe_message = 'public API available';
  } catch (error) {
    const safe = engine.redactDiagnostic(error);
    const detail = error && error.publicDiagnostic;
    const allowed = {TIMEOUT:'timeout',ABORTED:'aborted',IPC_MISSING_CLIENT_CONFIG:'missing client-config header',IPC_INVALID_ARGS:'invalid args',PERMISSION_OR_SCOPE_DENIED:'not allowed or forbidden',IPC_COMMAND_NOT_FOUND:'command not found',PLUGIN_UNAVAILABLE:'plugin not initialized or not found',TRANSPORT_SEND_FAILURE:'failed to send request',CERTIFICATE_MENTIONED:'certificate',TLS_MENTIONED:'tls',DNS_MENTIONED:'dns',TIMEOUT_MENTIONED:'timeout',FETCH_FAILED:'failed to fetch',FETCH_TYPE_ERROR:'fetch type error',UNKNOWN_FAILURE:'unclassified error'};
    if (detail && Object.hasOwn(allowed, detail.safe_error_code) && allowed[detail.safe_error_code] === detail.sanitized_message) {
      record.safe_error_code = detail.safe_error_code; record.sanitized_message = allowed[detail.safe_error_code];
      record.safe_error_name = ['String','TypeError','Error','SyntaxError','AbortError','Unknown'].includes(detail.error_name) ? detail.error_name : 'Unknown';
      record.error_name = record.safe_error_name; record.safe_message = allowed[detail.safe_error_code];
    }
    if (Number.isInteger(safe.httpStatus)) { record.http_status = safe.httpStatus; record.response_received = true; record.network_dispatch_confirmed = true; }
    if (error && error.responseReceived === true) record.response_received = true;
    record.redirect_detected = safe.category === 'REDIRECT_REJECTED';
    const prefix = native ? 'NATIVE_' : 'WEBVIEW_';
    if (safe.category === 'TIMEOUT') record.error_category = prefix+'TIMEOUT';
    else if (!native && record.safe_error_code === 'ABORTED') record.error_category = 'WEBVIEW_ABORTED';
    else if (syncFailure) record.error_category = prefix+'INVOCATION_FAILURE';
    else if (safe.category === 'HTTP_ERROR') record.error_category = prefix+'HTTP_ERROR';
    else if (safe.category === 'REDIRECT_REJECTED') record.error_category = prefix+'REDIRECT';
    else if (schemaMismatch) record.error_category = prefix+'SCHEMA_MISMATCH';
    else if (record.json_parse_result === 'FAILURE') record.error_category = record.content_type_category === 'JSON_DECLARED' ? prefix+'MALFORMED_JSON' : prefix+'NON_JSON_RESPONSE';
    else if (!native && (record.safe_error_code === 'FETCH_FAILED' || record.safe_error_name === 'TypeError')) record.error_category = 'WEBVIEW_FETCH_REJECTED';
    else if (native && (safe.category === 'TRANSPORT_SEND_FAILURE' || record.safe_error_code === 'TRANSPORT_SEND_FAILURE')) record.error_category = 'NATIVE_TRANSPORT_FAILURE';
    else if (native && ['PERMISSION_DENIED','SCOPE_DENIED','IPC_CONTRACT_ERROR'].includes(safe.category)) record.error_category = 'NATIVE_COMMAND_REJECTED';
    else if (!record.invocation_started) record.error_category = prefix+'INVOCATION_FAILURE';
    else record.error_category = prefix+'UNKNOWN_FAILURE';
    if (!record.safe_message) record.safe_message = 'public API request failed';
    record.category = safe.category === 'NETWORK_FAILURE' || safe.category === 'CLIENT_TYPE_ERROR' || safe.category === 'TRANSPORT_SEND_FAILURE'
      ? (native ? 'NATIVE_TRANSPORT_FAILURE' : 'WEBVIEW_FETCH_FAILURE') : safe.category === 'INVALID_RESPONSE' ? 'API_RESPONSE_INVALID' : safe.category;
  } finally { record.elapsed_ms = Math.max(0, Math.round(clock() - start)); }
  record.request_started = record.invocation_started ? 'unknown' : false;
  return record;
}
function selectionReason(webview,native) {
  if (!webview.available && !native.available) return 'NO_TRANSPORT_AVAILABLE';
  if (webview.success && native.success) return 'BOTH_SUCCEEDED_NATIVE_PREFERRED';
  if (native.success) return webview.available ? 'WEBVIEW_FAILED_NATIVE_SELECTED' : 'NATIVE_SELECTED';
  if (webview.success) return native.available ? 'NATIVE_FAILED_WEBVIEW_SELECTED' : 'WEBVIEW_SELECTED';
  return 'BOTH_FAILED';
}
function reportVersion(data) {
  if (!data || typeof data !== 'object' || Array.isArray(data)) return 'INVALID_REPORT';
  if (String(data.diagnostic_version) === '1') return 'LEGACY_PREFLIGHT_DETAIL_UNAVAILABLE';
  return String(data.diagnostic_version) === '2' ? 'PREFLIGHT_DETAIL_V2' : 'INVALID_REPORT';
}

module.exports = Object.freeze({measurePublic, classify, selectTransport, selectionReason, reportVersion});
