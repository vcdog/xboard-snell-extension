#!/usr/bin/env bash
# Deliberate 18-second Xboard_test outage. Never run as a scheduled job.
set -euo pipefail
test "${1:-}" = --inject-test-503-once
test "$PWD" = /acdata/dba_tools/Xboard/Xboard_test
svc=xboard_test-xboard-1
test "$(docker inspect "$svc" -f '{{index .Config.Labels "com.docker.compose.project"}}')" = xboard_test
test "$(docker inspect "$svc" -f '{{index .Config.Labels "com.docker.compose.project.working_dir"}}')" = "$PWD"
test "$(docker inspect "$svc" -f '{{.Config.Image}}')" = local/xboard-test-snell-uat:p102-7b5d0a3
# Refuse a shared or persistent maintenance directory.
docker inspect "$svc" -f '{{json .Mounts}}' | python3 -c 'import json,sys;assert not any(("/www/storage/framework/down/").startswith(m["Destination"].rstrip("/")+"/") for m in json.load(sys.stdin))'
marker=$(openssl rand -hex 16)
dir=$(dirname "$0")
docker exec "$svc" test ! -e /www/storage/framework/down
# Independent expiry even if the calling process is lost.
docker exec -d -e XSE_TEST_FAULT_MARKER="$marker" "$svc" php -r '
sleep(28);
$p="/www/storage/framework/down";
if(is_file($p)){
 $v=json_decode(file_get_contents($p),true);
 if(($v["xse_marker"]??null)===getenv("XSE_TEST_FAULT_MARKER"))unlink($p);
}'
docker exec -i -e XSE_TEST_LEASE_FAULT=scope4-503 -e XSE_TEST_FAULT_MARKER="$marker" "$svc" php < "$dir/lease-fault.php" &
job=$!
sleep 4
curl -sS --max-time 5 -o /dev/null -D - -H 'Accept: application/json' -X POST https://cloud-test.ijeko.com/api/v2/server/snell/native/inventory | grep -iE '^(HTTP/|retry-after:)' || true
wait "$job"
docker exec "$svc" test ! -e /www/storage/framework/down
