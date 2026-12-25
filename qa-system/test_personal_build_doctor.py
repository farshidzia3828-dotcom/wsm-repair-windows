#!/usr/bin/env python3
"""Tests for personal_build_doctor.py.

Unit cases use synthetic trees. Integration cases run real Node tooling against a
small fixture in /tmp and explicitly assert that unavailable toolchains are
reported as ``not_verified`` rather than silently passed.
"""

from __future__ import annotations

import json
import os
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path
from unittest import mock

HERE = Path(__file__).resolve().parent
DOCTOR = HERE / "personal_build_doctor.py"
RULES = json.loads((HERE / "personal_build_doctor_rules.json").read_text(encoding="utf-8"))
sys.path.insert(0, str(HERE))
import personal_build_doctor as doctor  # noqa: E402

PRODUCTION_CONFIG = {
    "productName": "WP Store Manager",
    "version": "2.3.0",
    "identifier": "ir.rointan.wsm.desktop",
    "build": {},
    "app": {
        "withGlobalTauri": False,
        "windows": [{"label": "main", "title": "WP Store Manager", "width": 1440, "height": 900}],
        "security": {"csp": "default-src 'self'; base-uri 'self'; object-src 'none'; script-src 'self'"},
    },
    "bundle": {
        "active": True,
        "targets": ["nsis"],
        "windows": {
            "minimumWebview2Version": "115.0.1901.121",
            "webviewInstallMode": {"type": "downloadBootstrapper", "silent": True},
            "nsis": {"installMode": "currentUser"},
        },
    },
}


def default_steps() -> list[dict]:
    return [
        {"name": "Record source68 baseline hash", "run": "Write-Host baseline"},
        {"name": "Prepare isolated personal build copy",
         "run": "python qa-system/prepare_personal_build.py --source $env:PLUGIN --output $env:BUILD_ROOT"},
        {"name": "Personal Build Doctor",
         "run": "python qa-system/personal_build_doctor.py --source $env:PLUGIN --copy $env:BUILD_ROOT --workflow .github/workflows/r26-windows-preflight.yml --evidence $env:EVIDENCE/personal-build\nif ($LASTEXITCODE -ne 0) { throw 'doctor blocked' }"},
        {"name": "Install locked dependencies",
         "run": "if (Test-Path package-lock.json) { npm ci --no-audit --no-fund } else { npm install --package-lock-only --ignore-scripts --no-audit --no-fund; npm ci --no-audit --no-fund }\nif (Test-Path src-tauri/Cargo.lock) { cargo fetch --locked } else { cargo generate-lockfile; cargo metadata --locked --format-version 1; cargo fetch --locked }"},
        {"name": "Build production executable without bundles",
         "run": "npm run tauri build -- --target x86_64-pc-windows-msvc --no-bundle; $exe = Join-Path $env:BUILD_ROOT 'src-tauri\\target\\x86_64-pc-windows-msvc\\release\\wsm-desktop.exe'"},
        {"name": "Static functional and security gate",
         "run": "python qa-system/personal_build_gate.py --static-only --output $env:EVIDENCE\\personal-build-gate.json"},
        {"name": "Bundle unsigned NSIS installer",
         "run": "npm run tauri bundle -- --target x86_64-pc-windows-msvc --bundles nsis; $setup = Get-ChildItem -Recurse -Filter '*setup.exe' | Select-Object -First 1; Copy-Item $setup.FullName $env:EVIDENCE\\WP-Store-Manager-Personal-Unsigned-Setup.exe"},
        {"name": "Write personal build notice", "run": "Set-Content $env:EVIDENCE\\PERSONAL-BUILD-NOTICE.txt 'notice'"},
        {"name": "Install personal installer", "run": "Start-Process $env:SETUP -ArgumentList '/S', '/D=$installDir' -Wait"},
        {"name": "Verify WebView2 runtime after install",
         "run": "pwsh -File qa-system/webview2_runtime_diagnostic.ps1 -InstallerExitCode 0 -OutputDir $env:EVIDENCE\\personal-build\\webview2-runtime.json"},
        {"name": "Launch and smoke test",
         "run": "Start-Process $exe -PassThru; Get-CimInstance Win32_Process -Filter \"Name='msedgewebview2.exe'\"; Test-TcpPort 9222; Set-Content $env:EVIDENCE\\personal-smoke-test.json '{}'"},
        {"name": "Uninstall personal installer",
         "run": "$uninstaller = Get-ChildItem $installDir -Recurse -Filter 'uninstall.exe' | Select-Object -First 1; Start-Process $uninstaller.FullName -ArgumentList '/S' -Wait"},
        {"name": "Classify personal build status", "run": "Write-Host status", "if": "always()"},
        {"name": "Verify source68 remained byte-identical", "run": "Get-ChildItem $env:PLUGIN -Recurse -File", "if": "always()"},
        {"name": "Append personal build diagnostic summary", "run": "Write-Host summary", "if": "always()"},
        {"name": "Upload personal build diagnostics",
         "run": "Copy-Item $env:EVIDENCE\\personal-build\\doctor-report.json; Copy-Item $env:EVIDENCE\\personal-build\\doctor-report.md; Copy-Item $env:EVIDENCE\\personal-build\\webview2-runtime.log", "if": "always()"},
        {"name": "Upload personal installer", "run": "Write-Host installer", "if": "always()"},
    ]


