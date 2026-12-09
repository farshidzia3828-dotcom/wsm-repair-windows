#!/usr/bin/env python3
"""Atomically update a release ZIP only after authentic RELEASE READY evidence."""
import argparse,hashlib,json,os,tempfile,zipfile,unicodedata
from pathlib import Path

def strict(text):
 def hook(items):
  d={}
  for k,v in items:
   if k in d:raise ValueError(f'duplicate key: {k}')
   d[k]=v
  return d
 return json.loads(text,object_pairs_hook=hook,parse_constant=lambda x:(_ for _ in()).throw(ValueError(x)))
def windows_safe_rel(value):
 p=Path(value)
 if p.is_absolute() or '..' in p.parts or not p.parts:return False
 reserved={'con','prn','aux','nul',*[f'com{i}' for i in range(1,10)],*[f'lpt{i}' for i in range(1,10)]}
 return value==unicodedata.normalize('NFC',value) and len(value.encode('utf-16-le'))//2<=240 and all(seg not in ('','.','..') and len(seg.encode('utf-16-le'))//2<=255 and not seg.endswith((' ','.')) and not any(ord(c)<32 or c in '<>:"\\|?*' for c in seg) and seg.split('.',1)[0].casefold() not in reserved for seg in p.parts)

def engineering_toolchain_ok(evidence):
 try:
  d=strict((evidence/'engineering-readiness.json').read_text(encoding='utf-8-sig'));root=Path(__file__).resolve().parents[1];required=d.get('required_files',[]);hashes=d.get('required_file_sha256',{})
  checks=d.get('checks',{});workflow_rel='.github/workflows/final-windows-gates.yml'
  return d.get('passed') is True and d.get('verdict')=='ENGINEERING READY — EXTERNAL WINDOWS/AZURE EXECUTION REQUIRED' and d.get('release_ready') is False and isinstance(checks,dict) and len(checks)>=7 and all(v is True for v in checks.values()) and isinstance(required,list) and isinstance(hashes,dict) and len(required)>=17 and set(required)==set(hashes) and d.get('workflow_sha256')==hashes.get(workflow_rel) and all(isinstance(rel,str) and (root/rel).is_file() and not (root/rel).is_symlink() and hashlib.sha256((root/rel).read_bytes()).hexdigest()==hashes.get(rel) for rel in required)
 except Exception:return False

def evidence_manifest_ok(evidence):
 if any(p.is_symlink() for p in evidence.rglob('*')):return False
 m=evidence/'EVIDENCE-MANIFEST.json'
 if not m.is_file() or m.is_symlink():return False
 try:d=strict(m.read_text(encoding='utf-8-sig'))
 except Exception:return False
 if not (isinstance(d,dict) and set(d)=={'algorithm','file_count','total_bytes','files'} and d.get('algorithm')=='SHA-256' and isinstance(d.get('files'),list)):return False
 expected={}
 for r in d['files']:
  if not (isinstance(r,dict) and set(r)=={'path','bytes','sha256'} and isinstance(r.get('path'),str) and r['path'] not in expected and isinstance(r.get('bytes'),int) and r['bytes']>=0 and len(str(r.get('sha256','')))==64 and all(c in '0123456789abcdef' for c in str(r.get('sha256','')).lower()) and windows_safe_rel(r['path'])):return False
  expected[r['path']]=r
 if len({n.casefold() for n in expected})!=len(expected):return False
 actual={p.relative_to(evidence).as_posix():p for p in evidence.rglob('*') if p.is_file() and p!=m and not p.is_symlink()}
 if len({n.casefold() for n in actual})!=len(actual):return False
 return set(actual)==set(expected) and d.get('file_count')==len(expected) and d.get('total_bytes')==sum(r['bytes'] for r in expected.values()) and all(p.stat().st_size==expected[n]['bytes'] and hashlib.sha256(p.read_bytes()).hexdigest()==expected[n]['sha256'] for n,p in actual.items())
