/* Fixed-command bridge. Never copy application data into diagnostic metadata. */
'use strict';
const diagnostic = require('./handshake_response_diagnostic.js');
const KINDS = new Set(['REQUEST_BUILD_ERROR','CONNECT_ERROR','TIMEOUT_CONNECT_OR_RESPONSE','REQUEST_SEND_ERROR','RESPONSE_BODY_ERROR','RESPONSE_DECODE_ERROR','REDIRECT_ERROR','HTTP_STATUS_AVAILABLE','UNKNOWN_REQWEST_ERROR']);
const STAGES = new Set(['CLIENT_BUILD','REQUEST_BUILD','REQUEST_SEND','RESPONSE_HEADERS','RESPONSE_BODY','JSON_DECODE']);
const FLAGS = ['is_builder','is_request','is_connect','is_timeout','is_body','is_decode','is_redirect'];
const CODES = new Set(['wsm_invalid_key','wsm_user_invalid','wsm_ip_blocked','wsm_crypto_unavailable','wsm_woo_missing','wsm_client_id_invalid','wsm_device_blocked','wsm_device_pending','wsm_device_unavailable','wsm_device_schema_unavailable','wsm_bootstrap_random_failed','wsm_signing_key_failed','rest_invalid_param','rest_missing_callback_param']);
const safeReports = new WeakSet();
function createReport() {
  const report={}; safeReports.add(report); return report;
}
function serializeReport(report) {
  return report && safeReports.has(report) ? JSON.stringify(report,null,2) : '{}';
}
function safeMetadata(raw) {
  const d = raw && typeof raw === 'object' ? raw : {}, e = d.safe_error && typeof d.safe_error === 'object' ? d.safe_error : {};
  const error = {safe_error_kind:KINDS.has(e.safe_error_kind)?e.safe_error_kind:null,safe_error_stage:STAGES.has(e.safe_error_stage)?e.safe_error_stage:null};
  for (const f of FLAGS) error[f]=e[f]===true;
  const status=Number.isInteger(d.http_status)&&d.http_status>=100&&d.http_status<=599?d.http_status:null;
  return {transport:'rust_native',invocation_accepted:d.invocation_accepted===true,
    network_dispatch_confirmed:d.network_dispatch_confirmed===true?true:d.network_dispatch_confirmed===false?false:'unknown',
    response_received:d.response_received===true,elapsed_ms:Number.isFinite(d.elapsed_ms)?Math.max(0,Math.min(300000,Math.round(d.elapsed_ms))):0,
    http_status:status, content_type_category:['JSON_DECLARED','HTML_DECLARED','TEXT','UNKNOWN'].includes(d.content_type_category)?d.content_type_category:'UNKNOWN',
    redirect_detected:d.redirect_detected===true,json_parse_result:['SUCCESS','FAILURE','NOT_ATTEMPTED'].includes(d.json_parse_result)?d.json_parse_result:'NOT_ATTEMPTED',
    schema_category:['PUBLIC_API_VALID','PUBLIC_API_INVALID','HANDSHAKE_JSON','MALFORMED_SUCCESS','HTTP_ERROR','REDIRECT','INVALID_JSON','BODY_LIMIT_EXCEEDED','INVALID_INPUT','NO_RESPONSE'].includes(d.schema_category)?d.schema_category:'NO_RESPONSE',
    wp_error_code:CODES.has(d.wp_error_code)?d.wp_error_code:null,safe_error:error};
}
async function performHandshake(invoke, attemptId, body, observe, record) {
  let input;
  try { input=JSON.parse(body); } catch (_) { throw {category:'INVALID_RESPONSE'}; }
  observe('H04_REQUEST_CREATED',{}); observe('H05_REQUEST_DISPATCHED',{});
  let result;
  try { result=await invoke('wsm_diagnostic_handshake_post',{input,attemptId}); }
  catch (_) { observe('TRANSPORT_INVOCATION_RETURNED',{}); throw {category:'TRANSPORT_OUTCOME_UNKNOWN_NO_RESPONSE'}; }
  const d=safeMetadata(result && result.diagnostic); record(d);
  if (!d.response_received || d.http_status===null) { observe('TRANSPORT_INVOCATION_RETURNED',{}); throw {category:'TRANSPORT_OUTCOME_UNKNOWN_NO_RESPONSE'}; }
  const status=d.http_status;
  observe('H06_RESPONSE_HEADERS_RECEIVED',{http_status:status});
  if(d.redirect_detected || (status>=300&&status<400)) { observe('REDIRECT_DETECTED',{redirect_host_same:null}); throw {category:'HANDSHAKE_REDIRECT_REJECTED',httpStatus:status}; }
  if(d.json_parse_result!=='NOT_ATTEMPTED') { observe('H07_RESPONSE_BODY_RECEIVED',{}); observe('H08_JSON_PARSE_COMPLETED',{json_parse_result:d.json_parse_result}); }
  if (status>=200&&status<300) {
    if(d.json_parse_result!=='SUCCESS') throw {category:'MALFORMED_SUCCESS_SCHEMA',httpStatus:status};
    const payload=result && result.application;
    const value=payload && payload.data && typeof payload.data==='object' ? payload.data : payload;
    const schema=diagnostic.classifySchema(value);
    const classified={content_type_category:d.content_type_category,json_parse_result:d.json_parse_result,wp_error_code:null,...schema,
      diagnostic_category:schema.schema_category==='BOOTSTRAP_LOGIN_REQUIRED'?'HANDSHAKE_BOOTSTRAP_SUCCESS':schema.schema_category==='PERSONAL_LOGIN_READY'?'HANDSHAKE_PERSONAL_LOGIN_SUCCESS':'MALFORMED_SUCCESS_SCHEMA'};
    observe('H09_RESPONSE_CLASSIFIED',classified);
    if(!schema.schema_valid) throw {category:'MALFORMED_SUCCESS_SCHEMA',httpStatus:status};
    observe('H10_SUCCESS_SCHEMA_VALIDATED',{});
    return {response:{ok:true,status},payload};
  }
  const code=d.wp_error_code;
  const category=status===400?'HANDSHAKE_BAD_REQUEST':status===401&&code==='wsm_invalid_key'?'ACCESS_KEY_INVALID_REVOKED_OR_EXPIRED':status===403&&code==='wsm_user_invalid'?'ACCESS_KEY_OWNER_NOT_ALLOWED':status===429&&code==='wsm_ip_blocked'?'IP_TEMPORARILY_BLOCKED':status===500&&code==='wsm_crypto_unavailable'?'SERVER_CRYPTO_UNAVAILABLE':status===500&&code==='wsm_woo_missing'?'SERVER_WOOCOMMERCE_UNAVAILABLE':status===401||status===403?'SERVER_AUTHORIZATION_REJECTED':'UNKNOWN_SAFE_SERVER_ERROR';
  if(d.json_parse_result!=='NOT_ATTEMPTED') observe('H09_RESPONSE_CLASSIFIED',{content_type_category:d.content_type_category,json_parse_result:d.json_parse_result,wp_error_code:code,schema_category:code?'WP_REST_ERROR':d.json_parse_result==='SUCCESS'?'UNKNOWN_JSON':'NON_JSON',schema_valid:false,missing_field_count:0,diagnostic_category:category});
  throw {category,httpStatus:status,serverCode:code};
}
// One gate is private to the page. It never stores request or response data.
function createGate(invoke, random) {
  let state='IDLE', current=null, generation=0, sequence=0;
  const matches = id => typeof id==='string' && id===current;
  function begin() {
    if (state==='DIAGNOSTIC_RUNNING' || state==='HANDSHAKE_RUNNING' || sequence>=0xffffffff) return null;
    if (!random || typeof random.getRandomValues!=='function' || typeof invoke!=='function') return null;
    const bytes=new Uint8Array(12);
    try { random.getRandomValues(bytes); } catch (_) { state='DIAGNOSTIC_FAILED'; return null; }
    sequence++; generation++;
    current=Array.from(bytes,x=>x.toString(16).padStart(2,'0')).join('')+sequence.toString(16).padStart(8,'0');
    state='IDLE'; return current;
  }
  async function diagnose(id) {
    if (!matches(id) || state!=='IDLE') return {passed:false,diagnostic:null};
    state='DIAGNOSTIC_RUNNING'; const serial=generation;
    let raw, timer;
    try {
      const deadline=new Promise((_,reject)=>{ timer=setTimeout(()=>reject(null),20000); });
      raw=await Promise.race([invoke('wsm_diagnostic_public_get',{attemptId:id}),deadline]);
    } catch (_) { if (serial===generation) state='DIAGNOSTIC_FAILED'; return {passed:false,diagnostic:null}; }
    finally { if (timer!==undefined) clearTimeout(timer); }
    if (serial!==generation || !matches(id) || state!=='DIAGNOSTIC_RUNNING') return {passed:false,diagnostic:null};
    const d=safeMetadata(raw && raw.diagnostic);
    const passed=d.invocation_accepted && d.response_received && d.network_dispatch_confirmed===true &&
      d.http_status>=200 && d.http_status<300 && !d.redirect_detected &&
      d.json_parse_result==='SUCCESS' && d.schema_category==='PUBLIC_API_VALID';
    state=passed?'DIAGNOSTIC_PASSED':'DIAGNOSTIC_FAILED';
    return {passed,diagnostic:d};
  }
  async function handshake(id, body, observe, record) {
    if (!matches(id) || state!=='DIAGNOSTIC_PASSED') throw {category:'NATIVE_DIAGNOSTIC_REQUIRED'};
    state='HANDSHAKE_RUNNING'; const serial=generation;
    try {
      const result=await performHandshake(invoke,id,body,observe,record);
      if (serial!==generation || !matches(id)) throw {category:'NATIVE_ATTEMPT_STALE'};
      state='HANDSHAKE_COMPLETE'; return result;
    } catch (error) { if(serial===generation)state='DIAGNOSTIC_FAILED'; throw error; }
  }
  function cancel(id) { if(matches(id)) { generation++; current=null; state='DIAGNOSTIC_FAILED'; } }
  function snapshot() { return {state}; }
  return Object.freeze({begin,diagnose,handshake,cancel,snapshot});
}
function wireDirect(button, canRun, submit) {
  let pending=false;
  button.addEventListener('click',function(){if(pending||!canRun())return;pending=true;try {submit();} finally {pending=false;}});
}
module.exports=Object.freeze({safeMetadata,createGate,wireDirect,createReport,serializeReport});
