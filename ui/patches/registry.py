#!/usr/bin/env python3
"""Strict, read-only planning and in-memory application of locked UI patches."""
import argparse
import hashlib
import json
import re
from pathlib import Path, PurePosixPath

BASE = Path(__file__).resolve().parent


def load_json(path):
    def unique(pairs):
        result = {}
        for key, value in pairs:
            if key in result:
                raise ValueError(f"duplicate JSON key: {key}")
            result[key] = value
        return result
    return json.loads(path.read_text(encoding="utf-8"), object_pairs_hook=unique)


def relative(value):
    if not isinstance(value, str) or not value or "\\" in value:
        raise ValueError("invalid relative path")
    p = PurePosixPath(value)
    if p.is_absolute() or ".." in p.parts or p.as_posix() != value or value == ".":
        raise ValueError(f"unsafe relative path: {value}")
    return value


def locked_file(root, rel):
    relative(rel)
    p = Path(root)
    for part in PurePosixPath(rel).parts:
        p = p / part
        if p.is_symlink():
            raise ValueError(f"symlink source: {rel}")
    if not p.is_file():
        raise ValueError(f"missing source: {rel}")
    return p


def blob(data):
    return hashlib.sha1(b"blob " + str(len(data)).encode() + b"\0" + data).hexdigest()


