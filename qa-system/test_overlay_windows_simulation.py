"""Cross-platform Windows logic simulations; no claim of Windows execution."""
import ast
import json
import ntpath
import subprocess
import sys
import tempfile
import types
import unittest
from pathlib import Path, PureWindowsPath
from unittest.mock import patch

import overlay_failure_evidence as evidence
import personal_build_engine as engine
import personal_connection_overlay as overlay

class WindowsSimulation(unittest.TestCase):
    def test_windows_path_drives_unc_case_and_normalization(self):
        for left,right in ((r'C:\\USER SPACE\پوشه\\file',r'c:/user space/پوشه/file'),
                           (r'\\Server\Share\Root\FILE',r'\\server\share\root\file')):
            self.assertEqual(PureWindowsPath(left),PureWindowsPath(right))
            self.assertEqual(ntpath.normcase(ntpath.normpath(left)),ntpath.normcase(ntpath.normpath(right)))
        self.assertTrue(PureWindowsPath(r'c:\A\child').is_relative_to(PureWindowsPath(r'C:\a')))
        self.assertFalse(PureWindowsPath(r'D:\a').is_relative_to(PureWindowsPath(r'C:\a')))
        self.assertFalse(PureWindowsPath(r'\\server\other\a').is_relative_to(PureWindowsPath(r'\\server\share')))
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder).resolve();(root/'inside').mkdir();(root/'inside'/'link').symlink_to(root.parent,target_is_directory=True)
            self.assertFalse((root/'inside'/'link').resolve().is_relative_to(root))

    def test_win32_exe_selection_js_fallback_cmd_rejection(self):
        with tempfile.TemporaryDirectory(prefix='A space-پوشه-') as folder:
            root=Path(folder);pkg=root/'esbuild/bin';pkg.mkdir(parents=True)
            (pkg/'esbuild').write_text('#!/usr/bin/env node\n',encoding='utf-8')
            cmd=root/'node.cmd';cmd.write_text('ignored');bat=root/'node.bat';bat.write_text('ignored')
            for unsafe in (cmd,bat,'node'):
                with self.assertRaisesRegex(ValueError,'ESBUILD_EXECUTABLE_MISSING'):
                    overlay.choose_esbuild(root,platform_name='win32',machine='x64',node_executable=unsafe)
            node=root/'node.exe';node.write_bytes(b'MZ')
            command,entry=overlay.choose_esbuild(root,platform_name='win32',machine='x64',node_executable=node)
            self.assertEqual(command,[str(node),str(entry)])
            binary=root/'@esbuild/win32-x64/esbuild.exe';binary.parent.mkdir(parents=True);binary.write_bytes(b'MZ')
            with patch.object(sys,'platform','win32'),patch.object(overlay.platform,'machine',return_value='AMD64'):
                command,entry=overlay.choose_esbuild(root,node_executable=node)
            self.assertEqual(command,[str(binary)])
            self.assertEqual(entry,binary)

    def test_exec_construction_is_absolute_and_shell_false(self):
        with tempfile.TemporaryDirectory(prefix='space ü-') as folder:
            root=Path(folder);exe=root/'esbuild.exe';exe.write_bytes(b'MZ')
            obs=evidence.OverlayObserver()
            with patch.object(overlay.subprocess,'run',return_value=subprocess.CompletedProcess([],0)) as run:
                overlay.run_overlay_process(obs,'ESBUILD_VERSION',[str(exe),'--version'],exe)
            args,kwargs=run.call_args
            self.assertEqual(args[0],[str(exe),'--version']);self.assertIs(kwargs['shell'],False)
            self.assertEqual(kwargs['timeout'],120)
            for command in ('esbuild','./esbuild','C:\\x\\esbuild.cmd',str(root/'esbuild.cmd')):
                with self.assertRaisesRegex(ValueError,'ESBUILD_EXECUTABLE_MISSING'):
                    overlay.run_overlay_process(obs,'ESBUILD_VERSION',[command],exe)

    def test_esbuild_path_lookup_never_uses_path_search(self):
        source=Path(overlay.__file__).read_text(encoding='utf-8');tree=ast.parse(source)
        nodes=[x for x in tree.body if isinstance(x,ast.FunctionDef) and x.name in ('choose_esbuild','run_overlay_process')]
        self.assertEqual(len(nodes),2)
        for node in nodes:
            self.assertFalse(any(isinstance(n,ast.Attribute) and n.attr=='which' for n in ast.walk(node)))
            self.assertFalse(any(isinstance(n,ast.keyword) and n.arg=='shell' and isinstance(n.value,ast.Constant) and n.value.value is True for n in ast.walk(node)))

    def test_os_name_nt_toolchain_branch_is_simulated(self):
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder);calls=[]
            def runner(command,cwd=None,timeout=900):
                calls.append(command);return {'exit_code':0,'stdout':'local version','stderr':''}
            build=engine.Engine(root,root/'copy',root/'evidence',runner=runner)
            with patch.object(engine,'os',types.SimpleNamespace(name='nt')):
                result=build._capture_toolchain()
            self.assertEqual(len(calls),5);self.assertIn('cargo_version',result)
            self.assertTrue((root/'evidence/toolchain.json').is_file())

if __name__=='__main__':unittest.main()
