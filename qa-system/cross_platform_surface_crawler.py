from pathlib import Path
import json, os, requests, traceback
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]
BASE=os.getenv('WSM_LIVE_URL','http://localhost:8788')
APP=BASE+'/wp-content/plugins/wp-store-manager/wsm-app/'
CACHE=Path('/home/user/.cache/wsm-live')
OUT=ROOT/'qa-system/artifacts/surface-crawler';OUT.mkdir(parents=True,exist_ok=True)
password=(CACHE/'admin-password').read_text().strip()
r=requests.post(BASE+'/wp-json/wsm/v1/auth/login',json={'identifier':'test_admin','password':password,'client_id':'qa_surface_crawler_'+str(__import__('time').time_ns()),'device_name':'QA surface crawler'},timeout=30);r.raise_for_status();session=r.json()
axe=Path('/home/user/.cache/wsm-vp-e2e/node_modules/axe-core/axe.min.js')
rows=[]
windows_mode=os.getenv('WSM_WINDOWS_APP')=='1'
viewports=[('windows-compact',1024,768),('windows',1366,768),('windows-large',1920,1080)] if windows_mode else [('mobile',390,844),('desktop',1366,768)]
only_viewport=os.getenv('WSM_VIEWPORT','').strip()
if only_viewport:viewports=[v for v in viewports if v[0]==only_viewport]
with sync_playwright() as pw:
 for engine in tuple(x.strip() for x in os.getenv('WSM_ENGINES','chromium,firefox,webkit').split(',') if x.strip()):
  browser=getattr(pw,engine).launch(**({'args':['--no-sandbox']} if engine=='chromium' else {}))
  for vp,w,h in viewports:
   ctx_opts={'viewport':{'width':w,'height':h},'service_workers':'block','reduced_motion':'reduce','locale':'fa-IR'}
   if windows_mode:ctx_opts['user_agent']='Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0.0.0 Safari/537.36'
   c=browser.new_context(**ctx_opts)
   if windows_mode:c.add_init_script("const nativeMM=window.matchMedia.bind(window);window.matchMedia=q=>q==='(display-mode: standalone)'?{matches:true,media:q,onchange:null,addListener(){},removeListener(){},addEventListener(){},removeEventListener(){},dispatchEvent(){return true}}:nativeMM(q);Object.defineProperty(navigator,'standalone',{value:true});")
   c.add_init_script('const s='+json.dumps(session)+';if(/^https?:$/.test(location.protocol)){localStorage.setItem("wsm_token",s.token);localStorage.setItem("wsm_refresh_token",s.refresh_token||"");localStorage.setItem("wsm_sign_key",s.signing_key);localStorage.setItem("wsm_device_id",String(s.device_id));localStorage.setItem("wsm_api",location.origin+"/wp-json/wsm/v1/");}')
   page=c.new_page();errors=[];server=[]
   page.on('pageerror',lambda e:errors.append(str(e)))
   page.on('console',lambda m: errors.append('console: '+m.text) if m.type=='error' and 'Failed to load resource' not in m.text else None)
   page.on('response',lambda x:server.append({'status':x.status,'url':x.url}) if x.status>=400 else None)
   row={'engine':engine,'viewport':vp,'width':w,'height':h,'surfaces':[]}
   try:
    page.goto(APP+'desktop.html',wait_until='domcontentloaded',timeout=30000);page.locator('#app-frame').wait_for(timeout=20000)
    page.wait_for_function("document.querySelectorAll('[data-app-id]').length>=24",timeout=30000)
    ids=page.locator('[data-app-id]').evaluate_all('(xs)=>xs.map(x=>x.dataset.appId).filter(Boolean)')
    ids=list(dict.fromkeys(ids))
    if len(ids)<24:raise AssertionError(f'expected at least 24 app surfaces, discovered {len(ids)}: {ids}')
    for appid in ids:
     if appid=='logout':continue
     item={'id':appid};print('SCROLL',engine,vp,appid,flush=True)
     try:
      page.evaluate("id=>document.querySelector('[data-app-id=\"'+CSS.escape(id)+'\"]')?.click()",appid);page.wait_for_timeout(450)
      frame=page.frame_locator('#app-frame');frame.locator('body').wait_for(state='attached',timeout=15000)
      # Exercise the document and every nested scroll container in both directions.
      scroll_metrics=frame.locator('body').evaluate('''b=>{const root=document.scrollingElement||document.documentElement,containers=[...b.querySelectorAll('*')].filter(e=>{const s=getComputedStyle(e);return /(auto|scroll)/.test(s.overflowY)&&e.scrollHeight>e.clientHeight+2}),rows=[];for(let i=0;i<20;i++)root.scrollTop=i%2?root.scrollHeight:0;for(const e of containers){const before=e.scrollTop;for(let i=0;i<12;i++)e.scrollTop=i%2?e.scrollHeight:0;e.scrollTop=e.scrollHeight;const bottom=e.scrollTop;e.scrollTop=0;rows.push({tag:e.tagName,id:e.id,cls:String(e.className).slice(0,100),before,bottom,max:e.scrollHeight-e.clientHeight,works:bottom>0||e.scrollHeight<=e.clientHeight+2})}root.scrollTop=0;return {documentMax:root.scrollHeight-root.clientHeight,containers:rows,broken:rows.filter(x=>!x.works)}}''')
      metrics=frame.locator('body').evaluate('''b=>{const all=[...b.querySelectorAll('*')],visible=all.filter(e=>{const s=getComputedStyle(e),r=e.getBoundingClientRect();return s.display!=='none'&&s.visibility!=='hidden'&&r.width>0&&r.height>0}),label=e=>(e.innerText||e.value||e.getAttribute('aria-label')||e.getAttribute('title')||e.getAttribute('placeholder')||e.labels?.[0]?.innerText||'').trim(),unlabeled=visible.filter(e=>/^(BUTTON|INPUT|SELECT|TEXTAREA)$/.test(e.tagName)&&!label(e));const ids=all.filter(e=>e.id),dups=[...new Set(ids.map(e=>e.id).filter((id,i,a)=>a.indexOf(id)!==i))],small=visible.filter(e=>/^(BUTTON|A|INPUT|SELECT|TEXTAREA)$/.test(e.tagName)&&!e.disabled&&(()=>{const r=e.getBoundingClientRect();return r.width<24||r.height<24})()).slice(0,20).map(e=>({tag:e.tagName,id:e.id,cls:String(e.className).slice(0,80),text:label(e).slice(0,50),w:Math.round(e.getBoundingClientRect().width),h:Math.round(e.getBoundingClientRect().height)})),clipped=visible.filter(e=>/^(BUTTON|A|LABEL|P|H[1-6])$/.test(e.tagName)&&e.scrollWidth>e.clientWidth+3&&['hidden','clip'].includes(getComputedStyle(e).overflowX)).slice(0,20).map(e=>({tag:e.tagName,cls:String(e.className).slice(0,80),text:label(e).slice(0,60),client:e.clientWidth,scroll:e.scrollWidth}));return {title:document.title,text:(b.innerText||'').trim().slice(0,120),documentOverflow:document.documentElement.scrollWidth>innerWidth+2,overflow:document.documentElement.scrollWidth>innerWidth+2?[{scrollWidth:document.documentElement.scrollWidth,innerWidth}]:[],unlabeled:unlabeled.length,unlabeledElements:unlabeled.slice(0,10).map(e=>({tag:e.tagName,type:e.type||'',id:e.id,cls:String(e.className).slice(0,100),html:e.outerHTML.slice(0,300)})),duplicateIds:dups,smallTargets:small,clippedText:clipped}}''')
      # Open semantically declared dialogs, scroll their own content, then close with Escape.
      dialog_metrics=frame.locator('body').evaluate('''async b=>{const triggers=[...b.querySelectorAll('[aria-haspopup="dialog"],[data-modal-target],[data-open-modal]')].filter(e=>{const r=e.getBoundingClientRect(),s=getComputedStyle(e);return r.width>0&&r.height>0&&s.display!=='none'&&s.visibility!=='hidden'}).slice(0,12),rows=[];for(const t of triggers){t.click();await new Promise(r=>setTimeout(r,30));const d=[...b.querySelectorAll('[role="dialog"],dialog,.modal,.modal-box')].find(e=>{const r=e.getBoundingClientRect(),s=getComputedStyle(e);return r.width>0&&r.height>0&&s.display!=='none'&&s.visibility!=='hidden'});if(d){const targets=[d,...d.querySelectorAll('*')].filter(e=>e.scrollHeight>e.clientHeight+2&&/(auto|scroll)/.test(getComputedStyle(e).overflowY));for(const e of targets){e.scrollTop=e.scrollHeight;const bottom=e.scrollTop;e.scrollTop=0;rows.push({trigger:(t.innerText||t.getAttribute('aria-label')||'').trim().slice(0,60),cls:String(e.className).slice(0,100),max:e.scrollHeight-e.clientHeight,works:bottom>0})}}document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}));await new Promise(r=>setTimeout(r,20))}return {triggers:triggers.length,rows,broken:rows.filter(x=>!x.works)}}''')
      item.update(metrics);item['scroll']=scroll_metrics;item['dialogs']=dialog_metrics;item['passed']=not metrics['overflow'] and metrics['unlabeled']==0 and not scroll_metrics['broken'] and not dialog_metrics['broken']
     except Exception as e:item.update(passed=False,error=str(e)[:500])
     row['surfaces'].append(item)
    # Run axe once in Chromium; layout/interaction checks still run in every engine.
    row['axe']=[]
    if engine=='chromium':
     frame=page.frame_locator('#app-frame');frame.locator('body').evaluate('(b,s)=>{const x=document.createElement("script");x.textContent=s;document.head.appendChild(x)}',axe.read_text())
     row['axe']=frame.locator('body').evaluate("async()=> (await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21aa']}})).violations.map(v=>({id:v.id,impact:v.impact,nodes:v.nodes.length}))")
    page.screenshot(path=str(OUT/f'{engine}-{vp}.png'),full_page=True)
    row['errors']=errors;row['server_5xx']=server;row['discovered_ids']=ids;row['passed']=all(x['passed'] for x in row['surfaces']) and not errors and not server and not [v for v in row['axe'] if v['impact'] in ('critical','serious')]
   except Exception:row['passed']=False;row['fatal']=traceback.format_exc()
   rows.append(row);(OUT/'report.partial.json').write_text(json.dumps({'rows':rows},ensure_ascii=False,indent=2)+'\n');print(('PASS' if row['passed'] else 'FAIL'),engine,vp,len(row.get('surfaces',[])),flush=True);c.close()
  browser.close()
report={'all_passed':all(r['passed'] for r in rows),'rows':rows};(OUT/'report.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n');raise SystemExit(0 if report['all_passed'] else 1)
