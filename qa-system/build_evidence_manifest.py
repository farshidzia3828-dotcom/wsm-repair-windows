#!/usr/bin/env python3
"""Create deterministic SHA-256 inventory for all release-gate evidence files."""
import argparse,hashlib,json,os,tempfile
from pathlib import Path
def sha(p):
 h=hashlib.sha256()
 with p.open('rb') as f:
  for b in iter(lambda:f.read(1024*1024),b''):h.update(b)
 return h.hexdigest()
def fingerprint(p):
 before=p.stat();digest=sha(p);after=p.stat()
 if (before.st_size,before.st_mtime_ns)!=(after.st_size,after.st_mtime_ns):raise SystemExit(f'evidence changed while hashing: {p}')
 return after.st_size,digest
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--evidence',type=Path,required=True);a=ap.parse_args()
 if not a.evidence.is_dir() or a.evidence.is_symlink():raise SystemExit('evidence root must be a real directory')
 out=a.evidence/'EVIDENCE-MANIFEST.json'
 if out.is_symlink():raise SystemExit('evidence manifest output must not be a symlink')
 rows=[]
 for p in sorted(a.evidence.rglob('*')):
  if p.is_symlink():raise SystemExit(f'symlink is forbidden in evidence: {p}')
  if p.is_file() and p!=out:
   size,digest=fingerprint(p);rows.append({'path':p.relative_to(a.evidence).as_posix(),'bytes':size,'sha256':digest})
 payload={'algorithm':'SHA-256','file_count':len(rows),'total_bytes':sum(x['bytes'] for x in rows),'files':rows}
 text=json.dumps(payload,indent=2)+'\n';fd,tmp=tempfile.mkstemp(prefix='.'+out.name+'.',suffix='.tmp',dir=out.parent)
 try:
  with os.fdopen(fd,'w',encoding='utf-8',newline='\n') as f:f.write(text);f.flush();os.fsync(f.fileno())
  os.replace(tmp,out)
 finally:
  try:os.unlink(tmp)
  except FileNotFoundError:pass
 print(json.dumps({'file_count':payload['file_count'],'total_bytes':payload['total_bytes'],'manifest':str(out)}));return 0
if __name__=='__main__':raise SystemExit(main())
