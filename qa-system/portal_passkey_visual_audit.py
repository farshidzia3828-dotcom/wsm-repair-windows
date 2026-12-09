from playwright.sync_api import sync_playwright
from pathlib import Path
import json
BASE='http://localhost:8788';PHONE='09125556789';PASSWORD='6789';OUT=Path(__file__).parent/'artifacts/passkey-visual';OUT.mkdir(parents=True,exist_ok=True)
rows=[]
with sync_playwright() as pw:
 b=pw.chromium.launch(args=['--no-sandbox'])
 for w,h in [(390,844),(430,932),(1366,768)]:
  c=b.new_context(viewport={'width':w,'height':h},service_workers='block');p=c.new_page();p.goto(BASE+'/athlete-portal/');p.locator('#portal-login-form').wait_for(timeout=30000)
  btn=p.get_by_role('button',name='ورود با اثر انگشت، چهره یا PIN');box=btn.bounding_box();login={'overflow':p.evaluate('document.documentElement.scrollWidth>innerWidth+2'),'box':box,'visible':btn.is_visible(),'text':btn.inner_text(),'errors':[]};p.screenshot(path=str(OUT/f'login-{w}.png'),full_page=True)
  p.locator('#login-phone').fill(PHONE);p.locator('#login-password').fill(PASSWORD);p.locator('#portal-login-form button[type=submit]').click();p.locator('[data-testid=portal-welcome]').wait_for(timeout=30000);p.locator('[data-act=hub-tab][data-tab=profile]').last.click();settings=p.get_by_test_id('portal-passkey-settings');settings.scroll_into_view_if_needed();p.wait_for_timeout(100);buttons=settings.locator('button');boxes=[buttons.nth(i).bounding_box() for i in range(buttons.count())];profile={'overflow':p.evaluate('document.documentElement.scrollWidth>innerWidth+2'),'visible':settings.is_visible(),'boxes':boxes,'text':settings.inner_text()};p.screenshot(path=str(OUT/f'profile-{w}.png'),full_page=True)
  gap=abs(boxes[0]['x']-(boxes[1]['x']+boxes[1]['width'])) if len(boxes)==2 and boxes[0] and boxes[1] else 999
  profile['button_gap']=gap
  ok=login['visible'] and not login['overflow'] and box and box['height']>=44 and profile['visible'] and not profile['overflow'] and all(x and x['height']>=44 for x in boxes) and gap<=16;rows.append({'width':w,'login':login,'profile':profile,'passed':ok});c.close()
 b.close()
report={'passed':all(x['passed'] for x in rows),'rows':rows};(OUT/'report.json').write_text(json.dumps(report,ensure_ascii=False,indent=2));print(json.dumps(report,ensure_ascii=False));raise SystemExit(0 if report['passed'] else 1)
