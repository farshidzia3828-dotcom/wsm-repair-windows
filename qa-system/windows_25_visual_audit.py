from pathlib import Path
from urllib.parse import unquote,urlsplit
import json,mimetypes,runpy,os
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1];APP=ROOT/'source68/wp-store-manager/wsm-app';WIDTH=int(os.getenv('WSM_WINDOWS_WIDTH','1366'));HEIGHT=int(os.getenv('WSM_WINDOWS_HEIGHT','768'));OUT=ROOT/f'qa-system/artifacts/windows-25-tabs-{WIDTH}x{HEIGHT}';OUT.mkdir(parents=True,exist_ok=True)
fixture=runpy.run_path(str(ROOT/'tests/test_buffet_header_e2e.py'));Backend=fixture['Backend'];INIT=fixture['INIT']
class VisualBackend(Backend):
 def route(self,r):
  endpoint=urlsplit(r.request.url).path.split('/wsm/v1/')[-1]
  if endpoint=='me':
   self.calls.append((r.request.method,endpoint));r.fulfill(json={'user_id':1,'id':1,'display_name':'مدیر آزمایش','permissions':['manage_options','club.members.view','club.members.manage','club.settings.manage','club.directory.manage','club.directory.view','club.phonebook.manage','club.phonebook.view','club.sms.manage','club.finance.manage','club.reports.view','club.staff.view','club.staff.manage','club.payroll.view','club.payroll.manage','club.payroll.mark_paid','users.view','users.manage','devices.view','devices.manage','club.hardware.view','club.hardware.manage','club.bridge','bridge.pair','bridge.devices.manage','bridge.attendance.sync','bridge.accesslist.sync'],'is_super_admin':True,'is_admin':True,'roles':['administrator'],'device_id':7});return
  return super().route(r)
rows=[]
def route(api,r):
 path=unquote(urlsplit(r.request.url).path)
 if '/wp-json/wsm/v1/' in path:return api.route(r)
 for prefix in ['/wp-content/plugins/wp-store-manager/wsm-app/','/wsm-app/']:
  if path.startswith(prefix):path=path[len(prefix):];break
 p=APP/path.lstrip('/')
 if not p.is_file():return r.fulfill(status=404,body='')
 return r.fulfill(content_type=mimetypes.guess_type(p.name)[0] or 'application/octet-stream',body=p.read_bytes())
