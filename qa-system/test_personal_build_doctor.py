#!/usr/bin/env python3
"""Tests for personal_build_doctor.py.

Unit cases use synthetic trees. Integration cases run real Node tooling against a
small fixture in /tmp and explicitly assert that unavailable toolchains are
reported as ``not_verified`` rather than silently passed.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
DOCTOR = HERE / "personal_build_doctor.py"
RULES = json.loads((HERE / "personal_build_doctor_rules.json").read_text(encoding="utf-8"))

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
    import yaml  # type: ignore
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
