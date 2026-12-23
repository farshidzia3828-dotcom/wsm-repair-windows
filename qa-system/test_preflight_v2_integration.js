'use strict';
const fs=require('fs'),assert=require('assert');
const {JSDOM,VirtualConsole}=require(process.argv[4]+'/jsdom');
const html=fs.readFileSync(process.argv[2],'utf8'),bundle=fs.readFileSync(process.argv[3],'utf8');
const marker='private_test_marker_'+'only', key='wsm_ak_'+'a'.repeat(64);
function sleep(n){return new Promise(r=>setTimeout(r,n))}
async function run(test) {
 const vc=new VirtualConsole();vc.on('jsdomError',()=>{});
 const dom=new JSDOM(html,{url:'http://tauri.localhost/connect.html',runScripts:'outside-only',virtualConsole:vc}),w=dom.window;
 Object.assign(w,{Headers,Request,Response,AbortController,ReadableStream,TextEncoder,Uint8Array});
 const clock=w.setTimeout.bind(w);w.setTimeout=(fn,ms,...args)=>clock(fn,ms===12000?80:ms,...args);
 let gets=[],posts=[],copy='',saved='',logs=[];
 w.console={time(){},timeEnd(){},info(...x){logs.push(x)},error(...x){logs.push(x)}};
 Object.defineProperty(w.navigator,'clipboard',{value:{writeText:async x=>{copy=x}}});
 w.Blob=class {constructor(parts){this.parts=parts}};w.URL.createObjectURL=x=>{saved=x.parts[0];return 'blob:safe'};w.URL.revokeObjectURL=()=>{};w.HTMLAnchorElement.prototype.click=function(){};
 w.__TAURI_INTERNALS__=test.noRuntime ? undefined : {invoke:async()=>{throw Error('unexpected')}};
 function transport(name,mode){
  if(mode==='unavailable')return undefined;
  return function(url,init){
   if(init.method==='POST'){posts.push(name);return Promise.resolve(new Response(JSON.stringify({code:'wsm_invalid_key',message:marker}),{status:401,headers:{'content-type':'application/json'}}));}
   gets.push(name);
   if(mode==='sync')throw new TypeError('Failed to fetch '+marker);
   if(mode==='abort')return Promise.reject(Object.assign(new Error(marker),{name:'AbortError'}));
   if(mode==='timeout')return new Promise(()=>{});
   return (async()=>{if(mode==='delay15')await sleep(15);if(mode==='delay30')await sleep(30);
    if(mode==='fail')throw name==='webview'?new TypeError('Failed to fetch '+marker):'failed to send request '+marker;
    if(mode==='http')return new Response('<html>'+marker+'</html>',{status:503,headers:{'content-type':'text/html'}});
    if(mode==='redirect')return new Response(null,{status:302,headers:{location:'https://outside.invalid/?hidden='+marker}});
    if(mode==='html')return new Response('<html>'+marker+'</html>',{status:200,headers:{'content-type':'text/html'}});
    if(mode==='malformed')return new Response('{bad '+marker,{status:200,headers:{'content-type':'application/json'}});
    if(mode==='schema')return new Response('{}',{status:200,headers:{'content-type':'application/json'}});
    return new Response(JSON.stringify({namespace:'wsm/v1',routes:{}}),{status:200,headers:{'content-type':'application/json'}});
   })();
  };
 }
 w.fetch=transport('webview',test.web);w.eval(bundle);w.WsmNativeFetch=transport('native',test.native);
 if(test.web==='internal'||test.native==='internal'){const matrix=w.WsmTransportMatrix;w.WsmTransportMatrix={...matrix,measurePublic:async function(site,name,...args){if(test[name==='webview'?'web':'native']==='internal')throw Error(marker);return matrix.measurePublic(site,name,...args)}};}
 w.eval([...w.document.querySelectorAll('script:not([src])')].map(x=>x.textContent).find(x=>x.includes('function requestJson')));
 w.document.querySelector('#wsm-site').value='rointansupplement.ir';w.document.querySelector('#wsm-key').value=key;
 const button=w.document.querySelector('#wsm-connect');button.click();const end=Date.now()+3000;
 while(button.disabled){if(Date.now()>end)throw Error('timeout');await sleep(5)}
 const view=w.document.querySelector('#wsm-secure-report').textContent;w.document.querySelector('#wsm-copy-report').click();await sleep(0);w.document.querySelector('#wsm-save-report').click();
 const report=JSON.parse(copy);assert.strictEqual(saved,copy);assert.strictEqual(report.diagnostic_version,'2');assert.strictEqual(report.preflight_webview.error_category,test.webCategory);assert.strictEqual(report.preflight_native.error_category,test.nativeCategory);assert.strictEqual(report.preflight_selection_reason,test.reason);assert.strictEqual(report.selected_transport,test.selected||'none');
 assert.deepStrictEqual(report.preflight_attempt_order,gets);assert.strictEqual(report.preflight_attempt_count,gets.length);assert.deepStrictEqual(posts,test.selected?[test.selected]:[]);
 for(const [mode,route] of [[test.web,report.preflight_webview],[test.native,report.preflight_native]]){
  if(mode==='unavailable'){assert.strictEqual(route.attempted,false);assert.strictEqual(route.invocation_started,false);assert.strictEqual(route.network_dispatch_confirmed,false);}
  else if(mode==='internal'){assert.strictEqual(route.attempted,'unknown');assert.strictEqual(route.invocation_started,'unknown');assert.strictEqual(route.network_dispatch_confirmed,'unknown');assert.strictEqual(report.preflight_attempt_count_complete,false);}
  else {assert.strictEqual(route.attempted,true);assert.strictEqual(route.invocation_started,true);
   if(['fail','sync','timeout','abort'].includes(mode)){assert.strictEqual(route.network_dispatch_confirmed,'unknown');assert.strictEqual(route.response_received,false);assert.strictEqual(route.invocation_returned,mode!=='timeout');}
   else {assert.strictEqual(route.network_dispatch_confirmed,true);assert.strictEqual(route.response_received,true);assert.strictEqual(route.invocation_returned,true);}}
 }
 if(test.web==='fail')assert.strictEqual(report.preflight_webview.safe_error_code,'FETCH_FAILED');
 if(test.native==='fail')assert.strictEqual(report.preflight_native.safe_error_code,'TRANSPORT_SEND_FAILURE');
 assert.strictEqual(report.public_preflight,test.selected?'PASS':'FAIL');if(!test.selected){assert.strictEqual(report.handshake,'NOT_STARTED');assert.strictEqual(report.request_created,false);}
 assert(view.includes('WebView API:'));assert(view.includes('Native API:'));assert(view.includes(test.webCategory));assert(view.includes(test.nativeCategory));
 if(test.webStatus)assert.strictEqual(report.preflight_webview.http_status,test.webStatus);
 if(test.nativeStatus)assert.strictEqual(report.preflight_native.http_status,test.nativeStatus);
 if(test.web==='delay15')assert(report.preflight_webview.elapsed_ms>=10);
 if(test.native==='delay30')assert(report.preflight_native.elapsed_ms>=25);
 if(test.web==='delay15'&&test.native==='delay30')assert(report.preflight_total_elapsed_ms>=40);
 for(const privateValue of [marker,key])for(const surface of [copy,saved,view,w.document.documentElement.outerHTML,JSON.stringify(logs)])assert(!surface.includes(privateValue));
 assert.strictEqual(w.WsmTransportMatrix.reportVersion({diagnostic_version:'1'}),'LEGACY_PREFLIGHT_DETAIL_UNAVAILABLE');
 assert.strictEqual(w.WsmTransportMatrix.reportVersion({diagnostic_version:'2'}),'PREFLIGHT_DETAIL_V2');
 if(test.cache){
  const reader=w.document.querySelector('#wsm-report-import'), legacy=new w.File([JSON.stringify({diagnostic_version:'1',message:marker})],'legacy.json',{type:'application/json'});
  Object.defineProperty(reader,'files',{configurable:true,value:[legacy]});reader.dispatchEvent(new w.Event('change'));const limit=Date.now()+1000;while(!w.document.querySelector('#wsm-report-version').textContent){if(Date.now()>limit)throw Error('legacy read');await sleep(5)}
  assert.strictEqual(w.document.querySelector('#wsm-report-version').textContent,'LEGACY_PREFLIGHT_DETAIL_UNAVAILABLE');assert(!w.document.documentElement.outerHTML.includes(marker));
  w.document.querySelector('#wsm-key').value=key;button.click();while(button.disabled)await sleep(5);w.document.querySelector('#wsm-copy-report').click();await sleep(0);
  const again=JSON.parse(copy);assert.strictEqual(again.preflight_cache_used,true);assert.strictEqual(again.preflight_attempt_count,0);assert.deepStrictEqual(again.preflight_attempt_order,[]);assert.strictEqual(again.preflight_webview.source,'cache');assert.strictEqual(again.preflight_webview.attempted,false);assert.strictEqual(again.preflight_webview.http_status,null);assert.strictEqual(again.preflight_webview.cached_result.http_status,200);assert.strictEqual(posts.length,2);
 }
 dom.window.close();
}
const W='WEBVIEW_',N='NATIVE_';
const tests=[
 {web:'success',native:'unavailable',selected:'webview',reason:'WEBVIEW_SELECTED',webCategory:W+'PUBLIC_API_SUCCESS',nativeCategory:N+'PLUGIN_UNAVAILABLE'},
 {web:'fail',native:'success',selected:'native',reason:'WEBVIEW_FAILED_NATIVE_SELECTED',webCategory:W+'FETCH_REJECTED',nativeCategory:N+'PUBLIC_API_SUCCESS'},
 {web:'success',native:'fail',selected:'webview',reason:'NATIVE_FAILED_WEBVIEW_SELECTED',webCategory:W+'PUBLIC_API_SUCCESS',nativeCategory:N+'TRANSPORT_FAILURE'},
 {web:'success',native:'success',selected:'native',reason:'BOTH_SUCCEEDED_NATIVE_PREFERRED',webCategory:W+'PUBLIC_API_SUCCESS',nativeCategory:N+'PUBLIC_API_SUCCESS',cache:true},
 {web:'fail',native:'fail',reason:'BOTH_FAILED',webCategory:W+'FETCH_REJECTED',nativeCategory:N+'TRANSPORT_FAILURE'},
 {web:'sync',native:'success',selected:'native',reason:'WEBVIEW_FAILED_NATIVE_SELECTED',webCategory:W+'INVOCATION_FAILURE',nativeCategory:N+'PUBLIC_API_SUCCESS'},
 {web:'abort',native:'success',selected:'native',reason:'WEBVIEW_FAILED_NATIVE_SELECTED',webCategory:W+'ABORTED',nativeCategory:N+'PUBLIC_API_SUCCESS'},
 {web:'success',native:'sync',selected:'webview',reason:'NATIVE_FAILED_WEBVIEW_SELECTED',webCategory:W+'PUBLIC_API_SUCCESS',nativeCategory:N+'INVOCATION_FAILURE'},
 {web:'unavailable',native:'success',selected:'native',reason:'NATIVE_SELECTED',webCategory:W+'NOT_AVAILABLE',nativeCategory:N+'PUBLIC_API_SUCCESS'},
 {web:'timeout',native:'success',selected:'native',reason:'WEBVIEW_FAILED_NATIVE_SELECTED',webCategory:W+'TIMEOUT',nativeCategory:N+'PUBLIC_API_SUCCESS'},
 {web:'success',native:'timeout',selected:'webview',reason:'NATIVE_FAILED_WEBVIEW_SELECTED',webCategory:W+'PUBLIC_API_SUCCESS',nativeCategory:N+'TIMEOUT'},
 {web:'http',native:'success',selected:'native',reason:'WEBVIEW_FAILED_NATIVE_SELECTED',webCategory:W+'HTTP_ERROR',nativeCategory:N+'PUBLIC_API_SUCCESS',webStatus:503},
 {web:'success',native:'http',selected:'webview',reason:'NATIVE_FAILED_WEBVIEW_SELECTED',webCategory:W+'PUBLIC_API_SUCCESS',nativeCategory:N+'HTTP_ERROR',nativeStatus:503},
 {web:'delay15',native:'delay30',selected:'native',reason:'BOTH_SUCCEEDED_NATIVE_PREFERRED',webCategory:W+'PUBLIC_API_SUCCESS',nativeCategory:N+'PUBLIC_API_SUCCESS'},
 {web:'malformed',native:'schema',reason:'BOTH_FAILED',webCategory:W+'MALFORMED_JSON',nativeCategory:N+'SCHEMA_MISMATCH'},
 {web:'redirect',native:'success',selected:'native',reason:'WEBVIEW_FAILED_NATIVE_SELECTED',webCategory:W+'REDIRECT',nativeCategory:N+'PUBLIC_API_SUCCESS',webStatus:302},
 {web:'success',native:'redirect',selected:'webview',reason:'NATIVE_FAILED_WEBVIEW_SELECTED',webCategory:W+'PUBLIC_API_SUCCESS',nativeCategory:N+'REDIRECT',nativeStatus:302},
 {web:'html',native:'malformed',reason:'BOTH_FAILED',webCategory:W+'NON_JSON_RESPONSE',nativeCategory:N+'MALFORMED_JSON'},
 {web:'unavailable',native:'unavailable',reason:'NO_TRANSPORT_AVAILABLE',webCategory:W+'NOT_AVAILABLE',nativeCategory:N+'PLUGIN_UNAVAILABLE'},
 {web:'internal',native:'success',selected:'native',reason:'WEBVIEW_FAILED_NATIVE_SELECTED',webCategory:W+'UNKNOWN_FAILURE',nativeCategory:N+'PUBLIC_API_SUCCESS'},
 {web:'internal',native:'internal',reason:'PREFLIGHT_INTERNAL_ERROR',webCategory:W+'UNKNOWN_FAILURE',nativeCategory:N+'UNKNOWN_FAILURE'},
 {web:'success',native:'unavailable',noRuntime:true,selected:'webview',reason:'WEBVIEW_SELECTED',webCategory:W+'PUBLIC_API_SUCCESS',nativeCategory:N+'RUNTIME_UNAVAILABLE'},
];
let currentCase=-1;(async()=>{for(const test of tests){currentCase++;await run(test)}console.log('22 handler scenarios plus cache, report and redaction PASS')})().catch(e=>{const line=String(e.stack||'').match(/test_preflight_v2_integration\.js:\d+:\d+/);console.error('preflight integration failed case',currentCase,e.name,line?line[0]:'unknown');process.exitCode=1});