def source_manifest_ok(source,evidence):
 if any(p.is_symlink() for p in source.rglob('*')):return False
 g0=strict((evidence/'gate-0.json').read_text(encoding='utf-8-sig'));ref=Path(g0.get('manifest',''));ref=ref if ref.is_absolute() else evidence/ref
 if not ref.is_file() or ref.is_symlink():return False
 rows={}
 for line in ref.read_text(encoding='utf-8-sig').splitlines():
  if not line.strip():continue
  digest,rel=line.split('  ',1);digest=digest.lower()
  if rel in rows or len(digest)!=64 or any(c not in '0123456789abcdef' for c in digest) or not windows_safe_rel(rel):return False
  rows[rel]=digest
 if len({n.casefold() for n in rows})!=len(rows):return False
 files={p.relative_to(source).as_posix():hashlib.sha256(p.read_bytes()).hexdigest() for p in source.rglob('*') if p.is_file() and not p.is_symlink()}
 if len({n.casefold() for n in files})!=len(files) or not all(windows_safe_rel(n) for n in files):return False
 return bool(files) and files==rows and g0.get('files')==len(rows) and hashlib.sha256(ref.read_bytes()).hexdigest()==str(g0.get('aggregate_sha256','')).lower()
def archive_matches_gate0(archive,source,evidence):
 try:
  g0=strict((evidence/'gate-0.json').read_text(encoding='utf-8-sig'));ref=Path(g0.get('manifest',''));ref=ref if ref.is_absolute() else evidence/ref;expected={}
  for line in ref.read_text(encoding='utf-8-sig').splitlines():
   if line.strip():
    digest,rel=line.split('  ',1);expected[source.name+'/'+Path(rel).as_posix()]=digest.lower()
  with zipfile.ZipFile(archive,'r') as z:
   infos=z.infolist()
   if z.testzip() is not None or len(infos)!=len(expected) or len({i.filename for i in infos})!=len(infos) or len({i.filename.casefold() for i in infos})!=len(infos) or {i.filename for i in infos}!=set(expected) or not all(windows_safe_rel(i.filename) for i in infos):return False
   return all(hashlib.sha256(z.read(i)).hexdigest()==expected[i.filename] for i in infos)
 except Exception:return False

