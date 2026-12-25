// Fixed-origin, bounded native diagnostics. Runtime validation is still required.
use serde::{Deserialize, Serialize};
// Reuse the reqwest re-export of the pinned plugin; compile validation is pending.
use tauri_plugin_http::reqwest;

pub const PUBLIC_ENDPOINT: &str = "https://rointansupplement.ir/wp-json/wsm/v1/";
pub const HANDSHAKE_ENDPOINT: &str = "https://rointansupplement.ir/wp-json/wsm/v1/handshake";

// Never derive Debug: this value contains the access key.
#[derive(Deserialize, Serialize)]
#[serde(deny_unknown_fields)]
pub struct HandshakeInput {
    access_key: String,
    client_id: String,
    device_name: String,
    platform: String,
    os_version: String,
    app_version: String,
}

impl HandshakeInput {
    pub fn validate(mut self) -> Result<Self, &'static str> {
        self.access_key = self.access_key.trim().to_owned();
        fn limited(value: &str, maximum: usize, required: bool) -> bool {
            value.len() <= maximum && (!required || !value.trim().is_empty())
                && !value.chars().any(char::is_control)
        }
        if !limited(&self.access_key, 256, true)
            || !limited(&self.client_id, 128, true)
            || !limited(&self.device_name, 400, false)
            || !limited(&self.platform, 128, true)
            || !limited(&self.os_version, 128, false)
            || !limited(&self.app_version, 128, true) {
            return Err("INVALID_INPUT");
        }
        Ok(self)
    }
}

#[derive(Clone, Copy, Serialize)]
#[serde(rename_all = "SCREAMING_SNAKE_CASE")]
pub enum SafeStage { ClientBuild, RequestBuild, RequestSend, ResponseHeaders, ResponseBody, JsonDecode }

#[derive(Serialize)]
pub struct SafeError {
    is_builder: bool,
    is_request: bool,
    is_connect: bool,
    is_timeout: bool,
    is_body: bool,
    is_decode: bool,
    is_redirect: bool,
    status: Option<u16>,
    safe_error_kind: &'static str,
    safe_error_stage: SafeStage,
}

pub fn classify_reqwest_error(error: &reqwest::Error, stage: SafeStage) -> SafeError {
    let is_builder = error.is_builder();
    let is_request = error.is_request();
    let is_connect = error.is_connect();
    let is_timeout = error.is_timeout();
    let is_body = error.is_body();
    let is_decode = error.is_decode();
    let is_redirect = error.is_redirect();
    let status = error.status().map(|value| value.as_u16());
    let safe_error_kind = if is_connect { "CONNECT_ERROR" }
        else if is_timeout { "TIMEOUT_CONNECT_OR_RESPONSE" }
        else if is_redirect { "REDIRECT_ERROR" }
        else if is_builder { "REQUEST_BUILD_ERROR" }
        else if is_body { "RESPONSE_BODY_ERROR" }
        else if is_decode { "RESPONSE_DECODE_ERROR" }
        else if status.is_some() { "HTTP_STATUS_AVAILABLE" }
        else if is_request { "REQUEST_SEND_ERROR" }
        else { "UNKNOWN_REQWEST_ERROR" };
    SafeError { is_builder, is_request, is_connect, is_timeout, is_body, is_decode,
        is_redirect, status, safe_error_kind, safe_error_stage: stage }
}

// Requests are restricted to the fixed endpoints above.
const MAX_RESPONSE_BYTES: usize = 256 * 1024;
const CONNECT_TIMEOUT_SECONDS: u64 = 10;
const TOTAL_TIMEOUT_SECONDS: u64 = 15;

