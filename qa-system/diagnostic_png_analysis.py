#!/usr/bin/env python3
"""R22: classify blank, dimension, and global-difference patterns in Gate 2 PNGs."""
from __future__ import annotations
import argparse, hashlib, json
from pathlib import Path
import numpy as np
from PIL import Image

def analyze(path: Path) -> dict:
    if not path.exists(): return {"exists": False}
    with Image.open(path) as image:
        rgb = np.asarray(image.convert("RGB"), dtype=np.uint8)
        mode, size = image.mode, list(image.size)
    return {"exists": True, "size": size, "mode": mode,
            "mean_rgb": rgb.mean(axis=(0,1)).tolist(), "std": float(rgb.std()),
            "is_blank": bool(rgb.std() < 5),
            "sha256": hashlib.sha256(path.read_bytes()).hexdigest()}

def main() -> int:
    ap=argparse.ArgumentParser();ap.add_argument('--evidence',type=Path,required=True);a=ap.parse_args()
    croot=a.evidence/'gate-2-screenshots/chromium';wroot=a.evidence/'gate-2-screenshots/webview2'
    cfiles={p.relative_to(croot).as_posix():p for p in croot.rglob('*.png')};wfiles={p.relative_to(wroot).as_posix():p for p in wroot.rglob('*.png')}
    rows=[]
    for name in sorted(set(cfiles)|set(wfiles)):
        ci=analyze(cfiles.get(name,Path('__missing__')));wi=analyze(wfiles.get(name,Path('__missing__')))
        row={"scenario":name,"chromium":ci,"webview2":wi,"size_match":ci.get('size')==wi.get('size'),"webview2_blank":wi.get('is_blank',False)}
        if ci.get('exists') and wi.get('exists') and row['size_match']:
            ca=np.asarray(Image.open(cfiles[name]).convert('RGB'),dtype=np.int16);wa=np.asarray(Image.open(wfiles[name]).convert('RGB'),dtype=np.int16)
            delta=np.abs(ca-wa);diff=delta.mean(axis=2);mask=diff>10
            row.update({"mean_abs_channel_error":float(delta.mean()),"mean_diff":float(diff.mean()),"pct_gt10":float(mask.mean()*100),"pct_gt30":float((diff>30).mean()*100)})
            if mask.any():
                ys,xs=np.where(mask);area=(int(xs.max())-int(xs.min())+1)*(int(ys.max())-int(ys.min())+1)
                row['diff_bbox']={"x":[int(xs.min()),int(xs.max())],"y":[int(ys.min()),int(ys.max())],"pct_area":float(area/(ca.shape[0]*ca.shape[1])*100)}
        rows.append(row)
    comparable=[r for r in rows if 'mean_diff' in r]
    summary={"chromium_png_count":len(cfiles),"webview2_png_count":len(wfiles),"total_pair_names":len(rows),"webview2_blank_count":sum(r['webview2_blank'] for r in rows),"size_mismatch_count":sum(not r['size_match'] for r in rows),"comparable_count":len(comparable),"mean_of_pair_mean_diff":float(np.mean([r['mean_diff'] for r in comparable])) if comparable else None,"pairs_pct_gt10_over_90":sum(r.get('pct_gt10',0)>90 for r in rows)}
    output=a.evidence/'diagnostic-png-analysis.json';output.write_text(json.dumps({"summary":summary,"pairs":rows},indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
    print(json.dumps(summary));return 0
if __name__=='__main__':raise SystemExit(main())
