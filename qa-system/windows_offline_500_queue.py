from http.server import ThreadingHTTPServer, SimpleHTTPRequestHandler, BaseHTTPRequestHandler
from pathlib import Path
from threading import Thread
import json, os, time
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]; APP=ROOT/'source68/wp-store-manager/wsm-app'
class Static(SimpleHTTPRequestHandler):
 def translate_path(self,path):
  prefix='/wp-content/plugins/wp-store-manager/wsm-app/'
  if path.startswith(prefix): path='/'+path[len(prefix):]
  return super().translate_path(path)
 def __init__(self,*a,**k): super().__init__(*a,directory=str(APP),**k)
 def do_GET(self):
  if self.path.split('?',1)[0].startswith('/wp-content/plugins/wp-store-manager/wsm-app/'):
   return super().do_GET()
  body=b'{}';self.send_response(200);self.send_header('Content-Type','application/json');self.send_header('Content-Length',str(len(body)));self.end_headers();self.wfile.write(body)
 def do_POST(self):
  n=int(self.headers.get('content-length','0')); data=json.loads(self.rfile.read(n) or b'{}'); items=data.get('items',[]);API.calls.append(len(items));out={}
  for x in items:
   q=str(x.get('queue_id',''));API.ids.append(q);out[q]={'queue_id':q,'status':'processed','data':{'ok':True}}
  body=json.dumps({'success':True,'processed':len(items),'failed':0,'outcomes':out}).encode();self.send_response(200);self.send_header('Content-Type','application/json');self.send_header('Content-Length',str(len(body)));self.end_headers();self.wfile.write(body)
 def log_message(self,*a): pass
class API(BaseHTTPRequestHandler):
 calls=[]; ids=[]
 def _headers(self,status=200):
  self.send_response(status);self.send_header('Content-Type','application/json');self.send_header('Access-Control-Allow-Origin','http://localhost:8899');self.send_header('Access-Control-Allow-Headers','*');self.send_header('Access-Control-Allow-Methods','GET,POST,OPTIONS');self.end_headers()
 def do_OPTIONS(self): self._headers(204)
 def do_GET(self): self._headers();self.wfile.write(b'{}')
 def do_POST(self):
  n=int(self.headers.get('content-length','0')); raw=self.rfile.read(n); data=json.loads(raw or b'{}'); items=data.get('items',[]);type(self).calls.append(len(items));out={}
  for x in items:
   q=str(x.get('queue_id',''));type(self).ids.append(q);out[q]={'queue_id':q,'status':'processed','data':{'ok':True}}
  self._headers();self.wfile.write(json.dumps({'success':True,'processed':len(items),'failed':0,'outcomes':out}).encode())
 def log_message(self,*a): pass
servers=[ThreadingHTTPServer(('127.0.0.1',8899),Static),ThreadingHTTPServer(('127.0.0.1',8900),API)]
for s in servers:Thread(target=s.serve_forever,daemon=True).start()
try:
 with sync_playwright() as pw:
  b=pw.chromium.launch(args=['--no-sandbox']);c=b.new_context(service_workers='allow')
  c.add_init_script("localStorage.setItem('wsm_api','http://localhost:8899/');localStorage.setItem('wsm_token','token');localStorage.setItem('wsm_refresh','refresh');localStorage.setItem('wsm_device_id','7');localStorage.setItem('wsm_sign_key','secret');")
  p=c.new_page();p.goto('http://localhost:8899/wp-content/plugins/wp-store-manager/wsm-app/index.html?desktop=1');p.wait_for_function("()=>Boolean(window.WSM_LocalDB&&navigator.serviceWorker)");p.evaluate("()=>navigator.serviceWorker.ready");p.reload();p.wait_for_function("()=>Boolean(navigator.serviceWorker.controller&&window.WSM_LocalDB)");p.evaluate("async()=>{await WSM_LocalDBReady;await WSM_LocalDB.saveLocalRecord('settings',{key:'sync_auth',access_token:'token',refresh_token:'refresh',signing_key:'secret',device_id:'7',api_base:'http://localhost:8899/',disabled:false,updated_at:Date.now()});window.seedIds=[];for(let i=0;i<500;i++){const id=crypto.randomUUID();seedIds.push(id);await WSM_LocalDB.saveLocalRecord('sync_queue',{id,queue_id:id,status:'pending',action_type:'CHANGE_ORDER_STATUS',payload:JSON.stringify({order_id:i+1,status:'processing'}),created_at:Date.now()+i,updated_at:Date.now(),device_id:7})}}")
  assert p.evaluate("()=>WSM_LocalDB.getAllLocalRecords('sync_queue').then(x=>x.length)")==500
  p.evaluate("()=>{window.syncWaves=[];navigator.serviceWorker.addEventListener('message',e=>{if(e.data&&e.data.type==='WSM_SW_SYNC_COMPLETE')window.syncWaves.push(e.data.counts)});return true}")
  p.evaluate("()=>navigator.serviceWorker.controller.postMessage({type:'WSM_RUN_ORDER_STATUS_SYNC',queue_ids:seedIds.slice(0,50),reason:'stress-500'})")
  deadline=time.time()+120
  while time.time()<deadline:
   pending=p.evaluate("()=>WSM_LocalDB.getAllLocalRecords('sync_queue').then(x=>x.filter(r=>['pending','processing'].includes(String(r.status||'').toLowerCase())).length)")
   if pending==0: break
   p.wait_for_timeout(100)
  else: raise AssertionError(('queue drain timeout',pending,len(API.ids),API.calls))
  remaining=p.evaluate("()=>WSM_LocalDB.getAllLocalRecords('sync_queue').then(x=>x.filter(r=>['pending','processing'].includes(String(r.status||'').toLowerCase())).length)")
  p.wait_for_function("()=>window.syncWaves.length===10",timeout=5000)
  waves=p.evaluate("window.syncWaves");b.close()
 assert remaining==0 and len(API.ids)==500 and len(set(API.ids))==500 and len(waves)==10 and all(int(x.get('synced',0))==50 for x in waves),(remaining,len(API.ids),len(set(API.ids)),len(waves),waves)
 print('PASS Windows offline 500 queue: 500 unique intents, 10 bounded waves, zero remaining, zero duplicate')
 print(json.dumps({'requests':len(API.calls),'waves':len(waves),'wave_synced':[x.get('synced',0) for x in waves],'unique':len(set(API.ids)),'remaining':remaining}))
finally:
 for s in servers:s.shutdown();s.server_close()
