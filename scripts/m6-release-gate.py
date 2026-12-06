#!/usr/bin/env python3
"""Read-only M6 candidate integrity gate; trust a reviewed lock file.
No network, installation, runtime action or production certification.
"""
import argparse
import hashlib
import json
import pathlib
import re
import stat
import sys
import zipfile

PAYLOAD = {"xboard-node-snell", "install.sh", "xbctl-snell",
           "xboard-node-snell.service", "snell-m6-executable.md"}
RUNS = {"node", "panel_build", "panel_matrix", "panel_http"}
MAX_ARCHIVE = 128 * 1024 * 1024
MAX_UNPACKED = 256 * 1024 * 1024
ARCHITECTURES = {"linux-amd64": 62, "linux-arm64": 183}


def need(condition, message):
    if not condition:
        raise ValueError(message)


def sha256(stream):
    h = hashlib.sha256()
    while chunk := stream.read(1024 * 1024):
        h.update(chunk)
    return h.hexdigest()


def verify_evidence(candidate, panel, node, core, mode,
                    panel_validation=None, upstream=None):
    need(mode == "uat", "production release is disabled for M6 preview")
    for key, supplied in (("panel", panel), ("node", node), ("core", core)):
        need(re.fullmatch(r"[0-9a-f]{40}", supplied) is not None
             and supplied == candidate.get(key), "revision mismatch: " + key)
    architecture = candidate.get("architecture")
    need(architecture in ARCHITECTURES, "unsupported architecture")
    need(candidate.get("production_ready") is False, "unexpected release classification")
    runs = candidate["runs"]
    need(set(runs) == RUNS, "missing or unexpected CI evidence")
    for key in sorted(RUNS):
        run = runs[key]
        need(type(run["id"]) is int and run["id"] > 0
             and run["status"] == "success", "CI not verified: " + key)

    kind = candidate.get("candidate_kind")
    if kind in ("cli", "m69"):
        expected_validation = candidate.get("panel_validation_revision", "")
        need(isinstance(expected_validation, str) and
             re.fullmatch(r"[0-9a-f]{40}", expected_validation) is not None,
             "missing panel validation revision")
        if kind == "m69":
            need(panel_validation == expected_validation,
                 "panel validation revision mismatch")
            need(upstream == candidate.get("upstream")
                 and isinstance(upstream, str)
                 and re.fullmatch(r"[0-9a-f]{40}", upstream) is not None,
                 "upstream Xboard revision mismatch")
            for key in ("implementation_complete", "ci_acceptance_verified"):
                need(candidate.get(key) is True, "M6.9 UAT candidate not accepted: " + key)
            need(candidate.get("live_uat_verified") is False,
                 "candidate manifest must not claim live UAT")
            need(candidate.get("uat_candidate") is True,
                 "candidate is not classified for isolated UAT")
        for key in sorted(RUNS):
            expected = node if key == "node" else expected_validation
            need(runs[key].get("head_sha") == expected,
                 "CI revision mismatch: " + key)
        if kind == "cli":
            for key in ("actual_laravel_cli_verified", "legacy_migration_verified",
                        "native_service_coexistence_verified", "amd64_runtime_verified",
                        "arm64_cross_build_verified"):
                need(candidate.get(key) is True, "CLI acceptance not verified: " + key)

    artifact = candidate["artifact"]
    if kind == "cli":
        need(artifact.get("archive_verified") is True,
             "exact compiled archive was not independently verified")
    if kind == "m69":
        need(artifact.get("download_verified") is True,
             "exact M6.9 Actions artifact download was not verified")
    need(artifact["repository"] == "vcdog/Xboard-Node"
         and artifact["run_id"] == runs["node"]["id"]
         and type(artifact["id"]) is int and artifact["id"] > 0
         and artifact["name"] == f"xboard-node-snell-{architecture}-m6-candidate"
         and re.fullmatch(r"[0-9a-f]{64}", artifact["sha256"]) is not None,
         "artifact provenance mismatch")
    return artifact


