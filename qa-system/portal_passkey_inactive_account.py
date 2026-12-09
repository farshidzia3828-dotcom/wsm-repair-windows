from playwright.sync_api import sync_playwright
import subprocess
BASE='http://localhost:8788';PHONE='09125556789';PASSWORD='6789';CLI='/home/user/.cache/wsm-live/wp-cli.phar';WP='/home/user/.cache/wsm-live/wp'
def wp(code):return subprocess.check_output(['php',CLI,'eval',code,'--path='+WP]).decode()
subprocess.run(['php',CLI,'option','delete','wsm_athlete_portal_passkeys','--path='+WP],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL);subprocess.run(['php',CLI,'transient','delete','--all','--path='+WP],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
try:
 with sync_playwright() as pw:
  b=pw.chromium.launch(args=['--no-sandbox']);c=b.new_context(service_workers='block');p=c.new_page();cdp=c.new_cdp_session(p);cdp.send('WebAuthn.enable');cdp.send('WebAuthn.addVirtualAuthenticator',{'options':{'protocol':'ctap2','transport':'internal','hasResidentKey':True,'hasUserVerification':True,'isUserVerified':True,'automaticPresenceSimulation':True}});p.goto(BASE+'/athlete-portal/');p.locator('#login-phone').fill(PHONE);p.locator('#login-password').fill(PASSWORD);p.locator('#portal-login-form button[type=submit]').click();p.locator('[data-testid=portal-welcome]').wait_for(timeout=30000);p.locator('[data-act=hub-tab][data-tab=profile]').last.click();p.get_by_role('button',name='فعال‌سازی روی این دستگاه').click();p.get_by_text('ورود با قفل امن گوشی فعال شد.').wait_for(timeout=30000);p.locator('[data-act=logout]').first.click();p.locator('#portal-login-form').wait_for(timeout=30000)
  wp("global $wpdb;$t=WSM_Club::table('members');$wpdb->update($t,array('status'=>'inactive'),array('phone'=>'09125556789'));echo 'ok';")
  p.get_by_role('button',name='ورود با اثر انگشت، چهره یا PIN').click();p.get_by_text('پروندهٔ فعال ورزشکار پیدا نشد.').wait_for(timeout=30000);assert p.locator('#portal-login-form').is_visible();b.close()
 print('PASS valid passkey cannot mint a session for an inactive athlete account')
finally:
 wp("global $wpdb;$t=WSM_Club::table('members');$wpdb->update($t,array('status'=>'active'),array('phone'=>'09125556789'));echo 'ok';")