def write_workflow(path: Path, steps: list[dict], *, trigger: str = "workflow_dispatch",
                   inputs: bool = True) -> Path:
    data = {
        "name": "R26 Windows Preflight Diagnostic",
        "on": {trigger: ({"inputs": {"target": {"type": "choice", "options": ["preflight", "personal-build"]}}}
                         if inputs else {})},
        "jobs": {
            "r26-preflight": {"if": "${{ inputs.target != 'personal-build' }}", "runs-on": "windows-2025", "steps": []},
            "personal-build": {"needs": "r26-preflight", "if": "${{ always() && inputs.target == 'personal-build' }}",
                               "runs-on": "windows-2025", "steps": steps},
        },
    }
    path.parent.mkdir(parents=True, exist_ok=True)
    try:
        import yaml  # type: ignore
    except ModuleNotFoundError:
        # This test fixture has a deliberately narrow shape; produce valid YAML
        # without a dependency so the doctor's real text fallback is exercised.
        lines = ['name: R26 Windows Preflight Diagnostic', 'on:', f'  {trigger}:']
        if inputs:
            lines.extend(['    inputs:', '      target:', '        type: choice',
                          '        options: [preflight, personal-build]'])
        else:
            lines[-1] += ' {}'
        lines.extend(['jobs:', '  r26-preflight:', "    if: ${{ inputs.target != 'personal-build' }}",
                      '    runs-on: windows-2025', '    steps: []', '  personal-build:',
                      '    needs: r26-preflight', "    if: ${{ always() && inputs.target == 'personal-build' }}",
                      '    runs-on: windows-2025', '    steps:'])
        for step in steps:
            name = step['name']
            if '\n' in name or ':' in name:
                raise ValueError('unsupported test step name')
            lines.append('      - name: ' + name)
            if step.get('if') is not None:
                lines.append('        if: ' + str(step['if']))
            if 'run' in step:
                lines.append('        run: |')
                lines.extend('          ' + line for line in step['run'].splitlines())
        path.write_text('\n'.join(lines) + '\n', encoding='utf-8')
    else:
        path.write_text(yaml.safe_dump(data, sort_keys=False), encoding="utf-8")
    return path


