#!/usr/bin/env bash
# Offline builder only. Never deploy, start application services, or publish.
set -euo pipefail
[[ $# == 3 ]] || { echo 'usage: build-rc2-candidate.sh SOURCE LOCK OUTPUT' >&2; exit 2; }
source_dir=$(realpath "$1")
lock=$(realpath "$2")
out=$(realpath -m "$3")
[[ ! -e "$out" ]] || { echo 'output already exists; refusing overwrite' >&2; exit 1; }
source_sha=$(jq -er '.source_commit | select(test("^[0-9a-f]{40}$"))' "$lock")
panel_sha=$(jq -er '.rc1_panel_commit | select(test("^[0-9a-f]{40}$"))' "$lock")
candidate=$(jq -er '.candidate | select(test("^m6\\.9-uat-r5-rc2-(ui1|actions1)-[0-9a-f]{7}$"))' "$lock")
# Candidates are built for the architecture recorded in the lock.  Keep the
# allow-list explicit so a malformed lock can never silently select the host
# architecture (or an unsupported multi-platform value).
platform=$(jq -er '.platform | select(. == "linux/amd64" or . == "linux/arm64")' "$lock")
platform_slug=${platform//\//-}
upstream=$(jq -er '.upstream.image | select(. == "ghcr.io/cedar2025/xboard:e68fec5")' "$lock")
profile=$(jq -er '.profile' "$lock")
backend=false
dockerfile=Dockerfile.rc2-ui
if [[ "$profile" == xboard-test-rc2-node-actions ]]; then
  backend=true; dockerfile=Dockerfile.rc2-actions
  [[ "$candidate" == "m6.9-uat-r5-rc2-actions1-${source_sha:0:7}" ]]
else
  [[ "$profile" == xboard-test-rc2-ui-only && "$candidate" == "m6.9-uat-r5-rc2-ui1-${source_sha:0:7}" ]]
fi
[[ $(git -C "$source_dir" rev-parse HEAD) == "$source_sha" ]]
if [[ "$backend" == false ]]; then
  git -C "$source_dir" diff --exit-code "$panel_sha" "$source_sha" -- panel deploy/xboard-test/Dockerfile
else
  python3 "$source_dir/deploy/xboard-test/verify-backend-source.py" "$source_dir" "$panel_sha" "$source_sha"
fi
jq -e '.production_ready == false and .live_uat_verified == false and (.patches | length == 13)' "$lock" >/dev/null
work=$(mktemp -d)
cid=''
cleanup() {
  if [[ -n "$cid" ]]; then docker rm -v "$cid" >/dev/null || true; fi
  rm -rf "$work"
}
trap cleanup EXIT
# Use only tracked files from the accepted source (no checkout metadata, credentials or operator config).
git -C "$source_dir" archive "$source_sha" panel ui deploy/xboard-test | tar -x -C "$work"
docker pull --platform "$platform" "$upstream"
base_digest=$(docker image inspect "$upstream" --format '{{range .RepoDigests}}{{println .}}{{end}}' | grep -E '^ghcr\.io/cedar2025/xboard@sha256:[0-9a-f]{64}$' | head -n 1)
[[ "$base_digest" =~ @sha256:[0-9a-f]{64}$ ]]
rc1="local/xboard-test-snell-build:rc1-${panel_sha:0:7}"
image="local/xboard-test-snell-uat:$candidate"
mkdir "$work/rc1"
git -C "$source_dir" archive "$panel_sha" panel deploy/xboard-test/Dockerfile | tar -x -C "$work/rc1"
docker build --platform "$platform" -f "$work/rc1/deploy/xboard-test/Dockerfile" \
  --build-arg "XBOARD_BASE=$base_digest" --build-arg "XSE_REVISION=$panel_sha" \
  --build-arg "XBOARD_UPSTREAM_COMMIT=$(jq -er .upstream.xboard "$lock")" \
  -t "$rc1" "$work/rc1"
docker build --platform "$platform" -f "$work/deploy/xboard-test/$dockerfile" \
  --build-arg "XSE_RC1_IMAGE=$rc1" --build-arg "XSE_UI_REVISION=$source_sha" \
  -t "$image" "$work"
[[ $(docker image inspect "$image" --format '{{index .Config.Labels "io.ijeko.xse.ui-revision"}}') == "$source_sha" ]]
[[ $(docker image inspect "$image" --format '{{index .Config.Labels "io.ijeko.xse.revision"}}') == "$panel_sha" ]]
[[ $(docker image inspect "$image" --format '{{.Os}}/{{.Architecture}}') == "$platform" ]]
image_id=$(docker image inspect "$image" --format '{{.Id}}')
rc1_id=$(docker image inspect "$rc1" --format '{{.Id}}')
# Inspect the finished filesystem without running an application container.
cid=$(docker create --network none --entrypoint /bin/true "$image")
docker cp "$cid:/www/.xse-rc2-ui/journal.json" "$work/journal.json"
python3 - "$work/journal.json" "$lock" "$cid" "$work" <<'PY'
import hashlib, json, pathlib, re, subprocess, sys
journal, lock = (json.loads(pathlib.Path(p).read_text()) for p in sys.argv[1:3])
assert journal['schema'] == 1 and journal['profile'] == 'rc2-full'
assert journal['patches'] == lock['patches']
assert re.fullmatch('[0-9a-f]{64}', journal['recipe_sha256'])
assert len(journal['files']) == 7
for i, (rel, record) in enumerate(journal['files'].items()):
    path = pathlib.PurePosixPath(rel)
    assert not path.is_absolute() and '..' not in path.parts
    dst = pathlib.Path(sys.argv[4]) / ('output-%d' % i)
    subprocess.run(['docker','cp',sys.argv[3]+':/www/'+rel,str(dst)],check=True,stdout=subprocess.DEVNULL)
    assert hashlib.sha256(dst.read_bytes()).hexdigest() == record['after']['sha256'], rel
print('PASS: all 13 patches and 7 generated/modified files verified in image')
PY
if [[ "$backend" == true ]]; then
  [[ $(docker image inspect "$image" --format '{{index .Config.Labels "io.ijeko.xse.node-actions-revision"}}') == "$source_sha" ]]
  docker cp "$cid:/www/.xse-rc2-node-actions/journal.json" "$work/backend-journal.json"
  python3 "$source_dir/deploy/xboard-test/verify-backend-image.py" "$work/backend-journal.json" "$source_sha" "$cid" "$work"
fi
docker rm -v "$cid" >/dev/null
cid=''
mkdir "$out"
cp "$lock" "$out/rc2-candidate.lock.json"
cp "$work/journal.json" "$out/overlay-journal.json"
if [[ "$backend" == true ]]; then cp "$work/backend-journal.json" "$out/backend-overlay-journal.json"; fi
# Keep existing Compose feature gate default-off; only substitute exact unique image tag.
python3 - "$work/deploy/xboard-test/compose.rc2-ui.yaml" "$out/compose.rc2-candidate.yaml" "$image" <<'PY'
from pathlib import Path
import sys
src = Path(sys.argv[1]).read_text()
old = 'local/xboard-test-snell-uat:m6.9-uat-r5-rc2-ui1'
assert src.count(old) == 1
Path(sys.argv[2]).write_text(src.replace(old, sys.argv[3]))
PY
archive="$out/xboard-test-rc2-${platform_slug}.tar.gz"
docker save "$image" | gzip -n -1 > "$archive"
gzip -t "$archive"
# Exercise loading the actual archive in the isolated runner; no service starts.
docker image rm "$image" >/dev/null
docker load -i "$archive"
[[ $(docker image inspect "$image" --format '{{.Id}}') == "$image_id" ]]
archive_sha=$(sha256sum "$archive" | cut -d' ' -f1)
jq -n --slurpfile lock "$lock" --slurpfile journal "$work/journal.json" \
  --arg image "$image" --arg image_id "$image_id" --arg rc1_id "$rc1_id" \
  --arg base_digest "$base_digest" --arg archive_sha "$archive_sha" \
  --arg build_revision "${GITHUB_SHA:-unknown}" --arg run_id "${GITHUB_RUN_ID:-unknown}" \
  '{schema:1,profile:$lock[0].profile,source_commit:$lock[0].source_commit,rc1_panel_commit:$lock[0].rc1_panel_commit,ci:$lock[0].ci,platform:$lock[0].platform,node:$lock[0].node,image:$image,image_id:$image_id,reconstructed_rc1_image_id:$rc1_id,upstream_image_digest:$base_digest,recipe_sha256:$journal[0].recipe_sha256,patches:$journal[0].patches,archive_sha256:$archive_sha,build_revision:$build_revision,run_id:$run_id,offline_image_verified:true,actual_uat_base_verified:false,live_uat_verified:false,production_ready:false}' > "$out/candidate-evidence.json"
if [[ "$backend" == true ]]; then
  jq --slurpfile backend "$work/backend-journal.json" '. + {backend: {profile:$backend[0].profile,source_revision:$backend[0].source_revision,recipe_sha256:$backend[0].recipe_sha256,file_count:($backend[0].files|length)}}' "$out/candidate-evidence.json" > "$work/evidence.json"
  cp "$work/evidence.json" "$out/candidate-evidence.json"
fi
(
  cd "$out"
  sha256sum "$(basename "$archive")" rc2-candidate.lock.json overlay-journal.json compose.rc2-candidate.yaml candidate-evidence.json > SHA256SUMS.txt
  if [[ "$backend" == true ]]; then sha256sum backend-overlay-journal.json >> SHA256SUMS.txt; fi
  sha256sum -c SHA256SUMS.txt
)
echo "PASS: offline image archive loaded and verified; actual UAT host NOT verified"
