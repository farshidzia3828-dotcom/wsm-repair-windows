#!/usr/bin/env python3
"""Build a non-release candidate and test it only in an isolated Playground site.

Requires a WordPress core checkout and a locally installed @wp-playground/cli.
An optional official WooCommerce ZIP adds compatibility checks. The provided core
checkout is copied to a temporary directory, never used as the running site.
This is not release authorization and never modifies a Drive or production site.
"""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / 'source68/wp-store-manager'


def candidate_archive(output: Path) -> dict:
    files = subprocess.check_output(['git', 'ls-files', '-z', '--', 'source68/wp-store-manager/'], cwd=ROOT).decode().split('\0')
    source = SOURCE.resolve()
    entries = {}
    for name in filter(None, files):
        path = ROOT / name
        rel = path.relative_to(SOURCE)
        if '__pycache__' in rel.parts or path.suffix in ('.pyc', '.pyo'):
            continue
        if path.is_symlink() or not path.is_file() or not path.resolve().is_relative_to(source):
            raise ValueError('unsafe or missing source file: ' + rel.as_posix())
        entries[rel.as_posix()] = path.read_bytes()
    # The source file is the audited copy for the Vite output. This is produced
    # in the candidate archive only; generated dist files are not committed.
    entries['wsm-app/dist/.htaccess'] = entries['wsm-app/.htaccess']
    names = ['wp-store-manager/' + name for name in sorted(entries)]
    if len(names) != len({name.casefold() for name in names}):
        raise ValueError('case-insensitive duplicate package entries')
    with zipfile.ZipFile(output, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=8) as archive:
        for name in names:
            info = zipfile.ZipInfo(name, (2020, 1, 1, 0, 0, 0))
            info.external_attr = 0o100644 << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            archive.writestr(info, entries[name.removeprefix('wp-store-manager/')])
    with zipfile.ZipFile(output) as archive:
        if archive.testzip() or archive.namelist() != names:
            raise ValueError('candidate ZIP verification failed')
        if any(archive.read('wp-store-manager/' + rel) != data for rel, data in entries.items()):
            raise ValueError('candidate ZIP content differs from source')
    return {'files': len(entries), 'sha256': hashlib.sha256(output.read_bytes()).hexdigest()}


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--wordpress', type=Path, required=True, help='WordPress core checkout, copied before use')
    parser.add_argument('--playground-cli', type=Path, required=True)
    parser.add_argument('--woocommerce-zip', type=Path)
    parser.add_argument('--php', default='8.3')
    args = parser.parse_args()
    if not (args.wordpress / 'wp-load.php').is_file() or not args.playground_cli.is_file():
        parser.error('WordPress checkout and Playground CLI are required')
    with tempfile.TemporaryDirectory(prefix='wsm-wordpress-smoke-') as directory:
        tmp = Path(directory)
        wp = tmp / 'wordpress'
        shutil.copytree(args.wordpress, wp, ignore=shutil.ignore_patterns('.git', 'wp-config.php', 'database', 'mu-plugins'))
        inputs, results = tmp / 'inputs', tmp / 'results'
        inputs.mkdir(); results.mkdir()
        info = candidate_archive(inputs / 'candidate.zip')
        steps = []
        if args.woocommerce_zip:
            shutil.copyfile(args.woocommerce_zip, inputs / 'woocommerce.zip')
            steps.append({'step': 'installPlugin', 'pluginData': {'resource': 'vfs', 'path': '/inputs/woocommerce.zip'}, 'options': {'activate': True, 'onError': 'throw'}})
        steps.append({'step': 'installPlugin', 'pluginData': {'resource': 'vfs', 'path': '/inputs/candidate.zip'}, 'options': {'activate': True, 'onError': 'throw'}})
        php = (ROOT / 'qa-system/wp_plugin_smoke.php').read_text(encoding='utf-8')
        # Do not rely on the host PHP environment in the WASM runtime.
        php = php.replace("getenv('WSM_SMOKE_WOOCOMMERCE') === '1'", 'true' if args.woocommerce_zip else 'false')
        steps.append({'step': 'runPHP', 'code': php})
        blueprint = tmp / 'blueprint.json'
        blueprint.write_text(json.dumps({'steps': steps}), encoding='utf-8')
        command = ['node', str(args.playground_cli.resolve()), 'run-blueprint', '--wordpress-install-mode=install-from-existing-files', '--php=' + args.php,
                   '--mount-before-install=' + str(wp) + ':/wordpress', '--mount=' + str(inputs) + ':/inputs',
                   '--mount=' + str(results) + ':/results', '--blueprint=' + str(blueprint), '--verbosity=quiet',
                   '--define-bool', 'WP_HTTP_BLOCK_EXTERNAL', 'true']
        # CLI output is suppressed: only the deliberately non-sensitive report is shown.
        result = subprocess.run(command, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=600)
        report_path = results / 'smoke.json'
        report = json.loads(report_path.read_text()) if report_path.exists() else None
        print(json.dumps({'candidate': info, 'smoke': report, 'exit_code': result.returncode}, sort_keys=True))
        if result.returncode or not report or not all(report['checks'].values()):
            raise SystemExit(1)


if __name__ == '__main__':
    main()
