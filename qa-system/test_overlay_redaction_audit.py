"""Audit generated failure artifacts using deterministic, dynamically generated canaries."""
import contextlib
import hashlib
import io
import json
import os
import shutil
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import personal_build_engine as engine
import personal_connection_overlay as overlay


def token(label):
    return 'X' + hashlib.sha256(('declared-test-canary-'+label).encode()).hexdigest()[:28]

def scan(root, values):
    for path in root.rglob('*'):
        if path.is_file():
            data=path.read_bytes()
            for value in values:
                if value.encode() in data:
                    raise AssertionError('canary leaked into artifact: '+path.name)

class FullRedactionAudit(unittest.TestCase):
    @classmethod
    def setUpClass(cls):cls.modules=Path(os.environ['WSM_OVERLAY_NODE_MODULES']).resolve()

    def test_failure_report_traceback_streams_environment_and_staging(self):
        labels=('exception','traceback','path','environment','argument','stdout','stderr','json','toml',
                'query','authorization','cookie','accesskey','token','password','secret','postbody','responsebody')
        values={name:token(name) for name in labels}
        values['accesskey']='wsm_'+'ak_'+hashlib.sha256(b'declared-test-access-key').hexdigest()
        payload=' '.join((values['exception'],values['traceback'],values['json'],values['toml'],
          'https://example.invalid/?q='+values['query'], 'Authorization: Bearer '+values['authorization'],
          'Cookie: test='+values['cookie'],values['accesskey'],'token='+values['token'],
          'password='+values['password'],'secret='+values['secret'],
          'POST body='+values['postbody'],'response body='+values['responsebody']))
        with tempfile.TemporaryDirectory(prefix=values['path']) as folder:
            root=Path(folder); original_read=Path.read_text; original_process=overlay.run_overlay_process
            env=dict(os.environ,WSM_TEST_ENV=values['environment'],GITHUB_SHA=values['secret'],
                     GITHUB_REPOSITORY='test/'+values['token'],GITHUB_SERVER_URL='https://github.com',GITHUB_RUN_ID='123')
            for mode in ('json','toml','process'):
                case=root/mode;case.mkdir();build=engine.Engine(overlay.PROTECTED,case/'copy',case/'evidence',connection_overlay_modules=self.modules)
                def read(path,*args,**kwargs):
                    local_traceback_canary=values['traceback']
                    if mode=='json' and path==case/'copy/src-tauri/tauri.conf.json':return '{"payload":'+json.dumps(payload)
                    if mode=='toml' and path==case/'copy/src-tauri/Cargo.toml' and kwargs.get('encoding')=='utf-8':return 'payload = '+json.dumps(payload)+'\ninvalid = ['
                    if local_traceback_canary == '':raise AssertionError('unreachable')
                    return original_read(path,*args,**kwargs)
                def process(observer,category,command,entry,**kwargs):
                    if mode=='process' and category=='ESBUILD_VERSION':
                        script='import os,sys; print(sys.argv[1]);print(sys.argv[2],file=sys.stderr);print(os.environ["WSM_TEST_ENV"]);sys.exit(19)'
                        return original_process(observer,category,[sys.executable,'-c',script,payload+' '+values['argument']+' '+values['stdout'],values['stderr']],Path(sys.executable),env=env)
                    return original_process(observer,category,command,entry,**kwargs)
                output=io.StringIO()
                with patch.dict(os.environ,env,clear=True), patch.object(Path,'read_text',read), patch.object(overlay,'run_overlay_process',process), contextlib.redirect_stdout(output), contextlib.redirect_stderr(output):
                    state=build.run()
                self.assertEqual(state['status'],engine.BLOCKED)
                (case/'test-output.txt').write_text(output.getvalue())
                staging=case/'artifact-staging';shutil.copytree(case/'evidence',staging)
                self.assertTrue((staging/'personal-build-engine-report.md').exists())
                self.assertTrue((staging/'connection-overlay-failure.json').exists())
                scan(case/'evidence',values.values());scan(staging,values.values())
                for value in values.values():self.assertNotIn(value,output.getvalue())
                self.assertNotIn(values['exception'],json.dumps(state))

    def test_static_gate_failure_report_does_not_expose_input_or_path(self):
        canary=token('static-gate')
        with tempfile.TemporaryDirectory(prefix=canary) as folder:
            root=Path(folder);build=engine.Engine(overlay.PROTECTED,root/'copy',root/'evidence',connection_overlay_modules=self.modules)
            self.assertEqual(build.state_copy_source()['status'],engine.PASS)
            (root/'copy/wsm-app/dist/personal-connection-bundle.js').write_text(canary)
            result=build.state_static_gate()
            self.assertEqual(result['status'],engine.BLOCKED)
            self.assertNotIn(canary,json.dumps(result));scan(root/'evidence',[canary])
            staging=root/'staging';shutil.copytree(root/'evidence',staging);scan(staging,[canary])

if __name__=='__main__':unittest.main()
