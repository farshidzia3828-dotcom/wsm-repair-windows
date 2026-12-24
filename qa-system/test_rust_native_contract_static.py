"""Checks an incomplete offline contract; not a Rust compile or runtime test."""
import re
import unittest
from pathlib import Path

SOURCE = Path(__file__).with_name('rust_native_diagnostic.rs').read_text(encoding='utf-8')

class ContractChecks(unittest.TestCase):
    def test_plugin_reexport_import(self):
        self.assertIn('use tauri_plugin_http::reqwest;', SOURCE)

    def test_fixed_endpoints(self):
        self.assertIn('https://rointansupplement.ir/wp-json/wsm/v1/"', SOURCE)
        self.assertIn('https://rointansupplement.ir/wp-json/wsm/v1/handshake"', SOURCE)

    def test_input_contract(self):
        self.assertIn('#[serde(deny_unknown_fields)]', SOURCE)
        self.assertIn('self.access_key.trim().to_owned()', SOURCE)
        struct = SOURCE.split('pub struct HandshakeInput {', 1)[1].split('}', 1)[0]
        self.assertEqual(re.findall(r'^\s+(\w+): String,', struct, re.M),
            ['access_key', 'client_id', 'device_name', 'platform', 'os_version', 'app_version'])
        self.assertEqual(SOURCE.count('limited(&self.'), 6)

    def test_flags_and_redaction(self):
        for name in ('is_builder', 'is_request', 'is_connect', 'is_timeout', 'is_body', 'is_decode', 'is_redirect', 'status'):
            self.assertIn('error.' + name + '()', SOURCE)
        for token in ('error.to_string(', 'format!(', 'println!(', 'eprintln!(', 'error.source(', '#[derive(Debug'):
            self.assertNotIn(token, SOURCE)
        self.assertLess(SOURCE.index('if is_connect {'), SOURCE.index('else if is_timeout {'))

    def test_client_policy_in_draft(self):
        for token in ('https_only(true)', 'reqwest::redirect::Policy::none()', 'connect_timeout(', '.timeout(', 'MAX_RESPONSE_BYTES.saturating_sub(body.len())', 'window.label() != \"main\"'):
            self.assertIn(token, SOURCE)
        for token in ('danger_accept_invalid_certs', 'danger_accept_invalid_hostnames', '.proxy(', 'std::process', 'std::env', '.cookie_store(', 'error.to_string('):
            self.assertNotIn(token, SOURCE)

    def test_balanced_delimiters(self):
        text = re.sub(r'//[^\n]*|"(?:\\.|[^"\\])*"', '', SOURCE)
        stack = []
        for ch in text:
            if ch in '({[': stack.append(ch)
            elif ch in ')}]':
                self.assertTrue(stack)
                self.assertEqual(stack.pop(), {')': '(', '}': '{', ']': '['}[ch])
        self.assertFalse(stack)

if __name__ == '__main__': unittest.main()
