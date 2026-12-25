"""Offline, deterministic evidence and CLI-selection tests; no network or build."""
import json
import os
import shutil
from pathlib import PureWindowsPath
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

import personal_connection_overlay as overlay
import personal_build_engine as engine
from overlay_failure_evidence import OverlayObserver, SAFE_CODES, STAGES, failure_evidence, EvidenceWriteError

class EvidenceTests(unittest.TestCase):
    def test_each_stage_and_code_is_preserved_without_exception_text(self):
        with tempfile.TemporaryDirectory() as folder:
            obs=OverlayObserver(folder)
            for stage in STAGES:
                obs.set_stage(stage)
                for code in SAFE_CODES:
                    try: overlay.replace_once('', 'absent', 'x', code)
                    except ValueError as exc:
                        data=failure_evidence(exc,obs,folder,folder,folder,lambda p:{},lambda p:'0'*64)
                    self.assertEqual(data['safe_exception_message'],code)
                    self.assertEqual(data['overlay_stage'],stage)
                    self.assertEqual(data['source_file'],'qa-system/personal_connection_overlay.py')
                    self.assertIsInstance(data['source_line'],int)
            self.assertEqual(json.loads((Path(folder)/'overlay-stage.json').read_text())['overlay_stage'], STAGES[-1])

    def test_canary_redacted_and_process_exit_code_recorded(self):
        with tempfile.TemporaryDirectory() as folder:
            obs=OverlayObserver(folder)
            obs.set_stage(STAGES[11])
            canary='CANARY_SECRET_'+'DO_NOT_PERSIST_74D1'
            try:
                overlay.run_overlay_process(obs,'ESBUILD_BUNDLE',[sys.executable,'-c',
                    'import sys; print(sys.argv[1]); print(sys.argv[1],file=sys.stderr); sys.exit(17)',canary],sys.executable)
            except subprocess.CalledProcessError as exc:
                data=failure_evidence(exc,obs,folder,folder,folder,lambda p:{},lambda p:'0'*64)
            self.assertEqual(data['safe_exception_message'],'ESBUILD_BUNDLE_FAILURE')
            self.assertEqual(data['subprocess']['exit_code'],17)
            self.assertTrue(data['subprocess']['executable_exists'])
            for file in Path(folder).iterdir(): self.assertNotIn(canary,file.read_text())
            self.assertNotIn(canary,json.dumps(data))

    def test_untrusted_evidence_exception_code_is_redacted(self):
        observer=OverlayObserver();observer.set_stage(STAGES[3]);secret='CNY'+'_INVALID_CODE'
        try: raise EvidenceWriteError(secret)
        except EvidenceWriteError as exc:
            result=failure_evidence(exc,observer,Path('/'),Path('/'),Path('/'),lambda _: {},lambda _: '0'*64)
        self.assertEqual(result['safe_exception_message'],STAGES[3]+'_FAILURE')
        self.assertNotIn(secret,json.dumps(result))

    def test_missing_executable_is_recorded(self):
        with tempfile.TemporaryDirectory() as folder:
            obs=OverlayObserver(folder)
            with self.assertRaises(FileNotFoundError):
                overlay.run_overlay_process(obs,'ASSET_AUDIT',[str(Path(folder)/'missing')],Path(folder)/'missing')
            self.assertFalse(obs.subprocesses[-1]['executable_exists'])
            self.assertIsNone(obs.subprocesses[-1]['exit_code'])

    def test_windows_selection_ignores_cmd_and_linux_binary(self):
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder); (root/'esbuild/bin').mkdir(parents=True)
            (root/'esbuild/bin/esbuild').write_bytes(b'\x7fELF')
            (root/'esbuild/bin/esbuild.cmd').write_text('ignored')
            with self.assertRaisesRegex(ValueError,'ESBUILD_EXECUTABLE_MISSING'):
                overlay.choose_esbuild(root,'win32')
            (root/'esbuild/bin/esbuild').write_text('#!/usr/bin/env node\n')
            node=root/'node.exe';node.write_bytes(b'MZ')
            cmd,entry=overlay.choose_esbuild(root,'win32',machine='x64',node_executable=node)
            self.assertEqual(cmd[0],str(node));self.assertEqual(cmd[1],str(entry))
            (root/'esbuild/bin/esbuild').write_bytes(b'\x7fELF')
            exe=root/'@esbuild/win32-x64/esbuild.exe';exe.parent.mkdir(parents=True);exe.write_bytes(b'MZ')
            self.assertEqual(overlay.choose_esbuild(root,'win32',machine='x64')[0],[str(exe)])

class RealOverlayTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.modules=Path(os.environ['WSM_OVERLAY_NODE_MODULES']).resolve()

    def test_real_overlay_and_integrity(self):
        source=overlay.PROTECTED
        before=engine.aggregate(engine.manifest(source))
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder); build=engine.Engine(source,root/'copy',root/'evidence',connection_overlay_modules=self.modules)
            result=build.state_copy_source(); self.assertEqual(result['status'],engine.PASS, result.get('problem'))
            stage=json.loads((root/'evidence/overlay-stage.json').read_text())
            self.assertEqual(stage['history'],list(STAGES))
            processes=json.loads((root/'evidence/overlay-subprocess-evidence.json').read_text())['subprocesses']
            self.assertEqual([p['command_category'] for p in processes],['ESBUILD_VERSION','ESBUILD_BUNDLE','ASSET_AUDIT'])
            self.assertTrue(all(p['exit_code']==0 for p in processes))
            self.assertGreater((root/'copy/wsm-app/dist/personal-connection-bundle.js').stat().st_size,1000)
            self.assertEqual(overlay.verify_experimental_overlay(root/'copy'),result['evidence']['connection_overlay']['audited_hashes'])
            permission=(root/'copy/src-tauri/permissions/wsm-rust-native.toml').read_bytes()
            self.assertNotIn(b'\r',permission)
        self.assertEqual(engine.aggregate(engine.manifest(source)),before)
        self.assertEqual(before,engine.CANONICAL_SOURCE_HASH)

    def test_inject_each_actual_stage(self):
        class Injector(OverlayObserver):
            def set_stage(self, stage):
                super().set_stage(stage)
                if getattr(self,'target',None)==stage: raise ValueError('test injected failure')
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder)
            for number,stage in enumerate(STAGES):
                copy=root/str(number);shutil.copytree(overlay.PROTECTED,copy)
                observer=Injector(); observer.target=stage
                try: overlay.overlay(copy,self.modules,observer)
                except ValueError as exc:
                    data=failure_evidence(exc,observer,copy,overlay.PROTECTED,self.modules,engine.manifest,engine.aggregate)
                else: self.fail('stage did not fail: '+stage)
                self.assertEqual(data['overlay_stage'],stage)
                self.assertEqual(data['safe_exception_message'],stage+'_FAILURE')
                self.assertEqual(data['source_file'],'qa-system/personal_connection_overlay.py')
                self.assertIsInstance(data['source_line'],int)

    def test_readonly_destination_and_sensitive_path(self):
        canary='CNY'+'_PATH_83FA'
        with tempfile.TemporaryDirectory(prefix=canary) as folder:
            root=Path(folder);readonly=root/'readonly';readonly.mkdir();readonly.chmod(0o555)
            try:
                build=engine.Engine(overlay.PROTECTED,readonly/'copy',root/'evidence',connection_overlay_modules=self.modules)
                result=build.state_copy_source()
                self.assertEqual(result['status'],engine.BLOCKED)
                evidence=json.loads((root/'evidence/connection-overlay-failure.json').read_text())
                self.assertEqual(evidence['exception_type'],'PermissionError')
                self.assertTrue(evidence['source_line'])
                self.assertNotIn(canary,json.dumps(result))
                for item in (root/'evidence').rglob('*'):
                    if item.is_file(): self.assertNotIn(canary,item.read_text())
            finally: readonly.chmod(0o755)

    def test_canary_exception_path_environment_and_streams(self):
        tokens=['CNY'+'_EXCEPTION_21','CNY'+'_PATH_22','CNY'+'_OUT_23','CNY'+'_ERR_24','CNY'+'_ENV_25']
        with tempfile.TemporaryDirectory(prefix=tokens[1]) as folder:
            root=Path(folder); obs=OverlayObserver(root);obs.set_stage(STAGES[11])
            env=dict(os.environ);env['WSM_TEST_CANARY']=tokens[4]
            try:
                overlay.run_overlay_process(obs,'ESBUILD_BUNDLE',[sys.executable,'-c',
                    'import os,sys;print(sys.argv[1]);print(sys.argv[2],file=sys.stderr);print(os.environ["WSM_TEST_CANARY"]);sys.exit(7)',tokens[2],tokens[3]],sys.executable,env=env)
            except subprocess.CalledProcessError as exc:
                process_data=failure_evidence(exc,obs,root,root,root,lambda p:{},lambda p:'0'*64)
            try: overlay.replace_once('',tokens[0], 'x',tokens[0])
            except ValueError as exc:
                exception_data=failure_evidence(exc,obs,root,root,root,lambda p:{},lambda p:'0'*64)
            (root/'report.json').write_text(json.dumps([process_data,exception_data]))
            for item in root.iterdir():
                if item.is_file():
                    text=item.read_text()
                    for token in tokens:self.assertNotIn(token,text)
            self.assertEqual(process_data['subprocess']['exit_code'],7)
            self.assertEqual(exception_data['safe_exception_message'],STAGES[11]+'_FAILURE')

    def test_capability_bom_json_order_and_permission_crlf(self):
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder);build=engine.Engine(overlay.PROTECTED,root/'copy',root/'evidence',connection_overlay_modules=self.modules)
            self.assertEqual(build.state_copy_source()['status'],engine.PASS)
            cap=root/'copy/src-tauri/capabilities/default.json'
            data=json.loads(cap.read_text(encoding='utf-8-sig'))
            cap.write_bytes(b'\xef\xbb\xbf'+json.dumps(data,sort_keys=True,indent=2).replace('\n','\r\n').encode())
            perm=root/'copy/src-tauri/permissions/wsm-rust-native.toml'
            perm.write_bytes(perm.read_bytes().replace(b'\n',b'\r\n'))
            self.assertTrue(overlay.verify_experimental_overlay(root/'copy'))

    def test_windows_pure_path_and_local_resolve(self):
        self.assertEqual(PureWindowsPath('C:\\WORK\\Source'),PureWindowsPath('c:/work/source'))
        self.assertTrue(PureWindowsPath('C:\\work\\source\\file').is_relative_to(PureWindowsPath('c:/WORK/source')))
        self.assertFalse(PureWindowsPath('D:\\work\\source').is_relative_to(PureWindowsPath('C:/work/source')))
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder).resolve(); (root/'sub').mkdir();self.assertTrue((root/'sub'/'..').resolve().is_relative_to(root))
            self.assertFalse(root.parent.is_relative_to(root))

if __name__ == '__main__': unittest.main()
