/* Injected into a same-origin wp-admin tab (rointansupplement.ir) for live QA.
 * Credentials live only in memory/sessionStorage of the browser tab; never printed. */
(function () {
  async function sha256hex(text) {
    const d = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
    return Array.from(new Uint8Array(d), b => b.toString(16).padStart(2, '0')).join('');
  }
  async function hmacHex(key, msg) {
    const k = await crypto.subtle.importKey('raw', new TextEncoder().encode(key), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
    const s = await crypto.subtle.sign('HMAC', k, new TextEncoder().encode(msg));
    return Array.from(new Uint8Array(s), b => b.toString(16).padStart(2, '0')).join('');
  }
  function randHex(n) {
    return Array.from(crypto.getRandomValues(new Uint8Array(n)), b => b.toString(16).padStart(2, '0')).join('');
  }
  async function login(username, password, deviceName) {
    const client_id = 'wsqa' + randHex(24);
    const r = await fetch('/wp-json/wsm/v1/auth/login', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ username, password, client_id, device_name: deviceName || 'WSM-QA-Device', platform: 'web' }),
      credentials: 'same-origin'
    });
    const j = await r.json().catch(() => ({}));
    return { status: r.status, body: j };
  }
  function makeApi(session) {
    return async function api(method, path, body, opts) {
      const qIndex = path.indexOf('?');
      const pathNoQuery = qIndex >= 0 ? path.slice(0, qIndex) : path;
      const bodyText = body === undefined ? '' : JSON.stringify(body);
      const ts = String(Math.floor(Date.now() / 1000));
      const nonce = randHex(16);
      const msg = method.toUpperCase() + '\n/wsm/v1' + pathNoQuery + '\n' + ts + '\n' + nonce + '\n' + await sha256hex(bodyText);
      const sig = await hmacHex(session.signing_key, msg);
      const headers = {
        'Authorization': 'Bearer ' + session.token,
        'X-WSM-Token': session.token,
        'X-WSM-Timestamp': ts,
        'X-WSM-Nonce': nonce,
        'X-WSM-Signature': sig
      };
      if (bodyText !== '') headers['Content-Type'] = 'application/json';
      if (opts && opts.headers) Object.assign(headers, opts.headers);
      const r = await fetch('/wp-json/wsm/v1' + path, { method: method.toUpperCase(), headers, body: bodyText === '' ? undefined : bodyText, credentials: 'same-origin' });
      const text = await r.text();
      let json = null; try { json = JSON.parse(text); } catch (e) {}
      const code = json && json.code ? json.code : '';
      const msgOut = json && json.message ? String(json.message).slice(0, 120) : '';
      return { status: r.status, code, message: msgOut, body: json };
    };
  }
  window.__wsmqa = { sha256hex, hmacHex, randHex, login, makeApi,
    async getSuper() {
      const username = sessionStorage.getItem('wsmqa_login');
      const password = sessionStorage.getItem('wsmqa_pw');
      if (!username || !password) throw new Error('no qa session');
      const r = await login(username, password);
      if (r.status !== 200 || !r.body.token) return { status: r.status, code: r.body.code || '' };
      const s = r.body;
      sessionStorage.setItem('wsmqa_super', JSON.stringify({ token: s.token, signing_key: s.signing_key, user_id: s.user_id, device_id: s.device_id, permission_count: s.permission_count, is_super_admin: s.is_super_admin }));
      return { status: 200, user_id: s.user_id, device_id: s.device_id, permission_count: s.permission_count, is_super_admin: s.is_super_admin };
    },
    api() {
      const s = JSON.parse(sessionStorage.getItem('wsmqa_super') || 'null');
      if (!s) throw new Error('not logged in');
      return makeApi(s);
    }
  };
})();
