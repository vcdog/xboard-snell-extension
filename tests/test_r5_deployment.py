"""Render the actual Compose overlay against synthetic UAT settings.
No containers, network, credentials or database operations.
"""
import json
import os
import pathlib
import subprocess
import tempfile
import unittest

ROOT=pathlib.Path(__file__).resolve().parents[1]
OVERLAY=ROOT/"deploy/xboard-test/compose.snell.yaml"
LOCK=json.loads((ROOT/"dev2/versions.lock.json").read_text())["approved_candidate"]
TRUE_FLAGS={"XSE_NATIVE_PREVIEW","XSE_NATIVE_PRODUCT_ADMIN","XSE_NATIVE_MACHINE_INTEGRATION","XSE_NATIVE_NETWORK",
    "XSE_NATIVE_NETWORK_GROUP_AUTH","XSE_NATIVE_NETWORK_SUBSCRIPTION","XSE_NATIVE_BILLING_PREVIEW","XSE_NATIVE_BILLING_ISOLATION",
    "XSE_NATIVE_WATCH","XSE_NATIVE_WATCH_EVENTS","XSE_NATIVE_DEVICES","XSE_NATIVE_TIME_RATE"}
OFF_FLAGS={"APP_DEBUG","XSE_ALLOW_BILLING","XSE_NATIVE_PRODUCT_INGRESS","XSE_NATIVE_PRODUCT_SUBSCRIPTION","XSE_NATIVE_SHADOWTLS_LAB",
    "XSE_NATIVE_SHADOWTLS_LAB_SUBSCRIPTION","XSE_NATIVE_MACHINE_UI_PREVIEW","XSE_NATIVE_NODE_UI_PREVIEW","XSE_NATIVE_PERIOD_FENCE",
    "XSE_NATIVE_RESET_BARRIER","XSE_NATIVE_QUOTA_RESERVATION","XSE_NATIVE_QUOTA_BRIDGE","XSE_NATIVE_QUOTA_SCHEDULE",
    "XSE_NATIVE_HISTORICAL_REVIEW","XSE_NATIVE_ARCHIVE","XSE_NATIVE_TRAFFIC_FILTERS"}

def render(files,shadow=False,surge=False):
    env={k:v for k,v in os.environ.items() if not k.startswith("COMPOSE_") and k not in {"XSE_UAT_SHADOWTLS","XSE_UAT_SURGE"}}
    env.update(XSE_UAT_SHADOWTLS=str(shadow).lower(),XSE_UAT_SURGE=str(surge).lower())
    args=["docker","compose","-p","fixture_test"]
    for path in files:args+=["-f",str(path)]
    args+=["config","--format","json"]
    return json.loads(subprocess.check_output(args,env=env,cwd=ROOT,text=True,timeout=30))

class RC1Deployment(unittest.TestCase):
    def test_release_pins_and_isolation(self):
        doc=render([OVERLAY])
        self.assertEqual(set(doc["services"]),{"xboard"})
        s=doc["services"]["xboard"];e=s["environment"];r=LOCK["release"]
        self.assertEqual(s["image"],"local/xboard-test-snell-uat:"+r["tag"])
        self.assertEqual(s["pull_policy"],"never")
        self.assertTrue(LOCK["release_published"] and r["prerelease"] and not r["draft"])
        self.assertFalse(LOCK["production_ready"] or LOCK["live_uat_verified"])
        self.assertEqual(r["target"],LOCK["node"])
        self.assertFalse(LOCK["arm64_runtime_verified"])
        self.assertGreater(r["workflow_run"],0)
        self.assertEqual(set(r["assets"]),{"xboard-node-snell-linux-amd64.zip","xboard-node-snell-linux-arm64.zip"})
        for asset in r["assets"].values():
            self.assertRegex(asset["sha256"],r"^[a-f0-9]{64}$")
            self.assertGreater(asset["size"],0)

        self.assertEqual(e["XSE_PRODUCT_CANDIDATE_TAG"],r["tag"])
        self.assertEqual(e["XSE_PRODUCT_CANDIDATE_NODE"],LOCK["node"])
        self.assertEqual(e["XSE_PRODUCT_CANDIDATE_CORE"],LOCK["core"])
        self.assertEqual(e["XSE_PRODUCT_ADMIN_ORIGIN"],"https://cloud-test.ijeko.com")
        self.assertEqual(e["XSE_BILLING_MODE"],"native_compatible")
        for k in TRUE_FLAGS:self.assertEqual(e[k],"true",k)
        for k in OFF_FLAGS:self.assertEqual(e[k],"false",k)
        for k in ("XSE_NATIVE_NETWORK_SURGE","XSE_NATIVE_SHADOWTLS_NETWORK"):self.assertEqual(e[k],"false",k)
        for k in ("XSE_NATIVE_BILLING_USERS","XSE_NATIVE_QUOTA_USERS","XSE_NATIVE_SHADOWTLS_LAB_SUBSCRIPTION_USERS"):self.assertEqual(e[k],"",k)
        self.assertFalse({"volumes","ports","build","depends_on","privileged"}&set(s))
        # Compose normalizes absent command/entrypoint to null. Null inherits
        # the image default; a non-null value would override it.
        self.assertIsNone(s.get("command"))
        self.assertIsNone(s.get("entrypoint"))
        self.assertFalse(any(k.startswith(("DB_","REDIS_")) or k=="APP_KEY" for k in e))
    def test_base_preserved_and_explicit_optional_profiles(self):
        with tempfile.TemporaryDirectory() as td:
            path=pathlib.Path(td)/"compose.json"
            path.write_text(json.dumps({"services":{"xboard":{"image":"ghcr.io/cedar2025/xboard:e68fec5","environment":{"DB_DATABASE":"fixture_test","DB_USERNAME":"fixture_test","REDIS_HOST":"/data/redis.sock"},"volumes":["redis-data:/data"]}},"volumes":{"redis-data":{}}}))
            doc=render([path,OVERLAY],True,True)
            s=doc["services"]["xboard"];e=s["environment"]
            self.assertEqual(e["DB_DATABASE"],"fixture_test")
            self.assertEqual(e["DB_USERNAME"],"fixture_test")
            self.assertEqual(e["REDIS_HOST"],"/data/redis.sock")
            self.assertEqual(s["volumes"][0]["source"],"redis-data")
            self.assertEqual(s["volumes"][0]["target"],"/data")
            self.assertEqual(e["XSE_NATIVE_SHADOWTLS_NETWORK"],"true")
            self.assertEqual(e["XSE_NATIVE_NETWORK_SURGE"],"true")
            self.assertEqual(e["XSE_NATIVE_PRODUCT_INGRESS"],"false")
if __name__=="__main__":
    unittest.main()
