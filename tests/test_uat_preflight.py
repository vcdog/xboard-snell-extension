import importlib.util
import contextlib
import io
import json
import subprocess
import tempfile
from unittest import mock
import pathlib
import unittest
ROOT=pathlib.Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("uat_preflight",ROOT/"scripts/uat-preflight.py")
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class UATPreflight(unittest.TestCase):
    def row(self):
        return {"db_version":"11.4.14-MariaDB-ubu2404","db_name":"panel_test","auth_user":"panel_test@%","active_role":"NONE",
            "redis_host":"/data/redis.sock","redis_port":0,"grants":[
                {"privileges":"USAGE","object":"*.*","grant_option":False},
                {"privileges":"ALL PRIVILEGES","object":"panel_test.*","grant_option":False}]}
    def test_main_reports_actual_database_version(self):
        with tempfile.TemporaryDirectory() as td:
            root=pathlib.Path(td).resolve();project="panel_test";cid="a"*64
            inspected={"State":{"Running":True},"Image":"sha256:"+"b"*64,"Config":{"Image":m.BASELINE_IMAGE,"Labels":{"com.docker.compose.project":project,"com.docker.compose.service":"xboard"}},"Mounts":[{"Type":"bind","Destination":"/www/.env","Source":str(root/".env")},{"Type":"volume","Destination":"/data","Name":project+"_data"}]}
            outputs=["xboard",cid,json.dumps([inspected]),"redis_version:8.10.3\ntcp_port:0",json.dumps(self.row())]
            args=["uat-preflight.py","--directory",str(root),"--project",project,"--schema",project,"--username",project]
            out=io.StringIO()
            with mock.patch.object(m.sys,"argv",args),mock.patch.object(m,"run",side_effect=outputs),mock.patch.object(m.subprocess,"run",return_value=subprocess.CompletedProcess([],0,m.BASELINE+"\n","")),contextlib.redirect_stdout(out):
                m.main()
            self.assertIn("PASS MariaDB 11.4.14-MariaDB-ubu2404 schema: panel_test",out.getvalue())
    def test_accept_isolated(self):
        m.verify_identity("panel_test","panel_test","panel_test")
        m.verify_db(self.row(),"panel_test","panel_test")
    def test_accept_legacy_mariadb_107(self):
        r=self.row();r["db_version"]="10.7.3-MariaDB-1:10.7.3+maria~focal"
        m.verify_db(r,"panel_test","panel_test")
    def test_refuse_unsupported_db_version(self):
        r=self.row();r["db_version"]="11.5.0-MariaDB"
        with self.assertRaises(ValueError):m.verify_db(r,"panel_test","panel_test")
    def test_source_identity_with_and_without_git_metadata(self):
        self.assertEqual(m.verify_source(m.BASELINE_IMAGE,m.BASELINE),"git:"+m.BASELINE)
        self.assertEqual(m.verify_source(m.BASELINE_IMAGE,None),"image:"+m.BASELINE_IMAGE)
        with self.assertRaises(ValueError):m.verify_source("ghcr.io/cedar2025/xboard:latest",None)
        with self.assertRaises(ValueError):m.verify_source(m.BASELINE_IMAGE,"0"*40)
    def test_refuse_wrong_scope(self):
        for obj in ("panel.*","*.*"):
            r=self.row();r["grants"][1]["object"]=obj
            with self.assertRaises(ValueError):m.verify_db(r,"panel_test","panel_test")
        r=self.row();r["grants"][1]["grant_option"]=True
        with self.assertRaises(ValueError):m.verify_db(r,"panel_test","panel_test")
        r=self.row();r["active_role"]="operator"
        with self.assertRaises(ValueError):m.verify_db(r,"panel_test","panel_test")
        with self.assertRaises(ValueError):m.verify_identity("panel","panel_test","panel_test")
        with self.assertRaises(ValueError):m.verify_identity("panel_test","panel_test","root")
    def test_volume_isolation(self):
        root=pathlib.Path("/tmp/panel_test")
        c={"Config":{"Image":m.BASELINE_IMAGE,"Labels":{"com.docker.compose.project":"panel_test","com.docker.compose.service":"xboard"}},
           "Mounts":[{"Destination":"/www/.env","Source":str(root/".env"),"Type":"bind"},
                     {"Destination":"/data","Name":"panel_test_redis-data","Type":"volume"}]}
        self.assertEqual(m.verify_mounts(c,root,"panel_test"),"panel_test_redis-data")
        c["Mounts"][1]["Name"]="panel_redis-data"
        with self.assertRaises(ValueError):m.verify_mounts(c,root,"panel_test")
if __name__=="__main__":unittest.main()
