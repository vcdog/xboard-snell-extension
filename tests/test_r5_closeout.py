import hashlib
import importlib.util
import json
import pathlib
import tempfile
import unittest
import zipfile

spec=importlib.util.spec_from_file_location("closeout",pathlib.Path(__file__).resolve().parents[1]/"scripts/r5-ci-closeout.py")
m=importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

class CloseoutTests(unittest.TestCase):
    def setUp(self):
        self.panel,self.node,self.core="a"*40,"b"*40,"c"*40
    def row(self,number=7,conclusion="success"):
        return {"id":number,"path":".github/workflows/snell-r5-candidate.yml","head_sha":self.panel,"head_branch":m.BRANCH,
                "repository":{"full_name":m.REPO},"status":"completed","conclusion":conclusion}
    def test_latest_exact_run_only(self):
        wrong=dict(self.row(9),head_sha="d"*40)
        self.assertEqual(m.select_runs([wrong,self.row(),self.row(8,"failure")],self.panel)["snell-r5-candidate.yml"]["id"],8)
        with self.assertRaises(ValueError):
            m.verify_jobs(self.row(8,"failure"),[],"snell-r5-candidate.yml",self.panel)
    def test_required_arm64_job(self):
        jobs=[{"id":1,"status":"completed","conclusion":"success","name":"node-package"},
              {"id":2,"status":"completed","conclusion":"success","name":"ARM64 native executable and systemd lifecycle"}]
        self.assertEqual(m.verify_jobs(self.row(),jobs,"snell-r5-candidate.yml",self.panel)["job_ids"],[1,2])
        with self.assertRaises(ValueError):
            m.verify_jobs(self.row(),jobs[:1],"snell-r5-candidate.yml",self.panel)
        jobs[1]["name"]="cross compile"
        with self.assertRaises(ValueError):
            m.verify_jobs(self.row(),jobs,"snell-r5-candidate.yml",self.panel)
    def artifact(self,arch):
        return {"id":10+m.ARCHES.index(arch),"name":f"xboard-node-snell-r5-{arch}-unpublished","expired":False,"size_in_bytes":99,
                "digest":"sha256:"+"d"*64,"workflow_run":{"id":7,"head_sha":self.panel,"head_branch":m.BRANCH}}
    def test_artifact_identity(self):
        rows=[self.artifact(arch) for arch in m.ARCHES]
        self.assertEqual(set(m.artifact_rows(rows,self.panel,7)),set(m.ARCHES))
        with self.assertRaises(ValueError):
            m.artifact_rows(rows+rows[:1],self.panel,7)
        rows[0]["workflow_run"]["head_sha"]="d"*40
        with self.assertRaises(ValueError):
            m.artifact_rows(rows,self.panel,7)
    def make_package(self,path,arch,**changes):
        d={"architecture":arch,"panel_workflow":self.panel,"node":self.node,"core":self.core,"run_id":7,
           "production_ready":False,"live_uat_verified":False,"published":False,"test_only_tls_client_overlay_included":False}
        d.update(changes)
        payload={name:name.encode() for name in m.gate.PAYLOAD}
        hdr=bytearray(20);hdr[:6]=b"\x7fELF\x02\x01";hdr[18:20]=m.gate.ARCHITECTURES[arch].to_bytes(2,"little")
        payload["xbctl-snell"]=payload["xboard-node-snell"]=bytes(hdr)
        payload[m.PROVENANCE]=json.dumps(d).encode()
        with zipfile.ZipFile(path,"w") as archive:
            for name,value in payload.items():
                archive.writestr(name,value)
            archive.writestr("SHA256SUMS.txt","".join(hashlib.sha256(value).hexdigest()+"  "+name+"\n" for name,value in sorted(payload.items())))
        return hashlib.sha256(path.read_bytes()).hexdigest()
    def test_package_provenance(self):
        with tempfile.TemporaryDirectory() as td:
            path=pathlib.Path(td)/"candidate.zip"
            arch="linux-arm64"
            digest=self.make_package(path,arch)
            m.verify_package(path,arch,self.panel,self.node,self.core,7,digest)
            with self.assertRaises(ValueError):
                m.verify_package(path,"linux-amd64",self.panel,self.node,self.core,7,digest)
            with self.assertRaises(ValueError):
                m.verify_package(path,arch,self.panel,self.node,self.core,8,digest)
            digest=self.make_package(path,arch,production_ready=True)
            with self.assertRaises(ValueError):
                m.verify_package(path,arch,self.panel,self.node,self.core,7,digest)

if __name__=="__main__":
    unittest.main()
