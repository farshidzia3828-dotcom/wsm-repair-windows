from pathlib import Path
import json, subprocess
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1];plugin=ROOT/'source68/wp-store-manager';OUT=ROOT/'qa-system/artifacts/portal-theme';OUT.mkdir(parents=True,exist_ok=True)
s=(plugin/'includes/class-club-operations.php').read_text();a=s.index("$html=<<<'HTML'",s.index('private static function render_athlete_portal_page'))+len("$html=<<<'HTML'\n");html=s[a:s.index('\nHTML;',a)]
config=json.loads(subprocess.check_output(['php','-n','-r',"define('ABSPATH',__DIR__);function add_action(...$a){}function add_filter(...$a){}function get_bloginfo($k){return 'باشگاه';}class WSM_Club_Operations{static function settings(){return ['portal_enabled'=>true];}}require '"+str(plugin/'includes/class-rest-api.php')+"';echo json_encode(WSM_Rest_API::portal16_defaults());"]))
config['pwa']['pwa_enabled']=False
boot={'enabled':True,'apiBase':'https://portal.test/wp-json/wsm/v1/athlete-portal','portalApi':'https://portal.test/wp-json/wsm/v1/portal','portalUrl':'https://portal.test/athlete-portal/','portalAssetBase':'https://portal.test/assets/','clubName':'باشگاه تست','today':'2026-11-11','todayJalali':'۱۴۰۵/۰۸/۲۰','portal':config,'insuranceGuide':json.loads((plugin/'includes/sports-insurance-guide.json').read_text()),'paymentReturn':{},'callbackResult':None}
# Rich fixture exercises long Persian names, all scheduling modes, low stock, inactive state and multiple people.
meds=[]
for i,(name,mode,enabled,stock) in enumerate([('ویتامین دی سه با نام طولانی','times',True,120),('کراتین مونوهیدرات','times',True,4),('منیزیم و زینک شبانه','interval',True,36),('قرص آهن در صورت نیاز','as_needed',True,8),('امگا سه فوق خالص','times',False,60),('پودر پروتئین وی ایزوله','interval',True,2)]):
 meds.append({'id':f'med-{i}','name':name,'mode':mode,'days':[0,1,2,3,4,5,6],'times':['08:00','20:30'] if mode=='times' else [],'interval_hours':8,'start_time':'07:30','prescription':'پس از غذا همراه یک لیوان آب','inventory_qty':stock,'inventory_threshold':5,'dose_units':2,'unit':'عدد','enabled':enabled,'active_from':'2026-10-01','active_until':'2027-03-20','expiry_date':'2027-04-01','cycle_anchor':'2026-10-01','tags':['روزانه','ورزشی'],'strength':'1000 IU','form':'کپسول','color':['#6e66fa','#d05f86','#3e9b92'][i%3],'shape':['capsule','tablet','round'][i%3],'notes':'یادداشت کامل برای کنترل نمایش متن فارسی','person_id':'self','person_name':'من','refill_lead_days':7,'recount_after_days':30,'sms_enabled':False})
