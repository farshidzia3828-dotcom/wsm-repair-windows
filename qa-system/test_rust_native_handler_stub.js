'use strict';
const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
const engine=require('./personal_connection_engine.js'),matrix=require('./personal_transport_matrix.js'),bridge=require('./rust_native_bridge.js');
const marker=['FAKE','PRIVATE','TEST','MARKER','67291'].join('_'),injection=fs.readFileSync(process.argv[2],'utf8');
const handlers={},nodes={},calls=[],copies=[],saved=[],statuses=[];let lastPromise,diagPass=false,resolveDiag=null;
function node(id){if(!nodes[id])nodes[id]={hidden:false,textContent:'',addEventListener(type,fn){handlers[id+':'+type]=fn},click(){if(handlers[id+':click'])handlers[id+':click']()},remove(){},select(){}};return nodes[id]}
const document={getElementById:node,createElement:()=>node('temporary'),body:{appendChild(){}},execCommand(){return true}};
const body=JSON.stringify({access_key:marker,client_id:'client',device_name:'device',platform:'Windows',os_version:'',app_version:'2'});
const diag=()=>({diagnostic:{invocation_accepted:true,network_dispatch_confirmed:true,response_received:true,http_status:200,json_parse_result:'SUCCESS',schema_category:diagPass?'PUBLIC_API_VALID':'PUBLIC_API_INVALID'}});
const invoke=async(name,args)=>{calls.push({name,id:args && args.attemptId});
  if(name==='wsm_diagnostic_public_get'){if(resolveDiag)return await resolveDiag;return diag()}
  return {diagnostic:{invocation_accepted:true,network_dispatch_confirmed:true,response_received:true,http_status:200,json_parse_result:'SUCCESS',schema_category:'HANDSHAKE_JSON'},application:{login_required:true,token:marker,refresh_token:marker,device_id:0,signing_key:''}};
};
const reply=()=>new Response(JSON.stringify({namespace:'wsm/v1',routes:{}}),{status:200,headers:{'Content-Type':'application/json'}});
const win={WsmConnection:engine,WsmTransportMatrix:matrix,WsmRustNative:bridge,WsmRustInvoke:invoke,__TAURI_INTERNALS__:{invoke},location:{hostname:'tauri.localhost',protocol:'https:',origin:'https://tauri.localhost'},fetch:async()=>reply(),WsmNativeFetch:async()=>reply()};
const ctx={window:win,document,navigator:{clipboard:{writeText:async v=>copies.push(v)}},crypto:{getRandomValues:a=>a.fill(8)},Uint8Array,Date,JSON,Math,Number,String,Error,URL:{createObjectURL:b=>{saved.push(b.data);return 'blob:safe'},revokeObjectURL(){}},Blob:class{constructor(parts){this.data=parts.join('')}},setStatus:s=>statuses.push(s),requestInFlight:false,form:{requestSubmit(){ctx.secureBegin();ctx.requestInFlight=true;lastPromise=ctx.requestJson('https://rointansupplement.ir/wp-json/wsm/v1/handshake',{method:'POST',body},1000).finally(()=>{ctx.requestInFlight=false})}}};
vm.createContext(ctx);vm.runInContext(injection,ctx);
(async()=>{
  ctx.secureBegin();ctx.requestInFlight=true;
  try{await ctx.requestJson('https://rointansupplement.ir/wp-json/wsm/v1/handshake',{method:'POST',body},1000);assert.fail('diagnostic must gate') }catch(_){}ctx.requestInFlight=false;
  assert.equal(calls.filter(x=>x.name==='wsm_diagnostic_handshake_post').length,0);
  assert.equal(ctx.secureAttempt.handshake,'NOT_STARTED');assert.equal(ctx.secureAttempt.selected_transport,'none');assert.equal(ctx.secureAttempt.preflight_selection_reason,'RUST_NATIVE_DIAGNOSTIC_FAILED');assert.equal(node('wsm-direct-handshake').hidden,false);
  node('wsm-direct-handshake').click();try{await lastPromise;assert.fail('failed diagnostic must gate')}catch(_){}
  assert.equal(calls.filter(x=>x.name==='wsm_diagnostic_handshake_post').length,0);
  diagPass=true;let resolve;resolveDiag=new Promise(r=>{resolve=r});
  node('wsm-direct-handshake').click();node('wsm-direct-handshake').click();
  const diagCount=calls.filter(x=>x.name==='wsm_diagnostic_public_get').length;resolve(diag());await lastPromise;resolveDiag=null;
  assert.equal(calls.filter(x=>x.name==='wsm_diagnostic_public_get').length,diagCount);
  assert.equal(calls.filter(x=>x.name==='wsm_diagnostic_handshake_post').length,1);
  const post=calls.find(x=>x.name==='wsm_diagnostic_handshake_post');const passedDiag=calls.filter(x=>x.name==='wsm_diagnostic_public_get').at(-1);
  assert.equal(post.id,passedDiag.id);assert.equal(ctx.secureAttempt.handshake,'SUCCESS');
  handlers['wsm-copy-report:click']();handlers['wsm-save-report:click']();await Promise.resolve();
  for(const output of [JSON.stringify(ctx.secureAttempt),copies.join(''),saved.join(''),statuses.join(''),...Object.values(nodes).map(x=>String(x.textContent))])assert(!output.includes(marker));
  console.log('NATIVE GATED INJECTED HANDLER TEST PASS');
})().catch(e=>{console.error('NATIVE GATED INJECTED HANDLER TEST FAIL:',e && e.message ? e.message : 'assertion');process.exitCode=1});
