#!/usr/bin/env python3
"""Personal/Internal Windows build engine (state machine).

The engine owns the whole Personal build path so the workflow file only
provisions the environment and uploads evidence. Every state records:

    started_at, ended_at, status, command, exit_code, stdout/stderr log paths,
    detected_problem, remediation_applied, retry_count, evidence

Statuses: PASS, BLOCKED, UNVERIFIED, SKIPPED.

The engine never writes to ``source68``. All mutable work happens in the
isolated copy. Remediation is limited to the allow-list in section 3 of the
directive: temporary Node/Cargo lock generation, missing summary inputs and
optional artifact files. Compiler, CSP or security failures are never patched.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
from pathlib import Path

HERE = Path(__file__).resolve().parent
REPO_ROOT = HERE.parent
DOCTOR = HERE / "personal_build_doctor.py"
PREPARE = HERE / "prepare_personal_build.py"

WINDOWS_TARGET = "x86_64-pc-windows-msvc"
CANONICAL_SOURCE_HASH = "ab1de68bfd96ef417030f0e01d8fdd1c4c5d808b44eb997b6bd1d7c1dd223ae2"
TAURI_APP_FORBIDDEN_KEYS = frozenset({"build", "bundle", "plugins", "tauri"})
TAURI_BUILD_KEYS = frozenset({"frontendDist", "beforeBuildCommand", "beforeDevCommand",
                              "devUrl", "beforeBundleCommand"})
TAURI_INSTALL_MODES = frozenset({"downloadBootstrapper", "embedBootstrapper", "offlineInstaller"})
CONFIG_REDACTION_MARKERS = ("token", "secret", "password", "api_key", "apikey", "authorization")
STATES = [
    "PREFLIGHT",
    "COPY_SOURCE",
    "PREPARE_CONFIG",
    "RESOLVE_NODE_LOCK",
    "VERIFY_NODE_LOCK",
    "INSTALL_NODE",
    "RESOLVE_CARGO_LOCK",
    "VERIFY_CARGO_LOCK",
    "FETCH_RUST",
    "DOCTOR_FINAL",
    "TAURI_BUILD",
    "STATIC_GATE",
    "NSIS_BUNDLE",
    "INSTALL",
    "VERIFY_WEBVIEW2",
    "LAUNCH",
    "SMOKE_TEST",
    "UNINSTALL",
    "VERIFY_SOURCE",
    "PACKAGE_ARTIFACTS",
    "COMPLETE",
]

PASS = "PASS"
BLOCKED = "BLOCKED"
UNVERIFIED = "UNVERIFIED"
SKIPPED = "SKIPPED"


def sha256_file(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def connection_version_audit(copy: Path, modules: Path, metadata: dict) -> dict:
    """Read actual resolved lockfiles and installed build clients; never log URLs."""
    import tomllib
    copy, modules = Path(copy), Path(modules)
    connection_lock = modules.parent / 'package-lock.json'
    project_lock = copy / 'package-lock.json'
    cargo_lock = copy / 'src-tauri/Cargo.lock'
    dep = json.loads(connection_lock.read_text(encoding='utf-8'))['packages']
    project = json.loads(project_lock.read_text(encoding='utf-8'))['packages']
    cargo = tomllib.loads(cargo_lock.read_text(encoding='utf-8'))['package']
    def node_version(packages, name):
        value = packages['node_modules/'+name]['version']
        if not isinstance(value, str) or not re.fullmatch(r'\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.-]+)?', value):
            raise ValueError('invalid version')
        return value
    def cargo_version(name):
        locked = {p['version'] for p in cargo if p.get('name') == name}
        resolved = {p['version'] for p in metadata.get('packages',[]) if p.get('name') == name}
        if len(locked) != 1 or locked != resolved:
            raise ValueError('inconsistent cargo resolution')
        return next(iter(locked))
    js_http = node_version(dep, '@tauri-apps/plugin-http')
    js_api = node_version(dep, '@tauri-apps/api')
    cli = node_version(project, '@tauri-apps/cli')
    installed_http = json.loads((modules/'@tauri-apps/plugin-http/package.json').read_text(encoding='utf-8'))['version']
    installed_api = json.loads((modules/'@tauri-apps/api/package.json').read_text(encoding='utf-8'))['version']
    installed_cli = json.loads((copy/'node_modules/@tauri-apps/cli/package.json').read_text(encoding='utf-8'))['version']
    rust_http = cargo_version('tauri-plugin-http')
    rust_tauri = cargo_version('tauri')
    compatible = js_http == rust_http == '2.10.0' and installed_http == js_http and installed_api == js_api and installed_cli == cli
    return {'status':'PASS' if compatible else 'VERSION_MISMATCH', 'js_plugin_http':js_http,
            'rust_plugin_http':rust_http, 'js_tauri_api':js_api, 'rust_tauri':rust_tauri, 'tauri_cli':cli,
            'installed_js_plugin_http':installed_http, 'installed_js_tauri_api':installed_api, 'installed_tauri_cli':installed_cli,
            'connection_package_lock_sha256':sha256_file(connection_lock),
            'project_package_lock_sha256':sha256_file(project_lock), 'cargo_lock_sha256':sha256_file(cargo_lock)}


def connection_capability_audit(copy: Path) -> dict:
    """Verify the effective configured window and fixed-host scope, not runtime IPC."""
    from personal_connection_overlay import API, SCOPE
    from urllib.parse import urlsplit
    config = json.loads((copy/'src-tauri/tauri.conf.json').read_text(encoding='utf-8-sig'))
    cap = json.loads((copy/'src-tauri/capabilities/default.json').read_text(encoding='utf-8-sig'))
    entries = [p for p in cap['permissions'] if isinstance(p,dict) and p.get('identifier') == 'http:default']
    windows = [x.get('label') for x in config['app']['windows'] if isinstance(x,dict)]
    urls = [entry['url'] for entry in entries[0]['allow']] if len(entries) == 1 else []
    checks = {'main_window_configured':'main' in windows, 'main_in_capability':'main' in cap.get('windows',[]),
              'default_capability_enabled':cap.get('identifier') == 'default' and 'default' in config['app']['security']['capabilities'],
              'http_default_present':len(entries) == 1, 'scope_exact':entries == [{'identifier':'http:default','allow':SCOPE}],
              'api_index_present':API in urls, 'handshake_present':API+'handshake' in urls,
              'fixed_store_host':bool(urls) and all(urlsplit(u).scheme == 'https' and urlsplit(u).hostname == 'rointansupplement.ir' and urlsplit(u).path.startswith('/wp-json/wsm/v1/') for u in urls),
              'external_host_structurally_excluded':bool(urls) and all(urlsplit(u).hostname == 'rointansupplement.ir' for u in urls),
              'general_wildcard_absent':all(not u.startswith('https://*') for u in urls)}
    return {'passed':all(checks.values()), 'capability_identifier':cap.get('identifier'), 'windows':cap.get('windows',[]),
            'permission':'http:default', 'scope':urls, 'checks':checks,
            'scope_note':'Structural check of configured patterns; not an observed native-runtime permission decision.'}


SOURCE_MANIFEST_PREFIX = "source68/wp-store-manager/"


def manifest(root: Path) -> dict[str, str]:
    result = {}
    for path in sorted(root.rglob("*")):
        if not path.is_file():
            continue
        rel = SOURCE_MANIFEST_PREFIX + path.relative_to(root).as_posix()
        result[rel] = sha256_file(path)
    return result


def aggregate(manifest_map: dict[str, str]) -> str:
    payload = "".join(f"{digest}  {rel}\n" for rel, digest in sorted(manifest_map.items()))
    return hashlib.sha256(payload.encode("utf-8")).hexdigest()


def _redact_config(value):
    if isinstance(value, dict):
        result = {}
        for key, item in value.items():
            if any(marker in str(key).lower() for marker in CONFIG_REDACTION_MARKERS):
                result[key] = "<redacted>"
            else:
                result[key] = _redact_config(item)
        return result
    if isinstance(value, list):
        return [_redact_config(item) for item in value]
    return value


def validate_tauri_config(config: dict, mode: str) -> list[str]:
    problems = []
    if not isinstance(config, dict):
        return ["tauri.conf.json root is not an object"]
    app = config.get("app")
    if not isinstance(app, dict):
        problems.append("app is not an object")
    else:
        for key in sorted(TAURI_APP_FORBIDDEN_KEYS):
            if key in app:
                problems.append(f"app.{key} is not a valid Tauri v2 app property")
        if "webviewInstallMode" in app:
            problems.append("webviewInstallMode must live under bundle.windows")
    build = config.get("build")
    if build is not None and not isinstance(build, dict):
        problems.append("build is not an object")
    elif isinstance(build, dict):
        unknown = sorted(set(build) - TAURI_BUILD_KEYS)
        if unknown:
            problems.append("build has unknown keys: " + ", ".join(unknown))
    bundle = config.get("bundle")
    if not isinstance(bundle, dict):
        problems.append("bundle is not an object")
    else:
        windows = bundle.get("windows")
        if not isinstance(windows, dict):
            problems.append("bundle.windows is not an object")
        else:
            install_mode = windows.get("webviewInstallMode")
            if not isinstance(install_mode, dict):
                problems.append("bundle.windows.webviewInstallMode is missing or not an object")
            else:
                if install_mode.get("type") != mode:
                    problems.append(f"bundle.windows.webviewInstallMode must be {mode!r}")
                if not isinstance(install_mode.get("silent"), bool):
                    problems.append("bundle.windows.webviewInstallMode.silent must be a boolean")
        if "webviewInstallMode" in bundle:
            problems.append("webviewInstallMode must live under bundle.windows")
    if "webviewInstallMode" in config:
        problems.append("webviewInstallMode must live under bundle.windows")
    return problems


def write_config_evidence(evidence: Path, before: dict, after: dict) -> dict[str, str]:
    safe_before = _redact_config(before)
    safe_after = _redact_config(after)
    before_path = evidence / "config-before.json"
    after_path = evidence / "config-after.json"
    before_path.write_text(json.dumps(safe_before, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    after_path.write_text(json.dumps(safe_after, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    return {"config_before": str(before_path), "config_after": str(after_path)}


class Runner:
    def __init__(self, env: dict | None = None):
        self.env = dict(os.environ)
        if env:
            self.env.update(env)

    def __call__(self, command: list[str], cwd: Path | None = None, timeout: int = 900) -> dict:
        executable = shutil.which(command[0])
        if executable is None:
            return {"available": False, "command": command, "exit_code": None,
                    "stdout": "", "stderr": f"tool not found: {command[0]}"}
        try:
            if executable.lower().endswith((".cmd", ".bat")):
                comspec = os.environ.get("COMSPEC", "cmd.exe")
                command_line = subprocess.list2cmdline([executable, *command[1:]])
                completed = subprocess.run([comspec, "/d", "/s", "/c", command_line],
                                           cwd=str(cwd) if cwd else None, env=self.env,
                                           capture_output=True, text=True, timeout=timeout)
            else:
                completed = subprocess.run([executable, *command[1:]], cwd=str(cwd) if cwd else None,
                                           env=self.env, capture_output=True, text=True, timeout=timeout)
            return {"available": True, "command": command, "exit_code": completed.returncode,
                    "stdout": completed.stdout, "stderr": completed.stderr}
        except subprocess.TimeoutExpired:
            return {"available": True, "command": command, "exit_code": None,
                    "stdout": "", "stderr": "timeout"}


class Engine:
    def __init__(self, source: Path, copy: Path, evidence: Path, root: Path | None = None,
                 runner: Runner | None = None, mode: str = "offlineInstaller", workflow: Path | None = None,
                 connection_overlay_modules: Path | None = None):
        self.source = source.resolve()
        self.copy = copy.resolve()
        self.evidence = evidence.resolve()
        self.root = (root or REPO_ROOT).resolve()
        self.workflow = (workflow or (self.root / ".github" / "workflows" / "r26-windows-preflight.yml")).resolve()
        self.mode = mode
        self.connection_overlay_modules = connection_overlay_modules.resolve() if connection_overlay_modules else None
        self.runner = runner or Runner()
        self._evidence_init_error = None
        try:
            self.evidence.mkdir(parents=True, exist_ok=True)
        except OSError as exc:
            if self.connection_overlay_modules is None:
                raise
            self._evidence_init_error = exc
        self._started: dict[str, float] = {}
        self.records: list[dict] = []
        self.artifacts: dict[str, str] = {}
        self.installer: dict | None = None
        self.final_status = PASS
        self.remediations: list[dict] = []

    # -- recording ---------------------------------------------------------
    def _log(self, name: str, stream: str, text: str) -> str:
        path = self.evidence / f"{name}.{stream}.log"
        path.write_text(text or "", encoding="utf-8")
        return str(path)

    def _record(self, state: str, status: str, *, command=None, result=None,
                problem: str | None = None, remediation: str | None = None,
                retry: int = 0, evidence: dict | None = None) -> dict:
        started = self._started.get(state)
        ended = time.time()
        record = {
            "state": state,
            "status": status,
            "started_at": started,
            "ended_at": ended,
            "command": command,
            "exit_code": result.get("exit_code") if result else None,
            "stdout_log": None,
            "stderr_log": None,
            "detected_problem": problem,
            "remediation_applied": remediation,
            "retry_count": retry,
            "evidence": evidence or {},
        }
        if result:
            record["stdout_log"] = self._log(state, "stdout", result.get("stdout", ""))
            record["stderr_log"] = self._log(state, "stderr", result.get("stderr", ""))
        self.records.append(record)
        return record

    def _run_state(self, state: str, command, cwd=None, timeout=900):
        started = time.time()
        self._started = {state: started}
        result = self.runner(command, cwd or self.copy, timeout)
        return result

    def _execute(self, state: str, fn, *, retryable: bool = False) -> dict:
        self._started = {}
        for attempt in range(2 if retryable else 1):
            result = fn(attempt)
            status = result.get("status", PASS)
            if status == PASS or attempt == (1 if retryable else 0):
                return self._record(state, status, command=result.get("command"), result=result.get("result"),
                                    problem=result.get("problem"), remediation=result.get("remediation"),
                                    retry=attempt, evidence=result.get("evidence"))
            self.remediations.append({"state": state, "attempt": attempt + 1,
                                      "remediation": result.get("remediation")})
        return self.records[-1]

    # -- helpers -----------------------------------------------------------
    def _ok(self, state, *, command=None, result=None, evidence=None) -> dict:
        return {"status": PASS, "command": command, "result": result, "evidence": evidence}

    def _blocked(self, state, *, command=None, result=None, problem, remediation=None, evidence=None) -> dict:
        return {"status": BLOCKED, "command": command, "result": result, "problem": problem,
                "remediation": remediation, "evidence": evidence}

    def _doctor(self, final: bool = False) -> dict:
        target = self.evidence / ("doctor-final.json" if final else "doctor-discovery.json")
        if target.exists():
            target.unlink()
        command = [sys.executable, str(DOCTOR), "--source", str(self.source), "--copy", str(self.copy),
                   "--workflow", str(self.workflow), "--evidence", str(self.evidence)]
        if final:
            command.append("--final")
        result = self.runner(command, self.root)
        report = None
        for candidate in (self.evidence / ("doctor-final.json" if final else "doctor-discovery.json"),
                          self.evidence / "doctor-report.json"):
            if candidate.is_file():
                try:
                    report = json.loads(candidate.read_text(encoding="utf-8"))
                    break
                except Exception:
                    report = None
        return {"command": command, "result": result, "report": report}

    # -- states ------------------------------------------------------------
    def state_preflight(self, attempt: int = 0) -> dict:
        problems = []
        if not self.source.is_dir():
            problems.append(f"source missing: {self.source}")
        if not self.workflow.is_file():
            problems.append(f"workflow missing: {self.workflow}")
        baseline = aggregate(manifest(self.source)) if self.source.is_dir() else None
        canonical_match = baseline == CANONICAL_SOURCE_HASH
        if not canonical_match and baseline is not None:
            problems.append(f"source manifest sha256 {baseline} does not match canonical {CANONICAL_SOURCE_HASH}")
        integrity = {"source_hash_before": baseline, "file_count": len(manifest(self.source)) if self.source.is_dir() else 0,
                     "canonical_match": canonical_match}
        (self.evidence / "source-integrity.json").write_text(json.dumps(integrity, indent=2) + "\n", encoding="utf-8")
        if problems:
            return self._blocked("PREFLIGHT", problem="; ".join(problems), evidence=integrity)
        return self._ok("PREFLIGHT", evidence=integrity)

    def state_copy_source(self, attempt: int = 0) -> dict:
        if self.connection_overlay_modules is None:
            if self.copy.exists() and any(self.copy.iterdir()):
                return self._ok("COPY_SOURCE", evidence={"mode": "reused"})
            if self.copy.exists(): shutil.rmtree(self.copy)
            self.copy.parent.mkdir(parents=True, exist_ok=True)
            shutil.copytree(self.source, self.copy, ignore=shutil.ignore_patterns("node_modules", "target", ".git"))
            return self._ok("COPY_SOURCE", evidence={"mode": "copied", "files": len(manifest(self.copy))})
        from overlay_failure_evidence import OverlayObserver, failure_evidence, persist_failure, EvidenceWriteError, _write
        observer = OverlayObserver()
        observer.evidence = self.evidence
        try:
            if self._evidence_init_error is not None:
                raise self._evidence_init_error
            observer.set_stage('O00_START')
            protected = (REPO_ROOT / 'source68' / 'wp-store-manager').resolve()
            if any(self.copy == root or self.copy.is_relative_to(root) or root.is_relative_to(self.copy)
                   for root in (self.source, protected)):
                raise ValueError('SOURCE_ISOLATION_FAILURE')
            if self.copy.exists() and any(self.copy.iterdir()):
                raise ValueError('SOURCE_ISOLATION_FAILURE')
            if self.copy.exists(): shutil.rmtree(self.copy)
            self.copy.parent.mkdir(parents=True, exist_ok=True)
            shutil.copytree(self.source, self.copy, ignore=shutil.ignore_patterns("node_modules", "target", ".git"))
            evidence = {"mode": "copied", "files": len(manifest(self.copy))}
            from personal_connection_overlay import overlay
            audit = overlay(self.copy, self.connection_overlay_modules, observer=observer)
            evidence["connection_overlay"] = audit
            _write(self.evidence / "connection-overlay.json", audit)
            capability = connection_capability_audit(self.copy)
            _write(self.evidence / "capability-final-redacted.json", capability)
            if not capability['passed']:
                raise ValueError('CAPABILITY_BASELINE_MISMATCH')
            return self._ok("COPY_SOURCE", evidence=evidence)
        except Exception as exc:  # Fail closed. Persist only allowlisted information.
            details = failure_evidence(exc, observer, self.copy, self.source,
                                       self.connection_overlay_modules, manifest, aggregate)
            if self._evidence_init_error is not None:
                details['safe_exception_message'] = 'OVERLAY_EVIDENCE_WRITE_FAILURE'
            location = persist_failure(self.evidence, details, force_fallback=isinstance(exc, EvidenceWriteError) or self._evidence_init_error is not None)
            if location == 'connection-overlay-failure.json':
                try:
                    _write(self.evidence / "connection-dependency-versions.json", details['node_dependency_versions'])
                    integrity = self.evidence / "source-integrity.json"
                    if not integrity.exists():
                        _write(integrity, {"source_hash_before":details['source_hash'],
                            "canonical_match":details['source_hash'] == CANONICAL_SOURCE_HASH})
                except (OSError, ValueError, TypeError):
                    # Preserve the primary report and surface the evidence failure.
                    location = persist_failure(self.evidence, details, force_fallback=True)
            return self._blocked("COPY_SOURCE", problem="connection overlay failed: " + details['safe_exception_message'],
                                 evidence={"failure_report":location,"overlay_stage":details['overlay_stage']})

    def state_prepare_config(self, attempt: int = 0) -> dict:
        if self.mode not in {"offlineInstaller", "embedBootstrapper"}:
            return self._blocked("PREPARE_CONFIG", problem=f"unsupported mode {self.mode}")
        config_path = self.copy / "src-tauri" / "tauri.conf.json"
        if not config_path.is_file():
            return self._blocked("PREPARE_CONFIG", problem=f"tauri.conf.json missing: {config_path}")
        try:
            config = json.loads(config_path.read_text(encoding="utf-8-sig"))
        except Exception as exc:
            return self._blocked("PREPARE_CONFIG", problem=f"invalid tauri.conf.json: {exc}")
        before = json.loads(json.dumps(config))
        app = config.get("app")
        if not isinstance(app, dict):
            return self._blocked("PREPARE_CONFIG", problem="app is not an object",
                                 evidence={"mode": self.mode, "config": str(config_path)})
        security = app.get("security")
        if security is not None and not isinstance(security, dict):
            return self._blocked("PREPARE_CONFIG", problem="app.security is not an object",
                                 evidence={"mode": self.mode, "config": str(config_path)})
        if isinstance(security, dict):
            security.pop("devCsp", None)
        if app.get("devtools") is True:
            app["devtools"] = False
        build = config.get("build")
        if build is not None and not isinstance(build, dict):
            return self._blocked("PREPARE_CONFIG", problem="build is not an object",
                                 evidence={"mode": self.mode, "config": str(config_path)})
        if isinstance(build, dict):
            build.pop("devUrl", None)
        windows_list = app.get("windows")
        if windows_list is None:
            windows_list = []
        elif not isinstance(windows_list, list):
            return self._blocked("PREPARE_CONFIG", problem="app.windows is not an array",
                                 evidence={"mode": self.mode, "config": str(config_path)})
        for window in windows_list:
            if isinstance(window, dict):
                window.pop("additionalBrowserArgs", None)
        bundle = config.get("bundle")
        if not isinstance(bundle, dict):
            return self._blocked("PREPARE_CONFIG", problem="bundle is not an object",
                                 evidence={"mode": self.mode, "config": str(config_path)})
        windows = bundle.get("windows")
        if not isinstance(windows, dict):
            return self._blocked("PREPARE_CONFIG", problem="bundle.windows is not an object",
                                 evidence={"mode": self.mode, "config": str(config_path)})
        windows["webviewInstallMode"] = {"type": self.mode, "silent": True}
        if self.connection_overlay_modules is not None and (os.name == "nt" or os.environ.get("WSM_SIDECAR_PATH")):
            sidecar = Path(os.environ.get("WSM_SIDECAR_PATH", ""))
            if not sidecar.is_file() or sidecar.stat().st_size == 0:
                return self._blocked("PREPARE_CONFIG", problem="WINDOWS_SIDECAR_MISSING")
            target = self.copy / "src-tauri/binaries/wsm-local-bridge-x86_64-pc-windows-msvc.exe"
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(sidecar, target)
            self.artifacts["sidecar_sha256"] = sha256_file(target)
            bundle["externalBin"] = ["binaries/wsm-local-bridge"]
        problems = validate_tauri_config(config, self.mode)
        evidence = write_config_evidence(self.evidence, before, config)
        if problems:
            return self._blocked("PREPARE_CONFIG", problem="; ".join(problems),
                                 evidence={"mode": self.mode, "config": str(config_path), **evidence})
        config_path.write_text(json.dumps(config, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
        return self._ok("PREPARE_CONFIG", evidence={"mode": self.mode, "config": str(config_path), **evidence})

    def _capture_toolchain(self) -> dict:
        if os.name != "nt":
            return {}
        commands = [
            ("where_cargo", ["where.exe", "cargo"]),
            ("where_rustc", ["where.exe", "rustc"]),
            ("cargo_version", ["cargo", "--version"]),
            ("rustc_version", ["rustc", "--version", "--verbose"]),
            ("rustup_active_toolchain", ["rustup", "show", "active-toolchain"]),
        ]
        report = {}
        for label, command in commands:
            result = self.runner(command, self.copy)
            report[label] = {
                "command": command,
                "exit_code": result.get("exit_code"),
                "stdout": (result.get("stdout") or "").strip(),
                "stderr": (result.get("stderr") or "").strip(),
            }
            if label in {"cargo_version", "rustc_version"} and result.get("exit_code") != 0:
                report["error"] = f"required tool missing or failed: {label}"
                (self.evidence / "toolchain.json").write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
                return report
        (self.evidence / "toolchain.json").write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
        return report

    def state_resolve_node_lock(self, attempt: int = 0) -> dict:
        lock = self.copy / "package-lock.json"
        if lock.is_file():
            return self._ok("RESOLVE_NODE_LOCK", evidence={"mode": "existing", "sha256": sha256_file(lock)})
        command = ["npm", "install", "--package-lock-only", "--ignore-scripts", "--no-audit", "--no-fund"]
        result = self._run_state("RESOLVE_NODE_LOCK", command)
        if result.get("exit_code") == 0 and lock.is_file():
            return self._ok("RESOLVE_NODE_LOCK", command=command, result=result,
                            evidence={"mode": "generated", "sha256": sha256_file(lock)})
        return self._blocked("RESOLVE_NODE_LOCK", command=command, result=result,
                             problem="package-lock.json generation failed",
                             remediation="NODE_LOCK_MISSING")

    def state_verify_node_lock(self, attempt: int = 0) -> dict:
        lock = self.copy / "package-lock.json"
        if not lock.is_file():
            return self._blocked("VERIFY_NODE_LOCK", problem="package-lock.json missing")
        try:
            data = json.loads(lock.read_text(encoding="utf-8"))
        except Exception as exc:
            return self._blocked("VERIFY_NODE_LOCK", problem=f"invalid package-lock.json: {exc}")
        version = data.get("lockfileVersion")
        packages = len(data.get("packages") or {})
        if version is None or packages == 0:
            return self._blocked("VERIFY_NODE_LOCK", problem=f"lockfileVersion={version} packages={packages}")
        digest = sha256_file(lock)
        report = {"lockfile": "package-lock.json", "path": str(lock), "lockfileVersion": version,
                  "packages": packages, "sha256": digest}
        (self.evidence / "node-lock-report.json").write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
        return self._ok("VERIFY_NODE_LOCK", evidence={"lockfileVersion": version, "packages": packages,
                                                       "sha256": digest})

    def state_install_node(self, attempt: int = 0) -> dict:
        command = ["npm", "ci", "--no-audit", "--no-fund"]
        result = self._run_state("INSTALL_NODE", command)
        if result.get("exit_code") == 0:
            return self._ok("INSTALL_NODE", command=command, result=result)
        return self._blocked("INSTALL_NODE", command=command, result=result, problem="npm ci failed")

    def state_resolve_cargo_lock(self, attempt: int = 0) -> dict:
        toolchain = self._capture_toolchain()
        if toolchain.get("error"):
            return self._blocked("RESOLVE_CARGO_LOCK", problem=f"BLOCKED_WINDOWS_TOOLCHAIN: {toolchain['error']}",
                                 evidence={"toolchain": toolchain})
        lock = self.copy / "src-tauri" / "Cargo.lock"
        if lock.is_file():
            return self._ok("RESOLVE_CARGO_LOCK", evidence={"mode": "existing", "sha256": sha256_file(lock),
                                                            "toolchain": toolchain})
        command = ["cargo", "generate-lockfile", "--manifest-path", "src-tauri/Cargo.toml"]
        result = self._run_state("RESOLVE_CARGO_LOCK", command)
        if result.get("exit_code") == 0 and lock.is_file():
            return self._ok("RESOLVE_CARGO_LOCK", command=command, result=result,
                            evidence={"mode": "generated", "sha256": sha256_file(lock)})
        return self._blocked("RESOLVE_CARGO_LOCK", command=command, result=result,
                             problem="Cargo.lock generation failed",
                             remediation="CARGO_LOCK_MISSING")

    def state_verify_cargo_lock(self, attempt: int = 0) -> dict:
        lock = self.copy / "src-tauri" / "Cargo.lock"
        if not lock.is_file():
            return self._blocked("VERIFY_CARGO_LOCK", problem="Cargo.lock missing")
        text = lock.read_text(encoding="utf-8", errors="replace")
        if "version = 3" not in text and "version = 4" not in text:
            return self._blocked("VERIFY_CARGO_LOCK", problem="Cargo.lock header not recognised")
        digest = sha256_file(lock)
        package_count = None
        try:
            import tomllib
            lock_data = tomllib.loads(lock.read_text(encoding="utf-8"))
            package_count = len(lock_data.get("package") or [])
        except Exception:
            package_count = None
        report = {"lockfile": "src-tauri/Cargo.lock", "path": str(lock), "bytes": lock.stat().st_size,
                  "sha256": digest, "package_count": package_count}
        (self.evidence / "cargo-lock-report.json").write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
        return self._ok("VERIFY_CARGO_LOCK", evidence={"sha256": digest, "bytes": lock.stat().st_size})

    def state_fetch_rust(self, attempt: int = 0) -> dict:
        if self.connection_overlay_modules is not None:
            (self.evidence / "connection-http-features.json").unlink(missing_ok=True)
        metadata_command = ["cargo", "metadata", "--locked", "--format-version", "1",
                            "--manifest-path", "src-tauri/Cargo.toml"]
        fetch_command = ["cargo", "fetch", "--locked", "--manifest-path", "src-tauri/Cargo.toml"]
        target_fetch_command = ["cargo", "fetch", "--locked", "--manifest-path", "src-tauri/Cargo.toml",
                                "--target", WINDOWS_TARGET]
        metadata = None
        for command in (metadata_command, fetch_command, target_fetch_command):
            result = self._run_state("FETCH_RUST", command)
            if result.get("exit_code") != 0:
                return self._blocked("FETCH_RUST", command=command, result=result,
                                     problem=f"{command[0]} failed with exit {result.get('exit_code')}")
            if command is metadata_command:
                metadata = result
        metadata_report = None
        if metadata:
            try:
                payload = json.loads((metadata.get("stdout") or "").strip())
                packages = payload.get("packages") or []
                workspace_members = set(payload.get("workspace_members") or [])
                workspace_ids = {str(package.get("id")) for package in packages
                                 if package.get("name") in workspace_members}
                git_path = []
                targets = set()
                for package in packages:
                    source = package.get("source")
                    package_id = str(package.get("id", ""))
                    if isinstance(source, str) and source.startswith("git+"):
                        git_path.append(package.get("name"))
                    elif (source is None and package_id and package_id not in workspace_members
                          and package_id not in workspace_ids and package.get("name") not in workspace_members):
                        git_path.append(package.get("name"))
                    for target in package.get("targets") or []:
                        if isinstance(target, dict):
                            for kind in target.get("kind") or []:
                                if isinstance(kind, str):
                                    targets.add(kind)
                            for crate_type in target.get("crate_types") or []:
                                if isinstance(crate_type, str):
                                    targets.add(crate_type)
                        elif isinstance(target, str):
                            targets.add(target)
                metadata_report = {
                    "workspace_members": payload.get("workspace_members") or [],
                    "package_count": len(packages),
                    "git_or_path_packages": sorted(str(name) for name in git_path),
                    "targets": sorted(targets),
                }
                (self.evidence / "cargo-metadata-report.json").write_text(
                    json.dumps(metadata_report, indent=2) + "\n", encoding="utf-8")
            except Exception as exc:
                metadata_report = {"error": f"{type(exc).__name__}: {exc}"}
        feature_report = None
        if self.connection_overlay_modules is not None:
            version_path = self.evidence / 'version-audit.json'
            try:
                version_report = connection_version_audit(self.copy, self.connection_overlay_modules,
                                                          json.loads(metadata.get('stdout') or ''))
            except Exception as exc:
                version_path.write_text(json.dumps({'status':'LOCK_AUDIT_FAILED','error_type':type(exc).__name__}, indent=2)+'\n', encoding='utf-8')
                return self._blocked('FETCH_RUST', problem='LOCK_AUDIT_FAILED', evidence={'version_audit':str(version_path)})
            version_path.write_text(json.dumps(version_report, indent=2)+'\n', encoding='utf-8')
            if version_report['status'] != 'PASS':
                return self._blocked('FETCH_RUST', problem='VERSION_MISMATCH', evidence={'version_audit':str(version_path)})
            checks = []
            for filename in ('test_personal_connection_engine.py','test_personal_transport_matrix.py','test_personal_handshake_contract.py'):
                result = self._run_state('FETCH_RUST', [sys.executable, str(HERE / filename)], timeout=120)
                checks.append({'test':filename,'passed':result.get('exit_code') == 0})
            tests = {'passed':all(item['passed'] for item in checks), 'tests':checks,
                     'scope':'Unit tests only; no live Windows network or credentials.'}
            (self.evidence/'connection-engine-tests.json').write_text(json.dumps(tests,indent=2)+'\n',encoding='utf-8')
            (self.evidence/'safe-error-contract.json').write_text(json.dumps({
                'tests_passed':tests['passed'], 'raw_exception_recorded':False, 'raw_stack_recorded':False,
                'handshake_server_codes':'allowlisted only', 'request_started_when_unproven':'unknown',
                'message_policy':'fixed allowlisted phrases only'},indent=2)+'\n',encoding='utf-8')
            if not tests['passed']:
                return self._blocked('FETCH_RUST', problem='connection engine tests failed')
            try:
                from personal_connection_overlay import verify_resolved_http_features
                if metadata is None:
                    raise ValueError("cargo metadata missing")
                feature_report = verify_resolved_http_features(json.loads(metadata.get("stdout") or ""))
                (self.evidence / "connection-http-features.json").write_text(
                    json.dumps(feature_report, indent=2) + "\n", encoding="utf-8")
            except Exception as exc:
                return self._blocked("FETCH_RUST", problem=f"HTTP plugin feature verification failed: {type(exc).__name__}")
        return self._ok("FETCH_RUST", evidence={
            "commands": ["cargo metadata --locked", "cargo fetch --locked",
                         f"cargo fetch --locked --target {WINDOWS_TARGET}"],
            "metadata": metadata_report, "http_features": feature_report,
        })

    def state_doctor_final(self, attempt: int = 0) -> dict:
        outcome = self._doctor(final=True)
        report = outcome["report"] or {}
        verdict = report.get("verdict")
        result = outcome["result"]
        if verdict == "READY_FOR_BUILD":
            return self._ok("DOCTOR_FINAL", command=outcome["command"], result=result,
                            evidence={"verdict": verdict, "counts": report.get("counts")})
        return self._blocked("DOCTOR_FINAL", command=outcome["command"], result=result,
                             problem=f"doctor final verdict: {verdict}",
                             evidence={"verdict": verdict, "failed": report.get("failed")})

    def state_tauri_build(self, attempt: int = 0) -> dict:
        if self.connection_overlay_modules is not None:
            import tomllib
            try:
                cargo = tomllib.loads((self.copy/'src-tauri/Cargo.toml').read_text(encoding='utf-8'))
                binaries = cargo.get('bin',[])
                main = (self.copy/'src-tauri/src/main.rs').read_text(encoding='utf-8')
                library = (self.copy/'src-tauri/src/lib.rs').read_text(encoding='utf-8')
                run_body = library.split('pub fn run()',1)[1]
                valid = (cargo.get('lib',{}).get('name') == 'wsm_desktop_lib' and
                         any(b.get('name') == 'wsm-desktop' and b.get('path') == 'src/main.rs' for b in binaries) and
                         'wsm_desktop_lib::run();' in main and '.plugin(tauri_plugin_http::init())' in run_body)
                if not valid: return self._blocked('TAURI_BUILD', problem='plugin registration or entrypoint missing')
            except Exception as exc:
                return self._blocked('TAURI_BUILD', problem=f'plugin registration verification failed: {type(exc).__name__}')
        command = ["npm", "run", "tauri", "build", "--", "--target", "x86_64-pc-windows-msvc", "--no-bundle"]
        result = self._run_state("TAURI_BUILD", command)
        exe = self.copy / "src-tauri" / "target" / "x86_64-pc-windows-msvc" / "release" / "wsm-desktop.exe"
        if result.get("exit_code") == 0 and exe.is_file():
            self.artifacts["executable"] = str(exe)
            if self.connection_overlay_modules is not None:
                registration = {'configured_bin':'wsm-desktop', 'main_calls':'wsm_desktop_lib::run',
                                'registered_plugin':'tauri_plugin_http::init', 'build_passed':True,
                                'executable_sha256':sha256_file(exe),
                                'note':'Source/entrypoint and successful compilation; runtime invoke not independently observed.'}
                (self.evidence/'plugin-registration.json').write_text(json.dumps(registration,indent=2)+'\n',encoding='utf-8')
            return self._ok("TAURI_BUILD", command=command, result=result, evidence={"executable": str(exe)})
        return self._blocked("TAURI_BUILD", command=command, result=result,
                             problem="production executable not produced", evidence={"expected": str(exe)})

    def state_static_gate(self, attempt: int = 0) -> dict:
        if self.connection_overlay_modules is not None:
            try:
                from personal_connection_overlay import audit_experimental_overlay
                overlay_audit = json.loads((self.evidence / "connection-overlay.json").read_text(encoding="utf-8"))
                report = audit_experimental_overlay(self.copy, overlay_audit["audited_hashes"])
                report_path = self.evidence / "connection-security-audit.json"
                report_path.write_text(json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
                if not report["passed"]:
                    failed = [item["id"] for item in report["checks"] if not item["passed"]]
                    return self._blocked("STATIC_GATE", problem="connection checks failed: " + ", ".join(failed),
                                         evidence={"audit_report": "connection-security-audit.json"})
            except Exception as exc:
                from overlay_failure_evidence import OverlayObserver, failure_evidence, persist_failure
                observer = OverlayObserver()
                observer.stage = 'O13_OVERLAY_VERIFY_PASS'
                details = failure_evidence(exc, observer, self.copy, self.source,
                                           self.connection_overlay_modules, manifest, aggregate)
                location = persist_failure(self.evidence, details)
                return self._blocked("STATIC_GATE", problem="connection overlay verification failed: " + details['safe_exception_message'],
                                     evidence={"failure_report": location})
        command = [sys.executable, str(HERE / "personal_build_gate.py"),
                   "--exe", self.artifacts.get("executable", ""),
                   "--project", str(self.copy),
                   "--output", str(self.evidence / "personal-build-gate.json"),
                   "--static-only", "--allow-unverified-interactive"]
        result = self._run_state("STATIC_GATE", command)
        if result.get("exit_code") == 0:
            return self._ok("STATIC_GATE", command=command, result=result)
        return self._blocked("STATIC_GATE", command=command, result=result, problem="static gate failed")

    def state_nsis_bundle(self, attempt: int = 0) -> dict:
        command = ["npm", "run", "tauri", "bundle", "--", "--target", "x86_64-pc-windows-msvc", "--bundles", "nsis"]
        result = self._run_state("NSIS_BUNDLE", command)
        bundle_dir = self.copy / "src-tauri" / "target" / "x86_64-pc-windows-msvc" / "release" / "bundle" / "nsis"
        candidates = sorted(bundle_dir.rglob("*.exe")) if bundle_dir.is_dir() else []
        setup = next((item for item in candidates if "setup" in item.name.lower()), None) or (candidates[0] if candidates else None)
        if result.get("exit_code") == 0 and setup:
            filename = ("WP-Store-Manager-Personal-Handshake-Diagnostic-Unsigned-Setup.exe"
                        if self.connection_overlay_modules is not None
                        else "WP-Store-Manager-Personal-Unsigned-Setup.exe")
            target = self.evidence / filename
            shutil.copy2(setup, target)
            self.installer = {"path": str(target), "size": target.stat().st_size, "sha256": sha256_file(target)}
            (self.evidence / "installer-identity.json").write_text(
                json.dumps(self.installer, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
            self.artifacts["installer"] = str(target)
            return self._ok("NSIS_BUNDLE", command=command, result=result,
                            evidence={"setup": str(setup), "sha256": self.installer["sha256"]})
        return self._blocked("NSIS_BUNDLE", command=command, result=result,
                             problem="NSIS setup.exe not produced", evidence={"bundle_dir": str(bundle_dir)})

    def state_install(self, attempt: int = 0) -> dict:
        """Run NSIS without confusing the PowerShell exit with the NSIS exit."""
        wrapper = {"status": "WRAPPER_ERROR", "installer_exit_code": None,
                   "process_id": None, "start_time": None, "end_time": None,
                   "has_exited": None, "install_path": None,
                   "command": "<installer>", "arguments": ["/S", "/D=<install-path>"]}
        files_report = {"files": [], "count": 0, "uninstaller": None,
                        "registry_uninstall": None, "executable": None}
        result = {"exit_code": None, "stdout": "", "stderr": ""}
        safe_command = ["powershell", "-NoProfile", "-NonInteractive", "-Command",
                        "<redacted install wrapper; /S /D=<install-path>>"]
        install_dir = None
        try:
            if not self.installer:
                raise RuntimeError("installer missing")
            install_dir = Path(tempfile.mkdtemp(prefix="wsm-install-")).resolve()
            wrapper["install_path"] = str(install_dir)
            if not install_dir.is_absolute() or any(c.isspace() or c == '"' for c in str(install_dir)):
                raise RuntimeError("temporary installation path contains whitespace or quotes")
            installer = str(self.installer["path"]).replace("'", "''")
            dest = str(install_dir).replace("'", "''")
            script = (
                "$ErrorActionPreference='Stop'; $r=[ordered]@{process_id=$null; start_time=$null; "
                "end_time=$null; has_exited=$null; installer_exit_code=$null; error_code=$null}; "
                "try { "
                f"$process=Start-Process -FilePath '{installer}' -ArgumentList '/S','/D={dest}' -Wait -PassThru; "
                "$r.process_id=$process.Id; $process.WaitForExit(); $process.Refresh(); "
                "$r.has_exited=$process.HasExited; $r.start_time=$process.StartTime.ToUniversalTime().ToString('o'); "
                "$r.end_time=$process.ExitTime.ToUniversalTime().ToString('o'); "
                "$r.installer_exit_code=$process.ExitCode "
                "} catch { $e=$_.Exception; while ($e) { if ($e -is [System.ComponentModel.Win32Exception]) "
                "{ $r.error_code=$e.NativeErrorCode; break }; $e=$e.InnerException }; "
                "[Console]::Error.WriteLine('INSTALL_WRAPPER_ERROR: process launch or inspection failed') }; "
                "'INSTALL_PROCESS_JSON=' + (ConvertTo-Json -InputObject $r -Compress)"
            )
            command = ["powershell", "-NoProfile", "-NonInteractive", "-Command", script]
            result = self._run_state("INSTALL", command)
            payload = next((line[len("INSTALL_PROCESS_JSON="):] for line in
                            (result.get("stdout") or "").splitlines()
                            if line.startswith("INSTALL_PROCESS_JSON=")), None)
            data = json.loads(payload) if payload else {}
            for key in ("process_id", "start_time", "end_time", "has_exited", "installer_exit_code", "error_code"):
                wrapper[key] = data.get(key)
            code = wrapper["installer_exit_code"]
            if wrapper.get("error_code") == 740:
                wrapper["status"] = "BLOCKED_INSTALL_ELEVATION"
            elif result.get("exit_code") != 0 or wrapper["has_exited"] is not True or type(code) is not int:
                wrapper["status"] = "WRAPPER_ERROR"
            elif code != 0:
                wrapper["status"] = "INSTALLER_NONZERO_EXIT"
            else:
                wrapper["status"] = "INSTALLER_EXIT_ZERO_BUT_FILES_MISSING"
            for path in sorted(install_dir.rglob("*")):
                if path.is_file():
                    rel = path.relative_to(install_dir).as_posix()
                    size = path.stat().st_size
                    files_report["files"].append({"path": rel, "size": size})
                    if path.name.lower() == "uninstall.exe":
                        files_report["uninstaller"] = rel
            files_report["count"] = len(files_report["files"])
            exe = install_dir / "wsm-desktop.exe"
            if exe.is_file():
                files_report["executable"] = {"path": str(exe), "size": exe.stat().st_size}
            if (wrapper["status"] == "INSTALLER_EXIT_ZERO_BUT_FILES_MISSING" and
                    install_dir.is_dir() and files_report["executable"] and
                    files_report["executable"]["size"] > 0):
                wrapper["status"] = "INSTALL_SUCCESS"
                if self.artifacts.get("sidecar_sha256"):
                    sidecar = install_dir / "wsm-local-bridge.exe"
                    if not sidecar.is_file() or sha256_file(sidecar) != self.artifacts["sidecar_sha256"]:
                        wrapper["status"] = "SIDECAR_MISSING_OR_MISMATCHED"
                    else:
                        check = subprocess.run([str(sidecar), "--help"], stdout=subprocess.DEVNULL,
                                               stderr=subprocess.DEVNULL, timeout=45, check=False)
                        if check.returncode != 0:
                            wrapper["status"] = "SIDECAR_STARTUP_FAILED"
                        else:
                            files_report["sidecar"] = {"path": sidecar.name, "sha256": sha256_file(sidecar), "startup": "PASS"}
        except Exception as exc:
            wrapper["status"] = "WRAPPER_ERROR"
            result["stderr"] = (result.get("stderr") or "") + f"INSTALL_WRAPPER_ERROR: {type(exc).__name__}\n"
        finally:
            (self.evidence / "install-wrapper.json").write_text(json.dumps(wrapper, indent=2) + "\n", encoding="utf-8")
            (self.evidence / "installed-files.json").write_text(json.dumps(files_report, indent=2) + "\n", encoding="utf-8")
            code = wrapper["installer_exit_code"]
            (self.evidence / "installer-exit-code.txt").write_text((str(code) if type(code) is int else "UNKNOWN") + "\n", encoding="utf-8")
        evidence = {"wrapper_status": wrapper["status"], "installer_exit_code": wrapper["installer_exit_code"],
                    "install_path": wrapper["install_path"], "installed_files": files_report["count"]}
        if wrapper["status"] == "INSTALL_SUCCESS":
            self.artifacts["install_dir"] = str(install_dir)
            return self._ok("INSTALL", command=safe_command, result=result, evidence=evidence)
        # A partial installation is eligible for guarded cleanup only when the
        # installer is known to have exited and its own uninstaller exists.
        # Unknown/failed wrappers are never treated as proof of process exit.
        if (self.connection_overlay_modules is not None and install_dir is not None
                and wrapper["status"] in {"INSTALLER_NONZERO_EXIT", "INSTALLER_EXIT_ZERO_BUT_FILES_MISSING"}
                and result.get("exit_code") == 0 and wrapper["has_exited"] is True
                and type(wrapper["installer_exit_code"]) is int and files_report.get("uninstaller")):
            self.artifacts["partial_install_dir"] = str(install_dir)
        return self._blocked("INSTALL", command=safe_command, result=result,
                             problem=wrapper["status"], evidence=evidence)

    def state_verify_webview2(self, attempt: int = 0) -> dict:
        if not self.artifacts.get("install_dir"):
            return self._blocked("VERIFY_WEBVIEW2", problem="no install directory")
        # The workflow runs in PowerShell 7. Use the same edition for this
        # child process: Windows PowerShell 5 can inherit a PowerShell 7
        # PSModulePath and fail to auto-load Microsoft.PowerShell.Security.
        command = ["pwsh", "-NoProfile", "-NonInteractive", "-File",
                   str(HERE / "webview2_runtime_diagnostic.ps1"),
                   "-InstallerPath", self.installer["path"], "-InstallDir", self.artifacts["install_dir"],
                   "-InstallerExitCode", "0",
                   "-OutputDir", str(self.evidence / "webview2"),
                   "-LogPath", str(self.evidence / "webview2" / "webview2-runtime.log")]
        report = self.evidence / "webview2" / "webview2-runtime.json"
        report.unlink(missing_ok=True)
        result = self._run_state("VERIFY_WEBVIEW2", command)
        if result.get("exit_code") == 0 and report.is_file():
            try:
                # Windows PowerShell's Set-Content -Encoding utf8 writes a BOM.
                data = json.loads(report.read_text(encoding="utf-8-sig"))
                signature = data.get("authenticode") if isinstance(data, dict) else None
                if (isinstance(signature, dict) and signature.get("status") == "Valid"
                        and "microsoft" in str(signature.get("signer_subject") or "").lower()
                        and data.get("executable_path") and data.get("file_version")):
                    return self._ok("VERIFY_WEBVIEW2", command=command, result=result,
                                    evidence={"path": data["executable_path"], "version": data.get("file_version"),
                                              "source": data.get("detection_source")})
            except (OSError, ValueError):
                pass
        return self._blocked("VERIFY_WEBVIEW2", command=command, result=result,
                             problem="WebView2 diagnostic failed or runtime not found; inspect logs and report")

    def state_launch(self, attempt: int = 0) -> dict:
        exe = Path(self.artifacts.get("install_dir", "")) / "wsm-desktop.exe"
        if not exe.is_file():
            return self._blocked("LAUNCH", problem="installed executable missing")
        escaped = str(exe).replace("'", "''")
        script = ("$ErrorActionPreference='Stop'; "
                  f"$p=Start-Process -FilePath '{escaped}' -PassThru; "
                  "Start-Sleep -Seconds 20; $p.Refresh(); "
                  "if ($p.HasExited -or $p.MainWindowHandle -eq [IntPtr]::Zero) { exit 1 }; "
                  "$p.Id")
        command = ["powershell", "-NoProfile", "-NonInteractive", "-Command", script]
        result = self._run_state("LAUNCH", command)
        pid = (result.get("stdout") or "").strip()
        if result.get("exit_code") == 0 and pid.isdigit() and int(pid) > 0:
            self.artifacts["process_id"] = pid
            return self._ok("LAUNCH", command=command, result=result, evidence={"pid": pid, "alive_seconds": 20})
        return self._blocked("LAUNCH", command=command, result=result, problem="main window missing or exited before 20 seconds")

    def state_smoke_test(self, attempt: int = 0) -> dict:
        pid = self.artifacts.get("process_id", "")
        if not str(pid).isdigit() or int(pid) <= 0:
            return self._blocked("SMOKE_TEST", problem="launch PID unavailable")
        script = (
            "$ErrorActionPreference='Stop'; "
            f"$targetPid={pid}; "
            "$app=Get-Process -Id $targetPid -ErrorAction Stop; "
            "$children=@(Get-CimInstance Win32_Process -Filter \"Name='msedgewebview2.exe'\" | Where-Object { $_.ParentProcessId -eq $targetPid }); "
            "$port=@([System.Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners() | Where-Object { $_.Port -eq 9222 }).Count -gt 0; "
            "$processes=@(Get-CimInstance Win32_Process | Where-Object { $_.ProcessId -eq $targetPid -or $_.ParentProcessId -eq $targetPid }); "
            "$debug=@($processes | Where-Object { $_.CommandLine -match '(?i)--remote-debugging-(port|pipe|address)' }).Count -gt 0; "
            "[ordered]@{child_count=$children.Count; child_path=$(if ($children.Count) {$children[0].ExecutablePath} else {$null}); "
            "port_9222_listening=$port; remote_debugging=$debug; pos='MANUAL_REQUIRED'; attendance='MANUAL_REQUIRED'} | ConvertTo-Json -Compress"
        )
        command = ["powershell", "-NoProfile", "-NonInteractive", "-Command", script]
        result = self._run_state("SMOKE_TEST", command)
        try:
            data = json.loads((result.get("stdout") or "").strip())
        except (ValueError, TypeError):
            data = {}
        (self.evidence / "personal-smoke-test.json").write_text(json.dumps(data, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
        (self.evidence / "port-audit.json").write_text(json.dumps({"port_9222_listening": data.get("port_9222_listening"), "remote_debugging": data.get("remote_debugging")}, indent=2) + "\n", encoding="utf-8")
        ok = (result.get("exit_code") == 0 and data.get("child_count", 0) > 0 and
              data.get("port_9222_listening") is False and data.get("remote_debugging") is False)
        if ok:
            return self._ok("SMOKE_TEST", command=command, result=result, evidence=data)
        return self._blocked("SMOKE_TEST", command=command, result=result, problem="WebView2 or security audit failed", evidence=data)

    def _connection_uninstall(self, *, prelaunch: bool = False, partial: bool = False) -> dict:
        """Conservative uninstall; never infer success from manual file removal.

        Prelaunch is only used after WebView2 verification fails, before this
        engine has launched the app. It refuses cleanup if a matching process is
        running or any candidate process path cannot be inspected.
        """
        install_dir = self.artifacts.get("partial_install_dir" if partial else "install_dir")
        pid = str(self.artifacts.get("process_id", ""))
        valid_pid = pid.isdigit() and int(pid) > 0
        if (not install_dir or (partial and not prelaunch) or (not prelaunch and not valid_pid)
                or (prelaunch and pid)):
            return self._blocked("UNINSTALL", problem="BLOCKED_UNINSTALL: install directory or app PID unavailable")
        directory = Path(install_dir)
        exe = directory / "wsm-desktop.exe"
        candidates = sorted(directory.rglob("uninstall.exe"))
        if not candidates:
            return self._blocked("UNINSTALL", problem="BLOCKED_UNINSTALL: uninstaller not found")
        uninstaller = str(candidates[0]).replace("'", "''")
        expected = str(exe).replace("'", "''")
        if prelaunch:
            process_guard = (
                "$running=@(Get-CimInstance Win32_Process -Filter \"Name='wsm-desktop.exe'\" -ErrorAction Stop); "
                f"if (@($running | Where-Object {{ -not $_.ExecutablePath -or $_.ExecutablePath -eq '{expected}' }}).Count -gt 0) {{ exit 3 }}; "
            )
        else:
            process_guard = (f"$app=Get-Process -Id {int(pid)} -ErrorAction SilentlyContinue; "
                             f"if ($app) {{ if ($app.Path -ne '{expected}') {{ exit 3 }}; "
                             "$app | Stop-Process -Force -ErrorAction Stop; $app.WaitForExit() }; ")
        script = ("$ErrorActionPreference='Stop'; " + process_guard +
                  f"$p=Start-Process -FilePath '{uninstaller}' -ArgumentList '/S' -Wait -PassThru; "
                  "$p.WaitForExit(); $p.Refresh(); Write-Output ('UNINSTALL_EXIT_CODE=' + $p.ExitCode)")
        command = ["powershell", "-NoProfile", "-NonInteractive", "-Command", script]
        result = self._run_state("UNINSTALL", command)
        match = re.search(r"^UNINSTALL_EXIT_CODE=(-?\d+)$", result.get("stdout") or "", re.MULTILINE)
        code = int(match.group(1)) if match else None
        data = {"uninstaller": str(candidates[0]), "uninstaller_exit_code": code,
                "executable": str(exe), "executable_removed": not exe.exists()}
        (self.evidence / "uninstall-report.json").write_text(json.dumps(data, indent=2) + "\n", encoding="utf-8")
        if result.get("exit_code") == 0 and code == 0 and not exe.exists():
            return self._ok("UNINSTALL", command=command, result=result, evidence=data)
        return self._blocked("UNINSTALL", command=command, result=result, problem="BLOCKED_UNINSTALL", evidence=data)

    def state_uninstall(self, attempt: int = 0) -> dict:
        if self.connection_overlay_modules is not None:
            return self._connection_uninstall()
        install_dir = self.artifacts.get("install_dir")
        if not install_dir:
            return self._blocked("UNINSTALL", problem="no install directory")
        exe = Path(install_dir) / "wsm-desktop.exe"
        candidates = sorted(Path(install_dir).rglob("uninstall.exe"))
        if not candidates:
            return self._blocked("UNINSTALL", problem="BLOCKED_UNINSTALL: uninstaller not found")
        uninstaller = str(candidates[0]).replace("'", "''")
        pid = str(self.artifacts.get("process_id", ""))
        if not pid.isdigit() or int(pid) <= 0:
            return self._blocked("UNINSTALL", problem="BLOCKED_UNINSTALL: missing app PID")
        script = ("$ErrorActionPreference='Stop'; "
                  f"Stop-Process -Id {pid} -Force -ErrorAction SilentlyContinue; "
                  f"$p=Start-Process -FilePath '{uninstaller}' -ArgumentList '/S' -Wait -PassThru; "
                  "$p.WaitForExit(); $p.Refresh(); Write-Output ('UNINSTALL_EXIT_CODE=' + $p.ExitCode)")
        command = ["powershell", "-NoProfile", "-NonInteractive", "-Command", script]
        result = self._run_state("UNINSTALL", command)
        match = re.search(r"^UNINSTALL_EXIT_CODE=(-?\d+)$", result.get("stdout") or "", re.MULTILINE)
        code = int(match.group(1)) if match else None
        data = {"uninstaller": str(candidates[0]), "uninstaller_exit_code": code, "executable": str(exe), "executable_removed": not exe.exists()}
        (self.evidence / "uninstall-report.json").write_text(json.dumps(data, indent=2) + "\n", encoding="utf-8")
        if result.get("exit_code") == 0 and code == 0 and not exe.exists():
            return self._ok("UNINSTALL", command=command, result=result, evidence=data)
        return self._blocked("UNINSTALL", command=command, result=result, problem="BLOCKED_UNINSTALL", evidence=data)

    def state_verify_source(self, attempt: int = 0) -> dict:
        before = self.artifacts.get("source_hash_before")
        after = aggregate(manifest(self.source))
        if before and after and before != after:
            return self._blocked("VERIFY_SOURCE", problem="source68 changed during build",
                                 evidence={"before": before, "after": after})
        return self._ok("VERIFY_SOURCE", evidence={"before": before, "after": after})

    def _finalize_artifacts(self) -> Path:
        installer = self.installer or {}
        status = self.final_status
        required = {"DOCTOR_FINAL", "TAURI_BUILD", "STATIC_GATE", "NSIS_BUNDLE", "INSTALL", "VERIFY_WEBVIEW2", "LAUNCH", "SMOKE_TEST", "UNINSTALL", "VERIFY_SOURCE"}
        passed = {r["state"] for r in self.records if r["status"] == PASS}
        if status == PASS and required <= passed:
            status = ("PERSONAL_INSTALLER_READY_FOR_CONNECTION_TEST" if self.connection_overlay_modules is not None
                      else "PERSONAL_INSTALLER_READY_FOR_MANUAL_CLUB_TEST")
        elif self.connection_overlay_modules is not None and status == BLOCKED and installer:
            status = 'BLOCKED_TEST'
        self.final_status = status
        notice = self._write_notice(status)
        report = {
            "status": status,
            "installer": installer,
            "visual_parity": "not re-measured in this personal-only run; last recorded 3/4",
            "source68": self.artifacts.get("source_hash_before"),
        }
        (self.evidence / "installer-report.json").write_text(json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
        if self.connection_overlay_modules is not None:
            lifecycle = {name:next((r['status'] for r in reversed(self.records) if r['state'] == name),'NOT_RUN')
                         for name in ('TAURI_BUILD','STATIC_GATE','NSIS_BUNDLE','INSTALL','VERIFY_WEBVIEW2','LAUNCH','SMOKE_TEST','UNINSTALL','VERIFY_SOURCE')}
            lifecycle.update({'native_public_get_runner':'NOT_RUN', 'native_public_get_note':'No real native network test was performed.',
                              'pos':'MANUAL_REQUIRED','attendance':'MANUAL_REQUIRED','official_release':'BLOCKED'})
            (self.evidence/'lifecycle-summary.json').write_text(json.dumps(lifecycle,indent=2)+'\n',encoding='utf-8')
        return notice

    def state_package_artifacts(self, attempt: int = 0) -> dict:
        notice = self._finalize_artifacts()
        return self._ok("PACKAGE_ARTIFACTS", evidence={"status": self.final_status, "notice": str(notice)})

    def _write_notice(self, status: str) -> Path:
        installer = self.installer or {}
        lines = [
            "WP STORE MANAGER DESKTOP - PERSONAL / INTERNAL BUILD",
            "",
            "Personal use only. Unsigned. Not approved for public distribution.",
            "Windows SmartScreen may warn about an unknown publisher; verify the SHA256 below.",
            "",
            f"- Status: {status}",
            f"- SHA256: {installer.get('sha256', 'n/a')}",
            f"- Size (bytes): {installer.get('size', 'n/a')}",
            "- WebView2: provisioned by the embedded offline installer when missing.",
            f"- Main launch: {next((r['status'] for r in self.records if r['state'] == 'LAUNCH'), 'NOT_TESTED')}",
            "- Connection must be tested on the club computer; this build does not prove connectivity.",
            "- POS: MANUAL_REQUIRED; Attendance: MANUAL_REQUIRED.",
            f"- CDP/9222 audit: {next((r['status'] for r in self.records if r['state'] == 'SMOKE_TEST'), 'NOT_TESTED')}",
            "- QA fixtures, mock APIs and visual-parity tooling are not included.",
            "- Visual parity: not re-measured here; last recorded R26 result 3/4.",
            "- Official release: BLOCKED.",
            "",
        ]
        path = self.evidence / "PERSONAL-BUILD-NOTICE.txt"
        path.write_text("\n".join(lines), encoding="utf-8")
        return path

    def _write_report(self, state: dict) -> None:
        records = {record["state"]: record for record in state["states"]}
        installer = self.installer or {}
        gate = {}
        gate_path = self.evidence / "personal-build-gate.json"
        if gate_path.is_file():
            try:
                gate = json.loads(gate_path.read_text(encoding="utf-8"))
            except Exception:
                gate = {}
        smoke = {}
        smoke_path = self.evidence / "personal-smoke-test.json"
        if smoke_path.is_file():
            try:
                smoke = json.loads(smoke_path.read_text(encoding="utf-8"))
            except Exception:
                smoke = {}
        webview2 = records.get("VERIFY_WEBVIEW2", {}).get("evidence") or {}
        toolchain = {}
        toolchain_path = self.evidence / "toolchain.json"
        if toolchain_path.is_file():
            try:
                toolchain = json.loads(toolchain_path.read_text(encoding="utf-8"))
            except Exception:
                toolchain = {}
        cargo_lock = {}
        cargo_lock_path = self.evidence / "cargo-lock-report.json"
        if cargo_lock_path.is_file():
            try:
                cargo_lock = json.loads(cargo_lock_path.read_text(encoding="utf-8"))
            except Exception:
                cargo_lock = {}
        run_id = os.environ.get("GITHUB_RUN_ID", "")
        server = os.environ.get("GITHUB_SERVER_URL", "https://github.com")
        repository = os.environ.get("GITHUB_REPOSITORY", "")
        run_url = f"{server}/{repository}/actions/runs/{run_id}" if run_id and repository else "not available in this local run"
        commit = os.environ.get("GITHUB_SHA", "not available in this local run")
        if self.connection_overlay_modules is not None:
            # Environment values are not safe to echo into diagnostic artifacts.
            run_url = 'redacted'
            commit = 'redacted'
        lines = [
            "# Personal Build Engine",
            "",
            f"- Status: **{state['status']}**",
            f"- Commit: `{commit}`",
            f"- Run: {run_url}",
            f"- Source hash before: `{state['artifacts'].get('source_hash_before') or 'not recorded'}`",
            f"- Source hash after: `{state['artifacts'].get('source_hash_after') or 'not recorded'}`",
            f"- Evidence directory: `{'.' if self.connection_overlay_modules is not None else self.evidence}`",
            f"- Installer: `{installer.get('path', 'none')}`",
            f"- Installer size: {installer.get('size', 'n/a')} bytes",
            f"- Installer SHA-256: `{installer.get('sha256', 'n/a')}`",
            f"- WebView2 runtime: `{webview2.get('path') or 'not detected'}` (version `{webview2.get('version') or 'unknown'}`)",
            f"- Rust toolchain: cargo `{str(toolchain.get('cargo_version', {}).get('stdout', 'unknown')).splitlines()[0]}`; "
            f"rustc `{str(toolchain.get('rustc_version', {}).get('stdout', 'unknown')).splitlines()[0]}`",
            f"- Cargo.lock: `{cargo_lock.get('path', 'none')}`; SHA-256 `{cargo_lock.get('sha256', 'n/a')}`; "
            f"packages `{cargo_lock.get('package_count', 'n/a')}`",
            "- Official Release: **BLOCKED** (Personal/Internal only; unsigned)",
            "",
            "## Stage results",
            "",
            "| State | Status | Exit | Problem |",
            "|---|---|---|---|",
        ]
        for record in state["states"]:
            lines.append(f"| `{record['state']}` | {record['status']} | {record['exit_code']} | {record['detected_problem'] or 'none'} |")
        lines.extend(["", "## Gate and runtime evidence", ""])
        if gate:
            lines.append(f"- Static gate passed: `{gate.get('passed')}`; failed checks: `{gate.get('failed') or []}`")
            checks = gate.get("checks") or {}
            if checks.get("production_csp"):
                lines.append(f"- CSP: present `{checks['production_csp'].get('csp_present')}`; unexpected HTTP tokens `{checks['production_csp'].get('unexpected_http_tokens') or []}`")
            if checks.get("no_debug_arguments"):
                lines.append(f"- Debug arguments: `{checks['no_debug_arguments'].get('passed')}`; windows scanned `{checks['no_debug_arguments'].get('window_count')}`")
            if checks.get("no_cdp_marker"):
                lines.append(f"- CDP/debug marker scan: `{checks['no_cdp_marker'].get('passed')}`; bytes scanned `{checks['no_cdp_marker'].get('scanned_bytes')}`")
        if smoke:
            lines.append(f"- Smoke child count: `{smoke.get('child_count')}`")
            lines.append(f"- CDP listener on 127.0.0.1:9222: `{smoke.get('port_9222_listening')}`")
            lines.append(f"- REST endpoint: `{smoke.get('api_endpoint')}`")
            lines.append(f"- WebView2 child path: `{smoke.get('child_path') or 'none'}`")
        lines.extend(["", "## Remediations", ""])
        if state["remediations"]:
            for item in state["remediations"]:
                lines.append(f"- `{item['state']}` attempt {item['attempt']}: {item['remediation']}")
        else:
            lines.append("- none")
        (self.evidence / "personal-build-engine-report.md").write_text("\n".join(lines) + "\n", encoding="utf-8")
        log_lines = []
        for record in state["states"]:
            log_lines.append(f"{time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(record['ended_at'] or 0))} "
                             f"{record['state']} {record['status']} exit={record['exit_code']} "
                             f"problem={record['detected_problem'] or 'none'}")
        if state["remediations"]:
            for item in state["remediations"]:
                log_lines.append(f"remediation {item['state']} attempt {item['attempt']}: {item['remediation']}")
        (self.evidence / "personal-build-engine.log").write_text("\n".join(log_lines) + "\n", encoding="utf-8")

    def state_complete(self, attempt: int = 0) -> dict:
        return self._ok("COMPLETE", evidence={"status": self.final_status})

    # -- driver ------------------------------------------------------------
    def run(self) -> dict:
        def evidence_failure(exc):
            from overlay_failure_evidence import OverlayObserver, failure_evidence, persist_failure
            observer = OverlayObserver()
            previous = next((r.get('evidence') or {} for r in reversed(self.records)
                             if r.get('state') == 'COPY_SOURCE'), {})
            observer.stage = previous.get('overlay_stage', 'O00_START')
            details = failure_evidence(exc, observer, self.copy, self.source,
                                       self.connection_overlay_modules, manifest, aggregate)
            details['safe_exception_message'] = 'OVERLAY_EVIDENCE_WRITE_FAILURE'
            persist_failure(self.evidence, details, force_fallback=True)
            return {'status': BLOCKED, 'states': self.records, 'remediations': [],
                    'artifacts': {'artifact_error':'ARTIFACT_EVIDENCE_WRITE_FAILURE'}, 'installer': None}

        if self._evidence_init_error is not None:
            return evidence_failure(self._evidence_init_error)
        states = {name: getattr(self, f"state_{name.lower()}") for name in STATES}
        for name in STATES:
            fn = states[name]
            retryable = self.connection_overlay_modules is None and name in {"RESOLVE_NODE_LOCK", "RESOLVE_CARGO_LOCK"}
            record = self._execute(name, fn, retryable=retryable)
            self.artifacts.setdefault("source_hash_before", aggregate(manifest(self.source)))
            if (name == "COPY_SOURCE" and record["status"] == BLOCKED and
                (record.get("evidence") or {}).get("failure_report") in ("sibling-fallback", "stderr-only")):
                # Do not attempt more writes into a known-broken evidence directory.
                return {"status": BLOCKED, "states": self.records, "remediations": [],
                        "artifacts": {}, "installer": None}
            if record["status"] == BLOCKED:
                self.final_status = BLOCKED
                cleanup = None
                if self.connection_overlay_modules is not None:
                    if name == "INSTALL" and self.artifacts.get("partial_install_dir") and not self.artifacts.get("process_id"):
                        cleanup = lambda attempt: self._connection_uninstall(prelaunch=True, partial=True)
                    elif name == "SMOKE_TEST" and self.artifacts.get("install_dir") and self.artifacts.get("process_id"):
                        cleanup = self.state_uninstall
                    elif name == "VERIFY_WEBVIEW2" and self.artifacts.get("install_dir") and not self.artifacts.get("process_id"):
                        cleanup = lambda attempt: self._connection_uninstall(prelaunch=True)
                if cleanup is not None:
                    try:
                        self._execute("UNINSTALL", cleanup, retryable=False)
                    except Exception as exc:
                        self._record("UNINSTALL", BLOCKED, problem=f"BLOCKED_UNINSTALL: {type(exc).__name__}")
                break
            if record["status"] == UNVERIFIED:
                self.final_status = UNVERIFIED
        if not any(record["state"] == "PACKAGE_ARTIFACTS" for record in self.records):
            try:
                self._finalize_artifacts()
            except Exception as exc:  # failure evidence must still be emitted
                self.artifacts["artifact_error"] = "ARTIFACT_FINALIZATION_FAILED"
                if self.connection_overlay_modules is not None:
                    return evidence_failure(exc)
        try:
            self.artifacts["source_hash_after"] = aggregate(manifest(self.source))
            integrity = {"source_hash_before": self.artifacts.get("source_hash_before"),
                         "source_hash_after": self.artifacts["source_hash_after"],
                         "file_count": len(manifest(self.source))}
            (self.evidence / "source-integrity.json").write_text(json.dumps(integrity, indent=2) + "\n", encoding="utf-8")
            state = {
                "status": self.final_status,
                "states": self.records,
                "remediations": self.remediations,
                "artifacts": self.artifacts,
                "installer": self.installer,
            }
            self._write_report(state)
            (self.evidence / "personal-build-engine-state.json").write_text(json.dumps(state, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
            return state
        except (OSError, ValueError, TypeError) as exc:
            if self.connection_overlay_modules is None:
                raise
            return evidence_failure(exc)


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--source", type=Path, required=True)
    parser.add_argument("--copy", type=Path, required=True)
    parser.add_argument("--evidence", type=Path, required=True)
    parser.add_argument("--root", type=Path, default=REPO_ROOT)
    parser.add_argument("--mode", default="offlineInstaller", choices=["offlineInstaller", "embedBootstrapper"])
    parser.add_argument("--connection-overlay-node-modules", type=Path,
                        help="experimental overlay dependency directory; not release-ready")
    args = parser.parse_args()
    engine = Engine(args.source, args.copy, args.evidence, root=args.root, mode=args.mode,
                    connection_overlay_modules=args.connection_overlay_node_modules)
    state = engine.run()
    print(json.dumps({"status": state["status"], "states": len(state["states"])}))
    return 0 if state["status"] in {"PERSONAL_INSTALLER_READY_FOR_MANUAL_CLUB_TEST", "PERSONAL_INSTALLER_READY_FOR_CONNECTION_TEST"} else 1


if __name__ == "__main__":
    sys.exit(main())
