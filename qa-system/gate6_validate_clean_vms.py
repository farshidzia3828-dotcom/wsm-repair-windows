#!/usr/bin/env python3
"""Validate independent Windows 10 and Windows 11 clean-VM run reports."""
import argparse, hashlib, json
from pathlib import Path
REQUIRED_BOOL=("clean_vm","installer_signature_valid","install_passed","launch_passed","core_smoke_passed","uninstall_passed","residue_check_passed")
def strict_json(text):
 def pairs(items):
  out={}
  for k,v in items:
   if k in out:raise ValueError(f'duplicate JSON key: {k}')
   out[k]=v
  return out
 def constant(v):raise ValueError(f'non-finite JSON constant: {v}')
 return json.loads(text,object_pairs_hook=pairs,parse_constant=constant)
def inspect(path:Path, expected:str, installer_sha256:str):
 row={"path":str(path),"expected_os":expected,"passed":False}
 try:d=strict_json(path.read_text(encoding='utf-8-sig'))
 except Exception as e:row["error"]=str(e);return row
 machine=str(d.get('machine_id',''))
 row.update({"sha256":hashlib.sha256(path.read_bytes()).hexdigest(),"reported_os":d.get('os'),"os_version":d.get('os_version'),"os_build":d.get('os_build'),"machine_id":machine,"installer_sha256":d.get('installer_sha256'),"installer_matches_gate5":str(d.get('installer_sha256','')).lower()==installer_sha256,"checks":{k:d.get(k) is True for k in REQUIRED_BOOL}})
 build=int(d.get('os_build')) if str(d.get('os_build','')).isdigit() else -1
 build_matches=(10240<=build<22000) if expected=='Windows 10' else build>=22000
 row["passed"]=str(d.get('os','')).lower()==expected.lower() and bool(d.get('os_version')) and build_matches and len(machine)==64 and all(c in '0123456789abcdef' for c in machine.lower()) and row['installer_matches_gate5'] and all(row['checks'].values()) and not d.get('errors')
 return row
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--windows-10',type=Path,required=True);ap.add_argument('--windows-11',type=Path,required=True);ap.add_argument('--gate5-signatures',type=Path,required=True);ap.add_argument('--output',type=Path,required=True);a=ap.parse_args()
 signatures=strict_json(a.gate5_signatures.read_text(encoding='utf-8-sig'));nsis=[x for x in signatures.get('artifacts',[]) if str(x.get('path','')).lower().endswith('setup.exe')]
 if len(nsis)!=1:raise SystemExit('Gate 5 signatures must contain exactly one NSIS setup.exe')
 installer_sha256=str(nsis[0].get('sha256','')).lower()
 if len(installer_sha256)!=64 or any(c not in '0123456789abcdef' for c in installer_sha256):raise SystemExit('Gate 5 NSIS SHA-256 is invalid')
 rows=[inspect(a.windows_10,'Windows 10',installer_sha256),inspect(a.windows_11,'Windows 11',installer_sha256)]
 independent=bool(rows[0].get('machine_id') and rows[1].get('machine_id') and rows[0]['machine_id']!=rows[1]['machine_id'])
 r={'gate':6,'vms':rows,'independent_machine_ids':independent,'passed':all(x['passed'] for x in rows) and independent}
 a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(r,ensure_ascii=False,indent=2)+'\n',encoding='utf-8');print(json.dumps({'passed':r['passed'],'independent_machine_ids':independent,'vms_passed':sum(x['passed'] for x in rows)}));return 0 if r['passed'] else 1
if __name__=='__main__':raise SystemExit(main())
