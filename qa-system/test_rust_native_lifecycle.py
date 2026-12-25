"""Dependency-free syntax and real injected-handler checks; no bundle or browser."""
import ast
import base64
import hashlib
import re
import subprocess
import tempfile
import unittest
from pathlib import Path

ROOT=Path(__file__).resolve().parent
SOURCE=ROOT/'personal_connection_overlay.py'

def scripts():
    tree=ast.parse(SOURCE.read_text(encoding='utf-8'))
    fn=next(n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name=='overlay')
    def index(name):
        return next(i for i,n in enumerate(fn.body) if isinstance(n,ast.Assign) and any(isinstance(t,ast.Name) and t.id==name for t in n.targets))
    a,b=index('path'),index('config_path')
    def replace_once(text,old,new):
        if text.count(old)!=1:raise ValueError('unexpected connection-page anchor')
        return text.replace(old,new,1)
    env={'copy':ROOT.parent/'source68/wp-store-manager','replace_once':replace_once,'re':re,'base64':base64,'hashlib':hashlib,'observer':type('Observer',(),{'set_stage':lambda self,stage:None})()}
    exec(compile(ast.fix_missing_locations(ast.Module(body=fn.body[a:b],type_ignores=[])),str(SOURCE),'exec'),env)
    match=list(re.finditer(r'<script>(.*?)</script>',env['html'],re.S))
    if len(match)!=1:raise ValueError('inline script count')
    return env['html'],match[0].group(1),env['injection']+'\n}\n'

class NativeLifecycle(unittest.TestCase):
    def test_syntax_and_dom_stub(self):
        html,inline,injection=scripts()
        self.assertEqual(html.count('id="wsm-direct-handshake"'),1)
        with tempfile.TemporaryDirectory(prefix='wsm-native-static-') as tmp:
            p=Path(tmp);(p/'inline.js').write_text(inline);(p/'injection.js').write_text(injection)
            for f in (p/'inline.js',p/'injection.js',ROOT/'rust_native_bridge.js',ROOT/'test_rust_native_bridge.js',ROOT/'test_rust_native_handler_stub.js'):
                r=subprocess.run(['node','--check',str(f)],capture_output=True,text=True,timeout=20)
                self.assertEqual(r.returncode,0,'node syntax failed: '+f.name)
            for args in ([str(ROOT/'test_native_diagnostic_gate.js')],[str(ROOT/'test_rust_native_bridge.js')],[str(ROOT/'test_rust_native_handler_stub.js'),str(p/'injection.js')]):
                r=subprocess.run(['node',*args],capture_output=True,text=True,timeout=20)
                self.assertEqual(r.returncode,0,'native lifecycle test failed')
