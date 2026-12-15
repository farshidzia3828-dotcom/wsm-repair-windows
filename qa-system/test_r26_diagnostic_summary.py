#!/usr/bin/env python3
"""Synthetic-only regression test for publish_r26_diagnostic_summary.py.

Builds a temporary preflight evidence tree, runs the read-only summary
generator, and asserts that every required table and classification appears.
No real screenshots, source68 files, or Windows evidence are used.
"""
from __future__ import annotations

import importlib.util
import json
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
SCRIPT = ROOT / "qa-system" / "publish_r26_diagnostic_summary.py"


def load_generator():
    spec = importlib.util.spec_from_file_location("r26_summary", SCRIPT)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def write_json(path: Path, payload) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(payload, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


def write_png(path: Path, width: int = 800, height: int = 600, blank: bool = False) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    try:
        from PIL import Image, ImageDraw
    except Exception as exc:  # pragma: no cover
        raise SystemExit(f"Pillow is required for this test: {exc}")
    if blank:
        image = Image.new("RGB", (width, height), (255, 255, 255))
    else:
        image = Image.new("RGB", (width, height), (245, 245, 245))
        draw = ImageDraw.Draw(image)
        for y in range(0, height, 24):
            shade = 220 + ((y // 24) % 3) * 8
            draw.rectangle([0, y, width, y + 23], fill=(shade, shade, shade))
        draw.rectangle([20, 20, 220, 90], fill=(30, 90, 160))
        draw.rectangle([240, 20, 420, 90], fill=(200, 40, 40))
        draw.rectangle([440, 20, 760, 90], fill=(30, 140, 90))
    image.save(path)


def runtime(engine: str, key: str, *, inner_width=800, inner_height=600, native_inner=None, app_buttons=24, pathname="/", hash_value="") -> dict:
    native = native_inner or (inner_width, inner_height)
    rect = lambda w, h, y=0: {"x": 0, "y": y, "width": w, "height": h, "top": y, "right": w, "bottom": y + h, "left": 0}
    return {
        "engine": engine,
        "scenario": key,
        "captured_at_unix": 1763000000.0,
        "url": f"http://127.0.0.1:1420/desktop.html{hash_value}",
        "title": "WP Store Manager Desktop",
        "pathname": pathname,
        "hash": hash_value,
        "innerWidth": inner_width,
        "innerHeight": inner_height,
        "outerWidth": inner_width,
        "outerHeight": inner_height,
        "devicePixelRatio": 1,
        "screen": {"w": 1920, "h": 1080, "aw": 1920, "ah": 1040},
        "visualViewport": {"w": inner_width, "h": inner_height, "scale": 1},
        "docEl": {"clientW": inner_width, "clientH": inner_height, "scrollW": inner_width, "scrollH": inner_height},
        "body": {"clientW": inner_width, "clientH": inner_height, "rect": rect(inner_width, inner_height), "textLength": 120},
        "rects": {
            "topbar": rect(inner_width, 52),
            "workspace": rect(inner_width, inner_height - 52, 52),
            "mainPanel": rect(inner_width - 220, inner_height - 52, 52),
            "frameShell": rect(inner_width - 220, inner_height - 52, 52),
            "appFrame": rect(inner_width - 220, inner_height - 52, 52),
            "sidebar": rect(220, inner_height, 0),
        },
        "nativeWindow": {"label": "main", "inner": {"width": native[0], "height": native[1]}, "outer": {"width": native[0], "height": native[1]}, "scaleFactor": 1},
        "nativeError": "",
        "fontsStatus": "loaded",
        "readyState": "complete",
        "appButtons": app_buttons,
        "hasTauri": True,
        "hasTauriInternals": True,
        "currentLabel": "main",
        "storageKeys": ["wsm_session", "wsm_theme"],
        "hasToken": True,
        "hasCaptureToken": True,
        "frameCount": 1,
        "frameSources": ["http://127.0.0.1:1420/club.html"],
        "background": "rgb(245, 245, 245)",
        "shell": {
            "topbarExists": True,
            "topbarRect": rect(inner_width, 52),
            "topbarOffsetHeight": 52,
            "topbarScrollHeight": 52,
            "topbarClientHeight": 52,
            "topbarComputed": {"height": "52px", "line-height": "1.5", "font-size": "14px", "padding-top": "10px", "padding-bottom": "10px", "border-top-width": "1px", "border-bottom-width": "1px", "box-sizing": "border-box", "display": "flex", "position": "sticky", "align-items": "center"},
            "ancestors": [
                {"depth": 0, "tag": "header", "id": None, "cls": "topbar", "path": "header.topbar", "rect": rect(inner_width, 52), "offsetHeight": 52, "scrollHeight": 52, "clientHeight": 52, "computed": {"height": "52px", "line-height": "1.5"}},
                {"depth": 1, "tag": "div", "id": None, "cls": "app-shell", "path": "div.app-shell", "rect": rect(inner_width, inner_height), "offsetHeight": inner_height, "scrollHeight": inner_height, "clientHeight": inner_height, "computed": {"height": "100vh"}},
            ],
            "children": [
                {"tag": "span", "cls": "brand", "path": "span.brand", "rect": rect(120, 52), "textLength": 24, "lineHeight": "1.5", "fontSize": "14px", "display": "inline-flex", "position": "static", "whiteSpace": "nowrap", "overflowX": "visible", "overflowY": "visible"},
            ],
            "stylesheets": [
                {"href": "http://127.0.0.1:1420/assets/app.css", "disabled": False, "ruleCount": 42, "relevant": [{"selector": ".topbar", "decls": {"height": "52px", "display": "flex", "box-sizing": "border-box"}, "media": None}]},
            ],
            "mediaQueries": [{"query": "(max-width: 760px)", "matches": False}, {"query": "(max-width: 900px)", "matches": False}, {"query": "(max-width: 1024px)", "matches": False}, {"query": "(max-width: 1200px)", "matches": False}, {"query": "(max-width: 1440px)", "matches": False}, {"query": "(max-width: 1920px)", "matches": False}],
            "rootClasses": {"html": "theme-light", "body": "app-shell", "root": "wsm-desktop"},
            "fonts": [{"family": "Inter", "style": "normal", "weight": "400", "status": "loaded"}],
            "fontsStatus": "loaded",
            "htmlComputed": {"height": "100%", "line-height": "1.5"},
            "bodyComputed": {"height": "100vh", "line-height": "1.5"},
            "documentScrollHeight": inner_height,
            "documentClientHeight": inner_height,
            "htmlRectHeight": inner_height,
            "visualViewportOffset": {"top": 0, "left": 0},
        },
    }


def capture_diag(engine: str, key: str, *, hash_value="a", frame_body=(800, 600)) -> dict:
    return {
        "scenario": key,
        "engine": engine,
        "png_dimensions": {"width": 800, "height": 600},
        "capture_attempts": 2,
        "capture_hashes": [hash_value, hash_value],
        "visual_readiness": [
            {"url": "/", "ready": "complete", "skeletons": 0, "busy": 0, "rootChildren": 5, "textLength": 120, "pendingSheets": []}
        ],
        "frame_diagnostics": [
            {"index": 0, "url_path": "/", "inner_width": 800, "inner_height": 600, "device_pixel_ratio": 1, "scroll_x": 0, "scroll_y": 0, "document_scroll_width": 800, "document_scroll_height": 600, "body_width": frame_body[0], "body_height": frame_body[1], "active_tag": "BODY", "active_id": None}
        ],
        "cdp_layout_metrics": {"cssLayoutViewport": {"clientWidth": 800, "clientHeight": 600}, "contentSize": {"width": 800, "height": 600}},
    }


def comparator_pair(key: str, passed: bool, *, ssim=0.9991, diff=0.02, mae=0.31, bbox=None, shape=(600, 800, 3)) -> dict:
    row = {
        "pair": key,
        "chromium": f"gate-2-screenshots/chromium/{key}.png",
        "webview2": f"gate-2-screenshots/webview2/{key}.png",
        "passed": passed,
        "chromium_shape": list(shape),
        "webview2_shape": list(shape),
        "expected_shape": list(shape),
        "ssim": ssim,
        "diff_percent": diff,
        "mean_abs_channel_error": mae,
        "max_channel_delta": 255,
        "diff_percent_delta_gt_1": diff * 0.5,
        "diff_percent_delta_gt_2": diff * 0.2,
        "diff_percent_delta_gt_5": diff * 0.05,
        "diff_percent_delta_gt_10": diff * 0.01,
        "diff_bounding_box_xyxy": bbox,
        "passed": passed,
    }
    return row


def offset_pair(key: str, *, original=1.6, best=None, helps=False) -> dict:
    best = best or {"dy": 0, "dx": 0, "mean_abs_channel_error": original}
    return {
        "scenario": key,
        "chromium_shape": [600, 800, 3],
        "webview2_shape": [600, 800, 3],
        "size_match": True,
        "original": {"mean_abs_channel_error": original, "ssim": 0.97, "changed_percent": 1.2, "pct_delta_gt_10": 0.4},
        "best_offset": best,
        "improvement_ratio": best["mean_abs_channel_error"] / original if original else 1.0,
        "offset_helps": helps,
    }


def build_fixture(root: Path) -> dict:
    preflight = root / "parity-evidence" / "r23-preflight"
    keys = [
        "800x600/02-club-dashboard",
        "800x600/03-pos",
        "1024x768/02-club-dashboard",
        "1366x768/01-site-dashboard",
        "1920x1080/01-site-dashboard",
        "2560x1440/02-club-dashboard",
    ]
    for key in keys:
        rel = Path(key)
        write_png(preflight / "gate-2-screenshots" / "chromium" / rel.parent / (rel.name + ".png"))
        blank = key.startswith("2560x1440")
        write_png(preflight / "gate-2-screenshots" / "webview2" / rel.parent / (rel.name + ".png"), blank=blank)
        write_json(preflight / "gate2-runtime-diagnostics" / "chromium" / rel.parent / (rel.name + ".json"), runtime("chromium", key))
        write_json(preflight / "gate2-runtime-diagnostics" / "webview2" / rel.parent / (rel.name + ".json"), runtime("webview2", key))
        write_json(preflight / "gate23-diagnostics" / "chromium" / rel.parent / (rel.name + ".json"), capture_diag("chromium", key))
        write_json(preflight / "gate23-diagnostics" / "webview2" / rel.parent / (rel.name + ".json"), capture_diag("webview2", key))

    # B: WebView2 viewport and native window are narrower.
    write_json(
        preflight / "gate2-runtime-diagnostics" / "webview2" / "1024x768" / "02-club-dashboard.json",
        runtime("webview2", keys[2], inner_width=900, native_inner=(900, 600)),
    )
    # E: WebView2 renders one fewer app button.
    write_json(
        preflight / "gate2-runtime-diagnostics" / "webview2" / "1366x768" / "01-site-dashboard.json",
        runtime("webview2", keys[3], app_buttons=23),
    )

    comparator = {
        "gate": 2,
        "expected_pairs": len(keys),
        "actual_pair_names": len(keys),
        "scenario_manifest": "r23-preflight/gate23-scenarios.json",
        "scenario_manifest_sha256": "0" * 64,
        "scenario_keys_match": True,
        "thresholds": {"ssim_min": 0.995, "diff_percent_max": 0.1},
        "passed_pairs": 1,
        "failed_pairs": len(keys) - 1,
        "pairs": [
            comparator_pair(keys[0], True),
            comparator_pair(keys[1], False, ssim=0.9712, diff=1.24, mae=1.62),
            comparator_pair(keys[2], False, ssim=0.9810, diff=2.10, mae=2.35),
            comparator_pair(keys[3], False, ssim=0.9895, diff=0.42, mae=0.72),
            comparator_pair(keys[4], False, ssim=0.9945, diff=0.06, mae=0.44, bbox=[100, 100, 200, 200]),
            comparator_pair(keys[5], False, ssim=0.5100, diff=62.0, mae=41.0),
        ],
    }
    comparator["passed"] = False
    write_json(preflight / "gate-2-preflight.json", comparator)
    offset = {
        "summary": {"pairs": len(keys), "offset_helped_pairs": 1, "zero_offset_pairs": 4},
        "pairs": [
            offset_pair(keys[0], original=0.31, best={"dy": 0, "dx": 0, "mean_abs_channel_error": 0.31}, helps=False),
            offset_pair(keys[1], original=1.62, best={"dy": 1, "dx": 2, "mean_abs_channel_error": 0.41}, helps=True),
            offset_pair(keys[2], original=2.35, best={"dy": 0, "dx": 0, "mean_abs_channel_error": 2.35}, helps=False),
            offset_pair(keys[3], original=0.72, best={"dy": 0, "dx": 0, "mean_abs_channel_error": 0.72}, helps=False),
            offset_pair(keys[4], original=0.44, best={"dy": 0, "dx": 0, "mean_abs_channel_error": 0.44}, helps=False),
            offset_pair(keys[5], original=41.0, best={"dy": 0, "dx": 0, "mean_abs_channel_error": 41.0}, helps=False),
        ],
    }
    write_json(preflight / "r26-offset-analysis.json", offset)
    return {"root": root / "parity-evidence", "preflight": preflight, "keys": keys}


def run_generator(module, fixture):
    out = fixture["root"] / "R26-WINDOWS-DIAGNOSTIC-SUMMARY.md"
    result = subprocess.run(
        [sys.executable, str(SCRIPT), "--evidence", str(fixture["root"])],
        text=True,
        capture_output=True,
    )
    assert result.returncode == 0, result.stderr
    assert out.is_file(), out
    return out.read_text(encoding="utf-8")


def test_fixture_has_required_sections(fixture, report):
    for key in fixture["keys"]:
        assert f"`{key}`" in report, key
    for heading in (
        "## 1. Pair results",
        "## 2. Geometry comparison",
        "## 3. Per-pair detail",
        "## 4. Cross-pair observations",
        "## 5. Classification summary",
        "## 6. Evidence inventory and integrity",
    ):
        assert heading in report, heading
    assert "| PASS |" in report
    assert "| FAIL |" in report


def test_metrics_are_rendered(report):
    assert "0.9991" in report
    assert "1.24" in report
    assert "mean abs channel error" in report
    assert "dx=2" in report and "dy=1" in report
    assert "0.41" in report
    assert "0.25" in report


def test_geometry_values_are_rendered(report):
    assert "innerWidth" in report
    assert "1024" in report and "900" in report
    assert "Tauri innerSize" in report
    assert "frame-shell rect" in report
    assert "#app-frame rect" in report


def test_classifications(report):
    assert "A — global translation/offset" in report
    assert "B — shell/client geometry" in report
    assert "D — font/glyph rasterization" in report
    assert "E — dynamic content/state/time" in report
    assert "F — blank/near-blank WebView2 surface" in report


def test_missing_native_size_is_not_a_mismatch():
    module = load_generator()
    assert module.size_mismatch((None, 600), (800, 600)) is None
    assert module.size_mismatch((800, 600), (800, 600)) is False
    assert module.size_mismatch((800, 600), (900, 600)) is True


def test_missing_offset_row_keeps_pair():
    with tempfile.TemporaryDirectory() as tmp:
        fixture = build_fixture(Path(tmp))
        offset_path = fixture["preflight"] / "r26-offset-analysis.json"
        payload = json.loads(offset_path.read_text(encoding="utf-8"))
        payload["pairs"] = payload["pairs"][1:]
        write_json(offset_path, payload)
        out = fixture["root"] / "R26-WINDOWS-DIAGNOSTIC-SUMMARY.md"
        result = subprocess.run(
            [sys.executable, str(SCRIPT), "--evidence", str(fixture["root"])],
            text=True,
            capture_output=True,
        )
        assert result.returncode == 0, result.stderr
        report = out.read_text(encoding="utf-8")
        assert fixture["keys"][0] in report
        assert "comparator result" in report.lower()
        assert "generator encountered an unexpected error" not in report


def test_capture_log_tail_is_rendered_from_preflight_dir():
    with tempfile.TemporaryDirectory() as tmp:
        fixture = build_fixture(Path(tmp))
        log_path = fixture["preflight"] / "capture.log"
        log_path.write_text(
            "\n".join(
                [
                    "gate23 capture: chromium baseline 800x600/02-club-dashboard",
                    "webview2 launch failed: CDP endpoint did not become ready",
                    "Traceback (most recent call last):",
                    "RuntimeError: WebView2 CDP did not become ready",
                ]
            )
            + "\n",
            encoding="utf-8",
        )
        out = fixture["root"] / "R26-WINDOWS-DIAGNOSTIC-SUMMARY.md"
        result = subprocess.run(
            [sys.executable, str(SCRIPT), "--evidence", str(fixture["root"])],
            text=True,
            capture_output=True,
        )
        assert result.returncode == 0, result.stderr
        report = out.read_text(encoding="utf-8")
        assert "## 4b. Capture diagnostics log (tail)" in report
        assert "WebView2 CDP did not become ready" in report
        assert "chromium baseline 800x600/02-club-dashboard" in report


def test_readiness_probe_is_rendered_from_capture_log():
    with tempfile.TemporaryDirectory() as tmp:
        fixture = build_fixture(Path(tmp))
        probe_line = json.dumps(
            {
                "readiness_failure": "visual readiness timed out after 60s",
                "frame_probe": [
                    {
                        "url": "/index.html#/club?club=overview",
                        "skeletons": 2,
                        "local_db": True,
                        "local_db_ready": "pending-3s",
                        "unhandled_rejections": ["TypeError: cannot read properties of undefined"],
                        "window_errors": [],
                        "storage_keys": ["wsm_api", "wsm_token", "wsm_prefs"],
                        "skeleton_html": ["<div class=\"skeleton h-20 w-full\"></div>"],
                        "skeleton_context": [
                            [
                                {"tag": "div", "cls": "club-panel"},
                                {"tag": "main", "cls": "mx-auto"},
                            ]
                        ],
                    }
                ],
                "recent_api_requests": [],
            },
            ensure_ascii=False,
        )
        log_path = fixture["preflight"] / "capture.log"
        log_path.write_text(
            "preflight capture started\n" + probe_line + "\nTraceback (most recent call last):\n",
            encoding="utf-8",
        )
        out = fixture["root"] / "R26-WINDOWS-DIAGNOSTIC-SUMMARY.md"
        result = subprocess.run(
            [sys.executable, str(SCRIPT), "--evidence", str(fixture["root"])],
            text=True,
            capture_output=True,
        )
        assert result.returncode == 0, result.stderr
        report = out.read_text(encoding="utf-8")
        assert "## 4c. Readiness failure frame probe" in report
        assert "pending-3s" in report
        assert "TypeError: cannot read properties of undefined" in report
        assert "wsm_api" in report
        assert "Skeleton 1 ancestry" in report
        assert "club-panel" in report
        assert "skeleton h-20 w-full" in report


def test_capture_log_in_evidence_root_is_not_mistaken_for_preflight_log():
    with tempfile.TemporaryDirectory() as tmp:
        fixture = build_fixture(Path(tmp))
        (fixture["root"] / "capture.log").write_text(
            "root-level log that must not render as a preflight capture log\n",
            encoding="utf-8",
        )
        out = fixture["root"] / "R26-WINDOWS-DIAGNOSTIC-SUMMARY.md"
        result = subprocess.run(
            [sys.executable, str(SCRIPT), "--evidence", str(fixture["root"])],
            text=True,
            capture_output=True,
        )
        assert result.returncode == 0, result.stderr
        report = out.read_text(encoding="utf-8")
        assert "## 4b. Capture diagnostics log (tail)" not in report
        assert "root-level log that must not render" not in report


def _rect(x, y, width, height):
    return {"x": x, "y": y, "width": width, "height": height, "top": y, "right": x + width, "bottom": y + height, "left": x}


def _runtime(body_height=768, topbar_height=58, sources=None):
    return {
        "innerWidth": 1024,
        "innerHeight": 768,
        "outerWidth": 1024,
        "outerHeight": 768,
        "devicePixelRatio": 1,
        "visualViewport": {"w": 1024, "h": 768, "scale": 1},
        "nativeLabel": None,
        "nativeInner": (None, None),
        "nativeOuter": (None, None),
        "scaleFactor": None,
        "client": (1024, 768),
        "bodyRect": _rect(0, 0, 1024, body_height),
        "rects": {
            "topbar": _rect(0, 0, 1024, topbar_height),
            "sidebar": _rect(808, 46, 216, 554),
            "frameShell": _rect(0, 46, 808, 554),
            "appFrame": _rect(0, 46, 808, 554),
        },
        "frameCount": 1,
        "frameSources": sources or ["http://127.0.0.1:60837/index.html?desktop=1#/"],
        "pathname": "/desktop.html",
        "hash": "",
    }


def _capture():
    return {"capture_attempts": 2, "capture_hashes": ["h1", "h1"], "png_dimensions": {"width": 1024, "height": 768}}


def test_strong_offset_beats_a_body_rect_measurement_artifact():
    module = load_generator()
    pv = module.PairView("1024x768/02-club-dashboard")
    pv.comparator = {"passed": False, "diff_percent": 17.3256, "mean_abs_channel_error": 3.2863}
    pv.offset = {
        "offset_helps": True,
        "improvement_ratio": 0.0728,
        "best_offset": {"dx": 0, "dy": 2, "mean_abs_channel_error": 0.2391},
        "original": {"mean_abs_channel_error": 3.2863},
    }
    pv.chrom_runtime = _runtime(body_height=768)
    pv.wv_runtime = _runtime(body_height=600)
    pv.chrom_capture = _capture()
    pv.wv_capture = _capture()
    result = module.classify_pair(pv)
    assert result["label"].startswith("A —"), result
    assert "body layout rect" not in " ".join(result["evidence"])


def test_origin_only_frame_source_is_not_iframe_geometry():
    module = load_generator()
    pv = module.PairView("1366x768/01-site-dashboard")
    pv.comparator = {"passed": False, "diff_percent": 6.7158, "mean_abs_channel_error": 0.7884}
    pv.offset = {"offset_helps": False, "improvement_ratio": 1.0, "best_offset": {"dx": 0, "dy": 0, "mean_abs_channel_error": 0.7884}}
    pv.chrom_runtime = _runtime(body_height=768, topbar_height=70, sources=["http://127.0.0.1:60837/index.html?desktop=1#/"])
    pv.wv_runtime = _runtime(body_height=768, topbar_height=48, sources=["http://tauri.localhost/index.html?desktop=1#/"])
    pv.chrom_capture = _capture()
    pv.wv_capture = _capture()
    result = module.classify_pair(pv)
    assert result["label"].startswith("B —"), result
    assert "topbar rect differs" in " ".join(result["evidence"])


def test_shell_evidence_is_rendered(report):
    assert "## 4a. Shell geometry and CSS evidence" in report
    assert "First differing ancestor" in report
    assert "topbar computed line-height" in report
    assert "Effective topbar rules" in report
    assert "topbar" in report


def test_shell_section_renders_chain_when_metrics_match():
    module = load_generator()
    rect = lambda y: {"x": 0, "y": y, "width": 808, "height": 554, "top": y, "right": 808, "bottom": y + 554, "left": 0}
    step = lambda y, path: {
        "depth": 0,
        "path": path,
        "rect": rect(y),
        "computed": {"position": "relative", "top": "auto", "margin-top": "0px"},
    }
    same_shell = {
        "topbarExists": True,
        "topbarRect": rect(0),
        "ancestors": [{"depth": 0, "path": "header.topbar", "rect": rect(0), "computed": {"height": "58px"}}],
    }
    pv = module.PairView("1024x768/02-club-dashboard")
    pv.chrom_runtime = {"shell": dict(same_shell, positionChains={".frame-shell": [step(46, "div.frame-shell")]})}
    pv.wv_runtime = {"shell": dict(same_shell, positionChains={".frame-shell": [step(48, "div.frame-shell")]})}
    lines = module.shell_pair_section(pv)
    assert any("div.frame-shell" in line for line in lines)
    assert any("y -2.0" in line for line in lines)


def test_shell_insets_table_reveals_the_content_offset():
    module = load_generator()
    child = lambda y: {"path": "div#workspace", "display": "block", "marginTop": "0px",
                       "rect": {"x": 0, "y": y, "width": 1024, "height": 554}}
    pv = module.PairView("1024x768/02-club-dashboard")
    pv.chrom_runtime = {"shell": {"shellInsets": {"paddingTop": "0px", "borderTopWidth": "0px",
                                                   "height": "600px", "minHeight": "0px",
                                                   "children": [child(46)]}}}
    pv.wv_runtime = {"shell": {"shellInsets": {"paddingTop": "0px", "borderTopWidth": "0px",
                                               "height": "600px", "minHeight": "0px",
                                               "children": [child(48)]}}}
    lines = module.shell_insets_table(pv)
    assert any("desktop padding-top" in line for line in lines)
    assert any("div#workspace" in line for line in lines)


def test_first_differing_ancestor_detects_offset_shift():
    module = load_generator()
    rect = lambda y: {"x": 0, "y": y, "width": 800, "height": 52, "top": y, "right": 800, "bottom": y + 52, "left": 0}
    chrom_shell = {
        "topbarRect": rect(0),
        "ancestors": [
            {"depth": 0, "path": "header.topbar", "rect": rect(0), "computed": {"height": "52px"}},
            {"depth": 1, "path": "div.app-shell", "rect": rect(0), "computed": {"height": "100vh"}},
            {"depth": 2, "path": "div.workspace", "rect": rect(52), "computed": {"height": "calc(100vh - 52px)"}},
        ],
    }
    wv_shell = {
        "topbarRect": rect(0),
        "ancestors": [
            {"depth": 0, "path": "header.topbar", "rect": rect(0), "computed": {"height": "52px"}},
            {"depth": 1, "path": "div.app-shell", "rect": rect(0), "computed": {"height": "100vh"}},
            {"depth": 2, "path": "div.workspace", "rect": rect(54), "computed": {"height": "calc(100vh - 54px)"}},
        ],
    }
    first = module.first_differing_ancestor(chrom_shell, wv_shell)
    assert first is not None
    assert first["path"] == "div.workspace"
    assert first["depth"] == 2


def test_shell_section_tolerates_missing_evidence():
    module = load_generator()
    pv = module.PairView("800x600/02-club-dashboard")
    pv.chrom_runtime = {"innerWidth": 800, "innerHeight": 600}
    pv.wv_runtime = {"innerWidth": 800, "innerHeight": 600}
    lines = module.shell_pair_section(pv)
    assert any("not recorded" in line for line in lines)


def test_frame_probe_javascript_is_syntactically_valid():
    import shutil
    import re as regex
    module = load_generator()
    source = (ROOT / "qa-system" / "gate23_capture_windows.py").read_text(encoding="utf-8")
    match = regex.search(r'probe\.append\(frame\.evaluate\("""(.*?)"""\)\)', source, regex.S)
    assert match, "frame probe JavaScript not found"
    node = shutil.which("node")
    if not node:
        return
    script = Path(tempfile.mkdtemp()) / "probe.js"
    script.write_text("(" + match.group(1) + ")\n", encoding="utf-8")
    result = subprocess.run([node, "--check", str(script)], text=True, capture_output=True)
    assert result.returncode == 0, result.stderr


def test_position_chain_reveals_the_first_shifted_container():
    module = load_generator()
    rect = lambda y: {"x": 0, "y": y, "width": 808, "height": 554, "top": y, "right": 808, "bottom": y + 554, "left": 0}
    step = lambda y, path: {
        "depth": 0,
        "path": path,
        "rect": rect(y),
        "computed": {"position": "relative", "top": "auto", "margin-top": "0px"},
    }
    pv = module.PairView("1024x768/02-club-dashboard")
    pv.chrom_runtime = {"shell": {"topbarExists": True, "positionChains": {".frame-shell": [step(46, "div.frame-shell")], "#app-frame": [step(46, "iframe#app-frame")]}}}
    pv.wv_runtime = {"shell": {"topbarExists": True, "positionChains": {".frame-shell": [step(48, "div.frame-shell")], "#app-frame": [step(48, "iframe#app-frame")]}}}
    lines = module.position_chain_table(pv)
    assert any("div.frame-shell" in line for line in lines)
    assert any("y -2.0" in line for line in lines)


def test_strict_empty_evidence():
    module = load_generator()
    with tempfile.TemporaryDirectory() as tmp:
        result = subprocess.run(
            [sys.executable, str(SCRIPT), "--evidence", tmp, "--strict"],
            text=True,
            capture_output=True,
        )
        assert result.returncode == 1
        assert (Path(tmp) / "R26-WINDOWS-DIAGNOSTIC-SUMMARY.md").is_file()


def main() -> int:
    module = load_generator()
    with tempfile.TemporaryDirectory() as tmp:
        fixture = build_fixture(Path(tmp))
        report = run_generator(module, fixture)
        test_fixture_has_required_sections(fixture, report)
        test_metrics_are_rendered(report)
        test_geometry_values_are_rendered(report)
        test_classifications(report)
    test_missing_native_size_is_not_a_mismatch()
    test_missing_offset_row_keeps_pair()
    test_strong_offset_beats_a_body_rect_measurement_artifact()
    test_origin_only_frame_source_is_not_iframe_geometry()
    test_shell_evidence_is_rendered(report)
    test_first_differing_ancestor_detects_offset_shift()
    test_shell_section_tolerates_missing_evidence()
    test_capture_log_tail_is_rendered_from_preflight_dir()
    test_readiness_probe_is_rendered_from_capture_log()
    test_capture_log_in_evidence_root_is_not_mistaken_for_preflight_log()
    test_frame_probe_javascript_is_syntactically_valid()
    test_position_chain_reveals_the_first_shifted_container()
    test_strict_empty_evidence()
    print("R26 diagnostic summary synthetic tests: all passed")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
