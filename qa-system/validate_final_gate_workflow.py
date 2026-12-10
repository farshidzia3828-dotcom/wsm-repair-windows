#!/usr/bin/env python3
"""Static contract audit for the final Windows gate workflow."""
import argparse, hashlib, json, re
from pathlib import Path
import yaml
REQUIRED_ORDER=(
 "Create evidence directory and immutable source baseline",
 "Gate 1 static security audit",
 "Prepare packaged absolute-path assets in isolated copy",
 "Prepare clean WebView2 capture profile",
 "Build debug and prove CDP is loopback-only",
 "Capture canonical Gate 2 and Gate 3 evidence",
 "Gate 2 compare 125 Chromium and WebView2 screenshot pairs",
 "Gate 3 compare 125 Chromium and WebView2 interaction traces",
 "Gate 4 validate offline mock evidence and production cleanliness",
 "Stop debug Tauri process",
 "Validate Azure release configuration",
 "Azure login for Artifact Signing",
 "Sign release executable with Azure Artifact Signing",
 "Sign installers with Azure Artifact Signing",
 "Verify source tree remained byte-identical",
 "Provision Azure clean VMs and collect Gate 6 evidence",
 "Gate 6 validate Windows 10 and Windows 11 clean VM reports",
 "Scan evidence for credential leakage",
 "Gate 7 finalize release verdict",
 "Build evidence integrity manifest",
 "Update release ZIP after verified RELEASE READY",
 "Upload verified release ZIP",
 "Upload evidence",
)
def main():
 ap=argparse.ArgumentParser();ap.add_argument('workflow',type=Path);ap.add_argument('--output',type=Path,required=True);a=ap.parse_args(); checks={}; errors=[]
 try:d=yaml.safe_load(a.workflow.read_text(encoding='utf-8'))
 except Exception as e:d={};errors.append('yaml: '+str(e))
 steps=d.get('jobs',{}).get('windows-gates',{}).get('steps',[]);names=[s.get('name') or s.get('uses','') for s in steps]
 pos=[]
 for name in REQUIRED_ORDER:
  checks['step:'+name]=name in names
  if name in names:pos.append(names.index(name))
 checks['required_order']=len(pos)==len(REQUIRED_ORDER) and pos==sorted(pos)
 ids=[s.get('id') for s in steps if s.get('id')];checks['unique_step_ids']=len(ids)==len(set(ids))
 action_refs=[s.get('uses') for s in steps if s.get('uses')];checks['all_actions_sha_pinned']=bool(action_refs) and all(re.search(r'@[0-9a-f]{40}$',ref) for ref in action_refs)
 checkout=next((s for s in steps if str(s.get('uses','')).startswith('actions/checkout@')),{});checks['checkout_credentials_not_persisted']=checkout.get('with',{}).get('persist-credentials') is False
 gate7=next((s for s in steps if s.get('name')=='Gate 7 finalize release verdict'),{});upload=next((s for s in steps if s.get('name')=='Upload evidence'),{})
 checks['gate7_always']=str(gate7.get('if','')).strip()=='always()';checks['upload_always']=str(upload.get('if','')).strip()=='always()'
 text=a.workflow.read_text(encoding='utf-8-sig',errors='ignore');
 for n in range(7):checks[f'gate_{n}_json_referenced']=f'gate-{n}.json' in text
 gate7_source=a.workflow.resolve().parents[2]/'qa-system/gate7_finalize.py';gate7_text=gate7_source.read_text(encoding='utf-8-sig',errors='ignore') if gate7_source.is_file() else ''
 for n in range(8):checks[f'blocked_{n}_contract']=f'BLOCKED-{n}.md' in text or (n==7 and 'BLOCKED-7.md' in gate7_text)
 checks['final_report_generator_referenced']='gate7_finalize.py' in text
 checks['isolated_build_root']=all(v in text for v in ('RUNNER_TEMP','GITHUB_ENV','BUILD_ROOT','PYTHONUTF8',"PYTHONIOENCODING: utf-8"))
 checks['packaged_asset_evidence']=all(v in text for v in ('prepare_packaged_assets.py','packaged-asset-map.json',"packaged_assets='packaged-asset-map.json'"))
 checks['packaged_asset_hash_equality']="throw 'Absolute-path packaged asset preparation failed'" in text
 checks['python_toolchain_evidence']=all(v in text for v in ('record_python_toolchain.py','python-toolchain.json','python-freeze.txt',"python_toolchain='python-toolchain.json'","python_freeze='python-freeze.txt'"))
 checks['locked_dependencies']=all(v in text for v in ('npm install --package-lock-only','npm ci --ignore-scripts','cargo generate-lockfile','resolved-package-lock.json','resolved-Cargo.lock','dependency-toolchain.json','cargo fetch --locked'))
 checks['trusted_webview2_runtime']=all(v in text for v in ('webview2-runtime-executable.json',"Name='msedgewebview2.exe'",'ParentProcessId -eq $p.Id','WebView2 runtime executable is not validly signed by Microsoft','additionalBrowserArgs','tauri-debug-cdp.json'))
 checks['clean_webview2_profile']=all(v in text for v in ('WEBVIEW2_USER_DATA_FOLDER','webview2-clean-profile.json',"clean_profile='webview2-clean-profile.json'",'empty_after_create=$empty','run_scoped=$true','populated_after_launch','WebView2 did not populate the isolated capture profile'))
 zip_step=next((s for s in steps if s.get('name')=='Update release ZIP after verified RELEASE READY'),{});zip_upload=next((s for s in steps if s.get('name')=='Upload verified release ZIP'),{})
 checks['zip_release_ready_only']=str(zip_step.get('if','')).strip()=='success()' and str(zip_upload.get('if','')).strip()=='success()' and 'update_release_zip.py' in str(zip_step.get('run','')) and 'verified-release-zip' in str(zip_upload)
 checks['no_synthetic_override_in_workflow']='--allow-synthetic-selftest' not in text
 checks['clean_evidence_start']='Remove-Item parity-evidence -Recurse -Force' in text and text.index('Remove-Item parity-evidence -Recurse -Force')<text.index('validate_final_gate_workflow.py')
 checks['engineering_readiness_audit']='run_engineering_readiness.py' in text and 'engineering-readiness.json' in text
 checks['azure_clean_vm_orchestration']=all(v in text for v in ('run_azure_clean_vm_gate.ps1','AZURE_WINDOWS10_IMAGE_URN','AZURE_WINDOWS11_IMAGE_URN','AZURE_RELEASE_LOCATION','gate6_azure_collect','BLOCKED-6.md'))
 checks['azure_config_preflight']=all(v in text for v in ('azure-release-configuration.json','codesigning','oidc_guids_valid','client_image_urns_valid','windows10_image_valid','windows11_image_valid','image_versions_pinned',"-ine 'latest'",'no secret values were logged'))
 checks['azure_oidc_empty_guid_rejected']='$g -eq [Guid]::Empty' in text
 checks['azure_oidc_guid_canonical']=all(v in text for v in ("$canonicalGuid='^[0-9A-Fa-f]{8}-",'$_ -notmatch $canonicalGuid'))
 checks['azure_signing_endpoint_strict_origin']=all(v in text for v in ('$uri.IsDefaultPort','-not $uri.UserInfo',"$uri.AbsolutePath -eq '/'",'-not $uri.Query','-not $uri.Fragment'))
 checks['azure_signing_host_exact_pattern']=all(v in text for v in ('$signingHostPattern=',"$uri.Host -match $signingHostPattern",'\\.codesigning\\.azure\\.net$'))
 checks['azure_location_bounded']= "RELEASE_LOCATION -match '^[a-z][a-z0-9]{1,31}$'" in text
 checks['azure_signing_names_no_edge_hyphen']="(?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?" in text
 checks['azure_artifact_signing']=all(v in text for v in ('id-token: write','azure/login@935127ca5bb3c4b02c9c2c10060028383878f33f','azure/artifact-signing-action@c0ae2c1d0c1847ab81ac0ab8521bee597cfedd30','timestamp.acs.microsoft.com','AZURE_ARTIFACT_SIGNING_ENDPOINT','AZURE_ARTIFACT_SIGNING_ACCOUNT','AZURE_ARTIFACT_SIGNING_PROFILE')) and 'Import-PfxCertificate' not in text and 'WINDOWS_CERTIFICATE_PASSWORD' not in text
 checks['gate5_artifact_signing_blockers']=all(f'steps.{step}.outcome' in text for step in ('gate5_azure_config','gate5_azure_login','gate5_build','gate5_sign_executable','gate5_bundle','gate5_sign_installers','gate5_release_cdp','gate5_authenticode','gate5_source'))
 checks['matched_chromium_baseline']=all(v in text for v in ('Microsoft\\Edge\\Application\\msedge.exe','--chromium-executable','Installed Chromium/Edge executable matching WebView2 was not found','chromium-baseline-executable.json','Get-AuthenticodeSignature','Microsoft Corporation'))
 checks['gate1_prerequisite_blockers']=all(f'steps.{step}.outcome' in text for step in ('gate1_webview_inventory','gate1_static','gate1_build_copy','gate1_assets','gate1_profile','gate1_dependencies','gate1_runtime'))
 checks['no_continue_on_error']='continue-on-error' not in text
 passed=not errors and all(checks.values())
 report={'passed':passed,'workflow':str(a.workflow),'sha256':hashlib.sha256(a.workflow.read_bytes()).hexdigest(),'validator_sha256':hashlib.sha256(Path(__file__).read_bytes()).hexdigest(),'step_count':len(steps),'checks':checks,'errors':errors}
 a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps({'passed':passed,'checks':len(checks),'failed':sum(not v for v in checks.values()),'errors':errors}));return 0 if passed else 1
if __name__=='__main__':raise SystemExit(main())
