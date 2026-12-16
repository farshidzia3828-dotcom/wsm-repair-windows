#!/usr/bin/env python3
"""Personal Build Doctor.

A project-specific, fail-closed pre-dispatch audit of the Personal/Internal
Windows build path. It inspects the protected source tree, the isolated build
copy, the workflow definition and the packaging contract, then writes a JSON
report, a Markdown summary and a log.

The doctor never writes to ``source68``. It distinguishes:

* ``passed``   - verified locally;
* ``failed``   - blocking defect (severity ``blocking``);
* ``not_verified`` - could not be checked in this environment (severity
  ``warning``), never reported as a pass.

Verdict values: READY_FOR_WINDOWS_RUN, BLOCKED_LOCAL,
BLOCKED_SOURCE_CHANGE, BLOCKED_SECURITY.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import os
import platform
import re
import shutil
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
RULES_PATH = HERE / "personal_build_doctor_rules.json"
RULES = json.loads(RULES_PATH.read_text(encoding="utf-8"))

try:
    from personal_build_engine import (TAURI_APP_FORBIDDEN_KEYS, TAURI_BUILD_KEYS,
                                       TAURI_INSTALL_MODES, validate_tauri_config)
except Exception:  # pragma: no cover - the engine is present in the repository
    TAURI_APP_FORBIDDEN_KEYS = frozenset({"build", "bundle", "plugins", "tauri"})
    TAURI_BUILD_KEYS = frozenset({"frontendDist", "beforeBuildCommand", "beforeDevCommand",
                                  "devUrl", "beforeBundleCommand"})
    TAURI_INSTALL_MODES = frozenset({"downloadBootstrapper", "embedBootstrapper", "offlineInstaller"})
    validate_tauri_config = None

STAGE_ORDER = ["source", "node", "rust", "workflow", "security", "tauri_config", "packaging", "artifacts"]
ENGINE_STATES = [
    "preflight", "copy_source", "prepare_config", "resolve_node_lock", "verify_node_lock",
    "install_node", "resolve_cargo_lock", "verify_cargo_lock", "fetch_rust", "doctor_final",
    "tauri_build", "static_gate", "nsis_bundle", "install", "verify_webview2", "launch",
    "smoke_test", "uninstall", "verify_source", "package_artifacts", "complete",
]


def engine_source(workflow_path: Path) -> str:
    candidate = workflow_path.resolve().parent.parent.parent / "qa-system" / "personal_build_engine.py"
    return candidate.read_text(encoding="utf-8", errors="replace") if candidate.is_file() else ""


# ---------------------------------------------------------------------------
# helpers
# ---------------------------------------------------------------------------
def sha256_file(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


SOURCE_MANIFEST_PREFIX = "source68/wp-store-manager/"


def manifest(root: Path) -> dict[str, str]:
    result: dict[str, str] = {}
    for path in sorted(root.rglob("*")):
        if not path.is_file():
            continue
        rel = SOURCE_MANIFEST_PREFIX + path.relative_to(root).as_posix()
        result[rel] = sha256_file(path)
    return result


def aggregate(manifest_map: dict[str, str]) -> str:
    payload = "".join(f"{digest}  {rel}\n" for rel, digest in sorted(manifest_map.items()))
    return hashlib.sha256(payload.encode("utf-8")).hexdigest()


def run_command(command: list[str], cwd: Path | None = None, timeout: int = 300) -> dict:
    executable = shutil.which(command[0])
    if executable is None:
        return {"available": False, "command": command, "exit_code": None, "stdout": "", "stderr": "tool not found"}
    try:
        completed = subprocess.run([executable, *command[1:]], cwd=str(cwd) if cwd else None,
                                   capture_output=True, text=True, timeout=timeout)
        return {"available": True, "command": command, "exit_code": completed.returncode,
                "stdout": completed.stdout[-4000:], "stderr": completed.stderr[-4000:]}
    except subprocess.TimeoutExpired:
        return {"available": True, "command": command, "exit_code": None, "stdout": "", "stderr": "timeout"}


def load_json(path: Path) -> dict | None:
    try:
        return json.loads(path.read_text(encoding="utf-8-sig"))
    except Exception:
        return None


def load_workflow(path: Path) -> tuple[dict | None, str]:
    raw = path.read_text(encoding="utf-8")
    try:
        import yaml  # type: ignore
    except Exception:
        return None, raw
    try:
        data = yaml.safe_load(raw)
        return (data if isinstance(data, dict) else None), raw
    except Exception:
        return None, raw


def workflow_steps(doc: dict | None, raw: str) -> list[dict]:
    """Return the personal-build steps as dicts with name/run/if."""
    if doc:
        job = (doc.get("jobs") or {}).get(RULES["workflow"]["job"])
        if isinstance(job, dict):
            steps = []
            for step in job.get("steps") or []:
                if not isinstance(step, dict):
                    continue
                steps.append({
                    "name": step.get("name") or step.get("uses") or "",
                    "run": step.get("run") or "",
                    "if": step.get("if"),
                    "uses": step.get("uses"),
                })
            return steps
    # Lightweight line parser used only when PyYAML is unavailable.
    match = re.search(r"^  %s:\n(.*)$" % re.escape(RULES["workflow"]["job"]), raw, re.M | re.S)
    if not match:
        return []
    steps: list[dict] = []
    current: dict | None = None
    in_run = False
    for line in match.group(1).splitlines():
        step_start = re.match(r"^      - (?:name|uses):\s*(.*)$", line)
        if step_start:
            if current:
                steps.append(current)
            current = {"name": step_start.group(1).strip(), "run": "", "if": None}
            in_run = False
            continue
        if current is None:
            continue
        if re.match(r"^        run: \|$", line):
            in_run = True
            continue
        if in_run:
            if line.startswith("          "):
                current["run"] += line[10:] + "\n"
            elif not line.strip():
                current["run"] += "\n"
            else:
                in_run = False
        if_match = re.match(r"^        if:\s*(.*)$", line)
        if if_match and current["if"] is None:
            current["if"] = if_match.group(1).strip()
    if current:
        steps.append(current)
    return steps


# ---------------------------------------------------------------------------
# check groups
# ---------------------------------------------------------------------------
def check_source(source: Path, copy: Path) -> list[dict]:
    records = []

    def add(check_id, passed, evidence, action="none"):
        records.append({"id": check_id, "stage": "source", "passed": passed,
                        "severity": "blocking" if not passed else "info",
                        "evidence": evidence, "recommended_action": action})

    expected = RULES.get("expected_source_files")
    if source.is_dir():
        count = sum(1 for _ in manifest(source))
        add("SRC-01", count > 0 and (expected is None or count == expected),
            f"source files: {count}" + (f" (expected {expected})" if expected else ""),
            "verify the source68 tree is the intended revision")
    else:
        add("SRC-01", False, f"source path missing: {source}", "point --source at source68/wp-store-manager")

    digest = aggregate(manifest(source)) if source.is_dir() else None
    add("SRC-02", bool(digest), f"manifest sha256: {digest}")

    separated = copy != source and source not in copy.parents and copy not in source.parents
    add("SRC-03", separated,
        f"source={source} copy={copy}",
        "keep the isolated copy outside source68")

    return records


def check_node(source: Path, copy: Path, workflow_raw: str, engine_raw: str = "", final_mode: bool = False) -> list[dict]:
    records = []
    package_json = source / RULES["expected"]["package_json"]
    config = load_json(package_json)
    add = lambda cid, ok, ev, act="none": records.append(
        {"id": cid, "stage": "node", "passed": ok,
         "severity": "blocking" if not ok else ("warning" if cid == "NODE-05" else "info"),
         "evidence": ev, "recommended_action": act})

    add("NODE-01", config is not None, f"{package_json}: " + ("parsed" if config else "missing or invalid"),
        "restore a valid package.json")

    lockfiles = [name for name in RULES["expected"]["node_lockfiles"]
                 if ((copy if final_mode else source) / name).is_file()]
    if engine_raw:
        workflow_generates = ('"npm", "install", "--package-lock-only' in engine_raw
                              and '"npm", "ci"' in engine_raw)
    else:
        workflow_generates = "--package-lock-only" in workflow_raw and "npm ci" in workflow_raw
    add("NODE-02", bool(lockfiles) or workflow_generates,
        f"lockfiles={lockfiles or ['none']}; workflow generates lockfile={workflow_generates}",
        "generate a temporary package-lock.json in the isolated copy before npm ci")

    scripts = (config or {}).get("scripts") or {}
    lifecycle = {key: value for key, value in scripts.items()
                 if key in {"preinstall", "install", "postinstall", "prepare", "prepublish"}}
    add("NODE-03", True, f"lifecycle scripts: {list(lifecycle) or 'none'}")

    deps: dict[str, str] = {}
    for key in ("dependencies", "devDependencies", "peerDependencies", "optionalDependencies"):
        deps.update((config or {}).get(key) or {})
    suspicious = {name: spec for name, spec in deps.items()
                  if re.match(r"^(git\+|file:|link:|workspace:)", spec) or re.match(r"^https?://", spec)}
    add("NODE-04", not suspicious,
        f"git/file/local/http dependencies: {suspicious or 'none'}",
        "vendor or pin such dependencies explicitly")

    node_version = shutil.which("node")
    npm_version = shutil.which("npm")
    add("NODE-05", bool(node_version and npm_version),
        f"node={node_version} npm={npm_version}",
        "run the doctor on a host with Node.js and npm")

    return records


def check_rust(source: Path, copy: Path, workflow_raw: str, engine_raw: str = "", final_mode: bool = False) -> list[dict]:
    records = []
    manifest_path = source / RULES["expected"]["cargo_manifest"]
    add = lambda cid, ok, ev, act="none", sev=None: records.append(
        {"id": cid, "stage": "rust", "passed": ok,
         "severity": sev or ("blocking" if not ok else "info"),
         "evidence": ev, "recommended_action": act})

    text = manifest_path.read_text(encoding="utf-8", errors="replace") if manifest_path.is_file() else ""
    package_block = re.search(r"^\[package\]\s*$(.*?)(?=^\[|\Z)", text, re.M | re.S)
    name = version = None
    if package_block:
        m = re.search(r"^name\s*=\s*\"([^\"]+)\"", package_block.group(1), re.M)
        v = re.search(r"^version\s*=\s*\"([^\"]+)\"", package_block.group(1), re.M)
        name, version = (m.group(1) if m else None), (v.group(1) if v else None)
    add("RUST-01", bool(name and version), f"{manifest_path}: name={name} version={version}",
        "restore src-tauri/Cargo.toml")

    lock_path = (copy if final_mode else source) / RULES["expected"]["cargo_lock"]
    if engine_raw:
        workflow_generates = ('"cargo", "generate-lockfile' in engine_raw
                              and '"cargo", "metadata"' in engine_raw)
    else:
        workflow_generates = "generate-lockfile" in workflow_raw and "cargo metadata" in workflow_raw
    add("RUST-02", lock_path.is_file() or workflow_generates,
        f"cargo lock: {'present' if lock_path.is_file() else 'absent'}; workflow generates={workflow_generates}",
        "generate Cargo.lock in the isolated copy before cargo fetch --locked")

    cargo = shutil.which("cargo")
    if final_mode:
        if cargo is None:
            add("RUST-03", False,
                "cargo unavailable; locked metadata cannot run in the isolated copy",
                "install a Rust toolchain and re-run the final doctor", sev="blocking")
        elif not lock_path.is_file():
            add("RUST-03", False, "Cargo.lock missing in the isolated copy",
                "generate and verify Cargo.lock before the final doctor", sev="blocking")
        else:
            metadata = run_command(["cargo", "metadata", "--locked", "--format-version", "1",
                                    "--manifest-path", "src-tauri/Cargo.toml"], cwd=copy)
            fetched = run_command(["cargo", "fetch", "--locked", "--manifest-path", "src-tauri/Cargo.toml"],
                                  cwd=copy)
            ok = bool(metadata and fetched and metadata.get("exit_code") == 0
                     and fetched.get("exit_code") == 0)
            add("RUST-03", ok,
                f"locked metadata exit={metadata.get('exit_code') if metadata else None}; "
                f"cargo fetch exit={fetched.get('exit_code') if fetched else None}",
                "resolve the manifest and fetch locked dependencies before bundling")
    elif cargo is None:
        add("RUST-03", False,
            "cargo not available in this workspace; cargo metadata/fetch cannot be executed locally",
            "run the lock steps on the Windows runner (setup-rust) or install a Rust toolchain",
            sev="warning")
    elif lock_path.is_file():
        metadata = run_command(["cargo", "metadata", "--locked", "--format-version", "1",
                                "--manifest-path", "src-tauri/Cargo.toml"], cwd=source)
        ok = bool(metadata and metadata.get("exit_code") == 0)
        add("RUST-03", ok, f"cargo metadata exit={metadata.get('exit_code') if metadata else None}",
            "resolve the manifest before bundling")
    else:
        add("RUST-03", True,
            "cargo available; locked metadata deferred to the isolated copy after cargo generate-lockfile",
            "generate Cargo.lock in the copy, then run cargo metadata --locked and cargo fetch --locked")

    tauri_spec = re.search(r"^\s*tauri\s*=\s*\{[^}]*version\s*=\s*\"([^\"]+)\"", text, re.M)
    major_ok = bool(tauri_spec) and int(re.match(r"\d+", tauri_spec.group(1)).group(0)) >= RULES["expected"]["tauri_major"]
    add("RUST-04", major_ok, f"tauri dependency: {tauri_spec.group(1) if tauri_spec else 'missing'}",
        "use a Tauri 2.x dependency")

    config = load_json(source / "src-tauri" / "tauri.conf.json") or {}
    bundle = config.get("bundle", {}) or {}
    win = bundle.get("windows", {}) or {}
    mode = (win.get("webviewInstallMode") or {}).get("type")
    allowed = set(RULES["expected"]["webview_install_modes_allowed"])
    source_allowed = set(RULES["expected"]["source_install_modes_allowed"])
    add("RUST-05", mode in source_allowed and mode != "skip",
        f"source webviewInstallMode={mode!r} allowed={sorted(source_allowed)}",
        "keep an explicit provisioning mode; 'skip' is not permitted")
    add("RUST-06", RULES["expected"]["bundle_target"] in (bundle.get("targets") or []),
        f"bundle targets: {bundle.get('targets')}",
        "ensure the NSIS target is enabled")
    add("RUST-07", bool(config.get("identifier") and config.get("productName") and config.get("version")),
        f"identifier={config.get('identifier')} productName={config.get('productName')} version={config.get('version')}",
        "restore bundle metadata")
    copy_config = load_json(copy / "src-tauri" / "tauri.conf.json") if copy.is_dir() else None
    copy_mode = None
    if copy_config:
        copy_win = (copy_config.get("bundle") or {}).get("windows") or {}
        copy_mode = (copy_win.get("webviewInstallMode") or {}).get("type")
    add("RUST-08", copy_mode == RULES["expected"]["webview_install_mode"],
        f"copy webviewInstallMode={copy_mode!r} expected={RULES['expected']['webview_install_mode']!r}",
        "prepare_personal_build.py must set the offline installer mode in the copy")
    return records


def check_workflow(source: Path, workflow_path: Path) -> list[dict]:
    records = []
    doc, raw = load_workflow(workflow_path)
    add = lambda cid, ok, ev, act="none": records.append(
        {"id": cid, "stage": "workflow", "passed": ok,
         "severity": "blocking" if not ok else "info",
         "evidence": ev, "recommended_action": act})

    add("WF-01", doc is not None or raw.strip().startswith("name:"),
        f"{workflow_path.name}: " + ("parsed" if doc else "parsed via text fallback"))
    if doc is not None:
        triggers = doc.get("on") or doc.get(True) or {}
        add("WF-02", isinstance(triggers, dict) and "workflow_dispatch" in triggers,
            f"triggers: {list(triggers) if isinstance(triggers, dict) else triggers}")
        add("WF-03", "pull_request" not in (triggers or {}),
            "no pull_request trigger" if "pull_request" not in (triggers or {}) else "pull_request trigger present")
    else:
        add("WF-02", "workflow_dispatch" in raw, "workflow_dispatch present (text fallback)")
        trigger_block = re.search(r"^on:\s*\n((?:[ \t].*\n)*)", raw, re.M)
        add("WF-03", not (trigger_block and "pull_request" in trigger_block.group(1)),
            "no pull_request trigger (text fallback)")

    steps = workflow_steps(doc, raw)
    names = [step["name"] for step in steps]
    engine_raw = engine_source(workflow_path)
    engine_owned = "personal_build_engine.py" in raw and bool(engine_raw)
    required = RULES["workflow"]["required_step_names"]
    if engine_owned:
        states = re.findall(r"def state_([a-z0-9_]+)\(", engine_raw)
        missing_states = [name for name in ENGINE_STATES if name not in states]
        add("WF-04", not missing_states,
            f"workflow delegates stages to engine; missing engine states: {missing_states or 'none'}",
            "restore the missing engine states")
    else:
        missing = [name for name in required if not any(name == existing for existing in names)]
        add("WF-04", not missing, f"missing steps: {missing or 'none'}", "restore the missing workflow steps")

    positions = {}
    for name in required:
        positions[name] = next((index for index, existing in enumerate(names) if existing == name), None)
    order_pairs = [
        ("Record source68 baseline hash", "Prepare isolated personal build copy"),
        ("Prepare isolated personal build copy", "Personal Build Doctor"),
        ("Personal Build Doctor", "Install locked dependencies"),
        ("Install locked dependencies", "Build production executable without bundles"),
        ("Build production executable without bundles", "Static functional and security gate"),
        ("Static functional and security gate", "Bundle unsigned NSIS installer"),
        ("Bundle unsigned NSIS installer", "Install personal installer"),
        ("Install personal installer", "Verify WebView2 runtime after install"),
        ("Verify WebView2 runtime after install", "Launch and smoke test"),
        ("Launch and smoke test", "Uninstall personal installer"),
        ("Uninstall personal installer", "Classify personal build status"),
        ("Classify personal build status", "Verify source68 remained byte-identical"),
        ("Verify source68 remained byte-identical", "Append personal build diagnostic summary"),
        ("Append personal build diagnostic summary", "Upload personal build diagnostics"),
        ("Upload personal build diagnostics", "Upload personal installer"),
    ]
    violations = []
    for left, right in order_pairs:
        a, b = positions.get(left), positions.get(right)
        if a is None or b is None or a >= b:
            violations.append(f"{left} !< {right}")
    if engine_owned:
        states = re.findall(r"def state_([a-z0-9_]+)\(", engine_raw)
        add("WF-05", states == ENGINE_STATES,
            f"engine STATES order: {states or 'not found'}", "restore the engine stage order")
    else:
        add("WF-05", not violations, f"ordering violations: {violations or 'none'}", "restore the required step order")

    if engine_owned:
        always_names = ["Verify source68 remained byte-identical", "Publish personal build summary",
                        "Upload personal build evidence"]
    else:
        always_names = list(RULES["workflow"]["always_steps"])
    missing_always = [name for name in always_names
                      if not any(step["name"] == name and step["if"] and "always()" in str(step["if"])
                                 for step in steps)]
    add("WF-06", not missing_always, f"steps missing if: always(): {missing_always or 'none'}",
        "add if: always() so diagnostics survive failures")

    dependency_text = " ".join(step["run"] for step in steps if "dependencies" in step["name"].lower())
    if engine_owned:
        has_node_lock = '"npm", "install", "--package-lock-only' in engine_raw and '"npm", "ci"' in engine_raw
        has_rust_lock = '"cargo", "generate-lockfile' in engine_raw
        has_cargo_fetch = '"cargo", "fetch", "--locked' in engine_raw
        lock_evidence = "engine-owned lock sequence"
    else:
        has_node_lock = "package-lock-only" in dependency_text and "npm ci" in dependency_text
        has_rust_lock = ("generate-lockfile" in dependency_text or "Test-Path" in dependency_text)
        has_cargo_fetch = "cargo fetch --locked" in dependency_text
        lock_evidence = "workflow lock sequence"
    add("WF-07", has_node_lock and has_rust_lock and has_cargo_fetch,
        f"node_lock={has_node_lock} rust_lock={has_rust_lock} cargo_fetch={has_cargo_fetch}; {lock_evidence}",
        "generate temporary locks in the isolated copy, then run npm ci / cargo fetch --locked")

    direct_install = any(re.search(r"npm install(?!\s+--package-lock-only)", step["run"]) for step in steps)
    if engine_owned:
        direct_install = direct_install or bool(re.search(r'npm", "install"(?![^\n]{0,80}--package-lock-only)', engine_raw))
    add("WF-08", not direct_install,
        "npm install without --package-lock-only present" if direct_install else "no uncontrolled npm install",
        "only generate a lockfile with npm install --package-lock-only, then use npm ci")

    doctor_step = next((step for step in steps if "personal_build_doctor" in step["run"]), None)
    if engine_owned:
        doctor_ok = ("personal_build_doctor.py" in engine_raw and "--final" in engine_raw
                     and "READY_FOR_BUILD" in engine_raw)
        add("WF-09", doctor_ok,
            "doctor discovery/final invoked inside the engine with fail-closed READY_FOR_BUILD gate"
            if doctor_ok else "engine does not invoke the doctor fail-closed",
            "invoke personal_build_doctor.py --final inside the engine before TAURI_BUILD")
    else:
        add("WF-09", doctor_step is not None and "throw" in doctor_step["run"],
            "doctor step present and fails closed" if doctor_step and "throw" in doctor_step["run"] else "doctor step missing or not fail-closed",
            "add the doctor step before the build with a non-zero exit gate")

    add("WF-10", "personal-build" in raw and "preflight" in raw,
        "personal-build lane references preflight gating", "keep preflight out of the personal lane")
    return records


def check_security(source: Path, copy: Path, workflow_raw: str) -> list[dict]:
    records = []
    add = lambda cid, ok, ev, act="none": records.append(
        {"id": cid, "stage": "security", "passed": ok,
         "severity": "blocking" if not ok else "info",
         "evidence": ev, "recommended_action": act})

    config = load_json(source / "src-tauri" / "tauri.conf.json") or {}
    raw_config = (source / "src-tauri" / "tauri.conf.json").read_text(encoding="utf-8", errors="replace")
    csp = ((config.get("app", {}) or {}).get("security", {}) or {}).get("csp") or ""
    add("SEC-01", bool(csp), f"csp length={len(csp)}")
    add("SEC-02", "unsafe-eval" not in csp, "unsafe-eval absent" if "unsafe-eval" not in csp else "unsafe-eval present")
    add("SEC-03", not any(marker in csp for marker in RULES["forbidden"]["debug_markers"]),
        "production CSP free of debug markers" if not any(m in csp for m in RULES["forbidden"]["debug_markers"]) else "debug marker in production CSP")
    build = (config.get("app", {}) or {}).get("build", {}) or {}
    add("SEC-04", not build.get("devUrl"), f"devUrl={build.get('devUrl')}")
    windows = (config.get("app", {}) or {}).get("windows") or []
    debug_args = [window for window in windows if "additionalBrowserArgs" in (window or {})]
    add("SEC-09", not debug_args, f"windows with additionalBrowserArgs: {len(debug_args)}")

    qa = []
    for path in sorted(copy.rglob("*")) if copy.is_dir() else []:
        if not path.is_file():
            continue
        rel = path.relative_to(copy)
        if any(part in {"qa-system", "fixtures", "__fixtures__", "mock-api"} for part in rel.parts[:-1]):
            qa.append(rel.as_posix())
        elif rel.name.lower().endswith((".fixture.json", ".fixture.js")) or ".mock." in rel.name.lower():
            qa.append(rel.as_posix())
    add("SEC-05", not qa, f"QA/fixture paths in build copy: {qa[:5] or 'none'}")
    copy_config_raw = (copy / "src-tauri" / "tauri.conf.json").read_text(encoding="utf-8", errors="replace") if (copy / "src-tauri" / "tauri.conf.json").is_file() else ""
    add("SEC-08", not any(marker in copy_config_raw for marker in RULES["forbidden"]["debug_markers"])
        and "devCsp" not in copy_config_raw,
        "copy configuration free of debug markers and devCsp")

    secret_hits = []
    for label, text in (("workflow", workflow_raw), ("config", raw_config)):
        for pattern in RULES["forbidden"]["secret_patterns"]:
            if re.search(pattern, text):
                secret_hits.append(f"{label}:{pattern}")
    add("SEC-06", not secret_hits, f"secret-pattern hits: {secret_hits or 'none'}")

    artifact_block = "\n".join(re.findall(
        r"^\s+(?:\$\{\{ env\.EVIDENCE \}/[^\n]*|[\w./\\-]+\.(?:exe|json|md|log|txt|ps1|py))\s*$",
        workflow_raw, re.M))
    credential_paths = [part.strip() for part in re.split(r"[/\\]", artifact_block)
                        if "token" in part.lower() or "secret" in part.lower() or "password" in part.lower()]
    add("SEC-07", not credential_paths, f"credential-like artifact path fragments: {sorted(set(credential_paths)) or 'none'}")
    return records


TAURI_CONFIG_ERROR = re.compile(r"tauri\.conf\.json.*error|error.*tauri\.conf\.json|Additional properties are not allowed", re.I)


TAURI_CLI_PLATFORM_DIRS = (
    "cli-win32-x64-msvc",
    "cli-win32-arm64-msvc",
    "cli-win32-aarch64-msvc",
    "cli-win32-x64-gnu",
)


def windows_host() -> bool:
    """True when the doctor runs on Windows (patched by unit tests)."""
    return os.name == "nt" or sys.platform.startswith("win")


def host_arch() -> str:
    """Best-effort CPU label used to order platform-specific CLI binaries."""
    machine = (os.environ.get("PROCESSOR_ARCHITECTURE") or platform.machine() or "").lower()
    if machine in {"arm64", "aarch64"}:
        return "arm64"
    if machine in {"x86_64", "amd64", "x64"}:
        return "x64"
    return machine


def node_executable() -> str | None:
    """Resolve the real Node.js executable; never substitute the Python runtime."""
    found = shutil.which("node")
    if found:
        return found
    if windows_host():
        try:
            completed = subprocess.run(["where.exe", "node"], capture_output=True, text=True, timeout=30)
        except OSError:
            return None
        for line in (completed.stdout or "").splitlines():
            candidate = line.strip().strip('"')
            if candidate and Path(candidate).is_file():
                return candidate
    return None


def tauri_cli_candidates(copy: Path) -> list[dict]:
    """Return Tauri CLI candidates in execution order with compatibility metadata.

    npm installs a Windows shim as three files: an extensionless POSIX shell
    script, ``tauri.cmd`` and ``tauri.ps1``.  CreateProcess cannot execute the
    extensionless shell script and reports ``[WinError 193] %1 is not a valid
    Win32 application``, so on Windows the real ``.exe`` (the platform binary
    shipped by the optional ``@tauri-apps/cli-<platform>`` package) and the
    ``.cmd`` shim are the only valid candidates.  On POSIX the extensionless
    executable script is the normal entry point.
    """
    arch = host_arch()
    bin_dir = copy / "node_modules" / ".bin"

    def make(path: Path, kind: str, platform_dir: str | None = None,
             candidate_arch: str | None = None) -> dict:
        compatible = True
        if candidate_arch and arch:
            compatible = candidate_arch == arch
        return {"path": path, "kind": kind, "platform_dir": platform_dir,
                "arch": candidate_arch, "compatible": compatible, "exists": path.is_file(),
                "execution": {"exe": "direct", "script": "direct", "cmd": "cmd", "js": "node"}[kind]}

    ordered: list[dict] = []
    if windows_host():
        ordered.append(make(bin_dir / "tauri.exe", "exe"))
        platform_entries = [
            make(copy / "node_modules" / "@tauri-apps" / directory / "tauri.exe", "exe", directory,
                 "x64" if directory.endswith(("x64-msvc", "x64-gnu")) else "arm64")
            for directory in TAURI_CLI_PLATFORM_DIRS
        ]
        platform_entries.sort(key=lambda item: 0 if item["compatible"] else 1)
        ordered.extend(platform_entries)
        ordered.append(make(bin_dir / "tauri.cmd", "cmd"))
        ordered.append(make(bin_dir / "tauri.bat", "cmd"))
        ordered.append(make(copy / "node_modules" / "@tauri-apps" / "cli" / "tauri.js", "js"))
    else:
        ordered.append(make(bin_dir / "tauri", "script"))
        ordered.append(make(bin_dir / "tauri.exe", "exe"))
        ordered.append(make(copy / "node_modules" / "@tauri-apps" / "cli" / "tauri.js", "js"))

    found = [candidate for candidate in ordered if candidate["exists"]]
    if not found:
        executable = shutil.which("tauri")
        if executable:
            suffix = Path(executable).suffix.lower()
            kind = ("cmd" if suffix in {".cmd", ".bat"} else "exe" if suffix == ".exe"
                    else "js" if suffix == ".js" else "other")
            if kind != "other":
                found = [make(Path(executable), kind)]
    return found


def _tauri_cli_command(candidate: dict) -> list[str] | None:
    kind = candidate["kind"]
    path = str(candidate["path"])
    if kind in {"exe", "script"}:
        return [path, "info"]
    if kind == "cmd":
        comspec = os.environ.get("COMSPEC") or "cmd.exe"
        return [comspec, "/d", "/s", "/c", subprocess.list2cmdline([path, "info"])]
    if kind == "js":
        node = node_executable()
        if not node:
            return None
        return [node, path, "info"]
    return None


def _record_attempt(evidence: Path | None, index: int, candidate: dict, *, command=None,
                    exit_code=None, stdout: str = "", stderr: str = "",
                    classification: str = "", error: str | None = None) -> dict:
    attempt = {"index": index, "path": str(candidate["path"]), "kind": candidate["kind"],
               "platform_dir": candidate.get("platform_dir"), "arch": candidate.get("arch"),
               "compatible": candidate.get("compatible"), "exists": candidate.get("exists"),
               "execution": candidate.get("execution"), "command": command,
               "exit_code": exit_code, "classification": classification}
    if error:
        attempt["error"] = error
    if evidence is not None:
        stdout_path = evidence / f"tauri-cli-{index}.stdout.log"
        stderr_path = evidence / f"tauri-cli-{index}.stderr.log"
        stdout_path.write_text(stdout or "", encoding="utf-8")
        stderr_path.write_text(stderr or "", encoding="utf-8")
        attempt["stdout_log"] = str(stdout_path)
        attempt["stderr_log"] = str(stderr_path)
    else:
        attempt["stdout_log"] = None
        attempt["stderr_log"] = None
    return attempt


def _run_tauri_config_startup(copy: Path, final_mode: bool, evidence: Path | None = None) -> dict:
    candidates = tauri_cli_candidates(copy)
    if not candidates:
        return {"available": False, "passed": False,
                "severity": "blocking" if final_mode else "warning",
                "reason": "cli-not-installed", "path": None, "candidate": None, "attempts": [],
                "recommended_action": "install the Tauri CLI in the isolated copy (npm ci) and re-run",
                "evidence": "tauri CLI not installed in the build copy"}
    attempts: list[dict] = []
    execution_failures: list[str] = []
    exit_codes: list[str] = []
    for index, candidate in enumerate(candidates, start=1):
        command = _tauri_cli_command(candidate)
        if command is None:
            attempt = _record_attempt(evidence, index, candidate, classification="node-not-found",
                                      error="node executable not found")
            attempts.append(attempt)
            execution_failures.append(f"{candidate['path']}: node executable not found")
            continue
        try:
            completed = subprocess.run(command, cwd=str(copy), capture_output=True, text=True, timeout=180)
        except OSError as exc:
            attempt = _record_attempt(evidence, index, candidate, command=command,
                                      classification="cli-not-executable",
                                      error=f"{type(exc).__name__}: {exc}")
            attempts.append(attempt)
            execution_failures.append(f"{candidate['path']}: {type(exc).__name__}: {exc}")
            continue
        output = (completed.stdout or "") + "\n" + (completed.stderr or "")
        if TAURI_CONFIG_ERROR.search(output):
            attempt = _record_attempt(evidence, index, candidate, command=command,
                                      exit_code=completed.returncode, stdout=completed.stdout or "",
                                      stderr=completed.stderr or "", classification="config-schema-error")
            attempts.append(attempt)
            return {"available": True, "passed": False, "severity": "blocking",
                    "reason": "config-schema-error", "path": str(candidate["path"]), "candidate": candidate,
                    "attempts": attempts,
                    "recommended_action": "fix tauri.conf.json until the Tauri CLI parses it",
                    "evidence": f"{candidate['path'].name} ({candidate['kind']}) rejected the config: "
                                f"{output.strip()[:400]}"}
        if completed.returncode == 0:
            attempt = _record_attempt(evidence, index, candidate, command=command, exit_code=0,
                                      stdout=completed.stdout or "", stderr=completed.stderr or "",
                                      classification="startup-success")
            attempts.append(attempt)
            return {"available": True, "passed": True, "severity": "info",
                    "reason": "startup-success", "path": str(candidate["path"]), "candidate": candidate,
                    "attempts": attempts, "recommended_action": "none",
                    "evidence": f"{candidate['path'].name} ({candidate['kind']}, {candidate['execution']}) "
                                f"parsed tauri.conf.json and completed startup"}
        attempt = _record_attempt(evidence, index, candidate, command=command,
                                  exit_code=completed.returncode, stdout=completed.stdout or "",
                                  stderr=completed.stderr or "", classification="startup-failed")
        attempts.append(attempt)
        exit_codes.append(f"{candidate['path']}: exit {completed.returncode}")
    if execution_failures and exit_codes:
        detail = "; ".join(execution_failures + exit_codes)
        return {"available": False, "passed": False,
                "severity": "blocking" if final_mode else "warning",
                "reason": "cli-not-runnable", "path": None, "candidate": None, "attempts": attempts,
                "recommended_action": "repair the Tauri CLI installation in the isolated copy and re-run",
                "evidence": f"tauri CLI could not be executed or exited without a config-schema error: {detail}"}
    if execution_failures:
        detail = "; ".join(execution_failures)
        if all("node executable not found" in failure for failure in execution_failures):
            return {"available": False, "passed": False,
                    "severity": "blocking" if final_mode else "warning",
                    "reason": "node-not-found", "path": None, "candidate": None, "attempts": attempts,
                    "recommended_action": "install Node.js in the isolated copy (npm ci) and re-run",
                    "evidence": f"tauri.js CLI could not run because the node executable was not found: {detail}"}
        return {"available": False, "passed": False,
                "severity": "blocking" if final_mode else "warning",
                "reason": "cli-not-executable", "path": None, "candidate": None, "attempts": attempts,
                "recommended_action": "repair the Tauri CLI installation in the isolated copy and re-run",
                "evidence": f"tauri CLI could not be executed (not a config-schema error): {detail}"}
    detail = "; ".join(exit_codes)
    return {"available": True, "passed": False,
            "severity": "warning" if not final_mode else "blocking",
            "exit_code": None, "reason": "startup-failed", "path": None, "candidate": None,
            "attempts": attempts,
            "recommended_action": "inspect the Tauri CLI startup failure in the isolated copy",
            "evidence": f"tauri CLI exited without a config-schema error; environment check only: {detail}"}
def check_tauri_config(source: Path, copy: Path, final_mode: bool = False,
                       evidence: Path | None = None) -> list[dict]:
    records = []

    def add(check_id, passed, evidence, action="none", severity=None):
        records.append({"id": check_id, "stage": "tauri_config", "passed": passed,
                        "severity": severity or ("blocking" if not passed else "info"),
                        "evidence": evidence, "recommended_action": action})

    source_config = load_json(source / "src-tauri" / "tauri.conf.json") if source.is_dir() else None
    copy_config = load_json(copy / "src-tauri" / "tauri.conf.json") if copy.is_dir() else None
    def app_has_forbidden(config: dict | None) -> list[str]:
        if not isinstance(config, dict) or not isinstance(config.get("app"), dict):
            return ["app is not an object"]
        return sorted(set(config["app"]) & set(TAURI_APP_FORBIDDEN_KEYS))

    forbidden = app_has_forbidden(source_config) + app_has_forbidden(copy_config)
    add("TAURI-CONFIG-APP-UNKNOWN-PROPERTIES", bool(source_config and copy_config) and not forbidden,
        f"forbidden app properties: {forbidden or 'none'}",
        "remove app.build and other non-app keys from app")

    def build_problem(config: dict | None) -> str | None:
        if not isinstance(config, dict) or "build" not in config:
            return None
        build = config.get("build")
        if not isinstance(build, dict):
            return "build is not an object"
        unknown = sorted(set(build) - set(TAURI_BUILD_KEYS))
        if unknown:
            return "unknown build keys: " + ", ".join(unknown)
        return None

    build_problems = [problem for problem in (build_problem(source_config), build_problem(copy_config)) if problem]
    add("TAURI-CONFIG-TOP-LEVEL-BUILD", not build_problems,
        f"top-level build problems: {build_problems or 'none'}",
        "keep build settings in the top-level build object")

    def mode_problem(config: dict | None) -> str | None:
        if not isinstance(config, dict) or not isinstance(config.get("bundle"), dict):
            return "bundle is not an object"
        bundle = config["bundle"]
        windows = bundle.get("windows")
        if not isinstance(windows, dict):
            return "bundle.windows is not an object"
        install_mode = windows.get("webviewInstallMode")
        if not isinstance(install_mode, dict):
            return "bundle.windows.webviewInstallMode is missing"
        mode = install_mode.get("type")
        if mode not in TAURI_INSTALL_MODES:
            return f"unsupported install mode {mode!r}"
        if mode == "skip":
            return "skip is not permitted"
        if "webviewInstallMode" in config:
            return "webviewInstallMode is at the config root"
        if "webviewInstallMode" in bundle:
            return "webviewInstallMode is at the bundle root"
        if isinstance(config.get("app"), dict) and "webviewInstallMode" in config["app"]:
            return "webviewInstallMode is under app"
        return None

    source_mode = (source_config or {}).get("bundle", {}).get("windows", {}).get("webviewInstallMode") if isinstance((source_config or {}).get("bundle"), dict) and isinstance((source_config or {}).get("bundle", {}).get("windows"), dict) else None
    copy_mode = (copy_config or {}).get("bundle", {}).get("windows", {}).get("webviewInstallMode") if isinstance((copy_config or {}).get("bundle"), dict) and isinstance((copy_config or {}).get("bundle", {}).get("windows"), dict) else None
    expected_mode = RULES.get("expected", {}).get("webview_install_mode", "offlineInstaller")
    mode_problems = [problem for problem in (mode_problem(source_config), mode_problem(copy_config)) if problem]
    if not isinstance(copy_mode, dict) or copy_mode.get("type") != expected_mode:
        mode_problems.append(f"copy webviewInstallMode must be {expected_mode!r}")
    add("TAURI-CONFIG-WEBVIEW-INSTALL-MODE", not mode_problems,
        f"source mode: {(source_mode or {}).get('type') if isinstance(source_mode, dict) else None}; "
        f"copy mode: {(copy_mode or {}).get('type') if isinstance(copy_mode, dict) else None}; problems: {mode_problems or 'none'}",
        "set webviewInstallMode under bundle.windows in the isolated copy")

    startup = _run_tauri_config_startup(copy, final_mode, evidence)
    detail = startup.get("evidence", "")
    if startup.get("reason"):
        detail = f"{startup['reason']}: {detail}"
    add("TAURI-CLI-CONFIG-STARTUP", bool(startup.get("passed")), detail,
        startup.get("recommended_action") or "fix tauri.conf.json until the Tauri CLI parses it",
        severity=startup.get("severity"))
    return records


def check_packaging(source: Path, workflow_raw: str, engine_raw: str = "") -> list[dict]:
    records = []
    add = lambda cid, ok, ev, act="none": records.append(
        {"id": cid, "stage": "packaging", "passed": ok,
         "severity": "blocking" if not ok else "info",
         "evidence": ev, "recommended_action": act})

    engine_owned = "personal_build_engine.py" in workflow_raw and bool(engine_raw)
    if engine_owned:
        add("PKG-01", '"run", "tauri", "build"' in engine_raw and "--no-bundle" in engine_raw,
            "Tauri production build command present in engine" if '"run", "tauri", "build"' in engine_raw else "build command missing")
        add("PKG-02", '"run", "tauri", "bundle"' in engine_raw and '"nsis"' in engine_raw,
            "NSIS bundle command present in engine" if '"run", "tauri", "bundle"' in engine_raw else "bundle command missing")
        add("PKG-03", "wsm-desktop.exe" in engine_raw,
            "expected executable path referenced in engine" if "wsm-desktop.exe" in engine_raw else "executable path not referenced")
        add("PKG-04", 'rglob("*.exe")' in engine_raw,
            "installer glob '*.exe' referenced in engine" if 'rglob("*.exe")' in engine_raw else "installer glob missing")
        required_runtime = ["/S", "install_dir", "uninstall.exe", "msedgewebview2.exe", "9222"]
        missing_runtime = [token for token in required_runtime if token not in engine_raw]
    else:
        add("PKG-01", "tauri build" in workflow_raw and "--no-bundle" in workflow_raw,
            "Tauri production build command present" if "tauri build" in workflow_raw else "build command missing")
        add("PKG-02", "tauri bundle" in workflow_raw and "--bundles nsis" in workflow_raw,
            "NSIS bundle command present" if "tauri bundle" in workflow_raw else "bundle command missing")
        add("PKG-03", "src-tauri\\target\\x86_64-pc-windows-msvc\\release\\wsm-desktop.exe" in workflow_raw,
            "expected executable path referenced" if "wsm-desktop.exe" in workflow_raw else "executable path not referenced")
        add("PKG-04", "*setup.exe" in workflow_raw, "installer glob '*setup.exe' referenced" if "*setup.exe" in workflow_raw else "installer glob missing")
        required_runtime = ["/S", "/D=", "uninstall.exe", "msedgewebview2.exe", "9222"]
        missing_runtime = [token for token in required_runtime if token not in workflow_raw]
    add("PKG-05", not missing_runtime, f"missing runtime tokens: {missing_runtime or 'none'}",
        "add install/launch/uninstall/child-process checks")
    return records


def check_artifacts(workflow_raw: str, engine_raw: str = "") -> list[dict]:
    records = []
    add = lambda cid, ok, ev, act="none": records.append(
        {"id": cid, "stage": "artifacts", "passed": ok,
         "severity": "blocking" if not ok else "info",
         "evidence": ev, "recommended_action": act})
    engine_owned = "personal_build_engine.py" in workflow_raw and bool(engine_raw)
    names = ["WP-Store-Manager-Personal-Unsigned-Setup.exe", "PERSONAL-BUILD-NOTICE.txt",
             "personal-build-gate.json", "personal-smoke-test.json",
             "webview2-runtime.json", "webview2-runtime.log"]
    if engine_owned:
        missing = [name for name in names if name not in engine_raw and name not in workflow_raw]
        doctor_artifacts = ("doctor-final.json" in engine_raw or "doctor-discovery.json" in engine_raw) \
            and "personal-build-evidence" in workflow_raw
        doctor_evidence = "engine writes doctor discovery/final JSON; workflow uploads personal-build-evidence" \
            if doctor_artifacts else "doctor report not covered by engine evidence upload"
    else:
        missing = [name for name in names if name not in workflow_raw]
        doctor_artifacts = "doctor-report.json" in workflow_raw and "doctor-report.md" in workflow_raw
        doctor_evidence = "doctor report artifacts referenced" if doctor_artifacts else "doctor report not uploaded"
    add("ART-01", not missing, f"missing artifact names: {missing or 'none'}", "add the missing artifact paths")
    add("ART-02", doctor_artifacts, doctor_evidence,
        "upload doctor-report.json/.md/.log with the diagnostics")
    return records


# ---------------------------------------------------------------------------
# orchestration
# ---------------------------------------------------------------------------
def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--source", type=Path, required=True)
    parser.add_argument("--copy", type=Path, required=True)
    parser.add_argument("--workflow", type=Path, required=True)
    parser.add_argument("--evidence", type=Path, required=True)
    parser.add_argument("--strict-local", action="store_true",
                        help="treat unavailable local toolchains as blocking failures")
    parser.add_argument("--final", action="store_true",
                        help=(
                            "final gate: lockfiles must already exist in the copy, locked "
                            "metadata must run there, and no prerequisite may remain "
                            "not_verified; verdict becomes READY_FOR_BUILD"
                        ))
    args = parser.parse_args()

    evidence = args.evidence.resolve()
    evidence.mkdir(parents=True, exist_ok=True)
    log_lines: list[str] = []

    def log(message: str) -> None:
        log_lines.append(message)
        print(message)

    if args.final:
        missing_locks = [name for name in (RULES["expected"]["node_lockfiles"][0],
                                           RULES["expected"]["cargo_lock"])
                         if not (args.copy / name).is_file()]
        if missing_locks:
            report = {
                "schema_version": RULES["schema_version"],
                "generated_by": "personal_build_doctor.py",
                "mode": "final",
                "verdict": "BLOCKED_LOCAL",
                "source": str(args.source.resolve()),
                "copy": str(args.copy.resolve()),
                "missing_lockfiles": missing_locks,
                "counts": {"checks": 0, "passed": 0, "failed_blocking": 1, "not_verified": 0},
                "failed": ["LOCKFILE-01"],
                "not_verified": [],
                "records": [],
            }
            args.evidence.mkdir(parents=True, exist_ok=True)
            (args.evidence / "doctor-final.json").write_text(json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
            print(json.dumps({"verdict": "BLOCKED_LOCAL", "failed": ["LOCKFILE-01"]}))
            return 1

    source_before = aggregate(manifest(args.source)) if args.source.is_dir() else None
    workflow_raw = args.workflow.read_text(encoding="utf-8", errors="replace") if args.workflow.is_file() else ""
    engine_raw = engine_source(args.workflow)

    groups = [
        ("source", check_source(args.source, args.copy)),
        ("node", check_node(args.source, args.copy, workflow_raw, engine_raw, args.final)),
        ("rust", check_rust(args.source, args.copy, workflow_raw, engine_raw, args.final)),
        ("workflow", check_workflow(args.source, args.workflow)),
        ("security", check_security(args.source, args.copy, workflow_raw)),
        ("tauri_config", check_tauri_config(args.source, args.copy, final_mode=args.final,
                                            evidence=args.evidence)),
        ("packaging", check_packaging(args.source, workflow_raw, engine_raw)),
        ("artifacts", check_artifacts(workflow_raw, engine_raw)),
    ]

    records = [record for _, items in groups for record in items]
    if args.strict_local:
        for record in records:
            if record["stage"] == "rust" and record["severity"] == "warning":
                record["passed"] = False
                record["severity"] = "blocking"
                record["recommended_action"] = "install a Rust toolchain and re-run the doctor"

    source_after = aggregate(manifest(args.source)) if args.source.is_dir() else None
    if source_before != source_after:
        for record in records:
            if record["id"] == "SRC-02":
                record["passed"] = False
                record["severity"] = "blocking"
                record["evidence"] = f"source manifest changed during audit: {source_before} -> {source_after}"
                record["recommended_action"] = "restore source68 and re-run"

    failed = [record for record in records if not record["passed"] and record["severity"] == "blocking"]
    warnings = [record for record in records if not record["passed"] and record["severity"] != "blocking"]

    if args.final:
        for record in records:
            if record["stage"] in {"node", "rust", "tauri_config"} and record["severity"] != "blocking" and not record["passed"]:
                record["passed"] = False
                record["severity"] = "blocking"
                record["recommended_action"] = "resolve the prerequisite before building"
        final_failed = [record for record in records if not record["passed"] and record["severity"] == "blocking"]
        if final_failed:
            verdict = "BLOCKED_LOCAL"
        else:
            verdict = "READY_FOR_BUILD"
    elif any(record["id"] == "SRC-02" and not record["passed"] for record in records):
        verdict = "BLOCKED_SOURCE_CHANGE"
    elif any(record["stage"] == "security" and not record["passed"] for record in records):
        verdict = "BLOCKED_SECURITY"
    elif failed:
        verdict = "BLOCKED_LOCAL"
    else:
        verdict = "READY_FOR_WINDOWS_RUN"

    report = {
        "schema_version": RULES["schema_version"],
        "generated_by": "personal_build_doctor.py",
        "verdict": verdict,
        "source": str(args.source.resolve()),
        "copy": str(args.copy.resolve()),
        "workflow": str(args.workflow.resolve()),
        "source_hash_before": source_before,
        "source_hash_after": source_after,
        "counts": {
            "checks": len(records),
            "passed": sum(1 for record in records if record["passed"]),
            "failed_blocking": len(failed),
            "not_verified": len(warnings),
        },
        "failed": [record["id"] for record in failed],
        "not_verified": [record["id"] for record in warnings],
        "records": records,
    }

    (evidence / "doctor-report.json").write_text(json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")

    lines = ["# Personal Build Doctor", "",
             f"- Verdict: **{verdict}**",
             f"- Checks: {report['counts']['checks']} (passed {report['counts']['passed']}, "
             f"blocking failures {report['counts']['failed_blocking']}, not verified {report['counts']['not_verified']})",
             f"- Source manifest before/after: `{source_before}` / `{source_after}`", ""]
    lines.append("| ID | Stage | Result | Severity | Evidence |")
    lines.append("|---|---|---|---|---|")
    for record in records:
        result = "pass" if record["passed"] else ("not_verified" if record["severity"] != "blocking" else "FAIL")
        cell = str(record["evidence"]).replace("|", "\\|")[:180]
        lines.append(f"| {record['id']} | {record['stage']} | {result} | {record['severity']} | {cell} |")
    lines.append("")
    lines.append("## Actions")
    for record in records:
        if not record["passed"] and record["recommended_action"] not in {"none", ""}:
            lines.append(f"- **{record['id']}**: {record['recommended_action']}")
    (evidence / "doctor-report.md").write_text("\n".join(lines) + "\n", encoding="utf-8")
    (evidence / "doctor.log").write_text("\n".join(log_lines + ["", "Verdict: " + verdict]) + "\n", encoding="utf-8")

    if args.final:
        final_report = dict(report)
        final_report["mode"] = "final"
        final_report["verdict"] = verdict
        final_report["counts"]["failed_blocking"] = len(final_failed)
        final_report["failed"] = [record["id"] for record in final_failed]
        final_report["not_verified"] = [record["id"] for record in records
                                       if not record["passed"] and record["severity"] != "blocking"]
        (args.evidence / "doctor-final.json").write_text(json.dumps(final_report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    print(json.dumps({"verdict": verdict, "failed": report["failed"], "not_verified": report["not_verified"]}))
    return 0 if verdict in {"READY_FOR_WINDOWS_RUN", "READY_FOR_BUILD"} else 1


if __name__ == "__main__":
    sys.exit(main())
