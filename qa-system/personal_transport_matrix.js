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

async function measurePublic(site, transport, sender, clock = Date.now) {
  if (!['webview', 'native'].includes(transport)) throw new Error('unknown transport');
  const start = clock();
  const record = {transport, stage:'public_get', success:false, elapsed_ms:0};
  try {
    const deps = transport === 'native' ? {isTauri:true, nativeFetch:sender} : {isTauri:false, webFetch:sender};
    const result = await engine.publicStoreTest(site, deps);
    record.success = true;
    record.request_started = 'unknown';
    record.response_received = true;
    record.http_status = result.response.status;
    record.namespace_routes_valid = true;
  } catch (error) {
    const safe = engine.redactDiagnostic(error);
    record.request_started = 'unknown';
    if (error && error.responseReceived === true) record.response_received = true;
    // Only copy the fixed vocabulary produced by publicStoreTest, never the raw error.
    const detail = error && error.publicDiagnostic;
    if (detail) {
      const allowed = {
        TIMEOUT:'timeout', IPC_MISSING_CLIENT_CONFIG:'missing client-config header', IPC_INVALID_ARGS:'invalid args',
        PERMISSION_OR_SCOPE_DENIED:'not allowed or forbidden', IPC_COMMAND_NOT_FOUND:'command not found',
        PLUGIN_UNAVAILABLE:'plugin not initialized or not found', TRANSPORT_SEND_FAILURE:'failed to send request',
        CERTIFICATE_MENTIONED:'certificate', TLS_MENTIONED:'tls', DNS_MENTIONED:'dns',
        TIMEOUT_MENTIONED:'timeout', FETCH_FAILED:'failed to fetch', FETCH_TYPE_ERROR:'fetch type error', UNKNOWN_FAILURE:'unclassified error'
      };
      if (Object.hasOwn(allowed, detail.safe_error_code) && allowed[detail.safe_error_code] === detail.sanitized_message) {
        record.safe_error_code = detail.safe_error_code;
        record.sanitized_message = allowed[detail.safe_error_code];
        record.error_name = ['String','TypeError','Error','Unknown'].includes(detail.error_name) ? detail.error_name : 'Unknown';
        record.request_started = 'unknown'; // JS cannot establish that network dispatch occurred.
        record.response_received = !!(error && error.responseReceived === true); // A JS response object reached the caller.
      }
    }
    record.category = safe.category === 'NETWORK_FAILURE' || safe.category === 'CLIENT_TYPE_ERROR' || safe.category === 'TRANSPORT_SEND_FAILURE'
      ? (transport === 'webview' ? 'WEBVIEW_FETCH_FAILURE' : 'NATIVE_TRANSPORT_FAILURE')
      : safe.category === 'INVALID_RESPONSE' ? 'API_RESPONSE_INVALID' : safe.category;
    if (Number.isInteger(safe.httpStatus)) record.http_status = safe.httpStatus;
  } finally {
    record.elapsed_ms = Math.max(0, Math.round(clock() - start));
  }
  return record;
}

module.exports = Object.freeze({measurePublic, classify, selectTransport});
