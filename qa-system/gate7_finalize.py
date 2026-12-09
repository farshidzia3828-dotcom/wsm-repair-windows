#!/usr/bin/env python3
"""Generate Gate 7 and FINAL-REPORT.md; RELEASE READY only if Gates 0-6 passed."""
import argparse,json,hashlib,re,os,tempfile
from datetime import datetime
from pathlib import Path

def strict_json(text):
 def pairs(items):
  out={}
  for k,v in items:
   if k in out:raise ValueError(f'duplicate JSON key: {k}')
   out[k]=v
  return out
 def constant(value):raise ValueError(f'non-finite JSON constant: {value}')
 return json.loads(text,object_pairs_hook=pairs,parse_constant=constant)

def atomic_write(path,text):
 fd,tmp=tempfile.mkstemp(prefix='.'+path.name+'.',suffix='.tmp',dir=path.parent)
 try:
  with os.fdopen(fd,'w',encoding='utf-8',newline='\n') as f:f.write(text);f.flush();os.fsync(f.fileno())
  os.replace(tmp,path)
  try:
   dfd=os.open(path.parent,os.O_RDONLY);os.fsync(dfd);os.close(dfd)
  except OSError:pass
 finally:
  try:os.unlink(tmp)
  except FileNotFoundError:pass

