/* Pure metadata extraction. Never return or retain response bodies or messages. */
'use strict';
const SAFE_CODES = Object.freeze(['wsm_invalid_key', 'wsm_user_invalid', 'wsm_ip_blocked',
  'wsm_crypto_unavailable', 'wsm_woo_missing', 'wsm_client_id_invalid', 'wsm_device_blocked',
  'wsm_device_pending', 'wsm_device_unavailable', 'wsm_device_schema_unavailable',
  'wsm_bootstrap_random_failed', 'wsm_signing_key_failed', 'rest_invalid_param', 'rest_missing_callback_param']);
function classifySchema(data) {
  if (!data || typeof data !== 'object' || Array.isArray(data)) return {schema_category:'MALFORMED_SUCCESS',schema_valid:false,missing_field_count:1};
  const nonempty = value => typeof value === 'string' && value.length > 0;
  if (data.login_required === true) {
    const checks = [nonempty(data.token),nonempty(data.refresh_token),data.device_id === 0,data.signing_key === ''];
    const missing = checks.filter(x => !x).length;
    return {schema_category:missing ? 'MALFORMED_SUCCESS' : 'BOOTSTRAP_LOGIN_REQUIRED',schema_valid:missing === 0,missing_field_count:missing};
  }
  if (data.login_required === false) {
    const checks = [nonempty(data.token),nonempty(data.refresh_token),nonempty(data.signing_key),Number.isInteger(data.device_id) && data.device_id > 0];
    const missing = checks.filter(x => !x).length;
    return {schema_category:missing ? 'MALFORMED_SUCCESS' : 'PERSONAL_LOGIN_READY',schema_valid:missing === 0,missing_field_count:missing};
  }
  return {schema_category:'MALFORMED_SUCCESS',schema_valid:false,missing_field_count:1};
}
function classifyResponse(status, contentType, text) {
  const input = typeof text === 'string' ? text : '';
  const type = typeof contentType === 'string' ? contentType.toLowerCase().split(';',1)[0].trim() : '';
  const trimmed = input.trim();
  let category = trimmed ? 'UNKNOWN' : 'EMPTY';
  if (trimmed) {
    if (/^\s*<(?:!doctype\s+html|html|head|body)\b/i.test(input)) category = type === 'text/html' ? 'HTML_DECLARED' : 'HTML_DETECTED';
    else if (type === 'application/json' || type.endsWith('+json')) category = 'JSON_DECLARED';
    else if (type === 'text/html') category = 'HTML_DECLARED';
    else if (type.startsWith('text/')) category = 'TEXT';
  }
  const result = {content_type_category:category,json_parse_result:'NOT_ATTEMPTED',wp_error_code:null,schema_category:'NON_JSON',schema_valid:false,missing_field_count:0,diagnostic_category:null};
  if (status >= 300 && status < 400) { result.diagnostic_category = 'HANDSHAKE_REDIRECT_REJECTED'; return result; }
  if (!trimmed) { result.diagnostic_category = 'EMPTY_SERVER_RESPONSE'; return result; }
  let data;
  try { data = JSON.parse(input); result.json_parse_result = 'SUCCESS'; if (category !== 'JSON_DECLARED') result.content_type_category = 'JSON_DETECTED'; }
  catch (_) { result.json_parse_result = 'FAILURE'; }
  if (result.json_parse_result === 'FAILURE') {
    if ((status === 403 || status === 503) && (category === 'HTML_DECLARED' || category === 'HTML_DETECTED')) result.diagnostic_category = 'SERVER_SECURITY_OR_WAF_RESPONSE';
    else result.diagnostic_category = category === 'JSON_DECLARED' && status >= 200 && status < 300 ? 'MALFORMED_JSON_SUCCESS_RESPONSE' : 'NON_JSON_SERVER_RESPONSE';
    return result;
  }
  const object = data && typeof data === 'object' && !Array.isArray(data) ? data : null;
  if (status >= 400) {
    const raw = object && typeof object.code === 'string' ? object.code : null;
    result.wp_error_code = raw ? (SAFE_CODES.includes(raw) ? raw : 'WP_ERROR_UNKNOWN') : null;
    result.schema_category = raw ? 'WP_REST_ERROR' : 'UNKNOWN_JSON';
    if (status === 400) result.diagnostic_category = 'HANDSHAKE_BAD_REQUEST';
    else if (status === 401 && raw === 'wsm_invalid_key') result.diagnostic_category = 'ACCESS_KEY_INVALID_REVOKED_OR_EXPIRED';
    else if (status === 403 && raw === 'wsm_user_invalid') result.diagnostic_category = 'ACCESS_KEY_OWNER_NOT_ALLOWED';
    else if (status === 429 && raw === 'wsm_ip_blocked') result.diagnostic_category = 'IP_TEMPORARILY_BLOCKED';
    else if (status === 500 && raw === 'wsm_crypto_unavailable') result.diagnostic_category = 'SERVER_CRYPTO_UNAVAILABLE';
    else if (status === 500 && raw === 'wsm_woo_missing') result.diagnostic_category = 'SERVER_WOOCOMMERCE_UNAVAILABLE';
    else if (status === 401 || status === 403) result.diagnostic_category = 'SERVER_AUTHORIZATION_REJECTED';
    else result.diagnostic_category = 'UNKNOWN_SAFE_SERVER_ERROR';
    return result;
  }
  const payload = object && object.data && typeof object.data === 'object' && !Array.isArray(object.data) ? object.data : object;
  Object.assign(result,classifySchema(payload));
  result.diagnostic_category = result.schema_category === 'BOOTSTRAP_LOGIN_REQUIRED' ? 'HANDSHAKE_BOOTSTRAP_SUCCESS' : result.schema_category === 'PERSONAL_LOGIN_READY' ? 'HANDSHAKE_PERSONAL_LOGIN_SUCCESS' : 'MALFORMED_SUCCESS_SCHEMA';
  return result;
}
module.exports = Object.freeze({classifySchema,classifyResponse});
