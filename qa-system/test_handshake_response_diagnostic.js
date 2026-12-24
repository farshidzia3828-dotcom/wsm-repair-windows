'use strict';
const assert = require('assert');
const d = require('./handshake_response_diagnostic.js');
const cases = [
 [400,'application/json','{"code":"rest_invalid_param"}','HANDSHAKE_BAD_REQUEST'],
 [401,'application/json','{"code":"wsm_invalid_key"}','ACCESS_KEY_INVALID_REVOKED_OR_EXPIRED'],
 [403,'application/json','{"code":"wsm_user_invalid"}','ACCESS_KEY_OWNER_NOT_ALLOWED'],
 [429,'application/json','{"code":"wsm_ip_blocked"}','IP_TEMPORARILY_BLOCKED'],
 [500,'application/json','{"code":"wsm_crypto_unavailable"}','SERVER_CRYPTO_UNAVAILABLE'],
 [500,'application/json','{"code":"wsm_woo_missing"}','SERVER_WOOCOMMERCE_UNAVAILABLE'],
 [401,'application/json','{"code":"not_allowlisted"}','SERVER_AUTHORIZATION_REJECTED'],
 [403,'application/json','{"code":"not_allowlisted"}','SERVER_AUTHORIZATION_REJECTED'],
 [403,'text/html','<!doctype html><html>private</html>','SERVER_SECURITY_OR_WAF_RESPONSE'],
 [403,'application/json','<html>private</html>','SERVER_SECURITY_OR_WAF_RESPONSE'],
 [503,'','<html>private</html>','SERVER_SECURITY_OR_WAF_RESPONSE'],
 [200,'text/html','<html>private</html>','NON_JSON_SERVER_RESPONSE'],
 [200,'application/json','{broken','MALFORMED_JSON_SUCCESS_RESPONSE'],
 [200,'application/json','','EMPTY_SERVER_RESPONSE'],
 [200,'application/json','{}','MALFORMED_SUCCESS_SCHEMA'],
 [302,'','','HANDSHAKE_REDIRECT_REJECTED'],
];
for (const [status,type,text,expected] of cases) assert.strictEqual(d.classifyResponse(status,type,text).diagnostic_category,expected);
const mark='redaction_canary_abstract';
const bootstrap={login_required:true,token:mark,refresh_token:mark,device_id:0,signing_key:''};
const personal={login_required:false,token:mark,refresh_token:mark,device_id:5,signing_key:mark};
for (const [data,category] of [[bootstrap,'BOOTSTRAP_LOGIN_REQUIRED'],[personal,'PERSONAL_LOGIN_READY']]) {
 const result=d.classifyResponse(200,'application/json',JSON.stringify(data));
 assert.strictEqual(result.schema_category,category);assert.strictEqual(result.schema_valid,true);assert(!JSON.stringify(result).includes(mark));
}
assert.strictEqual(d.classifySchema({...bootstrap,refresh_token:''}).schema_valid,false);
assert.strictEqual(d.classifySchema({...personal,device_id:0}).schema_valid,false);
const out=d.classifyResponse(403,'text/html','<html>'+mark+'</html>');assert(!JSON.stringify(out).includes(mark));
assert.strictEqual(d.classifyResponse(403,'application/json',JSON.stringify({code:mark,message:mark})).wp_error_code,'WP_ERROR_UNKNOWN');
console.log('16 HTTP vectors, 4 schema vectors, redaction checks PASS');
