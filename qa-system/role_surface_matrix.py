from pathlib import Path
import requests,json,os
from playwright.sync_api import sync_playwright
BASE=os.getenv('WSM_LIVE_URL','http://localhost:8788'); APP=BASE+'/wp-content/plugins/wp-store-manager/wsm-app/'
ROOT=Path(__file__).resolve().parents[1]; OUT=ROOT/'qa-system/artifacts/role-scenarios';OUT.mkdir(parents=True,exist_ok=True)
roles=[('manager','test_admin',(Path('/home/user/.cache/wsm-live/admin-password').read_text().strip()),24),('employee','qa_employee_role','QaRole!2026-Employee',1)]
rows=[]
with sync_playwright() as pw:
 browser=pw.chromium.launch(args=['--no-sandbox'])
 for role,user,password,min_visible in roles:
  r=requests.post(BASE+'/wp-json/wsm/v1/auth/login',json={'identifier':user,'password':password,'client_id':'qa_role_matrix_'+role+'_123456','device_name':'Role matrix'},timeout=30);r.raise_for_status();s=r.json()
  for vp,w,h in [('mobile',390,844),('desktop',1366,768)]:
   c=browser.new_context(viewport={'width':w,'height':h},service_workers='block',locale='fa-IR');c.add_init_script('const s='+json.dumps(s)+';localStorage.setItem("wsm_token",s.token);localStorage.setItem("wsm_refresh_token",s.refresh_token||"");localStorage.setItem("wsm_sign_key",s.signing_key);localStorage.setItem("wsm_device_id",String(s.device_id));localStorage.setItem("wsm_api",location.origin+"/wp-json/wsm/v1/");')
   p=c.new_page();errors=[];bad=[];p.on('pageerror',lambda e:errors.append(str(e)));p.on('response',lambda x:bad.append((x.status,x.url)) if x.status>=500 else None)
   p.goto(APP+'desktop.html',wait_until='domcontentloaded',timeout=30000);p.locator('#app-frame').wait_for(timeout=20000);p.wait_for_timeout(1500)
   ids=p.locator('[data-app-id]').evaluate_all('(xs)=>xs.filter(x=>getComputedStyle(x).display!=="none"&&!x.hidden).map(x=>x.dataset.appId).filter(Boolean)');ids=list(dict.fromkeys(ids));assert len(ids)>=min_visible,(role,ids)
   tested=[]
   for appid in ids:
    if appid=='logout':continue
    p.evaluate("id=>document.querySelector('[data-app-id=\"'+CSS.escape(id)+'\"]')?.click()",appid);p.wait_for_timeout(180);tested.append(appid)
   body=p.frame_locator('#app-frame').locator('body');body.wait_for(state='attached');overflow=body.evaluate('()=>document.documentElement.scrollWidth>innerWidth+2')
   passed=not errors and not bad and not overflow and len(tested)>=min_visible
   row={'role':role,'viewport':vp,'visible':ids,'tested':tested,'errors':errors,'server_5xx':bad,'overflow':overflow,'passed':passed};rows.append(row);p.screenshot(path=str(OUT/f'{role}-{vp}.png'),full_page=True);c.close();print(('PASS' if passed else 'FAIL'),role,vp,len(tested))
 browser.close()
report={'passed':all(x['passed'] for x in rows),'rows':rows};(OUT/'role-surface-matrix.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n');raise SystemExit(0 if report['passed'] else 1)
