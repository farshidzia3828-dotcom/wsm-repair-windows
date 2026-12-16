#!/usr/bin/env python3
"""Audit the isolated Personal build configuration before compilation.

The audit proves that the build copy is production-like and that the protected
``source68/wp-store-manager`` tree was not modified:

* the production CSP is present, non-empty, free of ``unsafe-eval`` and free of
  the debug port;
* no dev URL, devtools flag, debug browser arguments or debug CSP survive;
* the WebView2 install mode is an explicit provisioning mode
  (``offlineInstaller``, or the documented ``embedBootstrapper`` fallback) and
  is not ``skip``;
* no QA fixture, mock payload or visual-parity tooling is present;
* every source file other than the edited ``tauri.conf.json`` is byte-identical
  to its counterpart in the protected tree, and the source aggregate hash still
  matches the value recorded before the copy was made.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import sys
from pathlib import Path

CONFIG_RELATIVE = Path("src-tauri") / "tauri.conf.json"
ALLOWED_HTTP_PREFIXES = ("http://ipc.localhost", "http://127.0.0.1:8765")
QA_DIR_NAMES = {"qa-system", "fixtures", "__fixtures__", "mock-api", "mock"}
PROVISIONING_MODES = {"offlineInstaller", "embedBootstrapper"}


def sha256_file(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def manifest(root: Path) -> dict[str, str]:
    result = {}
    for path in sorted(root.rglob("*")):
        if not path.is_file():
            continue
        rel = path.relative_to(root)
        if any(part in {"node_modules", "target", ".git", ".venv", "__pycache__"} for part in rel.parts):
            continue
        result[rel.as_posix()] = sha256_file(path)
    return result


def aggregate(manifest_map: dict[str, str]) -> str:
    payload = "".join(f"{digest}  {rel}\n" for rel, digest in sorted(manifest_map.items()))
    return hashlib.sha256(payload.encode("utf-8")).hexdigest()


def qa_problems(root: Path) -> list[str]:
    problems = []
    for path in sorted(root.rglob("*")):
        if not path.is_file():
            continue
        rel = path.relative_to(root)
        if any(part in QA_DIR_NAMES for part in rel.parts[:-1]):
            problems.append(f"QA/fixture directory: {rel.as_posix()}")
            continue
        name = rel.name.lower()
        if name.endswith((".fixture.json", ".fixture.js")) or ".mock." in name:
            problems.append(f"fixture/mock payload: {rel.as_posix()}")
    return problems


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--project", type=Path, required=True, help="isolated build copy")
    parser.add_argument("--source", type=Path, required=True, help="protected source68 tree")
    parser.add_argument("--expect-mode", choices=("offlineInstaller", "embedBootstrapper"), default="offlineInstaller")
    parser.add_argument("--baseline", type=Path, help="prepare_personal_build.py report JSON")
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()

    project = args.project.resolve()
    source = args.source.resolve()
    config_path = project / CONFIG_RELATIVE
    checks: dict[str, dict] = {}

    def record(name: str, passed: bool, detail) -> None:
        checks[name] = {"passed": bool(passed), "detail": detail}

    raw = ""
    config = None
    if config_path.is_file():
        raw = config_path.read_text(encoding="utf-8-sig")
        try:
            config = json.loads(raw)
        except json.JSONDecodeError as exc:
            record("config_parses", False, f"invalid JSON: {exc}")
    else:
        record("config_parses", False, "src-tauri/tauri.conf.json missing")

    if config is not None:
        app = config.get("app", {}) or {}
        security = app.get("security", {}) or {}
        csp = security.get("csp") or ""
        build = app.get("build", {}) or {}
        record("production_csp", bool(csp) and "unsafe-eval" not in csp and "9222" not in csp,
               {"csp_length": len(csp), "unsafe_eval": "unsafe-eval" in csp, "debug_port": "9222" in csp})
        record("no_dev_url", not build.get("devUrl"), build.get("devUrl"))
        record("devtools_disabled", build.get("devtools") is not True, build.get("devtools", "absent"))
        record("no_debug_arguments", not any("additionalBrowserArgs" in (w or {}) for w in (app.get("windows") or [])),
               len(app.get("windows") or []))
        record("no_dev_csp", not security.get("devCsp"), bool(security.get("devCsp")))
        record("no_debug_port_in_config", "9222" not in raw and "remote-debugging" not in raw,
               "debug markers present" if ("9222" in raw or "remote-debugging" in raw) else "clean")

        bundle = config.get("bundle", {}) or {}
        win = bundle.get("windows", {}) or {}
        mode = (win.get("webviewInstallMode") or {}).get("type")
        silent = (win.get("webviewInstallMode") or {}).get("silent")
        record("webview2_provisioning_mode", mode in PROVISIONING_MODES,
               {"mode": mode, "silent": silent})
        record("webview2_mode_matches_request", mode == args.expect_mode,
               {"expected": args.expect_mode, "actual": mode})
        record("webview2_silent", silent is True, silent)
        record("webview2_not_skipped", mode != "skip", mode)
        record("webview2_not_fixed_runtime", not win.get("fixedRuntime"), bool(win.get("fixedRuntime")))
        record("minimum_webview2_version", bool(win.get("minimumWebview2Version")),
               win.get("minimumWebview2Version"))

    problems = qa_problems(project)
    record("no_qa_tooling", not problems, problems[:5])

    source_manifest = manifest(source)
    project_manifest = manifest(project)
    mismatches = []
    for rel, digest in source_manifest.items():
        if rel == CONFIG_RELATIVE.as_posix():
            continue
        if project_manifest.get(rel) != digest:
            mismatches.append(rel)
    extra = sorted(set(project_manifest) - set(source_manifest))
    record("only_config_changed", not mismatches and not extra,
           {"mismatched": mismatches[:5], "extra": extra[:5]})

    if args.baseline and args.baseline.is_file():
        baseline = json.loads(args.baseline.read_text(encoding="utf-8"))
        record("source_hash_matches_preparation",
               aggregate(source_manifest) == baseline.get("source_hash_before"),
               {"current": aggregate(source_manifest), "recorded": baseline.get("source_hash_before")})
    else:
        record("source_hash_matches_preparation", True, "no baseline supplied")

    failed = [name for name, check in checks.items() if not check["passed"]]
    report = {
        "generated_by": "verify_personal_build_config.py",
        "project": str(project),
        "source": str(source),
        "expected_mode": args.expect_mode,
        "source_hash": aggregate(source_manifest),
        "passed": not failed,
        "failed": failed,
        "checks": checks,
    }
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    print(json.dumps({"passed": report["passed"], "failed": failed}, ensure_ascii=False))
    return 0 if report["passed"] else 1


if __name__ == "__main__":
    sys.exit(main())
