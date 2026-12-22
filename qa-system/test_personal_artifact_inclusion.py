"""Test-only simulation of the exact staged Actions artifact glob.

Set WSM_ACTIONS_GLOB_MODULES to a test-only node_modules containing
@actions/glob. This does not run GitHub Actions or build an executable.
"""
from __future__ import annotations

import json
import os
import subprocess
import tempfile
import unittest
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parents[1]
MODULES = os.environ.get('WSM_ACTIONS_GLOB_MODULES')


class ArtifactInclusionTests(unittest.TestCase):
    def test_failed_run_evidence_glob_includes_connection_exe(self):
        self.assertTrue(MODULES, 'WSM_ACTIONS_GLOB_MODULES is required; test must not silently skip')
        workflow = yaml.safe_load((ROOT/'.github/workflows/r26-windows-preflight.yml').read_text(encoding='utf-8'))
        steps = workflow['jobs']['personal-build']['steps']
        upload = next(step for step in steps if step.get('name') == 'Upload personal build evidence')
        self.assertEqual(upload.get('if'), 'always()')
        self.assertEqual(upload['with']['name'], 'wp-store-manager-personal-connection-diagnostic')
        patterns = upload['with']['path']
        self.assertNotIn('!personal-build-evidence/*.exe', patterns)
        self.assertNotIn('!personal-build-evidence/**/*.exe', patterns)
        with tempfile.TemporaryDirectory(prefix='wsm-artifact-glob-') as folder:
            work = Path(folder)
            evidence = work/'personal-build-evidence'
            evidence.mkdir()
            exe = evidence/'WP-Store-Manager-Personal-Connection-Diagnostic-Unsigned-Setup.exe'
            exe.write_bytes(b'test-only-not-an-executable')
            (evidence/'install-wrapper.json').write_text('{"status":"failed-test-only"}', encoding='utf-8')
            js = """const glob=require(process.argv[1]+'/@actions/glob');
(async()=>{const g=await glob.create(process.argv[2]);const files=await g.glob();console.log(JSON.stringify(files));})().catch(e=>{console.error(e);process.exit(1)});"""
            result = subprocess.run(['node', '-e', js, MODULES, patterns], cwd=work,
                                    capture_output=True, text=True, timeout=20)
            self.assertEqual(result.returncode, 0, result.stderr)
            files = json.loads(result.stdout.strip().splitlines()[-1])
            self.assertIn(str(exe), files)
            self.assertIn(str(evidence/'install-wrapper.json'), files)


if __name__ == '__main__':
    unittest.main()