def main():
 ap=argparse.ArgumentParser();ap.add_argument('--source',type=Path,required=True);ap.add_argument('--evidence',type=Path,required=True);ap.add_argument('--output',type=Path,required=True);ap.add_argument('--allow-synthetic-selftest',action='store_true',help=argparse.SUPPRESS);a=ap.parse_args()
 if not a.source.is_dir() or a.source.is_symlink():raise SystemExit('refusing ZIP update: source root must be a real directory')
 if not a.evidence.is_dir() or a.evidence.is_symlink():raise SystemExit('refusing ZIP update: evidence root must be a real directory')
 synthetic=(a.evidence/'SYNTHETIC-ONLY').exists()
 if synthetic and not a.allow_synthetic_selftest:raise SystemExit('refusing ZIP update: synthetic self-test evidence can never publish a release')
 if a.output.is_symlink() or any(p.is_symlink() for p in a.output.parent.parents) or a.output.parent.is_symlink():raise SystemExit('refusing ZIP update: output path must not use symlinks')
 try:
  out=a.output.resolve();src=a.source.resolve();ev=a.evidence.resolve()
  if out==src or out==ev or out.is_relative_to(src) or out.is_relative_to(ev):raise SystemExit('refusing ZIP update: output must be outside source and evidence trees')
 except OSError:raise SystemExit('refusing ZIP update: output path cannot be resolved safely')
 g7_path=a.evidence/'gate-7.json';report_path=a.evidence/'FINAL-REPORT.md'
 if not g7_path.is_file() or g7_path.is_symlink() or not report_path.is_file() or report_path.is_symlink():raise SystemExit('refusing ZIP update: final Gate 7 artifacts must be regular files')
 g7=strict(g7_path.read_text(encoding='utf-8-sig'));report=report_path.read_text(encoding='utf-8')
 blockers=list(a.evidence.glob('BLOCKED-*.md'));controls=('credential_scan_passed','runtime_identity_passed','chromium_baseline_trusted','azure_vm_provisioning_passed','azure_clean_vm_contract_passed','engineering_readiness_passed');rows=g7.get('gates',[]);row_by_gate={r.get('gate'):r for r in rows if isinstance(r,dict)};gate_files_bound=all((a.evidence/f'gate-{n}.json').is_file() and not (a.evidence/f'gate-{n}.json').is_symlink() and hashlib.sha256((a.evidence/f'gate-{n}.json').read_bytes()).hexdigest()==str(row_by_gate.get(n,{}).get('sha256','')).lower() for n in range(7));report_rows=all(f"| {n} | `gate-{n}.json` | PASS |" in report for n in range(7));report_controls=all(f"| {name} | PASS |" in report for name in ('Credential scan','Runtime identity','Trusted Chromium baseline','Azure VM provisioning','Azure orchestration contract','Engineering readiness'))
 ready=g7.get('passed') is True and g7.get('verdict')=='RELEASE READY' and all(g7.get(k) is True for k in controls) and g7.get('blockers_present')==[] and g7.get('synthetic_fixture') is synthetic and (not synthetic or a.allow_synthetic_selftest) and gate_files_bound and len(rows)==7 and {r.get('gate') for r in rows if isinstance(r,dict)}==set(range(7)) and all(r.get('exists') is True and r.get('passed') is True and r.get('declared_gate')==r.get('gate') and r.get('gate_number_matches') is True and r.get('schema_valid') is True and Path(str(r.get('path',''))).resolve()==(a.evidence/f"gate-{r.get('gate')}.json").resolve() and len(str(r.get('sha256','')))==64 and all(c in '0123456789abcdef' for c in str(r.get('sha256','')).lower()) for r in rows) and report.count('## Verdict: RELEASE READY')==1 and 'RELEASE BLOCKED' not in report and report_rows and report_controls and not blockers
 if not ready:raise SystemExit('refusing ZIP update: Gate 7 is not authentic RELEASE READY')
 if not engineering_toolchain_ok(a.evidence):raise SystemExit('refusing ZIP update: release toolchain is not engineering-hash-bound')
 if not evidence_manifest_ok(a.evidence):raise SystemExit('refusing ZIP update: evidence integrity manifest is missing or mismatched')
 authorization_manifest=a.evidence/'EVIDENCE-MANIFEST.json';authorization_digest=hashlib.sha256(authorization_manifest.read_bytes()).hexdigest()
 if not source_manifest_ok(a.source,a.evidence):raise SystemExit('refusing ZIP update: source does not match immutable Gate 0 manifest')
 a.output.parent.mkdir(parents=True,exist_ok=True);fd,tmp=tempfile.mkstemp(prefix=a.output.name+'.',suffix='.tmp',dir=a.output.parent);os.close(fd)
 try:
  with zipfile.ZipFile(tmp,'w',zipfile.ZIP_DEFLATED,compresslevel=9) as z:
   for p in sorted(x for x in a.source.rglob('*') if x.is_file() and not x.is_symlink()):
    info=zipfile.ZipInfo((a.source.name+'/'+p.relative_to(a.source).as_posix()));info.date_time=(2020,1,1,0,0,0);info.compress_type=zipfile.ZIP_DEFLATED;info.external_attr=0o100644<<16;z.writestr(info,p.read_bytes(),compress_type=zipfile.ZIP_DEFLATED,compresslevel=9)
  if not archive_matches_gate0(tmp,a.source,a.evidence):raise SystemExit('refusing ZIP update: completed archive does not match immutable Gate 0 manifest')
  if hashlib.sha256(authorization_manifest.read_bytes()).hexdigest()!=authorization_digest or not evidence_manifest_ok(a.evidence):raise SystemExit('refusing ZIP update: release authorization evidence changed during archive construction')
  if not source_manifest_ok(a.source,a.evidence):raise SystemExit('refusing ZIP update: source changed during archive construction')
  with open(tmp,'rb') as f:os.fsync(f.fileno())
  os.replace(tmp,a.output)
  try:
   dfd=os.open(a.output.parent,os.O_RDONLY);os.fsync(dfd);os.close(dfd)
  except OSError:pass
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
 print(json.dumps({'updated':str(a.output),'sha256':hashlib.sha256(a.output.read_bytes()).hexdigest(),'bytes':a.output.stat().st_size}))
if __name__=='__main__':raise SystemExit(main())
