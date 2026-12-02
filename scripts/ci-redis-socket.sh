#!/usr/bin/env bash
# Disposable GitHub-hosted runner only; use the actual deployed Xboard image
# without executing its entrypoint or any panel services.
set -euo pipefail
[[ "${GITHUB_ACTIONS:-}" == "true" && -n "${RUNNER_TEMP:-}" && -n "${GITHUB_ENV:-}" ]]
umask 077
dir="$RUNNER_TEMP/xse-redis-socket-ci"
mkdir -m 700 "$dir"
image=ghcr.io/cedar2025/xboard:e68fec5
name=xse-redis-socket-ci
docker pull "$image"
docker run -d --name "$name" --network none --user "$(id -u):$(id -g)" \
  -v "$dir:/data" --entrypoint /usr/local/bin/redis-server "$image" \
  --dir /data --port 0 --unixsocket /data/redis.sock --unixsocketperm 700 \
  --save "" --appendonly no
for ((i=0;i<60;i++)); do
  if [[ -S "$dir/redis.sock" ]] && docker exec "$name" redis-cli -s /data/redis.sock PING | grep -qx PONG; then
    break
  fi
  sleep 1
done
[[ -S "$dir/redis.sock" ]]
info=$(docker exec "$name" redis-cli -s /data/redis.sock INFO server | tr -d '\r')
grep -qx 'redis_version:8.10.3' <<< "$info"
grep -qx 'tcp_port:0' <<< "$info"
printf 'PASS Xboard embedded Redis 8.10.3 Unix socket, no TCP port\n'
{
  printf 'XSE_CI_REDIS_SOCKET=%s\n' "$dir/redis.sock"
  printf 'REDIS_HOST=%s\n' "$dir/redis.sock"
  printf 'REDIS_PORT=0\n'
  printf 'XSE_CI_REDIS_EXPECTED=8.10.3\n'
} >> "$GITHUB_ENV"
