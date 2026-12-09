from playwright.sync_api import sync_playwright
import requests, json
BASE='http://localhost:8788'; PHONE='09125556789'; PASSWORD='6789'
assert requests.get(BASE+'/athlete-portal/',timeout=20).status_code==200
with sync_playwright() as pw:
 b=pw.chromium.launch(args=['--no-sandbox']);c=b.new_context(service_workers='block');p=c.new_page()
 cdp=c.new_cdp_session(p);cdp.send('WebAuthn.enable');auth=cdp.send('WebAuthn.addVirtualAuthenticator',{'options':{'protocol':'ctap2','transport':'internal','hasResidentKey':True,'hasUserVerification':True,'isUserVerified':True,'automaticPresenceSimulation':True}})['authenticatorId']
 p.goto(BASE+'/athlete-portal/');p.locator('#portal-login-form').wait_for(timeout=30000)
 assert p.get_by_role('button',name='ورود با اثر انگشت، چهره یا PIN').count()==1
 p.locator('#login-phone').fill(PHONE);p.locator('#login-password').fill(PASSWORD);p.locator('#portal-login-form button[type=submit]').click();p.locator('[data-testid=portal-welcome]').wait_for(timeout=30000)
 p.locator('[data-act=hub-tab][data-tab=profile]').last.click();p.get_by_test_id('portal-passkey-settings').wait_for()
 p.get_by_role('button',name='فعال‌سازی روی این دستگاه').click();p.get_by_text('ورود با قفل امن گوشی فعال شد.').wait_for(timeout=30000)
 creds=cdp.send('WebAuthn.getCredentials',{'authenticatorId':auth})['credentials'];assert len(creds)>=1,creds
 p.locator('[data-act=logout]').first.click();p.locator('#portal-login-form').wait_for(timeout=30000)
 p.get_by_role('button',name='ورود با اثر انگشت، چهره یا PIN').click();p.get_by_test_id('portal-passkey-settings').wait_for(timeout=30000)
 assert 'پاسکی' in p.locator('#portal-app').inner_text()
 p.once('dialog',lambda d:d.accept());p.get_by_role('button',name='حذف کلیدهای ورود امن').click();p.get_by_text('کلیدهای ورود امن این حساب حذف شدند.').wait_for(timeout=30000)
 p.locator('[data-act=logout]').first.click();p.locator('#portal-login-form').wait_for(timeout=30000)
 p.get_by_role('button',name='ورود با اثر انگشت، چهره یا PIN').click();p.get_by_text('ورود امن گوشی برای هیچ حسابی فعال نشده است.').wait_for(timeout=30000)
 b.close()
print(json.dumps({'passed':True,'credential_count':len(creds),'flows':['password-login','platform-registration-UV','logout','discoverable-passkey-login','credential-delete','deleted-credential-fail-closed']},ensure_ascii=False))
