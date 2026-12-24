"""Connection transport tests; no live network or real credentials."""
import subprocess
import unittest
from pathlib import Path

ENGINE = str(Path(__file__).with_name('personal_connection_engine.js').resolve())

class ConnectionEngineTests(unittest.TestCase):
    def run_js(self, body):
        source = "const assert=require('node:assert/strict');const e=require(process.argv[1]);(async()=>{"+body+"})().catch(x=>{console.error(x);process.exit(1)})"
        p = subprocess.run(['node','-e',source,ENGINE],capture_output=True,text=True,timeout=10)
        self.assertEqual(p.returncode,0,p.stderr)

    def test_url_and_https(self):
        self.run_js("for(const p of ['', '/', '/wsm-connect','/wp-json/wsm/v1/'])for(const scheme of ['', 'https://'])assert.equal(e.normalizeStoreUrl(scheme+'rointansupplement.ir'+p),'https://rointansupplement.ir/wp-json/wsm/v1/');for(const p of ['http://rointansupplement.ir','https://evil.example','https://u:p@rointansupplement.ir','https://rointansupplement.ir/?key=x','rointansupplement.ir.evil.test'])assert.throws(()=>e.normalizeStoreUrl(p));")

    def test_public_native_get_without_key(self):
        self.run_js("let calls=0;const r=await e.publicStoreTest('https://rointansupplement.ir',{isTauri:true,nativeFetch:async(u,i)=>{calls++;assert.equal(i.method,'GET');assert.equal(i.body,undefined);assert.equal(i.headers.Authorization,undefined);assert.equal(i.maxRedirections,0);return new Response(JSON.stringify({namespace:'wsm/v1',routes:{}}))}});assert.equal(calls,1);assert.equal(r.response.ok,true)")

    def test_public_browser_fetch(self):
        self.run_js("let calls=0;await e.publicStoreTest('https://rointansupplement.ir',{isTauri:false,webFetch:async(u,i)=>{calls++;assert.equal(i.method,'GET');assert.equal(i.credentials,'omit');return new Response(JSON.stringify({namespace:'wsm/v1',routes:{}}))}});assert.equal(calls,1)")

    def test_sensitive_once_and_cross_host_redirect_rejected(self):
        self.run_js("let calls=0;const body='test-private';await assert.rejects(e.connectStore('https://rointansupplement.ir',body,{isTauri:true,nativeFetch:async(u,i)=>{calls++;assert.equal(i.body,body);assert.equal(i.maxRedirections,0);return new Response(null,{status:307,headers:{location:'https://other.example/'}})}}),x=>x.category==='HANDSHAKE_REDIRECT_REJECTED'&&!JSON.stringify(x).includes(body));assert.equal(calls,1)")

    def test_explicit_webview_handshake_uses_one_request_and_blocks_redirect(self):
        self.run_js("""
let web=0,native=0;const secret='test-private';
const deps={isTauri:true,transport:'webview',webFetch:async(u,i)=>{web++;assert.equal(i.method,'POST');assert.equal(i.body,secret);assert.equal(i.credentials,'omit');assert.equal(i.redirect,'error');return new Response(null,{status:307,headers:{location:'https://elsewhere.invalid/'}})},nativeFetch:async()=>{native++;throw Error('must not retry')}};
await assert.rejects(e.connectStore('https://rointansupplement.ir',secret,deps),x=>x.category==='HANDSHAKE_REDIRECT_REJECTED'&&!JSON.stringify(x).includes(secret));assert.equal(web,1);assert.equal(native,0);
""")

    def test_sensitive_requires_native(self):
        self.run_js("let calls=0;await assert.rejects(e.connectStore('https://rointansupplement.ir','test',{isTauri:false,webFetch:()=>calls++}),x=>x.category==='NATIVE_UNAVAILABLE');assert.equal(calls,0)")

    def test_timeout_and_redaction(self):
        self.run_js("let aborts=0;await assert.rejects(e.publicStoreTest('https://rointansupplement.ir',{isTauri:true,timeout:100,nativeFetch:(u,i)=>new Promise((_,reject)=>i.signal.addEventListener('abort',()=>{aborts++;reject(Error('private'))}))}),x=>x.category==='TIMEOUT'&&!JSON.stringify(x).includes('private'));assert.equal(aborts,1);assert.deepEqual(e.redactDiagnostic({message:'test-secret',category:'NOPE'}),{category:'NETWORK_FAILURE'});assert(!JSON.stringify(e.redactDiagnostic({message:'test-secret'})).includes('test-secret'))")

    def test_deadline_when_transport_or_response_ignores_abort(self):
        self.run_js("const never=()=>new Promise(()=>{});await assert.rejects(e.publicStoreTest('https://rointansupplement.ir',{isTauri:true,timeout:100,nativeFetch:never}),x=>x.category==='TIMEOUT');await assert.rejects(e.connectStore('https://rointansupplement.ir','test',{isTauri:true,timeout:100,nativeFetch:never}),x=>x.category==='TIMEOUT');await assert.rejects(e.connectStore('https://rointansupplement.ir','test',{isTauri:true,timeout:100,nativeFetch:async()=>({ok:true,status:200,url:'',json:never})}),x=>x.category==='TIMEOUT')")

    def test_safe_diagnostics_hide_original_errors_and_http_payload(self):
        self.run_js("""
const privateValue='private-test-value';
assert.equal(e.classifySafeError('url not allowed on the configured scope: https://example.invalid/?key='+privateValue),'SCOPE_DENIED');
assert.equal(e.classifySafeError('Command plugin:http|fetch not allowed by ACL'),'PERMISSION_DENIED');
assert.equal(e.classifySafeError('http.fetch not allowed on window local'),'PERMISSION_DENIED');
assert.deepEqual(e.redactDiagnostic({category:'HTTP_ERROR',httpStatus:403,body:privateValue}),{category:'HTTP_ERROR',httpStatus:403});
for(const status of [-1,600,3.14,'403'])assert.deepEqual(e.redactDiagnostic({category:'HTTP_ERROR',httpStatus:status}),{category:'HTTP_ERROR'});
let calls=0;await assert.rejects(e.publicStoreTest('https://rointansupplement.ir',{isTauri:true,nativeFetch:async()=>{calls++;throw 'url not allowed on the configured scope: '+privateValue}}),x=>x.category==='SCOPE_DENIED'&&!JSON.stringify(x).includes(privateValue));assert.equal(calls,1);
await assert.rejects(e.connectStore('https://rointansupplement.ir',privateValue,{isTauri:true,nativeFetch:async()=>({ok:false,status:403})}),x=>x.category==='SERVER_SECURITY_OR_WAF_BLOCK'&&x.httpStatus===403&&!JSON.stringify(x).includes(privateValue));
""")

    def test_handshake_response_mapping_and_redaction(self):
        self.run_js("""
const site='https://rointansupplement.ir', secret='only-unit-secret', mk=(code)=>JSON.stringify({code,message:secret,data:{status:401}});
for(const [status,body,category,code] of [
 [400,mk('unknown'),'HANDSHAKE_BAD_REQUEST',undefined],
 [401,mk('wsm_invalid_key'),'ACCESS_KEY_INVALID_OR_EXPIRED','wsm_invalid_key'],
 [401,mk('unknown'),'HTTP_ERROR',undefined],
 [403,mk('wsm_user_invalid'),'ACCESS_KEY_OWNER_NOT_ALLOWED','wsm_user_invalid'],
 [403,'<html>'+secret+'</html>','SERVER_SECURITY_OR_WAF_BLOCK',undefined],
 [409,mk('untrusted'),'HANDSHAKE_CONFLICT',undefined],
 [429,mk('wsm_ip_blocked'),'HANDSHAKE_RATE_LIMITED_OR_IP_BLOCKED','wsm_ip_blocked'],
 [500,mk('wsm_crypto_unavailable'),'SERVER_CRYPTO_UNAVAILABLE','wsm_crypto_unavailable'],
 [500,mk('wsm_device_schema_unavailable'),'SERVER_HANDSHAKE_FAILURE','wsm_device_schema_unavailable'],
 [500,'<html>'+secret+'</html>','NON_JSON_SERVER_RESPONSE',undefined]]) {
 let sends=0;await assert.rejects(e.connectStore(site,secret,{isTauri:true,nativeFetch:async(u,i)=>{sends++;assert.equal(i.method,'POST');assert.equal(i.headers['Content-Type'],'application/json');assert.equal(i.credentials,'omit');assert.equal(i.maxRedirections,0);return new Response(body,{status})}}),x=>{const safe=e.redactDiagnostic(x);assert.equal(safe.category,category);assert.equal(safe.httpStatus,status);assert.equal(safe.serverCode,code);assert(!JSON.stringify(safe).includes(secret));return true});assert.equal(sends,1);
}
await assert.rejects(e.connectStore(site,secret,{isTauri:true,nativeFetch:async()=>{throw Error(secret)}}),x=>x.category==='HANDSHAKE_TRANSPORT_FAILURE'&&!JSON.stringify(x).includes(secret));
""")

    def test_transport_error_classes_are_safe_and_do_not_retry(self):
        self.run_js("""
const site='https://rointansupplement.ir', secret='unit-secret-only';
for(const [thrown, category] of [
 ['error sending request for url (https://example.invalid/?key='+secret+')','TRANSPORT_SEND_FAILURE'],
 ['missing client-config header','IPC_CONTRACT_ERROR'],
 ['invalid args `clientConfig` for command `fetch`: '+secret,'IPC_CONTRACT_ERROR'],
 [new TypeError(secret),'CLIENT_TYPE_ERROR'],
 [new Error(secret),'NETWORK_FAILURE']]) {
 let calls=0;
 await assert.rejects(e.publicStoreTest(site,{isTauri:true,nativeFetch:async()=>{calls++;throw thrown}}),x=>x.category===category&&!JSON.stringify(x).includes(secret));
 assert.equal(calls,1);
}
""")

    def test_response_body_ipc_permission_is_not_hidden(self):
        self.run_js("""
const site='https://rointansupplement.ir', secret='only-test-private';
for(const method of ['public','connect']) {
 let calls=0;const deps={isTauri:true,nativeFetch:async()=>{calls++;return {ok:true,status:200,json:async()=>{throw 'Command plugin:http|fetch_read_body not allowed by ACL'}}}};
 const run=()=>method==='public'?e.publicStoreTest(site,deps):e.connectStore(site,secret,deps);
 await assert.rejects(run(),x=>x.category==='PERMISSION_DENIED'&&!JSON.stringify(x).includes(secret));assert.equal(calls,1);
 deps.nativeFetch=async()=>({ok:true,status:200,json:async()=>{throw 'error decoding response body'}});
 await assert.rejects(run(),x=>x.category==='RESPONSE_READ_FAILURE'&&!JSON.stringify(x).includes(secret));
 deps.nativeFetch=async()=>({ok:true,status:200,json:async()=>{throw 'invalid args `streamChannel` for command `fetch_read_body`: '+secret}});
 await assert.rejects(run(),x=>x.category==='IPC_CONTRACT_ERROR'&&!JSON.stringify(x).includes(secret));
 deps.nativeFetch=async()=>({ok:true,status:200,json:async()=>{throw Error(secret)}});
 await assert.rejects(run(),x=>x.category==='INVALID_RESPONSE'&&!JSON.stringify(x).includes(secret));
}
""")

    def test_runtime_detection(self):
        self.run_js("assert.equal(!!e.detectRuntime({location:{hostname:'tauri.localhost'}}),true);assert.equal(!!e.detectRuntime({location:{hostname:'example.test'}}),false);assert.equal(!!e.detectRuntime({__TAURI_INTERNALS__:{},location:{}}),true)")

if __name__ == '__main__': unittest.main()
