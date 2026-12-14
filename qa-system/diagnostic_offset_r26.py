#!/usr/bin/env python3
"""R26 read-only alignment diagnostic; never modifies acceptance screenshots."""
from __future__ import annotations
import argparse,json
from pathlib import Path
import numpy as np
from PIL import Image
from skimage.metrics import structural_similarity

def overlap(a,b,dy,dx):
    h,w=a.shape[:2]
    ay0=max(0,-dy);ay1=min(h,h-dy);by0=max(0,dy);by1=min(h,h+dy)
    ax0=max(0,-dx);ax1=min(w,w-dx);bx0=max(0,dx);bx1=min(w,w+dx)
    return a[ay0:ay1,ax0:ax1],b[by0:by1,bx0:bx1]

def analyze(cp,wp):
    c=np.asarray(Image.open(cp).convert('RGB'),dtype=np.int16);w=np.asarray(Image.open(wp).convert('RGB'),dtype=np.int16)
    row={'chromium_shape':list(c.shape),'webview2_shape':list(w.shape),'size_match':c.shape==w.shape}
    if c.shape!=w.shape:return {**row,'verdict':'DIMENSION_MISMATCH'}
    delta=np.abs(c-w);pixel=delta.max(2);original=float(delta.mean());best={'dy':0,'dx':0,'mean_abs_channel_error':original}
    for dy in range(-5,6):
      for dx in range(-5,6):
       ca,wa=overlap(c,w,dy,dx)
       if ca.shape[:2][0]<100 or ca.shape!=wa.shape:continue
       score=float(np.abs(ca-wa).mean())
       if score<best['mean_abs_channel_error']:best={'dy':dy,'dx':dx,'mean_abs_channel_error':score}
    row.update({'original':{'mean_abs_channel_error':original,'ssim':float(structural_similarity(c.astype(np.uint8),w.astype(np.uint8),channel_axis=2,data_range=255)),'changed_percent':float((pixel>0).mean()*100),'pct_delta_gt_10':float((pixel>10).mean()*100)},'best_offset':best,'improvement_ratio':float(best['mean_abs_channel_error']/original) if original else 1.0,'offset_helps':bool(original and best['mean_abs_channel_error']<original*.5)})
    return row

def main():
    ap=argparse.ArgumentParser();ap.add_argument('--evidence',type=Path,required=True);a=ap.parse_args();croot=a.evidence/'gate-2-screenshots/chromium';wroot=a.evidence/'gate-2-screenshots/webview2';rows=[]
    for cp in sorted(croot.rglob('*.png')):
      rel=cp.relative_to(croot);wp=wroot/rel
      if wp.exists():rows.append({'scenario':rel.with_suffix('').as_posix(),**analyze(cp,wp)})
    summary={'pairs':len(rows),'offset_helped_pairs':sum(r.get('offset_helps',False) for r in rows),'zero_offset_pairs':sum(r.get('best_offset',{}).get('dx')==0 and r.get('best_offset',{}).get('dy')==0 for r in rows)}
    out=a.evidence/'r26-offset-analysis.json';out.write_text(json.dumps({'summary':summary,'pairs':rows},ensure_ascii=False,indent=2)+'\n',encoding='utf-8');print(json.dumps(summary));return 0
if __name__=='__main__':raise SystemExit(main())
