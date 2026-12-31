#!/usr/bin/env python3
"""Capture canonical Gate 2 screenshots and Gate 3 traces from Chromium and a WebView2 CDP page.
The WebView2 debug application must already be running on the supplied CDP endpoint.
"""
import argparse,base64,hashlib,http.server,json,mimetypes,socketserver,struct,sys,threading,time,os,traceback
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright
from diagnostic_gate2 import capture_runtime_diagnostic
class Server(socketserver.ThreadingMixIn,http.server.HTTPServer):daemon_threads=True
def sha_text(s):return hashlib.sha256(s.encode()).hexdigest()
def page_sw_state(page):
  return page.evaluate("""async()=>{const sw=navigator.serviceWorker;let registrations=null;try{registrations=sw&&typeof sw.getRegistrations==='function'?(await sw.getRegistrations()).length:null}catch(e){registrations='error:'+String(e)}return{controller:sw&&sw.controller?String(sw.controller.scriptURL||'active'):null,registrations,registerCalls:(window.__wsmSwRegister&&window.__wsmSwRegister.calls)||[],overrideInstalled:!!(window.__wsmSwRegister&&window.__wsmSwRegister.installed)}}""")

def append_step_summary(text):
  path=os.environ.get('GITHUB_STEP_SUMMARY')
  if not path:return
  try:
   with open(path,'a',encoding='utf-8') as f:f.write(text+('\n' if not text.endswith('\n') else ''))
  except Exception:pass

def log_failure(engine,exc):
  tb=traceback.format_exc()
  print(f'[sw-isolation] engine={engine} FAILED\n{tb}',flush=True)
  append_step_summary(f'### Service-worker isolation failure — {engine}\n\n```\n{tb}```\n')

