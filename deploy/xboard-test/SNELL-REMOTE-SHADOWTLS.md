# Managed Shadow-TLS v3 on Xboard_test

The managed inbound keeps one public Snell port. The kernel passes the authenticated Shadow-TLS stream directly into Snell. The outer password belongs to the transport. Only the inner per-user PSK identifies the billing grant.

## Rollout

1. Deploy the panel with `XSE_NATIVE_SHADOWTLS_NETWORK=true` and the existing managed network and billing settings. Keep the normal HTTPS snapshot, readiness and billing APIs enabled.
2. Pair the preview Node build with the core that accepts `shadowtls_preview.handshake_server`. Configure the Machine's `network_shadowtls` object with `handshake_port` 443 and `sni` set to the approved public TLS 1.3 hostname. This is a Machine-wide policy. Plain Snell nodes may share that Machine. UDP must be disabled.
3. Check the Machine inventory. A successful authenticated inventory reports the remote hostname for 180 seconds. The editor fills the read-only values from that report. The server rejects remote proposals with stale or mismatched inventory. Ports 1024–65535 still select the existing local TLS backend. Lab mode never accepts 443.
4. On a V5 or V6 node with HTTP obfuscation disabled, edit Shadow-TLS separately from metadata and rates. For used nodes, confirm the pause of all Snell children on this Machine. Wait for the real drain proof and audit, then verify fresh network readiness and explicitly restore publication. Refresh client subscriptions after switching.
5. Verify distinct test users, different Snell PSKs, a separate outer password, certificate validation, receipts and final user counters. Never paste a subscription or runtime secret into logs.

## Rollback

Cancel any unfinished operation. If the change was applied, keep the new Node and panel running while disabling Shadow-TLS through the same maintenance flow. Confirm readiness and restore prior publication before removing the Machine policy or reverting the binaries. Never roll back billing data.
