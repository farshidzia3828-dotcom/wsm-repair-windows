#!/usr/bin/env python3
"""Capture canonical Gate 2 screenshots and Gate 3 traces from Chromium and a WebView2 CDP page.
The WebView2 debug application must already be running on the supplied CDP endpoint.
"""
import argparse,hashlib,http.server,json,mimetypes,socketserver,threading,time
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright
class Server(socketserver.ThreadingMixIn,http.server.HTTPServer):daemon_threads=True
def sha_text(s):return hashlib.sha256(s.encode()).hexdigest()
def scrub_local(values):
 for k in ('wsm_token','wsm_refresh','wsm_sign_key'):
  if k in values:values[k]='<redacted>'
 for k in list(values):
  if k=='wsm_smart_cache_broadcast' or any(mark in k.lower() for mark in ('last_run','changed_at','_tick')):values[k]='<volatile>'
 return values
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--project',type=Path,required=True);ap.add_argument('--evidence',type=Path,required=True);ap.add_argument('--webview-cdp',default='http://127.0.0.1:9222');ap.add_argument('--chromium-executable',type=Path);ap.add_argument('--webview-use-local-assets',action='store_true',help='Self-test only: navigate the CDP page to the local asset server');a=ap.parse_args();manifest=json.loads((a.evidence/'gate23-scenarios.json').read_text(encoding='utf-8-sig'));dist=a.project/'wsm-app/dist';production_csp=json.loads((a.project/'src-tauri/tauri.conf.json').read_text(encoding='utf-8-sig'))['app']['security']['csp']
 class Handler(http.server.SimpleHTTPRequestHandler):
  def __init__(self,*x,**k):super().__init__(*x,directory=str(dist),**k)
  def end_headers(self):self.send_header('Content-Security-Policy',production_csp);super().end_headers()
  def log_message(self,*x):pass
 server=Server(('127.0.0.1',0),Handler);threading.Thread(target=server.serve_forever,daemon=True).start();origin=f'http://127.0.0.1:{server.server_port}'
 shot={e:a.evidence/'gate-2-screenshots'/e for e in ('chromium','webview2')};trace={e:a.evidence/'gate-3-traces'/e for e in ('chromium','webview2')}
 for p in [*shot.values(),*trace.values()]:p.mkdir(parents=True,exist_ok=True)
 init="""(()=>{const fixed=1760000000000,NativeDate=Date;class FixedDate extends NativeDate{constructor(...a){super(...(a.length?a:[fixed]))}static now(){return fixed}};Object.defineProperty(window,'Date',{value:FixedDate});let seed=123456789;Math.random=()=>((seed=(1103515245*seed+12345)%2147483648)/2147483648);localStorage.setItem('wsm_api','https://rointansupplement.ir/wp-json/wsm/v1/');localStorage.setItem('wsm_token','capture-token');localStorage.setItem('wsm_refresh','capture-refresh');localStorage.setItem('wsm_sign_key','capture-sign');localStorage.setItem('wsm_device_id','1');localStorage.setItem('wsm_role','administrator');localStorage.removeItem('wsm_pending_login')})()"""
 api_logs={'chromium':[],'webview2':[]};console_logs={'chromium':[],'webview2':[]};canonical_urls={}
 def route(engine,r):
  u=r.request.url
  if engine=='chromium' and u.startswith(origin):return r.continue_()
  if '/wp-json/wsm/v1/' in u:
   ep=u.split('/wp-json/wsm/v1/',1)[1].split('?',1)[0];payload={'success':True,'items':[],'data':[]}
   if ep=='me':payload={'user_id':1,'id':1,'display_name':'Parity QA','permissions':['manage_options'],'is_super_admin':True,'is_admin':True,'roles':['administrator'],'device_id':1}
   api_logs[engine].append({'method':r.request.method,'route':ep,'status':200});return r.fulfill(status=200,content_type='application/json',body=json.dumps(payload))
  if engine=='webview2' and urlsplit(u).hostname in ('tauri.localhost','localhost','127.0.0.1'):return r.continue_()
  return r.abort('internetdisconnected')
 def console(engine,message):
  text=message.text.replace(origin,'<origin>').replace('http://tauri.localhost','<origin>').replace('https://tauri.localhost','<origin>')
  console_logs[engine].append({'type':message.type,'text':text})
 def response_error(engine,response):
  if response.status>=400:
   u=response.url.replace(origin,'<origin>').replace('http://tauri.localhost','<origin>').replace('https://tauri.localhost','<origin>');console_logs[engine].append({'type':'resourceerror','text':f'{response.status} {u}'})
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
 def prepare(page):
  wait_app_count(page,24)
  child=next((f for f in page.frames if f!=page.main_frame),None)
  if child:
   child.wait_for_load_state('domcontentloaded');child.evaluate("()=>parent.postMessage({type:'WSM_APP_PERMISSIONS',authenticated:true,loaded:true,is_super_admin:true,permissions:['manage_options']},location.origin)")
  wait_app_count(page,25)
 def capture(engine,page,s):
  page.set_viewport_size({'width':s['width'],'height':s['height']});page.wait_for_timeout(250);api_logs[engine].clear();console_logs[engine].clear()
  # Re-enter the canonical page instead of reload(). WebView2 reload can keep a
  # navigation pending indefinitely while routed subresources are settling.
  # A committed main-document navigation plus DOM readiness below is stronger
  # and does not depend on the load/domcontentloaded event firing again.
  page.goto(canonical_urls[engine],wait_until='commit',timeout=15000);prepare(page)
  matches=page.locator(s['target_selector']);button=next((matches.nth(i) for i in range(matches.count()) if matches.nth(i).is_visible()),matches.first)
  if matches.count()==0:raise RuntimeError(f"{engine} missing target {s['target_selector']}")
  target=page
  def activate():
   try:button.click(force=True,timeout=1000)
   except Exception:button.dispatch_event('click')
  if s['app_id'] in ('pos','attendance'):
   # Browser mode uses window.open (a popup owned by the page). Tauri mode uses
   # WebviewWindow, which creates a context page without a popup relationship.
   # Waiting for page.expect_popup in Tauri therefore always times out.
   if engine=='chromium':
    with page.expect_popup(timeout=30000) as event:activate()
   else:
    with page.context.expect_page(timeout=30000) as event:activate()
   target=event.value;target.on('console',lambda m:console(engine,m));target.on('response',lambda r:response_error(engine,r));target.on('pageerror',lambda e:console_logs[engine].append({'type':'pageerror','text':str(e)}));target.set_viewport_size({'width':s['width'],'height':s['height']});target.wait_for_load_state('domcontentloaded');target.wait_for_timeout(500)
  else:activate();page.wait_for_timeout(500)
  # Do not inject an inline style: production CSP intentionally blocks it.
  # Playwright's screenshot animations='disabled' option below provides the
  # deterministic capture policy without weakening or bypassing production CSP.
  readiness=target.evaluate("""async()=>{let timedOut=false;const resources=(async()=>{if(document.fonts&&document.fonts.ready)await document.fonts.ready;await Promise.all([...document.images].map(i=>i.complete?null:new Promise(r=>{i.addEventListener('load',r,{once:true});i.addEventListener('error',r,{once:true})})))})();await Promise.race([resources,new Promise(r=>setTimeout(()=>{timedOut=true;r()},10000))]);await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));let prior='',same=0,storageStable=false;for(let i=0;i<50;i++){const now=JSON.stringify(Object.fromEntries(Object.keys(localStorage).sort().map(k=>[k,localStorage.getItem(k)])));same=now===prior?same+1:0;prior=now;if(same>=2){storageStable=true;break}await new Promise(r=>setTimeout(r,100))}return{resource_wait_timed_out:timedOut,storage_stable:storageStable,motion_policy:'playwright-screenshot-animations-disabled'}}""")
  stability=target.evaluate("""async()=>{const snap=()=>{const r=document.body.getBoundingClientRect(),d=document.documentElement;return{body_width:Math.round(r.width*1000)/1000,body_height:Math.round(r.height*1000)/1000,scroll_width:d.scrollWidth,scroll_height:d.scrollHeight}};const a=snap();await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));const b=snap();return{stable:JSON.stringify(a)===JSON.stringify(b),pending_images:[...document.images].filter(i=>!i.complete).length,first:a,second:b}}""")
  key=s['key'];png=shot[engine]/(key+'.png');png.parent.mkdir(parents=True,exist_ok=True);target.screenshot(path=str(png),type='png',animations='disabled');repeat=png.with_suffix('.repeat.png');target.screenshot(path=str(repeat),type='png',animations='disabled');stability['repeat_screenshot_identical']=hashlib.sha256(png.read_bytes()).digest()==hashlib.sha256(repeat.read_bytes()).digest();repeat.unlink()
  html=target.content();metrics=target.evaluate("""()=>{const b=getComputedStyle(document.body),h=getComputedStyle(document.documentElement);return{inner_width:innerWidth,inner_height:innerHeight,device_pixel_ratio:devicePixelRatio,render_environment:{body_font_family:b.fontFamily,body_font_size:b.fontSize,body_font_weight:b.fontWeight,direction:h.direction,color_scheme:h.colorScheme,fonts:[...document.fonts].map(f=>({family:f.family,style:f.style,weight:f.weight,status:f.status})).sort((a,z)=>JSON.stringify(a).localeCompare(JSON.stringify(z)))}}}""");dom={'active_app_id':s['app_id'],'title':target.title(),'url_path':urlsplit(target.url).path,'html_sha256':sha_text(html),'render_readiness':readiness,'render_stability':stability,**metrics}
  unique_console=[json.loads(v) for v in sorted({json.dumps(v,ensure_ascii=False,sort_keys=True) for v in console_logs[engine]})]
  payload={'scenario':key,'dom':dom,'api':list(api_logs[engine]),'console':unique_console,'storage':storage(target)};out=trace[engine]/(key+'.json');out.parent.mkdir(parents=True,exist_ok=True);out.write_text(json.dumps(payload,ensure_ascii=False,sort_keys=True)+'\n',encoding='utf-8')
  if target is not page:target.close()
 try:
  with sync_playwright() as pw:
   wb=pw.chromium.connect_over_cdp(a.webview_cdp);wpages=[p for c in wb.contexts for p in c.pages];
   if not wpages:raise RuntimeError('WebView2 CDP exposed no page')
   wpage=wpages[0];wctx=wpage.context;wctx.route('**/*',lambda r:route('webview2',r));wctx.add_init_script(init);wpage.on('console',lambda m:console('webview2',m));wpage.on('response',lambda r:response_error('webview2',r));wpage.on('pageerror',lambda e:console_logs['webview2'].append({'type':'pageerror','text':str(e)}))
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
   cb=pw.chromium.launch(headless=True,executable_path=str(a.chromium_executable) if a.chromium_executable else None);cctx=cb.new_context(service_workers='allow');cctx.route('**/*',lambda r:route('chromium',r));cctx.add_init_script(init);cpage=cctx.new_page();cpage.on('console',lambda m:console('chromium',m));cpage.on('response',lambda r:response_error('chromium',r));cpage.on('pageerror',lambda e:console_logs['chromium'].append({'type':'pageerror','text':str(e)}));cpage.goto(chromium_desktop,wait_until='commit',timeout=15000);cpage.wait_for_timeout(1500);wpage.wait_for_timeout(1500)
   prepare(cpage);prepare(wpage)
   def runtime(page,browser):
    data=page.evaluate("""()=>{const c=document.createElement('canvas'),g=c.getContext('webgl')||c.getContext('experimental-webgl'),x=g&&g.getExtension('WEBGL_debug_renderer_info');return{user_agent:navigator.userAgent,platform:navigator.platform,language:navigator.language,color_depth:screen.colorDepth,pixel_depth:screen.pixelDepth,device_pixel_ratio:devicePixelRatio,hardware_concurrency:navigator.hardwareConcurrency,reduced_motion:matchMedia('(prefers-reduced-motion: reduce)').matches,gpu_vendor:x?g.getParameter(x.UNMASKED_VENDOR_WEBGL):'',gpu_renderer:x?g.getParameter(x.UNMASKED_RENDERER_WEBGL):''}}""");data['browser_version']=browser.version;return data
   cr,wr=runtime(cpage,cb),runtime(wpage,wb);selftest=a.webview_use_local_assets;major_match=cr['browser_version'].split('.',1)[0]==wr['browser_version'].split('.',1)[0];windows_chromium=('Windows' in cr['user_agent'] and ('Chrome/' in cr['user_agent'] or 'HeadlessChrome/' in cr['user_agent']));windows_webview=('Windows' in wr['user_agent'] and 'Edg/' in wr['user_agent']);identity=selftest or (windows_chromium and windows_webview and major_match)
   runtime_report={'passed':identity,'mode':'self-test' if selftest else 'release','cdp_endpoint':a.webview_cdp,'chromium':cr,'webview2':wr,'identity_checks':{'windows_chromium':windows_chromium,'windows_webview2_edge':windows_webview,'browser_major_match':major_match}}
   (a.evidence/'gate23-runtime-environment.json').write_text(json.dumps(runtime_report,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
   if not identity:raise RuntimeError('release capture endpoint did not identify as Windows WebView2/Edge or Chromium baseline')
   for s in manifest['scenarios']:capture('chromium',cpage,s);capture('webview2',wpage,s)
   cb.close();wb.close()
 finally:server.shutdown()
 count=len(manifest['scenarios']);print(json.dumps({'passed':True,'scenarios':count,'screenshots':count*2,'traces':count*2}));return 0
if __name__=='__main__':raise SystemExit(main())
