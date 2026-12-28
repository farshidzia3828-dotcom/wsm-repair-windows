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

    def test_connection_window_capability_and_scope_configuration(self):
        config=json.loads((self.copy/'src-tauri/tauri.conf.json').read_text(encoding='utf8'))
        capability=json.loads((self.copy/'src-tauri/capabilities/default.json').read_text(encoding='utf8'))
        self.assertEqual(config['app']['windows'][0]['label'],'main')
        self.assertIn('default',config['app']['security']['capabilities'])
        self.assertEqual(capability['identifier'],'default')
        self.assertIn('main',capability['windows'])
        child=json.loads((self.copy/'src-tauri/capabilities/wsm-child-close.json').read_text(encoding='utf8'))
        self.assertEqual(child,target.CHILD_CLOSE_CAPABILITY)
        self.assertIn('wsm-child-close',config['app']['security']['capabilities'])
        self.assertNotIn('main',child['windows'])
        self.assertNotIn('core:window:allow-close',capability['permissions'])
        rules=[p for p in capability['permissions'] if isinstance(p,dict) and p.get('identifier')=='http:default']
        self.assertEqual(rules,[{'identifier':'http:default','allow':target.SCOPE}])
        self.assertEqual([x['url'] for x in target.SCOPE],[target.API,target.API+'**',target.API+'handshake'])
        self.assertTrue(all(x['url'].startswith('https://rointansupplement.ir/wp-json/wsm/v1/') for x in target.SCOPE))

    def test_close_permission_is_child_scoped_and_tamper_fails(self):
        with tempfile.TemporaryDirectory(prefix='wsm-close-cap-') as folder:
            copy=Path(folder)/'copy';shutil.copytree(self.copy,copy)
            path=copy/'src-tauri/capabilities/wsm-child-close.json'
            original=json.loads(path.read_text(encoding='utf8'))
            for field,value in (('windows',['main','wsm-pos-window','wsm-attendance-window']),
                                ('permissions',['core:window:allow-close','core:window:allow-destroy'])):
                changed=dict(original);changed[field]=value
                path.write_text(json.dumps(changed),encoding='utf8')
                with self.assertRaises(ValueError):target.verify_experimental_overlay(copy)
            path.write_text(json.dumps(original),encoding='utf8')
            default=copy/'src-tauri/capabilities/default.json';cap=json.loads(default.read_text(encoding='utf8'))
            cap['permissions'].append('core:window:allow-close');default.write_text(json.dumps(cap),encoding='utf8')
            with self.assertRaises(ValueError):target.verify_experimental_overlay(copy)

    def test_redacted_capability_audit_fails_for_external_scope(self):
        report=build_engine.connection_capability_audit(self.copy)
        self.assertTrue(report['passed']);self.assertTrue(report['checks']['main_in_capability'])
        self.assertTrue(report['checks']['external_host_structurally_excluded'])
        with tempfile.TemporaryDirectory(prefix='wsm-cap-audit-') as folder:
            copy=Path(folder)/'copy';shutil.copytree(self.copy,copy)
            path=copy/'src-tauri/capabilities/default.json';cap=json.loads(path.read_text(encoding='utf8'))
            next(p for p in cap['permissions'] if isinstance(p,dict) and p.get('identifier')=='http:default')['allow'].append({'url':'https://outside.example/**'})
            path.write_text(json.dumps(cap),encoding='utf8')
            rejected=build_engine.connection_capability_audit(copy)
            self.assertFalse(rejected['passed']);self.assertFalse(rejected['checks']['external_host_structurally_excluded'])

    def test_real_lock_version_audit_and_mismatch(self):
        with tempfile.TemporaryDirectory(prefix='wsm-version-audit-') as folder:
            root=Path(folder);copy=root/'copy';modules=root/'deps/node_modules'
            for p in (copy/'src-tauri',copy/'node_modules/@tauri-apps/cli',modules/'@tauri-apps/plugin-http',modules/'@tauri-apps/api'):
                p.mkdir(parents=True)
            versions={'@tauri-apps/plugin-http':'2.10.0','@tauri-apps/api':'2.13.0'}
            (modules.parent/'package-lock.json').write_text(json.dumps({'packages':{'node_modules/'+n:{'version':v} for n,v in versions.items()}}),encoding='utf8')
            for n,v in versions.items():(modules/n/'package.json').write_text(json.dumps({'version':v}),encoding='utf8')
            (copy/'package-lock.json').write_text(json.dumps({'packages':{'node_modules/@tauri-apps/cli':{'version':'2.13.1'}}}),encoding='utf8')
            (copy/'node_modules/@tauri-apps/cli/package.json').write_text(json.dumps({'version':'2.13.1'}),encoding='utf8')
            lock=copy/'src-tauri/Cargo.lock';lock.write_text('version = 4\n[[package]]\nname = "tauri-plugin-http"\nversion = "2.10.0"\n[[package]]\nname = "tauri"\nversion = "2.13.0"\n',encoding='utf8')
            metadata={'packages':[{'name':'tauri-plugin-http','version':'2.10.0','id':'http-id'},{'name':'tauri','version':'2.13.0','id':'tauri-id'}, {'name':'reqwest','version':'0.12.16','id':'req-id'},{'name':'wsm-desktop','version':'2.3.0','id':'root-id'}],
                      'resolve':{'root':'root-id','nodes':[{'id':'http-id','dependencies':['req-id'],'features':['rustls-tls-native-roots','http2','charset','system-proxy']},{'id':'req-id','features':['rustls-tls-native-roots']},{'id':'root-id','dependencies':['http-id'],'features':[]}]}}
            report=build_engine.connection_version_audit(copy,modules,metadata)
            self.assertEqual(report['status'],'PASS');self.assertEqual(report['rust_tauri'],'2.13.0')
            self.assertEqual(report['cargo_lock_sha256'],hashlib.sha256(lock.read_bytes()).hexdigest())
            def runner(command,cwd,timeout):
                if command[0]=='cargo':return {'exit_code':0,'stdout':json.dumps(metadata) if command[1]=='metadata' else '', 'stderr':''}
                result=subprocess.run(command,cwd=cwd,capture_output=True,text=True,timeout=timeout)
                return {'exit_code':result.returncode,'stdout':result.stdout,'stderr':result.stderr}
            engine=build_engine.Engine(target.PROTECTED,copy,root/'evidence',connection_overlay_modules=modules,runner=runner)
            self.assertEqual(engine.state_fetch_rust()['status'],build_engine.PASS)
            self.assertTrue(json.loads((root/'evidence/connection-engine-tests.json').read_text())['passed'])
            self.assertTrue(json.loads((root/'evidence/safe-error-contract.json').read_text())['tests_passed'])
            self.assertEqual(json.loads((root/'evidence/version-audit.json').read_text())['status'],'PASS')
            lock.write_text(lock.read_text().replace('2.10.0','2.9.0'),encoding='utf8');metadata['packages'][0]['version']='2.9.0'
            self.assertEqual(build_engine.connection_version_audit(copy,modules,metadata)['status'],'VERSION_MISMATCH')
            blocked=engine.state_fetch_rust();self.assertEqual(blocked['status'],build_engine.BLOCKED);self.assertEqual(blocked['problem'],'VERSION_MISMATCH')
            self.assertEqual(json.loads((root/'evidence/version-audit.json').read_text())['status'],'VERSION_MISMATCH')
            metadata['packages'][0]['version']='2.10.0'
            with self.assertRaises(ValueError):build_engine.connection_version_audit(copy,modules,metadata)

    def test_original_application_files_are_unchanged(self):
        dist = Path('wsm-app/dist')
        for name in ('sw.js','diagnostics.js','variable-products.js','assets/index-CGULLPG5.js'):
            self.assertEqual((self.copy/dist/name).read_bytes(),(target.PROTECTED/dist/name).read_bytes(),name)
        original=(target.PROTECTED/dist/'index.html').read_text(encoding='utf-8')
        repaired=(self.copy/dist/'index.html').read_text(encoding='utf-8')
        tag='  <script src="./personal-ui-runtime-repair.js"></script>\n'
        self.assertEqual(repaired.count(tag),1)
        zoom='  <script src="./personal-native-zoom.js"></script>\n'
        self.assertEqual(repaired.count(zoom),1)
        self.assertEqual(repaired.replace(tag,'').replace(zoom,''),original)
        desktop=(self.copy/dist/'desktop.html').read_text(encoding='utf-8')
        self.assertEqual(desktop.count(zoom),1)
        self.assertEqual(desktop.replace(zoom,''),(target.PROTECTED/dist/'desktop.html').read_text(encoding='utf-8'))
        cap=json.loads((self.copy/'src-tauri/capabilities/wsm-native-zoom.json').read_text(encoding='utf8'))
        self.assertEqual(cap,target.ZOOM_CAPABILITY)
        self.assertTrue((self.copy/dist/'personal-ui-runtime-repair.js').is_file())

    def test_architecture_source_audit(self):
        words = ['Work'+'er','Shared'+'Work'+'er','Message'+'Channel','post'+'Message','que'+'ue','ret'+'ry']
        for file in ('personal_connection_engine.js','personal_connection_overlay.py'):
            text = (target.HERE/file).read_text(encoding='utf-8')
            # The static audit must name forbidden tokens to detect them;
            # exclude that audit code, not the generated application code.
            if file.endswith('.py'): text = text.split('\ndef audit_experimental_overlay(',1)[0]
            for word in words: self.assertNotIn(word.lower(),text.lower(),(file,word))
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

    def test_real_static_gate_ignores_unshipped_build_dependencies(self):
        with tempfile.TemporaryDirectory(prefix='wsm-gate-regression-') as folder:
            root = Path(folder); copy = root/'copy'; shutil.copytree(self.copy,copy)
            for rel in ('node_modules/example/fixtures/input.txt','src-tauri/target/debug/build/example/fixtures/input.txt'):
                path=copy/rel; path.parent.mkdir(parents=True,exist_ok=True); path.write_text('test only')
            evidence=root/'evidence'
            engine=build_engine.Engine(target.PROTECTED,copy,evidence,connection_overlay_modules=Path(DEPS))
            fake_exe=root/'unit-test.exe';fake_exe.write_bytes(b'test-only-binary')
            engine.artifacts['executable']=str(fake_exe)
            (evidence/'connection-overlay.json').write_text(json.dumps(self.result),encoding='utf-8')
            self.assertEqual(engine.state_static_gate()['status'],build_engine.PASS)
            self.assertTrue(json.loads((evidence/'personal-build-gate.json').read_text())['passed'])
            fake_exe.write_bytes(b'test-only-9222-marker')
            self.assertEqual(engine.state_static_gate()['status'],build_engine.BLOCKED)
            self.assertFalse(json.loads((evidence/'personal-build-gate.json').read_text())['checks']['no_cdp_marker']['passed'])
            fake_exe.write_bytes(b'test-only-binary')
            path=copy/'wsm-app/dist/sample.fixture.js';path.write_text('test only')
            self.assertEqual(engine.state_static_gate()['status'],build_engine.BLOCKED)
            report=json.loads((evidence/'connection-security-audit.json').read_text())
            self.assertFalse(next(x for x in report['checks'] if x['id']=='packaged_asset_hygiene')['passed'])
            self.assertTrue(next(x for x in report['checks'] if x['id']=='overlay_security_invariants')['evidence']['traceback_sanitized'])

    def test_static_gate_controls_invalid_and_missing_inputs(self):
        with tempfile.TemporaryDirectory(prefix='wsm-invalid-gate-') as folder:
            root=Path(folder); copy=root/'copy'; shutil.copytree(self.copy,copy)
            evidence=root/'evidence'
            engine=build_engine.Engine(target.PROTECTED,copy,evidence,connection_overlay_modules=Path(DEPS),
                runner=lambda command,cwd,timeout:{'exit_code':0,'stdout':'','stderr':''})
            (evidence/'connection-overlay.json').write_text(json.dumps(self.result),encoding='utf-8')
            tests=[('src-tauri/tauri.conf.json',b'{'),('src-tauri/src/lib.rs',b'no registration'),
                   ('src-tauri/capabilities/default.json',b'{"permissions":[]}'),
                   ('wsm-app/dist/personal-connection-bundle.js',b'console.log(key);'),
                   ('wsm-app/dist/personal-connection-bundle.js',b'new Worker("x")')]
            for name,payload in tests:
                path=copy/name; original=path.read_bytes()
                try:
                    path.write_bytes(payload)
                    self.assertEqual(engine.state_static_gate()['status'],build_engine.BLOCKED,name)
                    report=json.loads((evidence/'connection-security-audit.json').read_text())
                    self.assertTrue(any(not item['passed'] for item in report['checks']))
                    for item in report['checks']:
                        if item['problem']=='STATIC_GATE_INTERNAL_ERROR':self.assertTrue(item['evidence']['traceback_sanitized'])
                finally:path.write_bytes(original)
            path=copy/'wsm-app/dist/personal-connection-bundle.js';saved=path.read_bytes();path.unlink()
            self.assertEqual(engine.state_static_gate()['status'],build_engine.BLOCKED)
            path.write_bytes(saved)
            outside=root/'outside.js';outside.write_bytes(saved);path.unlink()
            try:
                try:path.symlink_to(outside)
                except OSError:self.skipTest('symlinks unavailable')
                self.assertEqual(engine.state_static_gate()['status'],build_engine.BLOCKED)
                details=json.loads((evidence/'connection-security-audit.json').read_text())
                self.assertTrue(any(item['evidence'].get('safe_exception_message') == 'OVERLAY_INPUT_OUTSIDE_COPY' for item in details['checks']))
            finally:path.unlink(missing_ok=True)

    def test_packaged_engine_behavior_without_real_network(self):
        script=r'''
const fs=require('fs'),vm=require('vm'),assert=require('node:assert/strict');
const ctx={window:{},URL,AbortController,setTimeout,clearTimeout,Response,Request,Headers,ReadableStream,TextEncoder,Uint8Array,console};
vm.runInNewContext(fs.readFileSync(process.argv[1],'utf8'),ctx);const e=ctx.window.WsmConnection;
(async()=>{let get=0,post=0;const reply=()=>new Response(JSON.stringify({namespace:'wsm/v1',routes:{}}));
 await e.publicStoreTest('https://rointansupplement.ir',{isTauri:false,webFetch:async(u,i)=>{get++;assert.equal(i.method,'GET');assert.equal(i.body,undefined);assert.equal(i.headers.Authorization,undefined);return reply()}});
 await e.publicStoreTest('https://rointansupplement.ir',{isTauri:true,nativeFetch:async(u,i)=>{get++;assert.equal(i.maxRedirections,0);return reply()}});
 await assert.rejects(e.connectStore('https://rointansupplement.ir','test-secret',{isTauri:true,nativeFetch:async(u,i)=>{post++;assert.equal(i.maxRedirections,0);return new Response(null,{status:307})}}),x=>x.category==='HANDSHAKE_REDIRECT_REJECTED');
 assert.equal(get,2);assert.equal(post,1);assert.throws(()=>e.normalizeStoreUrl('http://rointansupplement.ir'));})().catch(e=>{console.error(e);process.exit(1)});
'''
        proc=subprocess.run(['node','-e',script,str(self.copy/'wsm-app/dist/personal-connection-bundle.js')],capture_output=True,text=True,timeout=10)
        self.assertEqual(proc.returncode,0,proc.stderr)

    def test_logging_and_bridge_checks_reject_even_with_updated_hash(self):
        with tempfile.TemporaryDirectory(prefix='wsm-token-test-') as folder:
            copy=Path(folder)/'copy';shutil.copytree(self.copy,copy)
            bundle=copy/'wsm-app/dist/personal-connection-bundle.js';original=bundle.read_bytes()
            for injected,check in [(b'\nconsole.log(key);','connection_no_debug_logging'),
                                   (b'\nnew Worker("test.js");','connection_no_experimental_bridge')]:
                bundle.write_bytes(original+injected)
                hashes=dict(self.result['audited_hashes']);hashes['wsm-app/dist/personal-connection-bundle.js']=hashlib.sha256(bundle.read_bytes()).hexdigest()
                report=target.audit_experimental_overlay(copy,hashes)
                self.assertFalse(next(x for x in report['checks'] if x['id']==check)['passed'])
                self.assertFalse(report['passed'])

    def test_integrity_report_identifies_the_changed_file(self):
        with tempfile.TemporaryDirectory(prefix='wsm-hash-report-') as folder:
            copy=Path(folder)/'copy';shutil.copytree(self.copy,copy)
            name='src-tauri/Cargo.toml';path=copy/name;path.write_bytes(path.read_bytes()+b'\\n# test-only change\\n')
            report=target.audit_experimental_overlay(copy,self.result['audited_hashes'])
            record=next(x for x in report['checks'] if x['id']=='file_integrity:'+name)
            self.assertFalse(record['passed'])
            self.assertEqual(record['evidence']['expected_sha256'],self.result['audited_hashes'][name])
            self.assertEqual(record['evidence']['actual_sha256'],hashlib.sha256(path.read_bytes()).hexdigest())
            self.assertNotEqual(record['evidence']['actual_sha256'],record['evidence']['expected_sha256'])
            self.assertFalse(report['passed'])

    def test_packaging_roots_cannot_be_redirected(self):
        with tempfile.TemporaryDirectory(prefix='wsm-package-scope-') as folder:
            copy=Path(folder)/'copy';shutil.copytree(self.copy,copy)
            config=copy/'src-tauri/tauri.conf.json';baseline=json.loads(config.read_text())
            for mode in ('frontend','resources'):
                data=json.loads(json.dumps(baseline))
                if mode=='frontend':data['build']['frontendDist']='../node_modules'
                else:data['bundle']['resources']=['../node_modules/fixture']
                config.write_text(json.dumps(data),encoding='utf-8')
                report=target.audit_experimental_overlay(copy,self.result['audited_hashes'])
                self.assertFalse(next(x for x in report['checks'] if x['id']=='packaged_asset_roots')['passed'])

    def test_missing_overlay_manifest_reports_traceback(self):
        with tempfile.TemporaryDirectory(prefix='wsm-missing-audit-') as folder:
            evidence=Path(folder)/'evidence'
            engine=build_engine.Engine(target.PROTECTED,self.copy,evidence,connection_overlay_modules=Path(DEPS))
            self.assertEqual(engine.state_static_gate()['status'],build_engine.BLOCKED)
            details=json.loads((evidence/'connection-overlay-failure.json').read_text())
            self.assertTrue(details['traceback_sanitized'])
            self.assertEqual(details['exception_type'],'FileNotFoundError')

    def test_http_feature_resolution(self):
        payload={'packages':[{'name':'tauri-plugin-http','version':'2.10.0','id':'test'},{'name':'reqwest','version':'0.12.16','id':'req-id'},{'name':'wsm-desktop','version':'2.3.0','id':'root-id'}],
                 'resolve':{'root':'root-id','nodes':[{'id':'test','dependencies':['req-id'],'features':['rustls-tls-native-roots','http2','charset','system-proxy']},{'id':'req-id','features':['rustls-tls-native-roots']},{'id':'root-id','dependencies':['test'],'features':[]}]}}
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

    def test_tauri_registration_checked_before_compilation(self):
        with tempfile.TemporaryDirectory(prefix='wsm-entry-test-') as folder:
            root=Path(folder);copy=root/'copy';shutil.copytree(self.copy,copy)
            calls=[]
            def runner(command,cwd,timeout):
                calls.append(command)
                exe=copy/'src-tauri/target/x86_64-pc-windows-msvc/release/wsm-desktop.exe'
                exe.parent.mkdir(parents=True,exist_ok=True);exe.write_bytes(b'test-only')
                return {'exit_code':0,'stdout':'','stderr':''}
            engine=build_engine.Engine(target.PROTECTED,copy,root/'evidence',connection_overlay_modules=Path(DEPS),runner=runner)
            self.assertEqual(engine.state_tauri_build()['status'],build_engine.PASS)
            self.assertTrue(json.loads((root/'evidence/plugin-registration.json').read_text())['build_passed'])
            main=copy/'src-tauri/src/main.rs';main.write_text('fn main() {}',encoding='utf8');calls.clear()
            self.assertEqual(engine.state_tauri_build()['status'],build_engine.BLOCKED);self.assertEqual(calls,[])

    def test_real_tauri_cli_preserves_audited_manifest(self):
        modules=os.environ.get('WSM_PROJECT_TAURI_NODE_MODULES')
        if not modules:self.skipTest('actual project Tauri CLI dependencies not supplied')
        with tempfile.TemporaryDirectory(prefix='wsm-tauri-normalize-') as folder:
            copy=Path(folder)/'copy';shutil.copytree(self.copy,copy)
            shutil.copytree(modules,copy/'node_modules')
            cargo=copy/'src-tauri/Cargo.toml';original=cargo.read_bytes()
            self.assertIn(b'tauri-build = { version = "2", features = [] }',original)
            self.assertIn(b'tauri = { version = "2", features = [] }',original)
            node=shutil.which('node');self.assertIsNotNone(node)
            env=dict(os.environ,PATH='') # prohibit invoking Cargo or a real build
            for content in (original,original.replace(b'\n',b'\r\n')):
                cargo.write_bytes(content)
                hashes=dict(self.result['audited_hashes'])
                hashes['src-tauri/Cargo.toml']=hashlib.sha256(content).hexdigest()
                result=subprocess.run([node,str(copy/'node_modules/@tauri-apps/cli/tauri.js'),'build','--no-bundle'],
                                      cwd=copy,env=env,capture_output=True,text=True,timeout=30)
                self.assertNotEqual(result.returncode,0,'this is not a real build')
                self.assertIn('cargo metadata',result.stderr.lower())
                self.assertEqual(cargo.read_bytes(),content,'Tauri CLI rewrote the audited manifest')
                target.verify_experimental_overlay(copy,hashes)

    def test_connection_installer_name_and_hash(self):
        with tempfile.TemporaryDirectory(prefix='wsm-installer-name-') as folder:
            root=Path(folder);bundle=root/'copy/src-tauri/target/x86_64-pc-windows-msvc/release/bundle/nsis';bundle.mkdir(parents=True)
            (bundle/'sample-setup.exe').write_bytes(b'test-only-not-an-executable')
            engine=build_engine.Engine(target.PROTECTED,root/'copy',root/'evidence',connection_overlay_modules=Path(DEPS),
                 runner=lambda command,cwd,timeout:{'exit_code':0,'stdout':'','stderr':''})
            self.assertEqual(engine.state_nsis_bundle()['status'],build_engine.PASS)
            self.assertEqual(Path(engine.installer['path']).name,'WP-Store-Manager-Personal-Handshake-Diagnostic-Unsigned-Setup.exe')
            self.assertEqual(engine.installer['sha256'],hashlib.sha256(b'test-only-not-an-executable').hexdigest())
            self.assertEqual(json.loads((root/'evidence/installer-identity.json').read_text()),engine.installer)

    def test_ui_displays_only_safe_error_category(self):
        script=r'''
const fs=require('fs'),assert=require('node:assert/strict');const {JSDOM,VirtualConsole}=require(process.argv[3]+'/jsdom');
const vc=new VirtualConsole();vc.on('jsdomError',()=>{});const d=new JSDOM(fs.readFileSync(process.argv[1],'utf8'),{url:'http://tauri.localhost/connect.html',runScripts:'outside-only',virtualConsole:vc}),w=d.window;
Object.assign(w,{Headers,Request,Response,AbortController,ReadableStream,TextEncoder,Uint8Array});const logs=[];w.console={time(){},timeEnd(){},info(...x){logs.push(x)},error(...x){logs.push(x)}};
w.__TAURI_INTERNALS__={invoke:async()=>{throw Error('unexpected native call')}};w.eval(fs.readFileSync(process.argv[2],'utf8'));
const secret='only-test-private';let calls=0;w.WsmNativeFetch=async(url,init)=>{calls++;assert.equal(init.method,'GET');assert.equal(init.body,undefined);throw 'url not allowed on the configured scope: '+secret};
w.eval([...w.document.querySelectorAll('script:not([src])')].map(x=>x.textContent).find(x=>x.includes('function requestJson')));
const site=w.document.querySelector('#wsm-site'),button=w.document.querySelector('#wsm-test-site');assert(w.document.querySelector('#wsm-test-internet').textContent.includes('API'));
(async()=>{site.value='https://invalid.example';button.click();assert.equal(calls,0);assert(w.document.querySelector('#wsm-status').textContent.includes('نشانی فروشگاه معتبر نیست'));site.value='rointansupplement.ir/wsm-connect';button.click();const end=Date.now()+2000;while(button.disabled){if(Date.now()>end)throw Error('not released');await new Promise(r=>setTimeout(r,5))}const status=w.document.querySelector('#wsm-status').textContent+w.document.querySelector('#wsm-transport-results').textContent;assert(status.includes('SCOPE_DENIED'));assert(!status.includes(secret));assert(!JSON.stringify(logs).includes(secret));assert.equal(calls,1);d.window.close()})().catch(e=>{console.error(e);d.window.close();process.exit(1)});
'''
        dist=self.copy/'wsm-app/dist'
        p=subprocess.run(['node','-e',script,str(dist/'connect.html'),str(dist/'personal-connection-bundle.js'),TEST_DEPS],capture_output=True,text=True,timeout=10)
        self.assertEqual(p.returncode,0,p.stderr)

    def test_native_send_error_shows_only_safe_category(self):
        script=r'''
const fs=require('fs'),assert=require('node:assert/strict');const {JSDOM,VirtualConsole}=require(process.argv[3]+'/jsdom');
const vc=new VirtualConsole();vc.on('jsdomError',()=>{});const d=new JSDOM(fs.readFileSync(process.argv[1],'utf8'),{url:'http://tauri.localhost/connect.html',runScripts:'outside-only',virtualConsole:vc}),w=d.window;
Object.assign(w,{Headers,Request,Response,AbortController,ReadableStream,TextEncoder,Uint8Array});const secret='unit-secret-only';let sends=0;
w.console={time(){},timeEnd(){},info(){},error(){}};w.__TAURI_INTERNALS__={invoke:async(cmd)=>{if(cmd==='plugin:http|fetch')return 1;if(cmd==='plugin:http|fetch_send'){sends++;throw 'error sending request for url (https://example.invalid/?key='+secret+')'}throw Error('unexpected native call')}};
w.eval(fs.readFileSync(process.argv[2],'utf8'));w.eval([...w.document.querySelectorAll('script:not([src])')].map(x=>x.textContent).find(x=>x.includes('function requestJson')));
w.document.querySelector('#wsm-site').value='rointansupplement.ir';const button=w.document.querySelector('#wsm-test-site');button.click();
(async()=>{const end=Date.now()+2000;while(button.disabled){if(Date.now()>end)throw Error('not released');await new Promise(r=>setTimeout(r,5))}const status=w.document.querySelector('#wsm-status').textContent+w.document.querySelector('#wsm-transport-results').textContent;assert(status.includes('NATIVE_TRANSPORT_FAILURE'));assert(!status.includes(secret));assert.equal(sends,1);d.window.close()})().catch(e=>{console.error(e);d.window.close();process.exit(1)});
'''
        dist=self.copy/'wsm-app/dist'
        p=subprocess.run(['node','-e',script,str(dist/'connect.html'),str(dist/'personal-connection-bundle.js'),TEST_DEPS],capture_output=True,text=True,timeout=10)
        self.assertEqual(p.returncode,0,p.stderr)

    def test_official_plugin_public_get_failure_stages(self):
        # Test-only simulated IPC drives the actual bundled official plugin.
        # It does not connect to the store or reproduce a Windows network stack.
        script=r'''
const fs=require('fs'),assert=require('node:assert/strict');const {JSDOM,VirtualConsole}=require(process.argv[3]+'/jsdom');
const html=fs.readFileSync(process.argv[1],'utf8'),bundle=fs.readFileSync(process.argv[2],'utf8'),secret='test-sensitive-only';
async function run(stage,expected){
 const vc=new VirtualConsole();vc.on('jsdomError',()=>{});const d=new JSDOM(html,{url:'http://tauri.localhost/connect.html',runScripts:'outside-only',virtualConsole:vc}),w=d.window;
 Object.assign(w,{Headers,Request,Response,AbortController,ReadableStream,TextEncoder,Uint8Array});let starts=0,sends=0,reads=0;const logs=[];
 w.console={time(){},timeEnd(){},info(...a){logs.push(a)},error(...a){logs.push(a)}};
 w.__TAURI_INTERNALS__={invoke:async(cmd,args,opts)=>{
  if(cmd==='plugin:http|fetch') {starts++;const c=JSON.parse(decodeURIComponent(opts.headers['client-config']));assert.equal(c.method,'GET');assert.equal(args.length,0);assert.equal(c.maxRedirections,0);if(stage==='scope')throw 'url not allowed on the configured scope: '+secret;if(stage==='acl')throw 'Command plugin:http|fetch not allowed by ACL';if(stage==='missing_config')throw 'missing client-config header';return 10;}
  if(cmd==='plugin:http|fetch_send') {sends++;if(stage==='send')throw 'error sending request for url (https://example.invalid/?key='+secret+')';if(stage==='unknown')throw Error(secret);return {status:stage==='http'?403:200,statusText:'OK',url:'https://rointansupplement.ir/wp-json/wsm/v1/',headers:[['content-type','application/json']],rid:11};}
  if(cmd==='plugin:http|fetch_read_body') {reads++;if(stage==='body_acl')throw 'Command plugin:http|fetch_read_body not allowed by ACL';return reads===1?[...new TextEncoder().encode(JSON.stringify({namespace:'wsm/v1',routes:{}})),0]:[1];}
  if(cmd==='plugin:http|fetch_cancel_body'||cmd==='plugin:http|fetch_cancel')return null;throw Error('unexpected IPC');
 }};
 w.eval(bundle);w.eval([...w.document.querySelectorAll('script:not([src])')].map(x=>x.textContent).find(x=>x.includes('function requestJson')));
 w.document.querySelector('#wsm-site').value='rointansupplement.ir';const button=w.document.querySelector('#wsm-test-site');button.click();const end=Date.now()+2000;while(button.disabled){if(Date.now()>end)throw Error('not released');await new Promise(r=>setTimeout(r,5))}
 const status=w.document.querySelector('#wsm-status').textContent+w.document.querySelector('#wsm-transport-results').textContent;assert(status.includes(expected),stage+': '+status);assert(!status.includes(secret));assert(!JSON.stringify(logs).includes(secret));assert.equal(starts,1);assert(sends<=1);assert(reads<=2);d.window.close();
}
(async()=>{for(const [stage,expected] of [['scope','SCOPE_DENIED'],['acl','PERMISSION_DENIED'],['missing_config','IPC_CONTRACT_ERROR'],['send','NATIVE_TRANSPORT_FAILURE'],['unknown','NATIVE_TRANSPORT_FAILURE'],['http','HTTP 403'],['body_acl','PERMISSION_DENIED'],['ok','آزمون API پایان یافت']])await run(stage,expected)})().catch(e=>{console.error(e);process.exit(1)});
'''
        dist=self.copy/'wsm-app/dist'
        p=subprocess.run(['node','-e',script,str(dist/'connect.html'),str(dist/'personal-connection-bundle.js'),TEST_DEPS],capture_output=True,text=True,timeout=20)
        self.assertEqual(p.returncode,0,p.stderr)

    def test_browser_failure_never_sends_sensitive_handshake(self):
        script=r'''
const fs=require('fs'),assert=require('node:assert/strict');const {JSDOM,VirtualConsole}=require(process.argv[3]+'/jsdom');
const vc=new VirtualConsole();vc.on('jsdomError',()=>{});const d=new JSDOM(fs.readFileSync(process.argv[1],'utf8'),{url:'https://app.example.test/connect.html',runScripts:'outside-only',virtualConsole:vc}),w=d.window;
Object.assign(w,{Headers,Request,Response,AbortController,ReadableStream,TextEncoder,Uint8Array});let calls=0;w.fetch=(url,init)=>{calls++;assert.equal(init.method,'GET');throw Error('test transport failure')};w.console={time(){},timeEnd(){},info(){},error(){}};
w.eval(fs.readFileSync(process.argv[2],'utf8'));w.eval([...w.document.querySelectorAll('script:not([src])')].map(x=>x.textContent).find(x=>x.includes('function requestJson')));
w.document.querySelector('#wsm-site').value='rointansupplement.ir';w.document.querySelector('#wsm-key').value='wsm_ak_'+ 'a'.repeat(64);
w.document.querySelector('#wsm-connect-form').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
(async()=>{const button=w.document.querySelector('#wsm-connect'),end=Date.now()+2000;while(button.disabled){if(Date.now()>end)throw Error('not released');await new Promise(r=>setTimeout(r,5))}assert.equal(calls,1);const status=w.document.querySelector('#wsm-status').textContent;assert(status.includes('BOTH_TRANSPORTS_FAILED'));assert(!status.includes('test-private-key'));d.window.close()})().catch(e=>{console.error(e);d.window.close();process.exit(1)});
'''
        dist=self.copy/'wsm-app/dist'
        p=subprocess.run(['node','-e',script,str(dist/'connect.html'),str(dist/'personal-connection-bundle.js'),TEST_DEPS],capture_output=True,text=True,timeout=10)
        self.assertEqual(p.returncode,0,p.stderr)

    def test_ui_timeout_releases_buttons(self):
        script=r'''
const fs=require('fs'),assert=require('node:assert/strict');const {JSDOM,VirtualConsole}=require(process.argv[3]+'/jsdom');
const vc=new VirtualConsole();vc.on('jsdomError',()=>{});const d=new JSDOM(fs.readFileSync(process.argv[1],'utf8'),{url:'http://tauri.localhost/connect.html',runScripts:'outside-only',virtualConsole:vc}),w=d.window;
Object.assign(w,{Headers,Request,Response,AbortController,ReadableStream,TextEncoder,Uint8Array});w.__TAURI_INTERNALS__={invoke:async()=>{throw Error('unexpected native call')}};
w.fetch=undefined;w.setTimeout=(fn,ms)=>setTimeout(fn,Math.min(ms,100));w.eval(fs.readFileSync(process.argv[2],'utf8'));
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
let calls=0,rejectCall;w.fetch=undefined;w.WsmNativeFetch=(url,init)=>{if(init.method==='GET')return Promise.resolve(new Response(JSON.stringify({namespace:'wsm/v1',routes:{}})));calls++;assert.equal(init.method,'POST');assert.equal(init.maxRedirections,0);return new Promise((resolve,reject)=>{rejectCall=reject})};
w.eval([...w.document.querySelectorAll('script:not([src])')].map(x=>x.textContent).find(x=>x.includes('function requestJson')));
w.document.querySelector('#wsm-site').value='https://rointansupplement.ir';w.document.querySelector('#wsm-key').value='wsm_ak_'+ 'a'.repeat(64);
const form=w.document.querySelector('#wsm-connect-form'),button=w.document.querySelector('#wsm-connect');const send=()=>form.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
(async()=>{send();send();assert.equal(button.disabled,true);const start=Date.now();while(!rejectCall){if(Date.now()-start>1500)throw Error('POST not started');await new Promise(r=>setTimeout(r,5))}assert.equal(calls,1);rejectCall(Error('test-private-key'));const end=Date.now()+2000;while(button.disabled){if(Date.now()>end)throw Error('not released');await new Promise(r=>setTimeout(r,5))}assert.equal(calls,1);assert(!JSON.stringify(logs).includes('test-private-key'));assert(!w.document.querySelector('#wsm-status').textContent.includes('test-private-key'));d.window.close()})().catch(e=>{console.error(e);d.window.close();process.exit(1)});
'''
        dist=self.copy/'wsm-app/dist'
        p=subprocess.run(['node','-e',script,str(dist/'connect.html'),str(dist/'personal-connection-bundle.js'),TEST_DEPS],capture_output=True,text=True,timeout=10)
        self.assertEqual(p.returncode,0,p.stderr)

    def test_packaged_matrix_selection_one_post_and_safe_report(self):
        script = r'''
const fs=require('fs'),assert=require('node:assert/strict');const {JSDOM,VirtualConsole}=require(process.argv[3]+'/jsdom');
const html=fs.readFileSync(process.argv[1],'utf8'),bundle=fs.readFileSync(process.argv[2],'utf8');
async function run(webOk,nativeOk,expected){
 const vc=new VirtualConsole();vc.on('jsdomError',()=>{});const d=new JSDOM(html,{url:'http://tauri.localhost/connect.html',runScripts:'outside-only',virtualConsole:vc}),w=d.window;
 Object.assign(w,{Headers,Request,Response,AbortController,ReadableStream,TextEncoder,Uint8Array});let posts=[],gets=[],copied='',logs=[];const secret='wsm_ak_'+ 'a'.repeat(64),token='test-token-private';
 w.console={time(){},timeEnd(){},info(...a){logs.push(a)},error(...a){logs.push(a)}};
 Object.defineProperty(w.navigator,'clipboard',{value:{writeText:async s=>{copied=s}}});w.__TAURI_INTERNALS__={invoke:async()=>{throw Error('unexpected')}};
 const send=(name,works)=>async(url,init)=>{assert.equal(init.credentials,'omit');if(init.method==='GET'){gets.push(name);assert.equal(init.body,undefined);if(!works)throw Error(secret);return new Response(JSON.stringify({namespace:'wsm/v1',routes:{}}));}
  posts.push(name);assert.equal(name,expected);assert.equal(JSON.parse(init.body).access_key,secret);assert.equal(init.redirect,name==='webview'?'error':'manual');if(name==='native')assert.equal(init.maxRedirections,0);return new Response(JSON.stringify({token,refresh_token:token,signing_key:'',login_required:true,device_id:0}));};
 w.fetch=send('webview',webOk);w.eval(bundle);w.WsmNativeFetch=send('native',nativeOk);
 w.eval([...w.document.querySelectorAll('script:not([src])')].map(x=>x.textContent).find(x=>x.includes('function requestJson')));
 assert(w.WsmTransportMatrix);w.document.querySelector('#wsm-site').value='rointansupplement.ir/wsm-connect';w.document.querySelector('#wsm-key').value=secret;
 const form=w.document.querySelector('#wsm-connect-form'),button=w.document.querySelector('#wsm-connect');const submit=()=>form.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));submit();submit();
 const end=Date.now()+2000;while(button.disabled){if(Date.now()>end)throw Error('timeout');await new Promise(r=>setTimeout(r,5))}
 assert.deepEqual(gets,['webview','native']);assert.deepEqual(posts,expected?[expected]:[]);
 const view=w.document.querySelector('#wsm-transport-results').textContent;assert(view.includes('WebView API:'));assert(view.includes('Native API:'));assert(view.includes('Transport: '+(expected||'none')));
 if(!expected)assert(w.document.querySelector('#wsm-status').textContent.includes('BOTH_TRANSPORTS_FAILED'));
 w.document.querySelector('#wsm-copy-report').click();await new Promise(r=>setTimeout(r,0));assert(copied);const report=JSON.parse(copied);assert.equal(report.public_preflight,expected?'PASS':'FAIL');assert.equal(report.transport,expected||'none');assert.match(report.request_id,/^[a-f0-9]{32}$/);assert.equal(report.network_dispatch_confirmed,!!expected);assert.equal(report.response_received,!!expected);
 for(const value of [secret,token]){assert(!copied.includes(value));assert(!view.includes(value));assert(!JSON.stringify(logs).includes(value));}d.window.close();
}
(async()=>{await run(true,true,'native');await run(true,false,'webview');await run(false,true,'native');await run(false,false,null)})().catch(e=>{console.error(e);process.exit(1)});
'''
        dist=self.copy/'wsm-app/dist'
        p=subprocess.run(['node','-e',script,str(dist/'connect.html'),str(dist/'personal-connection-bundle.js'),TEST_DEPS],capture_output=True,text=True,timeout=15)
        self.assertEqual(p.returncode,0,p.stderr)

    def test_handshake_contract_key_validation_and_safe_http_error(self):
        script = r'''
const fs=require('fs'),assert=require('node:assert/strict'),{JSDOM,VirtualConsole}=require(process.argv[3]+'/jsdom');
const vc=new VirtualConsole();vc.on('jsdomError',()=>{});const d=new JSDOM(fs.readFileSync(process.argv[1],'utf8'),{url:'http://tauri.localhost/connect.html',runScripts:'outside-only',virtualConsole:vc}),w=d.window;
Object.assign(w,{Headers,Request,Response,AbortController,ReadableStream,TextEncoder,Uint8Array});const key='wsm_ak_'+'b'.repeat(64),leak='unit-body-private';let gets=0,posts=0,copied='',logs=[];
w.console={time(){},timeEnd(){},info(...a){logs.push(a)},error(...a){logs.push(a)}};Object.defineProperty(w.navigator,'clipboard',{value:{writeText:async x=>{copied=x}}});
w.__TAURI_INTERNALS__={invoke:async()=>{throw Error('unexpected')}};w.fetch=async()=>{throw new TypeError('not available')};w.eval(fs.readFileSync(process.argv[2],'utf8'));
w.WsmNativeFetch=async(url,init)=>{assert.equal(init.credentials,'omit');if(init.method==='GET'){gets++;assert.equal(init.body,undefined);return new Response(JSON.stringify({namespace:'wsm/v1',routes:{}}))}
 posts++;assert.equal(url,'https://rointansupplement.ir/wp-json/wsm/v1/handshake');assert.equal(init.headers['Content-Type'],'application/json');assert.equal(init.maxRedirections,0);assert.equal(init.redirect,'manual');assert(!Object.keys(init.headers).some(x=>x.toLowerCase()==='origin'||x.toLowerCase()==='x-wsm-request-id'));
 const body=JSON.parse(init.body);assert.deepEqual(Object.keys(body).sort(),['access_key','app_version','client_id','device_name','os_version','platform'].sort());assert.equal(body.access_key,key);assert.equal(typeof body.access_key,'string');
 return new Response(JSON.stringify({code:'wsm_invalid_key',message:leak,data:{status:401}}),{status:401,headers:{'content-type':'application/json'}})};
w.eval([...w.document.querySelectorAll('script:not([src])')].map(x=>x.textContent).find(x=>x.includes('function requestJson')));w.document.querySelector('#wsm-site').value='https://rointansupplement.ir/wsm-connect';
const input=w.document.querySelector('#wsm-key'),form=w.document.querySelector('#wsm-connect-form'),button=w.document.querySelector('#wsm-connect');const submit=()=>form.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
(async()=>{for(const invalid of ['', 'bad-key', key.slice(0,12)+'\u200b'+key.slice(12)]){input.value=invalid;submit();assert.equal(gets,0);assert.equal(posts,0);assert(w.document.querySelector('#wsm-status').textContent.includes('قالب کلید'));}
 input.value='  '+key+'  ';submit();const end=Date.now()+2000;while(button.disabled){if(Date.now()>end)throw Error('timeout');await new Promise(r=>setTimeout(r,5))}assert.equal(gets,1);assert.equal(posts,1);
 const status=w.document.querySelector('#wsm-status').textContent;assert(status.includes('ACCESS_KEY_INVALID_REVOKED_OR_EXPIRED'));assert(status.includes('HTTP 401'));assert(status.includes('wsm_invalid_key'));assert(status.includes('شناسه محلی'));
 w.document.querySelector('#wsm-copy-report').click();await new Promise(r=>setTimeout(r,0));const h=JSON.parse(copied);assert.equal(h.wp_error_code,'wsm_invalid_key');assert.equal(h.http_status,401);assert.equal(h.public_preflight,'PASS');assert.equal(h.handshake,'FAIL');assert.equal(h.network_dispatch_confirmed,true);assert.match(h.request_id,/^[a-f0-9]{32}$/);
 for(const x of [key,leak]){assert(!copied.includes(x));assert(!status.includes(x));assert(!JSON.stringify(logs).includes(x))}d.window.close()})().catch(e=>{console.error(e);d.window.close();process.exit(1)});
'''
        dist=self.copy/'wsm-app/dist'
        p=subprocess.run(['node','-e',script,str(dist/'connect.html'),str(dist/'personal-connection-bundle.js'),TEST_DEPS],capture_output=True,text=True,timeout=15)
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
 const key='wsm_ak_'+ 'a'.repeat(64),token='fixture-token-only',refresh='fixture-refresh-only',sign='fixture-sign-only';
 const logs=[];w.console={time(){},timeEnd(){},info(...a){logs.push(a)},error(...a){logs.push(a)}};
 let calls=0,reads=0,kind='';
 const response={token,refresh_token:refresh,signing_key:pending?'':sign,device_id:pending?0:7,store_name:'fixture',login_required:pending,role:'custom'};
 w.fetch=()=>{throw Error('browser fallback forbidden')};
 w.__TAURI_INTERNALS__={invoke:async(cmd,args,opts)=>{
  if(cmd==='plugin:http|fetch'){
   const c=JSON.parse(decodeURIComponent(opts.headers['client-config'])); kind=c.method; reads=0;
   assert.equal(c.maxRedirections,0);assert.equal(new URL(c.url).hostname,'rointansupplement.ir');
   if(kind==='POST'){calls++;const body=JSON.parse(new TextDecoder().decode(args));assert.equal(body.access_key,key);assert.match(body.client_id,/^[A-Za-z0-9_-]{20,128}$/);}else{assert.equal(kind,'GET');assert.equal(args.length,0)}return 10;
  }
  if(cmd==='plugin:http|fetch_send')return {status:200,statusText:'OK',url:'https://rointansupplement.ir/wp-json/wsm/v1/handshake',headers:[['content-type','application/json']],rid:11};
  if(cmd==='plugin:http|fetch_read_body')return reads++?[1]:[...new TextEncoder().encode(JSON.stringify(kind==='GET'?{namespace:'wsm/v1',routes:{}}:response)),0];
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
