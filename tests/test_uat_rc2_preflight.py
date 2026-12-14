import importlib.util
import copy
import json
import pathlib
import tempfile
import unittest

ROOT = pathlib.Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location("rc2", ROOT / "scripts/uat-rc2-preflight.py")
m = importlib.util.module_from_spec(spec); spec.loader.exec_module(m)


class RC2Preflight(unittest.TestCase):
    def setUp(self):
        self.lock = json.loads((ROOT / "deploy/xboard-test/rc2-candidate.lock.json").read_text())
        self.lock["profile"]="xboard-test-rc2-ui-only"
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.dir = pathlib.Path(self.temp.name)
        self.records = {"file%d" % i: {"before": None, "after": {"sha256": "a" * 64}} for i in range(7)}
        self.ev = {k: self.lock[k] for k in ("profile", "source_commit", "rc1_panel_commit", "ci", "platform", "node", "patches")}
        self.ev.update(schema=1, build_revision="b"*40, run_id="1", offline_image_verified=True,
                       actual_uat_base_verified=False, live_uat_verified=False, production_ready=False,
                       image="local/xboard-test-snell-uat:"+self.lock["candidate"], image_id="sha256:"+"c"*64,
                       reconstructed_rc1_image_id="sha256:"+"d"*64, recipe_sha256="e"*64)
        self.archive = m.archive_name(self.lock)
        (self.dir / self.archive).write_bytes(b"synthetic image")
        self.ev["archive_sha256"] = m.digest(self.dir / self.archive)
        (self.dir / "rc2-candidate.lock.json").write_text(json.dumps(self.lock))
        (self.dir / "overlay-journal.json").write_text(json.dumps(dict(schema=1, profile="rc2-full",
            patches=self.lock["patches"], recipe_sha256=self.ev["recipe_sha256"], files=self.records)))
        (self.dir / "compose.rc2-candidate.yaml").write_text((ROOT / "deploy/xboard-test/compose.rc2-ui.yaml").read_text()
            .replace("local/xboard-test-snell-uat:m6.9-uat-r5-rc2-ui1", self.ev["image"]))
        (self.dir / "candidate-evidence.json").write_text(json.dumps(self.ev))
        self.sums()

    def sums(self):
        (self.dir / "SHA256SUMS.txt").write_text("".join(
            m.digest(self.dir / n)+"  "+n+"\n" for n in sorted(m.bundle_files(self.lock))))

    def test_bundle(self):
        ev, records = m.verify_bundle(self.dir, self.lock, "b"*40, 1)
        self.assertEqual(ev, self.ev)
        self.assertEqual(records, self.records)

    def test_backend_profile_requires_exact_independent_journal(self):
        self.lock["profile"]="xboard-test-rc2-node-actions"
        self.ev["profile"]=self.lock["profile"]
        paths=["app/Models/Server.php"]+["app/SnellExtension/Test%d.php"%i for i in range(8)]
        backend=dict(schema=1,profile="rc2-node-actions-v1",state="applied",source_revision=self.lock["source_commit"],
                     base_panel_commit=self.lock["rc1_panel_commit"],recipe_sha256="f"*64,
                     files={p:{"before":None,"after":{"sha256":"a"*64}} for p in paths})
        self.ev["backend"]=dict(profile=backend["profile"],source_revision=backend["source_revision"],recipe_sha256="f"*64,file_count=9)
        target=self.dir/"backend-overlay-journal.json"
        target.write_text(json.dumps(backend))
        (self.dir/"rc2-candidate.lock.json").write_text(json.dumps(self.lock))
        (self.dir/"candidate-evidence.json").write_text(json.dumps(self.ev));self.sums()
        _,records=m.verify_bundle(self.dir,self.lock,"b"*40,1)
        self.assertEqual(len(records),16)
        for path in ("app/SnellExtension/NativeMaintenance.php","app/Http/Routes/V2/AdminRoute.php","database/migrations/2026_12_14_000030_add_xse_machine_token.php"):
            backend["files"][path]={"before":None,"after":{"sha256":"b"*64}}
        self.ev["backend"]["file_count"]=12
        target.write_text(json.dumps(backend))
        (self.dir/"candidate-evidence.json").write_text(json.dumps(self.ev));self.sums()
        _,records=m.verify_bundle(self.dir,self.lock,"b"*40,1)
        self.assertEqual(len(records),19)
        backend["files"]["database/migrations/unreviewed.php"]=backend["files"].pop("database/migrations/2026_12_14_000030_add_xse_machine_token.php")
        target.write_text(json.dumps(backend));self.sums()
        with self.assertRaisesRegex(ValueError,"backend file count"):
            m.verify_bundle(self.dir,self.lock,"b"*40,1)
        backend["source_revision"]="0"*40;target.write_text(json.dumps(backend));self.sums()
        with self.assertRaisesRegex(ValueError,"backend identity"):
            m.verify_bundle(self.dir,self.lock,"b"*40,1)

    def test_corrupt_archive(self):
        (self.dir / self.archive).write_bytes(b"corrupt")
        with self.assertRaisesRegex(ValueError, "checksum mismatch"):
            m.verify_bundle(self.dir, self.lock, "b"*40, 1)

    def test_wrong_workflow(self):
        with self.assertRaisesRegex(ValueError, "provenance"):
            m.verify_bundle(self.dir, self.lock, "b"*40, 2)

    def test_unsafe_journal_even_with_updated_checksums(self):
        p = self.dir / "overlay-journal.json"
        j = json.loads(p.read_text()); j["files"]["../secret"] = j["files"].pop("file0")
        p.write_text(json.dumps(j)); self.sums()
        with self.assertRaisesRegex(ValueError, "journal path"):
            m.verify_bundle(self.dir, self.lock, "b"*40, 1)

    def test_host_identity_and_mounts(self):
        env = {"APP_DEBUG":"false","XSE_PRODUCT_ADMIN_ORIGIN":"https://cloud-test.ijeko.com",
               "XSE_PRODUCT_CANDIDATE_TAG":self.lock["node"]["tag"],
               "XSE_PRODUCT_CANDIDATE_NODE":self.lock["node"]["revision"],
               "XSE_PRODUCT_CANDIDATE_CORE":self.lock["node"]["core_revision"],
               "XSE_NATIVE_PRODUCT_ADMIN":"true","XSE_NATIVE_MACHINE_INTEGRATION":"true"}
        c = {"State":{"Running":True},"Config":{"Labels":{"com.docker.compose.project":"xboard_test",
             "com.docker.compose.service":"xboard"},"Env":[k+"="+v for k,v in env.items()]},
             "Mounts":[{"Destination":"/www/.env","Type":"bind","Source":str(self.dir/".env")},
                       {"Destination":"/data","Type":"volume","Name":"xboard_test_data"}]}
        os_name, architecture = self.lock["platform"].split("/", 1)
        image = {"Os":os_name,"Architecture":architecture,"Config":{"Labels":{"io.ijeko.xse.revision":self.lock["rc1_panel_commit"],
                 "io.ijeko.xse.upstream":self.lock["upstream"]["xboard"]}}}
        self.assertEqual(m.verify_container(c,image,self.dir,"xboard_test",self.lock,self.records), ["/data","/www/.env"])
        bad = copy.deepcopy(c); bad["Mounts"].append({"Type":"bind","Destination":"/www/file0","Source":str(self.dir/"file0")})
        with self.assertRaisesRegex(ValueError,"overlaps"):
            m.verify_container(bad,image,self.dir,"xboard_test",self.lock,self.records)
        bad = copy.deepcopy(c); bad["Config"]["Labels"]["com.docker.compose.project"]="xboard"
        with self.assertRaisesRegex(ValueError,"wrong running"):
            m.verify_container(bad,image,self.dir,"xboard_test",self.lock,self.records)


if __name__ == "__main__":
    unittest.main()
