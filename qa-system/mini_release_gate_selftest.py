#!/usr/bin/env python3
"""Small, offline regression environment for release-gate logic. Synthetic only; not Windows evidence."""
import argparse,hashlib,json,os,shutil,subprocess,sys,tempfile
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
FIX=ROOT/'qa-system/mini-fixture'
FIXTURE_MANIFEST_SHA256='f718f63e674dc58801b39ebfc47058c81de2fe6535036a2fc8c954fe8a264e60'

def run(args,ok=True,cwd=ROOT):
 p=subprocess.run([str(x) for x in args],cwd=cwd,text=True,capture_output=True,timeout=120)
 if (p.returncode==0)!=ok:raise RuntimeError(f"unexpected exit {p.returncode}: {' '.join(map(str,args))}\n{p.stdout}\n{p.stderr}")
 return p

def main():
 ap=argparse.ArgumentParser();ap.add_argument('--output',type=Path);args=ap.parse_args();results={}
 if args.output:
  if args.output.is_symlink() or args.output.parent.is_symlink():raise SystemExit('unsafe self-test output path')
  args.output.unlink(missing_ok=True)
 fm_path=FIX/'FIXTURE-MANIFEST.json';fm=json.loads(fm_path.read_text());actual={p.relative_to(FIX).as_posix():(p.stat().st_size,hashlib.sha256(p.read_bytes()).hexdigest()) for p in FIX.rglob('*') if p.is_file() and p.name not in {'FIXTURE-MANIFEST.json','LAST-SELFTEST.json'}};expected={r['path']:(r['bytes'],r['sha256']) for r in fm['files']};results['fixture_manifest_pinned']=hashlib.sha256(fm_path.read_bytes()).hexdigest()==FIXTURE_MANIFEST_SHA256
 results['fixture_integrity']=fm.get('synthetic_only') is True and fm.get('algorithm')=='SHA-256' and fm.get('file_count')==len(expected) and actual==expected
 scripts=list((ROOT/'qa-system').glob('*.py'))
 run([sys.executable,'-m','py_compile',*scripts]);results['python_compile']=True
 with tempfile.TemporaryDirectory(prefix='wsm-mini-') as td:
  t=Path(td)
  w=t/'workflow.json';run([sys.executable,ROOT/'qa-system/validate_final_gate_workflow.py',ROOT/'.github/workflows/final-windows-gates.yml','--output',w]);results['workflow_69']=len(json.loads(w.read_text())['checks'])==69
  a=t/'azure.json';run([sys.executable,ROOT/'qa-system/validate_azure_clean_vm_orchestrator.py',ROOT/'qa-system/run_azure_clean_vm_gate.ps1','--workflow',ROOT/'.github/workflows/final-windows-gates.yml','--output',a]);results['azure_38']=len(json.loads(a.read_text())['checks'])==38
  e=t/'engineering.json';run([sys.executable,ROOT/'qa-system/run_engineering_readiness.py','--project',ROOT,'--output',e]);results['engineering_7']=len(json.loads(e.read_text())['checks'])==7
  ready=t/'ready';shutil.copytree(FIX/'release-ready',ready,symlinks=True)
  old=str((FIX/'release-ready').resolve());new=str(ready.resolve())
  for p in ready.rglob('*'):
   if p.is_file() and not p.is_symlink():
    try:s=p.read_text()
    except UnicodeDecodeError:continue
    if old in s:p.write_text(s.replace(old,new))
  for p in ready.glob('BLOCKED-*.md'):p.unlink()
  run([sys.executable,ROOT/'qa-system/gate7_finalize.py','--evidence',ready],ok=False);results['synthetic_default_blocked']=json.loads((ready/'gate-7.json').read_text())['passed'] is False and (ready/'BLOCKED-7.md').is_file()
  run([sys.executable,ROOT/'qa-system/gate7_finalize.py','--evidence',ready,'--allow-synthetic-selftest']);results['gate7_ready']=json.loads((ready/'gate-7.json').read_text())['passed'] is True
  d=json.loads((ready/'workflow-readiness.json').read_text());d['sha256']='0'*64;(ready/'workflow-readiness.json').write_text(json.dumps(d))
  run([sys.executable,ROOT/'qa-system/gate7_finalize.py','--evidence',ready,'--allow-synthetic-selftest'],ok=False);results['hash_tamper_blocked']=(ready/'BLOCKED-7.md').is_file()
  zsrc=FIX/'zip-source';zev=t/'zip-evidence';shutil.copytree(FIX/'zip-evidence',zev);zg=json.loads((zev/'gate-7.json').read_text());
  for row in zg['gates']:row['path']=str(zev/f"gate-{row['gate']}.json")
  (zev/'gate-7.json').write_text(json.dumps(zg,indent=2)+'\n');(zev/'EVIDENCE-MANIFEST.json').unlink(missing_ok=True)
  run([sys.executable,ROOT/'qa-system/build_evidence_manifest.py','--evidence',zev]);z1=t/'a.zip';z2=t/'b.zip'
  run([sys.executable,ROOT/'qa-system/update_release_zip.py','--source',zsrc,'--evidence',zev,'--output',z1,'--allow-synthetic-selftest']);run([sys.executable,ROOT/'qa-system/update_release_zip.py','--source',zsrc,'--evidence',zev,'--output',z2,'--allow-synthetic-selftest']);results['zip_deterministic']=z1.read_bytes()==z2.read_bytes()
  inside=zsrc/'forbidden.zip';run([sys.executable,ROOT/'qa-system/update_release_zip.py','--source',zsrc,'--evidence',zev,'--output',inside,'--allow-synthetic-selftest'],ok=False);results['output_inside_source_blocked']=not inside.exists()
  evlink=t/'evidence-link';evlink.symlink_to(zev,target_is_directory=True);linkout=t/'link.zip';run([sys.executable,ROOT/'qa-system/update_release_zip.py','--source',zsrc,'--evidence',evlink,'--output',linkout,'--allow-synthetic-selftest'],ok=False);results['symlink_evidence_blocked']=not linkout.exists()
  synth=t/'synthetic-evidence';shutil.copytree(zev,synth);(synth/'SYNTHETIC-ONLY').write_text('synthetic\n');(synth/'EVIDENCE-MANIFEST.json').unlink();run([sys.executable,ROOT/'qa-system/build_evidence_manifest.py','--evidence',synth]);synthout=t/'synthetic.zip';run([sys.executable,ROOT/'qa-system/update_release_zip.py','--source',zsrc,'--evidence',synth,'--output',synthout],ok=False);results['synthetic_publication_blocked']=not synthout.exists()
  badsrc=t/zsrc.name;shutil.copytree(zsrc,badsrc);next(p for p in badsrc.rglob('*') if p.is_file()).write_bytes(b'tampered');tampered=t/'tampered.zip';run([sys.executable,ROOT/'qa-system/update_release_zip.py','--source',badsrc,'--evidence',zev,'--output',tampered,'--allow-synthetic-selftest'],ok=False);results['source_tamper_blocked']=not tampered.exists()
  (zev/'BLOCKED-2.md').write_text('blocked\n');(zev/'EVIDENCE-MANIFEST.json').unlink();run([sys.executable,ROOT/'qa-system/build_evidence_manifest.py','--evidence',zev]);bad=t/'bad.zip';run([sys.executable,ROOT/'qa-system/update_release_zip.py','--source',zsrc,'--evidence',zev,'--output',bad,'--allow-synthetic-selftest'],ok=False);results['blocker_prevents_zip']=not bad.exists()
 passed=all(results.values());text=json.dumps({'passed':passed,'synthetic_only':True,'checks':results},indent=2)+'\n'
 if args.output:
  args.output.parent.mkdir(parents=True,exist_ok=True);fd,tmp=tempfile.mkstemp(prefix='.'+args.output.name+'.',suffix='.tmp',dir=args.output.parent)
  try:
   with os.fdopen(fd,'w',encoding='utf-8',newline='\n') as f:f.write(text);f.flush();os.fsync(f.fileno())
   os.replace(tmp,args.output)
  finally:
   try:os.unlink(tmp)
   except FileNotFoundError:pass
 print(text,end='');return 0 if passed else 1
if __name__=='__main__':raise SystemExit(main())
