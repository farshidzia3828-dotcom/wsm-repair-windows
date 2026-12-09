#!/usr/bin/env python3
"""Cross-platform static Gate 1 audit for Tauri CSP, runtime, assets, and debug-only CDP."""
import argparse,base64,hashlib,json,re
from html.parser import HTMLParser
from pathlib import Path
class Scripts(HTMLParser):
 def __init__(self):super().__init__(convert_charrefs=False);self.active=False;self.external=False;self.buf=[];self.blocks=[];self.handlers=0
 def handle_starttag(self,t,a):
  self.handlers+=sum(1 for k,_ in a if k.lower().startswith('on'))
  if t=='script':self.active=True;self.external=bool(dict(a).get('src'));self.buf=[]
 def handle_data(self,d):
  if self.active and not self.external:self.buf.append(d)
 def handle_entityref(self,n):
  if self.active and not self.external:self.buf.append('&'+n+';')
 def handle_charref(self,n):
  if self.active and not self.external:self.buf.append('&#'+n+';')
 def handle_endtag(self,t):
  if t=='script' and self.active:
   if not self.external:
    s=''.join(self.buf)
    if s.strip():self.blocks.append(s)
   self.active=False
def directive(csp,name):
 m=re.search(r'(?:^|;)\s*'+re.escape(name)+r'\s+([^;]+)',csp);return m.group(1).strip() if m else ''
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--project',type=Path,required=True);ap.add_argument('--output',type=Path,required=True);a=ap.parse_args();cfg=json.loads((a.project/'src-tauri/tauri.conf.json').read_text(encoding='utf-8-sig'));sec=cfg['app']['security'];csp=sec.get('csp') or '';dev=sec.get('devCsp') or '';script=directive(csp,'script-src');connect=directive(csp,'connect-src');rust='\n'.join(p.read_text(encoding='utf-8-sig',errors='ignore') for p in (a.project/'src-tauri/src').rglob('*.rs'))
 blocks=[];handlers=0;docs=[]
 for name in ('index.html','desktop.html','connect.html'):
  p=a.project/'wsm-app/dist'/name;h=Scripts();h.feed(p.read_text(encoding='utf-8-sig'));blocks+=h.blocks;handlers+=h.handlers;docs.append({'path':str(p.relative_to(a.project)),'inline_scripts':len(h.blocks),'inline_handlers':h.handlers})
 required={"'sha256-"+base64.b64encode(hashlib.sha256(s.encode()).digest()).decode()+"'" for s in blocks};declared=set(re.findall(r"'sha256-[^']+'",script));build=json.dumps(cfg.get('build',{}));external=cfg.get('bundle',{}).get('externalBin') or []
 checks={
  'production_csp_non_null':bool(csp),'dev_csp_non_null':bool(dev),'production_excludes_9222':'9222' not in csp,'dev_includes_9222':'9222' in dev,
  'connect_src_present':bool(connect),'connect_src_no_broad_http_scheme':not bool(re.search(r'(^|\s)https?:($|\s)',connect)),
  'script_src_no_unsafe_inline':"'unsafe-inline'" not in script,'all_inline_script_hashes_declared':required<=declared,'no_inline_event_handlers':handlers==0,
  'runtime_allowed':cfg['bundle']['windows']['webviewInstallMode']['type'] in ('downloadBootstrapper','fixedRuntime'),
  'debug_cdp_guard':bool(re.search(r'#\s*\[cfg\(debug_assertions\)\]',rust) and '9222' in rust and '127.0.0.1' in rust),
  'no_missing_build_script_reference':not any(x in build and not (a.project/'scripts'/x).is_file() for x in ('build-frontend.mjs','prepare-sidecar.mjs')),
  'no_unresolved_external_bin':not external,
 }
 report={'gate':1,'phase':'static','passed':all(checks.values()),'checks':checks,'documents':docs,'inline_script_blocks':len(blocks),'required_unique_hashes':len(required),'declared_hashes':len(declared),'runtime':cfg['bundle']['windows']['webviewInstallMode'],'connect_src':connect}
 a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n',encoding='utf-8');print(json.dumps({'passed':report['passed'],'checks':len(checks),'failed':[k for k,v in checks.items() if not v]}));return 0 if report['passed'] else 1
if __name__=='__main__':raise SystemExit(main())
