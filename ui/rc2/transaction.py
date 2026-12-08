"""Journaled overlay installation for an isolated, offline RC1 build tree.

No database, service, or live-panel operations. Cooperating commands lock the
workspace; interruption leaves a journal that can be inspected and rolled back.
"""
import contextlib
import fcntl
import hashlib
import json
import os
import re
import shutil
import stat
import tempfile
from pathlib import Path, PurePosixPath

STATE = ".xse-rc2-ui"
ADMIN = "resources/views/admin.blade.php"
CONFIG = "config/snell-extension.php"
VIEW = "resources/views/snell-extension/rc2.blade.php"
ORIGINALS = {ADMIN, CONFIG}
MACHINE = "app/Http/Controllers/V2/Admin/Server/MachineController.php"


def originals_for(paths):
    # P03 journals remain recoverable; UI-05 adds one locked original.
    return ORIGINALS | ({MACHINE} if MACHINE in paths else set())


def digest(data):
    return hashlib.sha256(data).hexdigest()


def safe_path(root, rel):
    p = PurePosixPath(rel)
    if p.is_absolute() or not p.parts or ".." in p.parts or p.as_posix() != rel or "\\" in rel:
        raise ValueError(f"unsafe path: {rel}")
    path = Path(root)
    for part in p.parts:
        path = path / part
        if path.is_symlink():
            raise ValueError(f"symlink refused: {rel}")
    return path


def snapshot(path):
    if not path.exists():
        return None
    s = path.stat()
    if not stat.S_ISREG(s.st_mode):
        raise ValueError(f"not a regular file: {path}")
    return {"sha256": digest(path.read_bytes()), "mode": stat.S_IMODE(s.st_mode),
            "uid": s.st_uid, "gid": s.st_gid}


def sync_dir(path):
    fd = os.open(path, os.O_RDONLY | os.O_DIRECTORY)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


@contextlib.contextmanager
def workspace_lock(root):
    fd = os.open(root, os.O_RDONLY | os.O_DIRECTORY)
    try:
        try:
            fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError as exc:
            raise ValueError("another RC2 workspace operation is running") from exc
        yield
    finally:
        os.close(fd)


def atomic_write(path, data, meta):
    path.parent.mkdir(parents=True, exist_ok=True)
    fd, temp = tempfile.mkstemp(prefix=".xse-ui-", dir=path.parent)
    try:
        with os.fdopen(fd, "wb") as f:
            f.write(data)
            s = os.fstat(f.fileno())
            if (s.st_uid, s.st_gid) != (meta["uid"], meta["gid"]):
                os.fchown(f.fileno(), meta["uid"], meta["gid"])
            os.fchmod(f.fileno(), meta["mode"])
            f.flush()
            os.fsync(f.fileno())
        os.replace(temp, path)
        sync_dir(path.parent)
    finally:
        if os.path.exists(temp):
            os.unlink(temp)


def validate_paths(paths):
    paths = set(paths)
    originals = originals_for(paths)
    if not originals | {VIEW} <= paths or len(paths) != len(originals) + 4:
        raise ValueError("unexpected RC2 output set")
    remaining = paths - originals - {VIEW}
    bundles = [p for p in remaining if re.fullmatch(
        r"public/assets/admin/assets/index-xse-rc2-[0-9a-f]{16}\.js", p)]
    assets = remaining - set(bundles)
    if len(bundles) != 1 or len(assets) != 2:
        raise ValueError("unexpected RC2 assets")
    js, css = sorted(assets, reverse=True)
    if not re.fullmatch(r"public/snell-extension/rc2-[0-9a-f]{16}/product\.js", js) or css != js[:-2] + "css":
        raise ValueError("unexpected RC2 product assets")


def ordered_paths(paths):
    # Publish assets before config and the Blade entrypoint; rollback reverses.
    return sorted(paths, key=lambda p: (2 if p == ADMIN else 1 if p == CONFIG else 0, p))


def valid_meta(meta):
    return (isinstance(meta, dict) and set(meta) == {"sha256", "mode", "uid", "gid"}
            and isinstance(meta["sha256"], str) and re.fullmatch(r"[0-9a-f]{64}", meta["sha256"])
            and type(meta["mode"]) is int and 0 <= meta["mode"] <= 0o777
            and all(type(meta[k]) is int and meta[k] >= 0 for k in ("uid", "gid")))


def state_dir(root):
    path = safe_path(root, STATE)
    if path.exists() and not path.is_dir():
        raise ValueError("invalid RC2 journal path")
    return path


def load_journal(root):
    state = state_dir(root)
    if not state.exists():
        return None
    journal = json.loads(safe_path(state, "journal.json").read_text(encoding="utf-8"))
    if journal.get("schema") != 1 or journal.get("profile") != "rc2-full":
        raise ValueError("unsupported RC2 journal")
    records = journal.get("files")
    if not isinstance(records, dict):
        raise ValueError("invalid RC2 journal records")
    validate_paths(records)
    ids = journal.get("patches")
    if not isinstance(ids, list) or not ids or any(not isinstance(p, str) or not re.fullmatch(r"[0-9]{3}", p) for p in ids) or len(set(ids)) != len(ids):
        raise ValueError("invalid journal patch plan")
    if not isinstance(journal.get("recipe_sha256"), str) or not re.fullmatch(r"[0-9a-f]{64}", journal["recipe_sha256"]):
        raise ValueError("invalid journal recipe")
    for i, rel in enumerate(ordered_paths(records)):
        rec = records[rel]
        if not isinstance(rec, dict) or set(rec) != {"before", "after"} or not valid_meta(rec["after"]):
            raise ValueError(f"invalid journal record: {rel}")
        before = rec["before"]
        if rel in originals_for(records):
            if not valid_meta(before):
                raise ValueError(f"missing original metadata: {rel}")
            backup = safe_path(state, f"before-{i}")
            if not backup.is_file() or digest(backup.read_bytes()) != before["sha256"]:
                raise ValueError(f"backup fingerprint mismatch: {rel}")
        elif before is not None:
            raise ValueError(f"unexpected backup: {rel}")
    return journal