#[derive(Serialize)]
#[serde(untagged)]
pub enum NetworkDispatch { Confirmed(bool), Unknown(&'static str) }

#[derive(Serialize)]
pub struct SafeDiagnostic {
    transport: &'static str,
    invocation_accepted: bool,
    network_dispatch_confirmed: NetworkDispatch,
    response_received: bool,
    elapsed_ms: u64,
    http_status: Option<u16>,
    content_type_category: &'static str,
    redirect_detected: bool,
    json_parse_result: &'static str,
    schema_category: &'static str,
    safe_error: Option<SafeError>,
    wp_error_code: Option<&'static str>,
}

// Sensitive application data is separate from diagnostic metadata and must never
// be passed to a report, DOM display, or logging function.
#[derive(Serialize)]
pub struct DiagnosticOutcome {
    diagnostic: SafeDiagnostic,
    application: Option<serde_json::Value>,
}

fn empty_diagnostic(start: std::time::Instant) -> SafeDiagnostic {
    SafeDiagnostic { transport: "rust_native", invocation_accepted: true,
        network_dispatch_confirmed: NetworkDispatch::Confirmed(false), response_received: false,
        elapsed_ms: start.elapsed().as_millis().min(u64::MAX as u128) as u64,
        http_status: None, content_type_category: "UNKNOWN", redirect_detected: false,
        json_parse_result: "NOT_ATTEMPTED", schema_category: "NO_RESPONSE", safe_error: None, wp_error_code: None }
}

fn failed(mut diagnostic: SafeDiagnostic, start: std::time::Instant,
          error: &reqwest::Error, stage: SafeStage) -> DiagnosticOutcome {
    diagnostic.elapsed_ms = start.elapsed().as_millis().min(u64::MAX as u128) as u64;
    diagnostic.safe_error = Some(classify_reqwest_error(error, stage));
    DiagnosticOutcome { diagnostic, application: None }
}

// Validate the complete application success contract before exposing a payload.
fn valid_handshake_schema(value: &serde_json::Value) -> bool {
    let value = match value.get("data") {
        Some(inner) if inner.is_object() => inner,
        _ => value,
    };
    if !value.is_object() { return false; }
    let nonempty = |name: &str| value.get(name).and_then(|x| x.as_str()).map_or(false, |s| !s.is_empty());
    if !nonempty("token") || !nonempty("refresh_token") { return false; }
    match value.get("login_required").and_then(|x| x.as_bool()) {
        Some(true) => value.get("device_id").and_then(|x| x.as_u64()) == Some(0)
            && value.get("signing_key").and_then(|x| x.as_str()) == Some(""),
        Some(false) => value.get("device_id").and_then(|x| x.as_u64()).map_or(false, |id| id > 0)
            && nonempty("signing_key"),
        None => false,
    }
}

async fn execute(input: Option<HandshakeInput>) -> DiagnosticOutcome {
    let start = std::time::Instant::now();
    let mut diagnostic = empty_diagnostic(start);
    let client = match reqwest::Client::builder()
        .https_only(true)
        .redirect(reqwest::redirect::Policy::none())
        .connect_timeout(std::time::Duration::from_secs(CONNECT_TIMEOUT_SECONDS))
        .timeout(std::time::Duration::from_secs(TOTAL_TIMEOUT_SECONDS))
        .user_agent("WSM-Personal-Diagnostic/2")
        .build() {
        Ok(value) => value,
        Err(error) => return failed(diagnostic, start, &error, SafeStage::ClientBuild),
    };
    let is_post = input.is_some();
    let request = match input {
        Some(input) => {
            let input = match input.validate() {
                Ok(value) => value,
                Err(_) => { diagnostic.schema_category = "INVALID_INPUT"; return DiagnosticOutcome { diagnostic, application: None }; }
            };
            let bytes = match serde_json::to_vec(&input) {
                Ok(value) => value,
                Err(_) => { diagnostic.schema_category = "INVALID_INPUT"; return DiagnosticOutcome { diagnostic, application: None }; }
            };
            client.post(HANDSHAKE_ENDPOINT).header(reqwest::header::CONTENT_TYPE, "application/json").body(bytes)
        }
        None => client.get(PUBLIC_ENDPOINT),
    };
    let request = match request.build() {
        Ok(value) => value,
        Err(error) => return failed(diagnostic, start, &error, SafeStage::RequestBuild),
    };
    diagnostic.network_dispatch_confirmed = NetworkDispatch::Unknown("unknown");
    let mut response = match client.execute(request).await {
        Ok(value) => value,
        Err(error) => return failed(diagnostic, start, &error, SafeStage::RequestSend),
    };
    let status = response.status().as_u16();
    diagnostic.network_dispatch_confirmed = NetworkDispatch::Confirmed(true);
    diagnostic.response_received = true;
    diagnostic.http_status = Some(status);
    diagnostic.redirect_detected = (300..400).contains(&status);
    diagnostic.content_type_category = match response.headers().get(reqwest::header::CONTENT_TYPE).and_then(|v| v.to_str().ok()).map(|v| v.split(';').next().unwrap_or("").trim().to_ascii_lowercase()) {
        Some(value) if value == "application/json" || value.ends_with("+json") => "JSON_DECLARED",
        Some(value) if value == "text/html" => "HTML_DECLARED",
        Some(value) if value.starts_with("text/") => "TEXT",
        _ => "UNKNOWN",
    };
    if diagnostic.redirect_detected {
        diagnostic.schema_category = "REDIRECT";
        diagnostic.elapsed_ms = start.elapsed().as_millis().min(u64::MAX as u128) as u64;
        return DiagnosticOutcome { diagnostic, application: None };
    }
    let mut body = Vec::new();
    loop {
        let chunk = match response.chunk().await {
            Ok(Some(value)) => value,
            Ok(None) => break,
            Err(error) => return failed(diagnostic, start, &error, SafeStage::ResponseBody),
        };
        if chunk.len() > MAX_RESPONSE_BYTES.saturating_sub(body.len()) {
            diagnostic.schema_category = "BODY_LIMIT_EXCEEDED";
            diagnostic.elapsed_ms = start.elapsed().as_millis().min(u64::MAX as u128) as u64;
            return DiagnosticOutcome { diagnostic, application: None };
        }
        body.extend_from_slice(&chunk);
    }
    let parsed: serde_json::Value = match serde_json::from_slice(&body) {
        Ok(value) => { diagnostic.json_parse_result = "SUCCESS"; value },
        Err(_) => { diagnostic.json_parse_result = "FAILURE"; diagnostic.schema_category = "INVALID_JSON";
            diagnostic.elapsed_ms = start.elapsed().as_millis().min(u64::MAX as u128) as u64;
            return DiagnosticOutcome { diagnostic, application: None }; }
    };
    if status >= 400 {
        diagnostic.wp_error_code = match parsed.get("code").and_then(|value| value.as_str()) {
            Some("wsm_invalid_key") => Some("wsm_invalid_key"),
            Some("wsm_user_invalid") => Some("wsm_user_invalid"),
            Some("wsm_ip_blocked") => Some("wsm_ip_blocked"),
            Some("wsm_crypto_unavailable") => Some("wsm_crypto_unavailable"),
            Some("wsm_woo_missing") => Some("wsm_woo_missing"),
            Some("wsm_client_id_invalid") => Some("wsm_client_id_invalid"),
            Some("wsm_device_blocked") => Some("wsm_device_blocked"),
            Some("wsm_device_pending") => Some("wsm_device_pending"),
            Some("wsm_device_unavailable") => Some("wsm_device_unavailable"),
            Some("wsm_device_schema_unavailable") => Some("wsm_device_schema_unavailable"),
            Some("wsm_bootstrap_random_failed") => Some("wsm_bootstrap_random_failed"),
            Some("wsm_signing_key_failed") => Some("wsm_signing_key_failed"),
            Some("rest_invalid_param") => Some("rest_invalid_param"),
            Some("rest_missing_callback_param") => Some("rest_missing_callback_param"),
            _ => None,
        };
    }
    let valid_post = is_post && (200..300).contains(&status) && valid_handshake_schema(&parsed);
    diagnostic.schema_category = if (200..300).contains(&status) { if is_post { if valid_post { "HANDSHAKE_JSON" } else { "MALFORMED_SUCCESS" } } else if parsed.get("namespace").and_then(|v| v.as_str()) == Some("wsm/v1") && parsed.get("routes").and_then(|v| v.as_object()).is_some() { "PUBLIC_API_VALID" } else { "PUBLIC_API_INVALID" } } else { "HTTP_ERROR" };
    diagnostic.elapsed_ms = start.elapsed().as_millis().min(u64::MAX as u128) as u64;
    let application = if valid_post { Some(parsed) } else { None };
    DiagnosticOutcome { diagnostic, application }
}

// A single short-lived proof, bound to the validated main-window attempt.
// It contains no credentials or response data and is consumed before the POST.
struct AttemptProof { id: String, issued: std::time::Instant }
struct AttemptGate { generation: u64, proof: Option<AttemptProof> }
static ATTEMPT_GATE: std::sync::Mutex<AttemptGate> = std::sync::Mutex::new(AttemptGate { generation: 0, proof: None });
const PROOF_LIFETIME_SECONDS: u64 = 60;
fn valid_attempt_id(value: &str) -> bool {
    value.len() == 32 && value.bytes().all(|b| b.is_ascii_digit() || (b'a'..=b'f').contains(&b))
}

#[tauri::command]
pub async fn wsm_diagnostic_public_get(window: tauri::WebviewWindow, attempt_id: String) -> Result<DiagnosticOutcome, &'static str> {
    if window.label() != "main" || !valid_attempt_id(&attempt_id) { return Err("COMMAND_NOT_ALLOWED"); }
    let generation = {
        let mut gate = ATTEMPT_GATE.lock().map_err(|_| "COMMAND_NOT_ALLOWED")?;
        gate.generation = gate.generation.checked_add(1).ok_or("COMMAND_NOT_ALLOWED")?;
        gate.proof = None;
        gate.generation
    };
    let outcome = execute(None).await;
    let diagnostic = &outcome.diagnostic;
    let passed = diagnostic.response_received && diagnostic.http_status.map_or(false, |s| (200..300).contains(&s))
        && !diagnostic.redirect_detected && diagnostic.json_parse_result == "SUCCESS"
        && diagnostic.schema_category == "PUBLIC_API_VALID";
    if passed {
        let mut gate = ATTEMPT_GATE.lock().map_err(|_| "COMMAND_NOT_ALLOWED")?;
        if gate.generation == generation { gate.proof = Some(AttemptProof { id: attempt_id, issued: std::time::Instant::now() }); }
    }
    Ok(outcome)
}

#[tauri::command]
pub async fn wsm_diagnostic_handshake_post(window: tauri::WebviewWindow, input: HandshakeInput, attempt_id: String) -> Result<DiagnosticOutcome, &'static str> {
    if window.label() != "main" || !valid_attempt_id(&attempt_id) { return Err("COMMAND_NOT_ALLOWED"); }
    {
        let mut gate = ATTEMPT_GATE.lock().map_err(|_| "COMMAND_NOT_ALLOWED")?;
        let proof = gate.proof.take().ok_or("NATIVE_DIAGNOSTIC_REQUIRED")?;
        if proof.id != attempt_id || proof.issued.elapsed() > std::time::Duration::from_secs(PROOF_LIFETIME_SECONDS) {
            return Err("NATIVE_DIAGNOSTIC_REQUIRED");
        }
    }
    Ok(execute(Some(input)).await)
}
