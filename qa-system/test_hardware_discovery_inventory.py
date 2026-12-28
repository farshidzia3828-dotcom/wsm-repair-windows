"""Deterministic discovery fixtures; never imported by the production bridge."""
import sys
import unittest
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'source68/wp-store-manager/bridge'))
import wsm_local_bridge as bridge


def pnp(instance, **values):
    return bridge.normalize_hardware_device(dict(type='windows_candidate', transport='windows_pnp',
          pnp_instance_id=instance, name='unknown', discovered=True, **values))


class InventoryTests(unittest.TestCase):
    def collect(self, pnp_items=(), serial=(), usb=(), ports=()):
        with patch.object(bridge, '_enumerate_windows_pnp_devices', return_value=(list(pnp_items), [])), \
             patch.object(bridge, '_enumerate_serial_ports', return_value=(list(serial), [])), \
             patch.object(bridge, '_enumerate_usb_devices', return_value=(list(usb), [])), \
             patch.object(bridge.os_probe, 'collect', return_value=([], [])):
            return bridge._collect_auto_discovery_items({}, list(ports))

    def test_all_pnp_and_same_model_distinct(self):
        rows = [pnp('ROOT\\NODE\\' + str(i)) for i in range(500)]
        result = self.collect(rows)['items']
        self.assertEqual(len(result), 500)
        self.assertEqual(len({x['pnp_instance_id'] for x in result}), 500)
        self.assertTrue(all(x['discovery_state'] == 'CONNECTOR_REQUIRED' for x in result))

    def test_pnp_id_dedup(self):
        item = pnp('ROOT\\FOO\\ONE')
        self.assertEqual(len(self.collect([item, item])['items']), 1)

    def test_driver_error(self):
        item = pnp('ROOT\\BROKEN\\ONE', driver_problem_code=28)
        self.assertEqual(self.collect([item])['items'][0]['discovery_state'], 'DRIVER_ERROR')

    def test_network_is_only_candidate(self):
        result = self.collect(ports=[('192.168.1.10', 502)])['items']
        self.assertEqual(result[0]['type'], 'network_candidate')
        self.assertFalse(result[0]['status']['verified'])
        self.assertEqual(result[0]['discovery_state'], 'CONNECTOR_REQUIRED')

    def test_discovery_does_not_send_protocol_probe(self):
        with patch.object(bridge, '_scan_tcp_ports', return_value=([('192.168.1.10', 4370)], [])), \
             patch.object(bridge, '_enumerate_windows_pnp_devices', return_value=([], [])), \
             patch.object(bridge, '_enumerate_serial_ports', return_value=([], [])), \
             patch.object(bridge, '_enumerate_usb_devices', return_value=([], [])), \
             patch.object(bridge.os_probe, 'collect', return_value=([], [])), \
             patch.object(bridge, 'probe_device', side_effect=AssertionError('unsafe')), \
             patch.object(bridge, 'probe_hardware_device', side_effect=AssertionError('unsafe')), \
             patch.object(bridge, '_probe_udp_zkteco', side_effect=AssertionError('unsafe')):
            self.assertEqual(bridge.discover_hardware_devices({})['items'][0]['type'], 'network_candidate')

    def test_provider_failure_isolated(self):
        with patch.object(bridge, '_enumerate_windows_pnp_devices', return_value=([pnp('ROOT\\DEVICE\\1')], [])), \
             patch.object(bridge, '_enumerate_serial_ports', side_effect=RuntimeError('secret')), \
             patch.object(bridge, '_enumerate_usb_devices', return_value=([], [])), \
             patch.object(bridge.os_probe, 'collect', return_value=([], [])):
            result = bridge._collect_auto_discovery_items({})
            self.assertEqual(len(result['items']), 1)
            self.assertNotIn('secret', str(result['warnings']))

    def test_unknown_vendor_not_supported(self):
        for vendor in ('Virdi', 'Suprema', 'Anviz'):
            item = pnp('ROOT\\' + vendor + '\\1', manufacturer=vendor)
            bridge._set_hardware_status(item, True, details={'verified': True})
            self.assertEqual(bridge.public_hardware_device(item)['discovery_state'], 'CONNECTOR_REQUIRED')

    def test_names_do_not_merge(self):
        self.assertEqual(len(bridge._merge_device_layers([{'id': 'a', 'name': 'same'}],
                                                         [{'id': 'b', 'name': 'same'}])), 2)

    def test_distinct_pnp_nodes_same_com_are_not_merged(self):
        a = bridge.normalize_hardware_device(dict(type='serial_candidate', serial_port='COM4', pnp_instance_id='USB\\A', discovered=True))
        b = bridge.normalize_hardware_device(dict(type='serial_candidate', serial_port='COM4', pnp_instance_id='USB\\B', discovered=True))
        self.assertEqual(len(self.collect([a, b])['items']), 2)

    def test_hotplug_wakes_watcher_and_unregisters(self):
        import threading
        stop = threading.Event()
        calls = []
        class Notification:
            def __init__(self, wake):
                self.wake = wake
            def start(self):
                calls.append('start')
                self.wake()
                return True
            def close(self):
                calls.append('close')
        def collect(*_args):
            calls.append('collect')
            if calls.count('collect') == 2:
                stop.set()
            return {'items': [], 'warnings': []}
        bridge._AUTO_DISCOVERY_WAKE.clear()
        with patch.object(bridge, 'DeviceNotifications', Notification), \
             patch.object(bridge, 'load_config', return_value={}), \
             patch.object(bridge, '_collect_auto_discovery_items', side_effect=collect), \
             patch.object(bridge, 'publish_local_event'):
            thread = threading.Thread(target=bridge._auto_discovery_watch_loop, args=(stop,))
            thread.start()
            thread.join(3)
        self.assertFalse(thread.is_alive())
        self.assertEqual(calls.count('collect'), 2)
        self.assertEqual(calls[-1], 'close')

    def test_powershell_absent_or_malformed_does_not_break_providers(self):
        for error in (FileNotFoundError(), ValueError('malformed JSON'), PermissionError()):
            with self.subTest(error=type(error).__name__), \
                 patch.object(bridge.platform, 'system', return_value='Windows'), \
                 patch.object(bridge.os_probe, '_powershell', side_effect=error), \
                 patch.object(bridge.os_probe, '_mock', return_value=None), \
                 patch.object(bridge.os_probe, '_log'):
                rows, warnings = bridge.os_probe.collect()
                self.assertEqual(rows, [])
                self.assertGreaterEqual(len(warnings), 1)
                self.assertNotIn('malformed JSON', str(warnings))

    def test_pnp_fallback_accepts_unicode_and_all_classes(self):
        data = '[{"FriendlyName":"دستگاه","InstanceId":"ROOT\\\\DEVICE\\\\123","Class":"Sensor"}]'
        with patch.object(bridge.platform, 'system', return_value='Windows'), \
             patch.object(bridge.os_probe, '_powershell', return_value=data):
            rows = bridge.os_probe._probe_all_pnp()
        item = bridge._os_candidate({**rows[0], 'os_kind': 'pnp'}, 0)
        self.assertEqual(item['pnp_class'], 'Sensor')
        self.assertEqual(item['name'], 'دستگاه')
        self.assertEqual(item['discovery_state'], 'CONNECTOR_REQUIRED')

    def test_malformed_pnp_json_uses_cim_fallback(self):
        data = '[{"FriendlyName":"Device","InstanceId":"ROOT\\\\DEV\\\\1","Class":"System"}]'
        with patch.object(bridge.platform, 'system', return_value='Windows'), \
             patch.object(bridge.os_probe, '_powershell', side_effect=['{bad', data]) as call:
            self.assertEqual(len(bridge.os_probe._probe_all_pnp()), 1)
            self.assertIn('Get-CimInstance', call.call_args_list[1].args[0])

    def test_cim_timeout_is_isolated(self):
        with patch.object(bridge.platform, 'system', return_value='Windows'), \
             patch.object(bridge.os_probe, '_powershell', side_effect=RuntimeError('timeout')), \
             patch.object(bridge.os_probe, '_mock', return_value=None), \
             patch.object(bridge.os_probe, '_log'):
            rows, warnings = bridge.os_probe.collect()
            self.assertEqual(rows, [])
            self.assertTrue(warnings)
            self.assertNotIn('timeout', str(warnings))

    def test_same_model_usb_without_identity_is_not_merged(self):
        def item(index):
            return bridge.normalize_hardware_device(dict(type='usb_candidate', usb_vendor_id='1234',
                  usb_product_id='5678', identity_ambiguous=True, ambiguous_index=index, discovered=True))
        result = self.collect(usb=[item(1), item(2)])['items']
        self.assertEqual(len(result), 2)
        self.assertTrue(all(x['identity_ambiguous'] for x in result))

    def test_reconnect_path_does_not_change_pnp_dedup(self):
        a = pnp('ROOT\\STABLE\\1')
        b = dict(a, usb_path='new-location')
        self.assertEqual(len(self.collect([a, b])['items']), 1)

    def test_unknown_test_connection_never_runs_probe(self):
        item = bridge.normalize_hardware_device(dict(type='network_candidate', host='192.168.1.20', port=502))
        with patch.object(bridge, '_probe_hardware_device_unlocked', side_effect=AssertionError('must not probe')):
            result = bridge.probe_hardware_device(item)
        self.assertEqual(result['state'], 'connector_required')
        self.assertFalse(result['verified'])

    def test_vendor_without_sdk_is_never_probed(self):
        item = bridge.normalize_hardware_device(dict(type='face_reader', host='192.168.1.20', manufacturer='Suprema'))
        with patch.object(bridge, '_probe_hardware_device_unlocked', side_effect=AssertionError('must not probe')):
            self.assertEqual(bridge.probe_hardware_device(item)['state'], 'connector_required')

    def test_non_windows_falls_back(self):
        if bridge.os.name != 'nt':
            self.assertFalse(bridge.DeviceNotifications(lambda: None).start())


if __name__ == '__main__':
    unittest.main()