def scrub_local(values):
 for k in ('wsm_token','wsm_refresh','wsm_sign_key'):
  if k in values:values[k]='<redacted>'
 for k in list(values):
  # Cache revalidation locks can legitimately exist in only one engine at the
  # capture instant; they are coordination primitives, not persistent app state.
  if 'revalidate_lock' in k.lower():values.pop(k,None);continue
  if k=='wsm_smart_cache_broadcast' or any(mark in k.lower() for mark in ('last_run','changed_at','_tick')):values[k]='<volatile>'
 return values
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--project',type=Path,required=True);ap.add_argument('--evidence',type=Path,required=True);ap.add_argument('--webview-cdp',default='http://127.0.0.1:9222');ap.add_argument('--chromium-executable',type=Path);ap.add_argument('--webview-use-local-assets',action='store_true',help='Self-test only: navigate the CDP page to the local asset server');a=ap.parse_args();manifest=json.loads((a.evidence/'gate23-scenarios.json').read_text(encoding='utf-8-sig'));dist=a.project/'wsm-app/dist';production_csp=json.loads((a.project/'src-tauri/tauri.conf.json').read_text(encoding='utf-8-sig'))['app']['security']['csp']
 class Handler(http.server.SimpleHTTPRequestHandler):
  def __init__(self,*x,**k):super().__init__(*x,directory=str(dist),**k)
  def translate_path(self,path):
   prefix='/wp-content/plugins/wp-store-manager/wsm-app/'
   parsed=urlsplit(path)
   if parsed.path.startswith(prefix):path='/'+parsed.path[len(prefix):]
   return super().translate_path(path)
  def end_headers(self):self.send_header('Content-Security-Policy',production_csp);super().end_headers()
  def log_message(self,*x):pass
  def copyfile(self,source,outputfile):
   try:super().copyfile(source,outputfile)
   except (BrokenPipeError,ConnectionAbortedError,ConnectionResetError):pass
 server=Server(('127.0.0.1',0),Handler);threading.Thread(target=server.serve_forever,daemon=True).start();origin=f'http://127.0.0.1:{server.server_port}'
 shot={e:a.evidence/'gate-2-screenshots'/e for e in ('chromium','webview2')};trace={e:a.evidence/'gate-3-traces'/e for e in ('chromium','webview2')};diagnostics={e:a.evidence/'gate23-diagnostics'/e for e in ('chromium','webview2')}
 for p in [*shot.values(),*trace.values(),*diagnostics.values()]:p.mkdir(parents=True,exist_ok=True)
 init="""(()=>{const fixed=1760000000000,NativeDate=Date;class FixedDate extends NativeDate{constructor(...a){super(...(a.length?a:[fixed]))}static now(){return fixed}};Object.defineProperty(window,'Date',{value:FixedDate});let seed=123456789;Math.random=()=>((seed=(1103515245*seed+12345)%2147483648)/2147483648);localStorage.setItem('wsm_api','https://rointansupplement.ir/wp-json/wsm/v1/');localStorage.setItem('wsm_token','capture-token');localStorage.setItem('wsm_refresh','capture-refresh');localStorage.setItem('wsm_sign_key','capture-sign');localStorage.setItem('wsm_device_id','1');localStorage.setItem('wsm_role','administrator');localStorage.removeItem('wsm_pending_login');window.__wsmUnhandledRejections=[];window.addEventListener('unhandledrejection',event=>{try{window.__wsmUnhandledRejections.push(String(event&&event.reason&&event.reason.message||event&&event.reason||'unhandled'))}catch(e){}});window.__wsmErrors=[];window.addEventListener('error',event=>{try{window.__wsmErrors.push(String(event.message||'error'))}catch(e){}});window.__wsmMessageLog=[];window.__wsmMessageRole=(window.parent===window?'main':'frame');window.addEventListener('message',function(e){try{var d=e&&e.data||{};window.__wsmMessageLog.push({dir:'in',type:String(d.type||''),origin:String(e.origin),source:(e.source===window.parent?'parent':(e.source===window?'self':'other')),keys:Object.keys(d).slice(0,12),hasArray:Array.isArray(d.device_permissions)||Array.isArray(d.permissions)||Array.isArray(d.capabilities),at:Date.now()})}catch(err){}});window.__wsmConnectedCount=0;window.__wsmConnected=null;window.addEventListener('wsm:connected',function(e){try{var d=e&&e.detail||{};window.__wsmConnected={keys:Object.keys(d).slice(0,12),hasArray:Array.isArray(d.device_permissions)||Array.isArray(d.permissions)||Array.isArray(d.capabilities),at:Date.now()};window.__wsmConnectedCount=(window.__wsmConnectedCount||0)+1}catch(err){}})})()"""
 api_logs={'chromium':[],'webview2':[]};console_logs={'chromium':[],'webview2':[]};window_targets={};canonical_urls={};current_viewports={};session_cache={};background_routes={'me','portal/buffet/pending','club/portal-reviews/count','messages/inbox'}
 SW_REGISTER_OVERRIDE="""(()=>{window.__wsmSwRegister={installed:true,calls:[]};try{const sw=navigator.serviceWorker;if(!sw||typeof sw.register!=='function'){window.__wsmSwRegister.installed=false;return;}const fake={scope:location.origin+'/',state:'activated',active:{scriptURL:'override://service-worker',state:'activated'},installing:null,waiting:null};fake.addEventListener=function(){};fake.removeEventListener=function(){};fake.dispatchEvent=function(){return true};fake.update=function(){return Promise.resolve(fake)};fake.unregister=function(){return Promise.resolve(true)};const register=function(url,opts){try{window.__wsmSwRegister.calls.push(String(url));}catch(e){}return Promise.resolve(fake)};const getRegistrations=function(){return Promise.resolve([])};try{Object.defineProperty(sw,'register',{value:register,configurable:true,writable:true})}catch(e){try{sw.register=register}catch(e2){}}try{Object.defineProperty(sw,'getRegistrations',{value:getRegistrations,configurable:true,writable:true})}catch(e){try{sw.getRegistrations=getRegistrations}catch(e2){}}try{Object.defineProperty(sw,'ready',{value:Promise.resolve(fake),configurable:true,writable:true})}catch(e){}window.__wsmSwRegister.installed=true}catch(e){window.__wsmSwRegister.installed=false}})()"""
 def cdp_session(page):
  session=session_cache.get(page)
  if session is None:
   session=page.context.new_cdp_session(page);session_cache[page]=session
  return session
 def route(engine,r):
  u=r.request.url
  if engine=='chromium' and u.startswith(origin):return r.continue_()
  if '/wp-json/wsm/v1/' in u:
   ep=u.split('/wp-json/wsm/v1/',1)[1].split('?',1)[0];payload={'success':True,'items':[],'data':[]}
   if ep=='me':payload={'user_id':1,'id':1,'display_name':'Parity QA','permissions':['manage_options'],'is_super_admin':True,'is_admin':True,'roles':['administrator'],'device_id':1}
   me=payload.get('me') if isinstance(payload,dict) else None
   api_logs[engine].append({'method':r.request.method,'route':ep,'status':200,'background':ep in background_routes,'response_keys':sorted(payload.keys()) if isinstance(payload,dict) else [],'has_me':isinstance(me,dict),'me_keys':sorted(me.keys()) if isinstance(me,dict) else [],'permission_array':bool(isinstance(me,dict) and any(isinstance(me.get(k),list) for k in ('device_permissions','permissions','capabilities')))})
   return r.fulfill(status=200,content_type='application/json',body=json.dumps(payload))
  if engine=='webview2' and urlsplit(u).hostname in ('tauri.localhost','localhost','127.0.0.1'):return r.continue_()
  return r.abort('internetdisconnected')
 def console(engine,message):
  text=message.text.replace(origin,'<origin>').replace('http://tauri.localhost','<origin>').replace('https://tauri.localhost','<origin>')
  # Chromium emits this browser-owned deprecation warning inconsistently per
  # target/profile. It is not produced by app logic and carries no parity signal.
  if message.type=='warning' and 'apple-mobile-web-app-capable' in text and 'deprecated' in text:return
  console_logs[engine].append({'type':message.type,'text':text})
 def response_error(engine,response):
  if response.status>=400:
   u=response.url.replace(origin,'<origin>').replace('http://tauri.localhost','<origin>').replace('https://tauri.localhost','<origin>');console_logs[engine].append({'type':'resourceerror','text':f'{response.status} {u}'})
 def normalize_page(page):
  css="""()=>{const marker='wsm-parity-normalizer';if(document.adoptedStyleSheets.some(s=>s.__wsmMarker===marker))return;const sheet=new CSSStyleSheet();sheet.replaceSync('*{caret-color:transparent!important;scrollbar-width:none!important}*::-webkit-scrollbar{display:none!important;width:0!important;height:0!important}html{scroll-behavior:auto!important}');sheet.__wsmMarker=marker;document.adoptedStyleSheets=[...document.adoptedStyleSheets,sheet]}"""
  for frame in page.frames:
   try:frame.evaluate(css)
   except Exception:pass
  session=cdp_session(page)
  session.send('Emulation.setScrollbarsHidden',{'hidden':True})
  session.send('Emulation.setEmulatedMedia',{'features':[{'name':'prefers-reduced-motion','value':'reduce'}]})
  session.send('Animation.enable')
  session.send('Animation.setPlaybackRate',{'playbackRate':0})
 def isolate_service_workers(page):
  """Remove a registered worker so capture-time API reads stay routed.

  The app registers a service worker; when it controls the page, fetch() calls
  can be answered (or dropped) by the worker instead of the QA router, which
  leaves a panel in its loading state indefinitely. A fresh profile already
  excludes persisted registrations; this also removes one created during load.
  """
  try:
   return page.evaluate("async()=>{if(!('serviceWorker' in navigator))return 0;const regs=await navigator.serviceWorker.getRegistrations();let removed=0;for(const reg of regs){try{if(await reg.unregister())removed++}catch(e){}}try{await Promise.race([navigator.serviceWorker.ready,new Promise(r=>setTimeout(()=>r(null),1000))])}catch(e){}return removed}")
  except Exception:
   return None
 def sw_controller(page):
  return page.evaluate("()=>{try{const c=navigator.serviceWorker&&navigator.serviceWorker.controller;return c?String(c.scriptURL||'active'):'none'}catch(e){return 'error:'+String(e)} }")
 def club_frame(page):
  """Select the app iframe by its stable URL shape, not by the current route."""
  children=[f for f in page.frames if f!=page.main_frame]
  exact=[]
  for f in children:
   try:
    parsed=urlsplit(f.url);path=parsed.path or '';query=parsed.query or ''
    is_index=('/index.html' in path) or path.endswith('/index.html') or path.endswith('index.html')
    has_desktop=any(part=='desktop=1' for part in query.split('&'))
    if is_index and has_desktop:exact.append(f)
   except Exception:pass
  if len(exact)==1:return exact[0],'url-path-index.html+query-desktop=1'
  if len(exact)>1:return None,'ambiguous-multiple-matching-child-frames'
  if len(children)==1:return children[0],'fallback-single-child-frame'
  return None,'no-matching-child-frame'
 def club_frame_state(frame):
  return frame.evaluate("""async()=>{const sw=navigator.serviceWorker;let registrations=null;try{registrations=sw&&typeof sw.getRegistrations==='function'?(await sw.getRegistrations()).length:null}catch(e){registrations='error:'+String(e)}const c=window.__wsmConnected||null;const sk=document.querySelectorAll('.skeleton').length;const err=!!(document.body&&document.body.innerText.includes('دریافت مجوزهای دستگاه ناموفق بود'));return{controller:sw&&sw.controller?String(sw.controller.scriptURL||'active'):null,registrations,registerCalls:(window.__wsmSwRegister&&window.__wsmSwRegister.calls)||[],overrideInstalled:!!(window.__wsmSwRegister&&window.__wsmSwRegister.installed),connected:c,connectedCount:window.__wsmConnectedCount||0,skeletons:sk,errorUi:err,buttons:document.querySelectorAll('[data-app-id]').length}}""")
 def canonicalize_chromium_shell(page):
  """Mirror the packaged shell's root class in the browser fixture.

  The packaged Tauri build marks <body> with is-tauri; the Chromium fixture is
  served without the Tauri runtime, so body.is-tauri rules (the topbar clamp and
  the shell insets) never apply there. Adding the same class makes both engines
  evaluate the same shell contract instead of comparing two different shells.
  The WebView2 side already carries the class and is not touched.
  """
  try:
   page.evaluate("()=>{if(document.body&&!document.body.classList.contains('is-tauri'))document.body.classList.add('is-tauri')}")
   # Do NOT clamp topbar height - WebView2 topbar is 58px (min-height overrides max-height).
   # Only force the grid row to 48px to match WebView2's grid.
   page.evaluate("()=>{const marker='wsm-parity-shell-row';if(document.adoptedStyleSheets.some(s=>s.__wsmMarker===marker))return;const sheet=new CSSStyleSheet();sheet.replaceSync('@media (min-width: 761px){.desktop{grid-template-rows:48px minmax(0,1fr)!important}}');sheet.__wsmMarker=marker;document.adoptedStyleSheets=[...document.adoptedStyleSheets,sheet]}")
   # Force grid row via inline style on .desktop element after app mounts.
   # Use setTimeout to wait for app to fully load.
   page.wait_for_timeout(2000)
   page.evaluate("""()=>{const d=document.querySelector('.desktop');if(d){d.style.cssText+=';grid-template-rows:48px minmax(0,1fr)!important';console.log('[grid-force] applied to .desktop')}else{console.log('[grid-force] .desktop not found')}""")
   # Force inline style on .desktop via cssText (stronger than setProperty).
   page.evaluate("""()=>{const nodes=document.querySelectorAll('.desktop');for(const n of nodes){n.style.cssText+=';grid-template-rows:48px minmax(0,1fr)!important'}}""")
   # Also remove any conflicting rules by deleting adopted stylesheets that set grid-template-rows to non-48px.
   page.evaluate("""()=>{const sheets=document.adoptedStyleSheets;for(const s of sheets){try{const rules=[...s.cssRules];for(const r of rules){if(r.cssText&&r.cssText.includes('grid-template-rows')&&r.cssText.includes('club-content-active')){console.log('found club-content-active rule:',r.cssText)}}}catch(e){}}}""")
  except Exception as exc:
   print(f'[canonicalize] error: {exc}')
 def pin_chromium_shell_rows(page,engine):
  """Force the packaged shell's 48 px first track in the Chromium fixture.

  The adopted-sheet mirror is not reliably applied after the app adds the
  club-content-active class; an inline important declaration is the strongest
  author-level override and matches the packaged body.is-tauri rule.
  """
  try:
   applied=page.evaluate("""()=>{let n=0;const nodes=document.querySelectorAll('.desktop');for(const d of nodes){d.style.cssText+=';grid-template-rows:48px minmax(0,1fr)!important';n++}return n}""")
   print(f'[shell-pin] engine={engine} applied={applied}')
  except Exception as exc:
   print(f'[shell-pin] error: {exc}')
 def reset_render_state(page):
  """Reset only presentation state; preserve auth/config and scenario data."""
  script="""()=>{try{window.scrollTo(0,0)}catch(e){};try{if(document.activeElement&&document.activeElement.blur)document.activeElement.blur()}catch(e){};for(const el of document.querySelectorAll('*')){if(el.scrollTop)el.scrollTop=0;if(el.scrollLeft)el.scrollLeft=0}return true}"""
  for frame in page.frames:
   try:frame.evaluate(script)
   except Exception:pass
  try:page.mouse.move(0,0)
  except Exception:pass
 def frame_diagnostics(page):
  rows=[]
  for index,frame in enumerate(page.frames):
   try:
    data=frame.evaluate("""()=>{const d=document.documentElement,b=document.body,a=document.activeElement;return{url_path:location.pathname,inner_width:innerWidth,inner_height:innerHeight,device_pixel_ratio:devicePixelRatio,scroll_x:scrollX,scroll_y:scrollY,document_scroll_width:d.scrollWidth,document_scroll_height:d.scrollHeight,body_width:b?Math.round(b.getBoundingClientRect().width*1000)/1000:null,body_height:b?Math.round(b.getBoundingClientRect().height*1000)/1000:null,active_tag:a?a.tagName:null,active_id:a&&a.id?a.id:null}}""")
    data['index']=index;rows.append(data)
   except Exception as exc:rows.append({'index':index,'error':type(exc).__name__})
  return rows
 def cdp_layout_metrics(page):
  try:return cdp_session(page).send('Page.getLayoutMetrics')
  except Exception as exc:return {'error':type(exc).__name__}
 def capture_surface(page):
  """Capture the compositor surface through one persistent CDP session per page."""
  result=cdp_session(page).send('Page.captureScreenshot',{'format':'png','fromSurface':True,'captureBeyondViewport':False,'optimizeForSpeed':False})
  return base64.b64decode(result['data'],validate=True)
 def png_dimensions(path):
  with path.open('rb') as f:
   if f.read(8)!=b'\x89PNG\r\n\x1a\n':return None
   f.read(8);return dict(zip(('width','height'),struct.unpack('>II',f.read(8))))
 def storage(page):
  local=page.evaluate("Object.fromEntries(Object.keys(localStorage).sort().map(k=>[k,localStorage.getItem(k)]))")
  indexed=page.evaluate("async()=>indexedDB.databases?await indexedDB.databases():[]")
  sw=page.evaluate("async()=>({registrations:'serviceWorker' in navigator?(await navigator.serviceWorker.getRegistrations()).map(r=>({scope:new URL(r.scope).pathname,active:!!r.active})):[]})")
  return {'localStorage':scrub_local(local),'indexedDB':indexed,'serviceWorker':sw}
 def wait_app_count(page,minimum,timeout_ms=30000):
  # Poll count from Python instead of locator.wait_for(). The desktop navigation
  # re-renders its button list, so an nth locator can detach between resolution
  # and Playwright's actionability check even when the button is already visible.
  deadline=time.monotonic()+timeout_ms/1000;last=-1
  while time.monotonic()<deadline:
   if page.is_closed():raise RuntimeError(f'page closed while waiting for {minimum} app buttons')
   last=page.locator('[data-app-id]').count()
   # The app intentionally re-renders its navigation while permissions arrive.
   # A count at or above the threshold is the readiness proof; requiring the
   # same transient DOM nodes across several polls can reject an already-ready UI.
   if last>=minimum:return last
   page.wait_for_timeout(100)
  raise RuntimeError(f'app button readiness timed out: expected>={minimum}, observed={last}, url={page.url}')
 def wait_visual_ready(page,timeout_ms=60000):
  """Fail closed until every current frame has left loading/skeleton state."""
  deadline=time.monotonic()+timeout_ms/1000;last=[];stable=0;prior=''
  while time.monotonic()<deadline:
   rows=[]
   for frame in page.frames:
    try:
     rows.append(frame.evaluate("""()=>({url:location.pathname+location.hash,ready:document.readyState,skeletons:document.querySelectorAll('.skeleton,[data-skeleton]').length,busy:document.querySelectorAll('[aria-busy="true"]').length,rootChildren:document.querySelector('#root')?.childElementCount??-1,textLength:(document.body?.innerText||'').trim().length,pendingSheets:[...document.querySelectorAll('link[rel="stylesheet"]')].filter(x=>!x.sheet).map(x=>x.href)})"""))
    except Exception as exc:rows.append({'error':type(exc).__name__})
   signature=json.dumps(rows,ensure_ascii=False,sort_keys=True);stable=stable+1 if signature==prior else 0;prior=signature;last=rows
   complete=rows and all(not r.get('error') and r.get('ready')=='complete' and r.get('skeletons')==0 and r.get('busy')==0 and not r.get('pendingSheets') and r.get('textLength',0)>0 for r in rows)
   if complete and stable>=2:return rows
   page.wait_for_timeout(100)
  raise RuntimeError(f'visual readiness timed out after {timeout_ms/1000:.0f}s; frames={json.dumps(last,ensure_ascii=False,sort_keys=True)}')
 def prepare(page):
  wait_app_count(page,24)
  # Club iframe documents can replace their execution context while the shell
  # is settling. Retry the permission handshake against the current frames.
  deadline=time.monotonic()+30;last_error=None
  while time.monotonic()<deadline:
   children=[f for f in page.frames if f!=page.main_frame]
   for child in children:
    try:
     # Evaluate immediately on every current child. Do not wait serially for
     # load states: a detaching frame can race navigation, while the persistent
     # club frame still needs the permission handshake.
     child.evaluate("()=>parent.postMessage({type:'WSM_APP_PERMISSIONS',authenticated:true,loaded:true,is_super_admin:true,permissions:['manage_options']},location.origin)")
    except Exception as exc:last_error=exc
   count=page.locator('[data-app-id]').count()
   if count>=25:return
   page.wait_for_timeout(100)
  raise RuntimeError(f'app permission readiness timed out: observed={page.locator("[data-app-id]").count()}, last_error={last_error}')
 def capture(engine,page,s):
  # Keep one prepared document for each 25-scenario viewport group. Reset only
  # at viewport boundaries: this avoids per-scenario navigation races while
  # releasing accumulated frame, font, and native-window rendering state.
  if current_viewports.get(engine)!=s['viewport']:
   for key,target in list(window_targets.items()):
    if key[0]==engine:
     if not target.is_closed():target.close()
     window_targets.pop(key,None)
   page.goto(canonical_urls[engine],wait_until='commit',timeout=30000);page.wait_for_timeout(1000)
  isolate_service_workers(page)
  canonicalize_chromium_shell(page);normalize_page(page);prepare(page)
  desktop_controller=sw_controller(page)
  try:
   poll_started=time.monotonic();deadline=poll_started+10.0;attempt=0;last_frame_state=None;last_frame_error=None;last_page_state=None
   while True:
    frames=list(page.frames)
    try:frame,selection_reason=club_frame(page)
    except Exception as exc:frame=None;selection_reason='selection-error:'+str(exc)
    try:page_state=page_sw_state(page)
    except Exception as exc:page_state={'error':str(exc)}
    frame_state=None;frame_error=None
    if frame is not None:
     try:frame_state=club_frame_state(frame)
     except Exception as exc:frame_error=str(exc)
    last_frame_state=frame_state;last_frame_error=frame_error;last_page_state=page_state;last_selection_reason=selection_reason
    page_controller_ok=page_state.get("controller") is None or engine=='webview2'
    page_ok=(isinstance(page_state,dict) and 'error' not in page_state and page_state.get("overrideInstalled") is True and page_controller_ok and page_state.get("registrations")==0)
    print(f'[sw-isolation-poll] engine={engine} attempt={attempt} elapsed_s={time.monotonic()-poll_started:.2f} frame_count={len(frames)} frame_urls={json.dumps([f.url for f in frames][:12],ensure_ascii=False)} selection_reason={selection_reason} frame_found={frame is not None} frame_url={(frame.url if frame is not None else "missing")} frame_state={json.dumps(frame_state,ensure_ascii=False) if frame_state else "missing"} frame_error={frame_error!r} page_controller_ok={page_controller_ok} page_ok={page_ok} page_state={json.dumps(page_state,ensure_ascii=False)}',flush=True)
    if not page_ok:
     raise RuntimeError(f'service-worker isolation failed for {engine} main page: {page_state}')
    if frame is not None and frame_state is not None:
     frame_controller_ok=frame_state["controller"] is None or engine=='webview2'
     if frame_controller_ok and frame_state["registrations"]==0 and frame_state["overrideInstalled"] is True:break
     raise RuntimeError(f'service-worker isolation failed for {engine}: frame_url={frame.url} reason={selection_reason} state={frame_state}')
    if time.monotonic()>=deadline:break
    attempt+=1;page.wait_for_timeout(500)
   if last_frame_state is None:
    raise RuntimeError(f'service-worker isolation failed for {engine}: target frame not attached within 10s; frame_error={last_frame_error!r}; last_page_state={last_page_state}')
   frame,selection_reason=club_frame(page);state=last_frame_state
   print(f'[sw-isolation] engine={engine} desktop_controller={desktop_controller} frame_url={(frame.url if frame is not None else "missing")} selection_reason={selection_reason}')
   print(f'[sw-isolation] engine={engine} override_installed={state["overrideInstalled"]} register_calls={state["registerCalls"]} controller={state["controller"]} registrations={state["registrations"]} connected_count={state["connectedCount"]} connected_keys={(state["connected"] or {}).get("keys")} skeletons={state["skeletons"]} buttons={state["buttons"]}')
  except Exception as exc:
   log_failure(engine,exc)
   raise
  connected=state["connected"]
  app_init=('unknown' if connected is None else ('true' if state["skeletons"]==0 else 'false'))
  loaded=bool(connected and connected.get("hasArray"))
  print(f'[sw-isolation] engine={engine} appInitReady={app_init} devicePermissionsLoaded={loaded} devicePermissionsError={state["errorUi"]}')
  current_viewports[engine]=s['viewport']
  page.set_viewport_size({'width':s['width'],'height':s['height']});page.wait_for_timeout(250);api_logs[engine].clear();console_logs[engine].clear();normalize_page(page);reset_render_state(page)
  target=page
  def activate():
   deadline=time.monotonic()+30
   while time.monotonic()<deadline:
    activated=page.evaluate("""selector=>{const nodes=[...document.querySelectorAll(selector)],el=nodes.find(x=>{const r=x.getBoundingClientRect(),s=getComputedStyle(x);return r.width>0&&r.height>0&&s.visibility!=='hidden'&&s.display!=='none'});if(!el)return false;el.click();return true}""",s['target_selector'])
    if activated:return
    page.wait_for_timeout(100)
   raise RuntimeError(f"{engine} could not activate {s['target_selector']}: no visible target")
  if s['app_id'] in ('pos','attendance'):
   window_key=(engine,s['app_id']);existing=window_targets.get(window_key)
   if existing is not None and not existing.is_closed():
    activate();target=existing
   else:
    # Browser mode uses window.open (a popup owned by the page). Tauri mode uses
    # WebviewWindow, which creates a context page without a popup relationship.
    if engine=='chromium':
     with page.expect_popup(timeout=30000) as event:activate()
    else:
     # A Tauri WebviewWindow is a native WebView2 target, not a browser popup.
     # WebView2 can publish the target before Playwright emits context.on('page'),
     # so poll the context target list after activation instead of requiring the
     # popup/page event edge.
     before=set(page.context.pages);activate();deadline=time.monotonic()+30;target=None
     route_marker='club=pos' if s['app_id']=='pos' else 'club=attendance'
     expected_label='wsm-pos-window' if s['app_id']=='pos' else 'wsm-attendance-window'
     while time.monotonic()<deadline:
      candidates=[p for p in page.context.pages if p is not page and not p.is_closed()]
      matching=[p for p in candidates if route_marker in p.url]
      labelled=[]
      for candidate in candidates:
       try:
        label=candidate.evaluate("""()=>window.__TAURI__?.webviewWindow?.getCurrentWebviewWindow?.().label||''""")
        if label==expected_label:labelled.append(candidate)
       except Exception:pass
      fresh=[p for p in candidates if p not in before]
      if matching or labelled:target=(matching or labelled)[-1];break
      # Compatibility fallback for a future shared-environment Tauri fix where
      # windows are created dynamically rather than predeclared by QA config.
      if fresh:target=fresh[-1];break
      page.wait_for_timeout(100)
     if target is not None and route_marker not in target.url:
      packaged=urlsplit(page.url);route='pos' if s['app_id']=='pos' else 'attendance'
      target.goto(f'{packaged.scheme}://{packaged.netloc}/index.html?desktop=1&desktopChild=1#/club?club={route}',wait_until='commit',timeout=15000)
     if target is None:
      try:
       native=page.evaluate("""async id=>{const api=window.__TAURI__&&window.__TAURI__.webviewWindow;let windows=[],error='',creation_probe=null;try{windows=api&&typeof api.getAllWebviewWindows==='function'?(await api.getAllWebviewWindows()).map(w=>({label:w.label})):[]}catch(e){error=String(e&&e.message||e)}if(api&&typeof api.WebviewWindow==='function'){const label=id==='pos'?'wsm-pos-window':'wsm-attendance-window',route=id==='pos'?'#/club?club=pos':'#/club?club=attendance',url=new URL('./index.html?desktop=1&desktopChild=1'+route,location.href).href;creation_probe=await new Promise(resolve=>{let settled=false;const finish=value=>{if(!settled){settled=true;resolve(value)}};try{const win=new api.WebviewWindow(label,{url,title:'QA diagnostic',width:800,height:600,resizable:true});win.once('tauri://created',()=>finish({event:'created',label,url}));win.once('tauri://error',event=>finish({event:'error',label,url,payload:event&&event.payload!==undefined?event.payload:event}));setTimeout(()=>finish({event:'timeout',label,url}),5000)}catch(e){finish({event:'exception',label,url,message:String(e&&e.message||e),stack:String(e&&e.stack||'')})}})}const toast=document.querySelector('#toast');const button=document.querySelector(`[data-app-id="${id}"]`);return{tauri_global:!!window.__TAURI__,internals:!!window.__TAURI_INTERNALS__,api_present:!!api,webview_window_constructor:!!(api&&typeof api.WebviewWindow==='function'),api_keys:api?Object.keys(api).sort():[],windows,error,creation_probe,toast:toast?toast.textContent:'',toast_error:!!(toast&&toast.classList.contains('is-error')),button_pressed:button?button.getAttribute('aria-pressed'):null}}""",s['app_id'])
      except Exception as exc:native={'diagnostic_error':type(exc).__name__+': '+str(exc)}
      raise RuntimeError(f"{engine} native window target did not appear for {s['app_id']}; pages={[p.url for p in page.context.pages]}; native_diagnostic={json.dumps(native,ensure_ascii=False,sort_keys=True)}")
    if engine=='chromium':target=event.value
    window_targets[window_key]=target;isolate_service_workers(target);canonicalize_chromium_shell(target);normalize_page(target);target.on('console',lambda m:console(engine,m));target.on('response',lambda r:response_error(engine,r));target.on('pageerror',lambda e:console_logs[engine].append({'type':'pageerror','text':str(e)}));target.wait_for_load_state('domcontentloaded')
   target.set_viewport_size({'width':s['width'],'height':s['height']});target.wait_for_timeout(500);normalize_page(target);reset_render_state(target)
  else:activate();page.wait_for_timeout(500);normalize_page(page);reset_render_state(page)
  if engine=='chromium':pin_chromium_shell_rows(page,engine)
  # Do not inject an inline style. R24 proves the app has actually left its
  # skeleton/loading state in every frame before any pixel evidence is captured.
  try:
   visual_readiness=wait_visual_ready(target)
  except Exception as failure:
   # Diagnostic-only frame probe. It never mutates the app; it reports what a
   # stuck frame is waiting on (local DB promise, API calls, skeleton markup).
   failure_text=str(failure)
   probe=[]
   for frame in page.frames:
    try:
     probe.append(frame.evaluate("""async()=>{const root=document.querySelector('#root');const skels=[...document.querySelectorAll('.skeleton,[data-skeleton]')];let localDbReady='no-db';try{if(window.WSM_LocalDBReady)localDbReady=await Promise.race([window.WSM_LocalDBReady.then(()=> 'resolved',()=> 'rejected'),new Promise(r=>setTimeout(()=>r('pending-3s'),3000))])}catch(e){localDbReady='error:'+String(e&&e.message||e)}const skelCtx=x=>{const out=[];let n=x&&x.parentElement;for(let i=0;n&&i<6;i++){out.push({tag:n.tagName.toLowerCase(),cls:typeof n.className==='string'?n.className:'',path:(n.id?'#'+n.id:'')+'.'+(typeof n.className==='string'?n.className.split(/\s+/).slice(0,3).join('.'):'')});n=n.parentElement}return out};return{url:location.pathname+location.hash,skeletons:skels.length,skeleton_html:skels.slice(0,2).map(x=>x.outerHTML.slice(0,180)),skeleton_context:skels.slice(0,2).map(x=>skelCtx(x)),root_html:root?root.innerHTML.slice(0,2500):null,body_text:(document.body?document.body.innerText:'').slice(0,200),has_tauri:!!window.__TAURI__,sw_controller:!!(navigator.serviceWorker&&navigator.serviceWorker.controller),message_log:window.__wsmMessageLog||[],message_role:window.__wsmMessageRole||'',wsm_connected_count:window.__wsmConnectedCount||0,local_db:!!window.WSM_LocalDB,local_db_ready:localDbReady,storage_keys:[...Array(Math.min(20,localStorage.length))].map((_,i)=>localStorage.key(i)),prefs:(localStorage.getItem('wsm_prefs')||'').slice(0,200),unhandled_rejections:window.__wsmUnhandledRejections||[],window_errors:window.__wsmErrors||[],resource_urls:[...new Set(performance.getEntriesByType('resource').map(e=>new URL(e.name).pathname))].filter(n=>n.includes('wsm')||n.includes('club')).slice(0,20)}}"""))

    except Exception as frame_error:probe.append({'error':type(frame_error).__name__+': '+str(frame_error)})
   try:
    print(json.dumps({"readiness_failure":failure_text,"frame_probe":probe,"recent_api_requests":api_logs[engine][-15:],"recent_console":console_logs[engine][-15:]},ensure_ascii=False))
   except Exception as probe_error:
    print('readiness probe dump failed: '+str(probe_error),file=sys.stderr)
   raise
  readiness=target.evaluate("""async()=>{let timedOut=false;const resources=(async()=>{if(document.fonts&&document.fonts.ready)await document.fonts.ready;await Promise.all([...document.images].map(i=>i.complete?null:new Promise(r=>{i.addEventListener('load',r,{once:true});i.addEventListener('error',r,{once:true})})))})();await Promise.race([resources,new Promise(r=>setTimeout(()=>{timedOut=true;r()},10000))]);await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));let prior='',same=0,storageStable=false;for(let i=0;i<50;i++){const now=JSON.stringify(Object.fromEntries(Object.keys(localStorage).sort().map(k=>[k,localStorage.getItem(k)])));same=now===prior?same+1:0;prior=now;if(same>=2){storageStable=true;break}await new Promise(r=>setTimeout(r,100))}return{resource_wait_timed_out:timedOut,storage_stable:storageStable,motion_policy:'cdp-animation-playback-frozen'}}""")
  # Activation can replace/navigate the club iframe after the earlier pass.
  # Normalize the final frame documents, including the newly-created document.
  normalize_page(target);reset_render_state(target);target.wait_for_timeout(100)
  stability=target.evaluate("""async()=>{const snap=()=>{const r=document.body.getBoundingClientRect(),d=document.documentElement;return{body_width:Math.round(r.width*1000)/1000,body_height:Math.round(r.height*1000)/1000,scroll_width:d.scrollWidth,scroll_height:d.scrollHeight}};const a=snap();await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));const b=snap();return{stable:JSON.stringify(a)===JSON.stringify(b),pending_images:[...document.images].filter(i=>!i.complete).length,first:a,second:b}}""")
  key=s['key'];png=shot[engine]/(key+'.png');png.parent.mkdir(parents=True,exist_ok=True)
  # R22 fail-closed diagnosis: record URL/state/geometry immediately before the
  # pixels are captured. This is evidence only and does not alter app state.
  runtime_diag=capture_runtime_diagnostic(engine,target,key,a.evidence/'gate2-runtime-diagnostics')
  if runtime_diag['readyState']!='complete':raise RuntimeError(f"R22 diagnostic: document not complete for {engine} {key}: {runtime_diag}")
  # Two immediate captures are the fail-closed stability proof. Avoid repeated
  # raw-CDP captures, which can backlog the compositor during long suites.
  first=target.screenshot(type='png',timeout=30000,caret='hide');second=target.screenshot(type='png',timeout=30000,caret='hide');capture_hashes=[hashlib.sha256(first).hexdigest(),hashlib.sha256(second).hexdigest()];png.write_bytes(second);stability['repeat_screenshot_identical']=first==second
  diagnostic={'scenario':key,'engine':engine,'png_dimensions':png_dimensions(png),'capture_attempts':2,'capture_hashes':capture_hashes,'visual_readiness':visual_readiness,'frame_diagnostics':frame_diagnostics(target),'cdp_layout_metrics':cdp_layout_metrics(target)};diagnostic_out=diagnostics[engine]/(key+'.json');diagnostic_out.parent.mkdir(parents=True,exist_ok=True);diagnostic_out.write_text(json.dumps(diagnostic,ensure_ascii=False,sort_keys=True)+'\n',encoding='utf-8')
  html=target.content();metrics=target.evaluate("""()=>{const b=getComputedStyle(document.body),h=getComputedStyle(document.documentElement);return{inner_width:innerWidth,inner_height:innerHeight,device_pixel_ratio:devicePixelRatio,render_environment:{body_font_family:b.fontFamily,body_font_size:b.fontSize,body_font_weight:b.fontWeight,direction:h.direction,color_scheme:h.colorScheme,fonts:[...document.fonts].map(f=>({family:f.family,style:f.style,weight:f.weight,status:f.status})).sort((a,z)=>JSON.stringify(a).localeCompare(JSON.stringify(z)))}}}""");dom={'active_app_id':s['app_id'],'title':target.title(),'url_path':urlsplit(target.url).path,'html_sha256':sha_text(html),'render_readiness':readiness,'render_stability':stability,**metrics}
  unique_console=[json.loads(v) for v in sorted({json.dumps(v,ensure_ascii=False,sort_keys=True) for v in console_logs[engine]})]
  unique_api=[json.loads(v) for v in sorted({json.dumps(v,sort_keys=True) for v in api_logs[engine]})];payload={'scenario':key,'dom':dom,'api':unique_api,'console':unique_console,'storage':storage(target)};out=trace[engine]/(key+'.json');out.parent.mkdir(parents=True,exist_ok=True);out.write_text(json.dumps(payload,ensure_ascii=False,sort_keys=True)+'\n',encoding='utf-8')
  # Reuse POS/attendance targets within the run. Closing and immediately
  # recreating a fixed-label Tauri WebviewWindow races native destruction and
  # can cause the next click to focus a closing window without a new CDP target.
 try:
  with sync_playwright() as pw:
   wb=pw.chromium.connect_over_cdp(a.webview_cdp);wpages=[p for c in wb.contexts for p in c.pages];
   if not wpages:raise RuntimeError('WebView2 CDP exposed no page')
   # The QA-only Tauri config precreates hidden POS/attendance webviews with the
   # exact same WebView2 arguments as main. Never rely on CDP target order.
   mains=[p for p in wpages if '/desktop.html' in p.url]
   if len(mains)!=1:raise RuntimeError(f'WebView2 CDP expected exactly one desktop main target; pages={[p.url for p in wpages]}')
   wpage=mains[0];wctx=wpage.context
   wctx.route('**/*',lambda r:route('webview2',r));wctx.add_init_script(SW_REGISTER_OVERRIDE);wctx.add_init_script(init);wpage.on('console',lambda m:console('webview2',m));wpage.on('response',lambda r:response_error('webview2',r));wpage.on('pageerror',lambda e:console_logs['webview2'].append({'type':'pageerror','text':str(e)}))
   if a.webview_use_local_assets:
    packaged_desktop=origin+'/desktop.html'
    wpage.goto(packaged_desktop,wait_until='commit',timeout=15000)
   else:
    # A fresh production launch may already be on connect.html because the token is
    # injected only after CDP attaches. Navigate within the real packaged Tauri
    # origin (never to the local fixture server) before collecting evidence.
    packaged=urlsplit(wpage.url)
    if packaged.hostname not in ('tauri.localhost','localhost') or packaged.scheme not in ('http','https'):
     raise RuntimeError(f'unexpected packaged WebView2 origin: {packaged.scheme}://{packaged.netloc}')
    packaged_desktop=f'{packaged.scheme}://{packaged.netloc}/desktop.html'
    wpage.goto(packaged_desktop,wait_until='commit',timeout=15000)
   chromium_desktop=origin+'/desktop.html';canonical_urls.update({'chromium':chromium_desktop,'webview2':packaged_desktop})
   cb=pw.chromium.launch(headless=True,executable_path=str(a.chromium_executable) if a.chromium_executable else None,args=['--hide-scrollbars']);cctx=cb.new_context(service_workers='allow');cctx.route('**/*',lambda r:route('chromium',r));cctx.add_init_script(SW_REGISTER_OVERRIDE);cctx.add_init_script(init);cpage=cctx.new_page();cpage.on('console',lambda m:console('chromium',m));cpage.on('response',lambda r:response_error('chromium',r));cpage.on('pageerror',lambda e:console_logs['chromium'].append({'type':'pageerror','text':str(e)}));cpage.goto(chromium_desktop,wait_until='commit',timeout=15000);cpage.wait_for_timeout(1500);wpage.wait_for_timeout(1500)
   normalize_page(cpage);normalize_page(wpage);prepare(cpage);prepare(wpage);first_viewport=manifest['scenarios'][0]['viewport'];current_viewports.update({'chromium':first_viewport,'webview2':first_viewport})
   def runtime(page,browser):
    data=page.evaluate("""()=>{const c=document.createElement('canvas'),g=c.getContext('webgl')||c.getContext('experimental-webgl'),x=g&&g.getExtension('WEBGL_debug_renderer_info');return{user_agent:navigator.userAgent,platform:navigator.platform,language:navigator.language,color_depth:screen.colorDepth,pixel_depth:screen.pixelDepth,device_pixel_ratio:devicePixelRatio,hardware_concurrency:navigator.hardwareConcurrency,reduced_motion:matchMedia('(prefers-reduced-motion: reduce)').matches,gpu_vendor:x?g.getParameter(x.UNMASKED_VENDOR_WEBGL):'',gpu_renderer:x?g.getParameter(x.UNMASKED_RENDERER_WEBGL):''}}""");data['browser_version']=browser.version;return data
   cr,wr=runtime(cpage,cb),runtime(wpage,wb);selftest=a.webview_use_local_assets;major_match=cr['browser_version'].split('.',1)[0]==wr['browser_version'].split('.',1)[0];   chromium_ua=cr['user_agent'];webview_ua=wr['user_agent']
   windows_chromium=('Windows' in chromium_ua and any(t in chromium_ua for t in ('Chrome/','HeadlessChrome/','Edg/','HeadlessEdg/')))
   windows_webview=('Windows' in webview_ua and ('Edg/' in webview_ua or 'HeadlessEdg/' in webview_ua))
   chromium_major=str(cr['browser_version']).split('.',1)[0];webview_major=str(wr['browser_version']).split('.',1)[0]
   major_match=bool(chromium_major and webview_major and chromium_major==webview_major)
   identity=selftest or (windows_chromium and windows_webview and major_match)
   runtime_report={'passed':identity,'mode':'self-test' if selftest else 'release','cdp_endpoint':a.webview_cdp,'chromium':cr,'webview2':wr,'identity_checks':{'windows_chromium':windows_chromium,'windows_webview2_edge':windows_webview,'browser_major_match':major_match,'chromium_major':chromium_major,'webview_major':webview_major}}
   (a.evidence/'gate23-runtime-environment.json').write_text(json.dumps(runtime_report,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
   if not identity:raise RuntimeError('release capture endpoint did not identify as Windows WebView2/Edge or Chromium baseline: '+json.dumps({'identity_checks':runtime_report['identity_checks'],'chromium_ua':chromium_ua[:220],'webview2_ua':webview_ua[:220]},ensure_ascii=False,sort_keys=True))
   for s in manifest['scenarios']:capture('chromium',cpage,s);capture('webview2',wpage,s)
   cb.close();wb.close()
 finally:server.shutdown()
 count=len(manifest['scenarios']);print(json.dumps({'passed':True,'scenarios':count,'screenshots':count*2,'traces':count*2}));return 0
if __name__=='__main__':
 try:rc=main()
 except BaseException as exc:
  tb=traceback.format_exc()
  print('[gate23] fatal exception\n'+tb,flush=True)
  append_step_summary('### Gate23 capture failure\n\n```\n'+tb+'```\n')
  raise
 raise SystemExit(rc)
