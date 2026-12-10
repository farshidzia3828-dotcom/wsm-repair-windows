#!/usr/bin/env python3
"""Validate the canonical 5x25 Gate 2/3 scenario matrix."""
import argparse,hashlib,json
from collections import defaultdict
from pathlib import Path
VIEWPORTS=[('800x600',800,600),('1024x768',1024,768),('1366x768',1366,768),('1920x1080',1920,1080),('2560x1440',2560,1440)]
def strict(text):
 def pairs(items):
  d={}
  for k,v in items:
   if k in d:raise ValueError(f'duplicate key: {k}')
   d[k]=v
  return d
 def constant(v):raise ValueError(f'non-finite value: {v}')
 return json.loads(text,object_pairs_hook=pairs,parse_constant=constant)
def main():
 ap=argparse.ArgumentParser();ap.add_argument('manifest',type=Path);ap.add_argument('--output',type=Path,required=True);a=ap.parse_args();d=strict(a.manifest.read_text(encoding='utf-8-sig'));rows=d.get('scenarios',[]);groups=defaultdict(list);errors=[]
 for r in rows:groups[r.get('viewport')].append(r)
 expected_names=[x[0] for x in VIEWPORTS]
 if d.get('expected_scenarios')!=125:errors.append('expected_scenarios must be 125')
 if d.get('apps_per_viewport')!=25:errors.append('apps_per_viewport must be 25')
 if d.get('viewports')!=expected_names:errors.append('viewport order/set mismatch')
 baseline=None;baseline_labels=None
 for name,w,h in VIEWPORTS:
  items=groups.get(name,[])
  if len(items)!=25:errors.append(f'{name}: expected 25 rows');continue
  ids=[];labels=[]
  for i,r in enumerate(items,1):
   expected=f"{name}/{i:02d}-{r.get('app_id')}";ids.append(r.get('app_id'));labels.append(r.get('label'))
   if r.get('number')!=i:errors.append(f'{name}: number mismatch at {i}')
   if r.get('width')!=w or r.get('height')!=h:errors.append(f'{name}: dimensions mismatch at {i}')
   if r.get('key')!=expected:errors.append(f'{name}: key mismatch at {i}')
   if not r.get('app_id') or not r.get('label'):errors.append(f'{name}: missing app_id/label at {i}')
   if r.get('interaction')!='open_app' or r.get('target_selector')!=f"[data-app-id=\"{r.get('app_id')}\"]":errors.append(f'{name}: interaction contract mismatch at {i}')
  if len(set(ids))!=25:errors.append(f'{name}: duplicate app IDs')
  if baseline is None:baseline=ids;baseline_labels=labels
  elif ids!=baseline:errors.append(f'{name}: app order differs from baseline')
  elif labels!=baseline_labels:errors.append(f'{name}: app labels differ from baseline')
 keys=[r.get('key') for r in rows]
 if len(rows)!=125 or len(set(keys))!=125:errors.append('scenario keys must be exactly 125 unique values')
 report={'passed':not errors,'sha256':hashlib.sha256(a.manifest.read_bytes()).hexdigest(),'rows':len(rows),'viewports':len(groups),'errors':errors};a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps(report));return 0 if not errors else 1
if __name__=='__main__':raise SystemExit(main())