def schema_ok(n,d,root):
 def evidence(ref):
  if not ref:return False
  p=Path(ref);p=p if p.is_absolute() else root/p
  try:p.resolve().relative_to(root.resolve())
  except (ValueError,OSError):return False
  return p.is_file() and not p.is_symlink()
 def load(ref):
  if not evidence(ref):return None
  p=Path(ref);p=p if p.is_absolute() else root/p
  try:return strict_json(p.read_text(encoding='utf-8-sig'))
  except Exception:return None
 def valid_sha(value):return len(str(value or ''))==64 and all(c in '0123456789abcdef' for c in str(value).lower())
 def render_env_ok(env):
  if not (isinstance(env,dict) and all(isinstance(env.get(k),str) and env.get(k) for k in ('body_font_family','body_font_size','body_font_weight','direction','color_scheme'))):return False
  fonts=env.get('fonts');first=env['body_font_family'].split(',',1)[0].strip().strip("'\"").casefold()
  return isinstance(fonts,list) and bool(fonts) and all(isinstance(f,dict) and set(f)=={'family','style','weight','status'} and all(isinstance(f.get(k),str) and f.get(k) for k in ('family','style','weight')) and f.get('status')=='loaded' for f in fonts) and any(f['family'].strip().strip("'\"").casefold()==first for f in fonts)
 def render_readiness_ok(value):
  return isinstance(value,dict) and set(value)=={'resource_wait_timed_out','storage_stable','motion_policy'} and value.get('resource_wait_timed_out') is False and value.get('storage_stable') is True and value.get('motion_policy')=='animations-and-transitions-disabled'
 def render_stability_ok(value):
  keys={'body_width','body_height','scroll_width','scroll_height'}
  return isinstance(value,dict) and set(value)=={'stable','pending_images','first','second','repeat_screenshot_identical'} and value.get('stable') is True and value.get('repeat_screenshot_identical') is True and value.get('pending_images')==0 and isinstance(value.get('first'),dict) and isinstance(value.get('second'),dict) and set(value['first'])==set(value['second'])==keys and value['first']==value['second'] and all(isinstance(v,(int,float)) and not isinstance(v,bool) and v>=0 for v in value['first'].values())
 def gate0(x):
  ref=x.get('manifest')
  if not evidence(ref) or not valid_sha(x.get('aggregate_sha256')):return False
  p=Path(ref);p=p if p.is_absolute() else root/p
  lines=[line for line in p.read_text(encoding='utf-8-sig').splitlines() if line.strip()]
  return int(x.get('files',0))==len(lines)>0 and hashlib.sha256(p.read_bytes()).hexdigest()==str(x.get('aggregate_sha256')).lower()
 def file_hash(path,expected):
  p=Path(path);p=p if p.is_absolute() else root/p
  try:p.resolve().relative_to(root.resolve())
  except (ValueError,OSError):return False
  return p.is_file() and not p.is_symlink() and valid_sha(expected) and hashlib.sha256(p.read_bytes()).hexdigest()==str(expected).lower()
 def scenario_contract(x,rows):
  d=load(x.get('scenario_manifest'));contract=load('gate23-scenario-contract.json');keys=[s.get('key') for s in d.get('scenarios',[])] if isinstance(d,dict) else []
  p=Path(x.get('scenario_manifest',''));p=p if p.is_absolute() else root/p;actual=hashlib.sha256(p.read_bytes()).hexdigest() if evidence(x.get('scenario_manifest')) else ''
  return isinstance(contract,dict) and contract.get('passed') is True and contract.get('rows')==125 and contract.get('viewports')==5 and not contract.get('errors') and contract.get('sha256')==actual and len(keys)==125 and len(set(keys))==125 and set(keys)=={r.get('pair') for r in rows} and valid_sha(x.get('scenario_manifest_sha256')) and actual==str(x.get('scenario_manifest_sha256')).lower()
 def pair_summary(x,rows):return x.get('expected_pairs')==125 and x.get('actual_pair_names')==125 and x.get('passed_pairs')==125 and x.get('failed_pairs')==0 and len(rows)==125 and len({r.get('pair') for r in rows})==125 and None not in {r.get('pair') for r in rows} and scenario_contract(x,rows)
 def visual_pairs(x):
  rows=x.get('pairs',[]);manifest=load(x.get('scenario_manifest'));shapes={s.get('key'):[s.get('height'),s.get('width'),3] for s in manifest.get('scenarios',[])} if isinstance(manifest,dict) else {}
  return pair_summary(x,rows) and len({r.get('chromium') for r in rows})==125 and len({r.get('webview2') for r in rows})==125 and all(r.get('passed') is True and float(r.get('ssim',-1))>=0.995 and float(r.get('diff_percent',101))<=0.1 and r.get('chromium_shape')==r.get('webview2_shape')==r.get('expected_shape')==shapes.get(r.get('pair')) and file_hash(r.get('chromium',''),r.get('chromium_sha256')) and file_hash(r.get('webview2',''),r.get('webview2_sha256')) for r in rows)
 def interaction_pairs(x):
  rows=x.get('pairs',[]);required={'scenario','dom','api','console','storage'};manifest=load(x.get('scenario_manifest'));scenarios={s.get('key'):s for s in manifest.get('scenarios',[])} if isinstance(manifest,dict) else {}
  def valid(r):
   left,right=load(r.get('chromium')),load(r.get('webview2'))
   def shape(d):
    if not (isinstance(d,dict) and set(d)==required and d.get('scenario')==r.get('pair')):return False
    dom,api,console,storage=d.get('dom'),d.get('api'),d.get('console'),d.get('storage')
    scenario=scenarios.get(r.get('pair'),{});env=dom.get('render_environment',{}) if isinstance(dom,dict) else {};dom_ok=isinstance(dom,dict) and dom.get('active_app_id')==scenario.get('app_id') and isinstance(dom.get('title'),str) and isinstance(dom.get('url_path'),str) and valid_sha(dom.get('html_sha256')) and dom.get('inner_width')==scenario.get('width') and dom.get('inner_height')==scenario.get('height') and isinstance(dom.get('device_pixel_ratio'),(int,float)) and dom.get('device_pixel_ratio')>0 and render_env_ok(env) and render_readiness_ok(dom.get('render_readiness')) and render_stability_ok(dom.get('render_stability'))
    api_ok=isinstance(api,list) and len(api)>0 and all(isinstance(v,dict) and set(v)=={'method','route','status'} and v.get('method') in {'GET','POST','PUT','PATCH','DELETE','OPTIONS','HEAD'} and isinstance(v.get('route'),str) and '://' not in v.get('route') and not any(secret in v.get('route').lower() for secret in ('token=','password=','secret=','key=')) and isinstance(v.get('status'),int) and 100<=v.get('status')<=599 for v in api)
    storage_ok=isinstance(storage,dict) and set(storage)=={'localStorage','indexedDB','serviceWorker'} and isinstance(storage.get('localStorage'),dict) and isinstance(storage.get('indexedDB'),(dict,list)) and isinstance(storage.get('serviceWorker'),dict)
    sensitive={'wsm_token','wsm_refresh','wsm_sign_key'};redacted=storage_ok and all(k not in storage['localStorage'] or storage['localStorage'][k]=='<redacted>' for k in sensitive)
    console_ok=isinstance(console,list) and all(isinstance(v,dict) and set(v)=={'type','text'} and isinstance(v.get('type'),str) and isinstance(v.get('text'),str) and v.get('type').lower() not in {'error','assert','pageerror','resourceerror'} for v in console)
    return dom_ok and api_ok and console_ok and storage_ok and redacted
   return r.get('passed') is True and r.get('types_and_scenario_valid')=={'chromium':True,'webview2':True} and set(r.get('fields',{}))==required and all(r.get('fields',{}).values()) and file_hash(r.get('chromium',''),r.get('chromium_sha256')) and file_hash(r.get('webview2',''),r.get('webview2_sha256')) and shape(left) and shape(right) and left==right
  return pair_summary(x,rows) and len({r.get('chromium') for r in rows})==125 and len({r.get('webview2') for r in rows})==125 and all(valid(r) for r in rows)
 def gate1(x):
  static,runtime,runtime_exe,version,cdp,assets,profile,toolchain,python_toolchain=(load(x.get(k)) for k in ('static','runtime','runtime_executable','cdp_version','playwright_cdp','packaged_assets','clean_profile','dependency_toolchain','python_toolchain'))
  asset_rows=assets.get('assets',[]) if isinstance(assets,dict) else [];font='wsm-app/dist/assets/Vazirmatn-Variable-BeciDpKm.woff2'
  asset_ok=isinstance(assets,dict) and set(assets)=={'passed','asset_count','assets'} and assets.get('passed') is True and isinstance(asset_rows,list) and assets.get('asset_count')==len(asset_rows)>0 and len({r.get('source') for r in asset_rows if isinstance(r,dict)})==len(asset_rows) and any(r.get('source')==font for r in asset_rows if isinstance(r,dict)) and all(isinstance(r,dict) and set(r)=={'source','packaged_path','source_sha256','packaged_sha256','bytes','identical'} and isinstance(r.get('source'),str) and (r.get('packaged_path')=='wsm-app/dist/wp-content/plugins/wp-store-manager/wsm-app/assets/'+r['source'].split('wsm-app/dist/assets/',1)[1] if r['source'].startswith('wsm-app/dist/assets/') else r.get('source')=='wsm-app/dist/icon-192.png' and r.get('packaged_path')=='wsm-app/dist/favicon.ico') and valid_sha(r.get('source_sha256')) and r.get('source_sha256')==r.get('packaged_sha256') and isinstance(r.get('bytes'),int) and r.get('bytes')>0 and r.get('identical') is True for r in asset_rows)
  expected_python_packages={'playwright':'1.57.0','Pillow':'11.3.0','scikit-image':'0.25.2','PyYAML':'6.0.3'}
  python_toolchain_ok=isinstance(python_toolchain,dict) and set(python_toolchain)=={'passed','python','implementation','pip','packages','expected_packages','pip_check_passed','pip_check_sha256','freeze_sha256','freeze_packages'} and python_toolchain.get('passed') is True and python_toolchain.get('implementation')=='CPython' and isinstance(python_toolchain.get('python'),str) and python_toolchain['python'].startswith('3.12.') and isinstance(python_toolchain.get('pip'),str) and python_toolchain.get('packages')==python_toolchain.get('expected_packages')==expected_python_packages and python_toolchain.get('pip_check_passed') is True and valid_sha(python_toolchain.get('pip_check_sha256')) and isinstance(python_toolchain.get('freeze_packages'),int) and python_toolchain.get('freeze_packages')>0 and file_hash(x.get('python_freeze',''),python_toolchain.get('freeze_sha256'))
  toolchain_ok=isinstance(toolchain,dict) and set(toolchain)=={'node','npm','rustc','cargo','package_lock_sha256','cargo_lock_sha256','npm_install_mode','cargo_locked'} and all(isinstance(toolchain.get(k),str) and toolchain.get(k) for k in ('node','npm','rustc','cargo')) and toolchain.get('npm_install_mode')=='package-lock-only then npm ci' and toolchain.get('cargo_locked') is True and file_hash(x.get('package_lock',''),toolchain.get('package_lock_sha256')) and file_hash(x.get('cargo_lock',''),toolchain.get('cargo_lock_sha256'))
  runtime_exe_ok=isinstance(runtime_exe,dict) and set(runtime_exe)=={'passed','parent_pid','process_id','product','file_version','signature','signer','sha256'} and runtime_exe.get('passed') is True and isinstance(runtime_exe.get('parent_pid'),int) and runtime_exe.get('parent_pid')>0 and isinstance(runtime_exe.get('process_id'),int) and runtime_exe.get('process_id')>0 and runtime_exe.get('parent_pid')!=runtime_exe.get('process_id') and isinstance(runtime_exe.get('product'),str) and 'WebView2' in runtime_exe.get('product') and isinstance(runtime_exe.get('file_version'),str) and runtime_exe.get('file_version') and runtime_exe.get('signature')=='Valid' and isinstance(runtime_exe.get('signer'),str) and 'Microsoft Corporation' in runtime_exe.get('signer') and valid_sha(runtime_exe.get('sha256'))
  cdp_browser=str(version.get('Browser') or version.get('browser') or '') if isinstance(version,dict) else '';cdp_major=re.search(r'(\d+)\.',cdp_browser);exe_major=re.match(r'(\d+)\.',str(runtime_exe.get('file_version',''))) if isinstance(runtime_exe,dict) else None;runtime_version_match=bool(cdp_major and exe_major and cdp_major.group(1)==exe_major.group(1))
  profile_ok=isinstance(profile,dict) and set(profile)=={'passed','environment_variable','profile_name','run_scoped','preexisting_removed','empty_after_create','populated_after_launch'} and profile.get('passed') is True and profile.get('environment_variable')=='WEBVIEW2_USER_DATA_FOLDER' and isinstance(profile.get('profile_name'),str) and profile['profile_name'].startswith('wsm-webview2-') and profile.get('run_scoped') is True and isinstance(profile.get('preexisting_removed'),bool) and profile.get('empty_after_create') is True and profile.get('populated_after_launch') is True
  return x.get('loopback_only') is True and asset_ok and profile_ok and toolchain_ok and python_toolchain_ok and runtime_exe_ok and runtime_version_match and isinstance(static,dict) and static.get('passed') is True and isinstance(runtime,dict) and runtime.get('found') is True and bool(runtime.get('runtimes')) and isinstance(version,dict) and bool(version.get('Browser') or version.get('browser')) and isinstance(cdp,dict) and cdp.get('passed') is True and cdp.get('connected') is True and cdp.get('pages',0)>0 and str(cdp.get('endpoint','')).startswith('http://127.0.0.1:9222')
 def clean_vms(x):
  rows=x.get('vms',[]);gate5=load('gate-5.json');g5=load(gate5.get('signatures')) if isinstance(gate5,dict) else None;nsis=[r for r in g5.get('artifacts',[]) if str(r.get('path','')).lower().endswith('setup.exe')] if isinstance(g5,dict) else []
  expected=str(nsis[0].get('sha256','')).lower() if len(nsis)==1 else '';required=('clean_vm','installer_signature_valid','install_passed','launch_passed','core_smoke_passed','uninstall_passed','residue_check_passed')
  def valid(v):
   d=load(v.get('path'));build=int(d.get('os_build')) if isinstance(d,dict) and str(d.get('os_build','')).isdigit() else -1;os=d.get('os') if isinstance(d,dict) else None;machine=str(d.get('machine_id','')) if isinstance(d,dict) else ''
   raw= isinstance(d,dict) and all(d.get(k) is True for k in required) and not d.get('errors') and str(d.get('installer_sha256','')).lower()==expected and os==v.get('reported_os') and str(d.get('os_build'))==str(v.get('os_build')) and machine==str(v.get('machine_id',''))
   return raw and v.get('passed') is True and file_hash(v.get('path',''),v.get('sha256')) and v.get('installer_matches_gate5') is True and str(v.get('installer_sha256','')).lower()==expected and ((10240<=build<22000) if os=='Windows 10' else build>=22000) and len(machine)==64 and all(c in '0123456789abcdef' for c in machine.lower())
  return valid_sha(expected) and x.get('independent_machine_ids') is True and len(rows)==2 and {v.get('reported_os') for v in rows}=={'Windows 10','Windows 11'} and all(valid(v) for v in rows) and len({v.get('machine_id') for v in rows})==2
 def offline(x):
  d=load(x.get('offline_report'));scenario=d.get('scenario',{}) if isinstance(d,dict) else {}
  return x.get('production_clean') is True and x.get('offline_evidence_valid') is True and isinstance(d,dict) and d.get('passed') is True and d.get('network_blocked') is True and d.get('scenarios_passed',0)>=1 and d.get('scenarios_failed')==0 and d.get('mock_scope')=='Playwright routing only; production files unchanged' and scenario.get('passed') is True and len(scenario.get('api_mock_calls',[]))>0 and not scenario.get('page_errors')
 def signed(x):
  d=load(x.get('signatures'));rows=d.get('artifacts',[]) if isinstance(d,dict) else []
  release=load(x.get('release_cdp'));source=load(x.get('source_diff'));certificate=load('signing-certificate.json');azure_config=load('azure-release-configuration.json');thumbs={r.get('thumbprint') for r in rows}
  release_clean=isinstance(release,dict) and release.get('marker_ascii_or_utf16') is False and not release.get('listeners_before') and not release.get('listeners_after')
  source_clean=isinstance(source,dict) and source.get('identical') is True and source.get('before_files')==source.get('after_files') and not source.get('added') and not source.get('removed') and not source.get('changed')
  try:
   not_before=datetime.fromisoformat(str(certificate.get('not_before','')).replace('Z','+00:00'));not_after=datetime.fromisoformat(str(certificate.get('not_after','')).replace('Z','+00:00'));dates_ok=not_before.tzinfo is not None and not_after.tzinfo is not None and not_before<not_after
  except Exception:dates_ok=False
  azure_config_ok=isinstance(azure_config,dict) and set(azure_config)=={'passed','oidc_guids_valid','signing_endpoint_valid','signing_names_valid','release_location_valid','client_image_urns_valid','windows10_image_valid','windows11_image_valid','image_versions_pinned'} and all(azure_config.get(k) is True for k in azure_config)
  certificate_ok=isinstance(certificate,dict) and set(certificate)=={'provider','subject','thumbprint','not_before','not_after','timestamp_present'} and dates_ok and certificate.get('provider')=='Azure Artifact Signing' and isinstance(certificate.get('subject'),str) and certificate.get('subject') and isinstance(certificate.get('thumbprint'),str) and len(certificate.get('thumbprint'))==40 and all(c in '0123456789abcdef' for c in certificate.get('thumbprint').lower()) and certificate.get('timestamp_present') is True and certificate.get('thumbprint') in thumbs
  return x.get('source_byte_identical') is True and source_clean and release_clean and azure_config_ok and certificate_ok and len(rows)==3 and all(r.get('signature')=='Valid' and r.get('timestamp_present') is True and r.get('sha256') for r in rows) and len(thumbs)==1 and None not in thumbs
 checks={
  0: gate0,
  1: gate1,
  2: visual_pairs,
  3: interaction_pairs,
  4: offline,
  5: signed,
  6: clean_vms,
 }
 try:return bool(checks[n](d))
 except Exception:return False

