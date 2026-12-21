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
    record.http_status = result.response.status;
    record.namespace_routes_valid = true;
  } catch (error) {
    const safe = engine.redactDiagnostic(error);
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
