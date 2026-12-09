from playwright.sync_api import sync_playwright
BASE='http://localhost:8788';PHONE='09125556789';PASSWORD='6789'
with sync_playwright() as pw:
 b=pw.chromium.launch(args=['--no-sandbox']);c=b.new_context(service_workers='block');p=c.new_page();cdp=c.new_cdp_session(p);cdp.send('WebAuthn.enable');cdp.send('WebAuthn.addVirtualAuthenticator',{'options':{'protocol':'ctap2','transport':'internal','hasResidentKey':True,'hasUserVerification':False,'automaticPresenceSimulation':True}})
 p.goto(BASE+'/athlete-portal/');p.locator('#login-phone').fill(PHONE);p.locator('#login-password').fill(PASSWORD);p.locator('#portal-login-form button[type=submit]').click();p.locator('[data-testid=portal-welcome]').wait_for(timeout=30000);p.locator('[data-act=hub-tab][data-tab=profile]').last.click();p.get_by_role('button',name='فعال‌سازی روی این دستگاه').click();p.get_by_text('فعال‌سازی لغو شد یا قفل امن گوشی اجازه نداد.').wait_for(timeout=30000);b.close()
print('PASS passkey registration fails closed when device cannot perform user verification')
