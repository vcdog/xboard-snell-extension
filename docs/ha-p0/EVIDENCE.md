# 2026-12-29 本地隔离验证证据

新一轮双端复测见 [本地验收增补](LOCAL_UAT.md)。下列文件位于工作区同级 xse-uat，日志只摘录测试断言。SHA256 针对本次原始文件，重新执行的时长、随机输入和摘要会变化。计数包括子测试，不作独立 UAT 通过数。

## 开发构建（非发布包）

- quality-go/ha-final-node  84d0ac2504f8ec4eead12c81571901d9998f0f9a62f7d399e518f72362af4680
- quality-go/ha-final-cli  493f8efc7a332a2ee056ef5b9ffb46cff1d1355ee754ec4cd8fe3cff9c3c923c
- quality-go/go.mod  326d21d8f6e88cf52df05ae8d4404cac1ca9fe43941e70b930331d43ad233a3e

## 日志与校验

php-final 每行是套件名、退出码、PASS 行数。units-final 的跳过项中，独立 wire 和长测试另有记录，旧 ENOSPC 专用用例未运行。新增存储用例使用独立小型 tmpfs。scale 在五节点测试参数化后重跑 5/16。

### ha-original.log

SHA256 99f236437ea69f7e1c46cf0080a448c5dea60a82981b7dc9712818cdf62c17e5

~~~text
4 packages, non-verbose baseline
run go ./internal/snell
PASS
run go ./cmd/xboard-node-snell
PASS
run go ./internal/snellctl
PASS
run go ./internal/kernel/singbox
PASS
~~~

### ha-units-final.log

SHA256 86c82d1385d5130dc63fe377bb9d6411ca2573cbd6d777873764a9be71576145

~~~text
PASS markers 155
run go ./internal/snell
--- SKIP: TestM53ActualENOSPC (0.00s)
--- PASS: TestHARebootTransitionResume (0.00s)
--- PASS: TestHAUnsafeStates (0.00s)
--- PASS: TestHAFinalPendingAndCapacity (0.01s)
--- PASS: TestHAArchiveFailurePreservesOld (0.00s)
--- PASS: TestHALegacyReviewedTransition (0.00s)
--- PASS: TestHAMissingCheckpointCannotBecomeFresh (0.00s)
--- PASS: TestHAClockRollbackAndLegacyFence (0.00s)
--- PASS: TestHAStorageFaults (0.02s)
--- PASS: TestHAMachineLeaseNegotiation (0.08s)
--- PASS: TestHAOldPanelNoGrace (0.00s)
PASS
run go ./cmd/xboard-node-snell
--- SKIP: TestM6PrivateIngressWire (0.00s)
--- SKIP: TestM6RealLaravelManagedNode (0.00s)
--- SKIP: TestM6RealLaravelMachineSupervisor16Nodes (0.00s)
--- SKIP: TestM6RealLaravelMachineRecoveryReplay (0.00s)
--- SKIP: TestM6MachineSupervisorWire (0.00s)
--- SKIP: TestMachineSettlementIsolationWire (0.00s)
--- SKIP: TestHAOutageWire (0.00s)
--- SKIP: TestHAFiveNodeWire (0.00s)
--- PASS: TestHARecoveryFencingAndScope (0.00s)
--- PASS: TestHAControlSocketGuard (0.00s)
--- PASS: TestHAOnlineReplaySerializesAndChecksPeer (0.01s)
--- SKIP: TestR5RealLaravelMachineTransport (0.00s)
--- SKIP: TestM6ExecutableWireAndSettlement (0.00s)
PASS
run go ./internal/snellctl
PASS
~~~

### ha-overlay.log

SHA256 14c68c3180812b6659b8127c9e28e1b0da2a2e86b9a2afa54310bfb78a07dfb7

~~~text
=== RUN   TestHAFaultOverlay
=== RUN   TestHAFaultOverlay/file_sync-1-kill=false
=== RUN   TestHAFaultOverlay/file_sync-2-kill=false
=== RUN   TestHAFaultOverlay/rename-1-kill=false
=== RUN   TestHAFaultOverlay/rename-2-kill=false
=== RUN   TestHAFaultOverlay/directory_sync-1-kill=false
=== RUN   TestHAFaultOverlay/directory_sync-2-kill=false
=== RUN   TestHAFaultOverlay/file_sync-1-kill=true
=== RUN   TestHAFaultOverlay/file_sync-2-kill=true
=== RUN   TestHAFaultOverlay/rename-1-kill=true
=== RUN   TestHAFaultOverlay/rename-2-kill=true
=== RUN   TestHAFaultOverlay/directory_sync-1-kill=true
=== RUN   TestHAFaultOverlay/directory_sync-2-kill=true
--- PASS: TestHAFaultOverlay (0.05s)
    --- PASS: TestHAFaultOverlay/file_sync-1-kill=false (0.01s)
    --- PASS: TestHAFaultOverlay/file_sync-2-kill=false (0.00s)
    --- PASS: TestHAFaultOverlay/rename-1-kill=false (0.00s)
    --- PASS: TestHAFaultOverlay/rename-2-kill=false (0.00s)
    --- PASS: TestHAFaultOverlay/directory_sync-1-kill=false (0.00s)
    --- PASS: TestHAFaultOverlay/directory_sync-2-kill=false (0.00s)
    --- PASS: TestHAFaultOverlay/file_sync-1-kill=true (0.00s)
    --- PASS: TestHAFaultOverlay/file_sync-2-kill=true (0.00s)
    --- PASS: TestHAFaultOverlay/rename-1-kill=true (0.00s)
    --- PASS: TestHAFaultOverlay/rename-2-kill=true (0.00s)
    --- PASS: TestHAFaultOverlay/directory_sync-1-kill=true (0.00s)
    --- PASS: TestHAFaultOverlay/directory_sync-2-kill=true (0.00s)
