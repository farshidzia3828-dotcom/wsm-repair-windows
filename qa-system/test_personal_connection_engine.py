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
        self.run_js("for(const p of ['', '/', '/wsm-connect','/wp-json/wsm/v1/'])assert.equal(e.normalizeStoreUrl('https://rointansupplement.ir'+p),'https://rointansupplement.ir/wp-json/wsm/v1/');for(const p of ['http://rointansupplement.ir','https://evil.example','https://u:p@rointansupplement.ir','https://rointansupplement.ir/?key=x'])assert.throws(()=>e.normalizeStoreUrl(p));")

    def test_public_native_get_without_key(self):
        self.run_js("let calls=0;const r=await e.publicStoreTest('https://rointansupplement.ir',{isTauri:true,nativeFetch:async(u,i)=>{calls++;assert.equal(i.method,'GET');assert.equal(i.body,undefined);assert.equal(i.headers.Authorization,undefined);assert.equal(i.maxRedirections,0);return new Response(JSON.stringify({namespace:'wsm/v1',routes:{}}))}});assert.equal(calls,1);assert.equal(r.response.ok,true)")

    def test_public_browser_fetch(self):
        self.run_js("let calls=0;await e.publicStoreTest('https://rointansupplement.ir',{isTauri:false,webFetch:async(u,i)=>{calls++;assert.equal(i.method,'GET');assert.equal(i.credentials,'omit');return new Response(JSON.stringify({namespace:'wsm/v1',routes:{}}))}});assert.equal(calls,1)")

    def test_sensitive_once_and_cross_host_redirect_rejected(self):
        self.run_js("let calls=0;const body='test-private';await assert.rejects(e.connectStore('https://rointansupplement.ir',body,{isTauri:true,nativeFetch:async(u,i)=>{calls++;assert.equal(i.body,body);assert.equal(i.maxRedirections,0);return new Response(null,{status:307,headers:{location:'https://other.example/'}})}}),x=>x.category==='REDIRECT_REJECTED'&&!JSON.stringify(x).includes(body));assert.equal(calls,1)")

    def test_sensitive_requires_native(self):
        self.run_js("let calls=0;await assert.rejects(e.connectStore('https://rointansupplement.ir','test',{isTauri:false,webFetch:()=>calls++}),x=>x.category==='NATIVE_UNAVAILABLE');assert.equal(calls,0)")

    def test_timeout_and_redaction(self):
        self.run_js("let aborts=0;await assert.rejects(e.publicStoreTest('https://rointansupplement.ir',{isTauri:true,timeout:100,nativeFetch:(u,i)=>new Promise((_,reject)=>i.signal.addEventListener('abort',()=>{aborts++;reject(Error('private'))}))}),x=>x.category==='TIMEOUT'&&!JSON.stringify(x).includes('private'));assert.equal(aborts,1);assert.deepEqual(e.redactDiagnostic({message:'test-secret',category:'NOPE'}),{category:'NETWORK_FAILURE'});assert(!JSON.stringify(e.redactDiagnostic({message:'test-secret'})).includes('test-secret'))")

    def test_deadline_when_transport_or_response_ignores_abort(self):
        self.run_js("const never=()=>new Promise(()=>{});await assert.rejects(e.publicStoreTest('https://rointansupplement.ir',{isTauri:true,timeout:100,nativeFetch:never}),x=>x.category==='TIMEOUT');await assert.rejects(e.connectStore('https://rointansupplement.ir','test',{isTauri:true,timeout:100,nativeFetch:never}),x=>x.category==='TIMEOUT');await assert.rejects(e.connectStore('https://rointansupplement.ir','test',{isTauri:true,timeout:100,nativeFetch:async()=>({ok:true,status:200,url:'',json:never})}),x=>x.category==='TIMEOUT')")

    def test_runtime_detection(self):
        self.run_js("assert.equal(!!e.detectRuntime({location:{hostname:'tauri.localhost'}}),true);assert.equal(!!e.detectRuntime({location:{hostname:'example.test'}}),false);assert.equal(!!e.detectRuntime({__TAURI_INTERNALS__:{},location:{}}),true)")

if __name__ == '__main__': unittest.main()
