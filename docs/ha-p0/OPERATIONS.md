# 隔离验收、升级和回退草案

状态为开发候选，禁止直接发布。没有 SQL schema 变更，没有改动历史 receipt、grant、reconciliation、用户限额或订阅。P1/P2 未启动。

## 关键合同

1. Machine 的 listener_probe=1 同时带整数 inventory_lease=1 时，面板才返回 lease_seconds。按 HTTPS 请求发起时的单调时钟起算，最多 60 秒。旧面板没有此字段则没有故障宽限。授权清单成功更新时撤销缺席节点。独立 snapshot 保持用户、设备、配额、过期控制。错误证书、身份、响应和拒绝触发关闭。WSS 不续租。
2. 只对由 Machine 生成的子配置设置 owner_machine_id。旧单节点和严格配额沿用原有路径。启用后 traffic-state.json 的 generation 在线上磁盘增加 ha1: 前缀，旧二进制无法通过 generation 验证。生命周期和摘要与 checkpoint 同文件提交。digest 覆盖序列化后的身份、原始报告和生命周期，不是防特权用户篡改的签名。
3. 新进程获得 writer 后才处理旧 FIFO。dirty 表示未证明最终采集，只允许重放安全的已持久化报告。停止时封闭读写入口，等待退出；final_captured 表示已有最终采样，仍有回执或隔离待处理；clean 表示可验证终态。prepared 固定唯一新代次，原文件通过同目录 sealed-*.json 硬链接封存，先 fsync 目录再发布新代次。必须使用支持 flock、硬链接、原子替换及目录 fsync 的本地文件系统。不得就地改写、清理或跨环境复制封存文件。
4. FIFO 保留原有 6/8 运行和最终槽位限制，文件最大 8 MiB。运行预留 2 MiB，文件系统可用空间低于 16 MiB 触发保护。这是保守预算，不能保证并发外部写盘或超大样本可用。遇到无法持久化的窗口须人工核查，绝不估算补扣。
5. 每台 Machine 的 .node-recovery-v1.json 保存各节点故障和任务信息。在线最多并行两个补报任务。通过原 Scope/Node 和原始报告请求结算，成功后必须重新取得 inventory，才能启动再授权。507 低频等待，冲突转人工。全局 .machine-recovery-required 仍用于异常停机保护。在线进程持有该标记是正常现象。不得手工移除以绕过保护。

初始化时先创建并同步 .ha-initialized。此标记存在但活动账本缺失时必须冻结并人工核查，包括首次写入中断。备份和迁移要包含隐藏文件和硬链接关系。禁止删除标记后重新初始化。旧程序不会识别该标记，禁止对缺失活动账本的目录执行降级。

## 升级

- 只在独立测试系统演练。先快照数据库、程序和完整私有状态，保存 SHA256，核实备份可恢复，目录 0700、文件 0600。核对离线业务变更窗口、待补报、blocked、额度、历史索引、旧代次和端口。不要执行全新安装覆盖已有状态。
- 先验证旧节点接新面板字段不变，后在停止的目标机器配对升级 Node/CLI。核对已批准制品来源、SHA 和回退兼容性。升级当次保持原有凭证。未满足发布门禁不执行生产升级。
- 旧文件无法凭空队列或退出码认定正常关机。由管理员离线核对原授权、Unknown window、完整原始文件摘要、历史回执和实际实扣。旧回执先沿旧版受控流程补报。禁止改写 ID。确认无未解决的配额/屏障、冲突、blocked 和 pending 后才可批准单个原始文件迁移。
- 人工审批文件位于 /etc/xboard-node-snell/review-<scope>-<node>.json，root 所有，组为专用服务账户组，0640，目录不可由服务用户写。字段 Origin、Scope、Machine、Node、FileSHA256、Decision、Expires 分别绑定目标、旧文件原始 SHA256、明确决定 reconciled_unknown_window、未来一小时内的 Unix 秒。只在审核完成后创建，使用后移除审批文件并另存审批凭据。新代次不会把未知窗口标为 clean。无有效水位、脏新账本、损坏账本仍须专项复核。

## 诊断和恢复

- root 在本机使用 xbctl-snell recovery list、recovery inspect --node-id ID 或 recovery check --node-id ID。只读命令不会启动服务或提交回执。在线接口仅监听状态目录中的 .recovery.sock，模式 0600，双方核对 Linux peer UID，服务端核对 Scope 和 Machine。查看 Phase、Reason、Task、Next、Pending、Digest，child_present 只表示进程存在。
- billing replay --node-id ID、recovery retry --node-id ID、recovery retry --all-isolated 提交符合前置条件的任务。running 和 queued 不是完成，retry_wait 不绕开 507。原 ACK 通过且新 inventory 重新准入后再观察 snapshot、端口、客户端与回执。历史节点未准入时不得恢复监听。
- supervisor 离线时使用原 recovery check。全局保护存在时，先核对无存活进程和 writer，备份全部证据，再审核是否符合旧 recovery replay 的离线全机补报条件。该命令不移除全局标记。终态异常、孤立旧凭据、缺失证明不得通过重建文件消除。

## 回退红线

异常扣量、重复 ID 冲突、复用旧授权、跨节点影响、未知窗口被当成正常以及单 writer 失效立即停灰度。未写新格式前可在核验原始摘要和数据库进度后使用已验收的旧版本。写入后禁止旧节点启动或覆盖新 checkpoint，禁止恢复旧数据库备份。优先兼容代码前滚，必要时停受影响节点、保存证据并人工对账。面板只在确认无不兼容合同后回退。保留所有版本及旧证据。生产发布需额外审核。

## Machine 升级和回退保护

先在隔离副本核对面板和 Node 兼容性、备份原始状态及摘要，并确认服务正常停止、无残留 writer。首次升级必须使用已核验的新包内 install.sh 执行 upgrade，配对传入 Node、CLI 路径和各自 SHA256。旧 helper 没有新版检查。升级后核对已安装 helper 与新包一致，服务仍停止，确认版本和账本后再启动。不可用旧脚本绕过检查。

以专用服务账户运行 xboard-node-snell machine-state-format --config /etc/xboard-node-snell/config.json 仅执行本地只读探测。ha1:empty 仍需核查数据库和历史进度。ha1:protected 表示发现保护证据（包括旧 checkpoint），禁止降至不理解该格式的程序。检查失败应停机核查。存在 .upgrade-in-progress 时保留完整目录、当前及 previous 程序，人工核对后用兼容版本修复，禁止直接清除标记继续回退。

撤下节点仅能补报已持久化的临时失败记录。未重新准入前必须保持端口关闭。若结算被拒，保留报告和授权证据，禁止更改报告身份、手动加减用量或直接重启。
