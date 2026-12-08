"""Unit tests use small synthetic inputs; real pinned bytes are checked by RC2 CI."""
import json
import tempfile
import unittest
from pathlib import Path
from registry import Registry, blob


class RegistryTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.source = "start A end"
        self.target = "bundle.js"
        self.patches = [
            {"id": "001", "name": "first", "requires": [], "state": "active", "file": "001-first/patch.json"},
            {"id": "002", "name": "second", "requires": ["001"], "state": "active", "file": "002-second/patch.json"},
            {"id": "003", "name": "future", "requires": ["002"], "state": "planned"},
        ]
        self.save("upstream.lock", {"schema": 1, "blobs": {self.target: blob(self.source.encode())}})
        self.manifest()
        self.module("001-first", "001", "A", " B")
        self.module("002-second", "002", " B", " C")

    def save(self, path, data):
        p = self.root / path
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_text(json.dumps(data), encoding="utf-8")

    def manifest(self):
        self.save("manifest.json", {"schema": 1, "patches": self.patches})

    def module(self, path, pid, anchor, after, target=None):
        self.save(path + "/patch.json", {"id": pid, "operations": [
            {"target": target or self.target, "label": "test", "anchor": anchor, "after": after}
        ]})

    def test_dependency_order_and_immutable_inputs(self):
        self.patches.reverse()
        self.manifest()
        r = Registry(self.root)
        data = {self.target: self.source}
        self.assertEqual(r.plan(["002"]), ["001", "002"])
        self.assertEqual(r.transform(data)[self.target], "start A B C end")
        self.assertEqual(r.transform(data, ["001"])[self.target], "start A B end")
        self.assertEqual(data[self.target], self.source)

    def test_reject_planned_and_unknown(self):
        r = Registry(self.root)
        for pid in ("003", "999"):
            with self.assertRaises(ValueError):
                r.plan([pid])

    def test_cycle_even_in_planned_graph(self):
        self.patches[0]["requires"] = ["003"]
        self.manifest()
        with self.assertRaisesRegex(ValueError, "cycle"):
            Registry(self.root)

    def test_active_cannot_require_planned(self):
        self.patches[0]["requires"] = ["003"]
        self.patches[2]["requires"] = []
        self.manifest()
        with self.assertRaisesRegex(ValueError, "not active"):
            Registry(self.root)

    def test_reject_duplicate_id(self):
        self.patches.append(self.patches[0])
        self.manifest()
        with self.assertRaisesRegex(ValueError, "duplicate"):
            Registry(self.root)

    def test_reject_missing_dependency(self):
        self.patches[2]["requires"] = ["999"]
        self.manifest()
        with self.assertRaisesRegex(ValueError, "unknown patch"):
            Registry(self.root)

    def test_fingerprint_and_repeat_rejection(self):
        r = Registry(self.root)
        data = {self.target: self.source}
        for bad in (self.source + "!", r.transform(data)[self.target]):
            with self.assertRaisesRegex(ValueError, "fingerprint mismatch"):
                r.transform({self.target: bad})

    def test_missing_and_duplicate_anchor(self):
        for anchor in ("ZZ", "t"):
            self.module("001-first", "001", anchor, " B")
            with self.assertRaisesRegex(ValueError, "unused anchor"):
                Registry(self.root).transform({self.target: self.source})

    def test_reject_unlocked_target(self):
        self.module("001-first", "001", "A", " B", "other.js")
        with self.assertRaisesRegex(ValueError, "unlocked target"):
            Registry(self.root)

    def test_readonly_preflight_and_symlink_refusal(self):
        p = self.root / self.target
        p.write_text(self.source, encoding="utf-8")
        r = Registry(self.root)
        r.transform(r.read_inputs(self.root))
        self.assertEqual(p.read_text(), self.source)
        p.rename(self.root / "original")
        p.symlink_to(self.root / "original")
        with self.assertRaisesRegex(ValueError, "symlink"):
            r.read_inputs(self.root)

    def test_replacement_removal_and_fragment(self):
        self.save("001-first/patch.json", {"id": "001", "fragments": ["page.js"], "operations": [
            {"target": self.target, "label": "replace", "anchor": "A", "replace": " B"},
            {"target": self.target, "label": "remove", "anchor": "start ", "replace": ""}
        ]})
        (self.root / "001-first/page.js").write_text("function page() {}")
        r = Registry(self.root)
        self.assertEqual(r.transform({self.target: self.source})[self.target], " B C end")
        self.assertEqual(r.fragment("001", "page.js"), "function page() {}")
        for pid, name in (("001", "../page.js"), ("003", "page.js"), ("002", "page.js")):
            with self.assertRaisesRegex(ValueError, "undeclared"):
                r.fragment(pid, name)

    def test_fragment_only_html_patch(self):
        self.save("001-first/patch.json", {"id": "001", "fragments": ["panel.html"], "operations": []})
        (self.root / "001-first/panel.html").write_text("<section>sample</section>")
        r = Registry(self.root)
        self.assertEqual(r.fragment("001", "panel.html"), "<section>sample</section>")
        self.assertEqual(r.transform({self.target: self.source}, ["001"])[self.target], self.source)

    def test_fragment_only_css_patch(self):
        self.save("001-first/patch.json", {"id": "001", "fragments": ["shell.css"], "operations": []})
        css = ".xse2-page{color:inherit}\n"
        p = self.root / "001-first/shell.css"
        p.write_text(css, encoding="utf-8")
        r = Registry(self.root)
        self.assertEqual(r.fragment("001", "shell.css"), css)
        self.assertEqual(r.transform({self.target: self.source}, ["001"])[self.target], self.source)
        p.unlink()
        with self.assertRaisesRegex(ValueError, "missing source"):
            Registry(self.root)

    def test_reject_non_asset_fragment(self):
        self.save("001-first/patch.json", {"id": "001", "fragments": ["shell.py"], "operations": []})
        (self.root / "001-first/shell.py").write_text("raise RuntimeError()")
        with self.assertRaisesRegex(ValueError, "invalid fragments"):
            Registry(self.root)

    def test_selected_validation_report(self):
        r = Registry(self.root)
        data = {self.target: self.source}
        report = r.verify_selection(data, ["002"])
        self.assertEqual(report["patches"], ["001", "002"])
        self.assertEqual(set(report["changed_targets"]), {self.target})
        self.assertEqual(report["mode"], "read-only-validation")
        self.assertEqual(data[self.target], self.source)
        with self.assertRaisesRegex(ValueError, "not active"):
            r.verify_selection(data, ["003"])

    def test_reject_empty_active_patch(self):
        self.save("001-first/patch.json", {"id": "001", "operations": [], "fragments": []})
        with self.assertRaisesRegex(ValueError, "empty patch"):
            Registry(self.root)

    def test_reject_missing_or_unsafe_fragment(self):
        for name in ("../page.js", "missing.js"):
            self.save("001-first/patch.json", {"id": "001", "fragments": [name], "operations": [
                {"target": self.target, "label": "test", "anchor": "A", "after": " B"}
            ]})
            with self.assertRaises(ValueError):
                Registry(self.root)

    def test_reject_ambiguous_replacement(self):
        self.save("001-first/patch.json", {"id": "001", "operations": [
            {"target": self.target, "label": "test", "anchor": "t", "replace": ""}
        ]})
        with self.assertRaisesRegex(ValueError, "unused anchor"):
            Registry(self.root).transform({self.target: self.source})

    def test_unsafe_relative_path(self):
        self.save("upstream.lock", {"schema": 1, "blobs": {"../outside": "a" * 40}})
        with self.assertRaisesRegex(ValueError, "unsafe relative"):
            Registry(self.root)


if __name__ == "__main__":
    unittest.main()
