"""Synthetic Cargo metadata vectors; not proof of real Cargo resolution."""
import copy
import unittest
import personal_connection_overlay as target

def metadata():
    return {'packages':[{'name':'tauri-plugin-http','version':'2.10.0','id':'plugin'},
        {'name':'reqwest','version':'0.12.16','id':'http-client'},
        {'name':'wsm-desktop','version':'2.3.0','id':'root'}],
        'resolve':{'root':'root','nodes':[{'id':'plugin','dependencies':['http-client'],
            'features':['rustls-tls-native-roots','http2','charset','system-proxy']},
            {'id':'http-client','features':['rustls-tls-native-roots','http2','charset','system-proxy']},
            {'id':'root','features':[],'dependencies':['plugin','http-client']}]}}

class ResolutionTests(unittest.TestCase):
    def test_linked_version_and_features_reported(self):
        report=target.verify_resolved_http_features(metadata())
        self.assertEqual(report['reqwest_version'],'0.12.16')
        self.assertIn('rustls-tls-native-roots',report['reqwest_features'])
    def test_newer_plugin_resolved_version_is_reported(self):
        m=metadata();m['packages'][1]['version']='0.12.28'
        self.assertEqual(target.verify_resolved_http_features(m)['reqwest_version'],'0.12.28')
    def test_multiple_plugin_reqwest_instances_rejected(self):
        m=metadata();m['packages'].append({'name':'reqwest','version':'0.12.28','id':'other'})
        m['resolve']['nodes'][0]['dependencies'].append('other')
        with self.assertRaisesRegex(ValueError,'REQWEST_RESOLUTION_MISMATCH'):target.verify_resolved_http_features(m)
    def test_root_does_not_require_direct_reqwest(self):
        m=metadata();m['resolve']['nodes'][2]['dependencies']=['plugin']
        self.assertEqual(target.verify_resolved_http_features(m)['reqwest_version'],'0.12.16')
    def test_default_tls_and_webpki_rejected(self):
        for feature in ('default','default-tls','native-tls','native-tls-vendored','rustls-tls-webpki-roots','rustls-tls'):
            m=metadata();m['resolve']['nodes'][1]['features'].append(feature)
            with self.assertRaisesRegex(ValueError,'REQWEST_FEATURES_UNSAFE'):target.verify_resolved_http_features(m)
    def test_missing_native_roots_rejected(self):
        m=metadata();m['resolve']['nodes'][1]['features'].remove('rustls-tls-native-roots')
        with self.assertRaisesRegex(ValueError,'REQWEST_FEATURES_UNSAFE'):target.verify_resolved_http_features(m)

if __name__=='__main__':unittest.main()
