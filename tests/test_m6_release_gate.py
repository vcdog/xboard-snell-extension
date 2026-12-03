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

    def make_archive(self, extra=None, wrong_sum=False, duplicate=False, elf_machine=None):
        content = {name: name.encode() for name in gate.PAYLOAD}
        if elf_machine is not None:
            header = bytearray(20)
            header[:6] = b"\x7fELF\x02\x01"
            header[18:20] = elf_machine.to_bytes(2, "little")
            for name in ("xboard-node-snell", "xbctl-snell"):
                content[name] = bytes(header)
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

    def test_compiled_architecture_selection(self):
        row = dict(self.candidate)
        row["artifacts"] = {}
        with self.assertRaises(ValueError):
            gate.select_candidate({"cli_candidate": row}, "cli", "linux-arm64")
        arm = dict(self.candidate["artifact"], name="xboard-node-snell-linux-arm64-m6-candidate",
                   archive_verified=True)
        row.update(panel_validation_revision=self.rev[0],
                   actual_laravel_cli_verified=True, legacy_migration_verified=True,
                   native_service_coexistence_verified=True, amd64_runtime_verified=True,
                   arm64_cross_build_verified=True)
        row["runs"] = {name: dict(run, head_sha=self.rev[1] if name == "node" else self.rev[0])
                       for name, run in self.candidate["runs"].items()}
        row["artifacts"]["linux-arm64"] = arm
        candidate = gate.select_candidate({"cli_candidate": row}, "cli", "linux-arm64")
        self.assertEqual(gate.verify_evidence(candidate, *self.rev, "uat"), arm)
        gate.verify_archive(self.path, self.make_archive(elf_machine=183), "linux-arm64")
        # A green status on another commit, pending migration or unverified
        # downloaded bytes cannot satisfy the compiled acceptance gate.
        candidate["runs"]["panel_http"]["head_sha"] = "d" * 40
        with self.assertRaises(ValueError):
            gate.verify_evidence(candidate, *self.rev, "uat")
        candidate["runs"]["panel_http"]["head_sha"] = self.rev[0]
        candidate["legacy_migration_verified"] = False
        with self.assertRaises(ValueError):
            gate.verify_evidence(candidate, *self.rev, "uat")
        candidate["legacy_migration_verified"] = True
        arm["archive_verified"] = False
        with self.assertRaises(ValueError):
            gate.verify_evidence(candidate, *self.rev, "uat")
        arm["archive_verified"] = True
        with self.assertRaises(ValueError):
            gate.verify_archive(self.path, self.make_archive(elf_machine=62), "linux-arm64")
        with self.assertRaises(ValueError):
            gate.verify_archive(self.path, self.make_archive(), "linux-amd64")


    def m69_candidate(self):
        panel, validation, node, core, upstream = ("a" * 40, "b" * 40, "c" * 40, "d" * 40, "e" * 40)
        node_run = 10
        runs = {
            "node": {"id": node_run, "status": "success", "head_sha": node},
            "panel_build": {"id": 11, "status": "success", "head_sha": validation},
            "panel_matrix": {"id": 12, "status": "success", "head_sha": validation},
            "panel_http": {"id": 13, "status": "success", "head_sha": validation},
        }
        artifacts = {}
        for arch, digest, artifact_id in (
            ("linux-amd64", "f" * 64, 21),
            ("linux-arm64", "1" * 64, 22),
        ):
            artifacts[arch] = {
                "repository": "vcdog/Xboard-Node", "run_id": node_run, "id": artifact_id,
                "name": f"xboard-node-snell-{arch}-m6-candidate",
                "sha256": digest, "download_verified": True,
            }
        row = {
            "panel": panel, "panel_validation_revision": validation,
            "node": node, "core": core, "upstream": upstream,
            "production_ready": False, "uat_candidate": True,
            "implementation_complete": True, "ci_acceptance_verified": True,
            "live_uat_verified": False, "runs": runs, "artifacts": artifacts,
        }
        return row, (panel, validation, node, core, upstream)

    def test_m69_pinned_candidate_and_architecture(self):
        row, rev = self.m69_candidate()
        selected = gate.select_candidate({"m69": {"uat_candidate": row}}, "m69", "linux-arm64")
        self.assertEqual(selected["artifact"]["id"], 22)
        artifact = gate.verify_evidence(selected, rev[0], rev[2], rev[3], "uat", rev[1], rev[4])
        self.assertEqual(artifact["sha256"], "1" * 64)
        gate.verify_archive(self.path, self.make_archive(elf_machine=183), "linux-arm64")
        selected = gate.select_candidate({"m69": {"uat_candidate": row}}, "m69", "linux-amd64")
        gate.verify_evidence(selected, rev[0], rev[2], rev[3], "uat", rev[1], rev[4])
        gate.verify_archive(self.path, self.make_archive(elf_machine=62), "linux-amd64")

    def test_m69_rejects_wrong_validation_upstream_or_run_sha(self):
        row, rev = self.m69_candidate()
        selected = gate.select_candidate({"m69": {"uat_candidate": row}}, "m69", "linux-amd64")
        with self.assertRaises(ValueError):
            gate.verify_evidence(selected, rev[0], rev[2], rev[3], "uat", "9" * 40, rev[4])
        with self.assertRaises(ValueError):
            gate.verify_evidence(selected, rev[0], rev[2], rev[3], "uat", rev[1], "9" * 40)
        row["runs"]["panel_http"]["head_sha"] = "9" * 40
        with self.assertRaises(ValueError):
            gate.verify_evidence(selected, rev[0], rev[2], rev[3], "uat", rev[1], rev[4])

    def test_m69_rejects_pending_production_and_unverified_artifact(self):
        row, rev = self.m69_candidate()
        selected = gate.select_candidate({"m69": {"uat_candidate": row}}, "m69", "linux-amd64")
        selected["runs"]["panel_http"]["status"] = "in_progress"
        with self.assertRaises(ValueError):
            gate.verify_evidence(selected, rev[0], rev[2], rev[3], "uat", rev[1], rev[4])
        selected["runs"]["panel_http"]["status"] = "success"
        with self.assertRaises(ValueError):
            gate.verify_evidence(selected, rev[0], rev[2], rev[3], "production", rev[1], rev[4])
        selected["live_uat_verified"] = True
        with self.assertRaises(ValueError):
            gate.verify_evidence(selected, rev[0], rev[2], rev[3], "uat", rev[1], rev[4])
        selected["live_uat_verified"] = False
        row["artifacts"]["linux-amd64"]["download_verified"] = False
        with self.assertRaises(ValueError):
            gate.verify_evidence(selected, rev[0], rev[2], rev[3], "uat", rev[1], rev[4])
        with self.assertRaises(ValueError):
            gate.select_candidate({"m69": {"uat_candidate": {"artifacts": {}}}}, "m69", "linux-arm64")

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
