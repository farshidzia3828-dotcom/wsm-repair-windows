"""Offline tests for the non-release plugin candidate packaging contract."""
import tempfile
import unittest
import zipfile
from pathlib import Path
import wp_plugin_candidate_smoke as candidate


class CandidateArchiveTests(unittest.TestCase):
    def test_deterministic_archive_and_generated_htaccess(self):
        with tempfile.TemporaryDirectory() as tmp:
            first, second = Path(tmp) / 'one.zip', Path(tmp) / 'two.zip'
            one = candidate.candidate_archive(first)
            two = candidate.candidate_archive(second)
            self.assertEqual(one, two)
            with zipfile.ZipFile(first) as archive:
                names = archive.namelist()
                self.assertEqual(len(names), one['files'])
                self.assertEqual(len(names), len(set(n.casefold() for n in names)))
                self.assertTrue(all(n.startswith('wp-store-manager/') and '..' not in Path(n).parts for n in names))
                self.assertNotIn('wp-store-manager/bridge/__pycache__/wsm_local_bridge.cpython-313.pyc', names)
                self.assertEqual(archive.read('wp-store-manager/wsm-app/.htaccess'), archive.read('wp-store-manager/wsm-app/dist/.htaccess'))
                self.assertIn('wp-store-manager/wp-store-manager.php', names)
                self.assertIn('wp-store-manager/vendor-push/vendor/guzzlehttp/guzzle/src/HandlerStack.php', names)
                self.assertIsNone(archive.testzip())


if __name__ == '__main__':
    unittest.main()
