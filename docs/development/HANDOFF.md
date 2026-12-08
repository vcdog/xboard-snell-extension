# 新会话开发交接入口

项目：vcdog/xboard-snell-extension  
分支：feature/snell-m69-r5-rc2-ui

## 恢复上下文（只读必要信息）
1. 读取本文件、[DEVELOPMENT_STATUS](DEVELOPMENT_STATUS.md)；检查远程分支 HEAD 和对应 CI。
2. 按当前任务读取 [ARCHITECTURE](ARCHITECTURE.md)、[PATCH_REGISTRY](PATCH_REGISTRY.md) 的相关条目；需要定位原生组件时查 [UPSTREAM_ANCHORS](UPSTREAM_ANCHORS.md)。
3. 只获取当前补丁、相关函数、测试和必要后端契约。不要完整输出 bundle、重复全部 CI 日志或加载全量历史会话。失败日志优先提取失败步骤、错误、最小相关上下文。

## 当前交接
上一已验收代码基线：266f622（P02.4 两项 CI 成功）。P03 已新增独立补丁只读验证、完整组合、构建日志/状态、重复应用保护、故障恢复及回滚测试。本轮 CI 待查：核查当前 HEAD 对应两项 CI，失败先修复。全部通过后直接进入 P04 / UI-05（原生服务器节点数准确汇总）；不再反复重构 UI 架构。当前七个基础补丁共享闭包，仅完整 RC2 可部署，单补丁可独立验证但不可热部署。构建日志回滚限隔离离线目录，UAT 仍用镜像/开关回滚。

## 操作边界
- 原生主体、单一左侧入口（路由管理下方）、五模块、上下文集成；原生组件尽量复用。
- 锁定上游，最小增量、精确锚点、失败即停止。保留 RC1 fallback，不修改原始 bundle。
- 不触碰生产、真实用户数据、计费状态、迁移或运行组件；UAT 部署需现有流程及明确许可。
- 开发分支小批次原子提交；避免重写共享历史。必须区分已提交、CI 通过、真实 UAT 通过。不凭历史 CI 推断当前 HEAD。
- 每批结束更新状态、补丁/锚点（如变更）、本文件下一步；只保留最新交接，历史通过 Git 查阅。不要写入密钥、PSK、token、安装凭证或真实用户数据。

## 新会话直接复制
> 继续 vcdog/xboard-snell-extension 的 feature/snell-m69-r5-rc2-ui 分支。先读取 docs/development/HANDOFF.md 与 DEVELOPMENT_STATUS.md，核查当前 HEAD/CI；按下一待开发补丁继续。只读取相关代码、做最小可回滚修改，提交并更新轻量文档。回复仅需变更、Commit、CI、阻塞及下一任务，不重复完整方案。
