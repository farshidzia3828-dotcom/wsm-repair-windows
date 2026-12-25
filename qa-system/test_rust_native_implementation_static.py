"""Offline source checks; not a Rust compile or packaged Windows test."""
import ast, re, unittest
from pathlib import Path
ROOT=Path(__file__).parent
OVERLAY=(ROOT/'personal_connection_overlay.py').read_text(encoding='utf-8')
RUST=(ROOT/'rust_native_diagnostic.rs').read_text(encoding='utf-8')
BRIDGE=(ROOT/'rust_native_bridge.js').read_text(encoding='utf-8')
class ImplementationChecks(unittest.TestCase):
    def test_overlay_registration_and_permissions(self):
        ast.parse(OVERLAY)
        for x in ('mod wsm_rust_native;', '.invoke_handler(tauri::generate_handler![wsm_rust_native::wsm_diagnostic_public_get, wsm_rust_native::wsm_diagnostic_handshake_post])',
                  "'windows':['main']", "'allow-wsm-diagnostic-public-get'", "'allow-wsm-diagnostic-handshake-post'", "HERE/'rust_native_diagnostic.rs'", "HERE/'rust_native_bridge.js'"):
            self.assertIn(x,OVERLAY)
        self.assertIn("'src-tauri/src/wsm_rust_native.rs'",OVERLAY)
        self.assertIn('.plugin(tauri_plugin_http::init())',OVERLAY)
    def test_command_contract_and_security(self):
        self.assertEqual(RUST.count('#[tauri::command]'),2)
        for name in ('wsm_diagnostic_public_get','wsm_diagnostic_handshake_post'):
            signature=RUST.split('pub async fn '+name,1)[1].split('->',1)[0]
            self.assertNotRegex(signature,r'(?i)url|host|scheme|path')
        for token in ('#[serde(deny_unknown_fields)]','use tauri_plugin_http::reqwest;','reqwest::redirect::Policy::none()', '.https_only(true)', 'MAX_RESPONSE_BYTES.saturating_sub(body.len())', 'window.label() != "main"'):
            self.assertIn(token,RUST)
        for bad in ('danger_accept_invalid_certs','danger_accept_invalid_hostnames','std::process','.proxy(','.cookie_store(', 'error.to_string(', 'eprintln!(', 'println!('):
            self.assertNotIn(bad,RUST)
        self.assertIn('rustls-tls-native-roots',OVERLAY)
    def test_wiring_and_report_boundary(self):
        for x in ('wsm-direct-handshake', 'window.WsmRustNative.wireDirect(', 'window.WsmRustNative.createGate(', 'nativeGate.diagnose(attemptId)', 'nativeGate.handshake(attemptId,', 'secureAttempt.rust_handshake=d', 'window.WsmRustInvoke=invoke'):
            self.assertIn(x,OVERLAY)
        self.assertIn('window.WsmRustNative.serializeReport(secureAttempt)',OVERLAY)
        self.assertEqual(OVERLAY.count('window.WsmRustNative.createReport(),{'),1)
        self.assertNotIn('secureAttempt.application',OVERLAY)
        self.assertIn('safeReports.has(report)',BRIDGE)
        self.assertIn("invoke('wsm_diagnostic_public_get',{attemptId:id})",BRIDGE)
        self.assertIn("invoke('wsm_diagnostic_handshake_post',{input,attemptId})",BRIDGE)
        self.assertEqual(BRIDGE.count("invoke('wsm_diagnostic_handshake_post'"),1)
        self.assertIn("state!=='DIAGNOSTIC_PASSED'",BRIDGE)
        self.assertIn("gate.proof.take()",RUST)
        safe=BRIDGE.split('function safeMetadata(',1)[1].split('async function performHandshake(',1)[0]
        self.assertNotIn('application',safe)
        self.assertNotIn('token',safe)
        self.assertNotIn('input',safe)
    def test_existing_validators(self):
        self.assertIn('diagnostic.classifySchema(value)',BRIDGE)
        self.assertIn('window.WsmConnection.classifyHandshakeSchema(data)',OVERLAY)
        for flag in ('is_builder','is_request','is_connect','is_timeout','is_body','is_decode','is_redirect'):
            self.assertIn('error.'+flag+'()',RUST)
if __name__=='__main__':unittest.main()
