from pathlib import Path
import requests,json,os
from playwright.sync_api import sync_playwright
BASE=os.getenv('WSM_LIVE_URL','http://localhost:8788');APP=BASE+'/wp-content/plugins/wp-store-manager/wsm-app/';ROOT=Path(__file__).resolve().parents[1];OUT=ROOT/'qa-system/artifacts/error-banner';OUT.mkdir(parents=True,exist_ok=True)
pw=Path('/home/user/.cache/wsm-live/admin-password').read_text().strip();r=requests.post(BASE+'/wp-json/wsm/v1/auth/login',json={'identifier':'test_admin','password':pw,'client_id':'error_banner_all_tabs_12345','device_name':'Error banner matrix'},timeout=30);r.raise_for_status();s=r.json();rows=[]
with sync_playwright() as x:
 b=x.chromium.launch(args=['--no-sandbox']);c=b.new_context(viewport={'width':390,'height':844},service_workers='block');c.add_init_script('const s='+json.dumps(s)+';localStorage.setItem("wsm_token",s.token);localStorage.setItem("wsm_refresh_token",s.refresh_token||"");localStorage.setItem("wsm_sign_key",s.signing_key);localStorage.setItem("wsm_device_id",String(s.device_id));localStorage.setItem("wsm_api",location.origin+"/wp-json/wsm/v1/");');p=c.new_page();p.goto(APP+'desktop.html');p.locator('#app-frame').wait_for();p.wait_for_function("document.querySelectorAll('[data-app-id]').length>=24");ids=p.locator('[data-app-id]').evaluate_all('(x)=>[...new Set(x.map(e=>e.dataset.appId).filter(Boolean))]')
 for appid in ids:
  if appid!='logout': p.evaluate("id=>document.querySelector('[data-app-id=\"'+CSS.escape(id)+'\"]')?.click()",appid)
  p.wait_for_timeout(220);fr=p.frame_locator('#app-frame');fr.locator('body').wait_for();fr.locator('body').evaluate("()=>window.dispatchEvent(new CustomEvent('wsm:toast',{detail:{text:'خطای آزمایشی امن',tone:'err'}}))");fr.locator('body').evaluate("()=>window.parent.postMessage({type:'WSM_ERROR_BANNER',text:'خطای آزمایشی امن'},location.origin)");p.locator('#wsm-shell-error-banner').wait_for(timeout=2000)
  v=p.locator('#wsm-shell-error-banner').evaluate("e=>{const s=getComputedStyle(e),r=e.getBoundingClientRect();return {top:r.top,bg:s.backgroundColor,color:s.color,text:e.textContent,role:e.getAttribute('role')}}")
  ok=v['top']<=24 and '220, 38, 38' in v['bg'] and v['color']=='rgb(255, 255, 255)' and v['text']=='خطای آزمایشی امن' and v['role']=='alert';rows.append({'tab':appid,'passed':ok,**v});print(('PASS' if ok else 'FAIL'),appid)
 b.close()
report={'passed':all(r['passed'] for r in rows),'tabs':len(rows),'rows':rows};(OUT/'report.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n');raise SystemExit(0 if report['passed'] else 1)
