#!/usr/bin/env python3
"""Discover public upstream revisions. Never patch, build, publish or deploy."""
import argparse
import json
import os
import pathlib
import re
import urllib.error
import urllib.parse
import urllib.request

REPO = "cedar2025/Xboard"
ROOT = pathlib.Path(__file__).resolve().parents[1]
SHA = re.compile(r"[a-f0-9]{40}")

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

def fetch(path, optional=False):
    headers = {"Accept": "application/vnd.github+json", "User-Agent": "xse-upstream-watch",
               "X-GitHub-Api-Version": "2022-11-28"}
    token = os.environ.get("GITHUB_TOKEN")
    if token:
        headers["Authorization"] = "Bearer " + token
    req = urllib.request.Request("https://api.github.com/repos/" + REPO + path, headers=headers)
    try:
        with urllib.request.build_opener(NoRedirect()).open(req, timeout=20) as response:
            payload = response.read(1048577)
            if len(payload) > 1048576:
                raise ValueError("oversized GitHub response")
            return json.loads(payload)
    except urllib.error.HTTPError as exc:
        if optional and exc.code == 404:
            return None
        raise ValueError(f"upstream API returned HTTP {exc.code}") from None

def classify(commit, registry):
    if not isinstance(commit, str) or not SHA.fullmatch(commit):
        raise ValueError("invalid upstream commit")
    entry = registry["versions"].get(commit)
    return {"commit": commit, "adapter_registered": entry is not None,
            "adapter_status": entry["status"] if entry else "unverified",
            "compatibility_tested_by_watch": False,
            "requires_adapter_review": entry is None or not entry.get("production_ready", False)}

def discover(registry, get=fetch):
    if registry.get("schema") != 1 or registry.get("default_commit") not in registry.get("versions", {}):
        raise ValueError("invalid compatibility registry")
    default_branch = get("")["default_branch"]
    if not isinstance(default_branch, str) or not default_branch:
        raise ValueError("invalid upstream default branch")
    head = get("/commits/" + urllib.parse.quote(default_branch, safe=""))
    head_result = {"branch": default_branch, **classify(head["sha"], registry)}
    release = get("/releases/latest", optional=True)
    release_result = None
    if release:
        tag = release["tag_name"]
        if not isinstance(tag, str) or not tag:
            raise ValueError("invalid release tag")
        commit = get("/commits/" + urllib.parse.quote("refs/tags/" + tag, safe=""))
        release_result = {"tag": tag, "published_at": release.get("published_at"),
                          **classify(commit["sha"], registry)}
    return {"status": "discovery_complete", "repository": REPO,
            "registered_default": registry["default_commit"],
            "latest_stable_release": release_result, "default_branch_head": head_result,
            "production_ready": False, "auto_publish": False, "auto_deploy": False}

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--report", type=pathlib.Path, required=True)
    args = parser.parse_args()
    try:
        registry = json.loads((ROOT/"panel/adapters/xboard/versions.json").read_text())
        report = discover(registry)
        code = 0
    except Exception as exc:
        # Do not print request headers, tokens or remote response bodies.
        report = {"status": "discovery_failed", "error_type": type(exc).__name__,
                  "production_ready": False, "auto_publish": False, "auto_deploy": False}
        code = 1
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(report, indent=2))
    return code

if __name__ == "__main__":
    raise SystemExit(main())
