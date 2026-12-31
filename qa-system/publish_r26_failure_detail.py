#!/usr/bin/env python3
"""Publish a compact, read-only failure detail for R26 preflight pairs.

The full R26 diagnostic summary is large; the public check run has a strict
size limit, so this script extracts only the failing pairs' key geometry and
capture diagnostics. It never modifies evidence files and never prints
credentials.
"""
from __future__ import annotations

import argparse
import json
from pathlib import Path

MAX_CHARS = 30000


def load_json(path: Path):
    try:
        return json.loads(path.read_text(encoding="utf-8-sig"))
    except Exception:
        return None


def j(value, limit: int = 900) -> str:
    text = json.dumps(value, ensure_ascii=False, sort_keys=True, separators=(",", ":"))
    return text if len(text) <= limit else text[:limit] + "…"


def rect(r) -> str:
    if not isinstance(r, dict):
        return "n/a"
    return f"x={r.get('x')} y={r.get('y')} w={r.get('width')} h={r.get('height')}"


def chain_lines(steps, limit: int = 6) -> list[str]:
    out = []
    for step in (steps or [])[:limit]:
        comp = step.get("computed") or {}
        out.append(
            "    " + str(step.get("path")) + " rect=" + rect(step.get("rect"))
            + " offsetTop=" + str(step.get("offsetTop"))
            + " pos=" + str(comp.get("position")) + " top=" + str(comp.get("top"))
            + " gridRow=" + str(comp.get("grid-row"))
            + " display=" + str(comp.get("display"))
            + " mt=" + str(comp.get("margin-top")) + " pt=" + str(comp.get("padding-top"))
        )
    return out


def engine_lines(label: str, data: dict) -> list[str]:
    lines = [f"  [{label}]"]
    if not isinstance(data, dict) or not data:
        lines.append("    not recorded")
        return lines
    lines.append(
        "    viewport inner=" + str(data.get("innerWidth")) + "x" + str(data.get("innerHeight"))
        + " outer=" + str(data.get("outerWidth")) + "x" + str(data.get("outerHeight"))
        + " dpr=" + str(data.get("devicePixelRatio"))
        + " docClient=" + j(data.get("docEl"))
        + " body=" + j(data.get("body"))
        + " native=" + j(data.get("nativeWindow"))
    )
    shell = data.get("shell") or {}
    if isinstance(shell, dict) and shell:
        lines.append(
            "    topbar rect=" + rect(shell.get("topbarRect"))
            + " offsetHeight=" + str(shell.get("topbarOffsetHeight"))
            + " computed=" + j(shell.get("topbarComputed"))
        )
        lines.append("    rootClasses=" + j(shell.get("rootClasses")))
        lines.append("    mediaQueries=" + j(shell.get("mediaQueries"), 500))
        insets = shell.get("shellInsets") or {}
        if isinstance(insets, dict) and insets:
            lines.append(
                "    desktop rect=" + rect(insets.get("rect"))
                + " gridRows=" + str(insets.get("gridTemplateRows"))
                + " inlineStyle=" + str(insets.get("inlineStyle"))
                + " cssText=" + str(insets.get("cssText"))
                + " display=" + str(insets.get("display"))
                + " mq=" + j(insets.get("mq"), 300)
                + " workspaceColumns=" + str(insets.get("workspaceColumns"))
            )
            for kid in insets.get("children") or []:
                if isinstance(kid, dict):
                    lines.append(
                        "      child " + str(kid.get("path")) + " rect=" + rect(kid.get("rect"))
                        + " gridRow=" + str(kid.get("gridRow"))
                        + " display=" + str(kid.get("display"))
                        + " position=" + str(kid.get("position"))
                        + " height=" + str(kid.get("height"))
                        + " minHeight=" + str(kid.get("minHeight"))
                    )
            rules = insets.get("desktopRules") or {}
            if isinstance(rules, dict):
                lines.append(
                    "    desktopRules sheets=" + str(rules.get("stylesheets"))
                    + " adopted=" + str(rules.get("adopted"))
                )
                for rule in rules.get("adoptedRules") or []:
                    lines.append("      adopted " + str(rule.get("selector")) + " :: " + str(rule.get("text"))[:300])
                for rule in rules.get("rules") or []:
                    text = str(rule.get("text") or "").replace("\n", " ")
                    lines.append(
                        "      rule [" + str(rule.get("href")) + "] " + str(rule.get("selector"))
                        + " :: " + text[:320]
                    )
    chains = shell.get("positionChains") or {} if isinstance(shell, dict) else {}
    for selector in (".frame-shell", "#app-frame", ".main-panel", ".sidebar"):
        steps = chains.get(selector)
        if steps:
            lines.append("    chain " + selector + ":")
            lines.extend(chain_lines(steps))
    return lines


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
        lines.append(f"Comparator passed={comparator.get('passed')}; passing pairs={comparator.get('passed_pairs')}/{comparator.get('expected_pairs')}.")
        args.output.write_text("\n".join(lines) + "\n", encoding="utf-8")
        print("\n".join(lines))
        return 0

    for pair in failed:
        key = str(pair.get("pair") or "")
        lines.append("")
        lines.append(f"### FAILED PAIR `{key}`")
        metrics = {k: pair.get(k) for k in (
            "passed", "ssim", "diff_percent", "mean_abs_channel_error",
            "max_channel_delta", "diff_percent_delta_gt_1",
            "diff_percent_delta_gt_5", "diff_percent_delta_gt_10",
            "diff_bounding_box_xyxy", "chromium_sha256", "webview2_sha256",
        )}
        lines.append("comparator: " + j(metrics))
        if key in offset_pairs:
            lines.append("offset: " + j(offset_pairs[key]))
        for engine in ("chromium", "webview2"):
            runtime = load_json(preflight / "gate2-runtime-diagnostics" / engine / f"{key}.json")
            lines.extend(engine_lines("runtime:" + engine, runtime))
            capture = load_json(preflight / "gate23-diagnostics" / engine / f"{key}.json")
            if capture:
                keep = {k: capture.get(k) for k in ("scenario", "engine", "capture_hashes", "png_dimensions", "visual_readiness", "frame_diagnostics", "cdp_layout_metrics")}
                lines.append(f"  [capture:{engine}] " + j(keep))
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
                        or "readiness_failure" in line or "fatal exception" in line):
                    interesting.append(line[:500])
            lines.append("### capture.log signals")
            lines.extend(interesting[-40:])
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