PASS
~~~

### ha-fivewire3.log

SHA256 a0ddb0d72653ecf7192cfdedd11d5ff87e37f0c32908fe75323a7eb1d3fc2486

~~~text
run go ./cmd/xboard-node-snell
run go ./cmd/xboard-node-snell
run docker Test(HAFiveNode|M6MachineSupervisor|MachineSettlementIsolation|HAOutage)Wire$
=== RUN   TestM6MachineSupervisorWire
    machine_linux_test.go:287: PASS real two-node supervisor wire, independent settlement, removal and clean stop
--- PASS: TestM6MachineSupervisorWire (30.72s)
=== RUN   TestMachineSettlementIsolationWire
    machine_linux_test.go:261: PASS lost ACK x3, original FIFO replay, uninterrupted sibling, bad receipt quarantine and retained marker
--- PASS: TestMachineSettlementIsolationWire (21.91s)
=== RUN   TestHAOutageWire
    machine_linux_test.go:195: authenticated echo during outage 10
    machine_linux_test.go:195: authenticated echo during outage 30
    machine_linux_test.go:204: both resumed after 1.628570758s
--- PASS: TestHAOutageWire (302.27s)
=== RUN   TestHAFiveNodeWire
    machine_linux_test.go:259: PASS four healthy siblings each served 4 echoes and settled 16/16, historical node excluded
    machine_linux_test.go:261: PASS lost ACK x3, original FIFO replay, uninterrupted sibling, bad receipt quarantine and retained marker
--- PASS: TestHAFiveNodeWire (22.61s)
PASS
~~~

### ha-scale.log

SHA256 cca2ef3f93b22b625baf467adf7bf40ea7d1edaa2ac9c194435376f091feb2a0

~~~text
run go ./cmd/xboard-node-snell
run go ./cmd/xboard-node-snell
run docker Test(HA(Five|Sixteen)Node)Wire$
=== RUN   TestHAFiveNodeWire
    machine_linux_test.go:263: PASS 4 healthy siblings each served 4 echoes and settled 16/16, historical node excluded
    machine_linux_test.go:265: PASS lost ACK x3, original FIFO replay, uninterrupted sibling, bad receipt quarantine and retained marker
--- PASS: TestHAFiveNodeWire (22.79s)
=== RUN   TestHASixteenNodeWire
    machine_linux_test.go:263: PASS 15 healthy siblings each served 4 echoes and settled 16/16, historical node excluded
    machine_linux_test.go:265: PASS lost ACK x3, original FIFO replay, uninterrupted sibling, bad receipt quarantine and retained marker
--- PASS: TestHASixteenNodeWire (25.45s)
PASS
~~~

### ha-net-singbox.log

SHA256 cc87395ba0498cf3bc1c2c1d292db8ebc2a08b78ee188d2c872a00b1fc7c651f

~~~text
PASS markers 108
--- SKIP: TestSnellPreviewM53LaravelHTTPUAT (0.00s)
--- SKIP: TestSnellPreviewM53LaravelMixedWireUAT (0.00s)
--- SKIP: TestSnellPreviewM53LaravelQuotaUAT (0.00s)
--- SKIP: TestSnellPreviewM53LaravelWatchUAT (0.00s)
PASS
~~~

### ha-net-xboard-node-snell.log

SHA256 4512e1b2684d67dc5c517804eb4db4fdd51be24b8a2a96bdc455de913734f6d0

~~~text
=== RUN   TestM6PrivateIngressWire
    ingress_linux_test.go:129: PASS actual private TCP listener, readiness, restricted echo routing, rejection and settlement
--- PASS: TestM6PrivateIngressWire (0.13s)
=== RUN   TestM6ExecutableWireAndSettlement
    main_linux_test.go:146: PASS independent executable, real Snell payload, scoped receipt, state lock and graceful stop
--- PASS: TestM6ExecutableWireAndSettlement (0.13s)
PASS
~~~

### ha-php-final.log

SHA256 963d63f833a2912cc80a93b347e078888fc30e53098d82319cb3f5f295a94c04

~~~text
ha_inventory 0 1
native_receipt 0 8
native_receipt_sqlite 0 1
native_billing_db 0 236
ha_settlement 0 12
~~~

### ha-repro-db.log

SHA256 e1e10de3501faf37502f0386b4c15b1bf5fc8ed70584c1f2ce2319eca90a4141

~~~text
PASS lines 261
PASS HA lost ACK replay exact weighted debit once
PASS HA unique immutable receipt
PASS HA reject changed node without debit
PASS HA reject changed digest without debit
PASS HA fixture rolled back
PASS mysql transactional billing suite
PASS actual database version 11.4.14-MariaDB-ubu2404
~~~
