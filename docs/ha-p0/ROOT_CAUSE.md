# P0 恢复设计和基线审查

依据需求 v1.0.0。开发前 git ls-remote 与本地 HEAD 相同，两端工作区干净。没有接触生产系统。事故时序来自用户材料，未独立复盘生产日志。

|仓库|分支|基线|
|---|---|---|
|面板|feature/snell-rc2-v45-obfs-uat|d63f920ec91bf1914f20289ab161f298a0c025d1|
|节点|feature/snell-managed-udp-uat|d1daefacfe30e1327ee11e63026f55ee1e140863|

## 两条故障链

1. 日本。internal/snell/accounting_linux.go 的 begin 在 drain 后拒绝不同 boot_id。snell_m53_accounting.go 在 Stop 后做最终采样，但普通模式没有把“停止准入、在途 I/O 已退出、最终采样提交、ACK 已核验”作为可复核证据。空队列和退出码无法证明没有丢失最后一个采样窗口。应保留对旧账本和异常停机的保护。
2. 英国。NativeControlController::inventory 仅返回身份和节点清单，没有独立 Machine 期限。machine_linux.go 的 runMachine 在任意 inventory 错误时停止所有子进程，stopMachineChildren 把退出失败折叠为 unclean_stop。machine_fault_linux.go 只为特定退出码安排有限重试。machine_recovery_linux.go 的离线补报要求全机锁和所有子节点通过预检。面板恢复不会解开其他故障。不能据此推断美国节点故障原因或认定达到 507。
3. 结算。AccountingReporter.save 在同一文件原子更新 totals、pending 和水位，6 个运行槽加 2 个最终槽，8 MiB 文件限制，flock 互斥。drain 发送时释放状态锁，验证 ACK 后才写回。NativeControlController::settle 在事务内调用 NativeBilling::settleLocked，重复请求核对 scope、node、report、digest，隔离回执与 charged 区分，周期冲突另事务留证。NativeLedger 归档保留身份。复用这些路径、NativeQuotaReservation 与 NativeResetBarrier，不新增扣费表，不缩短保留期。

## 工作包与双端契约

- 01 在 writer 锁内用版本化 checkpoint 绑定身份与计费代次，运行前落 dirty，封闭计数入口并等待在途 I/O 后证明 final，清空 FIFO 才可 clean。旧文件归档先于原子替换。脏状态只允许核验和原样补报。严格配额沿用原交接，不扩大自动恢复范围。
- 02 机器凭据认证的 inventory 显式协商短租约，按请求开始时间限制，子节点独立受 snapshot 约束。仅对明确瞬时错误延用原清单到期，拒绝新增准入，认证错误立即撤销。WSS 只提示。
- 03 保留同 ID FIFO。限制磁盘、字节和条数，507 独立慢重试，不能证明 ACK 一致时停止。核对数据库唯一身份和实际扣量两项。
- 04 supervisor 串行管理各节点，持久化隔离、受保护本地命令、单 writer 补报与重新准入分离。全机 marker 继续拦截异常退出。历史节点永不凭补报启动。
- 先 01/03 持久化，再 04 调度，对接 02 的准入边界。运行 watermark、ENOSPC、settle_retry、machine_fault、machine_recovery、native_billing_db、协议套件。UAT-01 至 24 和 41 关键回归是发布门禁。27、28 只覆盖本阶段的 HTTPS 降级与 507 行为。

|面板/节点|旧节点|新节点|
|---|---|---|
|旧面板|原行为，跨 Boot 需复核|无协商期限时停服，保留旧结算接口|
|新面板|无显式请求不添加响应字段|双端验证身份及有效期后启用，授权和计费分别判定|

先验收面板再小批升级 Node 与配套 CLI。旧程序不能写新代次。无证明旧账本须先审核、备份、核对历史和未结算项，禁止用空文件替代。测试前核对隔离环境、账本摘要和用户扣量，迁移后仅允许兼容代码回退或前滚。所有 P1/P2 功能冻结。