def main():
 ap=argparse.ArgumentParser();ap.add_argument('--evidence',type=Path,required=True);ap.add_argument('--allow-synthetic-selftest',action='store_true',help=argparse.SUPPRESS);a=ap.parse_args(); rows=[]
 if not a.evidence.is_dir() or a.evidence.is_symlink():raise SystemExit('evidence root must be a real directory, not a symlink')
 for name in ('gate-7.json','FINAL-REPORT.md','BLOCKED-7.md'):
  if (a.evidence/name).is_symlink():raise SystemExit(f'refusing symlink output: {name}')
 for n in range(7):
  p=a.evidence/f'gate-{n}.json';regular=p.is_file() and not p.is_symlink();row={'gate':n,'path':str(p),'exists':regular,'passed':False}
  if regular:
   try:
    d=strict_json(p.read_text(encoding='utf-8-sig'))
    declared_gate=d.get('gate')
    schema=schema_ok(n,d,a.evidence)
    row.update({'declared_gate':declared_gate,'gate_number_matches':declared_gate==n,'schema_valid':schema,'passed':d.get('passed') is True and declared_gate==n and schema,'sha256':hashlib.sha256(p.read_bytes()).hexdigest()})
   except Exception as e:row['error']=str(e)
  rows.append(row)
 engineering_path=a.evidence/'engineering-readiness.json';engineering_ok=False;workflow_hash=''
 try:
  engineering=strict_json(engineering_path.read_text(encoding='utf-8-sig'));workflow_contract=strict_json((a.evidence/'workflow-contract-audit.json').read_text(encoding='utf-8-sig'));workflow_readiness=strict_json((a.evidence/'workflow-readiness.json').read_text(encoding='utf-8-sig'));workflow_hash=str(engineering.get('workflow_sha256',''));project=Path(__file__).resolve().parents[1];required=engineering.get('required_files',[]);required_hashes=engineering.get('required_file_sha256',{});required_bound=isinstance(required,list) and isinstance(required_hashes,dict) and set(required)==set(required_hashes) and len(required)>=17 and all(isinstance(rel,str) and (project/rel).is_file() and not (project/rel).is_symlink() and hashlib.sha256((project/rel).read_bytes()).hexdigest()==required_hashes.get(rel) for rel in required);validator_bound=workflow_contract.get('validator_sha256')==workflow_readiness.get('validator_sha256')==required_hashes.get('qa-system/validate_final_gate_workflow.py')
  engineering_ok=engineering_path.is_file() and not engineering_path.is_symlink() and not (a.evidence/'workflow-contract-audit.json').is_symlink() and not (a.evidence/'workflow-readiness.json').is_symlink() and required_bound and validator_bound and engineering.get('passed') is True and engineering.get('release_ready') is False and engineering.get('verdict')=='ENGINEERING READY — EXTERNAL WINDOWS/AZURE EXECUTION REQUIRED' and isinstance(engineering.get('checks'),dict) and len(engineering['checks'])>=7 and all(v is True for v in engineering['checks'].values()) and len(workflow_hash)==64 and workflow_contract.get('passed') is True and workflow_readiness.get('passed') is True and workflow_contract.get('sha256')==workflow_readiness.get('sha256')==workflow_hash
 except Exception:engineering={}
 provisioning_path=a.evidence/'azure-vm-provisioning.json';provisioning_ok=False
 try:
  provisioning=strict_json(provisioning_path.read_text(encoding='utf-8-sig'));vms=provisioning.get('vms',[]);required={'os','image_urn','resource_id_sha256','provisioning_state','trusted_launch','no_public_ip'}
  provisioning_ok=provisioning_path.is_file() and not provisioning_path.is_symlink() and set(provisioning)=={'passed','location','resource_group','storage_public_access','cleanup_verified','vms'} and provisioning.get('passed') is True and isinstance(provisioning.get('location'),str) and provisioning.get('location') and isinstance(provisioning.get('resource_group'),str) and provisioning['resource_group'].startswith('wsm-release-') and provisioning.get('storage_public_access') is False and provisioning.get('cleanup_verified') is True and isinstance(vms,list) and len(vms)==2 and {v.get('os') for v in vms if isinstance(v,dict)}=={'Windows 10','Windows 11'} and len({v.get('resource_id_sha256') for v in vms if isinstance(v,dict)})==2 and all(isinstance(v,dict) and set(v)==required and isinstance(v.get('image_urn'),str) and v['image_urn'].startswith('MicrosoftWindowsDesktop:Windows-') and not v['image_urn'].lower().endswith(':latest') and len(str(v.get('resource_id_sha256','')))==64 and all(c in '0123456789abcdef' for c in str(v.get('resource_id_sha256','')).lower()) and v.get('provisioning_state')=='Succeeded' and v.get('trusted_launch') is True and v.get('no_public_ip') is True for v in vms)
 except Exception:provisioning={}
 azure_contract_path=a.evidence/'azure-clean-vm-contract.json';azure_contract_ok=False
 try:
  azure_contract=strict_json(azure_contract_path.read_text(encoding='utf-8-sig'));azure_contract_ok=azure_contract_path.is_file() and not azure_contract_path.is_symlink() and set(azure_contract)=={'passed','script','script_sha256','validator_sha256','workflow_sha256','checks','failed'} and azure_contract.get('passed') is True and azure_contract.get('workflow_sha256')==workflow_hash and azure_contract.get('script_sha256')==required_hashes.get('qa-system/run_azure_clean_vm_gate.ps1') and azure_contract.get('validator_sha256')==required_hashes.get('qa-system/validate_azure_clean_vm_orchestrator.py') and len(str(azure_contract.get('script_sha256','')))==64 and all(c in '0123456789abcdef' for c in str(azure_contract.get('script_sha256','')).lower()) and len(str(azure_contract.get('workflow_sha256','')))==64 and all(c in '0123456789abcdef' for c in str(azure_contract.get('workflow_sha256','')).lower()) and isinstance(azure_contract.get('checks'),dict) and len(azure_contract['checks'])>=24 and all(v is True for v in azure_contract['checks'].values()) and azure_contract.get('failed')==[]
 except Exception:azure_contract={}
 baseline_path=a.evidence/'chromium-baseline-executable.json';baseline_ok=False
 try:
  baseline=strict_json(baseline_path.read_text(encoding='utf-8-sig'));baseline_ok=baseline_path.is_file() and not baseline_path.is_symlink() and set(baseline)=={'passed','role','product','file_version','signature','signer','sha256'} and baseline.get('passed') is True and baseline.get('role')=='Chromium baseline' and isinstance(baseline.get('product'),str) and baseline.get('product') and isinstance(baseline.get('file_version'),str) and baseline.get('file_version') and baseline.get('signature')=='Valid' and isinstance(baseline.get('signer'),str) and 'Microsoft Corporation' in baseline.get('signer') and len(str(baseline.get('sha256','')))==64 and all(c in '0123456789abcdef' for c in str(baseline.get('sha256','')).lower())
 except Exception:baseline={}
 runtime_path=a.evidence/'gate23-runtime-environment.json';runtime_ok=False
 try:
  runtime=strict_json(runtime_path.read_text(encoding='utf-8-sig'));cr=runtime.get('chromium',{});wv=runtime.get('webview2',{});ident=runtime.get('identity_checks',{});fields={'user_agent','platform','language','color_depth','pixel_depth','device_pixel_ratio','hardware_concurrency','reduced_motion','gpu_vendor','gpu_renderer','browser_version'}
  runtime_ok=runtime_path.is_file() and not runtime_path.is_symlink() and set(runtime)=={'passed','mode','cdp_endpoint','chromium','webview2','identity_checks'} and runtime.get('passed') is True and runtime.get('mode')=='release' and runtime.get('cdp_endpoint')=='http://127.0.0.1:9222' and set(cr)==set(wv)==fields and all(isinstance(cr.get(k),str) and cr.get(k) for k in ('user_agent','platform','language','browser_version')) and all(isinstance(wv.get(k),str) and wv.get(k) for k in ('user_agent','platform','language','browser_version')) and ident=={'windows_chromium':True,'windows_webview2_edge':True,'browser_major_match':True} and cr['browser_version'].split('.',1)[0]==wv['browser_version'].split('.',1)[0] and all(isinstance(v.get(k),int) and not isinstance(v.get(k),bool) and v.get(k)>0 for v in (cr,wv) for k in ('color_depth','pixel_depth','hardware_concurrency')) and all(isinstance(v.get('device_pixel_ratio'),(int,float)) and not isinstance(v.get('device_pixel_ratio'),bool) and v.get('device_pixel_ratio')>0 and isinstance(v.get('reduced_motion'),bool) and isinstance(v.get('gpu_vendor'),str) and isinstance(v.get('gpu_renderer'),str) for v in (cr,wv)) and 'Windows' in cr['user_agent'] and 'Windows' in wv['user_agent'] and 'Edg/' in wv['user_agent']
 except Exception:runtime={}
 secret_path=a.evidence/'evidence-secret-scan.json';secret_ok=False
 try:
  secret=strict_json(secret_path.read_text(encoding='utf-8-sig'));secret_ok=secret_path.is_file() and not secret_path.is_symlink() and secret.get('passed') is True and secret.get('files_with_findings')==0 and not secret.get('findings')
 except Exception:secret={}
 prior_blockers=sorted(p.name for p in a.evidence.glob('BLOCKED-[0-6].md') if p.is_file() or p.is_symlink());synthetic=(a.evidence/'SYNTHETIC-ONLY').exists()
 ready=all(r['exists'] and r['passed'] for r in rows) and (not synthetic or a.allow_synthetic_selftest) and secret_ok and runtime_ok and baseline_ok and provisioning_ok and azure_contract_ok and engineering_ok and not prior_blockers
 g={'gate':7,'passed':ready,'verdict':'RELEASE READY' if ready else 'RELEASE BLOCKED','credential_scan_passed':secret_ok,'runtime_identity_passed':runtime_ok,'chromium_baseline_trusted':baseline_ok,'azure_vm_provisioning_passed':provisioning_ok,'azure_clean_vm_contract_passed':azure_contract_ok,'engineering_readiness_passed':engineering_ok,'synthetic_fixture':synthetic,'blockers_present':prior_blockers,'gates':rows}
 atomic_write(a.evidence/'gate-7.json',json.dumps(g,ensure_ascii=False,indent=2)+'\n')
 blocker=a.evidence/'BLOCKED-7.md'
 if ready:blocker.unlink(missing_ok=True)
 else:
  failed_gates=[str(r['gate']) for r in rows if not (r['exists'] and r['passed'])];failed_controls=[name for name,passed in [('credential scan',secret_ok),('runtime identity',runtime_ok),('trusted Chromium baseline',baseline_ok),('Azure VM provisioning',provisioning_ok),('Azure orchestration contract',azure_contract_ok),('engineering readiness',engineering_ok),('synthetic fixture prohibited',not synthetic or a.allow_synthetic_selftest)] if not passed]
  atomic_write(blocker,'# RELEASE BLOCKED — Gate 7\n\nFailed or missing gates: '+(', '.join(failed_gates) if failed_gates else 'none')+'\n\nFailed or missing release-wide controls: '+(', '.join(failed_controls) if failed_controls else 'none')+'\n\nPre-existing blockers: '+(', '.join(prior_blockers) if prior_blockers else 'none')+'\n')
 lines=['# FINAL RELEASE REPORT','',f"## Verdict: {g['verdict']}",'','| Gate | Evidence | Result |','|---:|---|---|']
 for r in rows:lines.append(f"| {r['gate']} | `gate-{r['gate']}.json` | {'PASS' if r['passed'] else 'FAIL/MISSING'} |")
 controls=[('Credential scan',secret_ok),('Runtime identity',runtime_ok),('Trusted Chromium baseline',baseline_ok),('Azure VM provisioning',provisioning_ok),('Azure orchestration contract',azure_contract_ok),('Engineering readiness',engineering_ok),('Production evidence or explicit self-test authorization',not synthetic or a.allow_synthetic_selftest)]
 lines += ['','## Release-wide controls','','| Control | Result |','|---|---|']
 for name,passed in controls:lines.append(f"| {name} | {'PASS' if passed else 'FAIL/MISSING'} |")
 lines += ['','`RELEASE READY` is emitted only when every Gate 0–6 JSON artifact exists, parses, declares the matching gate number, satisfies its gate-specific schema, contains `"passed": true`, and every release-wide control above passes.','']
 atomic_write(a.evidence/'FINAL-REPORT.md','\n'.join(lines)+'\n');print(g['verdict']);return 0 if ready else 1
if __name__=='__main__':raise SystemExit(main())
