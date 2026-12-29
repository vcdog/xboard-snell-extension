# P0 验证报告（审核前草案）

本地 P0 最终候选复测见 [第六轮报告](ROUND6.md)。下文是历史阶段记录。

最新结果见 [新版程序复测](ROUND5.md) 和 [双机、计费和回滚验收更新](ROUND4.md)。以下保留此前记录。

**发布门禁 BLOCKED。** 本文保留首轮测试记录。后续真实虚拟机、systemd、MariaDB 和跨版本验证以 [本地验收增补](LOCAL_UAT.md) 为准。 只验证本地、临时容器和合成数据。未向现有生产或测试实例发送请求。没有生产凭据或真实用户参与。以下 PASS 均受“证据”列范围限制，不代表整项真实环境验收。原始事故依据、分支和前提见 ROOT_CAUSE.md。操作限制见 OPERATIONS.md。

复核记录和日志指纹见 [EVIDENCE.md](EVIDENCE.md)。

## 环境与复现

- Linux amd64，Go 1.26.0 交叉编译，xboard_snell_preview，现有本地 quality-go/go.mod 关联候选 Core c912a5b。WSL2 与隔离的 Docker Linux 容器，回显目标为本地 TCP 服务。Go 进程使用动态生成的 TLS 测试面板，真实子进程和 Snell v6 客户端。计费数据库套件单独运行，两条证据不能拼成一次完整跨端 UAT。
- 面板使用 cedar2025/Xboard e68fec50ef48d86f7666c5ff5e758f2a6e9fa313 的干净临时副本。按 Git blob 原始换行取文件，panel/apply.py --apply 通过。使用 composer.lock 依赖，不加载生产 .env。Windows 侧安装依赖时忽略扩展平台要求。真实 DB 测试使用 Linux PHP 8.4 + 独立 MariaDB 11.4.14，数据库 xse_billing_ci，每套测试创建新的无外网临时容器、数据目录 tmpfs，结束即销毁。没有使用共享 MariaDB。
- 在已准备好预览依赖的 Linux 隔离目录运行 XSE_PREVIEW_MODFILE=/absolute/path/go.mod bash scripts/ha-p0-linux.sh。磁盘故障用单独的 24 MiB 空 tmpfs 挂载到 /ha-disposable，设置 XSE_HA_TMPFS=1，只运行 TestHAStorageFaults。勿在实体磁盘模拟写满。网络监听用只对容器内部开放的独立网络，不能给需要非环回地址的测试传 --network none。
- 面板运行 php panel/tests/ha_inventory_test.php <patched-checkout>、php panel/tests/native_receipt_test.php、php panel/tests/native_receipt_sqlite_test.php <patched-checkout>、php panel/tests/native_billing_db_test.php <patched-checkout> sqlite、python scripts/ha-p0-mariadb.py <patched-checkout>。临时面板目录必须无 .env，含 vendor。控制器测试使用真实 Request、验证和事务，限流和响应适配器使用测试替身，不覆盖公网路由、中间件与证书链。

## 验收矩阵