with sync_playwright() as pw:
 b=pw.chromium.launch(args=['--no-sandbox'])
 discovered=None
 for n in range(25):
  api=VisualBackend();c=b.new_context(viewport={'width':WIDTH,'height':HEIGHT},service_workers='block',reduced_motion='reduce',locale='fa-IR',user_agent='Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0.0.0 Safari/537.36');c.add_init_script(INIT+"localStorage.setItem('wsm_refresh','header-test-refresh');localStorage.setItem('wsm_store','visual-store');localStorage.removeItem('wsm_pending_login');");c.route('**/*',lambda r:route(api,r));p=c.new_page();errors=[];p.on('pageerror',lambda e:errors.append(str(e)));p.goto('https://windows-app.test/wp-content/plugins/wp-store-manager/wsm-app/desktop.html',wait_until='domcontentloaded');p.wait_for_function("document.querySelectorAll('[data-app-id]').length>=24");f=next(x for x in p.frames if x!=p.main_frame);f.wait_for_load_state('domcontentloaded');f.evaluate("()=>parent.postMessage({type:'WSM_APP_PERMISSIONS',authenticated:true,loaded:true,is_super_admin:true,permissions:['manage_options']},location.origin)");p.wait_for_function("document.querySelectorAll('[data-app-id]').length>=26");
  if discovered is None:discovered=[x for x in p.locator('[data-app-id]').evaluate_all('(x)=>x.map(e=>e.dataset.appId)') if x!='logout'];assert len(discovered)==25,discovered
  appid=discovered[n];button=p.locator(f'[data-app-id="{appid}"]');label=button.locator('.nav-label').inner_text().strip();target=p
  if appid in ['pos','attendance']:
   with p.expect_popup() as pop:button.evaluate('(b)=>b.click()')
   target=pop.value;target.wait_for_load_state('domcontentloaded');target.wait_for_timeout(250)
  else:
   button.evaluate('(b)=>b.click()');
   try:p.wait_for_function('(label)=>document.querySelector("#page-title")?.textContent.trim()===label',arg=label,timeout=3000)
   except Exception:pass
   p.wait_for_timeout(250)
  shell=p.evaluate('''()=>{const ids=[...document.querySelectorAll('[id]')].map(x=>x.id);const s=document.querySelector('#sidebar')?.getBoundingClientRect(),m=document.querySelector('#main')?.getBoundingClientRect();return{overflow:document.documentElement.scrollWidth>innerWidth+2,duplicates:[...new Set(ids.filter((x,i)=>ids.indexOf(x)!==i))],title:document.querySelector('#page-title')?.textContent.trim(),overlap:!!(s&&m&&s.right>m.left+2&&s.left<m.right-2)}}''')
  child=target.evaluate('''()=>{const all=[...document.querySelectorAll('button,a,input,select,textarea,[tabindex]:not([tabindex="-1"])')].filter(x=>x.offsetParent!==null&&!x.disabled);const small=all.filter(x=>{const r=x.getBoundingClientRect();if(x.tagName==='A'&&x.closest('p,li')&&getComputedStyle(x).display==='inline')return false;return r.width<24||r.height<24});const focusRisks=[];for(const x of all.slice(0,120)){x.focus({preventScroll:false});const r=x.getBoundingClientRect(),cx=Math.max(0,Math.min(innerWidth-1,r.left+r.width/2)),cy=Math.max(0,Math.min(innerHeight-1,r.top+r.height/2)),hit=(x.getRootNode().elementFromPoint?x.getRootNode():document).elementFromPoint(cx,cy);if(r.bottom<=0||r.top>=innerHeight||r.right<=0||r.left>=innerWidth||(!(x.getRootNode() instanceof ShadowRoot)&&!(hit===x||x.contains(hit)||hit?.contains?.(x)||hit?.classList?.contains('wsm-club-host'))))focusRisks.push({control:(x.getAttribute('aria-label')||x.innerText||x.name||x.id||x.tagName).trim().slice(0,80),hit:(hit?.getAttribute?.('aria-label')||hit?.innerText||hit?.id||hit?.className||hit?.tagName||'').toString().trim().slice(0,120),tag:hit?.tagName||'',root:x.getRootNode() instanceof ShadowRoot?'shadow':'document'})}return{overflow:document.documentElement.scrollWidth>innerWidth+2,unlabeled:all.filter(x=>!(x.innerText||x.value||x.getAttribute('aria-label')||x.title||x.placeholder||x.labels?.[0]?.innerText||'').trim()).length,smallTargets:small.length,smallSamples:small.slice(0,5).map(x=>{const r=x.getBoundingClientRect();return{label:(x.getAttribute('aria-label')||x.innerText||x.name||x.id||x.tagName).trim().slice(0,50),w:Math.round(r.width),h:Math.round(r.height)}}),focusObscured:focusRisks.length,focusSamples:focusRisks.slice(0,5),visibleRed:[...document.querySelectorAll('[role=alert],.is-error,.error')].filter(x=>x.offsetParent!==null&&x.textContent.trim()).map(x=>x.textContent.trim()).slice(0,5)}}''')
  passed=not shell['overflow'] and not shell['duplicates'] and not shell['overlap'] and (appid in ['pos','attendance'] or shell['title']==label) and not child['overflow'] and child['unlabeled']==0 and child['smallTargets']==0 and child['focusObscured']==0 and not errors
  file=f'{n+1:02d}-{appid}.jpg';target.screenshot(path=str(OUT/file),type='jpeg',quality=60,full_page=False);rows.append({'number':n+1,'id':appid,'label':label,'file':file,'passed':passed,'shell':shell,'child':child,'page_errors':errors,'api_calls':len(api.calls)});print('PASS' if passed else 'FAIL',n+1,appid,flush=True)
  if target is not p:target.close()
  c.close()
 b.close()
report={'version':'2.3.0.184','platform':'Windows 11 UA / Chromium','viewport':f'{WIDTH}x{HEIGHT}','total':len(rows),'passed':sum(x['passed'] for x in rows),'failed':sum(not x['passed'] for x in rows),'rows':rows};(OUT/'report.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n');print(json.dumps({k:report[k] for k in ['total','passed','failed']},ensure_ascii=False));raise SystemExit(0 if report['failed']==0 else 1)
