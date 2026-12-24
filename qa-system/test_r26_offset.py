#!/usr/bin/env python3
"""Offline synthetic regression test for the R26 read-only offset diagnostic."""
from __future__ import annotations
import argparse, hashlib, json, tempfile
from pathlib import Path
import numpy as np
from PIL import Image
from diagnostic_offset_r26 import analyze

def write_png(path: Path, array: np.ndarray) -> None:
    Image.fromarray(array).save(path)

def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--output", type=Path)
    args = ap.parse_args()
    rng = np.random.default_rng(20261214)
    base = (rng.random((240, 320, 3)) * 255).astype(np.uint8)
    results = {}
    with tempfile.TemporaryDirectory(prefix="r26-offset-selftest-") as td:
        root = Path(td)
        identical = root / "identical"
        identical.mkdir()
        write_png(identical / "chromium.png", base)
        write_png(identical / "webview2.png", base.copy())
        before = {p: hashlib.sha256(p.read_bytes()).hexdigest() for p in identical.glob("*.png")}
        same = analyze(identical / "chromium.png", identical / "webview2.png")
        after = {p: hashlib.sha256(p.read_bytes()).hexdigest() for p in identical.glob("*.png")}
        results["identical_pair_zero_offset"] = same["best_offset"] == {"dy": 0, "dx": 0, "mean_abs_channel_error": same["original"]["mean_abs_channel_error"]} and same["original"]["changed_percent"] == 0.0
        results["diagnostic_does_not_mutate_inputs"] = before == after

        shifted = root / "shifted"
        shifted.mkdir()
        write_png(shifted / "chromium.png", base)
        moved = np.zeros_like(base)
        moved[3:, 3:] = base[:-3, :-3]
        write_png(shifted / "webview2.png", moved)
        result = analyze(shifted / "chromium.png", shifted / "webview2.png")
        results["shifted_pair_detects_dy_dx"] = (result["best_offset"]["dy"], result["best_offset"]["dx"]) == (3, 3)
        results["shifted_pair_aligned_error_zero"] = result["best_offset"]["mean_abs_channel_error"] == 0.0

        mismatch = root / "mismatch"
        mismatch.mkdir()
        write_png(mismatch / "chromium.png", base)
        write_png(mismatch / "webview2.png", base[:100])
        result = analyze(mismatch / "chromium.png", mismatch / "webview2.png")
        results["dimension_mismatch_is_explicit"] = result.get("verdict") == "DIMENSION_MISMATCH"

    passed = all(results.values())
    report = {"passed": passed, "synthetic_only": True, "tests": results}
    if args.output:
        args.output.parent.mkdir(parents=True, exist_ok=True)
        args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(report))
    return 0 if passed else 1

if __name__ == "__main__":
    raise SystemExit(main())
