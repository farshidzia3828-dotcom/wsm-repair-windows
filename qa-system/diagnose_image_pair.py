#!/usr/bin/env python3
"""Produce detailed visual-difference diagnostics without changing Gate 2 thresholds."""
import argparse,json
from pathlib import Path
import numpy as np
from PIL import Image
from skimage.metrics import structural_similarity
def main():
 ap=argparse.ArgumentParser();ap.add_argument('a',type=Path);ap.add_argument('b',type=Path);ap.add_argument('--output',type=Path,required=True);ap.add_argument('--diff-image',type=Path);x=ap.parse_args();a=np.asarray(Image.open(x.a).convert('RGB'),dtype=np.uint8);b=np.asarray(Image.open(x.b).convert('RGB'),dtype=np.uint8)
 if a.shape!=b.shape:report={'passed':False,'error':'shape mismatch','a_shape':list(a.shape),'b_shape':list(b.shape)}
 else:
  d=np.abs(a.astype(np.int16)-b.astype(np.int16));p=d.max(2);mask=p>0;ys,xs=np.where(mask);report={'shape':list(a.shape),'ssim':float(structural_similarity(a,b,channel_axis=2,data_range=255)),'mean_abs_channel_error':float(d.mean()),'max_channel_delta':int(d.max()),'diff_percent':float(mask.mean()*100),'diff_percent_delta_gt_1':float((p>1).mean()*100),'diff_percent_delta_gt_2':float((p>2).mean()*100),'diff_percent_delta_gt_5':float((p>5).mean()*100),'diff_percent_delta_gt_10':float((p>10).mean()*100),'bounding_box_xyxy':[int(xs.min()),int(ys.min()),int(xs.max()),int(ys.max())] if len(xs) else None}
  if x.diff_image:
   heat=np.zeros_like(a);heat[:,:,0]=np.clip(p*8,0,255).astype(np.uint8);heat[:,:,1]=np.where(mask,32,0).astype(np.uint8);x.diff_image.parent.mkdir(parents=True,exist_ok=True);Image.fromarray(heat).save(x.diff_image);report['diff_image']=str(x.diff_image)
 x.output.parent.mkdir(parents=True,exist_ok=True);x.output.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report));return 0
if __name__=='__main__':raise SystemExit(main())
