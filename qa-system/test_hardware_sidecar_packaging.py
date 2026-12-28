"""Isolated test of sidecar packaging inputs (fixture bytes are test-only)."""
import json
import os
import shutil
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import personal_build_engine as engine


class SidecarPackaging(unittest.TestCase):
    def test_sidecar_copied_to_isolated_tauri_input(self):
        with tempfile.TemporaryDirectory(prefix='wsm-sidecar-test-') as folder:
            root = Path(folder)
            source = Path(__file__).resolve().parents[1] / 'source68/wp-store-manager'
            copy = root / 'copy'
            shutil.copytree(source, copy)
            sidecar = root / 'sidecar.exe'
            sidecar.write_bytes(b'test-only sidecar bytes')
            build = engine.Engine(source, copy, root / 'evidence', connection_overlay_modules=root)
            with patch.dict(os.environ, {'WSM_SIDECAR_PATH': str(sidecar)}):
                result = build.state_prepare_config()
            self.assertEqual(result['status'], engine.PASS)
            target = copy / 'src-tauri/binaries/wsm-local-bridge-x86_64-pc-windows-msvc.exe'
            self.assertEqual(target.read_bytes(), sidecar.read_bytes())
            self.assertEqual(build.artifacts['sidecar_sha256'], engine.sha256_file(sidecar))
            cfg = json.loads((copy / 'src-tauri/tauri.conf.json').read_text(encoding='utf8'))
            self.assertEqual(cfg['bundle']['externalBin'], ['binaries/wsm-local-bridge'])

    def test_empty_sidecar_blocks(self):
        with tempfile.TemporaryDirectory(prefix='wsm-sidecar-test-') as folder:
            root = Path(folder)
            source = Path(__file__).resolve().parents[1] / 'source68/wp-store-manager'
            copy = root / 'copy'
            shutil.copytree(source, copy)
            sidecar = root / 'empty.exe'
            sidecar.touch()
            build = engine.Engine(source, copy, root / 'evidence', connection_overlay_modules=root)
            with patch.dict(os.environ, {'WSM_SIDECAR_PATH': str(sidecar)}):
                result = build.state_prepare_config()
            self.assertEqual(result['status'], engine.BLOCKED)
            self.assertEqual(result['problem'], 'WINDOWS_SIDECAR_MISSING')


if __name__ == '__main__':
    unittest.main()
