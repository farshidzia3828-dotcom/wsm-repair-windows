"""Local fault injection into real overlay operations; no network or build tools required."""
import contextlib
import io
import json
import os
import shutil
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import overlay_failure_evidence as evidence
import personal_build_engine as engine
import personal_connection_overlay as overlay

SECRET = ''.join(('TRACE', '_SECRET'))

# A disposable layout only advertises versions; it is never used for integration.
def dependency_layout(root):
    for name, version in (('@tauri-apps/plugin-http','2.10.0'),('@tauri-apps/api','2.13.0'),('esbuild','0.25.12')):
        p=root/name/'package.json';p.parent.mkdir(parents=True,exist_ok=True);p.write_text(json.dumps({'version':version}))

class OperationalTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.modules=Path(os.environ['WSM_OVERLAY_NODE_MODULES']).resolve()

    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory(prefix='overlay-operation-');self.addCleanup(self.tmp.cleanup)
        self.root=Path(self.tmp.name)
        self.build=engine.Engine(overlay.PROTECTED,self.root/'copy',self.root/'evidence',connection_overlay_modules=self.modules)

    def run_failure(self, expected_stage, expected_code=None):
        with contextlib.redirect_stderr(io.StringIO()) as stderr:
            result=self.build.state_copy_source()
        self.assertEqual(result['status'],engine.BLOCKED)
        if result['evidence']['failure_report']=='sibling-fallback':
            report=self.root/'connection-overlay-failure-fallback.json'
        else: report=self.root/'evidence/connection-overlay-failure.json'
        data=json.loads(report.read_text())
        self.assertEqual(data['overlay_stage'],expected_stage)
        self.assertEqual(data['safe_exception_message'],expected_code or expected_stage+'_FAILURE')
        self.assertTrue(data['source_file'].startswith('qa-system/'))
        self.assertGreater(data['source_line'],0)
        self.assertNotEqual(data['safe_exception_message'],'ValueError')
        self.assertLess(len(json.dumps(data)),12000)
        self.assertNotIn(SECRET,json.dumps(data)+json.dumps(result)+stderr.getvalue())
        return data,result,stderr.getvalue()

    def test_source_nested_destination_is_rejected_before_any_write(self):
        destination=overlay.PROTECTED/'isolated-must-not-be-created'
        self.assertFalse(destination.exists())
        build=engine.Engine(overlay.PROTECTED,destination,self.root/'other-evidence',connection_overlay_modules=self.modules)
        result=build.state_copy_source()
        self.assertEqual(result['status'],engine.BLOCKED)
        details=json.loads((self.root/'other-evidence/connection-overlay-failure.json').read_text())
        self.assertEqual(details['safe_exception_message'],'SOURCE_ISOLATION_FAILURE')
        self.assertEqual(details['overlay_stage'],'O00_START');self.assertFalse(destination.exists())

    def test_copy_failure(self):
        with patch.object(shutil,'copytree',side_effect=PermissionError(SECRET)):
            self.run_failure('O00_START')

    def test_file_read_failure(self):
        original=Path.read_text
        def read(p,*a,**kw):
            if p == self.root/'copy/src-tauri/Cargo.toml': raise OSError(SECRET)
            return original(p,*a,**kw)
        with patch.object(Path,'read_text',read): self.run_failure('O04_CARGO_PATCHED')

    def test_rust_file_write_failure(self):
        original=Path.write_bytes
        def write(p,*a,**kw):
            if p == self.root/'copy/src-tauri/src/wsm_rust_native.rs': raise PermissionError(SECRET)
            return original(p,*a,**kw)
        with patch.object(Path,'write_bytes',write): self.run_failure('O08_RUST_SOURCE_WRITTEN')

    def test_mkdir_failure(self):
        original=Path.mkdir
        def mkdir(p,*a,**kw):
            if p == self.root/'copy/src-tauri/permissions': raise PermissionError(SECRET)
            return original(p,*a,**kw)
        with patch.object(Path,'mkdir',mkdir): self.run_failure('O10_PERMISSIONS_WRITTEN')

    def test_json_parse_failure_contains_canary(self):
        original=Path.read_text
        def read(p,*a,**kw):
            if p == self.root/'copy/src-tauri/tauri.conf.json': return '{"'+SECRET+'":'
            return original(p,*a,**kw)
        with patch.object(Path,'read_text',read): self.run_failure('O06_CONFIG_PATCHED')

    def test_json_write_failure(self):
        original=Path.write_text
        def write(p,*a,**kw):
            if p == self.root/'copy/src-tauri/tauri.conf.json': raise OSError(SECRET)
            return original(p,*a,**kw)
        with patch.object(Path,'write_text',write): self.run_failure('O11_BUNDLE_CREATED')

    def test_toml_parse_failure_contains_canary(self):
        original=Path.read_text
        def read(p,*a,**kw):
            if p == self.root/'copy/src-tauri/Cargo.toml' and kw.get('encoding')=='utf-8': return SECRET+' = ['
            return original(p,*a,**kw)
        with patch.object(Path,'read_text',read): self.run_failure('O13_OVERLAY_VERIFY_PASS')

    def test_toml_anchor_missing(self):
        original=Path.read_text
        def read(p,*a,**kw):
            if p == self.root/'copy/src-tauri/Cargo.toml': return SECRET
            return original(p,*a,**kw)
        with patch.object(Path,'read_text',read): self.run_failure('O04_CARGO_PATCHED','CARGO_ANCHOR_MISSING')

    def test_toml_write_failure(self):
        original=Path.write_text
        def write(p,*a,**kw):
            if p == self.root/'copy/src-tauri/permissions/wsm-rust-native.toml': raise PermissionError(SECRET)
            return original(p,*a,**kw)
        with patch.object(Path,'write_text',write): self.run_failure('O10_PERMISSIONS_WRITTEN')

    def test_dependency_discovery_and_executable_missing(self):
        empty=self.root/'deps';empty.mkdir();self.build.connection_overlay_modules=empty
        self.run_failure('O02_DEPENDENCIES_VALIDATED')
        shutil.rmtree(self.root/'copy');shutil.rmtree(self.root/'evidence');(self.root/'evidence').mkdir()
        dependency_layout(empty)
        self.run_failure('O03_ESBUILD_VALIDATED','ESBUILD_EXECUTABLE_MISSING')

    def test_bundle_output_missing_and_malformed(self):
        original=overlay.run_overlay_process
        for malformed in (False,True):
            def process(obs,cat,cmd,entry,**kw):
                if cat!='ESBUILD_BUNDLE':return original(obs,cat,cmd,entry,**kw)
                obs.record_process(cat,True,True,0,None,None)
                if malformed: Path(next(x[10:] for x in cmd if x.startswith('--outfile='))).write_bytes(b'\xff'+SECRET.encode())
                return subprocess.CompletedProcess('<redacted>',0,'','')
            with patch.object(overlay,'run_overlay_process',process):
                self.run_failure('O13_OVERLAY_VERIFY_PASS' if malformed else 'O11_BUNDLE_CREATED')
            if not malformed:
                shutil.rmtree(self.root/'copy');shutil.rmtree(self.root/'evidence');(self.root/'evidence').mkdir()

    def test_asset_audit_nonzero(self):
        original=overlay.run_overlay_process
        def process(obs,cat,cmd,entry,**kw):
            if cat!='ASSET_AUDIT':return original(obs,cat,cmd,entry,**kw)
            obs.record_process(cat,True,True,23,SECRET,SECRET)
            raise subprocess.CalledProcessError(23,SECRET)
        with patch.object(overlay,'run_overlay_process',process):
            data,_,_=self.run_failure('O12_ASSET_AUDIT_PASS','ASSET_PREPARATION_FAILURE')
            self.assertEqual(data['subprocess']['exit_code'],23)

    def test_final_verification(self):
        with patch.object(overlay,'verify_experimental_overlay',side_effect=ValueError('NATIVE_SOURCE_MISMATCH')):
            self.run_failure('O13_OVERLAY_VERIFY_PASS','NATIVE_SOURCE_MISMATCH')

    def test_breadcrumb_write_failure_has_fallback(self):
        original=Path.write_text
        def write(p,*a,**kw):
            if p.name=='overlay-stage.json': raise PermissionError(SECRET)
            return original(p,*a,**kw)
        with patch.object(Path,'write_text',write):
            data,result,stderr=self.run_failure('O00_START','BREADCRUMB_WRITE_FAILURE')
            self.assertTrue(data['evidence_write_failure']);self.assertEqual(result['evidence']['failure_report'],'sibling-fallback')
            self.assertIn('OVERLAY_FAILURE_EVIDENCE',stderr)

    def test_evidence_write_failure_has_fallback(self):
        original=Path.write_text
        def write(p,*a,**kw):
            if p.name=='connection-overlay.json': raise PermissionError(SECRET)
            return original(p,*a,**kw)
        with patch.object(Path,'write_text',write):
            data,result,_=self.run_failure('O14_COMPLETE','OVERLAY_EVIDENCE_WRITE_FAILURE')
            self.assertTrue(data['evidence_write_failure']);self.assertEqual(result['evidence']['failure_report'],'sibling-fallback')

    def test_empty_bundler_version_output(self):
        original=overlay.run_overlay_process
        def process(obs,cat,cmd,entry,**kw):
            if cat=='ESBUILD_VERSION':return original(obs,cat,[sys.executable,'-c','pass'],Path(sys.executable))
            return original(obs,cat,cmd,entry,**kw)
        with patch.object(overlay,'run_overlay_process',process):
            data,_,_=self.run_failure('O03_ESBUILD_VALIDATED','ESBUILD_VERSION_MISMATCH')
            self.assertEqual(data['subprocess']['stdout_sanitized'],'EMPTY')
            self.assertEqual(data['subprocess']['stderr_sanitized'],'EMPTY')

    def test_driver_report_write_failure_has_fallback(self):
        empty=self.root/'deps';empty.mkdir();self.build.connection_overlay_modules=empty
        original=Path.write_text
        def write(p,*a,**kw):
            if p.name=='personal-build-engine-report.md':raise PermissionError(SECRET)
            return original(p,*a,**kw)
        with patch.object(Path,'write_text',write),contextlib.redirect_stderr(io.StringIO()) as out:
            result=self.build.run()
        self.assertEqual(result['status'],engine.BLOCKED)
        data=json.loads((self.root/'connection-overlay-failure-fallback.json').read_text())
        self.assertEqual(data['safe_exception_message'],'OVERLAY_EVIDENCE_WRITE_FAILURE')
        self.assertTrue(data['source_file'].startswith('qa-system/'));self.assertGreater(data['source_line'],0)
        self.assertNotIn(SECRET,json.dumps(data)+out.getvalue())

    def test_driver_breadcrumb_fallback_stops_without_rewriting(self):
        original=Path.write_text
        def write(p,*a,**kw):
            if p.name=='overlay-stage.json':raise PermissionError(SECRET)
            return original(p,*a,**kw)
        with patch.object(Path,'write_text',write),contextlib.redirect_stderr(io.StringIO()) as out:
            result=self.build.run()
        self.assertEqual(result['status'],engine.BLOCKED)
        data=json.loads((self.root/'connection-overlay-failure-fallback.json').read_text())
        self.assertEqual(data['safe_exception_message'],'BREADCRUMB_WRITE_FAILURE')
        self.assertNotIn(SECRET,json.dumps(data)+out.getvalue())

    def test_initial_evidence_mkdir_failure_is_safe(self):
        original=Path.mkdir
        def mkdir(p,*a,**kw):
            if p==self.root/'unavailable':raise PermissionError(SECRET)
            return original(p,*a,**kw)
        with patch.object(Path,'mkdir',mkdir):
            build=engine.Engine(overlay.PROTECTED,self.root/'copy2',self.root/'unavailable',connection_overlay_modules=self.modules)
        with contextlib.redirect_stderr(io.StringIO()) as out:
            result=build.run()
        self.assertEqual(result['status'],engine.BLOCKED)
        data=json.loads((self.root/'connection-overlay-failure-fallback.json').read_text())
        self.assertEqual(data['overlay_stage'],'O00_START')
        self.assertEqual(data['safe_exception_message'],'OVERLAY_EVIDENCE_WRITE_FAILURE')
        self.assertGreater(data['source_line'],0);self.assertNotIn(SECRET,json.dumps(data)+out.getvalue())

    def test_primary_failure_report_write_falls_back(self):
        empty=self.root/'deps';empty.mkdir();self.build.connection_overlay_modules=empty
        original=Path.write_text
        def write(p,*a,**kw):
            if p.name=='connection-overlay-failure.json':raise PermissionError(SECRET)
            return original(p,*a,**kw)
        with patch.object(Path,'write_text',write):
            data,result,_=self.run_failure('O02_DEPENDENCIES_VALIDATED')
            self.assertTrue(data['evidence_write_failure']);self.assertEqual(result['evidence']['failure_report'],'sibling-fallback')

    def test_subprocess_evidence_write_failure_falls_back(self):
        original=Path.write_text
        def write(p,*a,**kw):
            if p.name=='overlay-subprocess-evidence.json':raise PermissionError(SECRET)
            return original(p,*a,**kw)
        with patch.object(Path,'write_text',write):
            data,result,_=self.run_failure('O03_ESBUILD_VALIDATED','SUBPROCESS_EVIDENCE_WRITE_FAILURE')
            self.assertTrue(data['evidence_write_failure']);self.assertEqual(result['evidence']['failure_report'],'sibling-fallback')

    def test_primary_and_fallback_write_failure_stderr_is_safe(self):
        original=Path.write_text
        def write(p,*a,**kw):
            if p.name in ('overlay-stage.json','connection-overlay-failure-fallback.json'): raise PermissionError(SECRET)
            return original(p,*a,**kw)
        with patch.object(Path,'write_text',write),contextlib.redirect_stderr(io.StringIO()) as out:
            result=self.build.state_copy_source()
        self.assertEqual(result['status'],engine.BLOCKED)
        self.assertEqual(result['evidence']['failure_report'],'stderr-only')
        self.assertIn('BREADCRUMB_WRITE_FAILURE',out.getvalue());self.assertNotIn(SECRET,out.getvalue())

