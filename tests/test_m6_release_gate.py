import hashlib
import importlib.util
import pathlib
import tempfile
import unittest
import zipfile

spec = importlib.util.spec_from_file_location(
    "gate", pathlib.Path(__file__).resolve().parents[1] / "scripts/m6-release-gate.py")
gate = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gate)


class GateTests(unittest.TestCase):
    def setUp(self):
        self.rev = ("a" * 40, "b" * 40, "c" * 40)
        self.candidate = dict(zip(("panel", "node", "core"), self.rev))
        self.candidate.update(architecture="linux-amd64", production_ready=False,
                              runs={name: {"id": 1, "status": "success"} for name in gate.RUNS},
                              artifact={"repository": "vcdog/Xboard-Node", "run_id": 1, "id": 2,
                                        "name": "xboard-node-snell-linux-amd64-m6-candidate",
                                        "sha256": "d" * 64})
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.path = pathlib.Path(self.temp.name) / "artifact.zip"

    def make_archive(self, extra=None, wrong_sum=False, duplicate=False):
        content = {name: name.encode() for name in gate.PAYLOAD}
        sums = "".join(hashlib.sha256(data).hexdigest() + "  " + name + "\n"
                       for name, data in sorted(content.items()))
        if wrong_sum:
            sums = "0" * 64 + sums[64:]
        with zipfile.ZipFile(self.path, "w") as archive:
            for name, data in content.items():
                archive.writestr(name, data)
            archive.writestr("SHA256SUMS.txt", sums)
            if extra:
                archive.writestr(extra, b"unexpected")
            if duplicate:
                with self.assertWarns(UserWarning):
                    archive.writestr("install.sh", b"duplicate")
        return hashlib.sha256(self.path.read_bytes()).hexdigest()

    def test_verified_candidate(self):
        gate.verify_evidence(self.candidate, *self.rev, "uat")
        gate.verify_archive(self.path, self.make_archive())

    def test_production_and_wrong_revision(self):
        with self.assertRaises(ValueError):
            gate.verify_evidence(self.candidate, *self.rev, "production")
        with self.assertRaises(ValueError):
            gate.verify_evidence(self.candidate, "d" * 40, *self.rev[1:], "uat")

    def test_pending_ci_and_missing_evidence(self):
        self.candidate["runs"]["panel_http"]["status"] = "pending"
        with self.assertRaises(ValueError):
            gate.verify_evidence(self.candidate, *self.rev, "uat")
        del self.candidate["runs"]["panel_http"]
        with self.assertRaises(ValueError):
            gate.verify_evidence(self.candidate, *self.rev, "uat")

    def test_wrong_artifact_run(self):
        self.candidate["artifact"]["run_id"] = 99
        with self.assertRaises(ValueError):
            gate.verify_evidence(self.candidate, *self.rev, "uat")

    def test_wrong_zip_digest(self):
        self.make_archive()
        with self.assertRaises(ValueError):
            gate.verify_archive(self.path, "0" * 64)

    def test_payload_mismatch(self):
        with self.assertRaises(ValueError):
            gate.verify_archive(self.path, self.make_archive(wrong_sum=True))

    def test_traversal_and_duplicate(self):
        for extra in ("../escape", "/absolute", "nested/file"):
            with self.assertRaises(ValueError):
                gate.verify_archive(self.path, self.make_archive(extra=extra))
        with self.assertRaises(ValueError):
            gate.verify_archive(self.path, self.make_archive(duplicate=True))


if __name__ == "__main__":
    unittest.main()
