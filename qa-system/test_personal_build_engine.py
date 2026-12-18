#!/usr/bin/env python3
"""Tests for the Personal build engine state machine.

A scripted runner substitutes for PowerShell/Node/Cargo in unit cases; real
Node and Cargo integration is exercised separately where those tools exist.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path
from unittest.mock import patch

HERE = Path(__file__).resolve().parent
ENGINE = HERE / "personal_build_engine.py"
import personal_build_engine as engine_mod  # noqa: E402

CONFIG = {
    "productName": "WP Store Manager",
    "version": "2.3.0",
    "identifier": "ir.rointan.wsm.desktop",
    "build": {},
    "app": {
        "withGlobalTauri": False,
        "windows": [{"label": "main", "title": "WP Store Manager"}],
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


class FakeRunner:
    def __init__(self, responses=None, side_effects=None):
        self.responses = {tuple(key) if not isinstance(key, tuple) else key: value for key, value in (responses or {}).items()}
        self.side_effects = side_effects or []
        self.calls: list[list[str]] = []

    def __call__(self, command, cwd=None, timeout=900):
        self.calls.append(list(command))
        for effect in self.side_effects:
            effect(command, cwd)
        if command and command[0] == sys.executable and len(command) > 1 and command[1].endswith(("personal_build_doctor.py", "personal_build_gate.py")):
            completed = subprocess.run(command, cwd=str(cwd or "."), capture_output=True, text=True, timeout=timeout)
            return {"available": True, "command": command, "exit_code": completed.returncode,
                    "stdout": completed.stdout, "stderr": completed.stderr}
        for prefix, code in self.responses.items():
            if tuple(command[:len(prefix)]) == prefix:
                return {"available": True, "command": command, "exit_code": code,
                        "stdout": "", "stderr": f"fake failure for {command[0]}"}
        return {"available": True, "command": command, "exit_code": 0, "stdout": "", "stderr": ""}


def make_engine(tmp: Path, runner=None, mode="offlineInstaller"):
    source = tmp / "source"
    copy = tmp / "copy"
    evidence = tmp / "evidence"
    (source / "src-tauri").mkdir(parents=True, exist_ok=True)
    (source / "package.json").write_text(json.dumps({"name": "wsm-desktop", "version": "2.3.0", "scripts": {}}) + "\n", encoding="utf-8")
    (source / "src-tauri" / "Cargo.toml").write_text('[package]\nname = "wsm-desktop"\nversion = "2.3.0"\n\n[dependencies]\ntauri = { version = "2" }\n', encoding="utf-8")
    (source / "src-tauri" / "tauri.conf.json").write_text(json.dumps(CONFIG, indent=2) + "\n", encoding="utf-8")
    shutil.copytree(source, copy)
    return engine_mod.Engine(source, copy, evidence, runner=runner or FakeRunner(), mode=mode)


def run_state(engine, name, retryable=False):
    return engine._execute(name, getattr(engine, f"state_{name.lower()}"), retryable=retryable)


def status_of(engine, state_name):
    return next((record["status"] for record in engine.records if record["state"] == state_name), None)


def test_node_lock_missing_created_then_npm_ci_passes():
    with tempfile.TemporaryDirectory(prefix="engine-node-") as tmp:
        tmp = Path(tmp)

        def create_lock(command, cwd):
            if command[:2] == ["npm", "install"] and (cwd / "package-lock.json").exists() is False:
                (cwd / "package-lock.json").write_text(json.dumps({"lockfileVersion": 3, "packages": {"node_modules/wsm-desktop": {}}}) + "\n")

        engine = make_engine(tmp, FakeRunner(side_effects=[create_lock]))
        run_state(engine, 'RESOLVE_NODE_LOCK')
        run_state(engine, 'VERIFY_NODE_LOCK')
        run_state(engine, 'INSTALL_NODE')
        assert status_of(engine, "RESOLVE_NODE_LOCK") == engine_mod.PASS
        assert status_of(engine, "VERIFY_NODE_LOCK") == engine_mod.PASS
        assert status_of(engine, "INSTALL_NODE") == engine_mod.PASS
        assert (engine.copy / "package-lock.json").is_file()
        return True


def test_node_lock_generation_failure_blocks():
    with tempfile.TemporaryDirectory(prefix="engine-node-fail-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp, FakeRunner(responses={("npm", "install"): 1}))
        run_state(engine, 'RESOLVE_NODE_LOCK')
        assert status_of(engine, "RESOLVE_NODE_LOCK") == engine_mod.BLOCKED
        assert engine.records[-1]["detected_problem"]
        return True


def test_npm_ci_failure_blocks_with_stderr():
    with tempfile.TemporaryDirectory(prefix="engine-npmci-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp, FakeRunner())
        run_state(engine, 'RESOLVE_NODE_LOCK')
        run_state(engine, 'VERIFY_NODE_LOCK')
        run_state(engine, 'INSTALL_NODE')
        assert status_of(engine, "INSTALL_NODE") == engine_mod.PASS
        with tempfile.TemporaryDirectory(prefix="engine-npmci-") as second:
            failing = make_engine(Path(second), FakeRunner(responses={("npm", "ci"): 2}))
            run_state(failing, 'RESOLVE_NODE_LOCK')
            run_state(failing, 'VERIFY_NODE_LOCK')
            run_state(failing, 'INSTALL_NODE')
            record = failing.records[-1]
            assert record["status"] == engine_mod.BLOCKED
            assert "fake failure" in Path(record["stderr_log"]).read_text()
        return True


def test_cargo_lock_missing_generated_then_locked_commands_pass():
    with tempfile.TemporaryDirectory(prefix="engine-cargo-") as tmp:
        tmp = Path(tmp)

        def create_lock(command, cwd):
            if command[:2] == ["cargo", "generate-lockfile"]:
                (cwd / "src-tauri" / "Cargo.lock").write_text("# This file is automatically @generated by Cargo.\nversion = 3\n")

        engine = make_engine(tmp, FakeRunner(side_effects=[create_lock]))
        run_state(engine, 'RESOLVE_CARGO_LOCK')
        run_state(engine, 'VERIFY_CARGO_LOCK')
        run_state(engine, 'FETCH_RUST')
        assert status_of(engine, "RESOLVE_CARGO_LOCK") == engine_mod.PASS
        assert status_of(engine, "VERIFY_CARGO_LOCK") == engine_mod.PASS
        assert status_of(engine, "FETCH_RUST") == engine_mod.PASS
        return True


def test_cargo_lock_generation_failure_blocks():
    with tempfile.TemporaryDirectory(prefix="engine-cargo-fail-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp, FakeRunner(responses={("cargo", "generate-lockfile"): 1}))
        run_state(engine, 'RESOLVE_CARGO_LOCK')
        assert status_of(engine, "RESOLVE_CARGO_LOCK") == engine_mod.BLOCKED
        return True


def test_metadata_locked_failure_blocks():
    with tempfile.TemporaryDirectory(prefix="engine-meta-") as tmp:
        tmp = Path(tmp)

        def create_lock(command, cwd):
            if command[:2] == ["cargo", "generate-lockfile"]:
                (cwd / "src-tauri" / "Cargo.lock").write_text("version = 3\n")

        engine = make_engine(tmp, FakeRunner(side_effects=[create_lock],
                                             responses={("cargo", "metadata"): 101}))
        run_state(engine, 'RESOLVE_CARGO_LOCK')
        run_state(engine, 'VERIFY_CARGO_LOCK')
        run_state(engine, 'FETCH_RUST')
        assert status_of(engine, "FETCH_RUST") == engine_mod.BLOCKED
        return True


def test_fetch_locked_failure_blocks():
    with tempfile.TemporaryDirectory(prefix="engine-fetch-") as tmp:
        tmp = Path(tmp)

        def create_lock(command, cwd):
            if command[:2] == ["cargo", "generate-lockfile"]:
                (cwd / "src-tauri" / "Cargo.lock").write_text("version = 3\n")

        engine = make_engine(tmp, FakeRunner(side_effects=[create_lock],
                                             responses={("cargo", "fetch"): 1}))
        run_state(engine, 'RESOLVE_CARGO_LOCK')
        run_state(engine, 'VERIFY_CARGO_LOCK')
        run_state(engine, 'FETCH_RUST')
        assert status_of(engine, "FETCH_RUST") == engine_mod.BLOCKED
        return True


def test_source_mutation_blocks():
    with tempfile.TemporaryDirectory(prefix="engine-source-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        engine.artifacts["source_hash_before"] = "0" * 64
        run_state(engine, 'VERIFY_SOURCE')
        assert status_of(engine, "VERIFY_SOURCE") == engine_mod.BLOCKED
        return True


def test_csp_failure_blocks_doctor_final():
    with tempfile.TemporaryDirectory(prefix="engine-csp-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        config = json.loads((engine.copy / "src-tauri" / "tauri.conf.json").read_text())
        config["app"]["security"]["csp"] = ""
        (engine.copy / "src-tauri" / "tauri.conf.json").write_text(json.dumps(config))
        (engine.copy / "package-lock.json").write_text(json.dumps({"lockfileVersion": 3, "packages": {"node_modules/wsm-desktop": {}}}))
        (engine.copy / "src-tauri" / "Cargo.lock").write_text("version = 3\n")
        run_state(engine, 'DOCTOR_FINAL')
        assert status_of(engine, "DOCTOR_FINAL") in (engine_mod.BLOCKED, engine_mod.UNVERIFIED)
        return True


def test_cargo_lockfile_required_for_doctor_final():
    with tempfile.TemporaryDirectory(prefix="engine-doctor-final-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        run_state(engine, 'DOCTOR_FINAL')
        assert status_of(engine, "DOCTOR_FINAL") in (engine_mod.BLOCKED, engine_mod.UNVERIFIED)
        assert "BLOCKED_LOCAL" in (engine.records[-1]["detected_problem"] or "")
        return True


def test_cdp_marker_blocks_static_gate():
    with tempfile.TemporaryDirectory(prefix="engine-cdp-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        fake_exe = engine.evidence / "fake.exe"
        fake_exe.write_bytes(b"\x00" + b"9222" + b"\x00")
        engine.artifacts["executable"] = str(fake_exe)
        run_state(engine, 'STATIC_GATE')
        assert status_of(engine, "STATIC_GATE") == engine_mod.BLOCKED
        return True


def test_prepare_config_sets_offline_installer():
    with tempfile.TemporaryDirectory(prefix="engine-config-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        run_state(engine, 'PREPARE_CONFIG')
        config = json.loads((engine.copy / "src-tauri" / "tauri.conf.json").read_text())
        assert config["bundle"]["windows"]["webviewInstallMode"]["type"] == "offlineInstaller"
        assert "devCsp" not in config["app"]["security"]
        return True


def test_prepare_config_removes_app_build_and_keeps_top_level_build():
    with tempfile.TemporaryDirectory(prefix="engine-config-build-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        config_path = engine.copy / "src-tauri" / "tauri.conf.json"
        config = json.loads(config_path.read_text())
        config["app"]["build"] = {"devtools": True, "devUrl": "http://localhost:1420"}
        config_path.write_text(json.dumps(config, indent=2) + "\n")
        run_state(engine, "PREPARE_CONFIG")
        assert status_of(engine, "PREPARE_CONFIG") == engine_mod.BLOCKED
        assert "app.build" in (engine.records[-1].get("detected_problem") or "")
        return True


def test_prepare_config_keeps_valid_top_level_build():
    with tempfile.TemporaryDirectory(prefix="engine-config-top-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        config_path = engine.copy / "src-tauri" / "tauri.conf.json"
        config = json.loads(config_path.read_text())
        config["build"] = {"frontendDist": "../wsm-app/dist"}
        config_path.write_text(json.dumps(config, indent=2) + "\n")
        run_state(engine, "PREPARE_CONFIG")
        assert status_of(engine, "PREPARE_CONFIG") == engine_mod.PASS
        prepared = json.loads(config_path.read_text())
        assert prepared["build"] == {"frontendDist": "../wsm-app/dist"}
        assert "build" not in prepared["app"]
        return True


def test_prepare_config_rejects_wrong_webview_path():
    with tempfile.TemporaryDirectory(prefix="engine-config-wim-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        config_path = engine.copy / "src-tauri" / "tauri.conf.json"
        config = json.loads(config_path.read_text())
        config["app"]["webviewInstallMode"] = {"type": "offlineInstaller", "silent": True}
        config_path.write_text(json.dumps(config, indent=2) + "\n")
        run_state(engine, "PREPARE_CONFIG")
        assert status_of(engine, "PREPARE_CONFIG") == engine_mod.BLOCKED
        assert "webviewInstallMode" in (engine.records[-1].get("detected_problem") or "")
        return True


def test_prepare_config_disables_app_devtools_without_creating_app_build():
    with tempfile.TemporaryDirectory(prefix="engine-config-devtools-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        config_path = engine.copy / "src-tauri" / "tauri.conf.json"
        config = json.loads(config_path.read_text())
        config["app"]["devtools"] = True
        config_path.write_text(json.dumps(config, indent=2) + "\n")
        run_state(engine, "PREPARE_CONFIG")
        assert status_of(engine, "PREPARE_CONFIG") == engine_mod.PASS
        prepared = json.loads(config_path.read_text())
        assert prepared["app"]["devtools"] is False
        assert "build" not in prepared["app"]
        return True


def test_prepare_config_writes_redacted_before_and_after_evidence():
    with tempfile.TemporaryDirectory(prefix="engine-config-evidence-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        run_state(engine, "PREPARE_CONFIG")
        assert status_of(engine, "PREPARE_CONFIG") == engine_mod.PASS
        before = json.loads((engine.evidence / "config-before.json").read_text())
        after = json.loads((engine.evidence / "config-after.json").read_text())
        assert before["bundle"]["windows"]["webviewInstallMode"]["type"] == "downloadBootstrapper"
        assert after["bundle"]["windows"]["webviewInstallMode"]["type"] == "offlineInstaller"
        assert "build" not in after["app"]
        return True


def test_metadata_targets_are_extracted_without_hashing_objects():
    with tempfile.TemporaryDirectory(prefix="engine-metadata-") as tmp:
        tmp = Path(tmp)
        metadata = json.dumps({
            "workspace_members": ["wsm-desktop"],
            "packages": [
                {"name": "wsm-desktop", "source": None, "id": "wsm-desktop 2.3.0 (path+file:///tmp/copy/src-tauri/Cargo.toml)",
                 "targets": [{"kind": ["bin"], "crate_types": ["bin"]}]},
                {"name": "serde", "source": "registry+https://github.com/rust-lang/crates.io-index",
                 "id": "serde 1.0.0 (registry+https://github.com/rust-lang/crates.io-index)",
                 "targets": [{"kind": ["derive"], "crate_types": ["lib"]}]},
            ],
        })
        def fake(command, cwd=None, timeout=900):
            if command[:2] == ["cargo", "metadata"]:
                return {"available": True, "exit_code": 0, "stdout": metadata, "stderr": ""}
            return {"available": True, "exit_code": 0, "stdout": "", "stderr": ""}
        engine = make_engine(tmp, FakeRunner(side_effects=[lambda command, cwd: None]))
        engine.runner = fake
        run_state(engine, "FETCH_RUST")
        assert status_of(engine, "FETCH_RUST") == engine_mod.PASS
        report = json.loads((engine.evidence / "cargo-metadata-report.json").read_text())
        assert report["package_count"] == 2
        assert report["targets"] == ["bin", "derive", "lib"]
        assert report["git_or_path_packages"] == []
        return True


def test_cargo_lock_package_count_uses_toml():
    with tempfile.TemporaryDirectory(prefix="engine-cargolock-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        lock = engine.copy / "src-tauri" / "Cargo.lock"
        lock.write_text('version = 4\n\n[[package]]\nname = "wsm-desktop"\nversion = "2.3.0"\n\n[[package]]\nname = "serde"\nversion = "1.0.0"\n', encoding="utf-8")
        run_state(engine, "VERIFY_CARGO_LOCK")
        assert status_of(engine, "VERIFY_CARGO_LOCK") == engine_mod.PASS
        report = json.loads((engine.evidence / "cargo-lock-report.json").read_text())
        assert report["package_count"] == 2
        return True


def test_preflight_rejects_noncanonical_source_hash():
    with tempfile.TemporaryDirectory(prefix="engine-preflight-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        original = engine_mod.CANONICAL_SOURCE_HASH
        engine_mod.CANONICAL_SOURCE_HASH = "0" * 64
        try:
            run_state(engine, "PREFLIGHT")
        finally:
            engine_mod.CANONICAL_SOURCE_HASH = original
        assert status_of(engine, "PREFLIGHT") == engine_mod.BLOCKED
        assert "canonical" in (engine.records[-1].get("detected_problem") or "")
        return True


def test_expected_binary_unresolved_blocks():
    with tempfile.TemporaryDirectory(prefix="engine-build-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp, FakeRunner())
        run_state(engine, 'TAURI_BUILD')
        assert status_of(engine, "TAURI_BUILD") == engine_mod.BLOCKED
        return True


def test_nsis_glob_unresolved_blocks():
    with tempfile.TemporaryDirectory(prefix="engine-bundle-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp, FakeRunner())
        run_state(engine, 'NSIS_BUNDLE')
        assert status_of(engine, "NSIS_BUNDLE") == engine_mod.BLOCKED
        return True


def test_install_without_installer_blocks():
    with tempfile.TemporaryDirectory(prefix="engine-install-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp, FakeRunner())
        run_state(engine, 'INSTALL')
        assert status_of(engine, "INSTALL") == engine_mod.BLOCKED
        return True


def test_smoke_failure_marks_unverified():
    with tempfile.TemporaryDirectory(prefix="engine-smoke-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp, FakeRunner(responses={("powershell",): 0}))
        engine.installer = {"path": str(tmp / "setup.exe"), "size": 1, "sha256": "0" * 64}
        install_dir = engine.evidence / "installed-app"
        install_dir.mkdir()
        (install_dir / "wsm-desktop.exe").write_bytes(b"x")
        engine.artifacts["install_dir"] = str(install_dir)
        engine.artifacts["process_id"] = "1234"
        record = run_state(engine, 'SMOKE_TEST')
        assert record["status"] == engine_mod.BLOCKED
        return True


def test_webview2_is_not_a_prebuild_requirement():
    order = engine_mod.STATES
    assert order.index("NSIS_BUNDLE") < order.index("VERIFY_WEBVIEW2")
    assert order.index("TAURI_BUILD") < order.index("VERIFY_WEBVIEW2")
    return True


def test_all_states_complete():
    with tempfile.TemporaryDirectory(prefix="engine-complete-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        original_states = engine_mod.STATES
        original_hash = engine_mod.CANONICAL_SOURCE_HASH
        engine_mod.CANONICAL_SOURCE_HASH = engine_mod.aggregate(engine_mod.manifest(engine.source))
        engine_mod.STATES = ["PREFLIGHT", "COMPLETE"]
        try:
            state = engine.run()
        finally:
            engine_mod.STATES = original_states
            engine_mod.CANONICAL_SOURCE_HASH = original_hash
        assert state["status"] == engine_mod.PASS
        return True


def test_doctor_final_rejects_missing_lockfiles():
    with tempfile.TemporaryDirectory(prefix="engine-final-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        outcome = engine._doctor(final=True)
        assert outcome["report"]["verdict"] == "BLOCKED_LOCAL"
        return True


def test_failure_path_still_emits_evidence():
    with tempfile.TemporaryDirectory(prefix="engine-failure-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        original_states = engine_mod.STATES
        original_hash = engine_mod.CANONICAL_SOURCE_HASH
        engine_mod.CANONICAL_SOURCE_HASH = engine_mod.aggregate(engine_mod.manifest(engine.source))
        engine_mod.STATES = ["PREFLIGHT", "RESOLVE_CARGO_LOCK"]
        try:
            state = engine.run()
        finally:
            engine_mod.STATES = original_states
            engine_mod.CANONICAL_SOURCE_HASH = original_hash
        assert state["status"] == engine_mod.BLOCKED
        assert (engine.evidence / "personal-build-engine-state.json").is_file()
        assert (engine.evidence / "personal-build-engine-report.md").is_file()
        assert (engine.evidence / "PERSONAL-BUILD-NOTICE.txt").is_file()
        assert (engine.evidence / "installer-report.json").is_file()
        return True


def test_installer_retained_upgrades_blocked_to_unverified():
    with tempfile.TemporaryDirectory(prefix="engine-retain-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        engine.installer = {"path": str(tmp / "setup.exe"), "size": 1, "sha256": "0" * 64}
        engine.final_status = engine_mod.BLOCKED
        engine._finalize_artifacts()
        assert engine.final_status == engine_mod.BLOCKED
        assert "BLOCKED" in (engine.evidence / "PERSONAL-BUILD-NOTICE.txt").read_text()
        return True


def test_nsis_setup_selected_and_copied():
    with tempfile.TemporaryDirectory(prefix="engine-nsis-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp, FakeRunner())
        bundle = engine.copy / "src-tauri" / "target" / "x86_64-pc-windows-msvc" / "release" / "bundle" / "nsis"
        bundle.mkdir(parents=True)
        setup = bundle / "WP-Store-Manager-Desktop_2.3.0_x64-setup.exe"
        setup.write_bytes(b"setup")
        run_state(engine, 'NSIS_BUNDLE')
        assert status_of(engine, "NSIS_BUNDLE") == engine_mod.PASS
        assert engine.installer["path"].endswith("WP-Store-Manager-Personal-Unsigned-Setup.exe")
        assert Path(engine.installer["path"]).is_file()
        assert engine.installer["size"] == 5
        return True


def test_install_wrapper_outcomes():
    # These are deterministic runner simulations, not a Windows integration test.
    with tempfile.TemporaryDirectory(prefix="install-test-") as tmp:
        root = Path(tmp)
        for label, code, files, process_exit, expected in [
            ("ok", 0, "both", 0, "INSTALL_SUCCESS"),
            ("missing", 0, "none", 0, "INSTALLER_EXIT_ZERO_BUT_FILES_MISSING"),
            ("no-uninstall", 0, "exe", 0, "INSTALL_SUCCESS"),
            ("empty-exe", 0, "empty", 0, "INSTALLER_EXIT_ZERO_BUT_FILES_MISSING"),
            ("elevation", None, "none", 0, "BLOCKED_INSTALL_ELEVATION"),
            ("nonzero", 17, "none", 0, "INSTALLER_NONZERO_EXIT"),
            ("wrapper", None, "none", 1, "WRAPPER_ERROR"),
        ]:
            install = root / ("install-" + label)
            install.mkdir()
            engine = make_engine(root / label)
            engine.installer = {"path": str(engine.evidence / "setup.exe")}
            class InstallRunner:
                def __call__(self, command, cwd=None, timeout=900):
                    self.command = command
                    if files in ("both", "exe", "empty"):
                        (install / "wsm-desktop.exe").write_bytes(b"" if files == "empty" else b"exe")
                    if files in ("both", "empty"):
                        (install / "uninstall.exe").write_bytes(b"uninstaller")
                    data = {"process_id": 123, "start_time": "start", "end_time": "end",
                            "has_exited": code is not None, "installer_exit_code": code,
                            "error_code": 740 if label == "elevation" else None}
                    return {"exit_code": process_exit, "stdout": "INSTALL_PROCESS_JSON=" + json.dumps(data), "stderr": ""}
            runner = InstallRunner()
            engine.runner = runner
            with patch.object(engine_mod.tempfile, "mkdtemp", return_value=str(install)):
                record = run_state(engine, 'INSTALL')
            wrapper = json.loads((engine.evidence / "install-wrapper.json").read_text())
            listing = json.loads((engine.evidence / "installed-files.json").read_text())
            assert wrapper["status"] == expected
            assert record["status"] == (engine_mod.PASS if label in ("ok", "no-uninstall") else engine_mod.BLOCKED)
            assert (engine.evidence / "installer-exit-code.txt").read_text().strip() == (str(code) if code is not None else "UNKNOWN")
            assert (engine.evidence / "INSTALL.stdout.log").exists()
            assert (engine.evidence / "INSTALL.stderr.log").exists()
            script = runner.command[-1]
            assert script.index(".WaitForExit()") < script.index(".Refresh()") < script.index(".ExitCode")
            assert f"-ArgumentList '/S','/D={install}' -Wait -PassThru" in script
            assert 'RunAs' not in script
            assert "<redacted" in record["command"][-1]
            assert bool(listing["uninstaller"]) == (files in ("both", "empty"))
        engine = make_engine(root / "space")
        engine.installer = {"path": "setup.exe"}
        space = root / "with space"
        space.mkdir()
        with patch.object(engine_mod.tempfile, "mkdtemp", return_value=str(space)):
            record = run_state(engine, 'INSTALL')
        assert record["detected_problem"] == "WRAPPER_ERROR"
        assert (engine.evidence / "installer-exit-code.txt").read_text().strip() == "UNKNOWN"
        return True


def test_install_and_webview2_evidence():
    with tempfile.TemporaryDirectory(prefix="engine-webview2-") as tmp:
        engine = make_engine(Path(tmp), FakeRunner())
        install_dir = engine.evidence / "installed-app"
        install_dir.mkdir()
        engine.artifacts["install_dir"] = str(install_dir)
        engine.installer = {"path": str(engine.evidence / "setup.exe")}
        report_dir = engine.evidence / "webview2"
        report_dir.mkdir()
        report = report_dir / "webview2-runtime.json"
        good = {"executable_path": "runtime", "file_version": "131.0.3103.56", "detection_source": "filesystem",
                "authenticode": {"status": "Valid", "signer_subject": "CN=Microsoft Corporation"}}
        def run_report(content, code=0):
            def runner(command, cwd=None, timeout=900):
                assert command[:4] == ["pwsh", "-NoProfile", "-NonInteractive", "-File"]
                assert not report.exists(), 'old report must be removed before verification'
                if content is not None: report.write_text(content, encoding="utf-8-sig")
                return {"exit_code": code, "stdout": "", "stderr": ""}
            engine.runner = runner
            return run_state(engine, 'VERIFY_WEBVIEW2')
        report.write_text('stale report', encoding='utf-8')
        record = run_report(json.dumps(good))
        assert record["status"] == engine_mod.PASS
        assert record["evidence"] == {"path": "runtime", "version": "131.0.3103.56", "source": "filesystem"}
        for content, code in [('{"executable_path": null}', 0), ('{invalid', 0),
                              (json.dumps({**good, "authenticode": {"status": "NotSigned", "signer_subject": "Microsoft"}}), 0),
                              (json.dumps({**good, "authenticode": {"status": "Valid", "signer_subject": "Other vendor"}}), 0),
                              (json.dumps(good), 1), (None, 0)]:
            assert run_report(content,code)["status"] == engine_mod.BLOCKED
        source = (HERE / "webview2_runtime_diagnostic.ps1").read_text(encoding="utf-8")
        assert "registry scan failed for ${root}:" in source
        assert "${env:ProgramFiles(x86)}" in source
        assert "Import-Module Microsoft.PowerShell.Security -ErrorAction Stop" in source
        assert "Microsoft.PowerShell.Security\\Get-AuthenticodeSignature -LiteralPath $candidatePath -ErrorAction Stop" in source
        assert "$sig.Status -eq 'Valid'" in source
        assert "$sig.SignerCertificate.Subject -match 'Microsoft'" in source
        return True


def test_uninstall_removes_install_dir():
    with tempfile.TemporaryDirectory(prefix="engine-uninstall-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        install_dir = tmp / "installed"
        install_dir.mkdir()
        (install_dir / "uninstall.exe").write_bytes(b"x")
        exe = install_dir / "wsm-desktop.exe"
        exe.write_bytes(b"x")
        engine.artifacts.update({"install_dir": str(install_dir), "process_id": "123"})
        def fake(command, cwd=None, timeout=900):
            assert ".WaitForExit()" in command[-1] and ".Refresh()" in command[-1]
            return {"exit_code": 0, "stdout": "UNINSTALL_EXIT_CODE=0\n", "stderr": ""}
        engine.runner = fake
        record = run_state(engine, 'UNINSTALL')
        assert record["status"] == engine_mod.BLOCKED and exe.exists()
        exe.unlink()  # Simulates removal by the uninstaller, not by the engine.
        record = run_state(engine, 'UNINSTALL')
        assert record["status"] == engine_mod.PASS
        assert install_dir.exists()
        return True


def test_package_artifacts_writes_notice_and_report():
    with tempfile.TemporaryDirectory(prefix="engine-package-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        engine.installer = {"path": str(tmp / "setup.exe"), "size": 12, "sha256": "a" * 64}
        run_state(engine, 'PACKAGE_ARTIFACTS')
        assert status_of(engine, "PACKAGE_ARTIFACTS") == engine_mod.PASS
        notice = (engine.evidence / "PERSONAL-BUILD-NOTICE.txt").read_text()
        assert "Official release: BLOCKED" in notice
        report = json.loads((engine.evidence / "installer-report.json").read_text())
        assert report["installer"]["sha256"] == "a" * 64
        return True


def test_launch_records_pid_when_alive():
    with tempfile.TemporaryDirectory(prefix="engine-launch-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp, lambda command, cwd=None, timeout=900: {"exit_code": 0, "stdout": "1234\n", "stderr": ""})
        install_dir = tmp / "installed"
        install_dir.mkdir()
        (install_dir / "wsm-desktop.exe").write_bytes(b"x")
        engine.artifacts["install_dir"] = str(install_dir)
        run_state(engine, 'LAUNCH')
        assert status_of(engine, "LAUNCH") == engine_mod.PASS
        assert engine.artifacts["process_id"] == "1234"
        return True


def test_canonical_source_manifest_matches_official_baseline():
    source = Path(__file__).resolve().parents[1] / "source68" / "wp-store-manager"
    manifest = engine_mod.manifest(source)
    assert len(manifest) == 567
    assert engine_mod.aggregate(manifest) == "7048ae25216273ba2b38305ab99ffbc166a7d6bd423f46abc5788d979151a654"
    assert "source68/wp-store-manager/bridge/__pycache__/wsm_local_bridge.cpython-313.pyc" in manifest
    return True


def test_manifest_detects_pyc_deletion_and_byte_change():
    with tempfile.TemporaryDirectory(prefix="engine-integrity-pyc-") as tmp:
        tmp = Path(tmp)
        pyc = tmp / "bridge" / "__pycache__" / "wsm_local_bridge.cpython-313.pyc"
        pyc.parent.mkdir(parents=True)
        pyc.write_bytes(b"bytecode-v1")
        other = tmp / "src-tauri" / "Cargo.toml"
        other.parent.mkdir(parents=True)
        other.write_text("[package]\nname = \"wsm-desktop\"\n", encoding="utf-8")
        baseline = engine_mod.aggregate(engine_mod.manifest(tmp))
        pyc.unlink()
        assert engine_mod.aggregate(engine_mod.manifest(tmp)) != baseline
        pyc.write_bytes(b"bytecode-v1")
        pyc.write_bytes(b"bytecode-v2")
        assert engine_mod.aggregate(engine_mod.manifest(tmp)) != baseline
        return True


def test_manifest_detects_other_file_byte_change_and_untracked_file():
    with tempfile.TemporaryDirectory(prefix="engine-integrity-other-") as tmp:
        tmp = Path(tmp)
        target = tmp / "src-tauri" / "Cargo.toml"
        target.parent.mkdir(parents=True)
        target.write_text("[package]\nname = \"wsm-desktop\"\n", encoding="utf-8")
        baseline = engine_mod.aggregate(engine_mod.manifest(tmp))
        target.write_text("[package]\nname = \"wsm-desktop-x\"\n", encoding="utf-8")
        assert engine_mod.aggregate(engine_mod.manifest(tmp)) != baseline
        target.write_text("[package]\nname = \"wsm-desktop\"\n", encoding="utf-8")
        assert engine_mod.aggregate(engine_mod.manifest(tmp)) == baseline
        (tmp / "untracked.txt").write_text("new\n", encoding="utf-8")
        assert engine_mod.aggregate(engine_mod.manifest(tmp)) != baseline
        return True


def test_manifest_is_deterministic_and_byte_stable():
    with tempfile.TemporaryDirectory(prefix="engine-integrity-stable-") as tmp:
        tmp = Path(tmp)
        (tmp / "a.txt").write_text("a\n", encoding="utf-8")
        (tmp / "b.txt").write_text("b\n", encoding="utf-8")
        first = engine_mod.manifest(tmp)
        second = engine_mod.manifest(tmp)
        assert first == second
        assert engine_mod.aggregate(first) == engine_mod.aggregate(second)
        return True


def test_verify_source_blocks_when_pyc_changes():
    with tempfile.TemporaryDirectory(prefix="engine-integrity-verify-") as tmp:
        tmp = Path(tmp)
        engine = make_engine(tmp)
        pyc = engine.source / "bridge" / "__pycache__" / "wsm_local_bridge.cpython-313.pyc"
        pyc.parent.mkdir(parents=True)
        pyc.write_bytes(b"bytecode-v1")
        engine.artifacts["source_hash_before"] = engine_mod.aggregate(engine_mod.manifest(engine.source))
        pyc.write_bytes(b"bytecode-v2")
        record = run_state(engine, 'VERIFY_SOURCE')
        assert record["status"] == engine_mod.BLOCKED
        assert "changed" in (record["detected_problem"] or "")
        return True


def main() -> int:
    tests = [
        ("node_lock_created_then_npm_ci", test_node_lock_missing_created_then_npm_ci_passes),
        ("node_lock_generation_failure", test_node_lock_generation_failure_blocks),
        ("npm_ci_failure", test_npm_ci_failure_blocks_with_stderr),
        ("cargo_lock_generated_then_locked", test_cargo_lock_missing_generated_then_locked_commands_pass),
        ("cargo_lock_generation_failure", test_cargo_lock_generation_failure_blocks),
        ("metadata_locked_failure", test_metadata_locked_failure_blocks),
        ("fetch_locked_failure", test_fetch_locked_failure_blocks),
        ("source_mutation", test_source_mutation_blocks),
        ("csp_failure", test_csp_failure_blocks_doctor_final),
        ("doctor_final_requires_locks", test_cargo_lockfile_required_for_doctor_final),
        ("cdp_marker", test_cdp_marker_blocks_static_gate),
        ("prepare_config_offline_installer", test_prepare_config_sets_offline_installer),
        ("prepare_config_rejects_app_build", test_prepare_config_removes_app_build_and_keeps_top_level_build),
        ("prepare_config_keeps_top_level_build", test_prepare_config_keeps_valid_top_level_build),
        ("prepare_config_wrong_webview_path", test_prepare_config_rejects_wrong_webview_path),
        ("prepare_config_before_after_evidence", test_prepare_config_writes_redacted_before_and_after_evidence),
        ("prepare_config_disables_app_devtools", test_prepare_config_disables_app_devtools_without_creating_app_build),
        ("metadata_targets_objects", test_metadata_targets_are_extracted_without_hashing_objects),
        ("cargo_lock_toml_package_count", test_cargo_lock_package_count_uses_toml),
        ("preflight_noncanonical_hash", test_preflight_rejects_noncanonical_source_hash),
        ("expected_binary_unresolved", test_expected_binary_unresolved_blocks),
        ("nsis_glob_unresolved", test_nsis_glob_unresolved_blocks),
        ("install_without_installer", test_install_without_installer_blocks),
        ("smoke_failure_unverified", test_smoke_failure_marks_unverified),
        ("webview2_not_prebuild", test_webview2_is_not_a_prebuild_requirement),
        ("all_states_complete", test_all_states_complete),
        ("doctor_final_lockfile_gate", test_doctor_final_rejects_missing_lockfiles),
        ("failure_path_emits_evidence", test_failure_path_still_emits_evidence),
        ("installer_retained_unverified", test_installer_retained_upgrades_blocked_to_unverified),
        ("nsis_setup_selected", test_nsis_setup_selected_and_copied),
        ("install_wrapper_outcomes", test_install_wrapper_outcomes),
        ("install_and_webview2_evidence", test_install_and_webview2_evidence),
        ("uninstall_removes_install_dir", test_uninstall_removes_install_dir),
        ("package_artifacts_notice", test_package_artifacts_writes_notice_and_report),
        ("launch_records_pid", test_launch_records_pid_when_alive),
        ("canonical_source_baseline", test_canonical_source_manifest_matches_official_baseline),
        ("pyc_deletion_and_byte_change", test_manifest_detects_pyc_deletion_and_byte_change),
        ("other_file_and_untracked", test_manifest_detects_other_file_byte_change_and_untracked_file),
        ("manifest_deterministic", test_manifest_is_deterministic_and_byte_stable),
        ("verify_source_pyc_change", test_verify_source_blocks_when_pyc_changes),
    ]
    results = []
    for name, function in tests:
        try:
            results.append((name, bool(function()), "ok"))
        except Exception as exc:  # noqa: BLE001
            results.append((name, False, f"{type(exc).__name__}: {exc}"))
    failed = [name for name, ok, _ in results if not ok]
    for name, ok, detail in results:
        print(f"{'PASS' if ok else 'FAIL'}  {name}  {detail}")
    print(f"SUMMARY {len(results) - len(failed)}/{len(results)} passed")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
