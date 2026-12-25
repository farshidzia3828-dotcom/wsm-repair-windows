'use strict';
const assert=require('node:assert/strict');
const {createGate,safeMetadata,createReport,serializeReport}=require('./rust_native_bridge.js');
const marker=['FAKE','BRIDGE','SECRET','TEST','1729'].join('_');
const random={getRandomValues(a){return a.fill(3)}};
const valid={diagnostic:{invocation_accepted:true,network_dispatch_confirmed:true,response_received:true,http_status:200,json_parse_result:'SUCCESS',schema_category:'PUBLIC_API_VALID'}};
const input=JSON.stringify({access_key:marker,client_id:'local',device_name:'',platform:'Windows',os_version:'',app_version:'2'});
(async()=>{
  assert.equal(serializeReport({token:marker}),'{}');const report=createReport();report.safe='ok';assert(!serializeReport(report).includes(marker));
  assert(!JSON.stringify(safeMetadata({application:{token:marker},safe_error:{safe_error_kind:marker}})).includes(marker));
  for(const status of [401,403,429,500]){
    const calls=[];const gate=createGate(async(name,args)=>{calls.push(name);return name==='wsm_diagnostic_public_get'?valid:{diagnostic:{http_status:status,response_received:true,network_dispatch_confirmed:true,json_parse_result:'SUCCESS',wp_error_code:'wsm_invalid_key'},application:null}},random);
    const id=gate.begin();assert((await gate.diagnose(id)).passed);let error;
    try{await gate.handshake(id,input,()=>{},()=>{});}catch(e){error=e}
    assert(error);assert.equal(error.httpStatus,status);assert(!JSON.stringify(error).includes(marker));
    assert.deepEqual(calls,['wsm_diagnostic_public_get','wsm_diagnostic_handshake_post']);
  }
  const gate=createGate(async(name)=>name==='wsm_diagnostic_public_get'?valid:{diagnostic:{response_received:true,http_status:200,json_parse_result:'SUCCESS'},application:{login_required:true,token:marker}},random);
  const id=gate.begin();assert((await gate.diagnose(id)).passed);let error;
  try{await gate.handshake(id,input,()=>{},()=>{});}catch(e){error=e}
  assert(error);assert.equal(error.category,'MALFORMED_SUCCESS_SCHEMA');
  console.log('RUST BRIDGE SAFE SCHEMA TESTS PASS');
})().catch(e=>{console.error('RUST BRIDGE SAFE SCHEMA TESTS FAIL:',e&&e.message?e.message:'assertion');process.exitCode=1});