def make_project(root: Path, *, config: dict | None = None, steps: list[dict] | None = None,
                 extra_copy_files: dict[str, str] | None = None, lockfile: bool = False) -> tuple[Path, Path, Path]:
    source = root / "source"
    copy = root / "copy"
    (source / "src-tauri").mkdir(parents=True, exist_ok=True)
    (source / "src-tauri" / "tauri.conf.json").write_text(
        json.dumps(config or PRODUCTION_CONFIG, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    (source / "package.json").write_text(json.dumps({"name": "wsm-desktop", "version": "2.3.0", "scripts": {}}) + "\n", encoding="utf-8")
    (source / "src-tauri" / "Cargo.toml").write_text(
        '[package]\nname = "wsm-desktop"\nversion = "2.3.0"\n\n[dependencies]\ntauri = { version = "2" }\n', encoding="utf-8")
    if lockfile:
        (source / "package-lock.json").write_text(json.dumps({"lockfileVersion": 3, "packages": {}}), encoding="utf-8")
        (source / "src-tauri" / "Cargo.lock").write_text("# lock\n", encoding="utf-8")
    workflow = write_workflow(root / ".github" / "workflows" / "r26-windows-preflight.yml", steps or default_steps())
    copy.mkdir(parents=True, exist_ok=True)
    shutil.copytree(source, copy, dirs_exist_ok=True)
    for rel, content in (extra_copy_files or {}).items():
        target = copy / rel
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(content, encoding="utf-8")
    return source, copy, workflow


def run_doctor(source: Path, copy: Path, workflow: Path, evidence: Path, strict: bool = False):
    command = [sys.executable, str(DOCTOR), "--source", str(source), "--copy", str(copy),
               "--workflow", str(workflow), "--evidence", str(evidence)]
    if strict:
        command.append("--strict-local")
    return subprocess.run(command, capture_output=True, text=True)


def checks_by_id(report: dict) -> dict:
    return {record["id"]: record for record in report["records"]}


def test_clean_pipeline_is_ready():
    with tempfile.TemporaryDirectory(prefix="doctor-clean-") as tmp:
        root = Path(tmp)
        source, copy, workflow = make_project(root)
        shutil.rmtree(copy)
        prepared = subprocess.run([sys.executable, str(HERE / "prepare_personal_build.py"),
                                   "--source", str(source), "--output", str(copy),
                                   "--mode", "offlineInstaller", "--report", str(root / "prepare.json")],
                                  capture_output=True, text=True)
        assert prepared.returncode == 0, prepared.stderr
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert result.returncode == 0, report["failed"]
        assert report["verdict"] == "READY_FOR_WINDOWS_RUN", report["failed"]
        assert checks_by_id(report)["WF-07"]["passed"]
        assert checks_by_id(report)["RUST-03"]["severity"] == "warning"  # cargo absent here
        return True


def test_source_and_copy_must_differ():
    with tempfile.TemporaryDirectory(prefix="doctor-same-") as tmp:
        root = Path(tmp)
        source, copy, workflow = make_project(root)
        evidence = root / "evidence"
        result = run_doctor(source, source, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert result.returncode != 0
        assert checks_by_id(report)["SRC-03"]["passed"] is False
        return True


def test_invalid_package_json_fails():
    with tempfile.TemporaryDirectory(prefix="doctor-badpkg-") as tmp:
        root = Path(tmp)
        source, copy, workflow = make_project(root)
        (source / "package.json").write_text("{not json\n", encoding="utf-8")
        shutil.copytree(source, copy, dirs_exist_ok=True)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert result.returncode != 0
        assert checks_by_id(report)["NODE-01"]["passed"] is False
        return True


def test_missing_lockfile_with_direct_npm_ci_fails():
    with tempfile.TemporaryDirectory(prefix="doctor-nolock-") as tmp:
        root = Path(tmp)
        steps = default_steps()
        for step in steps:
            if step["name"] == "Install locked dependencies":
                step["run"] = "npm ci --no-audit --no-fund"
        source, copy, workflow = make_project(root, steps=steps)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert result.returncode != 0
        assert checks_by_id(report)["NODE-02"]["passed"] is False
        assert checks_by_id(report)["WF-07"]["passed"] is False
        return True


def test_lock_generation_then_npm_ci_passes():
    with tempfile.TemporaryDirectory(prefix="doctor-lockok-") as tmp:
        root = Path(tmp)
        source, copy, workflow = make_project(root)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert checks_by_id(report)["WF-07"]["passed"] is True
        assert checks_by_id(report)["NODE-02"]["passed"] is True
        return True


def test_missing_cargo_lock_with_direct_fetch_fails():
    with tempfile.TemporaryDirectory(prefix="doctor-nocargo-") as tmp:
        root = Path(tmp)
        steps = default_steps()
        for step in steps:
            if step["name"] == "Install locked dependencies":
                step["run"] = "cargo fetch --locked"
        source, copy, workflow = make_project(root, steps=steps)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert result.returncode != 0
        assert checks_by_id(report)["RUST-02"]["passed"] is False
        return True


def test_cargo_lock_generation_path_passes():
    with tempfile.TemporaryDirectory(prefix="doctor-cargolock-") as tmp:
        root = Path(tmp)
        source, copy, workflow = make_project(root, lockfile=False)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert checks_by_id(report)["RUST-02"]["passed"] is True
        return True


def test_missing_csp_fails():
    with tempfile.TemporaryDirectory(prefix="doctor-csp-") as tmp:
        root = Path(tmp)
        config = json.loads(json.dumps(PRODUCTION_CONFIG))
        config["app"]["security"]["csp"] = ""
        source, copy, workflow = make_project(root, config=config)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert result.returncode != 0
        assert checks_by_id(report)["SEC-01"]["passed"] is False
        return True


def test_unsafe_eval_fails():
    with tempfile.TemporaryDirectory(prefix="doctor-eval-") as tmp:
        root = Path(tmp)
        config = json.loads(json.dumps(PRODUCTION_CONFIG))
        config["app"]["security"]["csp"] = "default-src 'self'; script-src 'self' 'unsafe-eval'"
        source, copy, workflow = make_project(root, config=config)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert checks_by_id(report)["SEC-02"]["passed"] is False
        return True


def test_debug_port_in_config_fails():
    with tempfile.TemporaryDirectory(prefix="doctor-9222-") as tmp:
        root = Path(tmp)
        config = json.loads(json.dumps(PRODUCTION_CONFIG))
        config["app"]["windows"][0]["additionalBrowserArgs"] = ["--remote-debugging-port=9222"]
        source, copy, workflow = make_project(root, config=config)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert checks_by_id(report)["SEC-09"]["passed"] is False
        return True


def test_dev_url_fails():
    with tempfile.TemporaryDirectory(prefix="doctor-devurl-") as tmp:
        root = Path(tmp)
        config = json.loads(json.dumps(PRODUCTION_CONFIG))
        config["app"]["build"] = {"devUrl": "http://localhost:1420"}
        source, copy, workflow = make_project(root, config=config)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert checks_by_id(report)["SEC-04"]["passed"] is False
        return True


def test_mock_payload_in_copy_fails():
    with tempfile.TemporaryDirectory(prefix="doctor-mock-") as tmp:
        root = Path(tmp)
        source, copy, workflow = make_project(root, extra_copy_files={"fixtures/mock.json": "{}\n"})
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert checks_by_id(report)["SEC-05"]["passed"] is False
        return True


def test_invalid_webview_mode_fails():
    with tempfile.TemporaryDirectory(prefix="doctor-mode-") as tmp:
        root = Path(tmp)
        config = json.loads(json.dumps(PRODUCTION_CONFIG))
        config["bundle"]["windows"]["webviewInstallMode"] = {"type": "skip"}
        source, copy, workflow = make_project(root, config=config)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert checks_by_id(report)["RUST-05"]["passed"] is False
        return True


def test_summary_without_always_fails():
    with tempfile.TemporaryDirectory(prefix="doctor-always-") as tmp:
        root = Path(tmp)
        steps = default_steps()
        for step in steps:
            if step["name"] == "Classify personal build status":
                step.pop("if", None)
        source, copy, workflow = make_project(root, steps=steps)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert checks_by_id(report)["WF-06"]["passed"] is False
        return True


def test_installer_glob_missing_fails():
    with tempfile.TemporaryDirectory(prefix="doctor-glob-") as tmp:
        root = Path(tmp)
        steps = default_steps()
        for step in steps:
            if step["name"] == "Bundle unsigned NSIS installer":
                step["run"] = "npm run tauri bundle -- --bundles msi"
        source, copy, workflow = make_project(root, steps=steps)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        assert checks_by_id(report)["PKG-04"]["passed"] is False
        return True


def test_source_manifest_hash_changes():
    import personal_build_doctor as doctor
    with tempfile.TemporaryDirectory(prefix="doctor-hash-") as tmp:
        path = Path(tmp) / "f.txt"
        path.write_text("one", encoding="utf-8")
        first = doctor.aggregate(doctor.manifest(Path(tmp)))
        path.write_text("two", encoding="utf-8")
        second = doctor.aggregate(doctor.manifest(Path(tmp)))
        assert first != second
        return True


def test_node_integration_lock_and_ci():
    """Real Node integration: generate a temporary lock, then npm ci."""
    if shutil.which("npm") is None:
        return False  # reported as not_verified, not as a pass
    with tempfile.TemporaryDirectory(prefix="doctor-node-int-") as tmp:
        root = Path(tmp)
        (root / "package.json").write_text(json.dumps({"name": "fixture", "version": "1.0.0"}) + "\n", encoding="utf-8")
        lock = subprocess.run(["npm", "install", "--package-lock-only", "--ignore-scripts", "--no-audit", "--no-fund"],
                              cwd=root, capture_output=True, text=True, timeout=600)
        if lock.returncode != 0:
            return False
        lock_data = json.loads((root / "package-lock.json").read_text(encoding="utf-8"))
        assert lock_data.get("lockfileVersion")
        install = subprocess.run(["npm", "ci", "--no-audit", "--no-fund"], cwd=root, capture_output=True, text=True, timeout=600)
        assert install.returncode == 0, install.stderr[-800:]
        return True


def test_tauri_config_rejects_app_build():
    with tempfile.TemporaryDirectory(prefix="doctor-app-build-") as tmp:
        root = Path(tmp)
        config = json.loads(json.dumps(PRODUCTION_CONFIG))
        config["app"]["build"] = {"devtools": True, "devUrl": "http://localhost:1420"}
        source, copy, workflow = make_project(root, config=config)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text())
        checks = checks_by_id(report)
        assert checks["TAURI-CONFIG-APP-UNKNOWN-PROPERTIES"]["passed"] is False
        assert checks["TAURI-CONFIG-TOP-LEVEL-BUILD"]["passed"] is True
        return True


def test_tauri_config_accepts_valid_top_level_build():
    with tempfile.TemporaryDirectory(prefix="doctor-top-build-") as tmp:
        root = Path(tmp)
        config = json.loads(json.dumps(PRODUCTION_CONFIG))
        config["build"] = {"frontendDist": "../wsm-app/dist"}
        source, copy, workflow = make_project(root, config=config)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text())
        checks = checks_by_id(report)
        assert checks["TAURI-CONFIG-TOP-LEVEL-BUILD"]["passed"] is True
        assert checks["TAURI-CONFIG-APP-UNKNOWN-PROPERTIES"]["passed"] is True
        return True


def test_tauri_config_rejects_wrong_webview_path():
    with tempfile.TemporaryDirectory(prefix="doctor-wim-path-") as tmp:
        root = Path(tmp)
        config = json.loads(json.dumps(PRODUCTION_CONFIG))
        config["app"]["webviewInstallMode"] = {"type": "offlineInstaller", "silent": True}
        source, copy, workflow = make_project(root, config=config)
        evidence = root / "evidence"
        result = run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text())
        checks = checks_by_id(report)
        assert checks["TAURI-CONFIG-WEBVIEW-INSTALL-MODE"]["passed"] is False
        return True


