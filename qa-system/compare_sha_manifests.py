#!/usr/bin/env python3
"""Compare sha256sum manifests by relative path and emit machine-readable drift evidence."""
import argparse,json,re
from pathlib import Path
LINE=re.compile(r'^([0-9a-fA-F]{64})\s+[* ]?(.+)$')
def load(path):
 out={}
 for n,line in enumerate(path.read_text(encoding='utf-8-sig').splitlines(),1):
  if not line.strip():continue
  m=LINE.match(line)
  if not m:raise ValueError(f'{path}:{n}: invalid sha256 manifest line')
  name=m.group(2).replace('\\','/')
  if name in out:raise ValueError(f'{path}:{n}: duplicate path {name}')
  out[name]=m.group(1).lower()
 return out
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--before',type=Path,required=True);ap.add_argument('--after',type=Path,required=True);ap.add_argument('--output',type=Path,required=True);ap.add_argument('--require-identical',action='store_true');a=ap.parse_args();before,after=load(a.before),load(a.after)
 added=sorted(set(after)-set(before));removed=sorted(set(before)-set(after));changed=sorted(k for k in set(before)&set(after) if before[k]!=after[k]);same=len(set(before)&set(after))-len(changed)
 report={'before_files':len(before),'after_files':len(after),'identical':not (added or removed or changed),'unchanged_files':same,'added':[{'path':k,'sha256':after[k]} for k in added],'removed':[{'path':k,'sha256':before[k]} for k in removed],'changed':[{'path':k,'before_sha256':before[k],'after_sha256':after[k]} for k in changed]}
 a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps({k:report[k] if k not in ('added','removed','changed') else len(report[k]) for k in report}));return 1 if a.require_identical and not report['identical'] else 0
if __name__=='__main__':raise SystemExit(main())
