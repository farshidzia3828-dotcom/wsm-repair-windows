'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const bridge = require('./rust_native_bridge.js');
const random = {getRandomValues(a){ return a.fill(7); }};
const valid = () => ({diagnostic:{invocation_accepted:true,network_dispatch_confirmed:true,response_received:true,
  http_status:200,redirect_detected:false,json_parse_result:'SUCCESS',schema_category:'PUBLIC_API_VALID'}});
const dummyKey=['FAKE','KEY','FOR','LOCAL','TEST','ONLY'].join('_');
const dummyToken=['FAKE','TOKEN','FOR','LOCAL','TEST','ONLY'].join('_');
const dummyRefresh=['FAKE','REFRESH','FOR','LOCAL','TEST','ONLY'].join('_');
const body=JSON.stringify({access_key:dummyKey,client_id:'id',device_name:'',platform:'Windows',os_version:'',app_version:'2'});
const application={login_required:true,token:dummyToken,refresh_token:dummyRefresh,device_id:0,signing_key:''};
const success=()=>({diagnostic:{response_received:true,http_status:200,json_parse_result:'SUCCESS',network_dispatch_confirmed:true},application});
const noop=()=>{};
const reject=async p=>{let failed=false;try{await p}catch(_){failed=true}assert.equal(failed,true)};
const deferred=()=>{let resolve,reject;let promise=new Promise((a,b)=>{resolve=a;reject=b});return {promise,resolve,reject}};
(async()=>{
  const calls=[];let diag=valid();
  const invoke=async(name,args)=>{calls.push({name,id:args.attemptId});if(name==='wsm_diagnostic_public_get')return diag;return success();};
  const gate=bridge.createGate(invoke,random);
  assert.equal(gate.snapshot().state,'IDLE');
  await reject(gate.handshake('none',body,noop,noop));assert.equal(calls.length,0);
  const id=gate.begin();assert.equal(typeof id,'string');assert.equal(id.length,32);
  await reject(gate.handshake(id,body,noop,noop));assert.equal(calls.length,0);
  let result=await gate.diagnose(id);assert.equal(result.passed,true);assert.equal(gate.snapshot().state,'DIAGNOSTIC_PASSED');
  assert(!JSON.stringify(result).includes(dummyToken));
  await reject(gate.handshake('0'.repeat(32),body,noop,noop));assert.equal(calls.length,1);
  const out=await gate.handshake(id,body,noop,noop);assert.equal(out.response.ok,true);
  assert.equal(gate.snapshot().state,'HANDSHAKE_COMPLETE');
  await reject(gate.handshake(id,body,noop,noop));assert.equal(calls.filter(x=>x.name==='wsm_diagnostic_handshake_post').length,1);
  const next=gate.begin();assert.notEqual(next,id);await reject(gate.handshake(id,body,noop,noop));
  diag={diagnostic:{invocation_accepted:true,response_received:true,network_dispatch_confirmed:true,http_status:200,json_parse_result:'SUCCESS',schema_category:'PUBLIC_API_INVALID'}};
  result=await gate.diagnose(next);assert.equal(result.passed,false);assert.equal(gate.snapshot().state,'DIAGNOSTIC_FAILED');
  await reject(gate.handshake(next,body,noop,noop));
  for(const bad of [null,{}, {diagnostic:{...valid().diagnostic,json_parse_result:'FAILURE'}},
    {diagnostic:{...valid().diagnostic,redirect_detected:true}}, {diagnostic:{...valid().diagnostic,http_status:503}},
    {diagnostic:{...valid().diagnostic,network_dispatch_confirmed:'unknown'}}, {webview:{success:true}}]){
    diag=bad;const trial=gate.begin();assert.equal((await gate.diagnose(trial)).passed,false);await reject(gate.handshake(trial,body,noop,noop));
  }
  for(const error of [new Error('timeout'),new Error('exception')]){
    const g=bridge.createGate(async()=>{throw error},random);const trial=g.begin();
    assert.equal((await g.diagnose(trial)).passed,false);assert.equal(g.snapshot().state,'DIAGNOSTIC_FAILED');await reject(g.handshake(trial,body,noop,noop));
  }
  const savedSetTimeout=global.setTimeout;
  try {
    global.setTimeout=(fn)=>savedSetTimeout(fn,0);
    const stalled=bridge.createGate(()=>new Promise(()=>{}),random);const trial=stalled.begin();
    assert.equal((await stalled.diagnose(trial)).passed,false);
    assert.equal(stalled.snapshot().state,'DIAGNOSTIC_FAILED');await reject(stalled.handshake(trial,body,noop,noop));
  } finally { global.setTimeout=savedSetTimeout; }
  const first=deferred(),second=deferred();let n=0;
  const racing=bridge.createGate(async name=>name==='wsm_diagnostic_public_get'?(++n===1?first.promise:second.promise):success(),random);
  const a=racing.begin();const waiting=racing.diagnose(a);assert.equal(racing.snapshot().state,'DIAGNOSTIC_RUNNING');
  assert.equal(racing.begin(),null);await reject(racing.handshake(a,body,noop,noop));racing.cancel(a);
  const b=racing.begin();assert.notEqual(a,b);const newer=racing.diagnose(b);first.resolve(valid());
  assert.equal((await waiting).passed,false);await reject(racing.handshake(a,body,noop,noop));
  second.resolve(valid());assert.equal((await newer).passed,true);await reject(racing.handshake(a,body,noop,noop));
  const one=racing.handshake(b,body,noop,noop);await reject(racing.handshake(b,body,noop,noop));await one;
  assert(!JSON.stringify(racing.snapshot()).includes('FAKE_'));
  assert.equal(typeof bridge.handshake,'undefined');
  const source=fs.readFileSync(require.resolve('./rust_native_bridge.js'),'utf8');
  assert.equal((source.match(/invoke\('wsm_diagnostic_handshake_post'/g)||[]).length,1);
  assert(source.indexOf('async function performHandshake')<source.indexOf('function createGate'));
  console.log('NATIVE DIAGNOSTIC GATE TESTS PASS');
})().catch(e=>{console.error('NATIVE DIAGNOSTIC GATE TESTS FAIL:',e && e.message ? e.message : 'assertion');process.exitCode=1});
