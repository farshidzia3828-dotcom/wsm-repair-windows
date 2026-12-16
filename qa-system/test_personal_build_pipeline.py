#!/usr/bin/env python3
"""Local (Linux-safe) tests for the Personal build preparation pipeline.

These tests use temporary synthetic trees. They never touch the real
``source68/wp-store-manager`` tree and never claim a Windows PASS: they validate
the copy/configuration/audit logic that runs on the Windows runner.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
PREPARE = HERE / "prepare_personal_build.py"
VERIFY = HERE / "verify_personal_build_config.py"

PRODUCTION_CONFIG = {
    "productName": "WP Store Manager",
    "version": "2.3.0",
    "identifier": "ir.rointan.wsm.desktop",
    "build": {},
    "app": {
        "withGlobalTauri": False,
        "windows": [{"label": "main", "title": "WP Store Manager", "width": 1440, "height": 900}],
        "security": {
            "capabilities": ["default"],
            "csp": "default-src 'self'; base-uri 'self'; object-src 'none'; script-src 'self'",
        },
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


def write_config(root: Path, config: dict) -> Path:
    path = root / "src-tauri" / "tauri.conf.json"
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(config, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    return path


def make_source(root: Path) -> Path:
    (root / "src").mkdir(parents=True, exist_ok=True)
    (root / "src" / "main.rs").write_text("fn main() {}\n", encoding="utf-8")
    (root / "wsm-app" / "dist").mkdir(parents=True, exist_ok=True)
    (root / "wsm-app" / "dist" / "index.html").write_text("<html></html>\n", encoding="utf-8")
    write_config(root, json.loads(json.dumps(PRODUCTION_CONFIG)))
    return root


def run(command):
    return subprocess.run([sys.executable, *command], capture_output=True, text=True)


def expect_ok(label, command, check):
    result = run(command)
    ok = result.returncode == 0 and check(result)
    return label, ok, (result.stdout or result.stderr).strip().splitlines()[-1][:160] if (result.stdout or result.stderr).strip() else ""


def expect_fail(label, command, needle=None):
    result = run(command)
    ok = result.returncode != 0 and (needle is None or needle in (result.stdout + result.stderr))
    detail = (result.stdout or result.stderr).strip().splitlines()[-1][:160]
    return label, ok, detail


def main() -> int:
    tests: list[tuple[str, bool, str]] = []
    with tempfile.TemporaryDirectory(prefix="personal-pipeline-") as tmp:
        base = Path(tmp)
        source = make_source(base / "source")
        output = base / "copy"
        report = base / "prepare.json"
        audit = base / "audit.json"

        # 1. prepare copies, configures and leaves the source untouched.
        result = run([str(PREPARE), "--source", str(source), "--output", str(output),
                      "--mode", "offlineInstaller", "--report", str(report)])
        config = json.loads((output / "src-tauri" / "tauri.conf.json").read_text(encoding="utf-8"))
        original = json.loads((source / "src-tauri" / "tauri.conf.json").read_text(encoding="utf-8"))
        prepared_config = (output / "src-tauri" / "tauri.conf.json").read_text(encoding="utf-8")
        tests.append(("prepare_ok", result.returncode == 0
                       and config["bundle"]["windows"]["webviewInstallMode"] == {"type": "offlineInstaller", "silent": True}
                       and original["bundle"]["windows"]["webviewInstallMode"]["type"] == "downloadBootstrapper"
                       and json.loads(report.read_text(encoding="utf-8"))["source_unchanged"] is True,
                       (result.stdout or result.stderr).strip().splitlines()[-1][:160]))

        # 2. audit accepts the prepared copy.
        result = run([str(VERIFY), "--project", str(output), "--source", str(source),
                      "--expect-mode", "offlineInstaller", "--baseline", str(report), "--output", str(audit)])
        tests.append(("verify_ok", result.returncode == 0 and json.loads(audit.read_text(encoding="utf-8"))["passed"] is True,
                       (result.stdout or result.stderr).strip().splitlines()[-1][:160]))

        # 3. missing CSP is rejected.
        cfg = json.loads((output / "src-tauri" / "tauri.conf.json").read_text(encoding="utf-8"))
        cfg["app"]["security"]["csp"] = ""
        write_config(output, cfg)
        result = run([str(VERIFY), "--project", str(output), "--source", str(source), "--output", str(base / "a1.json")])
        tests.append(("verify_rejects_missing_csp", result.returncode != 0 and "production_csp" in result.stdout,
                       (result.stdout or result.stderr).strip().splitlines()[-1][:160]))
        (output / "src-tauri" / "tauri.conf.json").write_text(prepared_config, encoding="utf-8")

        # 4. unsafe-eval is rejected.
        cfg = json.loads((output / "src-tauri" / "tauri.conf.json").read_text(encoding="utf-8"))
        cfg["app"]["security"]["csp"] = "default-src 'self'; script-src 'self' 'unsafe-eval'"
        write_config(output, cfg)
        result = run([str(VERIFY), "--project", str(output), "--source", str(source), "--output", str(base / "a2.json")])
        tests.append(("verify_rejects_unsafe_eval", result.returncode != 0 and "production_csp" in result.stdout,
                       (result.stdout or result.stderr).strip().splitlines()[-1][:160]))
        (output / "src-tauri" / "tauri.conf.json").write_text(prepared_config, encoding="utf-8")

        # 5. debug port in the config is rejected.
        cfg = json.loads((output / "src-tauri" / "tauri.conf.json").read_text(encoding="utf-8"))
        cfg["app"]["windows"][0]["additionalBrowserArgs"] = ["--remote-debugging-port=9222"]
        write_config(output, cfg)
        result = run([str(VERIFY), "--project", str(output), "--source", str(source), "--output", str(base / "a3.json")])
        tests.append(("verify_rejects_debug_arguments", result.returncode != 0 and "no_debug_arguments" in result.stdout,
                       (result.stdout or result.stderr).strip().splitlines()[-1][:160]))
        (output / "src-tauri" / "tauri.conf.json").write_text(prepared_config, encoding="utf-8")

        # 6. skip mode is rejected.
        cfg = json.loads((output / "src-tauri" / "tauri.conf.json").read_text(encoding="utf-8"))
        cfg["bundle"]["windows"]["webviewInstallMode"] = {"type": "skip"}
        write_config(output, cfg)
        result = run([str(VERIFY), "--project", str(output), "--source", str(source), "--output", str(base / "a4.json")])
        tests.append(("verify_rejects_skip_mode", result.returncode != 0 and "webview2_not_skipped" in result.stdout,
                       (result.stdout or result.stderr).strip().splitlines()[-1][:160]))
        (output / "src-tauri" / "tauri.conf.json").write_text(prepared_config, encoding="utf-8")

        # 7. wrong expected mode is rejected.
        result = run([str(VERIFY), "--project", str(output), "--source", str(source),
                      "--expect-mode", "embedBootstrapper", "--output", str(base / "a5.json")])
        tests.append(("verify_rejects_mode_mismatch", result.returncode != 0 and "webview2_mode_matches_request" in result.stdout,
                       (result.stdout or result.stderr).strip().splitlines()[-1][:160]))

        # 8. fixture payloads in the build copy are rejected.
        (output / "qa-system").mkdir(exist_ok=True)
        (output / "qa-system" / "gate23-scenarios.json").write_text("[]\n", encoding="utf-8")
        result = run([str(VERIFY), "--project", str(output), "--source", str(source), "--output", str(base / "a6.json")])
        tests.append(("verify_rejects_qa_tooling", result.returncode != 0 and "no_qa_tooling" in result.stdout,
                       (result.stdout or result.stderr).strip().splitlines()[-1][:160]))
        shutil.rmtree(output / "qa-system")

        # 9. source mutation after preparation is detected.
        (output / "src" / "main.rs").write_text("fn main() { /* edited */ }\n", encoding="utf-8")
        result = run([str(VERIFY), "--project", str(output), "--source", str(source), "--output", str(base / "a7.json")])
        tests.append(("verify_rejects_source_mutation", result.returncode != 0 and "only_config_changed" in result.stdout,
                       (result.stdout or result.stderr).strip().splitlines()[-1][:160]))

        # 10. a source tree that already contains QA tooling is refused.
        qa_source = make_source(base / "qa-source")
        (qa_source / "fixtures").mkdir(exist_ok=True)
        (qa_source / "fixtures" / "payload.json").write_text("{}\n", encoding="utf-8")
        result = run([str(PREPARE), "--source", str(qa_source), "--output", str(base / "qa-copy"),
                      "--report", str(base / "qa-report.json")])
        tests.append(("prepare_rejects_qa_source", result.returncode != 0 and "QA-only" in (result.stdout + result.stderr),
                       (result.stdout or result.stderr).strip().splitlines()[-1][:160]))

        # 11. malformed config is refused.
        bad_source = make_source(base / "bad-source")
        (bad_source / "src-tauri" / "tauri.conf.json").write_text("{not json\n", encoding="utf-8")
        result = run([str(PREPARE), "--source", str(bad_source), "--output", str(base / "bad-copy"),
                      "--report", str(base / "bad-report.json")])
        tests.append(("prepare_rejects_malformed_config", result.returncode != 0,
                       (result.stdout or result.stderr).strip().splitlines()[-1][:160]))

        # 12. copying a tree into itself is refused.
        result = run([str(PREPARE), "--source", str(source), "--output", str(source / "nested"),
                      "--report", str(base / "nested-report.json")])
        tests.append(("prepare_rejects_nested_output", result.returncode != 0,
                       (result.stdout or result.stderr).strip().splitlines()[-1][:160]))

        # 13. top-level build settings survive; app.devtools is disabled; no app.build is introduced.
        top_source = make_source(base / "top-source")
        top_config_path = top_source / "src-tauri" / "tauri.conf.json"
        top_config = json.loads(top_config_path.read_text(encoding="utf-8"))
        top_config["build"] = {"frontendDist": "../wsm-app/dist"}
        top_config["app"]["devtools"] = True
        top_config_path.write_text(json.dumps(top_config, indent=2) + "\n", encoding="utf-8")
        result = run([str(PREPARE), "--source", str(top_source), "--output", str(base / "top-copy"),
                      "--mode", "offlineInstaller", "--report", str(base / "top-report.json")])
        prepared = json.loads((base / "top-copy" / "src-tauri" / "tauri.conf.json").read_text(encoding="utf-8")) if result.returncode == 0 else {}
        tests.append(("prepare_preserves_top_level_build",
                      result.returncode == 0 and "build" not in prepared.get("app", {})
                      and prepared.get("build") == {"frontendDist": "../wsm-app/dist"}
                      and prepared.get("app", {}).get("devtools") is False
                      and prepared.get("bundle", {}).get("windows", {}).get("webviewInstallMode", {}).get("type") == "offlineInstaller",
                      (result.stdout or result.stderr).strip().splitlines()[-1][:160]))

    failed = [name for name, ok, _ in tests if not ok]
    for name, ok, detail in tests:
        print(f"{'PASS' if ok else 'FAIL'}  {name}  {detail}")
    print(f"SUMMARY {len(tests) - len(failed)}/{len(tests)} passed")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
