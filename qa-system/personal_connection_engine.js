/* Connection-only transport; the build injects the official native fetch. */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.WsmConnection = factory();
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
  'use strict';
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
    const allowed = ['INVALID_URL','NATIVE_UNAVAILABLE','TIMEOUT','REDIRECT_REJECTED','HTTP_ERROR','INVALID_RESPONSE','NETWORK_FAILURE','SCOPE_DENIED','PERMISSION_DENIED','RESPONSE_READ_FAILURE','IPC_CONTRACT_ERROR'];
    if (error && typeof error === 'object' && allowed.includes(error.category)) return error.category;
    const message = typeof error === 'string' ? error : (error && typeof error.message === 'string' ? error.message : '');
    if (message === 'error decoding response body') return 'RESPONSE_READ_FAILURE';
    if (/^invalid args `streamChannel` for command `fetch_read_body`:/i.test(message)) return 'IPC_CONTRACT_ERROR';
    if (message.startsWith('url not allowed on the configured scope:')) return 'SCOPE_DENIED';
    if (/^(?:Command )?plugin:http\|[\w-]+ not allowed by ACL$/i.test(message) || /^http\.[\w-]+ (?:not allowed|explicitly denied)/i.test(message)) return 'PERMISSION_DENIED';
    return 'NETWORK_FAILURE';
  }
  function redactDiagnostic(error) {
    const category = classifySafeError(error), result = {category};
    if (category === 'HTTP_ERROR' && error && Number.isInteger(error.httpStatus) && error.httpStatus >= 100 && error.httpStatus <= 599) result.httpStatus = error.httpStatus;
    return result;
  }
  async function publicStoreTest(site, dependencies) {
    const url = normalizeStoreUrl(site), deps = dependencies || {};
    const native = !!deps.isTauri, sender = native ? deps.nativeFetch : deps.webFetch;
    if (typeof sender !== 'function') throw {category:native ? 'NATIVE_UNAVAILABLE' : 'NETWORK_FAILURE'};
    const timeout = Number.isFinite(deps.timeout) ? Math.max(100, Math.min(30000, deps.timeout)) : 12000;
    const controller = new AbortController(); let timedOut = false, timer;
    const deadline = new Promise((_, reject) => { timer = setTimeout(() => { timedOut = true; controller.abort(); reject({category:'TIMEOUT'}); }, timeout); });
    try {
      const init = {method:'GET', headers:{Accept:'application/json'}, credentials:'omit', redirect:native?'manual':'error', signal:controller.signal};
      if (native) { init.maxRedirections=0; init.connectTimeout=Math.min(timeout,10000); }
      let response;
      try { response = await Promise.race([sender(url, init), deadline]); } catch (error) { throw {category:timedOut?'TIMEOUT':classifySafeError(error)}; }
      if (timedOut) { try { if (response.body) Promise.resolve(response.body.cancel()).catch(()=>{}); } catch (_) {} throw {category:'TIMEOUT'}; }
      if (response.type === 'opaqueredirect' || (response.status >= 300 && response.status < 400)) {
        try { if (response.body) Promise.resolve(response.body.cancel()).catch(()=>{}); } catch (_) {}
        throw {category:'REDIRECT_REJECTED'};
      }
      if (!response.ok) { try { if (response.body) Promise.resolve(response.body.cancel()).catch(()=>{}); } catch (_) {} throw {category:'HTTP_ERROR',httpStatus:response.status}; }
      let payload; try { payload = await Promise.race([response.json(), deadline]); } catch (error) { const category = classifySafeError(error); throw {category:timedOut?'TIMEOUT':['PERMISSION_DENIED','RESPONSE_READ_FAILURE','IPC_CONTRACT_ERROR'].includes(category) ? category : 'INVALID_RESPONSE'}; }
      if (timedOut) throw {category:'TIMEOUT'};
      if (!payload || payload.namespace !== 'wsm/v1' || !payload.routes || typeof payload.routes !== 'object' || Array.isArray(payload.routes)) throw {category:'INVALID_RESPONSE'};
      return {response:{ok:true,status:response.status},payload};
    } finally { clearTimeout(timer); }
  }
  async function connectStore(site, body, dependencies) {
    const url = normalizeStoreUrl(site) + 'handshake', deps = dependencies || {};
    if (!deps.isTauri || typeof deps.nativeFetch !== 'function') throw {category:'NATIVE_UNAVAILABLE'};
    const timeout = Number.isFinite(deps.timeout) ? Math.max(100, Math.min(30000, deps.timeout)) : 15000;
    const controller = new AbortController(); let timedOut = false, timer;
    const deadline = new Promise((_, reject) => { timer = setTimeout(() => { timedOut = true; controller.abort(); reject({category:'TIMEOUT'}); }, timeout); });
    try {
      let response;
      try { response = await Promise.race([deps.nativeFetch(url, {method:'POST',headers:{Accept:'application/json','Content-Type':'application/json'},
        body,credentials:'omit',redirect:'manual',signal:controller.signal,maxRedirections:0,connectTimeout:Math.min(timeout,10000)}), deadline]); }
      catch (error) { throw {category:timedOut?'TIMEOUT':classifySafeError(error)}; }
      if (timedOut) { try { if (response.body) Promise.resolve(response.body.cancel()).catch(()=>{}); } catch (_) {} throw {category:'TIMEOUT'}; }
      if (response.type === 'opaqueredirect' || (response.status >= 300 && response.status < 400)) {
        try { if (response.body) Promise.resolve(response.body.cancel()).catch(()=>{}); } catch (_) {}
        throw {category:'REDIRECT_REJECTED'};
      }
      if (!response.ok) { try { if (response.body) Promise.resolve(response.body.cancel()).catch(()=>{}); } catch (_) {} throw {category:'HTTP_ERROR',httpStatus:response.status}; }
      let payload; try { payload = await Promise.race([response.json(), deadline]); } catch (error) { const category = classifySafeError(error); throw {category:timedOut?'TIMEOUT':['PERMISSION_DENIED','RESPONSE_READ_FAILURE','IPC_CONTRACT_ERROR'].includes(category) ? category : 'INVALID_RESPONSE'}; }
      if (timedOut) throw {category:'TIMEOUT'};
      return {response:{ok:true,status:response.status},payload};
    } finally { clearTimeout(timer); }
  }
  return Object.freeze({normalizeStoreUrl,detectRuntime,publicStoreTest,connectStore,classifySafeError,redactDiagnostic});
});
