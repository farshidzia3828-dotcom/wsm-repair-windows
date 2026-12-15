#!/usr/bin/env python3
"""Publish a human-readable R26 Windows preflight diagnostic summary.

The script is strictly read-only with respect to acceptance evidence. It reads
the preflight comparator report, the offset diagnostic, capture diagnostics and
runtime geometry diagnostics, then writes one Markdown report.

It never changes thresholds, screenshots, source68 files, production CSP, or
the comparator. When evidence is missing or malformed the report says so
explicitly instead of inventing values.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import math
from datetime import datetime, timezone
from pathlib import Path
from urllib.parse import urlsplit

try:  # Pillow is already a declared gate dependency.
    from PIL import Image
except Exception:  # pragma: no cover - only used for a degraded report
    Image = None


SUMMARY_NAME = "R26-WINDOWS-DIAGNOSTIC-SUMMARY.md"
THRESHOLDS = {"ssim_min": 0.995, "diff_percent_max": 0.1}


def load_json(path: Path):
    """Return parsed JSON, or None when the file is absent/unreadable."""
    try:
        return json.loads(path.read_text(encoding="utf-8-sig"))
    except FileNotFoundError:
        return None
    except Exception:
        return None


def sha256_file(path: Path) -> str:
    try:
        h = hashlib.sha256()
        with path.open("rb") as handle:
            for block in iter(lambda: handle.read(1024 * 1024), b""):
                h.update(block)
        return h.hexdigest()
    except OSError:
        return ""


def fmt(value, digits: int = 4) -> str:
    if value is None:
        return "n/a"
    if isinstance(value, bool):
        return "yes" if value else "no"
    if isinstance(value, (int, float)):
        if isinstance(value, float) and not math.isfinite(value):
            return "n/a"
        return f"{value:.{digits}f}" if isinstance(value, float) else str(value)
    return str(value)


def fmt_size(pair) -> str:
    if not pair:
        return "n/a"
    return f"{fmt(pair[0], 0)}x{fmt(pair[1], 0)}"


def fmt_rect(rect) -> str:
    if not rect:
        return "n/a"
    return (
        f"x={fmt(rect.get('x'), 1)}, y={fmt(rect.get('y'), 1)}, "
        f"w={fmt(rect.get('width'), 1)}, h={fmt(rect.get('height'), 1)}"
    )


def rect_delta(a, b) -> str:
    if not a or not b:
        return "n/a"
    parts = []
    for key in ("x", "y", "width", "height"):
        delta = float(a.get(key, 0) or 0) - float(b.get(key, 0) or 0)
        parts.append(f"{key} {fmt(delta, 1)}")
    return "; ".join(parts)


def rect_mismatch(a, b, tolerance: float = 1.0) -> bool | None:
    if not a or not b:
        return None
    return any(abs(float(a.get(k, 0) or 0) - float(b.get(k, 0) or 0)) > tolerance for k in ("x", "y", "width", "height"))


def size_mismatch(a, b, tolerance: float = 1.0) -> bool | None:
    if not a or not b:
        return None
    if any(component is None for component in (a[0], a[1], b[0], b[1])):
        # A missing native measurement is not evidence of a geometry mismatch.
        return None
    return abs(float(a[0]) - float(b[0])) > tolerance or abs(float(a[1]) - float(b[1])) > tolerance


def geometry(diag: dict | None) -> dict | None:
    if not diag:
        return None
    native = diag.get("nativeWindow") or {}
    native_inner = native.get("inner") or {}
    native_outer = native.get("outer") or {}
    rects = diag.get("rects") or {}
    body = (diag.get("body") or {}).get("rect")
    visual = diag.get("visualViewport") or {}
    doc = diag.get("docEl") or {}
    return {
        "innerWidth": diag.get("innerWidth"),
        "innerHeight": diag.get("innerHeight"),
        "outerWidth": diag.get("outerWidth"),
        "outerHeight": diag.get("outerHeight"),
        "devicePixelRatio": diag.get("devicePixelRatio"),
        "visualViewport": (visual.get("w"), visual.get("h")) if visual else None,
        "nativeLabel": native.get("label"),
        "nativeInner": (native_inner.get("width"), native_inner.get("height")),
        "nativeOuter": (native_outer.get("width"), native_outer.get("height")),
        "scaleFactor": native.get("scaleFactor"),
        "client": (doc.get("clientW"), doc.get("clientH")),
        "bodyRect": body,
        "topbarRect": rects.get("topbar"),
        "sidebarRect": rects.get("sidebar"),
        "frameShellRect": rects.get("frameShell"),
        "appFrameRect": rects.get("appFrame"),
        "frameCount": diag.get("frameCount"),
        "frameSources": diag.get("frameSources"),
        "pathname": diag.get("pathname"),
        "hash": diag.get("hash"),
        "title": diag.get("title"),
        "appButtons": diag.get("appButtons"),
        "hasToken": diag.get("hasToken"),
        "readyState": diag.get("readyState"),
        "fontsStatus": diag.get("fontsStatus"),
        "storageKeys": diag.get("storageKeys"),
        "shell": diag.get("shell") or {},
    }


def png_stats(path: Path) -> dict:
    if Image is None or not path.is_file():
        return {"exists": False}
    try:
        with Image.open(path) as image:
            rgb = image.convert("RGB")
            width, height = rgb.size
            data = list(rgb.getdata())
        total = width * height
        mean_luma = sum(0.2126 * r + 0.7152 * g + 0.0722 * b for r, g, b in data) / total if total else 0.0
        mean_rgb = [sum(channel[i] for channel in data) / total for i in range(3)] if total else [0, 0, 0]
        variance = sum((0.2126 * r + 0.7152 * g + 0.0722 * b - mean_luma) ** 2 for r, g, b in data) / total if total else 0.0
        return {
            "exists": True,
            "width": width,
            "height": height,
            "mean_luma": mean_luma,
            "std_luma": math.sqrt(variance),
            "mean_rgb": mean_rgb,
            "is_blank": bool(math.sqrt(variance) < 5.0),
            "near_blank": bool(mean_luma < 8.0),
        }
    except Exception:
        return {"exists": False}


def capture_instability(capture_diag: dict | None) -> tuple[bool, list[str]]:
    if not capture_diag:
        return False, []
    reasons = []
    attempts = capture_diag.get("capture_attempts")
    hashes = capture_diag.get("capture_hashes") or []
    if attempts not in (None, 2):
        reasons.append(f"capture_attempts={attempts}")
    if len(hashes) == 2 and hashes[0] and hashes[1] and hashes[0] != hashes[1]:
        reasons.append("the two immediate captures were not byte-identical")
    if len(hashes) not in (0, 2):
        reasons.append(f"capture_hashes has {len(hashes)} entries")
    recorded = capture_diag.get("png_dimensions") or {}
    if recorded and (recorded.get("width") in (None, 0) or recorded.get("height") in (None, 0)):
        reasons.append("recorded PNG dimensions are incomplete")
    return bool(reasons), reasons


def window_geometry_reasons(c: dict | None, w: dict | None) -> list[str]:
    reasons = []
    if not c or not w:
        return reasons
    for key in ("innerWidth", "innerHeight"):
        if c.get(key) is not None and w.get(key) is not None and c.get(key) != w.get(key):
            reasons.append(f"{key} differs (Chromium {fmt(c.get(key), 0)} vs WebView2 {fmt(w.get(key), 0)})")
    if c.get("devicePixelRatio") is not None and w.get("devicePixelRatio") is not None and c.get("devicePixelRatio") != w.get("devicePixelRatio"):
        reasons.append(f"devicePixelRatio differs (Chromium {fmt(c.get('devicePixelRatio'), 3)} vs WebView2 {fmt(w.get('devicePixelRatio'), 3)})")
    same_scale = c.get("scaleFactor") == w.get("scaleFactor")
    if size_mismatch(c.get("nativeInner"), w.get("nativeInner")) and (same_scale or c.get("scaleFactor") is None or w.get("scaleFactor") is None):
        # innerSize() is physical pixels; a scaleFactor difference already explains
        # a proportional native-size difference, so do not double-count it.
        reasons.append(f"Tauri innerSize differs (Chromium {fmt_size(c.get('nativeInner'))} vs WebView2 {fmt_size(w.get('nativeInner'))})")
    if c.get("scaleFactor") is not None and w.get("scaleFactor") is not None and c.get("scaleFactor") != w.get("scaleFactor"):
        reasons.append(f"Tauri scaleFactor differs (Chromium {fmt(c.get('scaleFactor'), 3)} vs WebView2 {fmt(w.get('scaleFactor'), 3)})")
    if size_mismatch(c.get("client"), w.get("client")):
        reasons.append(f"document client size differs (Chromium {fmt_size(c.get('client'))} vs WebView2 {fmt_size(w.get('client'))})")
    if rect_mismatch(c.get("bodyRect"), w.get("bodyRect")):
        reasons.append(f"body layout rect differs (Chromium {fmt_rect(c.get('bodyRect'))} vs WebView2 {fmt_rect(w.get('bodyRect'))})")
    if rect_mismatch(c.get("topbarRect"), w.get("topbarRect")):
        reasons.append(f"topbar rect differs (Chromium {fmt_rect(c.get('topbarRect'))} vs WebView2 {fmt_rect(w.get('topbarRect'))})")
    return reasons


def frame_geometry_reasons(c: dict | None, w: dict | None, pv: "PairView") -> list[str]:
    reasons = []
    if not c or not w:
        return reasons
    for key, label in (("frameShellRect", "frame-shell"), ("appFrameRect", "#app-frame")):
        if rect_mismatch(c.get(key), w.get(key)):
            reasons.append(f"{label} rect differs (Chromium {fmt_rect(c.get(key))} vs WebView2 {fmt_rect(w.get(key))})")
    if c.get("frameCount") is not None and w.get("frameCount") is not None and c.get("frameCount") != w.get("frameCount"):
        reasons.append(f"iframe count differs (Chromium {fmt(c.get('frameCount'), 0)} vs WebView2 {fmt(w.get('frameCount'), 0)})")
    c_sources = c.get("frameSources") or []
    w_sources = w.get("frameSources") or []
    if c_sources and w_sources and [frame_identity(x) for x in c_sources] != [frame_identity(x) for x in w_sources]:
        reasons.append("iframe source path differs (Chromium " + ", ".join(frame_identity(x) for x in c_sources) + " vs WebView2 " + ", ".join(frame_identity(x) for x in w_sources) + ")")
    for engine, diag in (("Chromium", pv.chrom_capture), ("WebView2", pv.wv_capture)):
        frames = (diag or {}).get("frame_diagnostics") or []
        if isinstance(frames, list) and frames:
            for frame in frames:
                if frame.get("error"):
                    reasons.append(f"{engine} frame {frame.get('index')} diagnostic error: {frame.get('error')}")
    return reasons


def state_reasons(c: dict | None, w: dict | None) -> list[str]:
    reasons = []
    if not c or not w:
        return reasons
    if (c.get("pathname"), c.get("hash")) != (w.get("pathname"), w.get("hash")):
        reasons.append(f"top-level URL differs (Chromium {c.get('pathname')}{c.get('hash') or ''} vs WebView2 {w.get('pathname')}{w.get('hash') or ''})")
    if c.get("appButtons") is not None and w.get("appButtons") is not None and c.get("appButtons") != w.get("appButtons"):
        reasons.append(f"app button count differs (Chromium {fmt(c.get('appButtons'), 0)} vs WebView2 {fmt(w.get('appButtons'), 0)})")
    if c.get("hasToken") is not None and w.get("hasToken") is not None and c.get("hasToken") != w.get("hasToken"):
        reasons.append("capture-token state differs")
    if c.get("readyState") is not None and w.get("readyState") is not None and c.get("readyState") != w.get("readyState"):
        reasons.append(f"document readiness differs (Chromium {c.get('readyState')} vs WebView2 {w.get('readyState')})")
    if c.get("title") is not None and w.get("title") is not None and c.get("title") != w.get("title"):
        reasons.append("document title differs")
    return reasons


def bbox_area_percent(comparator: dict) -> float | None:
    bbox = comparator.get("diff_bounding_box_xyxy")
    shape = comparator.get("chromium_shape")
    if not bbox or not shape:
        return None
    x0, y0, x1, y1 = bbox
    area = max(0, x1 - x0 + 1) * max(0, y1 - y0 + 1)
    total = shape[0] * shape[1]
    return area / total * 100.0 if total else None


def localized_diff(comparator: dict) -> tuple[bool, list[str]]:
    """Return (localized, reasons) using only comparator-provided metrics."""
    reasons = []
    area_pct = bbox_area_percent(comparator)
    if area_pct is not None:
        reasons.append(f"diff bounding box covers {fmt(area_pct, 2)}% of the image")
    pct10 = comparator.get("diff_percent_delta_gt_10")
    if pct10 is not None:
        reasons.append(f"pixels with max-channel delta > 10: {fmt(pct10, 3)}%")
    pct = comparator.get("diff_percent")
    if pct is not None:
        reasons.append(f"changed pixels: {fmt(pct, 4)}%")
    if area_pct is not None and area_pct <= 15.0:
        return True, reasons
    if pct10 is not None and pct10 <= 5.0 and (pct is None or pct <= 0.5):
        return True, reasons
    if comparator.get("mean_abs_channel_error") is not None and comparator.get("mean_abs_channel_error") <= 1.0 and pct is not None and pct <= 0.1:
        return True, reasons
    return False, reasons


def global_diff(comparator: dict) -> tuple[bool, list[str]]:
    area_pct = bbox_area_percent(comparator)
    pct10 = comparator.get("diff_percent_delta_gt_10")
    reasons = []
    if area_pct is not None:
        reasons.append(f"diff bounding box covers {fmt(area_pct, 2)}% of the image")
    if pct10 is not None:
        reasons.append(f"pixels with max-channel delta > 10: {fmt(pct10, 3)}%")
    if (area_pct is not None and area_pct >= 50.0) or (pct10 is not None and pct10 >= 20.0):
        return True, reasons
    return False, reasons


def frame_identity(source) -> str:
    """Return the path/query/hash of a frame URL, ignoring its origin.

    Chromium capture is served from the QA fixture loopback server while
    WebView2 keeps the packaged Tauri origin, so an origin-only difference is an
    expected consequence of the harness and carries no geometry signal.
    """
    try:
        parsed = urlsplit(str(source))
    except Exception:
        return str(source)
    return parsed.path + (("?" + parsed.query) if parsed.query else "") + (("#" + parsed.fragment) if parsed.fragment else "")


def strong_offset(offset: dict) -> bool:
    """True when a quantified translation explains most of the pixel difference."""
    if not offset:
        return False
    if offset.get("offset_helps") is True:
        return True
    ratio = offset.get("improvement_ratio")
    best = offset.get("best_offset") or {}
    return bool(ratio is not None and ratio < 0.5 and (best.get("dx") or best.get("dy")))


def make_classification(label: str, confidence: str, evidence: list[str], alternatives: list[str] | None = None) -> dict:
    return {"label": label, "confidence": confidence, "evidence": evidence, "alternatives": alternatives or []}


def classify_pair(pv: "PairView") -> dict:
    comparator = pv.comparator or {}
    offset = pv.offset or {}
    gc = geometry(pv.chrom_runtime)
    gw = geometry(pv.wv_runtime)
    alternatives: list[str] = []

    if comparator.get("passed"):
        return make_classification(
            "PASS — no failure to classify",
            "n/a",
            ["The pair met both unchanged thresholds; no failure classification is required."],
            [],
        )

    # F: a blank/near-blank WebView2 surface is a capture/surface failure first.
    if pv.wv_blank and not pv.chrom_blank:
        return make_classification(
            "F — blank/near-blank WebView2 surface",
            "high",
            ["WebView2 capture has near-zero luminance variance while Chromium does not."],
            ["A — global translation/offset", "D — font/glyph rasterization"],
        )
    if pv.chrom_blank and not pv.wv_blank:
        return make_classification(
            "F — blank/near-blank Chromium surface",
            "high",
            ["Chromium capture has near-zero luminance variance while WebView2 does not."],
            ["A — global translation/offset"],
        )

    capture_unstable, capture_reasons = capture_instability(pv.wv_capture)
    if capture_unstable:
        alternatives.append("F — compositor/surface capture (" + "; ".join(capture_reasons) + ")")

    shape_mismatch = (
        comparator.get("error") == "dimension mismatch or viewport contract mismatch"
        or (comparator.get("chromium_shape") and comparator.get("webview2_shape") and comparator.get("chromium_shape") != comparator.get("webview2_shape"))
    )
    if shape_mismatch:
        if window_geometry_reasons(gc, gw):
            return make_classification(
                "B — shell/client geometry",
                "high",
                ["Screenshot dimensions differ and the runtime viewport/native geometry also differs."],
                ["C — iframe geometry", "F — compositor/surface capture"],
            )
        frame_reasons = frame_geometry_reasons(gc, gw, pv)
        if frame_reasons:
            return make_classification(
                "C — iframe geometry",
                "medium",
                ["Screenshot dimensions differ and the frame geometry differs."] + frame_reasons[:3],
                ["B — shell/client geometry", "F — compositor/surface capture"],
            )
        return make_classification(
            "F — compositor/surface capture (unexpected raster size)",
            "medium",
            ["Screenshot dimensions differ while viewport and frame geometry match."],
            ["B — shell/client geometry", "C — iframe geometry"],
        )

    if strong_offset(offset):
        best = offset.get("best_offset") or {}
        return make_classification(
            "A — global translation/offset",
            "high",
            [
                f"Best non-zero offset dx={fmt(best.get('dx'), 0)}, dy={fmt(best.get('dy'), 0)}",
                f"Aligned mean abs channel error {fmt(best.get('mean_abs_channel_error'), 4)} vs original {fmt((offset.get('original') or {}).get('mean_abs_channel_error'), 4)}",
                f"Improvement ratio {fmt(offset.get('improvement_ratio'), 4)} (below the 0.50 offset_helps rule)",
            ],
            ["D — font/glyph rasterization", "F — compositor/surface capture"],
        )

    b_reasons = window_geometry_reasons(gc, gw)
    if b_reasons:
        return make_classification("B — shell/client geometry", "high", b_reasons, ["C — iframe geometry"] + alternatives)

    c_reasons = frame_geometry_reasons(gc, gw, pv)
    if c_reasons:
        return make_classification("C — iframe geometry", "high", c_reasons, ["B — shell/client geometry"] + alternatives)

    e_reasons = state_reasons(gc, gw)
    if e_reasons:
        return make_classification("E — dynamic content/state/time", "medium", e_reasons, alternatives)

    if offset.get("offset_helps"):
        best = offset.get("best_offset") or {}
        return make_classification(
            "A — global translation/offset",
            "high",
            [
                f"Best non-zero offset dx={fmt(best.get('dx'), 0)}, dy={fmt(best.get('dy'), 0)}",
                f"Aligned mean abs channel error {fmt(best.get('mean_abs_channel_error'), 4)} vs original {fmt((offset.get('original') or {}).get('mean_abs_channel_error'), 4)}",
                f"Improvement ratio {fmt(offset.get('improvement_ratio'), 4)} (< 0.50)",
            ],
            ["D — font/glyph rasterization", "F — compositor/surface capture"],
        )

    best = offset.get("best_offset") or {}
    if (best.get("dx") or best.get("dy")) and offset.get("improvement_ratio") is not None and offset.get("improvement_ratio") < 0.8:
        return make_classification(
            "A — global translation/offset (candidate)",
            "medium",
            [
                f"Best offset dx={fmt(best.get('dx'), 0)}, dy={fmt(best.get('dy'), 0)}",
                f"Improvement ratio {fmt(offset.get('improvement_ratio'), 4)} (not below the 0.50 offset_helps rule)",
            ],
            ["D — font/glyph rasterization", "F — compositor/surface capture"],
        )

    localized, localized_reasons = localized_diff(comparator)
    if localized:
        return make_classification(
            "D — font/glyph rasterization (candidate)",
            "low",
            ["Viewport, native window and frame geometry match; no offset improvement."] + localized_reasons,
            ["F — compositor/surface capture", "E — dynamic content/state/time"],
        )

    is_global, global_reasons = global_diff(comparator)
    if is_global:
        return make_classification(
            "F — compositor/surface capture (candidate)",
            "low",
            ["Difference is broad and not explained by a single global offset; geometry/state diagnostics match."] + global_reasons,
            ["D — font/glyph rasterization (needs bbox/heatmap/text-region evidence)"],
        )

    return make_classification(
        "UNCLASSIFIED — insufficient evidence",
        "low",
        ["No structural geometry/state mismatch and no strong offset or localized-diff signal."],
        alternatives,
    )


class PairView:
    def __init__(self, key: str):
        self.key = key
        self.comparator = None
        self.offset = None
        self.chrom_runtime = None
        self.wv_runtime = None
        self.chrom_capture = None
        self.wv_capture = None
        self.chrom_png = None
        self.wv_png = None
        self.chrom_blank = False
        self.wv_blank = False
        self.classification = None


def resolve_layout(evidence: Path) -> tuple[Path, Path]:
    evidence = evidence.resolve()
    preflight = evidence / "r23-preflight"
    if preflight.is_dir():
        return evidence, preflight
    if evidence.name == "r23-preflight":
        return evidence.parent, evidence
    return evidence, evidence


def collect_pairs(preflight: Path) -> list[PairView]:
    comparator = load_json(preflight / "gate-2-preflight.json") or {}
    offset = load_json(preflight / "r26-offset-analysis.json") or {}
    comparator_rows = comparator.get("pairs") or []
    offset_rows = offset.get("pairs") or []
    keys = [row.get("pair") or row.get("scenario") for row in comparator_rows if isinstance(row, dict)]
    for row in offset_rows:
        if isinstance(row, dict) and row.get("scenario") and row["scenario"] not in keys:
            keys.append(row["scenario"])
    views = []
    for key in sorted(k for k in keys if k):
        pv = PairView(key)
        for row in comparator_rows:
            if isinstance(row, dict) and (row.get("pair") or row.get("scenario")) == key:
                pv.comparator = row
        for row in offset_rows:
            if isinstance(row, dict) and row.get("scenario") == key:
                pv.offset = row
        rel = Path(key)
        try:
            pv.chrom_runtime = load_json(preflight / "gate2-runtime-diagnostics" / "chromium" / rel.parent / (rel.name + ".json"))
            pv.wv_runtime = load_json(preflight / "gate2-runtime-diagnostics" / "webview2" / rel.parent / (rel.name + ".json"))
            pv.chrom_capture = load_json(preflight / "gate23-diagnostics" / "chromium" / rel.parent / (rel.name + ".json"))
            pv.wv_capture = load_json(preflight / "gate23-diagnostics" / "webview2" / rel.parent / (rel.name + ".json"))
            pv.chrom_png = preflight / "gate-2-screenshots" / "chromium" / rel.parent / (rel.name + ".png")
            pv.wv_png = preflight / "gate-2-screenshots" / "webview2" / rel.parent / (rel.name + ".png")
            pv.chrom_blank = bool(png_stats(pv.chrom_png).get("is_blank"))
            pv.wv_blank = bool(png_stats(pv.wv_png).get("is_blank"))
            pv.classification = classify_pair(pv)
        except Exception as exc:
            pv.classification = make_classification(
                "UNCLASSIFIED — diagnostic reader error",
                "low",
                [f"{type(exc).__name__}: {exc}"],
            )
        views.append(pv)
    return views


def pair_table(views: list[PairView]) -> list[str]:
    lines = [
        "| # | Pair | Result | SSIM | Diff % | Mean abs channel error | Best dx | Best dy | Aligned error | Improvement ratio | Offset helps |",
        "|---|------|--------|------|--------|------------------------|---------|---------|---------------|-------------------|--------------|",
    ]
    for index, pv in enumerate(views, 1):
        comp = pv.comparator or {}
        off = pv.offset or {}
        best = off.get("best_offset") or {}
        result = "PASS" if comp.get("passed") else "FAIL"
        if comp.get("error"):
            result = f"FAIL ({comp['error']})"
        lines.append(
            "| {i} | `{key}` | {result} | {ssim} | {diff} | {mae} | {dx} | {dy} | {aligned} | {ratio} | {helps} |".format(
                i=index,
                key=pv.key,
                result=result,
                ssim=fmt(comp.get("ssim")),
                diff=fmt(comp.get("diff_percent")),
                mae=fmt(comp.get("mean_abs_channel_error")),
                dx=fmt(best.get("dx"), 0),
                dy=fmt(best.get("dy"), 0),
                aligned=fmt(best.get("mean_abs_channel_error")),
                ratio=fmt(off.get("improvement_ratio")),
                helps="yes" if off.get("offset_helps") else ("no" if "offset_helps" in off else "n/a"),
            )
        )
    return lines


def geometry_table(views: list[PairView]) -> list[str]:
    lines = [
        "| Pair | innerWidth C/W | innerHeight C/W | outerWidth C/W | outerHeight C/W | DPR C/W | Tauri innerSize C/W | Tauri outerSize C/W | scaleFactor C/W |",
        "|------|----------------|-----------------|----------------|-----------------|---------|---------------------|--------------------|----------------|",
    ]
    for pv in views:
        c = geometry(pv.chrom_runtime) or {}
        w = geometry(pv.wv_runtime) or {}
        lines.append(
            "| `{key}` | {cw} / {ww} | {ch} / {wh} | {cow} / {ow} | {coh} / {oh} | {cdpr} / {wdpr} | {ci} / {wi} | {co} / {wo} | {cs} / {ws} |".format(
                key=pv.key,
                cw=fmt(c.get("innerWidth"), 0),
                ww=fmt(w.get("innerWidth"), 0),
                ch=fmt(c.get("innerHeight"), 0),
                wh=fmt(w.get("innerHeight"), 0),
                cow=fmt(c.get("outerWidth"), 0),
                ow=fmt(w.get("outerWidth"), 0),
                coh=fmt(c.get("outerHeight"), 0),
                oh=fmt(w.get("outerHeight"), 0),
                cdpr=fmt(c.get("devicePixelRatio"), 3),
                wdpr=fmt(w.get("devicePixelRatio"), 3),
                ci=fmt_size(c.get("nativeInner")),
                wi=fmt_size(w.get("nativeInner")),
                co=fmt_size(c.get("nativeOuter")),
                wo=fmt_size(w.get("nativeOuter")),
                cs=fmt(c.get("scaleFactor"), 3),
                ws=fmt(w.get("scaleFactor"), 3),
            )
        )
    return lines


def dom_rect_table(views: list[PairView]) -> list[str]:
    lines = [
        "| Pair | body rect C / W | topbar rect C / W | sidebar rect C / W | frame-shell rect C / W | iframe rect C / W |",
        "|------|-----------------|-------------------|--------------------|-----------------------|-------------------|",
    ]
    for pv in views:
        c = geometry(pv.chrom_runtime) or {}
        w = geometry(pv.wv_runtime) or {}
        lines.append(
            "| `{key}` | {cb} / {wb} | {ct} / {wt} | {cs} / {ws} | {cf} / {wf} | {ci} / {wi} |".format(
                key=pv.key,
                cb=fmt_rect(c.get("bodyRect")),
                wb=fmt_rect(w.get("bodyRect")),
                ct=fmt_rect(c.get("topbarRect")),
                wt=fmt_rect(w.get("topbarRect")),
                cs=fmt_rect(c.get("sidebarRect")),
                ws=fmt_rect(w.get("sidebarRect")),
                cf=fmt_rect(c.get("frameShellRect")),
                wf=fmt_rect(w.get("frameShellRect")),
                ci=fmt_rect(c.get("appFrameRect")),
                wi=fmt_rect(w.get("appFrameRect")),
            )
        )
    return lines



SHELL_METRIC_PROPS = (
    "height",
    "min-height",
    "max-height",
    "line-height",
    "font-size",
    "padding-top",
    "padding-bottom",
    "border-top-width",
    "border-bottom-width",
    "box-sizing",
    "display",
    "position",
    "align-items",
    "overflow-y",
    "white-space",
)


def shell_of(diag: dict | None) -> dict:
    return (diag or {}).get("shell") or {}


def _px(value):
    try:
        return float(str(value).replace("px", "").strip())
    except Exception:
        return None


def _metric_delta(left, right) -> str:
    if left is None and right is None:
        return "not recorded"
    if left == right:
        return "same"
    a, b = _px(left), _px(right)
    if a is not None and b is not None:
        return f"{a - b:+.1f}px"
    return "differs"


def first_differing_ancestor(chrom_shell: dict, wv_shell: dict, tolerance: float = 0.5) -> dict | None:
    """Return the first ancestor whose rect or computed height differs."""
    c_chain = chrom_shell.get("ancestors") or []
    w_chain = wv_shell.get("ancestors") or []
    for index in range(min(len(c_chain), len(w_chain))):
        c = c_chain[index]
        w = w_chain[index]
        c_rect = c.get("rect") or {}
        w_rect = w.get("rect") or {}
        differs = rect_mismatch(c_rect, w_rect, tolerance) is True
        c_height = (c.get("computed") or {}).get("height")
        w_height = (w.get("computed") or {}).get("height")
        if differs or (c_height and w_height and c_height != w_height):
            return {
                "depth": c.get("depth", index),
                "path": c.get("path") or w.get("path"),
                "c": c,
                "w": w,
                "delta": rect_delta(c_rect, w_rect),
            }
    return None


def shell_metric_rows(pv: "PairView") -> list[tuple[str, object, object]]:
    c = shell_of(pv.chrom_runtime)
    w = shell_of(pv.wv_runtime)
    rows = [
        ("topbar offsetHeight", c.get("topbarOffsetHeight"), w.get("topbarOffsetHeight")),
        ("topbar scrollHeight", c.get("topbarScrollHeight"), w.get("topbarScrollHeight")),
        ("topbar clientHeight", c.get("topbarClientHeight"), w.get("topbarClientHeight")),
    ]
    c_comp = c.get("topbarComputed") or {}
    w_comp = w.get("topbarComputed") or {}
    for prop in SHELL_METRIC_PROPS:
        cv = c_comp.get(prop)
        wv = w_comp.get(prop)
        if cv in (None, "") and wv in (None, ""):
            continue
        rows.append((f"topbar computed {prop}", cv, wv))
    return rows


def shell_metric_table(pv: "PairView") -> list[str]:
    lines = ["| Metric | Chromium | WebView2 | Delta / match |", "|--------|----------|----------|---------------|"]
    for label, cv, wv in shell_metric_rows(pv):
        lines.append(f"| {label} | {fmt(cv)} | {fmt(wv)} | {_metric_delta(cv, wv)} |")
    return lines


def ancestor_table(pv: "PairView", limit: int = 8) -> list[str]:
    c_chain = shell_of(pv.chrom_runtime).get("ancestors") or []
    w_chain = shell_of(pv.wv_runtime).get("ancestors") or []
    lines = ["| # | ancestor | Chromium rect | WebView2 rect | rect delta | height C / W |", "|---|----------|---------------|---------------|------------|-------------|"]
    for index in range(min(limit, len(c_chain), len(w_chain))):
        c = c_chain[index]
        w = w_chain[index]
        c_height = (c.get("computed") or {}).get("height")
        w_height = (w.get("computed") or {}).get("height")
        lines.append(
            f"| {index} | `{c.get('path')}` | {fmt_rect(c.get('rect'))} | {fmt_rect(w.get('rect'))} | {rect_delta(c.get('rect'), w.get('rect'))} | {fmt(c_height)} / {fmt(w_height)} |"
        )
    return lines


def stylesheet_evidence_table(pv: "PairView", limit: int = 6) -> list[str]:
    lines = ["| Engine | stylesheet | selector | declarations |", "|--------|-----------|----------|--------------|"]
    for engine, diag in (("Chromium", pv.chrom_runtime), ("WebView2", pv.wv_runtime)):
        sheets = shell_of(diag).get("stylesheets") or []
        rendered = 0
        for sheet in sheets:
            for rule in sheet.get("relevant") or []:
                if rendered >= limit:
                    break
                decls = rule.get("decls") or {}
                summary = "; ".join(f"{k}={v}" for k, v in list(decls.items())[:6])
                lines.append(f"| {engine} | `{sheet.get('href') or 'inline'}` | `{rule.get('selector')}` | {summary} |")
                rendered += 1
            if rendered >= limit:
                break
        if rendered == 0:
            lines.append(f"| {engine} | — | no matching topbar rule recorded | — |")
    return lines


def media_query_table(pv: "PairView") -> list[str]:
    lines = ["| Media query | Chromium | WebView2 |", "|-------------|----------|----------|"]
    c_queries = shell_of(pv.chrom_runtime).get("mediaQueries") or []
    w_queries = shell_of(pv.wv_runtime).get("mediaQueries") or []
    for index in range(min(len(c_queries), len(w_queries))):
        c_query = c_queries[index]
        w_query = w_queries[index]
        lines.append(f"| `{c_query.get('query')}` | {fmt(c_query.get('matches'))} | {fmt(w_query.get('matches'))} |")
    return lines


def _rect_text(rect: dict) -> str:
    if not rect:
        return "n/a"
    return (f"x={rect.get('x')}, y={rect.get('y')}, w={rect.get('width')}, "
            f"h={rect.get('height')}")


def shell_insets_table(pv: "PairView") -> list[str]:
    c = (shell_of(pv.chrom_runtime) or {}).get("shellInsets") or {}
    w = (shell_of(pv.wv_runtime) or {}).get("shellInsets") or {}
    if not c and not w:
        return []
    lines = ["**Desktop shell insets (content offset inside the shell):**", ""]
    rows = [
        ("desktop padding-top", c.get("paddingTop"), w.get("paddingTop")),
        ("desktop border-top-width", c.get("borderTopWidth"), w.get("borderTopWidth")),
        ("desktop computed height", c.get("height"), w.get("height")),
        ("desktop min-height", c.get("minHeight"), w.get("minHeight")),
        ("desktop display", c.get("display"), w.get("display")),
        ("desktop flex-direction", c.get("flexDirection"), w.get("flexDirection")),
        ("desktop grid-template-rows", c.get("gridTemplateRows"), w.get("gridTemplateRows")),
        ("desktop gap", c.get("gap"), w.get("gap")),
        ("desktop inline style", c.get("inlineStyle"), w.get("inlineStyle")),
        ("desktop style cssText", c.get("cssText"), w.get("cssText")),
        ("global topbar rect", c.get("globalTopbar"), w.get("globalTopbar")),
        ("global topbar offsetHeight", c.get("globalTopbarHeight"), w.get("globalTopbarHeight")),
        ("topbar margin-bottom", c.get("topbarMarginBottom"), w.get("topbarMarginBottom")),
        ("topbar position", c.get("topbarPosition"), w.get("topbarPosition")),
        ("media (max-width: 900px) matches", (c.get("mq") or {}).get("w900"), (w.get("mq") or {}).get("w900")),
        ("media (max-width: 1024px) matches", (c.get("mq") or {}).get("w1024"), (w.get("mq") or {}).get("w1024")),
        ("media (min-width: 761px) matches", (c.get("mq") or {}).get("min761"), (w.get("mq") or {}).get("min761")),
        ("workspace grid columns", c.get("workspaceColumns"), w.get("workspaceColumns")),
    ]
    lines.append("| Property | Chromium | WebView2 |")
    lines.append("|----------|----------|----------|")
    for label, cv, wv in rows:
        delta = _metric_delta(cv, wv)
        lines.append(f"| {label} | {cv or 'n/a'} | {wv or 'n/a'} | {delta} |")
    for engine_label, payload in (("Chromium", c.get("desktopRules")), ("WebView2", w.get("desktopRules"))):
        if not payload:
            continue
        rules = payload.get("rules") or [] if isinstance(payload, dict) else payload
        lines.append(f"**{engine_label} rules mentioning grid-template-rows:**")
        for rule in rules:
            lines.append(f"- `{rule.get('selector')}` — `{rule.get('text')}` (sheet `{rule.get('href') or 'inline'}`)")
        if isinstance(payload, dict):
            for rule in payload.get("adoptedRules") or []:
                lines.append(f"- **Adopted sheet:** `{rule.get('selector')}` — `{rule.get('text')}`")
            lines.append(f"- Sheets inspected: `{payload.get('stylesheets')}`; adopted sheets: `{payload.get('adopted')}`")
        lines.append("")
    lines.append("| Child (Chromium / WebView2) | Rect C / W | Display C / W | Margin-top C / W | Margin-bottom C / W | Min-height C / W | Computed height C / W | Grid row C / W |")
    lines.append("|------------------------------|-------------|----------------|-------------------|---------------------|-------------------|-----------------------|-------------------|")
    ck = c.get("children") or []
    wk = w.get("children") or []
    if not ck and not wk:
        lines.append("| n/a | n/a | n/a | n/a |")
    for index in range(max(len(ck), len(wk))):
        cstep = ck[index] if index < len(ck) else {}
        wstep = wk[index] if index < len(wk) else {}
        lines.append(
            f"| {cstep.get('path') or 'n/a'} / {wstep.get('path') or 'n/a'} | "
            f"{_rect_text(cstep.get('rect'))} / {_rect_text(wstep.get('rect'))} | "
            f"{cstep.get('display') or 'n/a'} / {wstep.get('display') or 'n/a'} | "
            f"{cstep.get('marginTop') or 'n/a'} / {wstep.get('marginTop') or 'n/a'} | "
            f"{cstep.get('marginBottom') or 'n/a'} / {wstep.get('marginBottom') or 'n/a'} | "
            f"{cstep.get('minHeight') or 'n/a'} / {wstep.get('minHeight') or 'n/a'} | "
            f"{cstep.get('height') or 'n/a'} / {wstep.get('height') or 'n/a'} | "
            f"{cstep.get('gridRow') or 'n/a'} / {wstep.get('gridRow') or 'n/a'} |"
        )
    lines.append("")
    return lines


def position_chain_differs(pv: "PairView", tolerance: float = 0.5) -> bool:
    c_chains = shell_of(pv.chrom_runtime).get("positionChains") or {}
    w_chains = shell_of(pv.wv_runtime).get("positionChains") or {}
    for selector in (".frame-shell", "#app-frame", ".sidebar", ".main-panel"):
        c_steps = c_chains.get(selector) or []
        w_steps = w_chains.get(selector) or []
        for index in range(min(len(c_steps), len(w_steps))):
            c_rect = c_steps[index].get("rect") or {}
            w_rect = w_steps[index].get("rect") or {}
            if rect_mismatch(c_rect, w_rect, tolerance) is True:
                return True
            c_top = (c_steps[index].get("computed") or {}).get("top")
            w_top = (w_steps[index].get("computed") or {}).get("top")
            if c_top and w_top and c_top != w_top:
                return True
    return False


def position_chain_table(pv: "PairView", limit: int = 8) -> list[str]:
    """Render the content-container position chain that explains the 2 px offset."""
    c_shell = shell_of(pv.chrom_runtime)
    w_shell = shell_of(pv.wv_runtime)
    c_chains = c_shell.get("positionChains") or {}
    w_chains = w_shell.get("positionChains") or {}
    lines = ["**Position chain (content container upward):**", ""]
    rendered = False
    for selector in (".frame-shell", "#app-frame", ".sidebar"):
        c_steps = c_chains.get(selector) or []
        w_steps = w_chains.get(selector) or []
        if not c_steps and not w_steps:
            continue
        rendered = True
        lines.extend([f"`{selector}`", ""])
        lines.extend(
            [
                "| # | Element (Chromium / WebView2) | Chromium rect | WebView2 rect | Rect delta | C position / top | W position / top | C margin-top | W margin-top |",
                "|---|------------------------------|---------------|---------------|------------|------------------|------------------|--------------|--------------|",
            ]
        )
        for index in range(min(max(len(c_steps), len(w_steps)), limit)):
            cs = c_steps[index] if index < len(c_steps) else {}
            ws = w_steps[index] if index < len(w_steps) else {}
            c_rect = cs.get("rect") or {}
            w_rect = ws.get("rect") or {}
            delta = rect_delta(c_rect, w_rect) if c_rect and w_rect else "n/a"

            def value(step, prop):
                return (step.get("computed") or {}).get(prop) or "—"

            lines.append(
                f"| {index} | `{cs.get('path') or '—'}` / `{ws.get('path') or '—'}` | {fmt_rect(c_rect) or '—'} | {fmt_rect(w_rect) or '—'} | {delta} | {value(cs, 'position')} / {value(cs, 'top')} | {value(ws, 'position')} / {value(ws, 'top')} | {value(cs, 'margin-top')} | {value(ws, 'margin-top')} |"
            )
        lines.append("")
    if not rendered:
        lines.append("- Position-chain evidence was not recorded for this pair.")
        lines.append("")
        return lines
    return lines


def shell_pair_section(pv: "PairView") -> list[str]:
    c_shell = shell_of(pv.chrom_runtime)
    w_shell = shell_of(pv.wv_runtime)
    lines = [f"### `{pv.key}`", ""]
    has_evidence = bool(c_shell.get("topbarExists") is not None or c_shell.get("ancestors")) or bool(
        w_shell.get("topbarExists") is not None or w_shell.get("ancestors")
    )
    if not has_evidence:
        lines.append("- Shell geometry evidence was not recorded for this pair.")
        lines.append("")
        return lines
    first = first_differing_ancestor(c_shell, w_shell)
    metric_diffs = [row for row in shell_metric_rows(pv) if _metric_delta(row[1], row[2]) not in ("same", "not recorded")]
    if not first and not metric_diffs and not position_chain_differs(pv):
        lines.append("- Shell metrics, ancestor chain, topbar rules, and media-query state match between Chromium and WebView2.")
        lines.append("")
        return lines
    if first:
        lines.append(
            f"- **First differing ancestor:** `{first.get('path')}` (depth {first.get('depth')}) — Chromium `{fmt_rect(first['c'].get('rect'))}` vs WebView2 `{fmt_rect(first['w'].get('rect'))}` ({first.get('delta')})."
        )
    else:
        lines.append("- **First differing ancestor:** none recorded (ancestor chains match or evidence is incomplete).")
    lines.append("")
    lines.append("**Topbar metrics (Chromium vs WebView2):**")
    lines.append("")
    lines.extend(shell_metric_table(pv))
    lines.append("")
    lines.append("**Ancestor chain (topbar upward):**")
    lines.append("")
    lines.extend(ancestor_table(pv))
    lines.append("")
    lines.extend(shell_insets_table(pv))
    lines.extend(position_chain_table(pv))
    lines.append("**Effective topbar rules (read-only inspection):**")
    lines.append("")
    lines.extend(stylesheet_evidence_table(pv))
    lines.append("")
    lines.append("**Media queries:**")
    lines.append("")
    lines.extend(media_query_table(pv))
    lines.append("")
    return lines


def pair_detail(pv: PairView) -> list[str]:
    comp = pv.comparator or {}
    off = pv.offset or {}
    best = off.get("best_offset") or {}
    original = off.get("original") or {}
    c = geometry(pv.chrom_runtime) or {}
    w = geometry(pv.wv_runtime) or {}
    cls = pv.classification or {}
    lines = [f"### `{pv.key}` — {'PASS' if comp.get('passed') else 'FAIL'}", ""]

    if comp.get("error"):
        lines.append(f"- **Comparator error:** `{comp['error']}`")
    else:
        lines.append(
            f"- **SSIM:** {fmt(comp.get('ssim'), 6)} (minimum {fmt(THRESHOLDS['ssim_min'], 3)})"
        )
        lines.append(
            f"- **Changed pixels:** {fmt(comp.get('diff_percent'), 4)}% (maximum {fmt(THRESHOLDS['diff_percent_max'], 1)}%)"
        )
        lines.append(f"- **Mean abs channel error:** {fmt(comp.get('mean_abs_channel_error'), 4)}")
        bbox = comp.get('diff_bounding_box_xyxy')
        lines.append(f"- **Diff bounding box (xyxy):** `{bbox if bbox else 'none (no changed pixels)'}`")
        for key in ("diff_percent_delta_gt_1", "diff_percent_delta_gt_2", "diff_percent_delta_gt_5", "diff_percent_delta_gt_10"):
            lines.append(f"- **{key.replace('_', ' ')}:** {fmt(comp.get(key), 4)}%")
        lines.append(f"- **Chromium shape / WebView2 shape / expected shape:** `{comp.get('chromium_shape')}` / `{comp.get('webview2_shape')}` / `{comp.get('expected_shape')}`")
        lines.append(f"- **Chromium SHA-256:** `{comp.get('chromium_sha256') or 'not recorded'}`")
        lines.append(f"- **WebView2 SHA-256:** `{comp.get('webview2_sha256') or 'not recorded'}`")
    lines.append("")

    if off:
        lines.append("**Offset diagnostic (read-only, ±5 px):**")
        lines.append("")
        lines.append(f"- Original mean abs channel error: {fmt(original.get('mean_abs_channel_error'), 4)}")
        lines.append(f"- Original SSIM: {fmt(original.get('ssim'), 6)}")
        lines.append(f"- Original changed pixels: {fmt(original.get('changed_percent'), 4)}%")
        lines.append(f"- Original pixels with max-channel delta > 10: {fmt(original.get('pct_delta_gt_10'), 4)}%")
        lines.append(f"- Best offset: dx={fmt(best.get('dx'), 0)}, dy={fmt(best.get('dy'), 0)}")
        lines.append(f"- Aligned mean abs channel error: {fmt(best.get('mean_abs_channel_error'), 4)}")
        lines.append(f"- Improvement ratio (aligned / original): {fmt(off.get('improvement_ratio'), 4)}")
        lines.append(f"- `offset_helps` (aligned error < 50% of original): **{fmt(off.get('offset_helps'))}**")
    else:
        lines.append("**Offset diagnostic:** not available for this pair.")
    lines.append("")

    lines.append("**Runtime geometry (Chromium vs WebView2):**")
    lines.append("")
    lines.append("| Metric | Chromium | WebView2 | Delta / match |")
    lines.append("|--------|----------|----------|---------------|")
    rows = [
        ("innerWidth", fmt(c.get("innerWidth"), 0), fmt(w.get("innerWidth"), 0), "exact" if c.get("innerWidth") == w.get("innerWidth") else "differs"),
        ("innerHeight", fmt(c.get("innerHeight"), 0), fmt(w.get("innerHeight"), 0), "exact" if c.get("innerHeight") == w.get("innerHeight") else "differs"),
        ("outerWidth", fmt(c.get("outerWidth"), 0), fmt(w.get("outerWidth"), 0), "reported"),
        ("outerHeight", fmt(c.get("outerHeight"), 0), fmt(w.get("outerHeight"), 0), "reported"),
        ("devicePixelRatio", fmt(c.get("devicePixelRatio"), 3), fmt(w.get("devicePixelRatio"), 3), "exact" if c.get("devicePixelRatio") == w.get("devicePixelRatio") else "differs"),
        ("visualViewport (w x h)", fmt_size(c.get("visualViewport")), fmt_size(w.get("visualViewport")), "reported"),
        ("Tauri window label", str(c.get("nativeLabel")), str(w.get("nativeLabel")), "reported"),
        ("Tauri innerSize (w x h)", fmt_size(c.get("nativeInner")), fmt_size(w.get("nativeInner")), "exact" if c.get("nativeInner") == w.get("nativeInner") else "differs"),
        ("Tauri outerSize (w x h)", fmt_size(c.get("nativeOuter")), fmt_size(w.get("nativeOuter")), "reported"),
        ("Tauri scaleFactor", fmt(c.get("scaleFactor"), 3), fmt(w.get("scaleFactor"), 3), "exact" if c.get("scaleFactor") == w.get("scaleFactor") else "differs"),
        ("document client (w x h)", fmt_size(c.get("client")), fmt_size(w.get("client")), "exact" if c.get("client") == w.get("client") else "differs"),
        ("body rect", fmt_rect(c.get("bodyRect")), fmt_rect(w.get("bodyRect")), rect_delta(c.get("bodyRect"), w.get("bodyRect"))),
        ("topbar rect", fmt_rect(c.get("topbarRect")), fmt_rect(w.get("topbarRect")), rect_delta(c.get("topbarRect"), w.get("topbarRect"))),
        ("sidebar rect", fmt_rect(c.get("sidebarRect")), fmt_rect(w.get("sidebarRect")), rect_delta(c.get("sidebarRect"), w.get("sidebarRect"))),
        ("frame-shell rect", fmt_rect(c.get("frameShellRect")), fmt_rect(w.get("frameShellRect")), rect_delta(c.get("frameShellRect"), w.get("frameShellRect"))),
        ("#app-frame rect", fmt_rect(c.get("appFrameRect")), fmt_rect(w.get("appFrameRect")), rect_delta(c.get("appFrameRect"), w.get("appFrameRect"))),
        ("iframe count", fmt(c.get("frameCount"), 0), fmt(w.get("frameCount"), 0), "exact" if c.get("frameCount") == w.get("frameCount") else "differs"),
        ("iframe sources", str(c.get("frameSources")), str(w.get("frameSources")), "exact" if c.get("frameSources") == w.get("frameSources") else "differs"),
        ("pathname + hash", f"{c.get('pathname')}{c.get('hash') or ''}", f"{w.get('pathname')}{w.get('hash') or ''}", "exact" if (c.get("pathname"), c.get("hash")) == (w.get("pathname"), w.get("hash")) else "differs"),
        ("app button count", fmt(c.get("appButtons"), 0), fmt(w.get("appButtons"), 0), "exact" if c.get("appButtons") == w.get("appButtons") else "differs"),
        ("capture-token present", fmt(c.get("hasToken")), fmt(w.get("hasToken")), "exact" if c.get("hasToken") == w.get("hasToken") else "differs"),
        ("document.readyState", str(c.get("readyState")), str(w.get("readyState")), "exact" if c.get("readyState") == w.get("readyState") else "differs"),
        ("document.fonts.status", str(c.get("fontsStatus")), str(w.get("fontsStatus")), "exact" if c.get("fontsStatus") == w.get("fontsStatus") else "differs"),
    ]
    for label, cv, wv, delta in rows:
        lines.append(f"| {label} | {cv} | {wv} | {delta} |")
    lines.append("")

    lines.append("**Shell metrics (topbar):**")
    lines.append("")
    lines.extend(shell_metric_table(pv))
    lines.append("")
    for engine, diag, png in (("Chromium", pv.chrom_capture, pv.chrom_png), ("WebView2", pv.wv_capture, pv.wv_png)):
        lines.append(f"**{engine} capture diagnostics:**")
        lines.append("")
        if not diag:
            lines.append("- capture diagnostic JSON not available")
        else:
            lines.append(f"- capture attempts: {fmt(diag.get('capture_attempts'), 0)}")
            hashes = diag.get("capture_hashes") or []
            if hashes:
                rendered = " / ".join(f"h{i}={str(h)[:12]}" for i, h in enumerate(hashes, 1))
                lines.append(f"- capture hashes: `{rendered}` (equal: **{fmt(len(hashes) == 2 and hashes[0] == hashes[1])}**)")
            recorded = diag.get("png_dimensions") or {}
            stats = png_stats(png)
            lines.append(f"- recorded PNG dimensions: {recorded.get('width')}x{recorded.get('height')}; actual: {stats.get('width')}x{stats.get('height')}")
            readiness = diag.get("visual_readiness") or []
            if readiness:
                summary = []
                for frame in readiness:
                    if frame.get("error"):
                        summary.append(f"frame error {frame['error']}")
                    else:
                        summary.append(f"ready={frame.get('ready')}, skeletons={frame.get('skeletons')}, busy={frame.get('busy')}, text={frame.get('textLength')}")
                lines.append("- visual readiness: " + "; ".join(summary))
            frames = diag.get("frame_diagnostics") or []
            if frames:
                frame_summary = []
                for frame in frames:
                    if frame.get("error"):
                        frame_summary.append(f"#{frame.get('index')} error={frame['error']}")
                    else:
                        frame_summary.append(
                            f"#{frame.get('index')} {frame.get('body_width')}x{frame.get('body_height')}"
                        )
                lines.append("- iframe document body sizes: " + "; ".join(frame_summary))
            layout = diag.get("cdp_layout_metrics") or {}
            if layout and not layout.get("error"):
                css = layout.get("cssLayoutViewport") or {}
                lines.append(
                    f"- CDP layout viewport: {fmt(css.get('clientWidth'), 0)}x{fmt(css.get('clientHeight'), 0)}; content {fmt((layout.get('contentSize') or {}).get('width'), 0)}x{fmt((layout.get('contentSize') or {}).get('height'), 0)}"
                )
        lines.append("")

    lines.append("**Initial classification:**")
    lines.append("")
    lines.append(f"- **Primary:** {cls.get('label')}")
    lines.append(f"- **Confidence:** {cls.get('confidence')}")
    for reason in cls.get("evidence") or []:
        lines.append(f"- **Evidence:** {reason}")
    if cls.get("alternatives"):
        lines.append("- **Alternatives considered:** " + "; ".join(cls["alternatives"]))
    lines.append("")
    return lines


def safe_pair_detail(pv: "PairView") -> list[str]:
    try:
        return pair_detail(pv)
    except Exception as exc:
        return [
            f"### `{pv.key}` — detail unavailable",
            "",
            f"- **Detail generation error:** `{type(exc).__name__}: {exc}`",
            "",
        ]


def fallback_report(evidence_root: Path, preflight: Path, error_text: str) -> str:
    return "\n".join(
        [
            "# R26 Windows Preflight Diagnostic Summary",
            "",
            f"- **Evidence root:** `{evidence_root}`",
            f"- **Preflight directory:** `{preflight}`",
            "- **Comparator result:** unavailable",
            "- **Status:** diagnostic summary generator encountered an unexpected error",
            "",
            "## Generator error",
            "",
            "```text",
            error_text.rstrip(),
            "```",
            "",
            "## Evidence inventory",
            "",
            f"- Comparator report: `{preflight / 'gate-2-preflight.json'}`",
            f"- Offset diagnostic: `{preflight / 'r26-offset-analysis.json'}`",
            f"- Runtime diagnostics: `{preflight / 'gate2-runtime-diagnostics'}`",
            f"- Capture diagnostics: `{preflight / 'gate23-diagnostics'}`",
            "",
            "No thresholds, screenshots, source68 files, or production configuration were changed.",
            "",
        ]
    )


def capture_log_tail(preflight: Path, limit: int = 120) -> list[str]:
    path = preflight / "capture.log"
    if not path.is_file():
        return []
    try:
        lines = path.read_text(encoding="utf-8", errors="replace").splitlines()
    except OSError:
        return []
    return lines[-limit:]


def readiness_probe_section(preflight: Path, limit: int = 6) -> list[str]:
    """Render the read-only frame probe emitted when visual readiness times out."""
    path = preflight / "capture.log"
    if not path.is_file():
        return []
    probes = []
    try:
        for line in path.read_text(encoding="utf-8", errors="replace").splitlines():
            if '"readiness_failure"' not in line:
                continue
            start = line.find("{")
            end = line.rfind("}")
            if start < 0 or end <= start:
                continue
            try:
                payload = json.loads(line[start:end + 1])
            except Exception:
                continue
            probe = payload.get("frame_probe") or []
            if probe:
                probes.append((payload.get("readiness_failure"), probe, payload.get("recent_api_requests") or []))
    except Exception:
        return []
    if not probes:
        return []
    lines = [
        "## 4c. Readiness failure frame probe",
        "",
        "Read-only probe captured after the readiness deadline. It reports what each frame was still waiting on; it never mutates app state.",
        "",
    ]
    for number, (error, probe, api_calls) in enumerate(probes[:limit], 1):
        lines.extend([f"### Probe {number}", ""])
        lines.append(f"- **Error:** `{error}`")
        if api_calls:
            recent = ", ".join(f"`{item.get('route')}`" for item in api_calls[-8:])
            lines.append(f"- **Recent API calls:** {recent}")
        else:
            lines.append("- **Recent API calls:** none")
        lines.extend([
            "",
            "| Frame URL | Skeletons | Local DB ready | Unhandled rejections | Window errors | Storage keys |",
            "|-----------|-----------|----------------|----------------------|---------------|--------------|",
        ])
        for row in probe:
            if row.get("error"):
                lines.append(f"| — | — | — | — | `{row['error']}` | — |")
                continue
            rejections = "; ".join(str(item) for item in (row.get("unhandled_rejections") or [])[:2]) or "—"
            errors = "; ".join(str(item) for item in (row.get("window_errors") or [])[:2]) or "—"
            keys = ", ".join(f"`{key}`" for key in (row.get("storage_keys") or [])[:8]) or "—"
            lines.append(
                f"| `{row.get('url', '?')}` | {row.get('skeletons', '?')} | {row.get('local_db_ready', '?')} | {rejections} | {errors} | {keys} |"
            )
            if row.get("messages"):
                rendered = ", ".join(
                    f"{item.get('dir')}:{item.get('type')}[{','.join(item.get('keys') or [])}]"
                    for item in row["messages"][-12:]
                )
                lines.append(f"- **Window messages:** `{rendered}`")
            if row.get("skeleton_context"):
                for index, context in enumerate(row["skeleton_context"][:2], 1):
                    def _node_label(step):
                        label = step.get("tag") or "?"
                        if step.get("id"):
                            label += "#" + str(step.get("id"))
                        classes = step.get("cls")
                        if isinstance(classes, str) and classes:
                            label += "." + ".".join(classes.split()[:2])
                        return label

                    chain = " > ".join(_node_label(step) for step in (context or [])) or "n/a"
                    lines.append(f"- **Skeleton {index} ancestry:** `{chain}`")
            if row.get("root_html"):
                lines.append(f"- **Root markup (first 1200 chars):** `{str(row['root_html'])[:1200]}`")
            if row.get("skeleton_html"):
                for index, html in enumerate(row["skeleton_html"][:2], 1):
                    lines.append(f"- **Skeleton {index} HTML:** `{html}`")
        lines.append("")
    return lines


def build_report(evidence_root: Path, preflight: Path, views: list[PairView]) -> str:
    comparator = load_json(preflight / "gate-2-preflight.json") or {}
    offset = load_json(preflight / "r26-offset-analysis.json") or {}
    offset_summary = offset.get("summary") or {}
    now = datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    lines = [
        "# R26 Windows Preflight Diagnostic Summary",
        "",
        f"- **Generated (UTC):** {now}",
        f"- **Evidence root:** `{evidence_root}`",
        f"- **Preflight directory:** `{preflight}`",
        f"- **Comparator result:** {'PASS' if comparator.get('passed') else 'FAIL'} — {fmt(comparator.get('passed_pairs'), 0)}/{fmt(comparator.get('expected_pairs'), 0)} pairs passed",
        f"- **Offset summary:** pairs={fmt(offset_summary.get('pairs'), 0)}, offset_helped_pairs={fmt(offset_summary.get('offset_helped_pairs'), 0)}, zero_offset_pairs={fmt(offset_summary.get('zero_offset_pairs'), 0)}",
        f"- **Thresholds (unchanged):** SSIM >= {fmt(THRESHOLDS['ssim_min'], 3)}; changed pixels <= {fmt(THRESHOLDS['diff_percent_max'], 1)}%",
        "",
        "> This report is diagnostic evidence only. It does not change thresholds, acceptance screenshots, `source68/wp-store-manager`, production CSP, or the comparator. Classifications are initial heuristics; they are not release verdicts and do not by themselves justify a code change.",
        "",
        "## 1. Pair results",
        "",
    ]
    lines.extend(pair_table(views))
    lines.append("")
    lines.append("## 2. Geometry comparison")
    lines.append("")
    lines.append("### Viewport and native window")
    lines.append("")
    lines.extend(geometry_table(views))
    lines.append("")
    lines.append("### DOM rectangles and frame structure")
    lines.append("")
    lines.extend(dom_rect_table(views))
    lines.append("")

    lines.append("## 3. Per-pair detail")
    lines.append("")
    for pv in views:
        lines.extend(safe_pair_detail(pv))

    lines.append("## 4a. Shell geometry and CSS evidence")
    lines.append("")
    lines.append("Read-only computed-style and stylesheet evidence. It explains layout differences without changing any acceptance screenshot.")
    lines.append("")
    for pv in views:
        lines.extend(shell_pair_section(pv))

    lines.append("## 4. Cross-pair observations")
    lines.append("")
    url_mismatch = sum(
        1 for pv in views
        if (geometry(pv.chrom_runtime) or {}).get("pathname") != (geometry(pv.wv_runtime) or {}).get("pathname")
        or (geometry(pv.chrom_runtime) or {}).get("hash") != (geometry(pv.wv_runtime) or {}).get("hash")
    )
    button_mismatch = sum(
        1 for pv in views
        if (geometry(pv.chrom_runtime) or {}).get("appButtons") != (geometry(pv.wv_runtime) or {}).get("appButtons")
    )
    frame_mismatch = sum(1 for pv in views if frame_geometry_reasons(geometry(pv.chrom_runtime), geometry(pv.wv_runtime), pv))
    window_mismatch = sum(1 for pv in views if window_geometry_reasons(geometry(pv.chrom_runtime), geometry(pv.wv_runtime)))
    blank_count = sum(1 for pv in views if pv.wv_blank)
    unstable = sum(1 for pv in views if capture_instability(pv.wv_capture)[0])
    dimension_mismatch = sum(
        1 for pv in views
        if (pv.comparator or {}).get("error") == "dimension mismatch or viewport contract mismatch"
        or ((pv.comparator or {}).get("chromium_shape") and (pv.comparator or {}).get("webview2_shape") and (pv.comparator or {}).get("chromium_shape") != (pv.comparator or {}).get("webview2_shape"))
    )
    lines.extend(
        [
            f"- Pairs: {len(views)}",
            f"- Top-level URL/hash mismatches: {url_mismatch}",
            f"- App-button-count mismatches: {button_mismatch}",
            f"- Window/client geometry mismatches: {window_mismatch}",
            f"- Frame/iframe geometry mismatches: {frame_mismatch}",
            f"- Blank or near-blank WebView2 captures: {blank_count}",
            f"- WebView2 capture-hash instability: {unstable}",
            f"- Screenshot dimension mismatches: {dimension_mismatch}",
            f"- Pairs with `offset_helps=true`: {sum(1 for pv in views if (pv.offset or {}).get('offset_helps'))}",
            f"- Pairs with best offset (0,0): {sum(1 for pv in views if ((pv.offset or {}).get('best_offset') or {}).get('dx') == 0 and ((pv.offset or {}).get('best_offset') or {}).get('dy') == 0)}",
            "",
        ]
    )

    capture_log = capture_log_tail(preflight)
    if capture_log:
        lines.append("## 4b. Capture diagnostics log (tail)")
        lines.append("")
        lines.append("```text")
        lines.extend(capture_log)
        lines.append("```")
        lines.append("")
    lines.extend(readiness_probe_section(preflight))

    lines.append("## 5. Classification summary")
    lines.append("")
    lines.append("| Pair | Result | Primary classification | Confidence | Key evidence |")
    lines.append("|------|--------|------------------------|------------|--------------|")
    for pv in views:
        cls = pv.classification or {}
        evidence = "; ".join((cls.get("evidence") or [])[:3])
        lines.append(
            f"| `{pv.key}` | {'PASS' if (pv.comparator or {}).get('passed') else 'FAIL'} | {cls.get('label')} | {cls.get('confidence')} | {evidence} |"
        )
    lines.append("")

    lines.append("## 6. Evidence inventory and integrity")
    lines.append("")
    for label, path in (
        ("Comparator report", preflight / "gate-2-preflight.json"),
        ("Offset diagnostic", preflight / "r26-offset-analysis.json"),
        ("Chromium runtime diagnostics", preflight / "gate2-runtime-diagnostics" / "chromium"),
        ("WebView2 runtime diagnostics", preflight / "gate2-runtime-diagnostics" / "webview2"),
        ("Chromium capture diagnostics", preflight / "gate23-diagnostics" / "chromium"),
        ("WebView2 capture diagnostics", preflight / "gate23-diagnostics" / "webview2"),
    ):
        if path.is_file():
            lines.append(f"- `{label}`: `{path}` — SHA-256 `{sha256_file(path)}`")
        elif path.is_dir():
            files = sorted(p for p in path.rglob("*.json") if p.is_file())
            lines.append(f"- `{label}`: `{path}` — {len(files)} JSON file(s)")
        else:
            lines.append(f"- `{label}`: **MISSING** (`{path}`)")
    lines.append("")
    lines.append("## 7. Next-step constraints")
    lines.append("")
    lines.append("- Re-run `.github/workflows/r26-windows-preflight.yml` (or the canonical gate workflow) to refresh this evidence; do not reuse stale screenshots.")
    lines.append("- Classify each failed pair independently before changing code. A single failed pair must not be generalized to all four.")
    lines.append("- Apply at most one evidence-based, single-variable change per round; keep SSIM >= 0.995 and changed pixels <= 0.1% unchanged.")
    lines.append("- Do not edit `source68/wp-store-manager`, production CSP, or release signing settings from this diagnostic path.")
    lines.append("")
    return "\n".join(lines)


def main() -> int:
    parser = argparse.ArgumentParser(description="Publish an R26 Windows preflight diagnostic summary (read-only).")
    parser.add_argument("--evidence", type=Path, default=Path("parity-evidence"), help="Evidence root (parity-evidence) or its r23-preflight directory")
    parser.add_argument("--output", type=Path, default=None, help="Markdown output path")
    parser.add_argument("--strict", action="store_true", help="Exit nonzero when no comparator pairs are found")
    args = parser.parse_args()

    evidence_root, preflight = resolve_layout(args.evidence)
    output = args.output or (evidence_root / SUMMARY_NAME)
    output.parent.mkdir(parents=True, exist_ok=True)

    try:
        views = collect_pairs(preflight)
        report = build_report(evidence_root, preflight, views)
    except Exception:
        import traceback

        report = fallback_report(evidence_root, preflight, traceback.format_exc())
        views = []
    output.write_text(report, encoding="utf-8")

    comparator = load_json(preflight / "gate-2-preflight.json") or {}
    passed = comparator.get("passed_pairs")
    failed = comparator.get("failed_pairs")
    try:
        counts = _classification_counts(views)
    except Exception:
        counts = {}
    print(
        json.dumps(
            {
                "summary": str(output),
                "pairs": len(views),
                "passed_pairs": passed,
                "failed_pairs": failed,
                "classification_counts": counts,
            },
            ensure_ascii=False,
        )
    )
    if args.strict and not views:
        return 1
    return 0


def _classification_counts(views: list[PairView]) -> dict:
    counts: dict[str, int] = {}
    for pv in views:
        label = (pv.classification or {}).get("label") or "unclassified"
        counts[label] = counts.get(label, 0) + 1
    return counts


if __name__ == "__main__":
    raise SystemExit(main())
