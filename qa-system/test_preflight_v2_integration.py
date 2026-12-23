import os, shutil, subprocess, sys, tempfile, unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parent))
import personal_connection_overlay as overlay

class PreflightIntegration(unittest.TestCase):
    def test_real_handler(self):
        with tempfile.TemporaryDirectory(prefix='wsm-v2-handler-') as folder:
            p=Path(folder)/'source';shutil.copytree(overlay.PROTECTED,p)
            overlay.overlay(p,Path(os.environ['WSM_OVERLAY_NODE_MODULES']))
            d=p/'wsm-app/dist'
            r=subprocess.run(['node',str(Path(__file__).with_suffix('.js')),str(d/'connect.html'),str(d/'personal-connection-bundle.js'),os.environ['WSM_TEST_JSDOM_NODE_MODULES']],capture_output=True,text=True,timeout=35)
            self.assertEqual(r.returncode,0,r.stdout+'\n'+r.stderr)
