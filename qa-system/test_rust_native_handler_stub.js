'use strict';
const assert=require('assert'),vm=require('vm'),fs=require('fs');
const engine=require('./personal_connection_engine.js'),matrix=require('./personal_transport_matrix.js'),bridge=require('./rust_native_bridge.js');
const marker='FAKE_SECRET_CANARY_713488',injection=fs.readFileSync(process.argv[2],'utf8');
const handlers={},nodes={};let calls=[],copies=[],saved=[],statuses=[],inFlight=false,lastPromise,postStatus=200;
function node(id){if(!nodes[id])nodes[id]={hidden:false,textContent:'',addEventListener(type,fn){handlers[id+':'+type]=fn},click(){if(handlers[id+':click'])handlers[id+':click']()},remove(){},select(){}};return nodes[id]}
const fakeDoc={getElementById:node,createElement:()=>node('temporary'),body:{appendChild(){}},execCommand(){return true}};
const body=JSON.stringify({access_key:marker,client_id:'client',device_name:'device',platform:'Windows',os_version:'',app_version:'2'});
const opts={method:'POST',body};
const invoke=async(name)=>{calls.push(name);if(name==='wsm_diagnostic_public_get')return {diagnostic:{invocation_accepted:true,network_dispatch_confirmed:'unknown',response_received:false,http_status:null,schema_category:'NO_RESPONSE',safe_error:{safe_error_kind:'CONNECT_ERROR',safe_error_stage:'REQUEST_SEND'}}};return postStatus===200 ? {diagnostic:{invocation_accepted:true,network_dispatch_confirmed:true,response_received:true,http_status:200,json_parse_result:'SUCCESS',schema_category:'HANDSHAKE_JSON'},application:{login_required:true,token:marker,refresh_token:marker,device_id:0,signing_key:''}} : {diagnostic:{invocation_accepted:true,network_dispatch_confirmed:true,response_received:true,http_status:postStatus,json_parse_result:'SUCCESS',schema_category:'HTTP_ERROR',wp_error_code:'wsm_invalid_key'},application:null}};
const win={WsmConnection:engine,WsmTransportMatrix:matrix,WsmRustNative:bridge,WsmRustInvoke:invoke,__TAURI_INTERNALS__:{invoke},location:{hostname:'tauri.localhost',protocol:'https:',origin:'https://tauri.localhost'},fetch:()=>Promise.reject(new TypeError('failed to fetch')),WsmNativeFetch:()=>Promise.reject('error sending request for url (redacted)')};
const ctx={window:win,document:fakeDoc,navigator:{clipboard:{writeText:async v=>{copies.push(v)}}},crypto:{getRandomValues:x=>x.fill(8)},Uint8Array,Date,JSON,Math,Number,String,Error,URL:{createObjectURL:b=>{saved.push(b.data);return 'blob:safe'},revokeObjectURL(){}},Blob:class{constructor(parts){this.data=parts.join('')}},setStatus:(s)=>statuses.push(s),requestInFlight:false,form:{requestSubmit(){ctx.secureBegin();ctx.requestInFlight=true;lastPromise=ctx.requestJson('https://rointansupplement.ir/wp-json/wsm/v1/handshake',opts,1000).finally(()=>{ctx.requestInFlight=false})}}};
vm.createContext(ctx);vm.runInContext(injection,ctx);
(async()=>{
 ctx.secureBegin();ctx.requestInFlight=true;try{await ctx.requestJson('https://rointansupplement.ir/wp-json/wsm/v1/handshake',opts,1000);assert.fail()}catch(_){}ctx.requestInFlight=false;
 assert.deepStrictEqual(calls,['wsm_diagnostic_public_get']);assert.strictEqual(node('wsm-direct-handshake').hidden,false);assert.strictEqual(ctx.secureAttempt.handshake,'NOT_STARTED');
 node('wsm-direct-handshake').click();await lastPromise;assert.deepStrictEqual(calls,['wsm_diagnostic_public_get','wsm_diagnostic_handshake_post']);assert.strictEqual(ctx.secureAttempt.handshake,'SUCCESS');
 handlers['wsm-copy-report:click']();handlers['wsm-save-report:click']();await Promise.resolve();
 assert(!JSON.stringify(ctx.secureAttempt).includes(marker));assert(!copies.join('').includes(marker));assert(!saved.join('').includes(marker));assert(!statuses.join('').includes(marker));for(const n of Object.values(nodes))assert(!String(n.textContent).includes(marker));
 let nativePosts=0;win.WsmNativeFetch=async (_url,init)=>{if(init.method==='GET')return {status:200,ok:true,headers:{get:()=> 'application/json'},json:async()=>({namespace:'wsm/v1',routes:{}})};nativePosts++;return {status:200,ok:true,headers:{get:()=> 'application/json'},text:async()=>JSON.stringify({login_required:true,token:marker,refresh_token:marker,device_id:0,signing_key:''})};};
 ctx.secureBegin();ctx.requestInFlight=true;await ctx.requestJson('https://rointansupplement.ir/wp-json/wsm/v1/handshake',opts,1000);ctx.requestInFlight=false;
 assert.strictEqual(nativePosts,1);assert.deepStrictEqual(calls,['wsm_diagnostic_public_get','wsm_diagnostic_handshake_post']);assert(!JSON.stringify(ctx.secureAttempt).includes(marker));
 for(const status of [401,403,429,500]){
   postStatus=status;ctx.publicCache=null;win.WsmNativeFetch=()=>Promise.reject('error sending request for url (redacted)');ctx.secureBegin();ctx.requestInFlight=true;
   try{await ctx.requestJson('https://rointansupplement.ir/wp-json/wsm/v1/handshake',opts,1000);assert.fail()}catch(_){}ctx.requestInFlight=false;
   const before=calls.length;node('wsm-direct-handshake').click();try{await lastPromise;assert.fail()}catch(_){}
   assert.strictEqual(calls.length,before+1);assert.strictEqual(ctx.secureAttempt.http_status,status);assert.strictEqual(ctx.secureAttempt.handshake,'FAIL');if(status===401)assert.strictEqual(ctx.secureAttempt.diagnostic_category,'ACCESS_KEY_INVALID_REVOKED_OR_EXPIRED');assert(!JSON.stringify(ctx.secureAttempt).includes(marker));
 }
 console.log('ACTUAL INJECTED HANDLER DOM-STUB PASS');
})().catch(e=>{console.error('ACTUAL INJECTED HANDLER DOM-STUB FAIL',e.name);process.exitCode=1});
