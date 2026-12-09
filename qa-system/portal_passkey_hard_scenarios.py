from playwright.sync_api import sync_playwright
import requests,json,subprocess,time
BASE='http://localhost:8788';PHONE='09125556789';PASSWORD='6789';WP='/home/user/.cache/wsm-live/wp';CLI='/home/user/.cache/wsm-live/wp-cli.phar'
subprocess.run(['php',CLI,'option','delete','wsm_athlete_portal_passkeys','--path='+WP],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
subprocess.run(['php',CLI,'transient','delete','--all','--path='+WP],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
rows=[]
def ck(ok,name,detail=None): rows.append({'name':name,'passed':bool(ok),'detail':detail});print(('PASS ' if ok else 'FAIL ')+name)
with sync_playwright() as pw:
 b=pw.chromium.launch(args=['--no-sandbox']);clients=[]
 for n in range(2):
  c=b.new_context(service_workers='block');p=c.new_page();cdp=c.new_cdp_session(p);cdp.send('WebAuthn.enable');aid=cdp.send('WebAuthn.addVirtualAuthenticator',{'options':{'protocol':'ctap2','transport':'internal','hasResidentKey':True,'hasUserVerification':True,'isUserVerified':True,'automaticPresenceSimulation':True}})['authenticatorId'];p.goto(BASE+'/athlete-portal/');p.locator('#login-phone').fill(PHONE);p.locator('#login-password').fill(PASSWORD);p.locator('#portal-login-form button[type=submit]').click();p.locator('[data-testid=portal-welcome]').wait_for(timeout=30000);p.locator('[data-act=hub-tab][data-tab=profile]').last.click();clients.append((c,p,cdp,aid))
 # Fire both enrolments before either completion is awaited.
 for _,p,_,_ in clients:p.get_by_role('button',name='فعال‌سازی روی این دستگاه').click(no_wait_after=True)
 for _,p,_,_ in clients:p.get_by_text('ورود با قفل امن گوشی فعال شد.').wait_for(timeout=30000)
 counts=[len(cdp.send('WebAuthn.getCredentials',{'authenticatorId':aid})['credentials']) for _,_,cdp,aid in clients];ck(counts==[1,1],'two independent platform authenticators enroll',counts)
 stored=json.loads(subprocess.check_output(['php',CLI,'option','get','wsm_athlete_portal_passkeys','--format=json','--path='+WP]));ck(len(stored)==2,'concurrent enrollment preserves both server credentials',len(stored))
 # Both credentials must independently mint a fresh session.
 for idx,(_,p,_,_) in enumerate(clients):
  p.locator('[data-act=logout]').first.click();p.locator('#portal-login-form').wait_for(timeout=30000);p.get_by_role('button',name='ورود با اثر انگشت، چهره یا PIN').click();p.get_by_test_id('portal-passkey-settings').wait_for(timeout=30000);ck('پاسکی' in p.locator('#portal-app').inner_text(),f'credential {idx+1} independently logs in')
 # Capture a valid assertion request, then replay it after its one-time challenge was consumed.
 p=clients[0][1];p.locator('[data-act=logout]').first.click();p.locator('#portal-login-form').wait_for(timeout=30000);captured={}
 def req(r):
  if r.method=='POST' and r.url.endswith('/auth/passkey/verify'): captured['body']=r.post_data_json
 p.on('request',req);p.get_by_role('button',name='ورود با اثر انگشت، چهره یا PIN').click();p.get_by_test_id('portal-passkey-settings').wait_for(timeout=30000);ck('body' in captured,'valid assertion payload captured')
 replay=requests.post(BASE+'/wp-json/wsm/v1/athlete-portal/auth/passkey/verify',json=captured['body'],timeout=20);ck(replay.status_code==400 and replay.json().get('code')=='wsm_passkey_challenge_invalid','exact assertion replay rejected after challenge consumption',{'status':replay.status_code,'code':replay.json().get('code')})
 # Fresh challenge with a forged unknown credential id must fail without account disclosure.
 opts=requests.post(BASE+'/wp-json/wsm/v1/athlete-portal/auth/passkey/options',json={},timeout=20);fake=dict(captured['body']);fake['challenge_id']=opts.json()['challenge_id'];fake['id']='Zm9yZ2VkLXVua25vd24tY3JlZGVudGlhbA';forged=requests.post(BASE+'/wp-json/wsm/v1/athlete-portal/auth/passkey/verify',json=fake,timeout=20);ck(forged.status_code==401 and forged.json().get('code')=='wsm_passkey_unknown','unknown credential rejected fail-closed',{'status':forged.status_code,'code':forged.json().get('code')})
 # A malformed assertion also consumes its challenge, so retrying cannot brute-force it.
 again=requests.post(BASE+'/wp-json/wsm/v1/athlete-portal/auth/passkey/verify',json=fake,timeout=20);ck(again.status_code==400 and again.json().get('code')=='wsm_passkey_challenge_invalid','failed assertion challenge cannot be retried',{'status':again.status_code,'code':again.json().get('code')})
 for c,_,_,_ in clients:c.close()
 b.close()
report={'passed':all(x['passed'] for x in rows),'rows':rows};print(json.dumps(report,ensure_ascii=False));raise SystemExit(0 if report['passed'] else 1)