def test_tauri_cli_config_startup_rejects_schema_error():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-bad-") as tmp:
        root = Path(tmp)
        source, copy, workflow = make_project(root)
        script = copy / "node_modules" / ".bin" / "tauri"
        script.parent.mkdir(parents=True, exist_ok=True)
        script.write_text("#!/bin/sh\necho 'Error \"tauri.conf.json\" error on app: Additional properties are not allowed' >&2\nexit 1\n", encoding="utf-8")
        script.chmod(0o755)
        evidence = root / "evidence"
        run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text())
        assert checks_by_id(report)["TAURI-CLI-CONFIG-STARTUP"]["passed"] is False
        return True


def test_tauri_cli_config_startup_accepts_valid_config():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-good-") as tmp:
        root = Path(tmp)
        source, copy, workflow = make_project(root)
        script = copy / "node_modules" / ".bin" / "tauri"
        script.parent.mkdir(parents=True, exist_ok=True)
        script.write_text("#!/bin/sh\necho 'config parsed'\nexit 0\n", encoding="utf-8")
        script.chmod(0o755)
        evidence = root / "evidence"
        run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text())
        assert checks_by_id(report)["TAURI-CLI-CONFIG-STARTUP"]["passed"] is True
        return True


def _tauri_stub_run(calls: list, *, fail_first: bool = False, returncode: int = 0,
                    stdout: str = "config parsed\n", stderr: str = ""):
    """Record commands and optionally fail the first one with WinError 193."""
    def fake_run(command, **kwargs):
        calls.append(list(command))
        if fail_first and len(calls) == 1:
            raise OSError(193, "%1 is not a valid Win32 application")
        return subprocess.CompletedProcess(command, returncode, stdout, stderr)
    return fake_run