class ProcessFaultTests(unittest.TestCase):
    def setUp(self):self.obs=evidence.OverlayObserver();self.obs.set_stage('O11_BUNDLE_CREATED')
    def test_spawn_failure(self):
        with self.assertRaises(FileNotFoundError) as c:overlay.run_overlay_process(self.obs,'ESBUILD_BUNDLE',['/path/not-present'],Path('/path/not-present'))
        self.assertEqual(evidence._message(c.exception,self.obs),'O11_BUNDLE_CREATED_FAILURE')
        self.assertFalse(self.obs.subprocesses[-1]['executable_exists'])
    def test_timeout(self):
        with self.assertRaises(subprocess.TimeoutExpired) as c:overlay.run_overlay_process(self.obs,'ESBUILD_BUNDLE',[sys.executable,'-c','import time;time.sleep(2)'],Path(sys.executable),timeout=.03)
        self.assertEqual(evidence._message(c.exception,self.obs),'O11_BUNDLE_CREATED_FAILURE')
        self.assertIsNone(self.obs.subprocesses[-1]['exit_code'])
    def test_spawn_timeout_and_nonzero_sanitized_locations(self):
        cases=[(['/does/not/exist'],{},'O11_BUNDLE_CREATED_FAILURE'),
               ([sys.executable,'-c','import time;time.sleep(2)'],{'timeout':.03},'O11_BUNDLE_CREATED_FAILURE'),
               ([sys.executable,'-c','import sys;print("x"*100000);sys.exit(8)'],{},'ESBUILD_BUNDLE_FAILURE')]
        for command,opts,expected in cases:
            observer=evidence.OverlayObserver();observer.set_stage('O11_BUNDLE_CREATED')
            try:overlay.run_overlay_process(observer,'ESBUILD_BUNDLE',command,Path(command[0]),**opts)
            except (OSError,subprocess.TimeoutExpired,subprocess.CalledProcessError) as exc:
                details=evidence.failure_evidence(exc,observer,Path('/'),Path('/'),Path('/'),lambda _: {},lambda _: '0'*64)
            else:self.fail('expected a process failure')
            self.assertEqual(details['safe_exception_message'],expected)
            self.assertEqual(details['overlay_stage'],'O11_BUNDLE_CREATED')
            self.assertEqual(details['source_file'],'qa-system/personal_connection_overlay.py')
            self.assertGreater(details['source_line'],0);self.assertLess(len(json.dumps(details)),8000)

    def test_nonzero_missing_and_invalid_utf8_streams(self):
        with self.assertRaises(subprocess.CalledProcessError) as c:
            overlay.run_overlay_process(self.obs,'ESBUILD_BUNDLE',[sys.executable,'-c','import sys;sys.stdout.buffer.write(bytes([255]));sys.exit(9)'],Path(sys.executable))
        self.assertEqual(evidence._message(c.exception,self.obs),'ESBUILD_BUNDLE_FAILURE')
        self.assertEqual(self.obs.subprocesses[-1]['stdout_sanitized'],'REDACTED')
        self.assertEqual(self.obs.subprocesses[-1]['stderr_sanitized'],'EMPTY')
        self.assertEqual(self.obs.subprocesses[-1]['exit_code'],9)

if __name__=='__main__':unittest.main()
