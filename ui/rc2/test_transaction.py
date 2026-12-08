"""Fault-injection tests: no real panel, DB or runtime."""
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import transaction as t


class TransactionTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.outputs = {
            "public/assets/admin/assets/index-xse-rc2-0123456789abcdef.js": "native overlay",
            "public/snell-extension/rc2-0123456789abcdef/product.js": "js",
            "public/snell-extension/rc2-0123456789abcdef/product.css": "css",
            t.VIEW: "new view", t.ADMIN: "new admin", t.CONFIG: "new config",
        }
        for rel in (t.ADMIN, t.CONFIG):
            p = self.root / rel
            p.parent.mkdir(parents=True, exist_ok=True)
            p.write_text("old " + rel, encoding="utf-8")
            p.chmod(0o640)
        self.before = {rel: t.snapshot(self.root / rel) for rel in self.outputs}

    def install(self):
        with t.workspace_lock(self.root):
            return t.apply(self.root, self.outputs, ["001"], "a" * 64)

    def restore(self):
        with t.workspace_lock(self.root):
            return t.rollback(self.root)

    def assert_restored(self):
        self.assertEqual({rel: t.snapshot(self.root / rel) for rel in self.outputs}, self.before)
        self.assertEqual(t.status(self.root)["state"], "unmanaged")

    def test_round_trip_repeat_and_manifest(self):
        journal = self.install()
        self.assertEqual(t.status(self.root)["state"], "applied")
        self.assertEqual(journal["patches"], ["001"])
        self.assertEqual(set(journal["files"]), set(self.outputs))
        with self.assertRaisesRegex(ValueError, "already exists"):
            self.install()
        self.assertTrue(self.restore())
        self.assert_restored()
        self.assertFalse(self.restore())
        self.install()
        self.assertTrue(self.restore())
        self.assert_restored()

    def test_ui05_controller_round_trip(self):
        p = self.root / t.MACHINE
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_text("old controller")
        p.chmod(0o640)
        self.outputs[t.MACHINE] = "new controller"
        self.before[t.MACHINE] = t.snapshot(p)
        self.install()
        self.assertEqual(p.read_text(), "new controller")
        self.assertEqual(t.status(self.root)["state"], "applied")
        self.assertTrue(self.restore())
        self.assert_restored()

    def test_drift_refuses_all_rollback_writes(self):
        self.install()
        path = self.root / t.CONFIG
        path.write_text("external change")
        before = {rel: t.snapshot(self.root / rel) for rel in self.outputs}
        self.assertEqual(t.status(self.root)["state"], "drifted")
        with self.assertRaisesRegex(ValueError, "drift"):
            self.restore()
        self.assertEqual(before, {rel: t.snapshot(self.root / rel) for rel in self.outputs})
        self.assertTrue((self.root / t.STATE).exists())

    def test_failed_apply_restores_originals(self):
        original = t.atomic_write
        def fail(path, data, meta):
            if path == self.root / t.ADMIN and data == b"new admin":
                raise OSError("injected write failure")
            return original(path, data, meta)
        with patch.object(t, "atomic_write", side_effect=fail):
            with self.assertRaisesRegex(RuntimeError, "rolled back"):
                self.install()
        self.assert_restored()

    def test_interruption_can_recover_from_prepared_journal(self):
        original = t.atomic_write
        def interrupt(path, data, meta):
            if path == self.root / t.ADMIN:
                raise KeyboardInterrupt()
            return original(path, data, meta)
        with patch.object(t, "atomic_write", side_effect=interrupt):
            with self.assertRaises(KeyboardInterrupt):
                self.install()
        self.assertEqual(t.status(self.root)["state"], "recovery-required")
        self.assertTrue(self.restore())
        self.assert_restored()

    def test_corrupt_backup_refused(self):
        self.install()
        backup = next((self.root / t.STATE).glob("before-*"))
        backup.write_text("corrupt")
        with self.assertRaisesRegex(ValueError, "backup fingerprint"):
            self.restore()
        self.assertEqual((self.root / t.CONFIG).read_text(), "new config")

    def test_preexisting_output_refused(self):
        path = self.root / t.VIEW
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text("unmanaged overlay")
        with self.assertRaisesRegex(ValueError, "absent generated"):
            self.install()
        self.assertEqual(path.read_text(), "unmanaged overlay")
        self.assertFalse((self.root / t.STATE).exists())

    def test_symlink_parent_refused(self):
        outside = self.root / "unrelated"
        outside.mkdir()
        (self.root / "public").symlink_to(outside, target_is_directory=True)
        with self.assertRaisesRegex(ValueError, "symlink"):
            self.install()
        self.assertEqual(list(outside.iterdir()), [])

    def test_concurrent_workspace_lock(self):
        with t.workspace_lock(self.root):
            with self.assertRaisesRegex(ValueError, "another"):
                self.install()


if __name__ == "__main__":
    unittest.main()