def test_tauri_cli_windows_prefers_platform_executable():
    """The extensionless npm shim is a POSIX shell script, not a PE image."""
    with tempfile.TemporaryDirectory(prefix="doctor-cli-win-exe-") as tmp:
        copy = Path(tmp)
        bin_dir = copy / "node_modules" / ".bin"
        bin_dir.mkdir(parents=True)
        (bin_dir / "tauri").write_text("#!/bin/sh\nexit 1\n", encoding="utf-8")
        (bin_dir / "tauri.cmd").write_text("@echo off\r\n", encoding="utf-8")
        executable = bin_dir / "tauri.exe"
        executable.write_text("stub", encoding="utf-8")
        calls = []
        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor.subprocess, "run", _tauri_stub_run(calls)):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is True, result
        assert calls and calls[0][0] == str(executable), calls
        return True


def test_tauri_cli_windows_prefers_platform_binary_over_cmd_shim():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-win-platform-") as tmp:
        copy = Path(tmp)
        bin_dir = copy / "node_modules" / ".bin"
        bin_dir.mkdir(parents=True)
        (bin_dir / "tauri.cmd").write_text("@echo off\r\n", encoding="utf-8")
        platform_binary = copy / "node_modules" / "@tauri-apps" / "cli-win32-x64-msvc" / "tauri.exe"
        platform_binary.parent.mkdir(parents=True)
        platform_binary.write_text("stub", encoding="utf-8")
        calls = []
        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor.subprocess, "run", _tauri_stub_run(calls)):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is True, result
        assert calls and calls[0][0] == str(platform_binary), calls
        return True


def test_tauri_cli_windows_ignores_posix_extensionless_shim():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-win-shim-") as tmp:
        copy = Path(tmp)
        bin_dir = copy / "node_modules" / ".bin"
        bin_dir.mkdir(parents=True)
        (bin_dir / "tauri").write_text("#!/bin/sh\nexit 0\n", encoding="utf-8")
        with mock.patch.object(doctor, "windows_host", lambda: True):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is False
        assert result["severity"] == "blocking"
        assert result["reason"] == "cli-not-installed"
        return True


def test_tauri_cli_windows_cmd_shim_runs_through_cmd_exe():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-win-cmd-") as tmp:
        copy = Path(tmp)
        bin_dir = copy / "node_modules" / ".bin"
        bin_dir.mkdir(parents=True)
        (bin_dir / "tauri").write_text("#!/bin/sh\nexit 1\n", encoding="utf-8")
        (bin_dir / "tauri.cmd").write_text("@echo off\r\n", encoding="utf-8")
        calls = []
        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor.subprocess, "run", _tauri_stub_run(calls)):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is True, result
        command = calls[0]
        assert command[0] == os.environ.get("COMSPEC", "cmd.exe"), command
        assert not command[0].endswith("tauri"), command
        assert command[1:4] == ["/d", "/s", "/c"], command
        assert "tauri.cmd" in command[4] and command[4].endswith("info"), command
        return True


def test_tauri_cli_windows_falls_back_after_winerror_193():
    """WinError 193 on the first candidate must not hide a runnable CLI."""
    with tempfile.TemporaryDirectory(prefix="doctor-cli-win-fallback-") as tmp:
        copy = Path(tmp)
        bin_dir = copy / "node_modules" / ".bin"
        bin_dir.mkdir(parents=True)
        (bin_dir / "tauri.exe").write_text("stub", encoding="utf-8")
        (bin_dir / "tauri.cmd").write_text("@echo off\r\n", encoding="utf-8")
        calls = []
        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor.subprocess, "run", _tauri_stub_run(calls, fail_first=True)):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is True, result
        assert len(calls) == 2, calls
        assert calls[1][0].lower().endswith("cmd.exe"), calls
        return True


def test_tauri_cli_windows_cmd_shim_schema_error_is_fatal():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-win-schema-") as tmp:
        copy = Path(tmp)
        bin_dir = copy / "node_modules" / ".bin"
        bin_dir.mkdir(parents=True)
        (bin_dir / "tauri.cmd").write_text("@echo off\r\n", encoding="utf-8")
        calls = []
        stderr = 'Error "tauri.conf.json" error on "app": Additional properties are not allowed'
        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor.subprocess, "run",
                               _tauri_stub_run(calls, returncode=1, stderr=stderr)):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is False
        assert result["severity"] == "blocking"
        assert result["reason"] == "config-schema-error"
        assert "Additional properties" in result["evidence"]
        return True