def inspect(root, journal):
    matches = {}
    for rel, rec in journal["files"].items():
        actual = snapshot(safe_path(root, rel))
        if actual == rec["after"]:
            matches[rel] = "after"
        elif actual == rec["before"]:
            matches[rel] = "before"
        else:
            matches[rel] = "drifted"
    return matches


def status(root):
    journal = load_journal(root)
    if journal is None:
        return {"state": "unmanaged", "note": "No P03 journal; do not infer RC1 or delete legacy outputs."}
    matches = inspect(root, journal)
    marker = safe_path(state_dir(root), "committed")
    if marker.exists() and (not marker.is_file() or marker.read_bytes() != b"committed\n"):
        raise ValueError("invalid RC2 commit marker")
    if "drifted" in matches.values():
        phase = "drifted"
    elif marker.exists() and all(v == "after" for v in matches.values()):
        phase = "applied"
    else:
        phase = "recovery-required"
    return {"state": phase, "patches": journal["patches"],
            "recipe_sha256": journal["recipe_sha256"], "files": matches}


def rollback(root):
    journal = load_journal(root)
    if journal is None:
        return False
    matches = inspect(root, journal)
    if "drifted" in matches.values():
        raise ValueError("rollback refused: workspace drift: " + ", ".join(k for k, v in matches.items() if v == "drifted"))
    state = state_dir(root)
    for i, rel in reversed(list(enumerate(ordered_paths(journal["files"])))):
        rec = journal["files"][rel]
        path = safe_path(root, rel)
        if matches[rel] == "before":
            continue
        if snapshot(path) != rec["after"]:
            raise ValueError(f"workspace changed during rollback: {rel}")
        if rec["before"] is None:
            path.unlink()
            sync_dir(path.parent)
        else:
            data = safe_path(state, f"before-{i}").read_bytes()
            if digest(data) != rec["before"]["sha256"]:
                raise ValueError(f"backup changed during rollback: {rel}")
            atomic_write(path, data, rec["before"])
    if any(snapshot(safe_path(root, rel)) != rec["before"] for rel, rec in journal["files"].items()):
        raise ValueError("rollback verification failed")
    # Rename the journal before removing it; interrupted cleanup cannot leave
    # a partially deleted active journal. Empty asset directories may remain.
    retired = Path(tempfile.mkdtemp(prefix=".xse-ui-retired-", dir=root))
    os.rmdir(retired)
    os.rename(state, retired)
    sync_dir(root)
    shutil.rmtree(retired)
    return True


def apply(root, outputs, patches, recipe_sha256):
    state = state_dir(root)
    if state.exists():
        raise ValueError("managed overlay already exists; use --status or --rollback")
    validate_paths(outputs)
    records, backups = {}, {}
    for i, rel in enumerate(ordered_paths(outputs)):
        path = safe_path(root, rel)
        before = snapshot(path)
        if (rel in originals_for(outputs)) != (before is not None):
            raise ValueError(f"expected original or absent generated file: {rel}")
        if before is not None:
            if not valid_meta(before):
                raise ValueError(f'invalid original metadata: {rel}')
            backups[i] = path.read_bytes()
            if digest(backups[i]) != before["sha256"]:
                raise ValueError(f"original changed during preflight: {rel}")
        data = outputs[rel].encode("utf-8")
        after = dict(before) if before else {"mode": 0o644, "uid": os.geteuid(), "gid": os.getegid()}
        after["sha256"] = digest(data)
        if before == after:
            raise ValueError(f"overlay did not change required output: {rel}")
        records[rel] = {"before": before, "after": after}
    journal = {"schema": 1, "profile": "rc2-full", "patches": patches,
               "recipe_sha256": recipe_sha256, "files": records}
    stage = Path(tempfile.mkdtemp(prefix=".xse-ui-prepare-", dir=root))
    private = {"mode": 0o600, "uid": os.geteuid(), "gid": os.getegid()}
    try:
        for i, data in backups.items():
            atomic_write(stage / f"before-{i}", data, private)
        atomic_write(stage / "journal.json", (json.dumps(journal, sort_keys=True, indent=2) + "\n").encode(), private)
        sync_dir(stage)
        os.rename(stage, state)
        sync_dir(root)
    finally:
        if stage.exists():
            shutil.rmtree(stage)
    try:
        for rel in ordered_paths(outputs):
            path = safe_path(root, rel)
            rec = records[rel]
            if snapshot(path) != rec["before"]:
                raise ValueError(f"workspace changed during apply: {rel}")
            atomic_write(path, outputs[rel].encode("utf-8"), rec["after"])
        if any(v != "after" for v in inspect(root, journal).values()):
            raise ValueError("overlay verification failed")
        atomic_write(state / "committed", b"committed\n", private)
    except Exception as exc:
        try:
            rollback(root)
        except Exception as recovery:
            raise RuntimeError(f"apply failed: {exc}; journal retained for recovery: {recovery}") from exc
        raise RuntimeError(f"apply failed and changes rolled back: {exc}") from exc
    return journal
