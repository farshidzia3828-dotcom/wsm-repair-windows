#!/usr/bin/env python3
"""Fail if evidence files do not exactly match EVIDENCE-MANIFEST.json."""
import argparse,hashlib,json
from pathlib import Path
def sha(p):
 h=hashlib.sha256()
 with p.open('rb') as f:
  for b in iter(lambda:f.read(1024*1024),b''):h.update(b)
 return h.hexdigest()
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--evidence',type=Path,required=True);a=ap.parse_args();m=a.evidence/'EVIDENCE-MANIFEST.json';d=json.loads(m.read_text(encoding='utf-8-sig'));expected={x['path']:x for x in d['files']};actual={p.relative_to(a.evidence).as_posix():p for p in a.evidence.rglob('*') if p.is_file() and p!=m};errors=[]
 for name in sorted(set(expected)|set(actual)):
  if name not in expected:errors.append({'path':name,'error':'unexpected file'});continue
  if name not in actual:errors.append({'path':name,'error':'missing file'});continue
  p=actual[name];e=expected[name];size=p.stat().st_size;digest=sha(p)
  if size!=e['bytes'] or digest!=e['sha256']:errors.append({'path':name,'error':'content mismatch','expected_bytes':e['bytes'],'actual_bytes':size,'expected_sha256':e['sha256'],'actual_sha256':digest})
 print(json.dumps({'passed':not errors,'expected_files':len(expected),'actual_files':len(actual),'errors':errors},indent=2));return 0 if not errors else 1
if __name__=='__main__':raise SystemExit(main())
