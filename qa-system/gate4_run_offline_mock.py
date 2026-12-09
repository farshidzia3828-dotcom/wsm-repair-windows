#!/usr/bin/env python3
"""Run a production-asset offline scenario with API responses supplied only by Playwright mocks."""
import argparse,http.server,json,socketserver,threading
from pathlib import Path
from playwright.sync_api import sync_playwright
class Server(socketserver.ThreadingMixIn,http.server.HTTPServer):daemon_threads=True
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--project',type=Path,required=True);ap.add_argument('--output',type=Path,required=True);a=ap.parse_args();dist=a.project/'wsm-app/dist';production_csp=json.loads((a.project/'src-tauri/tauri.conf.json').read_text(encoding='utf-8-sig'))['app']['security']['csp'];csp=production_csp.replace("connect-src 'self'", "connect-src 'self' https://offline-api.test")
 class Handler(http.server.SimpleHTTPRequestHandler):
  def __init__(self,*x,**k):super().__init__(*x,directory=str(dist),**k)
  def end_headers(self):self.send_header('Content-Security-Policy',csp);super().end_headers()
  def log_message(self,*x):pass
 server=Server(('127.0.0.1',0),Handler);threading.Thread(target=server.serve_forever,daemon=True).start();origin=f'http://127.0.0.1:{server.server_port}';api_calls=[];blocked=[];errors=[]
 try:
  with sync_playwright() as pw:
   browser=pw.chromium.launch(headless=True);ctx=browser.new_context(service_workers='block');ctx.add_init_script("""localStorage.setItem('wsm_api','https://offline-api.test/wp-json/wsm/v1/');localStorage.setItem('wsm_token','offline-token');localStorage.setItem('wsm_refresh','offline-refresh');localStorage.setItem('wsm_device_id','1');localStorage.setItem('wsm_role','administrator');localStorage.removeItem('wsm_pending_login');""")
   def route(r):
    url=r.request.url
    if url.startswith(origin):return r.continue_()
    if url.startswith('https://offline-api.test/wp-json/wsm/v1/'):
     endpoint=url.split('/wsm/v1/',1)[1].split('?',1)[0];api_calls.append({'method':r.request.method,'endpoint':endpoint})
     payload={'success':True,'items':[],'data':[]}
     if endpoint=='me':payload={'user_id':1,'id':1,'display_name':'Offline QA','permissions':['manage_options'],'is_super_admin':True,'is_admin':True,'roles':['administrator'],'device_id':1}
     elif endpoint in ('app-init','settings'):payload={'settings':{},'permissions':['manage_options'],'items':[]}
     return r.fulfill(status=200,content_type='application/json',body=json.dumps(payload))
    blocked.append(url);return r.abort('internetdisconnected')
   ctx.route('**/*',route);page=ctx.new_page();page.on('pageerror',lambda e:errors.append(str(e)));page.goto(origin+'/index.html',wait_until='domcontentloaded',timeout=30000);page.wait_for_timeout(3000)
   body=page.locator('body').inner_text()[:500];scenario={'name':'production-assets-with-offline-mock-api','passed':bool(body.strip()) and len(api_calls)>0,'body_nonempty':bool(body.strip()),'api_mock_calls':api_calls,'external_requests_blocked':blocked,'page_errors':errors};browser.close()
 finally:server.shutdown()
 report={'passed':scenario['passed'],'network_blocked':True,'scenarios_passed':1 if scenario['passed'] else 0,'scenarios_failed':0 if scenario['passed'] else 1,'mock_scope':'Playwright routing only; production files unchanged','scenario':scenario};a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n',encoding='utf-8');print(json.dumps({'passed':report['passed'],'api_calls':len(api_calls),'blocked_external':len(blocked),'page_errors':len(errors)}));return 0 if report['passed'] else 1
if __name__=='__main__':raise SystemExit(main())
