#!/usr/bin/env python3
"""RC2 UAT read-only preflight. Never load, build, migrate, recreate or deploy."""
import argparse
import hashlib
import importlib.util
import json
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location("legacy", ROOT / "scripts/uat-preflight.py")
legacy = importlib.util.module_from_spec(spec)
spec.loader.exec_module(legacy)
PLATFORMS = {"linux/amd64": "linux-amd64", "linux/arm64": "linux-arm64"}
STATIC_FILES = {"rc2-candidate.lock.json", "overlay-journal.json",
                "compose.rc2-candidate.yaml", "candidate-evidence.json"}


def require(ok, message):
    if not ok:
        raise ValueError(message)


def digest(path):
    h = hashlib.sha256()
    with path.open("rb") as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b""):
            h.update(block)
    return h.hexdigest()


def safe_rel(rel):
    return (isinstance(rel, str) and re.fullmatch(r"[a-zA-Z0-9_./-]+", rel)
            and not rel.startswith("/") and all(p not in ("", ".", "..") for p in rel.split("/")))


def archive_name(lock):
    require(lock.get("platform") in PLATFORMS, "unsupported candidate platform")
    return "xboard-test-rc2-" + PLATFORMS[lock["platform"]] + ".tar.gz"


def bundle_files(lock):
    return STATIC_FILES | {archive_name(lock)} | ({"backend-overlay-journal.json"} if lock.get("profile")=="xboard-test-rc2-node-actions" else set())


def verify_bundle(directory, lock, build_revision, run_id):
    archive = archive_name(lock)
    files = bundle_files(lock)
    sums = {}
    for line in (directory / "SHA256SUMS.txt").read_text().splitlines():
        match = re.fullmatch(r"([0-9a-f]{64})  ([-a-zA-Z0-9_.]+)", line)
        require(match is not None, "invalid checksum manifest")
        sha, name = match.groups()
        require(name in files and name not in sums, "unexpected or duplicate checksum entry")
        sums[name] = sha
    require(set(sums) == files, "missing candidate files")
    for name, sha in sums.items():
        p = directory / name
        require(p.is_file() and not p.is_symlink() and digest(p) == sha, "candidate checksum mismatch: " + name)
    read = lambda name: json.loads((directory / name).read_text())
    require(read("rc2-candidate.lock.json") == lock, "artifact lock differs from repository lock")
    ev, journal = read("candidate-evidence.json"), read("overlay-journal.json")
    require(lock["schema"] == 1 and lock["profile"] in ("xboard-test-rc2-ui-only", "xboard-test-rc2-node-actions")
            and lock["platform"] in PLATFORMS and lock["production_ready"] is False
            and lock["live_uat_verified"] is False, "unexpected candidate profile")
    for key in ("profile", "source_commit", "rc1_panel_commit", "ci", "platform", "node", "patches"):
        require(ev.get(key) == lock[key], "candidate evidence mismatch: " + key)
    require(ev.get("schema") == 1 and ev.get("build_revision") == build_revision
            and str(ev.get("run_id")) == str(run_id), "candidate workflow provenance mismatch")
    require(ev.get("offline_image_verified") is True and all(ev.get(k) is False for k in
            ("actual_uat_base_verified", "live_uat_verified", "production_ready")), "unexpected evidence gates")
    require(ev.get("image") == "local/xboard-test-snell-uat:" + lock["candidate"]
            and ev.get("archive_sha256") == sums[archive], "image/archive identity mismatch")
    for key in ("image_id", "reconstructed_rc1_image_id"):
        require(re.fullmatch(r"sha256:[0-9a-f]{64}", ev.get(key, "")), "invalid image ID")
    require(journal.get("schema") == 1 and journal.get("profile") == "rc2-full"
            and journal.get("patches") == lock["patches"] and len(lock["patches"]) == 13
            and journal.get("recipe_sha256") == ev.get("recipe_sha256")
            and re.fullmatch(r"[0-9a-f]{64}", journal.get("recipe_sha256", "")), "journal identity mismatch")
    records = journal.get("files", {})
    require(isinstance(records, dict) and len(records) == 7, "unexpected journal file count")
    for rel, record in records.items():
        require(safe_rel(rel) and isinstance(record, dict) and set(record) == {"before", "after"},
                "invalid journal path or record")
        for meta in (record["before"], record["after"]):
            if meta is not None:
                require(isinstance(meta, dict) and re.fullmatch(r"[0-9a-f]{64}", meta.get("sha256", "")),
                        "invalid journal fingerprint")
        require(record["after"] is not None, "missing output fingerprint")
    if lock["profile"]=="xboard-test-rc2-node-actions":
        backend=read("backend-overlay-journal.json")
        require(backend.get("schema")==1 and backend.get("profile")=="rc2-node-actions-v1" and backend.get("state")=="applied"
                and backend.get("source_revision")==lock["source_commit"] and backend.get("base_panel_commit")==lock["rc1_panel_commit"]
                and re.fullmatch(r"[0-9a-f]{64}",backend.get("recipe_sha256","")),"backend identity mismatch")
        outputs=backend.get("files",{})
        extra={"app/SnellExtension/NativeMaintenance.php","app/Http/Routes/V2/AdminRoute.php",
               "database/migrations/2026_12_14_000030_add_xse_machine_token.php"}
        current=set(['app/Http/Controllers/V2/Server/MachineController.php', 'app/Http/Routes/V2/AdminRoute.php', 'app/Models/Server.php', 'app/SnellExtension/Format.php', 'app/SnellExtension/NativeBuildVersion.php', 'app/SnellExtension/NativeControlController.php', 'app/SnellExtension/NativeLedger.php', 'app/SnellExtension/NativeMachineAdmin.php', 'app/SnellExtension/NativeMaintenance.php', 'app/SnellExtension/NativeNetworkSubscription.php', 'app/SnellExtension/NativeNodeDetach.php', 'app/SnellExtension/NativeNodeKernel.php', 'app/SnellExtension/NativeNodeOperations.php', 'app/SnellExtension/NativeNodeTrafficPeriod.php', 'app/SnellExtension/NativeProductController.php', 'app/SnellExtension/NativeProductMachine.php', 'app/SnellExtension/NativeProductPolicy.php', 'app/SnellExtension/NativeRuntimeTelemetry.php', 'app/SnellExtension/NativeShadowTLS.php', 'app/SnellExtension/NativeSubscriptionLabels.php', 'app/SnellExtension/NativeTrafficReport.php', 'app/SnellExtension/NativeWatchPresence.php', 'app/SnellExtension/NativeWatchSettings.php', 'app/SnellExtension/NativeWatchWorker.php', 'database/migrations/2026_12_14_000030_add_xse_machine_token.php', 'database/migrations/2026_12_22_000031_create_xse_native_node_detach.php'])
        require(isinstance(outputs,dict) and ((len(outputs)==9 and not extra.intersection(outputs)) or
                (len(outputs)==12 and extra.issubset(outputs)) or set(outputs)==current or set(outputs)==current|{'database/migrations/2026_12_24_000032_create_xse_native_lifecycle_events.php'}),"unexpected backend file count")
        require(ev.get("backend")==dict(profile=backend["profile"],source_revision=backend["source_revision"],recipe_sha256=backend["recipe_sha256"],file_count=len(outputs)),"backend evidence mismatch")
        require(not(set(outputs)&set(records)),"backend/UI delta overlap")
        for rel,record in outputs.items():
            require((rel in extra or rel in ('database/migrations/2026_12_22_000031_create_xse_native_node_detach.php','database/migrations/2026_12_24_000032_create_xse_native_lifecycle_events.php') or rel=="app/Models/Server.php" or re.fullmatch(r"app/SnellExtension/[A-Za-z][A-Za-z0-9]*\.php",rel)) and isinstance(record,dict),"invalid backend target")
            require(re.fullmatch(r"[0-9a-f]{64}",record.get("after",{}).get("sha256","")),"invalid backend output")
        records={**records,**outputs}
    override = (ROOT / "deploy/xboard-test/compose.rc2-ui.yaml").read_text().replace(
        "local/xboard-test-snell-uat:m6.9-uat-r5-rc2-ui1", ev["image"])
    require((directory / "compose.rc2-candidate.yaml").read_text() == override, "unexpected Compose override")
    return ev, records