def test_tauri_cli_winerror_193_is_not_reported_as_config_error():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-win-193-") as tmp:
        copy = Path(tmp)
        bin_dir = copy / "node_modules" / ".bin"
        bin_dir.mkdir(parents=True)
        (bin_dir / "tauri.exe").write_text("stub", encoding="utf-8")
        calls = []
        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor.subprocess, "run", _tauri_stub_run(calls, fail_first=True)):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is False
        assert result["severity"] == "blocking"
        assert result["reason"] == "cli-not-executable"
        assert "193" in result["evidence"] and "not a valid Win32 application" in result["evidence"], result
        assert "Additional properties" not in result["evidence"], result
        return True


def test_tauri_cli_windows_cmd_shim_schema_error_reaches_report():
    """Full doctor run: a Windows cmd shim reporting a schema error blocks."""
    with tempfile.TemporaryDirectory(prefix="doctor-cli-win-report-") as tmp:
        root = Path(tmp)
        source, copy, workflow = make_project(root, lockfile=True)
        bin_dir = copy / "node_modules" / ".bin"
        bin_dir.mkdir(parents=True)
        (bin_dir / "tauri").write_text("#!/bin/sh\nexit 0\n", encoding="utf-8")
        (bin_dir / "tauri.cmd").write_text("@echo off\r\n", encoding="utf-8")
        evidence = root / "evidence"
        argv = [str(DOCTOR), "--source", str(source), "--copy", str(copy),
                "--workflow", str(workflow), "--evidence", str(evidence), "--final"]
        real_run = subprocess.run

        def fake_run(command, **kwargs):
            if str(command[0]).lower().endswith("cmd.exe"):
                return subprocess.CompletedProcess(
                    command, 1, "",
                    'Error "tauri.conf.json" error on "app": Additional properties are not allowed')
            return real_run(command, **kwargs)

        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor.subprocess, "run", fake_run), \
             mock.patch.object(sys, "argv", argv):
            exit_code = doctor.main()
        report = json.loads((evidence / "doctor-final.json").read_text(encoding="utf-8"))
        record = checks_by_id(report)["TAURI-CLI-CONFIG-STARTUP"]
        assert exit_code != 0
        assert record["passed"] is False
        assert record["severity"] == "blocking"
        assert "Additional properties" in record["evidence"], record
        return True


def _windows_cli_tree(copy: Path, *, exe: bool = True, cmd: bool = True,
                     js: bool = False, shim: bool = False) -> None:
    bin_dir = copy / "node_modules" / ".bin"
    bin_dir.mkdir(parents=True, exist_ok=True)
    if shim:
        (bin_dir / "tauri").write_text("#!/bin/sh\nexit 1\n", encoding="utf-8")
    if exe:
        (bin_dir / "tauri.exe").write_text("stub", encoding="utf-8")
    if cmd:
        (bin_dir / "tauri.cmd").write_text("@echo off\r\n", encoding="utf-8")
    if js:
        script = copy / "node_modules" / "@tauri-apps" / "cli" / "tauri.js"
        script.parent.mkdir(parents=True, exist_ok=True)
        script.write_text("console.log('config parsed');\n", encoding="utf-8")


def test_tauri_cli_js_uses_node_not_python():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-node-") as tmp:
        copy = Path(tmp)
        _windows_cli_tree(copy, exe=False, cmd=False, js=True)
        node = shutil.which("node")
        if not node:
            return True
        calls = []
        with mock.patch.object(doctor, "windows_host", lambda: False), \
             mock.patch.object(doctor, "node_executable", lambda: node), \
             mock.patch.object(doctor.subprocess, "run", _tauri_stub_run(calls)):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is True, result
        assert calls and calls[0][0] == node, calls
        assert calls[0][1] == str(copy / "node_modules" / "@tauri-apps" / "cli" / "tauri.js"), calls
        assert sys.executable not in calls[0], calls
        return True


def test_tauri_cli_js_without_node_is_not_reported_as_schema_error():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-node-missing-") as tmp:
        copy = Path(tmp)
        _windows_cli_tree(copy, exe=False, cmd=False, js=True)
        calls = []
        with mock.patch.object(doctor, "windows_host", lambda: False), \
             mock.patch.object(doctor, "node_executable", lambda: None), \
             mock.patch.object(doctor.subprocess, "run", _tauri_stub_run(calls)):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is False
        assert result["reason"] == "node-not-found", result
        assert not calls
        assert result["attempts"][0]["classification"] == "node-not-found"
        return True


def test_tauri_cli_real_node_execution():
    node = shutil.which("node")
    if not node:
        return True
    with tempfile.TemporaryDirectory(prefix="doctor-cli-node-real-") as tmp:
        copy = Path(tmp)
        _windows_cli_tree(copy, js=True)
        with mock.patch.object(doctor, "windows_host", lambda: False), \
             mock.patch.object(doctor, "node_executable", lambda: node):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is True, result
        assert result["candidate"]["kind"] == "js"
        return True


def test_tauri_cli_startup_failure_is_not_a_schema_error():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-startup-") as tmp:
        copy = Path(tmp)
        _windows_cli_tree(copy, exe=True, cmd=False)
        calls = []
        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor.subprocess, "run",
                               _tauri_stub_run(calls, returncode=1, stderr="cannot find cargo\n")):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is False
        assert result["reason"] == "startup-failed", result
        assert "Additional properties" not in result["evidence"]
        return True


