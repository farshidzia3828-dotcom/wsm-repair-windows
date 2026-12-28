"""Actual Windows API smoke tests. Does not open or send data to devices."""
import os
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'source68/wp-store-manager/bridge'))
import wsm_local_bridge as bridge


@unittest.skipUnless(os.name == 'nt', 'requires Windows Configuration Manager and SetupAPI')
class WindowsDiscovery(unittest.TestCase):
    def test_setupapi_present_devices(self):
        items, warnings = bridge._enumerate_windows_pnp_devices()
        self.assertFalse(warnings, 'SetupAPI returned warnings')
        self.assertTrue(items, 'Windows returned no present PnP devices')
        ids = [str(x.get('pnp_instance_id', '')).casefold() for x in items]
        self.assertTrue(all(ids))
        self.assertEqual(len(ids), len(set(ids)))
        self.assertTrue(all(x.get('type') in ('windows_candidate', 'serial_candidate', 'usb_candidate') for x in items))

    def test_native_notification_registration_and_cleanup(self):
        subscription = bridge.DeviceNotifications(lambda: None)
        try:
            self.assertTrue(subscription.start(), 'CM_Register_Notification failed')
        finally:
            subscription.close()
        subscription.close()


if __name__ == '__main__':
    unittest.main()
