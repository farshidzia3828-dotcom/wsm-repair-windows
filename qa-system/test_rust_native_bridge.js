'use strict';
const assert = require('assert');
const {tryFallback,handshake,wireDirect,safeMetadata,serializeReport}=require('./rust_native_bridge.js');
(async()=>{
  const canary='FAKE_SENSITIVE_CANARY_ONLY_81475';
  assert.strictEqual(serializeReport({token:canary}), '{}');
  let calls=[]; const invoke=async(name,args)=>{ calls.push(name);assert(!JSON.stringify(args||{}).includes('unexpected'));
    if(name==='wsm_diagnostic_public_get')return {diagnostic:{invocation_accepted:true,response_received:true,http_status:200,network_dispatch_confirmed:true,schema_category:'PUBLIC_API_VALID',extra:canary}};
    return {diagnostic:{invocation_accepted:true,response_received:true,http_status:200,network_dispatch_confirmed:true,json_parse_result:'SUCCESS',extra:canary},application:{login_required:true,token:canary,refresh_token:canary,device_id:0,signing_key:''}};
  };
  assert.strictEqual(await tryFallback({attempted:true,success:true,response_received:true},invoke),null);
  assert.strictEqual(await tryFallback({attempted:true,success:false,response_received:true},invoke),null);
  const d=await tryFallback({attempted:true,success:false,response_received:false},invoke);assert.strictEqual(calls.length,1);assert.strictEqual(d.schema_category,'PUBLIC_API_VALID');assert(!JSON.stringify(d).includes(canary));
  const input={access_key:canary,client_id:'client',device_name:'device',platform:'Windows',os_version:'',app_version:'2'};
  let result=await handshake(invoke,JSON.stringify(input),()=>{},meta=>assert(!JSON.stringify(meta).includes(canary)));assert(result.response.ok);assert.strictEqual(calls.filter(x=>x==='wsm_diagnostic_handshake_post').length,1);assert.strictEqual(result.payload.token,canary);
  for(const status of [401,403,429,500]){
    let n=0;const output=[];
    try { await handshake(async()=>{n++;return {diagnostic:{http_status:status,response_received:true,network_dispatch_confirmed:true,json_parse_result:'SUCCESS',wp_error_code:'wsm_invalid_key',extra:canary},application:{token:canary}}},JSON.stringify(input),()=>{},x=>output.push(JSON.stringify(x)));assert.fail('expected error'); }
    catch(e){assert.strictEqual(e.httpStatus,status);if(status===401)assert.strictEqual(e.category,'ACCESS_KEY_INVALID_REVOKED_OR_EXPIRED');assert(!JSON.stringify(e).includes(canary));}
    assert.strictEqual(n,1);assert(!output.join('').includes(canary));
  }
  let n=0;try {await handshake(async()=>{n++;throw new Error(canary)},JSON.stringify(input),()=>{},()=>{});assert.fail('expected failure');} catch(e){assert(!JSON.stringify(e).includes(canary));} assert.strictEqual(n,1);
  const personal=await handshake(async()=>({diagnostic:{http_status:200,response_received:true,json_parse_result:'SUCCESS'},application:{login_required:false,token:canary,refresh_token:canary,signing_key:canary,device_id:1}}),JSON.stringify(input),()=>{},()=>{});
  assert(personal.response.ok);
  const handlers={};const button={addEventListener:(type,fn)=>handlers[type]=fn};let busy=false,submitCount=0;
  wireDirect(button,()=>!busy,()=>{submitCount++;busy=true;});assert.strictEqual(submitCount,0);handlers.click();handlers.click();assert.strictEqual(submitCount,1);busy=false;handlers.click();assert.strictEqual(submitCount,2);
  assert(!JSON.stringify(safeMetadata({application:{token:canary},safe_error:{safe_error_kind:canary}})).includes(canary));
  console.log('RUST BRIDGE DOM-STUB VECTORS PASS');
})().catch(e=>{console.error('RUST BRIDGE DOM-STUB VECTORS FAILED',e.name);process.exitCode=1});
