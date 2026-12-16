#!/usr/bin/env python3
"""Create an isolated Personal/Internal build copy and configure WebView2.

This script never writes to the protected ``source68/wp-store-manager`` tree.
It copies that tree into a caller-provided temporary directory, changes only the
copied ``src-tauri/tauri.conf.json``, and records hashes proving the source was
not modified.

The only configuration changes it makes are:

* ``bundle.windows.webviewInstallMode`` is set to
  ``{"type": "offlineInstaller", "silent": true}`` (or the explicit
  ``embedBootstrapper`` fallback), so the produced NSIS installer carries the
  WebView2 runtime and can provision it on a machine that lacks WebView2;
* debug-only knobs are removed (``app.build.devtools`` forced off,
  ``app.build.devUrl`` dropped, per-window ``additionalBrowserArgs`` dropped,
  ``app.security.devCsp`` dropped).

No QA fixture, mock API payload or visual-parity tooling is copied or added.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import shutil
import sys
from pathlib import Path

IGNORED_DIR_NAMES = {"node_modules", "target", ".git", ".venv", "__pycache__", ".pytest_cache"}
QA_DIR_NAMES = {"qa-system", "fixtures", "__fixtures__", "mock-api", "mock"}
CONFIG_RELATIVE = Path("src-tauri") / "tauri.conf.json"


def sha256_bytes(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def sha256_file(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def iter_files(root: Path):
    for path in sorted(root.rglob("*")):
        if not path.is_file():
            continue
        rel = path.relative_to(root)
        if any(part in IGNORED_DIR_NAMES for part in rel.parts):
            continue
        yield rel, path


def manifest(root: Path) -> dict[str, str]:
    return {rel.as_posix(): sha256_file(path) for rel, path in iter_files(root)}


def aggregate(manifest_map: dict[str, str]) -> str:
    payload = "".join(f"{digest}  {rel}\n" for rel, digest in sorted(manifest_map.items()))
    return sha256_bytes(payload.encode("utf-8"))


def load_config(path: Path) -> dict:
    return json.loads(path.read_text(encoding="utf-8-sig"))


def dump_config(path: Path, config: dict) -> None:
    path.write_text(json.dumps(config, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


def check_no_qa_tooling(root: Path) -> list[str]:
    """Return a description of QA-only material found in the tree (empty is clean)."""
    problems: list[str] = []
    for rel, _ in iter_files(root):
        parts = rel.parts
        if any(part in QA_DIR_NAMES for part in parts[:-1]):
            problems.append(f"QA/fixture directory in build copy: {rel}")
            continue
        name = parts[-1].lower()
        if name.endswith(".fixture.json") or name.endswith(".fixture.js") or ".mock." in name:
            problems.append(f"fixture/mock payload in build copy: {rel}")
    return problems


def configure(config: dict, mode: str) -> list[str]:
    changes: list[str] = []
    app = config.setdefault("app", {})
    security = app.setdefault("security", {})
    windows = app.setdefault("windows", [])
    build = app.setdefault("build", {})

    if build.get("devtools") is True:
        build["devtools"] = False
        changes.append("app.build.devtools: true -> false")
    if "devUrl" in build:
        build.pop("devUrl", None)
        changes.append("app.build.devUrl removed")
    if security.get("devCsp"):
        security.pop("devCsp", None)
        changes.append("app.security.devCsp removed")
    for index, window in enumerate(windows):
        if "additionalBrowserArgs" in window:
            window.pop("additionalBrowserArgs", None)
            changes.append(f"app.windows[{index}].additionalBrowserArgs removed")

    bundle = config.setdefault("bundle", {})
    win = bundle.setdefault("windows", {})
    if win.get("fixedRuntime"):
        raise SystemExit("bundle.windows.fixedRuntime is set; refusing to mix it with a provisioned runtime")
    previous = win.get("webviewInstallMode")
    win["webviewInstallMode"] = {"type": mode, "silent": True}
    if previous != win["webviewInstallMode"]:
        changes.append(f"bundle.windows.webviewInstallMode: {previous!r} -> {win['webviewInstallMode']!r}")
    if "minimumWebview2Version" not in win:
        changes.append("bundle.windows.minimumWebview2Version absent (not added)")
    return changes


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--source", type=Path, required=True, help="protected source68/wp-store-manager tree")
    parser.add_argument("--output", type=Path, required=True, help="fresh temporary build copy")
    parser.add_argument("--mode", choices=("offlineInstaller", "embedBootstrapper"), default="offlineInstaller")
    parser.add_argument("--report", type=Path, required=True, help="JSON report path")
    args = parser.parse_args()

    source = args.source.resolve()
    output = args.output.resolve()
    if not source.is_dir():
        raise SystemExit(f"source tree missing: {source}")
    if output == source or source in output.parents:
        raise SystemExit("refusing to copy a tree into itself")
    if output.exists() and any(output.iterdir()):
        raise SystemExit(f"output directory is not empty: {output}")
    if not (source / CONFIG_RELATIVE).is_file():
        raise SystemExit(f"tauri config missing in source: {source / CONFIG_RELATIVE}")

    before = manifest(source)
    output.mkdir(parents=True, exist_ok=True)
    shutil.copytree(
        source,
        output,
        dirs_exist_ok=True,
        ignore=shutil.ignore_patterns(*[f"*{name}*" for name in IGNORED_DIR_NAMES]),
    )

    problems = check_no_qa_tooling(output)
    if problems:
        raise SystemExit("QA-only material present in the build copy:\n  " + "\n  ".join(problems[:10]))

    config_path = output / CONFIG_RELATIVE
    config = load_config(config_path)
    try:
        changes = configure(config, args.mode)
    except SystemExit as exc:
        raise SystemExit(str(exc))
    dump_config(config_path, config)

    after = manifest(source)
    if before != after:
        changed = sorted(set(before) ^ set(after) | {key for key in before if before.get(key) != after.get(key)})
        raise SystemExit("source tree changed during preparation: " + ", ".join(changed[:10]))

    copy_manifest = manifest(output)
    report = {
        "generated_by": "prepare_personal_build.py",
        "mode": args.mode,
        "source": str(source),
        "output": str(output),
        "source_files": len(before),
        "source_hash_before": aggregate(before),
        "source_hash_after": aggregate(after),
        "source_unchanged": before == after,
        "copy_files": len(copy_manifest),
        "copy_hash": aggregate(copy_manifest),
        "config_path": str(config_path),
        "changes": changes,
    }
    args.report.parent.mkdir(parents=True, exist_ok=True)
    args.report.write_text(json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    print(json.dumps({"mode": args.mode, "source_unchanged": before == after,
                      "source_hash": report["source_hash_before"], "changes": changes},
                     ensure_ascii=False))
    return 0


if __name__ == "__main__":
    sys.exit(main())
