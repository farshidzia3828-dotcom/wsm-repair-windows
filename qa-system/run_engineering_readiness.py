#!/usr/bin/env python3
"""Local engineering readiness audit. Never substitutes for Windows release gates."""
import argparse,compileall,hashlib,json,subprocess
from pathlib import Path
REQUIRED=(
 '.github/workflows/final-windows-gates.yml','qa-system/gate23_capture_windows.py','qa-system/gate2_compare_pairs.py',
 'qa-system/gate3_compare_interactions.py','qa-system/gate4_validate_offline.py','qa-system/gate6_validate_clean_vms.py',
 'qa-system/gate7_finalize.py','qa-system/collect-clean-vm-evidence.ps1','qa-system/run_azure_clean_vm_gate.ps1',
 'qa-system/validate_final_gate_workflow.py','qa-system/validate_azure_clean_vm_orchestrator.py','qa-system/run_engineering_readiness.py','qa-system/scan_evidence_secrets.py','qa-system/build_evidence_manifest.py','qa-system/verify_evidence_manifest.py','qa-system/update_release_zip.py','infra/azure-release/README.md')
def run(cmd,cwd):
 p=subprocess.run(cmd,cwd=cwd,text=True,capture_output=True);return {'passed':p.returncode==0,'exit_code':p.returncode,'stdout':p.stdout[-2000:],'stderr':p.stderr[-2000:]}
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--project',type=Path,default=Path('.'));ap.add_argument('--output',type=Path,required=True);a=ap.parse_args();root=a.project.resolve();checks={}
 checks['required_files']=all((root/p).is_file() and not (root/p).is_symlink() for p in REQUIRED)
 py=[str(p) for p in (root/'qa-system').glob('*.py')];checks['python_compile']=compileall.compile_dir(str(root/'qa-system'),quiet=1,force=True)
 wf=root/'.github/workflows/final-windows-gates.yml';text=wf.read_text(encoding='utf-8');checks['no_pfx_secret_path']=all(x not in text for x in ('Import-PfxCertificate','WINDOWS_CERTIFICATE_PASSWORD','WINDOWS_CERTIFICATE'))
 checks['no_continue_on_error']='continue-on-error' not in text;checks['workspace_under_100mb']=sum(p.stat().st_size for p in root.rglob('*') if p.is_file() and not p.is_symlink())<100*1024*1024
 workflow=run(['python',str(root/'qa-system/validate_final_gate_workflow.py'),str(wf),'--output',str(a.output.parent/'workflow-readiness.json')],root);checks['workflow_contract']=workflow['passed']
 azure=run(['python',str(root/'qa-system/validate_azure_clean_vm_orchestrator.py'),str(root/'qa-system/run_azure_clean_vm_gate.ps1'),'--workflow',str(wf),'--output',str(a.output.parent/'azure-readiness.json')],root);checks['azure_contract']=azure['passed']
 required_hashes={p:hashlib.sha256((root/p).read_bytes()).hexdigest() for p in REQUIRED if (root/p).is_file() and not (root/p).is_symlink()}
 passed=all(checks.values());report={'passed':passed,'verdict':'ENGINEERING READY — EXTERNAL WINDOWS/AZURE EXECUTION REQUIRED' if passed else 'ENGINEERING BLOCKED','release_ready':False,'checks':checks,'required_files':list(REQUIRED),'required_file_sha256':required_hashes,'workflow_sha256':hashlib.sha256(wf.read_bytes()).hexdigest(),'details':{'workflow':workflow,'azure':azure}}
 a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n',encoding='utf-8');print(json.dumps({'passed':passed,'release_ready':False,'checks':len(checks),'failed':[k for k,v in checks.items() if not v]}));return 0 if passed else 1
if __name__=='__main__':raise SystemExit(main())
