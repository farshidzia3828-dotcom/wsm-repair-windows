#!/usr/bin/env python3
"""Publish a compact, read-only failure detail for R26 preflight pairs.

The full R26 diagnostic summary is large; the public check run has a strict
size limit, so this script extracts only the failing pairs' geometry,
capture diagnostics and offset evidence. It never modifies evidence files and
never prints credentials.
"""
from __future__ import annotations

import argparse
import json
from pathlib import Path

MAX_CHARS = 45000

KEEP_TOP = (
    "url", "title", "pathname", "hash", "innerWidth", "innerHeight",
    "outerWidth", "outerHeight", "devicePixelRatio", "screen",
    "visualViewport", "docEl", "body", "rects", "nativeWindow", "nativeError",
    "fontsStatus", "readyState", "hasTauri", "hasTauriInternals",
    "currentLabel", "frameCount", "frameSources", "background",
)

KEEP_SHELL = (
    "topbarExists", "topbarRect", "topbarOffsetHeight", "topbarScrollHeight",
    "topbarClientHeight", "topbarComputed", "ancestors", "children",
    "mediaQueries", "rootClasses", "fonts", "fontsStatus", "htmlComputed",
    "bodyComputed", "documentScrollHeight", "documentClientHeight",
    "htmlRectHeight", "visualViewportOffset", "positionChains", "shellInsets",
)


def load_json(path: Path):
    try:
        return json.loads(path.read_text(encoding="utf-8-sig"))
    except Exception:
        return None


def compact_runtime(data: dict) -> dict:
    if not isinstance(data, dict):
        return {}
    out = {k: data.get(k) for k in KEEP_TOP if k in data}
    shell = data.get("shell") or {}
    if isinstance(shell, dict):
        kept = {k: shell.get(k) for k in KEEP_SHELL if k in shell}
        insets = shell.get("shellInsets")
        if isinstance(insets, dict):
            insets = dict(insets)
            rules = insets.get("desktopRules")
            if isinstance(rules, dict):
                rules = dict(rules)
                rules["rules"] = (rules.get("rules") or [])[:20]
                insets["desktopRules"] = rules
            kept["shellInsets"] = insets
        for key in ("ancestors", "children"):
            if isinstance(kept.get(key), list):
                kept[key] = kept[key][:8]
        out["shell"] = kept
    return out


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--evidence", type=Path, required=True)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()

    preflight = args.evidence / "r23-preflight"
    if not preflight.is_dir():
        preflight = args.evidence
    comparator = load_json(preflight / "gate-2-preflight.json") or {}
    offset = load_json(preflight / "r26-offset-analysis.json") or {}
    offset_pairs = {p.get("scenario"): p for p in (offset.get("pairs") or []) if isinstance(p, dict)}

    failed = [p for p in (comparator.get("pairs") or []) if isinstance(p, dict) and not p.get("passed")]
    lines = ["## Failure detail (compact, read-only)"]
    if not failed:
        lines.append("")
        lines.append(f"Comparator passed={comparator.get('passed')}; passing pairs={comparator.get('passed_pairs')}/{comparator.get('expected_pairs')}.")
        lines.append("")
        args.output.write_text("\n".join(lines) + "\n", encoding="utf-8")
        print("\n".join(lines))
        return 0

    for pair in failed:
        key = str(pair.get("pair") or "")
        lines.append("")
        lines.append(f"### FAILED PAIR `{key}`")
        lines.append("")
        metrics = {k: pair.get(k) for k in (
            "passed", "ssim", "diff_percent", "mean_abs_channel_error",
            "max_channel_delta", "diff_percent_delta_gt_1",
            "diff_percent_delta_gt_2", "diff_percent_delta_gt_5",
            "diff_percent_delta_gt_10", "diff_bounding_box_xyxy",
            "chromium_shape", "webview2_shape", "expected_shape",
        )}
        lines.append("comparator: " + json.dumps(metrics, ensure_ascii=False, sort_keys=True))
        if key in offset_pairs:
            lines.append("offset: " + json.dumps(offset_pairs[key], ensure_ascii=False, sort_keys=True))
        for engine in ("chromium", "webview2"):
            runtime = load_json(preflight / "gate2-runtime-diagnostics" / engine / f"{key}.json")
            if runtime:
                lines.append(f"runtime[{engine}]: " + json.dumps(compact_runtime(runtime), ensure_ascii=False, sort_keys=True, separators=(",", ":")))
            capture = load_json(preflight / "gate23-diagnostics" / engine / f"{key}.json")
            if capture:
                lines.append(f"capture[{engine}]: " + json.dumps(capture, ensure_ascii=False, sort_keys=True, separators=(",", ":")))
        lines.append("")

    log_path = preflight / "capture.log"
    if log_path.is_file():
        try:
            interesting = []
            for raw in log_path.read_text(encoding="utf-8", errors="replace").splitlines():
                line = raw.strip()
                if not line:
                    continue
                if ("shell-pin" in line or "sw-isolation] engine=" in line
                        or "readiness_failure" in line or "fatal exception" in line
                        or "deterministic" in line or "scenario" in line and "{" in line):
                    interesting.append(line[:600])
            lines.append("### capture.log signals")
            lines.append("")
            lines.extend(interesting[-80:])
            lines.append("")
        except Exception:
            pass

    text = "\n".join(lines)
    if len(text) > MAX_CHARS:
        text = text[:MAX_CHARS] + "\n... truncated ...\n"
    args.output.write_text(text + "\n", encoding="utf-8")
    print(text)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
