'use strict';
const assert = require('assert');
const engine = require('./personal_connection_engine.js');
(async () => {
  const privateMarker = 'unit_private_marker_never_display';
  const vectors = [
    [401,JSON.stringify({code:'wsm_invalid_key',message:privateMarker}),'application/json','ACCESS_KEY_INVALID_REVOKED_OR_EXPIRED'],
    [403,JSON.stringify({code:'unknown',message:privateMarker}),'application/json','SERVER_AUTHORIZATION_REJECTED'],
    [403,'<html>'+privateMarker+'</html>','text/html','SERVER_SECURITY_OR_WAF_RESPONSE'],
    [429,JSON.stringify({code:'wsm_ip_blocked'}),'application/json','IP_TEMPORARILY_BLOCKED'],
    [500,JSON.stringify({code:'wsm_woo_missing'}),'application/json','SERVER_WOOCOMMERCE_UNAVAILABLE'],
    [200,'{bad','application/json','MALFORMED_JSON_SUCCESS_RESPONSE']
  ];
  for (const [status,body,type,category] of vectors) {
    let calls=0;
    await assert.rejects(engine.connectStore('https://rointansupplement.ir',privateMarker,{isTauri:true,handshakeDiagnostics:true,nativeFetch:async()=>{calls++;return new Response(body,{status,headers:{'content-type':type}})}}), error => {
      const safe=engine.redactDiagnostic(error); assert.strictEqual(safe.category,category); assert.strictEqual(safe.httpStatus,status); assert(!JSON.stringify(safe).includes(privateMarker)); return true;
    });
    assert.strictEqual(calls,1);
  }
  let calls=0;
  const body=JSON.stringify({login_required:true,token:privateMarker,refresh_token:privateMarker,signing_key:'',device_id:0});
  const ok=await engine.connectStore('https://rointansupplement.ir',privateMarker,{isTauri:true,handshakeDiagnostics:true,nativeFetch:async()=>{calls++;return new Response(body,{status:200,headers:{'content-type':'application/json'}})}});
  assert.strictEqual(ok.handshakeDiagnostic.schema_category,'BOOTSTRAP_LOGIN_REQUIRED'); assert.strictEqual(calls,1);
  assert(!JSON.stringify(ok.handshakeDiagnostic).includes(privateMarker));
  await assert.rejects(engine.connectStore('https://rointansupplement.ir',privateMarker,{isTauri:true,handshakeDiagnostics:true,timeout:100,nativeFetch:async()=>({status:200,ok:true,headers:{get:()=>''},text:()=>new Promise(()=>{})})}),e=>e.category==='TIMEOUT_READING_RESPONSE_BODY'&&e.httpStatus===200);
  console.log('6 HTTP dispatch vectors, 1 bootstrap vector, 1 post-header timeout PASS');
})().catch(()=>{console.error('engine diagnostic test failed');process.exitCode=1});
