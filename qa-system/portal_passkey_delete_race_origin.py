from playwright.sync_api import sync_playwright
import subprocess,requests,json
BASE='http://localhost:8788';API=BASE+'/wp-json/wsm/v1/athlete-portal';PHONE='09125556789';PASSWORD='6789';CLI='/home/user/.cache/wsm-live/wp-cli.phar';WP='/home/user/.cache/wsm-live/wp'
for args in [('option','delete','wsm_athlete_portal_passkeys'),('transient','delete','--all')]:subprocess.run(['php',CLI,*args,'--path='+WP],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
with sync_playwright() as pw:
 b=pw.chromium.launch(args=['--no-sandbox']);c=b.new_context(service_workers='block');p=c.new_page();cdp=c.new_cdp_session(p);cdp.send('WebAuthn.enable');cdp.send('WebAuthn.addVirtualAuthenticator',{'options':{'protocol':'ctap2','transport':'internal','hasResidentKey':True,'hasUserVerification':True,'isUserVerified':True,'automaticPresenceSimulation':True}})
 p.goto(BASE+'/athlete-portal/');p.locator('#login-phone').fill(PHONE);p.locator('#login-password').fill(PASSWORD);p.locator('#portal-login-form button[type=submit]').click();p.locator('[data-testid=portal-welcome]').wait_for(timeout=30000);p.locator('[data-act=hub-tab][data-tab=profile]').last.click();p.get_by_role('button',name='فعال‌سازی روی این دستگاه').click();p.get_by_text('ورود با قفل امن گوشی فعال شد.').wait_for(timeout=30000)
 token=p.evaluate("localStorage.getItem('wsm_athlete_portal_token')");headers={'Authorization':'Bearer '+token,'X-WSM-Athlete-Token':token}
 start=requests.post(API+'/auth/passkey/options',json={},timeout=20).json()
 # A mismatched RP ID must be rejected locally by the authenticator.
 wrong=p.evaluate("""async o=>{try{o.publicKey.challenge=p16B64urlBytes(o.publicKey.challenge);o.publicKey.rpId='127.0.0.1';o.publicKey.timeout=1200;await navigator.credentials.get({publicKey:o.publicKey});return 'accepted'}catch(e){return e.name}}""",start)
 assert wrong in ('NotAllowedError','SecurityError'),wrong;print('PASS mismatched RP ID rejected by platform authenticator:',wrong)
 # Generate a valid assertion, delete all server credentials before verification, then submit it.
 start=requests.post(API+'/auth/passkey/options',json={},timeout=20).json()
 assertion=p.evaluate("""async o=>{const pk=p16PasskeyOptions(o.publicKey),x=await navigator.credentials.get({publicKey:pk});return {challenge_id:o.challenge_id,id:x.id,clientDataJSON:p16BytesB64url(x.response.clientDataJSON),authenticatorData:p16BytesB64url(x.response.authenticatorData),signature:p16BytesB64url(x.response.signature),userHandle:x.response.userHandle?p16BytesB64url(x.response.userHandle):''}}""",start)
 deleted=requests.delete(API+'/auth/passkey',headers=headers,json={},timeout=20);assert deleted.status_code==200,deleted.text
 verify=requests.post(API+'/auth/passkey/verify',json=assertion,timeout=20);body=verify.json();assert verify.status_code==401 and body.get('code')=='wsm_passkey_unknown',(verify.status_code,body)
 print('PASS credential deletion wins race against an already-generated assertion')
 # Deletion is idempotent and leaves no credential record.
 again=requests.delete(API+'/auth/passkey',headers=headers,json={},timeout=20);assert again.status_code==200 and again.json().get('enabled') is False
 raw=subprocess.check_output(['php',CLI,'option','get','wsm_athlete_portal_passkeys','--format=json','--path='+WP]).decode();assert json.loads(raw) in ({},[])
 print('PASS repeated credential deletion is idempotent and server store remains empty');b.close()
