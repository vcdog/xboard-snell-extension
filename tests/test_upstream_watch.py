#!/usr/bin/env python3
import importlib.util
import pathlib
import unittest

source = pathlib.Path(__file__).resolve().parents[1]/"scripts/xboard-upstream-watch.py"
spec = importlib.util.spec_from_file_location("upstream_watch", source)
watch = importlib.util.module_from_spec(spec)
spec.loader.exec_module(watch)

class WatchTest(unittest.TestCase):
    def setUp(self):
        self.old = "a"*40
        self.new = "b"*40
        self.registry = {"schema": 1, "default_commit": self.old,
                         "versions": {self.old: {"status": "candidate", "production_ready": False}}}
    def test_release_and_head_are_resolved_separately(self):
        calls = []
        replies = {"": {"default_branch": "main"}, "/commits/main": {"sha": self.new},
                   "/releases/latest": {"tag_name": "v1", "published_at": "2026-12-01"},
                   "/commits/refs%2Ftags%2Fv1": {"sha": self.old}}
        def get(path, optional=False):
            calls.append(path)
            return replies[path]
        r = watch.discover(self.registry, get)
        self.assertEqual(r["latest_stable_release"]["commit"], self.old)
        self.assertEqual(r["default_branch_head"]["commit"], self.new)
        self.assertFalse(r["default_branch_head"]["adapter_registered"])
        self.assertFalse(r["production_ready"])
        self.assertFalse(r["auto_deploy"])
        self.assertFalse(r["latest_stable_release"]["compatibility_tested_by_watch"])
        self.assertEqual(len(calls), 4)
    def test_no_release_is_not_a_fake_release(self):
        replies = {"": {"default_branch": "main"}, "/commits/main": {"sha": self.old},
                   "/releases/latest": None}
        r = watch.discover(self.registry, lambda p, optional=False: replies[p])
        self.assertIsNone(r["latest_stable_release"])
        self.assertTrue(r["default_branch_head"]["adapter_registered"])
        self.assertTrue(r["default_branch_head"]["requires_adapter_review"])
    def test_invalid_revision_fails_closed(self):
        with self.assertRaises(ValueError):
            watch.classify("latest", self.registry)
    def test_registered_release_is_not_authorized_by_watcher(self):
        self.registry["versions"][self.old]["production_ready"] = True
        r = watch.classify(self.old, self.registry)
        self.assertFalse(r["compatibility_tested_by_watch"])
        self.assertTrue(r["adapter_registered"])
if __name__ == "__main__":
    unittest.main(verbosity=2)