class Registry:
    def __init__(self, directory=BASE):
        self.directory = Path(directory)
        lock = load_json(self.directory / "upstream.lock")
        manifest = load_json(self.directory / "manifest.json")
        if lock.get("schema") != 1 or manifest.get("schema") != 1:
            raise ValueError("unsupported patch schema")
        self.lock = lock["blobs"]
        if not isinstance(self.lock, dict) or not self.lock:
            raise ValueError("empty input lock")
        for path, sha in self.lock.items():
            relative(path)
            if not isinstance(sha, str) or not re.fullmatch(r"[0-9a-f]{40}", sha):
                raise ValueError(f"invalid input fingerprint: {path}")
        self.patches = {}
        self.operations = {}
        self.fragments = {}
        for patch in manifest["patches"]:
            pid, name, deps = patch["id"], patch["name"], patch["requires"]
            if not isinstance(pid, str) or not re.fullmatch(r"[0-9]{3}", pid) or pid in self.patches:
                raise ValueError(f"invalid/duplicate patch id: {pid}")
            if not isinstance(name, str) or not re.fullmatch(r"[a-z][a-z0-9-]*", name):
                raise ValueError(f"invalid patch name: {pid}")
            if not isinstance(deps, list) or any(not isinstance(d, str) for d in deps) or len(set(deps)) != len(deps):
                raise ValueError(f"invalid dependencies: {pid}")
            if patch["state"] not in ("active", "planned"):
                raise ValueError(f"invalid patch state: {pid}")
            self.patches[pid] = patch
            if patch["state"] == "active":
                expected = f"{pid}-{name}/patch.json"
                if patch.get("file") != expected:
                    raise ValueError(f"invalid patch file: {pid}")
                module = load_json(locked_file(self.directory, expected))
                if module.get("id") != pid or not isinstance(module.get("operations"), list):
                    raise ValueError(f"invalid operations: {pid}")
                fragments = module.get("fragments", [])
                if not isinstance(fragments, list) or any(not isinstance(f, str) or not re.fullmatch(r"[a-z][a-z0-9-]*\.(?:js|html|css)", f) for f in fragments) or len(set(fragments)) != len(fragments):
                    raise ValueError(f"invalid fragments: {pid}")
                if not module["operations"] and not fragments:
                    raise ValueError(f"empty patch: {pid}")
                self.fragments[pid] = {}
                for fragment in fragments:
                    self.fragments[pid][fragment] = locked_file(self.directory, f"{pid}-{name}/{fragment}").read_text(encoding="utf-8")
                seen = set()
                for op in module["operations"]:
                    common = {"target", "label", "anchor"}
                    if not isinstance(op, dict) or set(op) not in (common | {"after"}, common | {"replace"}) or any(not isinstance(op[k], str) or not op[k] for k in common):
                        raise ValueError(f"invalid operation: {pid}")
                    if "after" in op and (not isinstance(op["after"], str) or not op["after"] or op["anchor"] in op["after"]):
                        raise ValueError(f"invalid insertion: {pid}")
                    if "replace" in op and (not isinstance(op["replace"], str) or op["anchor"] == op["replace"]):
                        raise ValueError(f"invalid replacement: {pid}")
                    if op["target"] not in self.lock:
                        raise ValueError(f"unlocked target: {op['target']}")
                    key = (op["target"], op["anchor"])
                    if key in seen:
                        raise ValueError(f"duplicate anchor: {pid}")
                    seen.add(key)
                self.operations[pid] = module["operations"]
            elif "file" in patch:
                raise ValueError(f"planned patch cannot load operations: {pid}")
        # Validate the entire graph, including planned entries.
        self._order(sorted(self.patches), allow_planned=True)
        self.plan()

    def _order(self, selected, allow_planned=False):
        visiting, done, result = set(), set(), []

        def visit(pid):
            if pid in visiting:
                raise ValueError(f"dependency cycle: {pid}")
            if pid in done:
                return
            if pid not in self.patches:
                raise ValueError(f"unknown patch: {pid}")
            patch = self.patches[pid]
            if not allow_planned and patch["state"] != "active":
                raise ValueError(f"patch not active: {pid}")
            visiting.add(pid)
            for dep in sorted(patch["requires"]):
                visit(dep)
            visiting.remove(pid)
            done.add(pid)
            result.append(pid)
        for pid in sorted(selected):
            visit(pid)
        return result

    def plan(self, selected=None):
        if selected is None:
            selected = [pid for pid, p in self.patches.items() if p["state"] == "active"]
        return self._order(selected)

    def fragment(self, pid, name):
        if pid not in self.plan() or name not in self.fragments.get(pid, {}):
            raise ValueError(f"undeclared active fragment: {pid}/{name}")
        return self.fragments[pid][name]

    def verify_selection(self, inputs, selected=None):
        order = self.plan(selected)
        result = self.transform(inputs, order)
        return {"mode": "read-only-validation", "patches": order,
                "changed_targets": {rel: hashlib.sha256(result[rel].encode("utf-8")).hexdigest()
                                    for rel in sorted(self.lock) if result[rel] != inputs[rel]},
                "fragments": {pid: {name: hashlib.sha256(content.encode("utf-8")).hexdigest()
                                    for name, content in sorted(self.fragments[pid].items())}
                              for pid in order},
                "note": "Anchor and fragment validation only; not a standalone runnable overlay."}

    def read_inputs(self, root):
        result = {}
        for rel, expected in self.lock.items():
            data = locked_file(root, rel).read_bytes()
            if blob(data) != expected:
                raise ValueError(f"RC1 fingerprint mismatch: {rel}")
            result[rel] = data.decode("utf-8")
        return result

    def transform(self, inputs, selected=None):
        # All source bytes are verified before any patch is applied.
        for rel, expected in self.lock.items():
            if rel not in inputs or blob(inputs[rel].encode("utf-8")) != expected:
                raise ValueError(f"RC1 fingerprint mismatch: {rel}")
        result = dict(inputs)
        for pid in self.plan(selected):
            for op in self.operations[pid]:
                path, anchor = op["target"], op["anchor"]
                source = result[path]
                count = source.count(anchor)
                if count != 1 or ("after" in op and op["after"] in source):
                    raise ValueError(f"{pid}/{op['label']}: expected one unused anchor, found {count}")
                replacement = anchor + op["after"] if "after" in op else op["replace"]
                result[path] = source.replace(anchor, replacement, 1)
        return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    action = parser.add_mutually_exclusive_group(required=True)
    action.add_argument("--list", action="store_true")
    action.add_argument("--plan", nargs="*", metavar="ID")
    action.add_argument("--check", type=Path, metavar="RC1_ROOT")
    parser.add_argument("--patch", action="append", metavar="ID", help="select patch and dependencies for --check")
    args = parser.parse_args()
    if args.patch and args.check is None:
        parser.error("--patch requires --check")
    registry = Registry()
    if args.list:
        for pid, patch in sorted(registry.patches.items()):
            print(pid, patch["name"], patch["state"])
    elif args.plan is not None:
        print(" ".join(registry.plan(args.plan or None)))
    else:
        inputs = registry.read_inputs(args.check)
        if args.patch:
            print(json.dumps(registry.verify_selection(inputs, args.patch), ensure_ascii=False, indent=2))
        else:
            registry.transform(inputs)
            print("PASS locked inputs and anchors; active:", " ".join(registry.plan()))


if __name__ == "__main__":
    main()