def overlaps(a, b):
    return a == b or a.startswith(b.rstrip("/") + "/") or b.startswith(a.rstrip("/") + "/")


def verify_container(c, image, root, project, lock, records):
    root = root.resolve()
    config = c.get("Config", {})
    labels = config.get("Labels", {}) or {}
    require(c.get("State", {}).get("Running") is True
            and labels.get("com.docker.compose.project") == project
            and labels.get("com.docker.compose.service") == "xboard", "wrong running UAT container")
    il = image.get("Config", {}).get("Labels", {}) or {}
    require(il.get("io.ijeko.xse.revision") == lock["rc1_panel_commit"]
            and il.get("io.ijeko.xse.upstream") == lock["upstream"]["xboard"]
            and not il.get("io.ijeko.xse.ui-revision"), "not the pinned unmodified RC1 image")
    require(image.get("Os") + "/" + image.get("Architecture") == lock["platform"], "host image architecture mismatch")
    env = dict(x.split("=", 1) for x in config.get("Env", []) if "=" in x)
    expected = {"APP_DEBUG": "false", "XSE_PRODUCT_ADMIN_ORIGIN": "https://cloud-test.ijeko.com",
                "XSE_PRODUCT_CANDIDATE_TAG": lock["node"]["tag"],
                "XSE_PRODUCT_CANDIDATE_NODE": lock["node"]["revision"],
                "XSE_PRODUCT_CANDIDATE_CORE": lock["node"]["core_revision"],
                "XSE_NATIVE_PRODUCT_ADMIN": "true", "XSE_NATIVE_MACHINE_INTEGRATION": "true"}
    require(all(env.get(k) == v for k, v in expected.items()), "RC1 UAT environment gates differ")
    require(env.get("XSE_RC2_UI", "false") == "false", "RC2 gate already enabled")
    mounts = c.get("Mounts", [])
    by_dest = {m["Destination"]: m for m in mounts}
    require(len(by_dest) == len(mounts), "duplicate mount destination")
    env_mount = by_dest.get("/www/.env", {})
    require(env_mount.get("Type") == "bind"
            and pathlib.Path(env_mount.get("Source", "")).resolve() == root / ".env",
            "unexpected UAT env mount")
    data = by_dest.get("/data", {})
    require(data.get("Type") == "volume" and data.get("Name", "").startswith(project + "_"),
            "Redis volume is not project-owned")
    protected = ["/www/" + rel for rel in records] + ["/www/.xse-rc2-ui"]
    for m in mounts:
        dest = m["Destination"]
        require(dest.startswith("/") and not any(overlaps(dest, p) for p in protected),
                "mount overlaps RC2 managed path: " + dest)
        require(m.get("Type") in ("bind", "volume"), "unexpected mount type")
        if m["Type"] == "bind":
            require(pathlib.Path(m["Source"]).resolve().is_relative_to(root),
                    "bind mount outside UAT directory requires manual review")
    return sorted(by_dest)


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--artifact-dir", required=True, type=pathlib.Path)
    p.add_argument("--build-revision", required=True)
    p.add_argument("--run-id", required=True, type=int)
    p.add_argument("--directory", required=True, type=pathlib.Path)
    for arg in ("project", "schema", "username", "container"):
        p.add_argument("--" + arg, required=True)
    a = p.parse_args()
    legacy.verify_identity(a.project, a.schema, a.username)
    require(re.fullmatch(r"[a-zA-Z0-9][a-zA-Z0-9_.-]*", a.container), "invalid container name")
    require(re.fullmatch(r"[0-9a-f]{40}", a.build_revision) and a.run_id > 0, "invalid workflow identity")
    root = a.directory.resolve(strict=True)
    lock = json.loads((ROOT / "deploy/xboard-test/rc2-candidate.lock.json").read_text())
    ev, records = verify_bundle(a.artifact_dir.resolve(strict=True), lock, a.build_revision, a.run_id)
    print("PASS candidate checksums and provenance:", lock["candidate"])
    c = json.loads(legacy.run(["docker", "container", "inspect", a.container]))[0]
    image = json.loads(legacy.run(["docker", "image", "inspect", c["Image"]]))[0]
    print("Actual RC1 image ID:", c["Image"])
    print("Reconstructed RC1 image ID:", ev["reconstructed_rc1_image_id"])
    mounts = verify_container(c, image, root, a.project, lock, records)
    print("PASS RC1 identity, architecture, env gates and mount overlap checks")
    print("Mount destinations (preserve and manually review):", ", ".join(mounts))
    cid = c["Id"]
    require(re.fullmatch(r"[0-9a-f]{64}", cid), "invalid inspected container ID")
    legacy.run(["docker", "exec", cid, "test", "!", "-e", "/www/.xse-rc2-ui"])
    for rel, rec in records.items():
        path = "/www/" + rel
        if rec["before"] is None:
            legacy.run(["docker", "exec", cid, "sh", "-c", 'test ! -e "$1" && test ! -L "$1"', "xse", path])
        else:
            result = legacy.run(["docker", "exec", cid, "sh", "-c",
                                 'test -f "$1" && test ! -L "$1" && sha256sum -- "$1"', "xse", path])
            require(result.split()[0] == rec["before"]["sha256"], "RC1 fingerprint mismatch: " + rel)
    print("PASS all RC2 journal before fingerprints")
    info = legacy.run(["docker", "exec", cid, "redis-cli", "-s", "/data/redis.sock", "INFO", "server"])
    fields = dict(line.split(":", 1) for line in info.splitlines() if ":" in line)
    require(fields.get("redis_version") == legacy.REDIS_VERSION and fields.get("tcp_port") == "0", "unexpected Redis")
    db = json.loads(legacy.run(["docker", "exec", "-i", cid, "php"], data=legacy.PHP))
    legacy.verify_db(db, a.schema, a.username)
    print("PASS MariaDB", db["db_version"], "isolated schema/account and Redis", legacy.REDIS_VERSION)
    require(c["Image"] == ev["reconstructed_rc1_image_id"],
            "actual RC1 image ID differs; stop and rebuild locked overlay on verified actual RC1 (no bypass)")
    print("PASS read-only checks; manual mount/Compose review, backup and approval still required")


if __name__ == "__main__":
    try:
        main()
    except Exception as e:
        print("REFUSED:", str(e) if isinstance(e, (RuntimeError, ValueError)) and not isinstance(e, json.JSONDecodeError) else type(e).__name__, file=sys.stderr)
        sys.exit(1)
