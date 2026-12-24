#!/usr/bin/env python3
"""Functional and security gate for the Personal/Internal Windows build.

This script never substitutes for the visual parity preflight. It checks the
properties that must hold before an unsigned personal installer may be produced:

  * no CDP/debug marker (ASCII or UTF-16 ``9222``) in the shipped executable;
  * the production CSP is the hardened one and contains no debug endpoint;
  * the production window configuration carries no debug arguments;
  * the packaged app launches and brings up a WebView2 child process;
  * no debug listener appears on 127.0.0.1:9222 while running;
  * the production REST endpoint is reachable (skipped by ``--static-only``).

``--static-only`` runs only the checks that do not need a running WebView2
runtime (marker scan, CSP, window configuration). It is used before bundling so
a missing runtime on the runner cannot block the build; launch, REST and
listener probes then run after the installer has provisioned the runtime.

Authentication and the interactive POS/attendance windows cannot be exercised
without owner credentials; they are reported as ``not_verified`` and therefore
fail the gate closed (no installer is produced).
"""

from __future__ import annotations

import argparse
import json
import socket
import subprocess
import sys
import time
import urllib.error
import urllib.request
from pathlib import Path

API_BASE = "https://rointansupplement.ir/wp-json/wsm/v1/"
DEBUG_PORT = 9222


def _scan_bytes(haystack: bytes, needle: bytes) -> bool:
    return needle in haystack


def _powershell(script: str) -> str:
    result = subprocess.run(
        ["powershell", "-NoProfile", "-NonInteractive", "-Command", script],
        capture_output=True,
        text=True,
        timeout=60,
    )
    return (result.stdout or "").strip()


def _port_listening(port: int) -> bool:
    try:
        with socket.create_connection(("127.0.0.1", port), timeout=1):
            return True
    except OSError:
        return False


def _launch_check(exe: Path) -> dict:
    started = time.time()
    proc = subprocess.Popen([str(exe)], cwd=str(exe.parent))
    result = {
        "launched": True,
        "alive_after_seconds": None,
        "webview_child": None,
        "port_9222_listening": None,
        "terminated": False,
    }
    try:
        deadline = time.time() + 30
        alive = proc.poll() is None
        while time.time() < deadline and alive:
            time.sleep(1)
            alive = proc.poll() is None
            if alive and result["alive_after_seconds"] is None:
                result["alive_after_seconds"] = round(time.time() - started, 1)
        result["alive_after_seconds"] = round(time.time() - started, 1)
        result["alive"] = alive
        result["port_9222_listening"] = _port_listening(DEBUG_PORT)
        child = _powershell(
            "Get-CimInstance Win32_Process -Filter \"Name='msedgewebview2.exe'\" | "
            f"Where-Object {{ $_.ParentProcessId -eq {proc.pid} }} | Select-Object -First 1 "
            "| ForEach-Object { $_.ExecutablePath }"
        )
        result["webview_child"] = child or None
        result["passed"] = bool(alive and child and not result["port_9222_listening"])
    finally:
        try:
            termination = subprocess.run(
                ["taskkill", "/PID", str(proc.pid), "/T", "/F"],
                capture_output=True,
                timeout=30,
            )
            result["terminated"] = termination.returncode == 0
        except Exception:  # pragma: no cover - best effort
            result["terminate_error"] = "TERMINATION_FAILED"
        if not result["terminated"]:
            result["passed"] = False
    return result


class _NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def _api_reachable() -> dict:
    """Keyless public API check, not a WebView or native-plugin proof."""
    request = urllib.request.Request(API_BASE, headers={"User-Agent": "personal-build-gate/1", "Accept": "application/json"})
    try:
        opener = urllib.request.build_opener(_NoRedirect())
        with opener.open(request, timeout=20) as response:
            status = response.status
            data = response.read(1024 * 1024 + 1)
            if len(data) > 1024 * 1024:
                return {"passed": False, "reachable": True, "status": status, "category": "RESPONSE_TOO_LARGE"}
            try:
                payload = json.loads(data)
            except (UnicodeError, ValueError):
                return {"passed": False, "reachable": True, "status": status, "category": "INVALID_JSON"}
            valid = (200 <= status < 300 and isinstance(payload, dict) and payload.get("namespace") == "wsm/v1"
                     and isinstance(payload.get("routes"), dict))
            return {"passed": valid, "reachable": True, "status": status,
                    "category": "OK" if valid else "INVALID_API_SHAPE"}
    except urllib.error.HTTPError as exc:
        return {"passed": False, "reachable": True, "status": exc.code,
                "category": "REDIRECT_REJECTED" if 300 <= exc.code < 400 else "HTTP_ERROR"}
    except Exception:
        return {"passed": False, "reachable": False, "status": None, "category": "NETWORK_FAILURE"}


