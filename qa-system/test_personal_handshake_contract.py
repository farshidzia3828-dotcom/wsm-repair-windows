"""Static contract check against the canonical PHP source, not a live WordPress test."""
import re
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent / 'source68/wp-store-manager'

class HandshakeContractTests(unittest.TestCase):
    def test_client_fields_match_php_route(self):
        php = (ROOT / 'includes/class-rest-api.php').read_text(encoding='utf8')
        html = (ROOT / 'wsm-app/dist/connect.html').read_text(encoding='utf8')
        self.assertIn("self::route('/handshake', 'POST', 'handshake', true);", php)
        self.assertIn("'permission_callback' => $public ? '__return_true'", php)
        self.assertIn('$request->get_json_params()', php)
        handler = php.split('public static function handshake($request) {', 1)[1].split('\n    public static function refresh(', 1)[0]
        expected = {'access_key','client_id','device_name','platform','os_version','app_version'}
        consumed = set(re.findall(r"\$b\['([a-z_]+)'\]", handler))
        self.assertEqual(consumed, expected)
        request = html.split("requestJson(target.rest + 'handshake', {", 1)[1].split("}, 15000)", 1)[0]
        self.assertIn("method: 'POST'", request)
        self.assertIn("'Content-Type': 'application/json'", request)
        for name in expected:
            self.assertRegex(request, r'\b' + re.escape(name) + r'\s*:')
        self.assertIn('if (!result.response.ok || !data || !data.token)', html)
        auth = (ROOT / 'includes/class-auth.php').read_text(encoding='utf8')
        self.assertIn("const KEY_PREFIX     = 'wsm_ak_'", auth)
        self.assertIn('self::KEY_PREFIX . bin2hex(random_bytes(32))', auth)
        self.assertIn("preg_match('/^wsm_ak_[a-f0-9]{64}$/', $plain)", auth)
        self.assertIn("'wsm_invalid_key'", auth)
        self.assertIn("'wsm_woo_missing'", (ROOT/'includes/class-core.php').read_text(encoding='utf8'))

if __name__ == '__main__': unittest.main()
