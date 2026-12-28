#!/usr/bin/env python3
"""Build the Windows bridge as a self-contained Tauri sidecar in RUNNER_TEMP."""
import os
import subprocess
import sys
from pathlib import Path


def main():
    if os.name != 'nt':
        raise SystemExit('Windows sidecar must be built on Windows')
    root = Path(__file__).resolve().parents[1]
    temp = Path(os.environ['RUNNER_TEMP']) / 'wsm-hardware-sidecar'
    temp.mkdir(parents=True, exist_ok=True)
    name = 'wsm-local-bridge-x86_64-pc-windows-msvc'
    cmd = [sys.executable, '-m', 'PyInstaller', '--noconfirm', '--clean', '--onefile',
           '--name', name, '--distpath', str(temp / 'dist'), '--workpath', str(temp / 'build'),
           '--specpath', str(temp)]
    for package in ('usb', 'serial', 'zk', 'pymodbus', 'tzdata', 'libusb_package'):
        cmd += ['--collect-all', package]
    cmd.append(str(root / 'source68/wp-store-manager/bridge/wsm_local_bridge.py'))
    subprocess.run(cmd, check=True, timeout=900)
    sidecar = temp / 'dist' / (name + '.exe')
    if not sidecar.is_file() or sidecar.stat().st_size == 0:
        raise SystemExit('sidecar executable missing')
    # Help exercises startup/imports without opening an API or device.
    result = subprocess.run([str(sidecar), '--help'], stdout=subprocess.DEVNULL,
                            stderr=subprocess.DEVNULL, timeout=45)
    if result.returncode:
        raise SystemExit('sidecar startup check failed')
    with open(os.environ['GITHUB_ENV'], 'a', encoding='utf-8') as stream:
        stream.write('WSM_SIDECAR_PATH=' + str(sidecar) + '\n')
    print('Windows sidecar build and startup: PASS')

if __name__ == '__main__':
    main()
