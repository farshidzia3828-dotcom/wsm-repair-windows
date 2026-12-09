from pathlib import Path
from playwright.sync_api import sync_playwright
import json
ROOT=Path(__file__).resolve().parents[1];JS=(ROOT/'source68/wp-store-manager/wsm-app/settings-workspace.js').read_text();rows=[]
setup="""name=>{window.name=name;window.calls=[];window.server=[{id:1,status:'pending',items:[],total_price:100,payment_method:'wallet',athlete_name:'ورزشکار تست',created_at:'2026-11-11T09:00:00+03:30'}];window.dispose=WSM_SettingsWorkspace.mountBuffetStaff(document.querySelector('#host'),{cacheScope:'current-offline-conflict',api:async(path,method='GET',body)=>{if(method==='GET')return {items:structuredClone(server)};calls.push({path,method,body,name});if(window.force409)throw Object.assign(new Error('conflict'),{status:409});server[0].status=body.status;return {ok:true}}});}"""
with sync_playwright() as pw:
 for engine in ['chromium','firefox']:
  b=getattr(pw,engine).launch(**({'args':['--no-sandbox']} if engine=='chromium' else {}));c=b.new_context(service_workers='block');c.route('**/*',lambda r:r.fulfill(content_type='text/html',body='<main id=host></main>'));p=c.new_page();p.goto('https://current-queue.test/');p.add_script_tag(content=JS);p.evaluate(setup,'employee');p.locator('[data-order-id="1"] [data-transition="preparing"]').wait_for()
  p.evaluate("Object.defineProperty(navigator,'onLine',{configurable:true,value:false});dispatchEvent(new Event('offline'))");p.locator('[data-order-id="1"] [data-transition="preparing"]').click();p.wait_for_timeout(200)
  queued=p.evaluate("()=>Object.entries(localStorage).filter(([k])=>k.startsWith('wsm_buffet_outbox_v2:')).flatMap(([,v])=>JSON.parse(v))")
  assert len(queued)==1 and queued[0]['status']=='preparing' and not p.evaluate('calls.length')
  assert 'هنوز روی سرور تأیید نشده' in p.locator('.notice[role=status]').inner_text()
  p.evaluate("Object.defineProperty(navigator,'onLine',{configurable:true,value:true});dispatchEvent(new Event('online'))");p.wait_for_function('calls.length===1');p.wait_for_timeout(250)
  assert not p.evaluate("()=>Object.entries(localStorage).filter(([k])=>k.startsWith('wsm_buffet_outbox_v2:')).flatMap(([,v])=>JSON.parse(v)).length")
  # A second offline edit uses a new UUID; server conflict must discard it and show an explicit red error state.
  p.evaluate("server[0].status='pending';force409=true");p.locator('[data-staff-refresh]').click();p.locator('[data-order-id="1"] [data-transition="preparing"]').wait_for();p.evaluate("Object.defineProperty(navigator,'onLine',{configurable:true,value:false});dispatchEvent(new Event('offline'))");p.wait_for_timeout(150);p.locator('[data-order-id="1"] [data-transition="preparing"]').click();p.wait_for_timeout(150);p.evaluate("Object.defineProperty(navigator,'onLine',{configurable:true,value:true});dispatchEvent(new Event('online'))");p.wait_for_timeout(500)
  text=p.locator('[role=status].bad').inner_text();assert 'دستگاه دیگری' in text and not p.evaluate("()=>Object.entries(localStorage).filter(([k])=>k.startsWith('wsm_buffet_outbox_v2:')).flatMap(([,v])=>JSON.parse(v)).length")
  rows.append({'engine':engine,'offline_queued':True,'same_uuid_synced_once':True,'conflict_visible_red':True,'conflict_queue_settled':True});print('PASS',engine,'offline edit, reconnect sync, conflict red/fail-closed');c.close();b.close()
out=ROOT/'qa-system/artifacts/advanced/current-offline-employee-conflict.json';out.write_text(json.dumps({'passed':True,'rows':rows},ensure_ascii=False,indent=2)+'\n')