for old,new in {'__BOOT_JSON__':json.dumps(boot,ensure_ascii=False),'__FONT_URL__':'data:,','__VISUAL_JS_TAG__':'','__UNIFIED_CSS_TAG__':'<style>'+(plugin/'wsm-app/ui-unified.css').read_text()+'</style>','__PORTAL_APPLE_ICON__':'data:,','__DIAGNOSTICS_JS_TAG__':''}.items():html=html.replace(old,new)
scan="""()=>{const rgb=s=>{const m=s.match(/[\\d.]+/g)||[];return m.slice(0,3).map(Number)},lum=c=>{c=c/255;return c<=.03928?c/12.92:Math.pow((c+.055)/1.055,2.4)},ratio=(a,b)=>{const A=.2126*lum(a[0])+.7152*lum(a[1])+.0722*lum(a[2]),B=.2126*lum(b[0])+.7152*lum(b[1])+.0722*lum(b[2]);return (Math.max(A,B)+.05)/(Math.min(A,B)+.05)},bg=e=>{for(let n=e;n;n=n.parentElement){const x=getComputedStyle(n).backgroundColor,m=x.match(/[\\d.]+/g)||[];if(m.length>=3&&Number(m[3]??1)>.85)return rgb(x)}return [255,255,255]};return [...document.querySelectorAll('#portal-app *')].filter(e=>{const r=e.getBoundingClientRect(),s=getComputedStyle(e);return r.width>0&&r.height>0&&s.visibility!=='hidden'&&s.display!=='none'&&(e.childElementCount===0||/^(BUTTON|A|INPUT|SELECT|TEXTAREA)$/.test(e.tagName))&&(e.innerText||e.value||e.getAttribute('aria-label')||'').trim()}).map(e=>({e,score:ratio(rgb(getComputedStyle(e).color),bg(e))})).filter(x=>x.score<3.8&&!x.e.disabled).slice(0,30).map(x=>({tag:x.e.tagName,cls:String(x.e.className).slice(0,100),parent:String(x.e.parentElement?.className||'').slice(0,100),text:(x.e.innerText||x.e.value||x.e.getAttribute('aria-label')||'').trim().slice(0,80),color:getComputedStyle(x.e).color,bg:getComputedStyle(x.e).backgroundColor,score:Number(x.score.toFixed(2))}))}"""
rows=[]
with sync_playwright() as pw:
 for engine in [x for x in __import__('os').getenv('WSM_ENGINES','chromium,firefox,webkit').split(',') if x]:
  browser=getattr(pw,engine).launch(**({'args':['--no-sandbox']} if engine=='chromium' else {}))
  desktop_mode=__import__('os').getenv('WSM_THEME_DESKTOP');sizes=([(1366,768)] if desktop_mode=='only' else [(390,844),(430,932)]+([(1366,768)] if desktop_mode=='1' else []))
  for width,height in sizes:
   ctx=browser.new_context(viewport={'width':width,'height':height},service_workers='block',reduced_motion='reduce');ctx.add_init_script("Object.defineProperty(navigator,'serviceWorker',{value:{addEventListener(){},getRegistration:async()=>undefined,register:async()=>({})}});localStorage.setItem('wsm_athlete_portal_token','wsma_'+btoa(JSON.stringify({scope:'athlete_portal',exp:Math.floor(Date.now()/1000)+3600}))+'.fixture');")
   p=ctx.new_page();errors=[];p.on('pageerror',lambda e:errors.append(str(e)))
   def route(r):
    u=r.request.url
    if u==boot['portalUrl']:r.fulfill(content_type='text/html',body=html)
    elif '/me?' in u:r.fulfill(json={'profile':{'id':42,'first_name':'آوا','phone':'09121110001'},'memberships':[],'attendance':[],'orders':[],'wallet':{'balance':0},'supplement_schedules':meds})
    elif u.endswith('/state'):r.fulfill(json={'athlete_id':42,'portal':config,'supplement_schedules':meds,'supplement_adherence':{'occurrences':[]},'supplement_stock_history':[]})
    else:r.fulfill(json={})
   ctx.route('**/*',route);p.goto(boot['portalUrl']);p.locator('[data-testid=portal-welcome]').wait_for(timeout=20000)
   # A fresh install must be dark even when the operating system is light.
   assert p.locator('body').evaluate("b=>b.classList.contains('p16-dark')&&!b.classList.contains('p16-light')")
   for theme in ['dark','light']:
    p.evaluate("t=>{const v=JSON.parse(localStorage.getItem('p16-portal-appearance')||'{}');v.theme=t;localStorage.setItem('p16-portal-appearance',JSON.stringify(v));location.reload()}",theme);p.locator('[data-testid=portal-welcome]').wait_for(timeout=20000)
    for tab in ['home','progress','shop','finance','profile']:
     p.evaluate("t=>document.querySelector('[data-act=hub-tab][data-tab=\"'+CSS.escape(t)+'\"]')?.click()",tab);p.wait_for_timeout(250)
     scroll=p.evaluate("""()=>{const root=document.scrollingElement||document.documentElement,els=[...document.querySelectorAll('#portal-app *')].filter(e=>/(auto|scroll)/.test(getComputedStyle(e).overflowY)&&e.scrollHeight>e.clientHeight+2),broken=[];for(let i=0;i<20;i++)root.scrollTop=i%2?root.scrollHeight:0;for(const e of els){for(let i=0;i<12;i++)e.scrollTop=i%2?e.scrollHeight:0;e.scrollTop=e.scrollHeight;if(e.scrollTop<=0)broken.push({cls:String(e.className),max:e.scrollHeight-e.clientHeight});e.scrollTop=0}root.scrollTop=0;return {containers:els.length,broken}}""")
     bad=p.evaluate(scan);overflow=p.evaluate('document.documentElement.scrollWidth>innerWidth+2')
     p.screenshot(path=str(OUT/f'{engine}-{width}-{theme}-{tab}.png'),full_page=True)
     p.locator('#portal-app').evaluate("e=>{e.tabIndex=-1;e.focus()}");keyboard=[]
     for _ in range(10):
      p.keyboard.press('Tab');p.wait_for_timeout(40);keyboard.append(p.evaluate("()=>{const e=document.activeElement,r=e?.getBoundingClientRect();return {tag:e?.tagName,text:(e?.innerText||e?.getAttribute?.('aria-label')||'').trim().slice(0,60),visible:!!r&&r.width>0&&r.height>0&&r.bottom>0&&r.top<innerHeight}}"))
     keyboard_bad=[x for x in keyboard if x['tag'] not in ('BODY','HTML') and not x['visible']]
     row={'engine':engine,'width':width,'theme':theme,'tab':tab,'contrast':bad,'overflow':overflow,'scroll':scroll,'keyboard_bad':keyboard_bad,'errors':list(errors)};rows.append(row)
     if bad or overflow or keyboard_bad or errors:print('FAIL',engine,width,theme,tab,'contrast',bad[:2],'overflow',overflow,'keyboard',keyboard_bad[:2],'errors',errors[:2],flush=True)
     # The supplement module has four independent screens inside Progress; audit each one too.
     if tab=='progress':
      skip=p.get_by_role('button',name='فعلاً رد کردن')
      if skip.count():skip.click();p.wait_for_timeout(120)
      for sub in ['overview','medicine','analysis','settings']:
       p.get_by_test_id('supplement-tab-'+sub).click();p.wait_for_timeout(180)
       sscroll=p.evaluate("""()=>{const root=document.scrollingElement||document.documentElement,els=[...document.querySelectorAll('#portal-app *')].filter(e=>/(auto|scroll)/.test(getComputedStyle(e).overflowY)&&e.scrollHeight>e.clientHeight+2),broken=[];for(let i=0;i<20;i++)root.scrollTop=i%2?root.scrollHeight:0;for(const e of els){for(let i=0;i<12;i++)e.scrollTop=i%2?e.scrollHeight:0;e.scrollTop=e.scrollHeight;if(e.scrollTop<=0)broken.push({cls:String(e.className),max:e.scrollHeight-e.clientHeight});e.scrollTop=0}root.scrollTop=0;return {containers:els.length,broken}}""")
       sbad=p.evaluate(scan);sover=p.evaluate('document.documentElement.scrollWidth>innerWidth+2')
       p.screenshot(path=str(OUT/f'{engine}-{width}-{theme}-supplement-{sub}.png'),full_page=True)
       srow={'engine':engine,'width':width,'theme':theme,'tab':'supplement-'+sub,'contrast':sbad,'overflow':sover,'scroll':sscroll,'keyboard_bad':[],'errors':list(errors)};rows.append(srow)
       if sbad or sover or errors:print('FAIL',engine,width,theme,'supplement-'+sub,'contrast',sbad[:2],'overflow',sover,'errors',errors[:2],flush=True)
       if sub=='settings':
        for section in ['appearance','credits','data','people']:
         if p.locator('.p16-settings-master').is_hidden():p.locator('.p16-settings-back').click();p.wait_for_timeout(80)
         p.locator('.p16-settings-master button').filter(has=p.locator('strong')).nth(['appearance','credits','data','people'].index(section)).click();p.wait_for_timeout(100)
         xbad=p.evaluate(scan);xover=p.evaluate('document.documentElement.scrollWidth>innerWidth+2')
         p.screenshot(path=str(OUT/f'{engine}-{width}-{theme}-settings-{section}.png'),full_page=True)
         xrow={'engine':engine,'width':width,'theme':theme,'tab':'settings-'+section,'contrast':xbad,'overflow':xover,'scroll':{'broken':[]},'keyboard_bad':[],'errors':list(errors)};rows.append(xrow)
         if xbad or xover or errors:print('FAIL',engine,width,theme,'settings-'+section,'contrast',xbad[:2],'overflow',xover,'errors',errors[:2],flush=True)
   ctx.close()
  browser.close()
report={'all_passed':all(not r['contrast'] and not r['overflow'] and not r.get('scroll',{}).get('broken') and not r['keyboard_bad'] and not r['errors'] for r in rows),'rows':rows};(OUT/'report.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n');print('PASS' if report['all_passed'] else 'FAIL','portal theme matrix',len(rows));raise SystemExit(0 if report['all_passed'] else 1)
