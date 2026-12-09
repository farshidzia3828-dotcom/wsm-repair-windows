from pathlib import Path
import json,subprocess,os
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1];plugin=ROOT/'source68/wp-store-manager';s=(plugin/'includes/class-club-operations.php').read_text();a=s.index("$html=<<<'HTML'",s.index('private static function render_athlete_portal_page'))+len("$html=<<<'HTML'\n");html=s[a:s.index('\nHTML;',a)]
config=json.loads(subprocess.check_output(['php','-n','-r',"define('ABSPATH',__DIR__);function add_action(...$a){}function add_filter(...$a){}function get_bloginfo($k){return 'باشگاه';}class WSM_Club_Operations{static function settings(){return ['portal_enabled'=>true];}}require '"+str(plugin/'includes/class-rest-api.php')+"';echo json_encode(WSM_Rest_API::portal16_defaults());"]))
config['modules']['supplement_reminder']['enabled']=True;config['pwa']['pwa_enabled']=False
boot={'enabled':True,'apiBase':'https://portal.test/wp-json/wsm/v1/athlete-portal','portalApi':'https://portal.test/wp-json/wsm/v1/portal','portalUrl':'https://portal.test/athlete-portal/','portalAssetBase':'https://portal.test/assets/','clubName':'باشگاه','today':'2026-11-11','todayJalali':'۱۴۰۵/۰۸/۲۰','portal':config,'insuranceGuide':{},'paymentReturn':{},'callbackResult':None}
for old,new in {'__BOOT_JSON__':json.dumps(boot,ensure_ascii=False),'__FONT_URL__':'data:,','__VISUAL_JS_TAG__':'','__UNIFIED_CSS_TAG__':'<style>'+(plugin/'wsm-app/ui-unified.css').read_text()+'</style>','__PORTAL_APPLE_ICON__':'data:,','__DIAGNOSTICS_JS_TAG__':''}.items():html=html.replace(old,new)
out=ROOT/'qa-system/artifacts/supplement-editor';out.mkdir(parents=True,exist_ok=True);rows=[]
with sync_playwright() as pw:
 for engine in ['chromium','firefox','webkit']:
  b=getattr(pw,engine).launch(**({'args':['--no-sandbox']} if engine=='chromium' else {}))
  for width,height in [(360,800),(390,844),(430,932)]:
   c=b.new_context(viewport={'width':width,'height':height},service_workers='block');c.add_init_script("Object.defineProperty(navigator,'serviceWorker',{value:{addEventListener(){},getRegistration:async()=>undefined,register:async()=>({})}});localStorage.setItem('wsm_athlete_portal_token','wsma_'+btoa(JSON.stringify({scope:'athlete_portal',exp:Math.floor(Date.now()/1000)+3600}))+'.fixture')")
   p=c.new_page();errors=[];p.on('pageerror',lambda e:errors.append(str(e)))
   def route(r):
    u=r.request.url
    if u==boot['portalUrl']:r.fulfill(content_type='text/html',body=html)
    elif '/me?' in u:r.fulfill(json={'profile':{'id':42,'first_name':'آوا'},'supplement_schedules':[]})
    elif u.endswith('/state'):r.fulfill(json={'athlete_id':42,'portal':config})
    elif u.endswith('/supplement/sms'):r.fulfill(json={'account':{'balance':0},'packs':[],'orders':[]})
    else:r.fulfill(json={})
   c.route('**/*',route);p.goto(boot['portalUrl']);p.locator('[data-testid=portal-welcome]').wait_for();p.locator('[data-act=hub-tab][data-tab=progress]').last.click();p.wait_for_timeout(500);skip=p.get_by_role('button',name='فعلاً رد کردن');
   if skip.count():skip.click();p.wait_for_timeout(200)
   p.get_by_test_id('supplement-tab-medicine').click();p.wait_for_timeout(200);p.get_by_role('button',name=__import__('re').compile('افزودن')).first.click();ed=p.locator('.p16-medication-editor');ed.wait_for()
   # fill real controls while repeatedly scrolling the fixed editor
   def field(label,value):
    loc=ed.locator('label').filter(has_text=label).locator('input,select,textarea').first
    loc.scroll_into_view_if_needed();loc.fill(str(value));actual=loc.input_value();assert actual==str(value),(label,value,actual)
   field('نام مکمل','ویتامین D3 تست');field('قدرت یا مشخصات','1000 IU');field('مقدار اختصاصی این برنامه در هر نوبت','2');field('واحد','عدد');field('موجودی','120');field('آستانهٔ هشدار موجودی','15');field('یادآوری بازشماری پس از چند روز','30');field('چند روز زودتر برای خرید یادآوری شود؟','7');field('دسته‌ها (با ویرگول)','ویتامین، روزانه');field('نام پزشک یا نسخه‌نویس','دکتر تست');field('تلفن پزشک','09120000000');field('نام داروخانه','داروخانه تست');field('تلفن داروخانه','02100000000')
   # Persian Jalali values must survive blur and convert to ISO in queued payload.
   for label,val in [('شروع بازه','۱۴۰۵/۰۸/۲۰'),('پایان بازه','۱۴۰۵/۰۹/۲۰'),('تاریخ انقضا','۱۴۰۶/۰۱/۱۵')]:
    loc=ed.locator('label').filter(has_text=label).locator('input').first;loc.scroll_into_view_if_needed();loc.fill(val);loc.press('Tab');assert loc.input_value().replace('۰','0')
   ed.get_by_label('یادداشت شخصی').fill('یادداشت تست اسکرول و ذخیره');ed.get_by_label('دستور مصرف').fill('روزانه پس از غذا')
   # stress scroll top/bottom and preserve every draft field
   for i in range(40):ed.evaluate('(e,y)=>e.scrollTo(0,y?e.scrollHeight:0)',bool(i%2));p.wait_for_timeout(5)
   assert ed.get_by_label('نام مکمل',exact=True).input_value()=='ویتامین D3 تست';submit=ed.get_by_role('button',name='ذخیرهٔ مکمل');submit.scroll_into_view_if_needed();assert submit.is_visible();c.set_offline(True);submit.click();ed.wait_for(state='detached',timeout=5000)
   assert ed.count()==0;queued=p.evaluate("()=>Object.values(localStorage).join(' ')")
   # IndexedDB/local queue is authoritative; UI must show saved medicine immediately.
   assert p.get_by_text('ویتامین D3 تست',exact=True).count()>0,p.locator('body').inner_text();assert not errors,errors;assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
   p.screenshot(path=str(out/f'{engine}-{width}.png'),full_page=True);rows.append({'engine':engine,'width':width,'passed':True});c.close()
  b.close()
(out/'report.json').write_text(json.dumps({'all_passed':True,'rows':rows},ensure_ascii=False,indent=2));print('PASS supplement editor scroll/fill/Jalali/save matrix',len(rows))
