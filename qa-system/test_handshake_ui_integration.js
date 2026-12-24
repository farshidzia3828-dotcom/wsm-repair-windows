'use strict';
const fs=require('fs'),assert=require('assert');
const {JSDOM,VirtualConsole}=require(process.argv[4]+'/jsdom');
const html=fs.readFileSync(process.argv[2],'utf8'),bundle=fs.readFileSync(process.argv[3],'utf8');
async function run(mode) {
 const vc=new VirtualConsole();vc.on('jsdomError',()=>{});
 const d=new JSDOM(html,{url:'http://tauri.localhost/connect.html',runScripts:'outside-only',virtualConsole:vc}),w=d.window;
 Object.assign(w,{Headers,Request,Response,AbortController,ReadableStream,TextEncoder,Uint8Array});const timer=w.setTimeout.bind(w);w.setTimeout=(fn,ms,...args)=>timer(fn,ms===15000?100:ms,...args);
 const key='wsm_ak_'+'a'.repeat(64), canaries=['auth_'+'sample','cookie_'+'sample','query_'+'sample','json_'+'sample','html_'+'sample','token_'+'sample','device_'+'sample','exception_'+'sample'], marker=canaries.join('-');let post=0,copied='',saved='',logs=[];
 w.Blob=class { constructor(parts){this.parts=parts} };w.URL.createObjectURL=b=>{saved=b.parts[0];return 'blob:safe'};w.URL.revokeObjectURL=()=>{};w.HTMLAnchorElement.prototype.click=function(){};
 w.console={time(){},timeEnd(){},info(...a){logs.push(a)},error(...a){logs.push(a)}};
 Object.defineProperty(w.navigator,'clipboard',{value:{writeText:async x=>{copied=x}}});w.__TAURI_INTERNALS__={invoke:async()=>{throw Error('unexpected')}};
 if(mode==='uifail'){const set=w.Storage.prototype.setItem;w.Storage.prototype.setItem=function(k,v){if(k==='wsm_api')throw Error(marker);return set.call(this,k,v)}}
 w.fetch=async()=>{throw Error('unavailable')};w.eval(bundle);
 w.WsmNativeFetch=async(url,init)=>{if(init.method==='GET'){if(mode==='preflight')throw Error(marker);return new Response(JSON.stringify({namespace:'wsm/v1',routes:{}}));}post++;
 if(mode==='noresponse')throw Error(marker);
 if(mode==='header_timeout')return new Promise(()=>{});
 if(mode==='body_timeout')return {status:200,ok:true,headers:{get:()=>''},text:()=>new Promise(()=>{})};
 if(mode==='redirect_same')return new Response(null,{status:302,headers:{location:'https://rointansupplement.ir/other'}});
 if(mode==='redirect_other')return new Response(null,{status:302,headers:{location:'https://outside.invalid/other?hidden='+marker}});
 if(mode==='empty')return new Response('',{status:200});
 if(mode==='badjson')return new Response('{bad',{status:200,headers:{'content-type':'application/json'}});
 if(mode==='successhtml')return new Response('<html>'+marker+'</html>',{status:200,headers:{'content-type':'text/html'}});
 if(mode==='unknown')return new Response(JSON.stringify({code:marker,message:marker}),{status:403,headers:{'content-type':'application/json'}});
 if(mode==='invalid')return new Response(JSON.stringify({code:'wsm_invalid_key',message:marker}),{status:401,headers:{'content-type':'application/json'}});
 if(mode==='bad')return new Response(JSON.stringify({code:'rest_invalid_param'}),{status:400,headers:{'content-type':'application/json'}});
 if(mode==='owner')return new Response(JSON.stringify({code:'wsm_user_invalid'}),{status:403,headers:{'content-type':'application/json'}});
 if(mode==='crypto')return new Response(JSON.stringify({code:'wsm_crypto_unavailable'}),{status:500,headers:{'content-type':'application/json'}});
 if(mode==='woo')return new Response(JSON.stringify({code:'wsm_woo_missing'}),{status:500,headers:{'content-type':'application/json'}});
 if(mode==='malformed')return new Response(JSON.stringify({login_required:true}),{status:200,headers:{'content-type':'application/json'}});
 if(mode==='bootstrap'||mode==='uifail')return new Response(JSON.stringify({login_required:true,token:marker,refresh_token:marker,device_id:0,signing_key:''}),{status:200,headers:{'content-type':'application/json'}});
 if(mode==='personal')return new Response(JSON.stringify({login_required:false,token:marker,refresh_token:marker,device_id:5,signing_key:marker}),{status:200,headers:{'content-type':'application/json'}});
 if(mode==='html')return new Response('<html>'+marker+'</html>',{status:403,headers:{'content-type':'text/html'}});
 return new Response(JSON.stringify({code:'wsm_ip_blocked',message:marker}),{status:429,headers:{'content-type':'application/json'}});
 };
 w.eval([...w.document.querySelectorAll('script:not([src])')].map(x=>x.textContent).find(x=>x.includes('function requestJson')));
 w.document.querySelector('#wsm-site').value='rointansupplement.ir';w.document.querySelector('#wsm-key').value=mode==='invalid_input'?'bad':key;
 const form=w.document.querySelector('#wsm-connect-form'),button=w.document.querySelector('#wsm-connect');button.click();
 const end=Date.now()+3000;while(button.disabled){if(Date.now()>end)throw Error('not released');await new Promise(r=>setTimeout(r,5));}
 const view=w.document.querySelector('#wsm-secure-report').textContent;w.document.querySelector('#wsm-copy-report').click();await new Promise(r=>setTimeout(r,0));const report=JSON.parse(copied);
 if(mode==='preflight'||mode==='invalid_input'){assert.strictEqual(post,0);assert.strictEqual(report.public_preflight,mode==='preflight'?'FAIL':'NOT_RUN');assert.strictEqual(report.network_dispatch_confirmed,false);}else {assert.strictEqual(post,1);assert.strictEqual(report.public_preflight,'PASS');assert.strictEqual(report.transport_invocation_started,true);} assert.strictEqual(report.handshake,mode==='preflight'?'NOT_STARTED':mode==='bootstrap'||mode==='personal'?'SUCCESS':'FAIL');
 if(mode==='noresponse'||mode==='header_timeout'){assert.strictEqual(report.network_dispatch_confirmed,'unknown');assert(view.includes('تأیید نمی‌کند'));}
 else if(mode!=='preflight'&&mode!=='invalid_input') {assert.strictEqual(report.network_dispatch_confirmed,true);assert.strictEqual(report.response_received,true);}
 if(mode==='redirect_same')assert.strictEqual(report.redirect_host_same,true);if(mode==='redirect_other')assert.strictEqual(report.redirect_host_same,false);
 const expected={uifail:'HANDSHAKE_UI_TRANSITION_FAILURE',invalid_input:'INPUT_INVALID',header_timeout:'TIMEOUT_WAITING_FOR_RESPONSE_HEADERS',body_timeout:'TIMEOUT_READING_RESPONSE_BODY',redirect_same:'HANDSHAKE_REDIRECT_REJECTED',redirect_other:'HANDSHAKE_REDIRECT_REJECTED',empty:'EMPTY_SERVER_RESPONSE',badjson:'MALFORMED_JSON_SUCCESS_RESPONSE',successhtml:'NON_JSON_SERVER_RESPONSE',unknown:'SERVER_AUTHORIZATION_REJECTED',invalid:'ACCESS_KEY_INVALID_REVOKED_OR_EXPIRED',bad:'HANDSHAKE_BAD_REQUEST',owner:'ACCESS_KEY_OWNER_NOT_ALLOWED',crypto:'SERVER_CRYPTO_UNAVAILABLE',woo:'SERVER_WOOCOMMERCE_UNAVAILABLE',malformed:'MALFORMED_SUCCESS_SCHEMA',bootstrap:'HANDSHAKE_BOOTSTRAP_SUCCESS',personal:'HANDSHAKE_PERSONAL_LOGIN_SUCCESS',preflight:'PREFLIGHT_FAILURE',html:'SERVER_SECURITY_OR_WAF_RESPONSE',ip:'IP_TEMPORARILY_BLOCKED',noresponse:'TRANSPORT_OUTCOME_UNKNOWN_NO_RESPONSE'};assert.strictEqual(report.diagnostic_category,expected[mode]);
 w.document.querySelector('#wsm-save-report').click();assert.strictEqual(saved,copied);if(mode!=='invalid_input')assert.strictEqual(w.document.querySelector('#wsm-key').value,'');for(const val of [key,...canaries]){assert(!copied.includes(val));assert(!saved.includes(val));assert(!view.includes(val));assert(!w.document.documentElement.outerHTML.includes(val));assert(!JSON.stringify(logs).includes(val));}
 d.window.close();
}
async function repeatTest(){
 const vc=new VirtualConsole();vc.on('jsdomError',()=>{});const d=new JSDOM(html,{url:'http://tauri.localhost/connect.html',runScripts:'outside-only',virtualConsole:vc}),w=d.window;
 Object.assign(w,{Headers,Request,Response,AbortController,ReadableStream,TextEncoder,Uint8Array});let gets=0,posts=0,copied='';
 w.console={time(){},timeEnd(){},info(){},error(){}};Object.defineProperty(w.navigator,'clipboard',{configurable:true,value:{writeText:async x=>{copied=x}}});w.document.execCommand=()=>{copied=w.document.querySelector('textarea').value;return true};w.__TAURI_INTERNALS__={invoke:async()=>{throw Error('unexpected')}};w.fetch=async()=>{throw Error('offline')};w.eval(bundle);
 w.WsmNativeFetch=async(url,init)=>{if(init.method==='GET'){gets++;return new Response(JSON.stringify({namespace:'wsm/v1',routes:{}}));}posts++;return new Response(JSON.stringify({code:'wsm_invalid_key'}),{status:401,headers:{'content-type':'application/json'}})};
 w.eval([...w.document.querySelectorAll('script:not([src])')].map(x=>x.textContent).find(x=>x.includes('function requestJson')));w.document.querySelector('#wsm-site').value='rointansupplement.ir';
 const form=w.document.querySelector('#wsm-connect-form'),button=w.document.querySelector('#wsm-connect'),key='wsm_ak_'+'a'.repeat(64);let ids=[];
 for(let i=0;i<2;i++){w.document.querySelector('#wsm-key').value=key;if(i===0)button.click();else w.document.querySelector('#wsm-manual-again').click();while(button.disabled)await new Promise(r=>setTimeout(r,5));if(i===1)delete w.navigator.clipboard;w.document.querySelector('#wsm-copy-report').click();await new Promise(r=>setTimeout(r,0));ids.push(JSON.parse(copied).request_id);}
 assert.strictEqual(gets,1);assert.strictEqual(posts,2);assert.notStrictEqual(ids[0],ids[1]);d.window.close();
}
(async()=>{for(const mode of ['invalid','html','ip','noresponse','preflight','bad','owner','crypto','woo','malformed','bootstrap','personal','invalid_input','header_timeout','body_timeout','redirect_same','redirect_other','empty','badjson','successhtml','unknown','uifail'])await run(mode);await repeatTest();console.log('22 handler vectors plus cached preflight and attempt reset PASS')})().catch(()=>{console.error('handler integration test failed');process.exitCode=1});
