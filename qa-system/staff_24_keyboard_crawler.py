from pathlib import Path
import json,requests
from playwright.sync_api import sync_playwright
BASE='http://localhost:8788';APP=BASE+'/wp-content/plugins/wp-store-manager/wsm-app/';CACHE=Path('/home/user/.cache/wsm-live');OUT=Path('/home/user/wsm-repair/qa-system/artifacts/staff-keyboard');OUT.mkdir(parents=True,exist_ok=True)
r=requests.post(BASE+'/wp-json/wsm/v1/auth/login',json={'identifier':'test_admin','password':(CACHE/'admin-password').read_text().strip(),'client_id':'keyboard_crawler_123456789','device_name':'Keyboard QA'},timeout=30);r.raise_for_status();s=r.json();rows=[]
with sync_playwright() as pw:
 b=pw.chromium.launch(args=['--no-sandbox'])
 for name,w,h in [('mobile',390,844),('desktop',1366,768)]:
  c=b.new_context(viewport={'width':w,'height':h},service_workers='block',reduced_motion='reduce');c.add_init_script('const s='+json.dumps(s)+';if(/^https?:$/.test(location.protocol)){localStorage.setItem("wsm_token",s.token);localStorage.setItem("wsm_sign_key",s.signing_key);localStorage.setItem("wsm_device_id",String(s.device_id));localStorage.setItem("wsm_api",location.origin+"/wp-json/wsm/v1/")}')
  p=c.new_page();errors=[];p.on('pageerror',lambda e:errors.append(str(e)));p.goto(APP+'desktop.html',wait_until='domcontentloaded');p.wait_for_function("document.querySelectorAll('[data-app-id]').length>=24",timeout=30000);ids=list(dict.fromkeys(p.locator('[data-app-id]').evaluate_all('(x)=>x.map(e=>e.dataset.appId).filter(Boolean)')))
  for appid in ids:
   if appid=='logout':continue
   p.locator('[data-app-id="'+appid+'"]').first.evaluate('(e)=>e.click()');p.wait_for_timeout(250);fr=p.frame_locator('#app-frame');fr.locator('body').wait_for(timeout=15000);fr.locator('body').evaluate('b=>{b.tabIndex=-1;b.focus()}')
   focus=[]
   for _ in range(12):
    p.keyboard.press('Tab');focus.append(fr.locator('body').evaluate('''()=>{const e=document.activeElement,r=e?.getBoundingClientRect();return {tag:e?.tagName,id:e?.id||'',text:(e?.innerText||e?.getAttribute?.('aria-label')||'').trim().slice(0,60),visible:!!r&&r.width>0&&r.height>0&&r.bottom>0&&r.top<innerHeight,outline:getComputedStyle(e).outlineStyle}}'''))
   bad=[x for x in focus if x['tag'] not in ('BODY','HTML') and not x['visible']];rows.append({'viewport':name,'surface':appid,'bad':bad,'focus':focus,'errors':list(errors)})
  c.close()
 b.close()
report={'all_passed':all(not x['bad'] and not x['errors'] for x in rows),'rows':rows};(OUT/'report.json').write_text(json.dumps(report,ensure_ascii=False,indent=2));
for x in rows:
 if x['bad']:print('FAIL',x['viewport'],x['surface'],x['bad'][:2])
print('PASS' if report['all_passed'] else 'FAIL','keyboard routes',len(rows));raise SystemExit(0 if report['all_passed'] else 1)
