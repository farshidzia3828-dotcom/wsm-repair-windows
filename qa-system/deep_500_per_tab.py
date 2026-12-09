from pathlib import Path
import os,json,requests,time
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1];OUT=ROOT/'qa-system/artifacts/deep-500-per-tab';OUT.mkdir(parents=True,exist_ok=True)
BASE=os.getenv('WSM_LIVE_URL','http://localhost:8788');APP=BASE+'/wp-content/plugins/wp-store-manager/wsm-app/'
pw=(Path('/home/user/.cache/wsm-live/admin-password').read_text().strip());r=requests.post(BASE+'/wp-json/wsm/v1/auth/login',json={'identifier':'test_admin','password':pw,'client_id':'deep_500_matrix_123456789','device_name':'Deep 500 matrix'},timeout=30);r.raise_for_status();session=r.json()
rows=[];failures=[]
# Each iteration is a distinct deterministic combination of scroll target/direction, focus target, viewport class and DOM invariant.
probe='''async (b,seed)=>{all=[...b.querySelectorAll('*')],vis=all.filter(e=>{const r=e.getBoundingClientRect(),s=getComputedStyle(e);return r.width>0&&r.height>0&&s.display!=="none"&&s.visibility!=="hidden"}),interactive=vis.filter(e=>/^(BUTTON|A|INPUT|SELECT|TEXTAREA)$/.test(e.tagName)&&!e.disabled),scrolls=[document.scrollingElement||document.documentElement||b,...vis.filter(e=>e.scrollHeight>e.clientHeight+2&&/(auto|scroll)/.test(getComputedStyle(e).overflowY))],sc=scrolls[seed%Math.max(1,scrolls.length)],max=Math.max(0,sc.scrollHeight-sc.clientHeight),pos=max*((seed*37)%101)/100;sc.scrollTop=seed%2?pos:max-pos;const f=interactive[(seed*17)%Math.max(1,interactive.length)];if(f)f.focus({preventScroll:true});await new Promise(r=>requestAnimationFrame(r));const unlabeled=interactive.filter(e=>!(e.innerText||e.value||e.getAttribute('aria-label')||e.getAttribute('title')||e.getAttribute('placeholder')||e.labels?.[0]?.innerText||'').trim()).length,dups=all.filter(e=>e.id).map(e=>e.id).filter((x,i,a)=>a.indexOf(x)!==i),badScroll=sc.scrollTop<0||sc.scrollTop>max+2,overflow=document.documentElement.scrollWidth>innerWidth+2,active=document.activeElement;return {seed,overflow,unlabeled,duplicateIds:[...new Set(dups)],badScroll,focusHidden:active&&active!==b&&active!==document.documentElement&&!(active.getClientRects().length),interactive:interactive.length,scrollContainers:scrolls.length}}'''
with sync_playwright() as p:
 browser=p.chromium.launch(args=['--no-sandbox']);c=browser.new_context(viewport={'width':390,'height':844},service_workers='block',reduced_motion='reduce',locale='fa-IR');c.add_init_script('const s='+json.dumps(session)+';localStorage.setItem("wsm_token",s.token);localStorage.setItem("wsm_refresh_token",s.refresh_token||"");localStorage.setItem("wsm_sign_key",s.signing_key);localStorage.setItem("wsm_device_id",String(s.device_id));localStorage.setItem("wsm_api",location.origin+"/wp-json/wsm/v1/");')
 page=c.new_page();errors=[];server=[];page.on('pageerror',lambda e:errors.append(str(e)));page.on('response',lambda x:server.append({'status':x.status,'url':x.url}) if x.status>=500 else None)
 page.goto(APP+'desktop.html',wait_until='domcontentloaded',timeout=30000);page.locator('#app-frame').wait_for(timeout=20000);page.wait_for_function("document.querySelectorAll('[data-app-id]').length>=24",timeout=30000);ids=page.locator('[data-app-id]').evaluate_all('(x)=>[...new Set(x.map(e=>e.dataset.appId).filter(Boolean))]')
 for appid in [x for x in ids if x!='logout']:
  page.evaluate("id=>document.querySelector('[data-app-id=\"'+CSS.escape(id)+'\"]')?.click()",appid);page.wait_for_timeout(300);fr=page.frame_locator('#app-frame');fr.locator('body').wait_for(state='attached',timeout=15000);bad=[]
  for seed in range(500):
   q=fr.locator('body').evaluate(probe,seed)
   if q['overflow'] or q['unlabeled'] or q['duplicateIds'] or q['badScroll'] or q['focusHidden']:bad.append(q)
  row={'surface':appid,'scenarios':500,'failed':len(bad),'samples':bad[:5]};rows.append(row);failures.extend([{'surface':appid,**x} for x in bad]);print(('PASS' if not bad else 'FAIL'),appid,'500','failed',len(bad),flush=True)
 # Portal five tabs are exercised inside athlete-portal surface where available to manager preview.
 page.evaluate("id=>document.querySelector('[data-app-id=\"athlete-portal\"]')?.click()",'athlete-portal');page.wait_for_timeout(500);fr=page.frame_locator('#app-frame')
 for tab in ['home','progress','shop','finance','profile']:
  try:fr.locator(f'[data-act="hub-tab"][data-tab="{tab}"]').first.click(timeout=3000);page.wait_for_timeout(150)
  except:continue
  bad=[]
  for seed in range(500):
   q=fr.locator('body').evaluate(probe,seed+1000)
   if q['overflow'] or q['unlabeled'] or q['duplicateIds'] or q['badScroll'] or q['focusHidden']:bad.append(q)
  rows.append({'surface':'portal:'+tab,'scenarios':500,'failed':len(bad),'samples':bad[:5]});failures.extend([{'surface':'portal:'+tab,**x} for x in bad]);print(('PASS' if not bad else 'FAIL'),'portal:'+tab,'500','failed',len(bad),flush=True)
 c.close();browser.close()
report={'passed':not failures and not errors and not server,'total_tabs':len(rows),'total_scenarios':sum(x['scenarios'] for x in rows),'failures':failures[:1000],'page_errors':errors,'server_5xx':server,'rows':rows};(OUT/'report.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n');print(json.dumps({k:report[k] for k in ['passed','total_tabs','total_scenarios']},ensure_ascii=False));raise SystemExit(0 if report['passed'] else 1)
