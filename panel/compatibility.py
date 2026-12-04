"""Read-only, version-pinned Xboard compatibility checks.

Git blob IDs are calculated from raw bytes, not from mtime or a mutable tag.
This module never installs migrations, starts services or contacts the network.
"""
import hashlib
import importlib.util
import json
import pathlib
import re
import subprocess

BASE = pathlib.Path(__file__).resolve().parent
ADAPTERS = BASE / "adapters" / "xboard"
HEX40 = re.compile(r"[a-f0-9]{40}")
MODULE = re.compile(r"[a-z][a-z0-9_]*")

def registry():
    data = json.loads((ADAPTERS / "versions.json").read_text(encoding="utf-8"))
    if data.get("schema") != 1 or data.get("default_commit") not in data.get("versions", {}):
        raise ValueError("invalid compatibility registry")
    return data

def git(root, *args):
    try:
        p = subprocess.run(["git", "-C", str(root), *args], capture_output=True, text=True)
    except FileNotFoundError:
        return None
    if p.returncode:
        return None
    return p.stdout.strip()

def safe_destination(root, relative):
    p = pathlib.PurePosixPath(relative)
    if not p.parts or p.is_absolute() or ".." in p.parts or "." in p.parts or "\\" in relative:
        raise ValueError("unsafe compatibility path")
    f = root.joinpath(*p.parts)
    current = root
    for part in p.parts:
        current = current / part
        if current.is_symlink():
            raise ValueError(f"symlink not permitted: {relative}")
    return f

def safe_file(root, relative):
    f = safe_destination(root, relative)
    if not f.is_file():
        raise ValueError(f"required file missing: {relative}")
    return f

def blob_id(data):
    return hashlib.sha1(f"blob {len(data)}\0".encode("ascii") + data).hexdigest()

def verify_blobs(root, expected, label):
    if not isinstance(expected, dict) or not expected:
        raise ValueError(f"{label}: missing fingerprints")
    for relative, sha in sorted(expected.items()):
        if not isinstance(sha, str) or not HEX40.fullmatch(sha):
            raise ValueError(f"{label}: invalid fingerprint for {relative}")
        actual = blob_id(safe_file(root, relative).read_bytes())
        if actual != sha:
            raise ValueError(f"{label}: fingerprint mismatch: {relative}")
    return len(expected)

def select(root, requested=None, allow_non_git=False, require_admin=False):
    root = root.resolve()
    data = registry()
    top = git(root, "rev-parse", "--show-toplevel")
    actual = git(root, "rev-parse", "HEAD") if top and pathlib.Path(top).resolve() == root else None
    if not actual and ((root/".git").exists() or (root/".git").is_symlink()):
        raise ValueError("checkout identity unreadable; refusing non-git fallback")
    if actual:
        if requested is not None and requested != actual:
            raise ValueError("requested upstream commit differs from checkout")
        commit = actual
        identity = "git"
    else:
        if not allow_non_git or not requested:
            raise ValueError("non-git source requires --allow-non-git and explicit --upstream-commit")
        commit = requested
        identity = "verified_files"
        require_admin = True
    if not HEX40.fullmatch(commit or "") or commit not in data["versions"]:
        raise ValueError("unsupported upstream commit; add and test an explicit adapter")
    entry = data["versions"][commit]
    if entry.get("adapter") != commit:
        raise ValueError("adapter identity mismatch")
    backend = entry["backend_blobs"]
    if not set(entry["patch_files"]).issubset(backend):
        raise ValueError("patch files missing from backend fingerprint registry")
    backend_count = verify_blobs(root, backend, "backend")
    # A source export must not introduce extra automatically executed migrations.
    # Existing extension migrations are installed only after clean preflight.
    migrations = root / "database/migrations"
    if any(p.is_symlink() for p in (root/"database", migrations)):
        raise ValueError("symlinked migrations are not supported")
    expected_migrations = {p for p in backend if p.startswith("database/migrations/")}
    actual_migrations = {p.relative_to(root).as_posix() for p in migrations.rglob("*.php") if p.is_file()}
    if actual_migrations != expected_migrations:
        raise ValueError("native migration inventory mismatch")
    admin_root = root / "public/assets/admin"
    if any(p.is_symlink() for p in (root/"public", root/"public/assets", admin_root)):
        raise ValueError("symlinked admin assets are not supported")
    admin_commit = entry["admin_commit"]
    if not HEX40.fullmatch(admin_commit or ""):
        raise ValueError("invalid admin distribution commit")
    if actual:
        expected_link = f"160000 commit {admin_commit}\tpublic/assets/admin"
        if git(root, "ls-tree", "HEAD", "--", "public/assets/admin") != expected_link:
            raise ValueError("admin distribution gitlink mismatch")
    present = admin_root.is_dir() and any(p.name != ".git" for p in admin_root.iterdir())
    if present or require_admin:
        admin_count = verify_blobs(admin_root, entry["admin_blobs"], "admin distribution")
        # admin.blade.php loads every locale JS in addition to manifest entries.
        # Reject unregistered extra executable assets; ignore submodule .git.
        actual_files = {p.relative_to(admin_root).as_posix() for p in admin_root.rglob("*")
                        if p.is_file() and p.relative_to(admin_root).parts[0] != ".git"}
        if actual_files != set(entry["admin_blobs"]):
            raise ValueError("admin distribution contains unregistered files")
        asset_status = "verified"
    else:
        admin_count = 0
        asset_status = "not_materialized"
    return entry, {
        "upstream_commit": commit, "identity": identity,
        "backend_files_verified": backend_count, "admin_commit": admin_commit,
        "admin_assets": asset_status, "admin_files_verified": admin_count,
        "adapter_status": entry["status"],
        "native_frontend_integration": entry["native_frontend_integration"],
        "registered_production_ready": entry["production_ready"],
        "production_ready": False,
    }

def run_modules(entry, patch):
    path = ADAPTERS / entry["adapter"]
    seen = set()
    def checked_patch(relative, edits):
        if relative not in entry["patch_files"] or relative in seen:
            raise ValueError(f"unregistered or repeated patch: {relative}")
        seen.add(relative)
        patch(relative, edits)
    for name in entry["modules"]:
        if not MODULE.fullmatch(name):
            raise ValueError("invalid adapter module")
        source = safe_file(path, name + ".py")
        spec = importlib.util.spec_from_file_location("xse_adapter_" + name, source)
        module = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(module)
        module.apply(checked_patch)
    if seen != set(entry["patch_files"]):
        raise ValueError("adapter did not cover every registered patch")
