"""Offline synthetic inclusion check for the personal evidence directory.

This tests the simple directory path contract, not the full @actions/glob engine.
No installer executable or network is used.
"""
import re
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]

class ArtifactInclusionOffline(unittest.TestCase):
    def test_always_upload_includes_synthetic_installer_and_failure_report(self):
        text=(ROOT/'.github/workflows/r26-windows-preflight.yml').read_text(encoding='utf-8')
        job=text.split('\n  personal-build:\n',1)[1]
        match=re.search(r'^      - name: Upload personal build evidence\n(.*?)(?=^      - |\Z)',job,re.M|re.S)
        self.assertIsNotNone(match)
        step=match.group(1)
        self.assertRegex(step,r'(?m)^        if: always\(\)\s*$')
        self.assertIn('name: wp-store-manager-personal-handshake-diagnostic',step)
        self.assertRegex(step,r'(?m)^            personal-build-evidence/\s*$')
        self.assertNotRegex(step,r'(?m)^\s*!.*(?:exe|personal-build-evidence)')
        with tempfile.TemporaryDirectory(prefix='wsm-artifact-inclusion-') as folder:
            root=Path(folder)/'personal-build-evidence';root.mkdir()
            installer=root/'synthetic-installer.exe';installer.write_bytes(b'test-only-not-an-executable')
            report=root/'connection-overlay-failure.json';report.write_text('{"category":"TEST_ONLY"}')
            files={p.relative_to(root).as_posix() for p in root.rglob('*') if p.is_file()}
            self.assertEqual(files,{'synthetic-installer.exe','connection-overlay-failure.json'})

if __name__=='__main__':unittest.main()
