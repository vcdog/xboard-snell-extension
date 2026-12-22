# Per-node Snell unlink

The associated-node action starts an audited, per-node drain. It stops admission and
subscription publication for that node in the same transaction as the detach request.
The historical Scope, node configuration, traffic counters, billing grants and receipts
remain unchanged. Sibling nodes keep running.

The authenticated supervisor receives a signed listener challenge with require_drained.
A used node needs no supervised child or fault, a free TCP/UDP port, its exact private
child configuration, an exclusive existing accounting lock and a validated same-boot
checkpoint with zero pending reports. Historical blocked-grant denylists are retained.
A never-used draft can prove absence of its node directory through expected_unused.
Neither mode creates an empty checkpoint to replace missing evidence.

Older nodes can stop admission but cannot confirm the drain flag, so unlink remains
pending. Offline nodes, unresolved billing review, failed checkpoints and pending reports
also remain pending. No timeout or administrator force option completes unlink.

A confirmed unlink increments revision, stores the proof digest and releases the endpoint
using an operation-bound detached tombstone. It does not retire or delete the node.
The node remains in node management as unassociated and read-only. Reassociation is a
separate lifecycle operation and is outside this change.

Deploy the updated supervisor first, then the panel and migration 000031. Create only
the new table. Back up the prior binaries and panel files. Roll back the panel only while
xse_native_node_detach is empty. Once requests exist, retain the new guards and resolve
the operation without removing evidence. Migration down refuses a nonempty table.

Regression checks:
- Go Detach and Listener tests in cmd/xboard-node-snell and internal/snell.
- php panel/tests/node_detach_test.php /path/to/patched-Xboard
- ui/rc2/browser.cjs against the locked generated UI.
