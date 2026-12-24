import os, shutil, subprocess, sys, tempfile, unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parent))
import personal_connection_overlay as overlay

class HandlerIntegration(unittest.TestCase):
    def test_handler_real_overlay(self):
        with tempfile.TemporaryDirectory(prefix='wsm-handler-check-') as d:
            p=Path(d)/'source';shutil.copytree(overlay.PROTECTED,p)
            overlay.overlay(p,Path(os.environ['WSM_OVERLAY_NODE_MODULES']))
            dist=p/'wsm-app/dist'
            result=subprocess.run(['node',str(Path(__file__).with_suffix('.js')),str(dist/'connect.html'),str(dist/'personal-connection-bundle.js'),os.environ['WSM_TEST_JSDOM_NODE_MODULES']],capture_output=True,text=True,timeout=25)
            self.assertEqual(result.returncode,0,result.stdout+'\n'+result.stderr)