|编号|结论与证据|尚需补充|
|---|---|---|
|01|部分。双节点子程序实际停止、计费、保留账本通过|真实 systemd 停启与新流量|
|02|BLOCKED。TestHARebootTransitionResume 在隔离文件中模拟 Boot 切换|两节点 VM 真实正常 reboot 和 120 秒计时|
|03|部分。TestHAFinalPendingAndCapacity、长中断测试|VM 关机过程中断开面板|
|04|BLOCKED。dirty、丢失 checkpoint、信号隔离测试|独立 VM 断电跨 Boot、重放和未知窗口审核|
|05|部分。归档冲突保留原件、prepared 重入和 ENOSPC 通过。准备及发布两次写入分别在文件 fsync、rename、目录 fsync 前注入 EIO 与 SIGKILL，12/12 通过|真实断电和重挂载后复查|
|06|部分。过期审批、错误机器和已审批旧代次转换通过|真实服务用户权限下演练完整迁移|
|07|部分。损坏摘要、身份错、时钟回拨、私有文件检查通过|VM 权限及时间异常组合|
|08|本地 PASS。中断 10 秒和 30 秒时两个节点均完成 Snell 回显|独立远程环境持续负载|
|09|本地 PASS。503 持续 300 秒，第 62 秒检查监听已关闭，恢复后复验两节点、原始累计和空 FIFO|本轮回显恢复 1.629 秒。待测真实面板与节点端到端计时|
|10|部分。408/429/502/503/504 分类、Retry-After 和重试测试|DNS、数据库短拒和多 Machine 并发|
|11|部分。401/403、错误身份和摘要拒绝|跨机器伪造证书实测|
|12|部分。Watch 预热、提示、拒绝和回退测试|真实 WSS 与 HTTPS 分段断开|
|13|部分。租约到期和单节点计费隔离分别验证|单节点 snapshot 独立故障实测|
|14|本地 PASS。双节点丢 ACK 三次重放；MariaDB 控制器重复相同 payload，原始 3/5、倍率 2、实扣 6/10，唯一回执和相同 digest|真实链路丢 ACK 与 SQL 同步取证|
|15|本地 PASS。独立 MariaDB 并发重复、跨 Scope 锁和拒绝修改 node/digest|长时并发峰值与锁等待分位数|
|16|部分。24 MiB tmpfs 触发预算保护和真实 ENOSPC，旧文件逐字节不变，禁止伪造 clean|已单独注入文件及目录 fsync 失败，仍需在高并发最终采样时复测|
|17|部分。五节点运行时一节点异常，其余四个各回显 4 次，原始上行及下行各 16 字节，采样时 PID 未变。16 节点复测中 15 个健康节点同样通过|完整生命周期 PID、持续连接及资源曲线|
|18|部分。8 个并发 Unix socket 请求共享同一任务，永久阻断和过期完成不放行|完整服务账号下重复提交与补报期间的跨进程争用|
|19|部分。MariaDB 额度、重置、屏障、并发预留和原严格模式测试|严格模式真实升级与回退演练|
|20|部分。清单移除、解绑证明、未准入历史子配置测试|携带旧待补报账本的历史节点|
|21|部分。错误摘要不确认，原报告仍 pending，MariaDB 人工对账路径回归|实际管理员复核流程|
|22|部分。507 仅一次请求，原队列和 ID 保留，重开 FIFO 后结算成功；慢重试测试|真实热容量触顶及恢复计时|
|23|部分。全机锁、marker、活跃 writer、部分重放保护|实际 supervisor kill -9 与孤儿进程观察|
|24|部分。旧面板无宽限、旧节点无新增字段、旧 generation 校验拒绝新格式|四组真实二进制滚动升级与降级拒绝|
|41 关键回归|部分。v4/v5 HTTP 与普通模式、Shadow-TLS、UDP、真实客户端和配额用例|实际订阅、设备和外部客户端组合|

## 失败样本和限制

- 首次编译遇到开发期间文件变化，改在基线独立副本重跑。宿主机一次链接因虚拟内存不足中断，改为串行编译。一次 WSL 测试被 Docker 启动打断，改在独立容器运行。
- 首次无流量终态未被识别，统一了零增量和正常采集的持久化路径。早期重入测试误在 fresh 实例上调用准备步骤，改为重开真实文件。
- 隔离容器无非环回地址导致两个网络测试失败，改用内部专用网络，原测试均通过。五节点初次测试曾在连接阶段出现 unexpected reply opcode，临时延迟后通过，最终测试等待并验证真实 runtime 观察、PID、端口、用户和租约，未将固定延时作为验收依据。仍需复查首包时序。
- 首次 MariaDB 缺少 CI 专用 DDL 凭据，无法安装触发器，改用原测试指定的隔离凭据并保留非特权应用结算，完整重跑。控制器替身初次缺限流绑定和隔离开关，修正夹具后复测。
- 暂无独立可重启 VM，已做 16 节点功能隔离，未测多机并发、p50/p95、24 小时、真实客户端订阅和真实双端全链路。不能推断未知窗口为零。未构建批准安装包、签发部署版本或发布镜像。
