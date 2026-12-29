# P0 开发候选变更记录

本地 P0 最终候选复测见 [第六轮报告](ROUND6.md)。下文是历史阶段记录。

最新结果见 [新版程序复测](ROUND5.md) 和 [双机、计费和回滚验收更新](ROUND4.md)。以下保留此前记录。

2026-12-29，开发分支候选。分支和 GitHub 基线见 [故障分析与设计](ROOT_CAUSE.md)。本记录按开发阶段归类，首轮提交与后续复测见 [本地验收增补](LOCAL_UAT.md)。变更文件及 SHA256 见 [清单](FILES.sha256)，按 Git 中的文件内容计算，清单本身除外。

|阶段|改动|复核入口|
|---|---|---|
|账本与最终采样|启动标记、结算代次、终态证明、旧文件封存、审核迁移、流量停止和在途等待|internal/snell/lifecycle_linux.go、internal/kernel/singbox/snell_drain.go|
|控制面|可选 Machine 清单期限、请求失败分类、独立到期保护|NativeControlController.php、machine_inventory.go、machine_lease_linux.go|
|结算|原报告有界重试、容量保护、507 慢重试及冷启动检查|accounting_linux.go、settle_retry.go、machine_fault_linux.go|
|恢复|本地受保护接口、单节点调度、CLI 和任务持久化|machine_online_linux.go、internal/snellctl/online_linux.go|
|实验证据|Linux 存储错误注入、2/5/16 节点、面板合同和 MariaDB|[测试报告](TEST_REPORT.md)、[日志摘要](EVIDENCE.md)|

## 运维审核清单

- [ ] 记录候选双端提交、Core、CLI 及制品摘要。核实所有自动启动路径均使用兼容版本。
- [ ] 逐机清点活跃和已退役账本、待补报、封存空间、时钟、授权期限和严格配额。验证含隐藏文件的离线恢复副本。
- [ ] 在独立 VM 完成矩阵，归档事务前后实扣、旧档摘要、任务及跨重启证据。未知窗口独立签核。
- [ ] 在相同硬件和负载复测基线、峰值与恢复风暴。登记 CPU、RSS、IO、队列峰值、锁等待和 p95。未达标暂停。
- [ ] 业务与运维审核 [部署、迁移与回退方案](OPERATIONS.md) 后另行决定发布。本次不实施灰度。
