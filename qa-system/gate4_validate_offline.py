#!/usr/bin/env python3
"""Gate 4: require offline mock evidence and reject mock/security bypass leakage into production."""
import argparse,json,hashlib
from pathlib import Path
FORBIDDEN=("--disable-web-security","--allow-running-insecure-content","mock_api=true","mock_api=1","__wsm_mock_api__","playwright.route(","serviceworker/mock")
EXT={".html",".js",".mjs",".json",".rs",".toml"}
def strict_json(text):
 def pairs(items):
  out={}
  for k,v in items:
   if k in out:raise ValueError(f'duplicate JSON key: {k}')
   out[k]=v
  return out
 def constant(v):raise ValueError(f'non-finite JSON constant: {v}')
 return json.loads(text,object_pairs_hook=pairs,parse_constant=constant)
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--project',type=Path,required=True);ap.add_argument('--offline-report',type=Path,required=True);ap.add_argument('--output',type=Path,required=True);a=ap.parse_args()
 hits=[]
 for root in [a.project/'wsm-app/dist',a.project/'src-tauri']:
  for p in root.rglob('*') if root.exists() else []:
   if p.is_file() and p.suffix.lower() in EXT:
    text=p.read_text(encoding='utf-8-sig',errors='ignore').lower()
    for token in FORBIDDEN:
     if token in text:hits.append({'file':str(p.relative_to(a.project)),'token':token})
 offline=None;error=''
 try: offline=strict_json(a.offline_report.read_text(encoding='utf-8-sig'))
 except Exception as e:error=str(e)
 scenario=offline.get('scenario',{}) if isinstance(offline,dict) else {}
 offline_pass=bool(isinstance(offline,dict) and offline.get('passed') is True and offline.get('network_blocked') is True and int(offline.get('scenarios_passed',0))>=1 and int(offline.get('scenarios_failed',1))==0 and offline.get('mock_scope')=='Playwright routing only; production files unchanged' and scenario.get('passed') is True and len(scenario.get('api_mock_calls',[]))>0 and not scenario.get('page_errors'))
 report={'gate':4,'production_forbidden_hits':hits,'production_clean':not hits,'offline_report':str(a.offline_report),'offline_report_sha256':hashlib.sha256(a.offline_report.read_bytes()).hexdigest() if a.offline_report.exists() else None,'offline_evidence_valid':offline_pass,'offline_error':error}
 report['passed']=report['production_clean'] and offline_pass
 a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n',encoding='utf-8');print(json.dumps({'passed':report['passed'],'production_forbidden_hits':len(hits),'offline_evidence_valid':offline_pass}));return 0 if report['passed'] else 1
if __name__=='__main__':raise SystemExit(main())
