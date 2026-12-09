#!/usr/bin/env python3
"""Static fail-closed contract audit for Azure clean-VM Gate 6 orchestration."""
import argparse,hashlib,json
from pathlib import Path
REQUIRED=(
 "collect-clean-vm-evidence.ps1","Windows 10","Windows 11","windows-10.json","windows-11.json",
 "--public-ip-address","--security-type","TrustedLaunch","az vm run-command invoke",
 "https://","--https-only","--min-tls-version","TLS1_2",
 "[Array]::Clear","$installerSas=$null","$reportSas=$null","azure-vm-provisioning.json","resource_id_sha256","cleanup_verified","no_public_ip","windows10_image_valid","windows11_image_valid","image_versions_pinned","RandomNumberGenerator","GITHUB_REPOSITORY","SHA256","Derived Azure storage account name is invalid","finally","az group delete","BLOCKED-6.md"
)
FORBIDDEN=("--public-ip-address *","--allow-blob-public-access true","http://","--no-wait")
def main():
 ap=argparse.ArgumentParser();ap.add_argument('script',type=Path);ap.add_argument('--workflow',type=Path,required=True);ap.add_argument('--output',type=Path,required=True);a=ap.parse_args();text=a.script.read_text(encoding='utf-8');workflow=a.workflow.read_text(encoding='utf-8');checks={f'required:{x}':x in text or x in workflow for x in REQUIRED};checks.update({f'forbidden:{x}':x not in text.lower() for x in FORBIDDEN});checks['two_distinct_targets']=text.count("OS='Windows 10'")==1 and text.count("OS='Windows 11'")==1;checks['cleanup_in_finally']=text.index('finally')<text.index('az group delete');checks['exact_nsis_in_workflow']='Expected exactly one NSIS installer' in workflow;checks['image_secrets_in_workflow']=all(x in workflow for x in ('AZURE_WINDOWS10_IMAGE_URN','AZURE_WINDOWS11_IMAGE_URN','AZURE_RELEASE_LOCATION'));passed=all(checks.values());report={'passed':passed,'script':str(a.script),'script_sha256':hashlib.sha256(a.script.read_bytes()).hexdigest(),'validator_sha256':hashlib.sha256(Path(__file__).read_bytes()).hexdigest(),'workflow_sha256':hashlib.sha256(a.workflow.read_bytes()).hexdigest(),'checks':checks,'failed':[k for k,v in checks.items() if not v]};a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps({'passed':passed,'checks':len(checks),'failed':len(report['failed'])}));return 0 if passed else 1
if __name__=='__main__':raise SystemExit(main())
