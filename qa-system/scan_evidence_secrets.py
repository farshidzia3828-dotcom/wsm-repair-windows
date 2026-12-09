#!/usr/bin/env python3
"""Fail closed when release evidence appears to contain credentials or private keys."""
import argparse,json,re,os,tempfile
from pathlib import Path
PATTERNS={
 'private_key':re.compile(rb'-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----'),
 'bearer_token':re.compile(rb'Authorization\s*[:=]\s*Bearer\s+[A-Za-z0-9._~+/-]{12,}',re.I),
 'jwt':re.compile(rb'\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{8,}\b'),
 'github_token':re.compile(rb'\b(?:gh[pousr]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,})\b'),
 'azure_sas_signature':re.compile(rb'(?:(?:[?&]|\\u0026|%26)sig(?:=|%3d)|"sig"\s*:\s*")[A-Za-z0-9%+/=_-]{16,}',re.I),
 'cloud_secret_field':re.compile(rb'"(?:access[_-]?token|refresh[_-]?token|client[_-]?secret|clientSecret)"\s*:\s*"(?!<redacted>")(?=[^"\r\n])',re.I),
 'azure_storage_key':re.compile(rb'(?:AccountKey|account[_-]?key)\s*[:=]\s*"?[A-Za-z0-9+/]{40,}={0,2}',re.I),
 'unredacted_wsm_secret':re.compile(rb'"(?:wsm_token|wsm_refresh|wsm_sign_key)"\s*:\s*"(?!<redacted>")(?=[^"\r\n])',re.I),
}
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--evidence',type=Path,required=True);ap.add_argument('--output',type=Path,required=True);a=ap.parse_args();hits=[]
 if not a.evidence.is_dir() or a.evidence.is_symlink():raise SystemExit('evidence root must be a real directory')
 a.output.parent.mkdir(parents=True,exist_ok=True)
 if a.output.is_symlink() or a.output.parent.is_symlink():raise SystemExit('secret-scan output must not use symlinks')
 out=a.output.resolve();root=a.evidence.resolve()
 try:out.relative_to(root)
 except ValueError:raise SystemExit('secret-scan output must remain inside evidence root')
 for p in sorted(a.evidence.rglob('*')):
  if p.is_symlink():hits.append({'path':p.relative_to(a.evidence).as_posix(),'pattern':'symlink'});continue
  if not p.is_file() or p.resolve()==out:continue
  found=set();tail=b''
  try:
   with p.open('rb') as f:
    while True:
     chunk=f.read(1024*1024)
     if not chunk:break
     data=tail+chunk
     for name,pattern in PATTERNS.items():
      if name not in found and pattern.search(data):found.add(name)
     tail=data[-4096:]
  except OSError:hits.append({'path':p.relative_to(a.evidence).as_posix(),'pattern':'unreadable'});continue
  hits.extend({'path':p.relative_to(a.evidence).as_posix(),'pattern':name} for name in sorted(found))
 report={'passed':not hits,'files_with_findings':len({h['path'] for h in hits}),'findings':hits};text=json.dumps(report,indent=2)+'\n';fd,tmp=tempfile.mkstemp(prefix='.'+a.output.name+'.',suffix='.tmp',dir=a.output.parent)
 try:
  with os.fdopen(fd,'w',encoding='utf-8',newline='\n') as f:f.write(text);f.flush();os.fsync(f.fileno())
  os.replace(tmp,a.output)
 finally:
  try:os.unlink(tmp)
  except FileNotFoundError:pass
 print(json.dumps({'passed':report['passed'],'findings':len(hits)}));return 0 if not hits else 1
if __name__=='__main__':raise SystemExit(main())
