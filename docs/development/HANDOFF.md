# 新会话开发交接入口

项目：vcdog/xboard-snell-extension  
分支：feature/snell-m69-r5-rc2-ui

## 恢复上下文（只读必要信息）
1. 读取本文件、[DEVELOPMENT_STATUS](DEVELOPMENT_STATUS.md)；检查远程分支 HEAD 和对应 CI。
2. 按当前任务读取 [ARCHITECTURE](ARCHITECTURE.md)、[PATCH_REGISTRY](PATCH_REGISTRY.md) 的相关条目；需要定位原生组件时查 [UPSTREAM_ANCHORS](UPSTREAM_ANCHORS.md)。
3. 只获取当前补丁、相关函数、测试和必要后端契约。不要完整输出 bundle、重复全部 CI 日志或加载全量历史会话。失败日志优先提取失败步骤、错误、最小相关上下文。

## 当前交接
P04.2-F3 已定位并修复：空必填字段在开关点击期间触发 blur 校验，错误文本插入造成按钮在 pointerdown/up 之间移动，React onClick 丢失；003 现在仅对鼠标左键 pointer-down capture 调用 preventDefault，实际切换仍由 click 完成，键盘与触摸不变。本地锁定 bundle Chromium 已通过。

P04.3.1–3 / UI-07：005 已激活。v5t 原生弹窗增加 Snell 类型、V5/V6 字段、仅合格 Machine Scope 的服务器选择及独立资源桥。普通协议保持原 qL 载荷且不读取 Snell API；Snell 新增只走 `/create`，未使用草稿走 revision-checked `/edit`，Shadow-TLS 变化随后走 `/transport/draft`，enabled/stopped 仅走 `/metadata`，跨原生/Snell 转换被阻断，不隐式激活或发布。

P04.4.1–2 / UI-10：006 已激活。复用 X5t/Q5t/HGt/Z5t 原生表格壳；Snell 目录仅走有界 `/snell/product/index` 和独立缓存，提供 Machine/权限组/状态/搜索、发布与运行状态、BigInt 流量和汇总。原生选择、批量、排序及 B5t 写操作被移除，007 前显示只读占位；旧节点 DOM 隐藏 inert。9 个锁定锚点、3 项 006 单测和真实 Chromium 本地通过，失败路径不回退 `/server/manage/getNodes`。完整 verify 已运行到 PHP 步骤，本机无 PHP，exact-commit CI 尚未运行，不宣称 CI/UAT 通过。下一步 P04.5.1/5.2 开发 007；禁止提前进入 UAT。

## 操作边界
- 原生主体、单一左侧入口（路由管理下方）、五模块、上下文集成；原生组件尽量复用。
- 锁定上游，最小增量、精确锚点、失败即停止。保留 RC1 fallback，不修改原始 bundle。
- 不触碰生产、真实用户数据、计费状态、迁移或运行组件；UAT 部署需现有流程及明确许可。
- 开发分支小批次原子提交；避免重写共享历史。必须区分已提交、CI 通过、真实 UAT 通过。不凭历史 CI 推断当前 HEAD。
- 每批结束更新状态、补丁/锚点（如变更）、本文件下一步；只保留最新交接，历史通过 Git 查阅。不要写入密钥、PSK、token、安装凭证或真实用户数据。

## 新会话直接复制
> 继续 vcdog/xboard-snell-extension 的 feature/snell-m69-r5-rc2-ui 分支。先读取 docs/development/HANDOFF.md 与 DEVELOPMENT_STATUS.md，核查当前 HEAD/CI；按下一待开发补丁继续。只读取相关代码、做最小可回滚修改，提交并更新轻量文档。回复仅需变更、Commit、CI、阻塞及下一任务，不重复完整方案。