def select_candidate(lock, candidate, architecture):
    need(architecture in ARCHITECTURES, "unsupported architecture")
    if candidate == "legacy":
        row = lock["release_candidate"]
        need(row["architecture"] == architecture, "legacy architecture mismatch")
        return row
    if candidate == "cli":
        row = lock["cli_candidate"]
        artifact = row["artifacts"].get(architecture)
        need(artifact is not None, "compiled CLI artifact not verified or unavailable")
        return dict(row, architecture=architecture, artifact=artifact, candidate_kind="cli")
    if candidate == "m69":
        row = lock["m69"]["uat_candidate"]
        artifact = row["artifacts"].get(architecture)
        need(artifact is not None, "M6.9 artifact not verified or unavailable")
        return dict(row, architecture=architecture, artifact=artifact, candidate_kind="m69")
    raise ValueError("unsupported candidate")


def verify_elf_header(header, architecture):
    need(len(header) >= 20 and header[:4] == b"\x7fELF"
         and header[4:6] == b"\x02\x01"
         and int.from_bytes(header[18:20], "little") == ARCHITECTURES[architecture],
         "compiled ELF architecture mismatch")


def verify_archive(path, expected, compiled_architecture=None, extra_payload=()):
    payload = PAYLOAD | set(extra_payload)
    need(path.is_file() and not path.is_symlink(), "archive must be a regular file")
    need(0 < path.stat().st_size <= MAX_ARCHIVE, "archive size out of bounds")
    with path.open("rb") as raw:
        need(sha256(raw) == expected, "archive SHA256 mismatch")
        raw.seek(0)
        with zipfile.ZipFile(raw) as archive:
            entries = archive.infolist()
            names = [entry.filename for entry in entries]
            need(len(names) == len(set(names)) and set(names) == payload | {"SHA256SUMS.txt"},
                 "archive file list mismatch")
            need(sum(entry.file_size for entry in entries) <= MAX_UNPACKED,
                 "unpacked size out of bounds")
            for entry in entries:
                mode = entry.external_attr >> 16
                need(not entry.is_dir() and not entry.flag_bits & 1
                     and stat.S_IFMT(mode) in (0, stat.S_IFREG),
                     "archive contains non-regular or encrypted entries")
            sums = archive.getinfo("SHA256SUMS.txt")
            need(sums.file_size <= 4096, "checksum list too large")
            checks = {}
            for line in archive.read(sums).decode("ascii").splitlines():
                match = re.fullmatch(r"([0-9a-f]{64})  ([A-Za-z0-9_.-]+)", line)
                need(match is not None, "malformed checksum entry")
                digest, name = match.groups()
                need(name in payload and name not in checks, "unexpected checksum entry")
                checks[name] = digest
            need(set(checks) == payload, "incomplete checksum list")
            for name, digest in checks.items():
                with archive.open(name) as stream:
                    need(sha256(stream) == digest, "payload checksum mismatch: " + name)
                if compiled_architecture is not None and name in {"xbctl-snell", "xboard-node-snell"}:
                    with archive.open(name) as stream:
                        verify_elf_header(stream.read(20), compiled_architecture)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--manifest", type=pathlib.Path,
                        default=pathlib.Path(__file__).resolve().parents[1] / "dev2/versions.lock.json")
    parser.add_argument("--panel-sha", required=True)
    parser.add_argument("--node-sha", required=True)
    parser.add_argument("--core-sha", required=True)
    parser.add_argument("--archive", required=True, type=pathlib.Path)
    parser.add_argument("--mode", choices=("uat", "production"), default="uat")
    parser.add_argument("--candidate", choices=("legacy", "cli", "m69"), default="legacy")
    parser.add_argument("--architecture", choices=tuple(ARCHITECTURES), default="linux-amd64")
    parser.add_argument("--panel-validation-sha")
    parser.add_argument("--upstream-sha")
    args = parser.parse_args()
    candidate = select_candidate(json.loads(args.manifest.read_text())["m6"], args.candidate, args.architecture)
    artifact = verify_evidence(candidate, args.panel_sha, args.node_sha, args.core_sha, args.mode,
                               args.panel_validation_sha, args.upstream_sha)
    compiled_arch = args.architecture if args.candidate in ("cli", "m69") else None
    verify_archive(args.archive, artifact["sha256"], compiled_arch)
    print("PASS: pinned CI evidence, exact Actions artifact ZIP, payload checksums and ELF architecture")
    print("UAT candidate only; no runtime, live environment, or production readiness claim.")


if __name__ == "__main__":
    try:
        main()
    except (OSError, ValueError, KeyError, TypeError, RuntimeError, zipfile.BadZipFile) as error:
        print("REFUSED:", error, file=sys.stderr)
        sys.exit(1)
