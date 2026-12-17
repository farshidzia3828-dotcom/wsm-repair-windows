"""Tests for the isolated connection-only overlay; no real credentials or network."""
import base64
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0,str(Path(__file__).resolve().parent))
import personal_connection_overlay as target
import personal_build_engine as build_engine
import prepare_personal_build as prep

DEPS = os.environ.get('WSM_OVERLAY_NODE_MODULES')
TEST_DEPS = os.environ.get('WSM_TEST_JSDOM_NODE_MODULES')

class OverlayTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        if not DEPS or not TEST_DEPS: raise RuntimeError('test dependencies required')
        cls.temp = tempfile.TemporaryDirectory(prefix='wsm-overlay-test-')
        cls.copy = Path(cls.temp.name)/'copy'
        shutil.copytree(target.PROTECTED,cls.copy)
        cls.result = target.overlay(cls.copy,Path(DEPS))

    @classmethod
    def tearDownClass(cls): cls.temp.cleanup()

    def test_isolated_copy_and_canonical_source(self):
        self.assertEqual(len(prep.manifest(target.PROTECTED)),567)
        self.assertEqual(prep.aggregate(prep.manifest(target.PROTECTED)),target.EXPECTED)
        with self.assertRaises(ValueError): target.overlay(target.PROTECTED,Path(DEPS))
        with self.assertRaises(ValueError): target.overlay(self.copy,Path(DEPS))
        self.assertEqual(self.result['status'],'CONNECTION_OVERLAY_PREPARED')

    def test_original_application_files_are_unchanged(self):
        dist = Path('wsm-app/dist')
        for name in ('index.html','desktop.html','sw.js','diagnostics.js','variable-products.js','assets/index-CGULLPG5.js'):
            self.assertEqual((self.copy/dist/name).read_bytes(),(target.PROTECTED/dist/name).read_bytes(),name)

    def test_architecture_source_audit(self):
        words = ['Work'+'er','Shared'+'Work'+'er','Message'+'Channel','post'+'Message','que'+'ue','ret'+'ry']
        for file in ('personal_connection_engine.js','personal_connection_overlay.py'):
            text = (target.HERE/file).read_text(encoding='utf-8').lower()
            for word in words: self.assertNotIn(word.lower(),text,(file,word))
        code = (target.HERE/'personal_connection_engine.js').read_text(encoding='utf-8')
        names = re.findall(r'^  (?:async )?function (\w+)\(',code,re.M)
        self.assertEqual(names,['normalizeStoreUrl','detectRuntime','classifySafeError','redactDiagnostic','publicStoreTest','connectStore'])

    def test_capability_plugin_csp_and_debug(self):
        hashes = target.verify_experimental_overlay(self.copy,self.result['audited_hashes'])
        self.assertEqual(hashes,self.result['audited_hashes'])
        cap = json.loads((self.copy/'src-tauri/capabilities/default.json').read_text())
        permissions = [p for p in cap['permissions'] if isinstance(p,dict) and p.get('identifier')=='http:default']
        self.assertEqual(permissions,[{'identifier':'http:default','allow':target.SCOPE}])
        self.assertIn('.plugin(tauri_plugin_http::init())',(self.copy/'src-tauri/src/lib.rs').read_text())
        config = json.loads((self.copy/'src-tauri/tauri.conf.json').read_text())
        csp = config['app']['security']['csp']
        self.assertNotIn('unsafe-eval',csp); self.assertNotIn('9222',csp)
        bundle = (self.copy/'wsm-app/dist/personal-connection-bundle.js').read_text()
        self.assertIn('plugin:http|fetch',bundle)
        for value in ('fake-test-key-only','fixture-token-only','fixture-body'): self.assertNotIn(value,bundle)

    def test_audit_detects_tampering(self):
        for name in target.AUDITED_FILES:
            path=self.copy/name;old=path.read_bytes()
            try:
                path.write_bytes(old+b' ')
                with self.assertRaises(ValueError):target.verify_experimental_overlay(self.copy,self.result['audited_hashes'])
            finally:path.write_bytes(old)
        config=self.copy/'src-tauri/tauri.conf.json';old=config.read_bytes()
        try:
            data=json.loads(old);data['app']['security']['csp'] += "; script-src 'unsafe-eval'"
            config.write_text(json.dumps(data),encoding='utf-8')
            with self.assertRaises(ValueError):target.verify_experimental_overlay(self.copy)
        finally:config.write_bytes(old)

    def test_test_payload_is_rejected_from_copy(self):
        payload = self.copy/'wsm-app/dist/sample.fixture.js'
        try:
            payload.write_text('test-only',encoding='utf-8')
            with self.assertRaises(ValueError):target.verify_experimental_overlay(self.copy)
        finally:payload.unlink(missing_ok=True)

    def test_http_feature_resolution(self):
        payload={'packages':[{'name':'tauri-plugin-http','version':'2.10.0','id':'test'}],
                 'resolve':{'nodes':[{'id':'test','features':['rustls-tls','http2','charset','system-proxy']}]}}
        self.assertEqual(target.verify_resolved_http_features(payload)['plugin_version'],'2.10.0')
        payload['resolve']['nodes'][0]['features'].append('cookies')
        with self.assertRaises(ValueError):target.verify_resolved_http_features(payload)

    def test_prepared_config_preserves_overlay_security(self):
        path=self.copy/'src-tauri/tauri.conf.json';old=path.read_bytes()
        try:
            with tempfile.TemporaryDirectory(prefix='wsm-config-test-') as folder:
                engine=build_engine.Engine(target.PROTECTED,self.copy,Path(folder),connection_overlay_modules=Path(DEPS))
                self.assertEqual(engine.state_prepare_config()['status'],build_engine.PASS)
                target.verify_experimental_overlay(self.copy,self.result['audited_hashes'])
        finally:path.write_bytes(old)

    def test_connection_installer_name_and_hash(self):
        with tempfile.TemporaryDirectory(prefix='wsm-installer-name-') as folder:
            root=Path(folder);bundle=root/'copy/src-tauri/target/x86_64-pc-windows-msvc/release/bundle/nsis';bundle.mkdir(parents=True)
            (bundle/'sample-setup.exe').write_bytes(b'test-only-not-an-executable')
            engine=build_engine.Engine(target.PROTECTED,root/'copy',root/'evidence',connection_overlay_modules=Path(DEPS),
                 runner=lambda command,cwd,timeout:{'exit_code':0,'stdout':'','stderr':''})
            self.assertEqual(engine.state_nsis_bundle()['status'],build_engine.PASS)
            self.assertEqual(Path(engine.installer['path']).name,'WP-Store-Manager-Personal-Connection-Fix-Unsigned-Setup.exe')
            self.assertEqual(engine.installer['sha256'],hashlib.sha256(b'test-only-not-an-executable').hexdigest())
            self.assertEqual(json.loads((root/'evidence/installer-identity.json').read_text()),engine.installer)

    def test_ui_timeout_releases_buttons(self):
        script=r'''
const fs=require('fs'),assert=require('node:assert/strict');const {JSDOM,VirtualConsole}=require(process.argv[3]+'/jsdom');
const vc=new VirtualConsole();vc.on('jsdomError',()=>{});const d=new JSDOM(fs.readFileSync(process.argv[1],'utf8'),{url:'http://tauri.localhost/connect.html',runScripts:'outside-only',virtualConsole:vc}),w=d.window;
Object.assign(w,{Headers,Request,Response,AbortController,ReadableStream,TextEncoder,Uint8Array});w.__TAURI_INTERNALS__={invoke:async()=>{throw Error('unexpected native call')}};
w.eval(fs.readFileSync(process.argv[2],'utf8'));const real=w.WsmConnection;w.WsmConnection=Object.assign({},real,{publicStoreTest:(url,deps)=>real.publicStoreTest(url,Object.assign({},deps,{timeout:100}))});
let calls=0,aborts=0;w.WsmNativeFetch=(url,init)=>{calls++;return new Promise((resolve,reject)=>init.signal.addEventListener('abort',()=>{aborts++;reject(Error('private'))}))};
w.eval([...w.document.querySelectorAll('script:not([src])')].map(x=>x.textContent).find(x=>x.includes('function requestJson')));w.document.querySelector('#wsm-site').value='https://rointansupplement.ir';
const button=w.document.querySelector('#wsm-test-site');(async()=>{button.click();assert(button.disabled);const end=Date.now()+2000;while(button.disabled){if(Date.now()>end)throw Error('not released');await new Promise(r=>setTimeout(r,10))}assert.equal(calls,1);assert.equal(aborts,1);d.window.close()})().catch(e=>{console.error(e);d.window.close();process.exit(1)});
'''
        dist=self.copy/'wsm-app/dist'
        p=subprocess.run(['node','-e',script,str(dist/'connect.html'),str(dist/'personal-connection-bundle.js'),TEST_DEPS],capture_output=True,text=True,timeout=10)
        self.assertEqual(p.returncode,0,p.stderr)

    def test_ui_concurrency_timeout_and_no_secret_logging(self):
        script=r'''
const fs=require('fs'),assert=require('node:assert/strict');const {JSDOM,VirtualConsole}=require(process.argv[3]+'/jsdom');
const vc=new VirtualConsole();vc.on('jsdomError',()=>{});const d=new JSDOM(fs.readFileSync(process.argv[1],'utf8'),{url:'http://tauri.localhost/connect.html',runScripts:'outside-only',virtualConsole:vc}),w=d.window;
Object.assign(w,{Headers,Request,Response,AbortController,ReadableStream,TextEncoder,Uint8Array});const logs=[];w.console={time(){},timeEnd(){},info(...x){logs.push(x)},error(...x){logs.push(x)}};
w.__TAURI_INTERNALS__={invoke:async()=>{throw Error('unexpected native call')}};w.eval(fs.readFileSync(process.argv[2],'utf8'));
let calls=0,rejectCall;w.WsmNativeFetch=(url,init)=>{calls++;assert.equal(init.method,'POST');assert.equal(init.maxRedirections,0);return new Promise((resolve,reject)=>{rejectCall=reject})};
w.eval([...w.document.querySelectorAll('script:not([src])')].map(x=>x.textContent).find(x=>x.includes('function requestJson')));
w.document.querySelector('#wsm-site').value='https://rointansupplement.ir';w.document.querySelector('#wsm-key').value='test-private-key';
const form=w.document.querySelector('#wsm-connect-form'),button=w.document.querySelector('#wsm-connect');const send=()=>form.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
(async()=>{send();send();assert.equal(calls,1);assert.equal(button.disabled,true);rejectCall(Error('test-private-key'));const end=Date.now()+2000;while(button.disabled){if(Date.now()>end)throw Error('not released');await new Promise(r=>setTimeout(r,5))}assert.equal(calls,1);assert(!JSON.stringify(logs).includes('test-private-key'));assert(!w.document.querySelector('#wsm-status').textContent.includes('test-private-key'));d.window.close()})().catch(e=>{console.error(e);d.window.close();process.exit(1)});
'''
        dist=self.copy/'wsm-app/dist'
        p=subprocess.run(['node','-e',script,str(dist/'connect.html'),str(dist/'personal-connection-bundle.js'),TEST_DEPS],capture_output=True,text=True,timeout=10)
        self.assertEqual(p.returncode,0,p.stderr)

    def test_successful_handshake_storage_for_personal_and_bootstrap(self):
        # Actual overlaid page and official plugin JS with simulated IPC only.
        # These test-only values are never used outside the in-memory fixture.
        script = r'''
const fs=require('fs'),assert=require('assert');
const {JSDOM,VirtualConsole}=require(process.argv[3]+'/jsdom');
const html=fs.readFileSync(process.argv[1],'utf8'),bundle=fs.readFileSync(process.argv[2],'utf8');
async function run(pending){
 const vc=new VirtualConsole();vc.on('jsdomError',()=>{}); // no navigation implementation in jsdom
 const d=new JSDOM(html,{url:'http://tauri.localhost/connect.html',runScripts:'outside-only',virtualConsole:vc}),w=d.window;
 Object.assign(w,{Headers,Request,Response,AbortController,ReadableStream,TextEncoder,Uint8Array});
 const key='fixture-key-only',token='fixture-token-only',refresh='fixture-refresh-only',sign='fixture-sign-only';
 const logs=[];w.console={time(){},timeEnd(){},info(...a){logs.push(a)},error(...a){logs.push(a)}};
 let calls=0,reads=0;
 const response={token,refresh_token:refresh,signing_key:pending?'':sign,device_id:pending?0:7,store_name:'fixture',login_required:pending,role:'custom'};
 w.fetch=()=>{throw Error('browser fallback forbidden')};
 w.__TAURI_INTERNALS__={invoke:async(cmd,args,opts)=>{
  if(cmd==='plugin:http|fetch'){
   calls++;const c=JSON.parse(decodeURIComponent(opts.headers['client-config']));
   assert.equal(c.method,'POST');assert.equal(c.maxRedirections,0);
   assert.equal(new URL(c.url).hostname,'rointansupplement.ir');
   const body=JSON.parse(new TextDecoder().decode(args));assert.equal(body.access_key,key);
   assert.match(body.client_id,/^[A-Za-z0-9_-]{20,128}$/);return 10;
  }
  if(cmd==='plugin:http|fetch_send')return {status:200,statusText:'OK',url:'https://rointansupplement.ir/wp-json/wsm/v1/handshake',headers:[['content-type','application/json']],rid:11};
  if(cmd==='plugin:http|fetch_read_body')return reads++?[1]:[...new TextEncoder().encode(JSON.stringify(response)),0];
  if(cmd==='plugin:http|fetch_cancel_body')return null;throw Error('unexpected IPC');
 }};
 w.eval(bundle);
 w.eval([...w.document.querySelectorAll('script:not([src])')].map(x=>x.textContent).find(x=>x.includes('function requestJson')));
 w.document.querySelector('#wsm-site').value='https://rointansupplement.ir/wsm-connect';
 w.document.querySelector('#wsm-key').value=key;
 w.document.querySelector('#wsm-connect-form').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
 const button=w.document.querySelector('#wsm-connect'),deadline=Date.now()+1500;
 while(button.disabled){if(Date.now()>deadline)throw Error('timeout');await new Promise(r=>setTimeout(r,5));}
 const status=w.document.querySelector('#wsm-status');assert.equal(status.dataset.kind,'ok');assert.equal(calls,1);
 assert.equal(w.localStorage.getItem('wsm_api'),'https://rointansupplement.ir/wp-json/wsm/v1/');
 assert.equal(w.localStorage.getItem('wsm_pending_login'),pending?'1':null);
 assert.equal(w.localStorage.getItem('wsm_token'),pending?null:token);
 assert.equal(w.localStorage.getItem('wsm_refresh'),pending?null:refresh);
 assert.equal(w.localStorage.getItem('wsm_sign_key'),pending?null:sign);
 assert(!JSON.stringify(w.localStorage).includes(key));
 for(const secret of [key,token,refresh,sign]){assert(!status.textContent.includes(secret));assert(!JSON.stringify(logs).includes(secret));}
 d.window.close();
}
(async()=>{await run(false);await run(true)})().catch(e=>{console.error(e);process.exit(1)});
'''
        root = self.copy / 'wsm-app/dist'
        proc = subprocess.run(['node','-e',script,str(root/'connect.html'),str(root/'personal-connection-bundle.js'),TEST_DEPS],capture_output=True,text=True,timeout=10)
        self.assertEqual(proc.returncode, 0, proc.stderr)


if __name__ == "__main__": unittest.main()
