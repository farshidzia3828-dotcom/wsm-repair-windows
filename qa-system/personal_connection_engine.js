/* Connection-only transport; the build injects the official native fetch. */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.WsmConnection = factory();
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
  'use strict';
  const responseDiagnostic = require('./handshake_response_diagnostic.js');
  const HOST = 'rointansupplement.ir';
  const API = '/wp-json/wsm/v1/';
  function normalizeStoreUrl(input) {
    let url;
    let value = String(input).trim();
    if (!/^[a-z][a-z0-9+.-]*:\/\//i.test(value)) value = 'https://' + value;
    try { url = new URL(value); } catch (_) { throw {category:'INVALID_URL'}; }
    if (url.protocol !== 'https:' || url.hostname !== HOST || url.port || url.username || url.password || url.search || url.hash ||
        !['/', '/wsm-connect', '/wsm-connect/', API, API.slice(0,-1)].includes(url.pathname)) throw {category:'INVALID_URL'};
    return 'https://' + HOST + API;
  }
  function detectRuntime(env) {
    const w = env || globalThis;
    const host = String(w.location && w.location.hostname || '').toLowerCase();
    return !!w.__TAURI_INTERNALS__ || !!w.__TAURI__ || (w.location && w.location.protocol === 'tauri:') ||
      host === 'tauri.localhost' || host === 'localhost.tauri' || host.endsWith('.tauri.localhost');
  }
  function classifySafeError(error) {
    const allowed = ['INVALID_URL','NATIVE_UNAVAILABLE','TIMEOUT','REDIRECT_REJECTED','HTTP_ERROR','INVALID_RESPONSE','NETWORK_FAILURE','SCOPE_DENIED','PERMISSION_DENIED','RESPONSE_READ_FAILURE','IPC_CONTRACT_ERROR','TRANSPORT_SEND_FAILURE','CLIENT_TYPE_ERROR','HANDSHAKE_BAD_REQUEST','ACCESS_KEY_INVALID_OR_EXPIRED','ACCESS_KEY_OWNER_NOT_ALLOWED','SERVER_SECURITY_OR_WAF_BLOCK','HANDSHAKE_CONFLICT','HANDSHAKE_RATE_LIMITED_OR_IP_BLOCKED','SERVER_CRYPTO_UNAVAILABLE','SERVER_HANDSHAKE_FAILURE','NON_JSON_SERVER_RESPONSE','HANDSHAKE_REDIRECT_REJECTED','HANDSHAKE_TRANSPORT_FAILURE'];
    const detailed = ['ACCESS_KEY_INVALID_REVOKED_OR_EXPIRED','IP_TEMPORARILY_BLOCKED','SERVER_WOOCOMMERCE_UNAVAILABLE','SERVER_AUTHORIZATION_REJECTED','SERVER_SECURITY_OR_WAF_RESPONSE','EMPTY_SERVER_RESPONSE','MALFORMED_JSON_SUCCESS_RESPONSE','MALFORMED_SUCCESS_SCHEMA','UNKNOWN_SAFE_SERVER_ERROR','TIMEOUT_WAITING_FOR_RESPONSE_HEADERS','TIMEOUT_READING_RESPONSE_BODY','TRANSPORT_OUTCOME_UNKNOWN_NO_RESPONSE'];
    if (error && typeof error === 'object' && (allowed.includes(error.category) || detailed.includes(error.category))) return error.category;
    const message = typeof error === 'string' ? error : (error && typeof error.message === 'string' ? error.message : '');
    if (/^error sending request for url \(/i.test(message)) return 'TRANSPORT_SEND_FAILURE';
    if (error && typeof error === 'object' && error.name === 'TypeError') return 'CLIENT_TYPE_ERROR';
    if (message === 'error decoding response body') return 'RESPONSE_READ_FAILURE';
    if (message === 'missing client-config header' || /^invalid args `(?:streamChannel|clientConfig)` for command `(?:fetch|fetch_read_body)`:/i.test(message)) return 'IPC_CONTRACT_ERROR';
    if (message.startsWith('url not allowed on the configured scope:')) return 'SCOPE_DENIED';
    if (/^(?:Command )?plugin:http\|[\w-]+ not allowed by ACL$/i.test(message) || /^http\.[\w-]+ (?:not allowed|explicitly denied)/i.test(message)) return 'PERMISSION_DENIED';
    return 'NETWORK_FAILURE';
  }
  function redactDiagnostic(error) {
    const category = classifySafeError(error), result = {category};
    if (error && Number.isInteger(error.httpStatus) && error.httpStatus >= 100 && error.httpStatus <= 599) result.httpStatus = error.httpStatus;
    const codes = ['wsm_invalid_key','wsm_ip_blocked','wsm_user_invalid','wsm_crypto_unavailable','wsm_device_schema_unavailable','wsm_bootstrap_random_failed','wsm_woo_missing'];
    if (error && codes.includes(error.serverCode)) result.serverCode = error.serverCode;
    return result;
  }
  async function publicStoreTest(site, dependencies) {
    // Do not retain raw exceptions: server messages and URLs may contain secrets.
    // Fixed phrases preserve useful evidence without serializing arbitrary text.
    const publicFailureDetail = (error, timedOut) => {
    const message = typeof error === 'string' ? error : (error && typeof error.message === 'string' ? error.message : '');
    const name = typeof error === 'string' ? 'String' : error && error.name === 'AbortError' ? 'AbortError' : error && error.name === 'SyntaxError' ? 'SyntaxError' : error && error.name === 'TypeError' ? 'TypeError' : error && error.name === 'Error' ? 'Error' : 'Unknown';
    let code = 'UNKNOWN_FAILURE', sanitized = 'unclassified error';
    if (timedOut) { code = 'TIMEOUT'; sanitized = 'timeout'; }
    else if (name === 'AbortError') { code = 'ABORTED'; sanitized = 'aborted'; }
    else if (/missing client-config header/i.test(message)) { code = 'IPC_MISSING_CLIENT_CONFIG'; sanitized = 'missing client-config header'; }
    else if (/invalid args/i.test(message)) { code = 'IPC_INVALID_ARGS'; sanitized = 'invalid args'; }
    else if (/not allowed|forbidden|explicitly denied/i.test(message)) { code = 'PERMISSION_OR_SCOPE_DENIED'; sanitized = 'not allowed or forbidden'; }
    else if (/command .*not found|unknown command/i.test(message)) { code = 'IPC_COMMAND_NOT_FOUND'; sanitized = 'command not found'; }
    else if (/plugin .*not initialized|plugin .*not found/i.test(message)) { code = 'PLUGIN_UNAVAILABLE'; sanitized = 'plugin not initialized or not found'; }
    else if (/error sending request|failed to send request/i.test(message)) { code = 'TRANSPORT_SEND_FAILURE'; sanitized = 'failed to send request'; }
    else if (/certificate/i.test(message)) { code = 'CERTIFICATE_MENTIONED'; sanitized = 'certificate'; }
    else if (/\btls\b/i.test(message)) { code = 'TLS_MENTIONED'; sanitized = 'tls'; }
    else if (/\bdns\b/i.test(message)) { code = 'DNS_MENTIONED'; sanitized = 'dns'; }
    else if (/timeout|timed out/i.test(message)) { code = 'TIMEOUT_MENTIONED'; sanitized = 'timeout'; }
    else if (/failed to fetch/i.test(message)) { code = 'FETCH_FAILED'; sanitized = 'failed to fetch'; }
    else if (name === 'TypeError') { code = 'FETCH_TYPE_ERROR'; sanitized = 'fetch type error'; }
    return {error_name:name, safe_error_code:code, sanitized_message:sanitized, request_started:'unknown', response_received:false};
    };
    const url = normalizeStoreUrl(site), deps = dependencies || {};
    const native = !!deps.isTauri, sender = native ? deps.nativeFetch : deps.webFetch;
    let observingPublic = true;
    const observePublic = (event, data) => { if (observingPublic && typeof deps.observePublic === 'function') deps.observePublic(event, data); };
    if (typeof sender !== 'function') throw {category:native ? 'NATIVE_UNAVAILABLE' : 'NETWORK_FAILURE'};
    const timeout = Number.isFinite(deps.timeout) ? Math.max(100, Math.min(30000, deps.timeout)) : 12000;
    const controller = new AbortController(); let timedOut = false, timer;
    const deadline = new Promise((_, reject) => { timer = setTimeout(() => { timedOut = true; controller.abort(); reject({category:'TIMEOUT'}); }, timeout); });
    try {
      const init = {method:'GET', headers:{Accept:'application/json'}, credentials:'omit', redirect:native?'manual':'error', signal:controller.signal};
      if (native) { init.maxRedirections=0; init.connectTimeout=Math.min(timeout,10000); }
      let response;
      observePublic('invocation_started');
      try { let pending; try { pending = sender(url, init); } catch (error) { observePublic('invocation_sync_failure'); throw error; } const observed = Promise.resolve(pending).then(value => { observePublic('invocation_returned'); return value; }, error => { observePublic('invocation_returned'); throw error; }); response = await Promise.race([observed, deadline]); } catch (error) {
        if (!timedOut) observePublic('invocation_returned');
        throw {category:timedOut?'TIMEOUT':classifySafeError(error), publicDiagnostic:publicFailureDetail(error,timedOut)};
      }
      const media = response.headers && typeof response.headers.get === 'function' ? String(response.headers.get('content-type') || '').toLowerCase().split(';',1)[0].trim() : '';
      const contentCategory = media === 'application/json' || media.endsWith('+json') ? 'JSON_DECLARED' : media === 'text/html' ? 'HTML_DECLARED' : media.startsWith('text/') ? 'TEXT' : 'UNKNOWN';
      observePublic('response_received',{status:response.status,content_type_category:contentCategory});
      if (timedOut) { try { if (response.body) Promise.resolve(response.body.cancel()).catch(()=>{}); } catch (_) {} throw {category:'TIMEOUT'}; }
      if (response.type === 'opaqueredirect' || (response.status >= 300 && response.status < 400)) {
        try { if (response.body) Promise.resolve(response.body.cancel()).catch(()=>{}); } catch (_) {}
        throw {category:'REDIRECT_REJECTED',httpStatus:response.status,responseReceived:true};
      }
      if (!response.ok) { try { if (response.body) Promise.resolve(response.body.cancel()).catch(()=>{}); } catch (_) {} throw {category:'HTTP_ERROR',httpStatus:response.status,responseReceived:true}; }
      let payload; try { payload = await Promise.race([response.json(), deadline]); observePublic('json_success'); } catch (error) { const category = classifySafeError(error); observePublic(!timedOut && error && error.name === 'SyntaxError' ? 'json_failure' : 'json_incomplete'); throw {category:timedOut?'TIMEOUT':['PERMISSION_DENIED','RESPONSE_READ_FAILURE','IPC_CONTRACT_ERROR'].includes(category) ? category : 'INVALID_RESPONSE',httpStatus:response.status,responseReceived:true,publicDiagnostic:publicFailureDetail(error,timedOut)}; }
      if (timedOut) throw {category:'TIMEOUT',httpStatus:response.status,responseReceived:true};
      if (!payload || payload.namespace !== 'wsm/v1' || !payload.routes || typeof payload.routes !== 'object' || Array.isArray(payload.routes)) { observePublic('schema_mismatch'); throw {category:'INVALID_RESPONSE',httpStatus:response.status,responseReceived:true}; }
      return {response:{ok:true,status:response.status},payload};
    } finally { observingPublic = false; clearTimeout(timer); }
  }
  async function connectStore(site, body, dependencies) {
    const url = normalizeStoreUrl(site) + 'handshake', deps = dependencies || {};
    const sender = deps.transport === 'webview' ? deps.webFetch : (deps.isTauri ? deps.nativeFetch : undefined);
    const observe = typeof deps.observe === 'function' ? deps.observe : () => {};
    if (typeof sender !== 'function') throw {category:deps.transport === 'webview' ? 'NETWORK_FAILURE' : 'NATIVE_UNAVAILABLE'};
    const timeout = Number.isFinite(deps.timeout) ? Math.max(100, Math.min(30000, deps.timeout)) : 15000;
    const controller = new AbortController(); let timedOut = false, timer;
    const deadline = new Promise((_, reject) => { timer = setTimeout(() => { timedOut = true; controller.abort(); reject({category:'TIMEOUT'}); }, timeout); });
    try {
      let response;
      const init = {method:'POST',headers:{Accept:'application/json','Content-Type':'application/json'},
        body,credentials:'omit',redirect:deps.transport === 'webview' ? 'error' : 'manual',signal:controller.signal};
      if (deps.transport !== 'webview') { init.maxRedirections=0; init.connectTimeout=Math.min(timeout,10000); }
      observe('H04_REQUEST_CREATED',{});
      observe('H05_REQUEST_DISPATCHED',{});
      try { response = await Promise.race([sender(url, init), deadline]); }
      catch (error) { if (!timedOut) observe('TRANSPORT_INVOCATION_RETURNED',{}); throw {category:timedOut?(deps.handshakeDiagnostics?'TIMEOUT_WAITING_FOR_RESPONSE_HEADERS':'TIMEOUT'):(deps.handshakeDiagnostics?'TRANSPORT_OUTCOME_UNKNOWN_NO_RESPONSE':'HANDSHAKE_TRANSPORT_FAILURE')}; }
      observe('H06_RESPONSE_HEADERS_RECEIVED',{http_status:response.status});
      if (timedOut) { try { if (response.body) Promise.resolve(response.body.cancel()).catch(()=>{}); } catch (_) {} throw deps.handshakeDiagnostics ? {category:'TIMEOUT_READING_RESPONSE_BODY',httpStatus:response.status} : {category:'TIMEOUT'}; }
      if (response.type === 'opaqueredirect' || (response.status >= 300 && response.status < 400)) {
        let sameHost = null;
        try { const value = response.headers && response.headers.get('location'); if (value) sameHost = new URL(value,url).hostname === new URL(url).hostname; } catch (_) {}
        observe('REDIRECT_DETECTED',{redirect_host_same:sameHost});
        try { if (response.body) Promise.resolve(response.body.cancel()).catch(()=>{}); } catch (_) {}
        throw {category:'HANDSHAKE_REDIRECT_REJECTED',httpStatus:response.status};
      }
      if (deps.handshakeDiagnostics) {
        const status = response.status;
        let bodyText;
        try { bodyText = await Promise.race([response.text(), deadline]); }
        catch (_) { throw {category:timedOut?'TIMEOUT_READING_RESPONSE_BODY':'RESPONSE_READ_FAILURE',httpStatus:status}; }
        if (timedOut) throw {category:'TIMEOUT_READING_RESPONSE_BODY',httpStatus:status};
        observe('H07_RESPONSE_BODY_RECEIVED',{});
        const contentType = response.headers && typeof response.headers.get === 'function' ? response.headers.get('content-type') : '';
        const diagnostic = responseDiagnostic.classifyResponse(status,contentType,bodyText);
        if (diagnostic.json_parse_result !== 'NOT_ATTEMPTED') observe('H08_JSON_PARSE_COMPLETED',{json_parse_result:diagnostic.json_parse_result});
        observe('H09_RESPONSE_CLASSIFIED',diagnostic);
        if (!response.ok || !diagnostic.schema_valid) throw {category:diagnostic.diagnostic_category,httpStatus:status,serverCode:diagnostic.wp_error_code};
        observe('H10_SUCCESS_SCHEMA_VALIDATED',{});
        let payload; try { payload = JSON.parse(bodyText); } catch (_) { throw {category:'MALFORMED_JSON_SUCCESS_RESPONSE',httpStatus:status}; }
        return {response:{ok:true,status},payload,handshakeDiagnostic:diagnostic};
      }
      if (!response.ok) {
        const status = response.status;
        let data, isJson = false;
        try { data = await Promise.race([response.json(), deadline]); isJson = !!data && typeof data === 'object' && !Array.isArray(data); } catch (_) { /* Never retain response or exception text. */ }
        const codes = ['wsm_invalid_key','wsm_ip_blocked','wsm_user_invalid','wsm_crypto_unavailable','wsm_device_schema_unavailable','wsm_bootstrap_random_failed','wsm_woo_missing'];
        const serverCode = isJson && codes.includes(data.code) ? data.code : undefined;
        let category = 'HTTP_ERROR';
        if (status === 400) category = 'HANDSHAKE_BAD_REQUEST';
        else if (status === 401 && serverCode === 'wsm_invalid_key') category = 'ACCESS_KEY_INVALID_OR_EXPIRED';
        else if (status === 403 && serverCode === 'wsm_user_invalid') category = 'ACCESS_KEY_OWNER_NOT_ALLOWED';
        else if (status === 403) category = 'SERVER_SECURITY_OR_WAF_BLOCK';
        else if (status === 409) category = 'HANDSHAKE_CONFLICT';
        else if (status === 429) category = 'HANDSHAKE_RATE_LIMITED_OR_IP_BLOCKED';
        else if (status === 500 && serverCode === 'wsm_crypto_unavailable') category = 'SERVER_CRYPTO_UNAVAILABLE';
        else if (!isJson) category = 'NON_JSON_SERVER_RESPONSE';
        else if (status >= 500) category = 'SERVER_HANDSHAKE_FAILURE';
        throw {category,httpStatus:status,serverCode};
      }
      let payload; try { payload = await Promise.race([response.json(), deadline]); } catch (error) { const category = classifySafeError(error); throw {category:timedOut?'TIMEOUT':['PERMISSION_DENIED','RESPONSE_READ_FAILURE','IPC_CONTRACT_ERROR'].includes(category) ? category : 'INVALID_RESPONSE',httpStatus:response.status}; }
      if (timedOut) throw {category:'TIMEOUT'};
      return {response:{ok:true,status:response.status},payload};
    } finally { clearTimeout(timer); }
  }
  return Object.freeze({normalizeStoreUrl,detectRuntime,publicStoreTest,connectStore,classifySafeError,redactDiagnostic,classifyHandshakeSchema:responseDiagnostic.classifySchema});
});