def _auth_probe() -> dict:
    request = urllib.request.Request(f"{API_BASE}me", headers={"User-Agent": "personal-build-gate/1"})
    try:
        with urllib.request.urlopen(request, timeout=20) as response:
            return {"verified": False, "status": response.status, "note": "unexpectedly reachable without credentials"}
    except urllib.error.HTTPError as exc:
        return {"verified": False, "status": exc.code, "note": "no owner credentials available; login not exercised"}
    except Exception:
        return {"verified": False, "error": "NETWORK_FAILURE"}


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--exe", type=Path, required=True)
    parser.add_argument("--project", type=Path, default=Path("."))
    parser.add_argument("--output", type=Path, required=True)
    parser.add_argument(
        "--static-only",
        action="store_true",
        help=(
            "Skip the launch and REST-reachability probes. Intended for the "
            "pre-bundle stage, where the WebView2 runtime is not required yet; "
            "the runtime probes run after installation in the smoke test."
        ),
    )
    parser.add_argument(
        "--allow-unverified-interactive",
        action="store_true",
        help=(
            "Keep authentication and POS/attendance window checks reported as "
            "not_verified instead of failing the gate closed. Intended only for "
            "runs where owner credentials are unavailable; the installer notice "
            "must state that these checks were not exercised."
        ),
    )
    args = parser.parse_args()

    config = json.loads(
        (args.project / "src-tauri" / "tauri.conf.json").read_text(encoding="utf-8-sig")
    )
    security = config.get("app", {}).get("security", {}) or {}
    production_csp = security.get("csp") or ""
    windows = config.get("app", {}).get("windows", []) or []

    exe_bytes = args.exe.read_bytes()
    checks: dict[str, dict] = {}
    checks["no_cdp_marker"] = {
        "passed": not (
            _scan_bytes(exe_bytes, b"9222") or _scan_bytes(exe_bytes, "9222".encode("utf-16-le"))
        ),
        "scanned_bytes": len(exe_bytes),
    }
    # Compare complete CSP sources, never prefixes: an attacker-controlled
    # hostname can begin with an allowed hostname. Never echo a rejected
    # source, which might itself contain a secret, into the audit artifact.
    allowed_http_sources = {"http://ipc.localhost", "http://127.0.0.1:8765"}
    tokens = [token.lower() for directive in production_csp.split(';') for token in directive.split()]
    unexpected_count = sum(1 for token in tokens
                           if (token.startswith('http://') or token == 'http:')
                           and token not in allowed_http_sources)
    unexpected_http = ['<non-allowed-http-source>'] * unexpected_count
    checks["production_csp"] = {
        "passed": bool(production_csp)
        and "9222" not in production_csp
        and "unsafe-eval" not in production_csp
        and not unexpected_http,
        "csp_present": bool(production_csp),
        "unexpected_http_tokens": unexpected_http,
        "dev_csp_present": bool(security.get("devCsp")),
    }
    checks["no_debug_arguments"] = {
        "passed": all("additionalBrowserArgs" not in window for window in windows),
        "window_count": len(windows),
    }
    if args.static_only:
        checks["api_reachable"] = {
            "skipped": True,
            "reason": "static-only gate; REST reachability is checked after installation",
        }
        checks["launch"] = {
            "skipped": True,
            "reason": "static-only gate; launch is checked after installation",
        }
    else:
        checks["api_reachable"] = _api_reachable()
        checks["launch"] = _launch_check(args.exe)
    # Static-only must not make a network request. Authentication remains
    # explicitly unverified in both modes without owner credentials.
    checks["authentication"] = ({"verified": False, "skipped": True,
                                  "reason": "static-only gate; no network probes"}
                                 if args.static_only else _auth_probe())
    checks["authentication"]["verified"] = False
    checks["authentication"]["note"] = (
        "owner credentials are not available in this run; login, dashboard, "
        "POS and attendance windows cannot be exercised"
    )
    checks["pos_attendance_windows"] = {
        "verified": False,
        "note": "interactive windows require an authenticated session",
    }

    required = ["no_cdp_marker", "production_csp", "no_debug_arguments"]
    if not args.static_only:
        required += ["api_reachable", "launch"]
    failed = [name for name in required if not checks[name].get("passed")]
    if not args.static_only and checks["launch"].get("port_9222_listening"):
        failed.append("port_9222_listening")
    auth_ok = checks["authentication"].get("verified") is True
    ui_ok = checks["pos_attendance_windows"].get("verified") is True
    if not auth_ok or not ui_ok:
        if not args.allow_unverified_interactive:
            failed.append("authentication_and_interactive_windows")
        else:
            checks["authentication"]["mode"] = "not_verified_by_operator_override"
            checks["pos_attendance_windows"]["mode"] = "not_verified_by_operator_override"

    report = {
        "mode": "static" if args.static_only else "full",
        "passed": not failed,
        "failed": failed,
        "exe": str(args.exe),
        "api_base": API_BASE,
        "checks": checks,
        "interactive_checks_exercised": bool(auth_ok and ui_ok),
        "note": (
            "Unsigned personal installer may only be produced when every required "
            "security/functional check passes. Authentication and the interactive "
            "POS/attendance windows require owner credentials; they are reported as "
            "not_verified and were not exercised in this run."
        ),
    }
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    print(json.dumps({"passed": report["passed"], "failed": failed}, ensure_ascii=False))
    return 0 if report["passed"] else 1


if __name__ == "__main__":
    sys.exit(main())