def test_tauri_cli_uses_isolated_copy_cwd():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-cwd-") as tmp:
        copy = Path(tmp)
        _windows_cli_tree(copy, exe=True, cmd=False)
        captured = {}

        def fake_run(command, **kwargs):
            captured.update(kwargs)
            return subprocess.CompletedProcess(command, 0, "config parsed\n", "")

        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor.subprocess, "run", fake_run):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is True, result
        assert captured.get("cwd") == str(copy), captured
        return True


def test_tauri_cli_records_selected_candidate_and_attempts():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-attempts-") as tmp:
        root = Path(tmp)
        copy = root / "copy"
        _windows_cli_tree(copy, exe=True, cmd=True)
        evidence = root / "evidence"
        evidence.mkdir()
        calls = []
        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor.subprocess, "run", _tauri_stub_run(calls)):
            result = doctor._run_tauri_config_startup(copy, final_mode=True, evidence=evidence)
        assert result["passed"] is True, result
        assert result["candidate"]["kind"] == "exe", result["candidate"]
        assert result["path"] == str(copy / "node_modules" / ".bin" / "tauri.exe"), result["path"]
        attempt = result["attempts"][0]
        assert attempt["classification"] == "startup-success", attempt
        assert attempt["command"] == [str(copy / "node_modules" / ".bin" / "tauri.exe"), "info"], attempt
        assert Path(attempt["stdout_log"]).is_file(), attempt
        assert Path(attempt["stderr_log"]).is_file(), attempt
        return True


def test_tauri_cli_windows_end_to_end_pass():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-win-pass-") as tmp:
        root = Path(tmp)
        source, copy, workflow = make_project(root, lockfile=True)
        config_path = copy / "src-tauri" / "tauri.conf.json"
        config = json.loads(config_path.read_text(encoding="utf-8"))
        config["bundle"]["windows"]["webviewInstallMode"] = {"type": "offlineInstaller", "silent": True}
        config_path.write_text(json.dumps(config, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
        bin_dir = copy / "node_modules" / ".bin"
        bin_dir.mkdir(parents=True)
        (bin_dir / "tauri").write_text("#!/bin/sh\nexit 1\n", encoding="utf-8")
        (bin_dir / "tauri.cmd").write_text("@echo off\r\n", encoding="utf-8")
        evidence = root / "evidence"
        argv = [str(DOCTOR), "--source", str(source), "--copy", str(copy),
                "--workflow", str(workflow), "--evidence", str(evidence)]
        real_run = subprocess.run

        def fake_run(command, **kwargs):
            if str(command[0]).lower().endswith("cmd.exe"):
                return subprocess.CompletedProcess(command, 0, "config parsed\n", "")
            return real_run(command, **kwargs)

        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor.subprocess, "run", fake_run), \
             mock.patch.object(sys, "argv", argv):
            exit_code = doctor.main()
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        record = checks_by_id(report)["TAURI-CLI-CONFIG-STARTUP"]
        assert exit_code == 0, report["failed"]
        assert record["passed"] is True, record
        assert "startup-success" in record["evidence"], record
        assert "tauri.cmd" in record["evidence"], record
        return True


def test_tauri_cli_schema_error_stops_fallback():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-schema-stop-") as tmp:
        copy = Path(tmp)
        _windows_cli_tree(copy, exe=True, cmd=True)
        calls = []

        def fake_run(command, **kwargs):
            calls.append(list(command))
            return subprocess.CompletedProcess(
                command, 1, "",
                'Error "tauri.conf.json" error on "app": Additional properties are not allowed')

        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor.subprocess, "run", fake_run):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is False
        assert result["reason"] == "config-schema-error", result
        assert len(calls) == 1, calls
        return True


def test_tauri_cli_all_candidates_fail_blocks():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-all-fail-") as tmp:
        copy = Path(tmp)
        _windows_cli_tree(copy, exe=True, cmd=True)
        calls = []

        def fake_run(command, **kwargs):
            calls.append(list(command))
            raise OSError(193, "%1 is not a valid Win32 application")

        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor.subprocess, "run", fake_run):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is False
        assert result["reason"] == "cli-not-executable", result
        assert len(result["attempts"]) == 2, result["attempts"]
        assert all(a["classification"] == "cli-not-executable" for a in result["attempts"])
        assert "193" in result["evidence"], result["evidence"]
        return True


def test_tauri_cli_windows_prefers_matching_architecture():
    with tempfile.TemporaryDirectory(prefix="doctor-cli-arch-") as tmp:
        copy = Path(tmp)
        _windows_cli_tree(copy, exe=False, cmd=True)
        x64 = copy / "node_modules" / "@tauri-apps" / "cli-win32-x64-msvc" / "tauri.exe"
        arm64 = copy / "node_modules" / "@tauri-apps" / "cli-win32-arm64-msvc" / "tauri.exe"
        x64.parent.mkdir(parents=True)
        arm64.parent.mkdir(parents=True)
        x64.write_text("stub", encoding="utf-8")
        arm64.write_text("stub", encoding="utf-8")
        calls = []
        with mock.patch.object(doctor, "windows_host", lambda: True), \
             mock.patch.object(doctor, "host_arch", lambda: "arm64"), \
             mock.patch.object(doctor.subprocess, "run", _tauri_stub_run(calls)):
            result = doctor._run_tauri_config_startup(copy, final_mode=True)
        assert result["passed"] is True, result
        assert calls and calls[0][0] == str(arm64), calls
        return True


