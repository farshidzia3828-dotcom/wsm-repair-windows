#!/usr/bin/env python3
"""Fail-closed Gate 2 comparator for 125 Chromium/WebView2 screenshot pairs."""
from __future__ import annotations
import argparse, hashlib, json, math, sys
from pathlib import Path
import numpy as np
from PIL import Image
from skimage.metrics import structural_similarity

EXPECTED_PAIRS = 125
MIN_SSIM = 0.995
MAX_DIFF_PERCENT = 0.1
EXTENSIONS = {".png"}

def digest(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as f:
        for block in iter(lambda: f.read(1024 * 1024), b""):
            h.update(block)
    return h.hexdigest()

def files(root: Path) -> dict[str, Path]:
    return {p.relative_to(root).with_suffix("").as_posix(): p for p in root.rglob("*") if p.is_file() and p.suffix.lower() in EXTENSIONS}

def rgb(path: Path) -> np.ndarray:
    with Image.open(path) as im:
        return np.asarray(im.convert("RGB"), dtype=np.uint8)

def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--chromium", type=Path, required=True)
    ap.add_argument("--webview2", type=Path, required=True)
    ap.add_argument("--output", type=Path, required=True)
    ap.add_argument("--scenario-manifest", type=Path, required=True)
    ap.add_argument("--expected-pairs", type=int, default=EXPECTED_PAIRS, help="targeted preflight may require 2 or 4; canonical Gate 2 remains 125")
    args = ap.parse_args()
    if args.expected_pairs not in (2, 4, EXPECTED_PAIRS): raise SystemExit('expected-pairs must be 2/4 (targeted preflight) or 125 (canonical Gate 2)')
    left, right = files(args.chromium), files(args.webview2)
    manifest=json.loads(args.scenario_manifest.read_text(encoding='utf-8-sig'));expected_names=[x['key'] for x in manifest.get('scenarios',[])];expected_shapes={x['key']:[x['height'],x['width'],3] for x in manifest.get('scenarios',[])}
    if len(expected_names)!=args.expected_pairs or len(set(expected_names))!=args.expected_pairs: raise SystemExit(f'scenario manifest must contain exactly {args.expected_pairs} unique keys')
    names = sorted(set(left) | set(right))
    rows = []
    for name in names:
        row = {"pair": name, "chromium": str(left.get(name, "")), "webview2": str(right.get(name, "")), "passed": False}
        if name not in left or name not in right:
            row["error"] = "missing counterpart"
            rows.append(row); continue
        a, b = rgb(left[name]), rgb(right[name])
        expected_shape=expected_shapes.get(name)
        row.update({"chromium_sha256": digest(left[name]), "webview2_sha256": digest(right[name]), "chromium_shape": list(a.shape), "webview2_shape": list(b.shape), "expected_shape": expected_shape})
        if a.shape != b.shape or list(a.shape) != expected_shape:
            row["error"] = "dimension mismatch or viewport contract mismatch"
            rows.append(row); continue
        delta=np.abs(a.astype(np.int16)-b.astype(np.int16));pixel_delta=np.max(delta,axis=2);changed=pixel_delta>0
        diff_percent = float(changed.mean() * 100.0)
        score = float(structural_similarity(a, b, channel_axis=2, data_range=255))
        ys,xs=np.where(changed);bbox=[int(xs.min()),int(ys.min()),int(xs.max()),int(ys.max())] if len(xs) else None
        row.update({"ssim": score,"diff_percent":diff_percent,"mean_abs_channel_error":float(delta.mean()),"max_channel_delta":int(delta.max()),"diff_percent_delta_gt_1":float((pixel_delta>1).mean()*100.0),"diff_percent_delta_gt_2":float((pixel_delta>2).mean()*100.0),"diff_percent_delta_gt_5":float((pixel_delta>5).mean()*100.0),"diff_percent_delta_gt_10":float((pixel_delta>10).mean()*100.0),"diff_bounding_box_xyxy":bbox,"passed": math.isfinite(score) and math.isfinite(diff_percent) and score >= MIN_SSIM and diff_percent <= MAX_DIFF_PERCENT})
        rows.append(row)
    report = {
        "gate": 2, "expected_pairs": args.expected_pairs, "actual_pair_names": len(names), "scenario_manifest": str(args.scenario_manifest), "scenario_manifest_sha256": digest(args.scenario_manifest), "scenario_keys_match": set(names)==set(expected_names),
        "thresholds": {"ssim_min": MIN_SSIM, "diff_percent_max": MAX_DIFF_PERCENT},
        "passed_pairs": sum(bool(x["passed"]) for x in rows),
        "failed_pairs": sum(not bool(x["passed"]) for x in rows), "pairs": rows,
    }
    report["passed"] = len(names) == args.expected_pairs and report["scenario_keys_match"] and report["passed_pairs"] == args.expected_pairs
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    print(json.dumps({k: report[k] for k in ("passed", "expected_pairs", "actual_pair_names", "passed_pairs", "failed_pairs")}))
    return 0 if report["passed"] else 1

if __name__ == "__main__":
    raise SystemExit(main())