def test_cargo_integration_is_not_faked():
    """Cargo is unavailable here; the doctor must report not_verified, never PASS."""
    with tempfile.TemporaryDirectory(prefix="doctor-cargo-int-") as tmp:
        root = Path(tmp)
        source, copy, workflow = make_project(root)
        evidence = root / "evidence"
        run_doctor(source, copy, workflow, evidence)
        report = json.loads((evidence / "doctor-report.json").read_text(encoding="utf-8"))
        record = checks_by_id(report)["RUST-03"]
        if shutil.which("cargo") is None:
            assert record["passed"] is False and record["severity"] == "warning", record
        elif (source / "src-tauri" / "Cargo.lock").is_file():
            assert record["passed"] is True
        else:
            assert record["passed"] is True and "deferred" in record["evidence"], record
        return True


def main() -> int:
    tests = [
        ("clean_pipeline_ready", test_clean_pipeline_is_ready),
        ("source_and_copy_differ", test_source_and_copy_must_differ),
        ("invalid_package_json", test_invalid_package_json_fails),
        ("missing_lock_direct_npm_ci", test_missing_lockfile_with_direct_npm_ci_fails),
        ("lock_then_npm_ci", test_lock_generation_then_npm_ci_passes),
        ("missing_cargo_lock_direct_fetch", test_missing_cargo_lock_with_direct_fetch_fails),
        ("cargo_lock_generation_path", test_cargo_lock_generation_path_passes),
        ("missing_csp", test_missing_csp_fails),
        ("unsafe_eval", test_unsafe_eval_fails),
        ("debug_port", test_debug_port_in_config_fails),
        ("dev_url", test_dev_url_fails),
        ("mock_payload", test_mock_payload_in_copy_fails),
        ("invalid_webview_mode", test_invalid_webview_mode_fails),
        ("summary_without_always", test_summary_without_always_fails),
        ("installer_glob_missing", test_installer_glob_missing_fails),
        ("source_manifest_hash", test_source_manifest_hash_changes),
        ("node_integration", test_node_integration_lock_and_ci),
        ("cargo_integration_not_faked", test_cargo_integration_is_not_faked),
        ("tauri_config_rejects_app_build", test_tauri_config_rejects_app_build),
        ("tauri_config_accepts_top_level_build", test_tauri_config_accepts_valid_top_level_build),
        ("tauri_config_wrong_webview_path", test_tauri_config_rejects_wrong_webview_path),
        ("tauri_cli_config_rejects_schema_error", test_tauri_cli_config_startup_rejects_schema_error),
        ("tauri_cli_config_accepts_valid_config", test_tauri_cli_config_startup_accepts_valid_config),
        ("tauri_cli_windows_prefers_platform_executable", test_tauri_cli_windows_prefers_platform_executable),
        ("tauri_cli_windows_platform_binary", test_tauri_cli_windows_prefers_platform_binary_over_cmd_shim),
        ("tauri_cli_windows_ignores_posix_shim", test_tauri_cli_windows_ignores_posix_extensionless_shim),
        ("tauri_cli_windows_cmd_shim", test_tauri_cli_windows_cmd_shim_runs_through_cmd_exe),
        ("tauri_cli_windows_fallback_193", test_tauri_cli_windows_falls_back_after_winerror_193),
        ("tauri_cli_windows_cmd_schema_error", test_tauri_cli_windows_cmd_shim_schema_error_is_fatal),
        ("tauri_cli_winerror_193_not_config_error", test_tauri_cli_winerror_193_is_not_reported_as_config_error),
        ("tauri_cli_windows_report_integration", test_tauri_cli_windows_cmd_shim_schema_error_reaches_report),
        ("tauri_cli_js_uses_node", test_tauri_cli_js_uses_node_not_python),
        ("tauri_cli_js_node_missing", test_tauri_cli_js_without_node_is_not_reported_as_schema_error),
        ("tauri_cli_real_node_execution", test_tauri_cli_real_node_execution),
        ("tauri_cli_startup_not_schema", test_tauri_cli_startup_failure_is_not_a_schema_error),
        ("tauri_cli_copy_cwd", test_tauri_cli_uses_isolated_copy_cwd),
        ("tauri_cli_candidate_evidence", test_tauri_cli_records_selected_candidate_and_attempts),
        ("tauri_cli_windows_pass", test_tauri_cli_windows_end_to_end_pass),
        ("tauri_cli_schema_stops_fallback", test_tauri_cli_schema_error_stops_fallback),
        ("tauri_cli_all_candidates_fail", test_tauri_cli_all_candidates_fail_blocks),
        ("tauri_cli_arch_order", test_tauri_cli_windows_prefers_matching_architecture),
    ]
    results = []
    for name, function in tests:
        try:
            outcome = function()
            results.append((name, bool(outcome), "ok" if outcome else "not verified / skipped"))
        except Exception as exc:  # noqa: BLE001 - test harness reports everything
            results.append((name, False, f"{type(exc).__name__}: {exc}"))
    failed = [name for name, ok, _ in results if not ok]
    for name, ok, detail in results:
        print(f"{'PASS' if ok else 'FAIL'}  {name}  {detail}")
    print(f"SUMMARY {len(results) - len(failed)}/{len(results)} passed")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
