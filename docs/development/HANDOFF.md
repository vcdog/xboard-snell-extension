# 新会话开发交接入口

项目：vcdog/xboard-snell-extension  
分支：feature/snell-m69-r5-rc2-ui

## 恢复上下文（只读必要信息）
1. 读取本文件、[DEVELOPMENT_STATUS](DEVELOPMENT_STATUS.md)；检查远程分支 HEAD 和对应 CI。
2. 按当前任务读取 [ARCHITECTURE](ARCHITECTURE.md)、[PATCH_REGISTRY](PATCH_REGISTRY.md) 的相关条目；需要定位原生组件时查 [UPSTREAM_ANCHORS](UPSTREAM_ANCHORS.md)。
3. 只获取当前补丁、相关函数、测试和必要后端契约。不要完整输出 bundle、重复全部 CI 日志或加载全量历史会话。失败日志优先提取失败步骤、错误、最小相关上下文。

## 当前交接
上一已验收代码基线 e189a87（UI-05 两项 CI 成功）。P04.2/UI-06+11 的 003/004 复用 n3t/TT 与 F3t 原生页面，普通创建不发送 snell_enabled，已有 SID 走 capability，凭证仅内存保留。F2 `6b42efe`：[build #48008904511](https://github.com/vcdog/xboard-snell-extension/actions/runs/48008904511) 通过，[native UI #48008904455](https://github.com/vcdog/xboard-snell-extension/actions/runs/48008904455) 失败（browser.cjs:133 开关状态超时、弹窗仍打开、无 pageerror/写请求）。F3 仅把 Snell 状态/选项重置移至关闭→打开事件，保留 F2 可访问按钮、原有表单提交及浏览器断言；新增 003/test_form.cjs 并接入既有非浏览器单测步骤。真实事件失效根因未完全证实。按用户要求暂停浏览器测试，本提交 [skip ci]，不宣称 exact-commit CI 或 UAT 通过。恢复浏览器验收后先核查 F3，再推进 UI-07+08+10（005/006/007）；不直接操作 UAT。

P04.3.1 / UI-07：005 已新增锁定原生 v5t 表单锚点预检与纯函数写请求契约，实际锁定 bundle 的 9 个锚点均唯一且表单内锚点位于 v5t 边界；21 组 JS 契约检查通过。普通 qL 与 Snell product 接口分流；仅启用的 Machine Scope；仅 v5/v6（后端 create/edit 明确拒绝 v4）；未使用草稿 /edit，已使用节点仅显式 /metadata，Shadow-TLS 走独立 /transport/draft；不隐式创建、激活或发布。005 仍为 planned，未注入原生页面。下一步 P04.3.2 原生字段、资源桥接及提交接线，之后激活并做非浏览器锁定产物回归。F3 浏览器失败证据保留、暂停浏览器测试；本提交 [skip ci]，不宣称 CI/UAT 通过。

## 操作边界
- 原生主体、单一左侧入口（路由管理下方）、五模块、上下文集成；原生组件尽量复用。
- 锁定上游，最小增量、精确锚点、失败即停止。保留 RC1 fallback，不修改原始 bundle。
- 不触碰生产、真实用户数据、计费状态、迁移或运行组件；UAT 部署需现有流程及明确许可。
- 开发分支小批次原子提交；避免重写共享历史。必须区分已提交、CI 通过、真实 UAT 通过。不凭历史 CI 推断当前 HEAD。
- 每批结束更新状态、补丁/锚点（如变更）、本文件下一步；只保留最新交接，历史通过 Git 查阅。不要写入密钥、PSK、token、安装凭证或真实用户数据。

## 新会话直接复制
> 继续 vcdog/xboard-snell-extension 的 feature/snell-m69-r5-rc2-ui 分支。先读取 docs/development/HANDOFF.md 与 DEVELOPMENT_STATUS.md，核查当前 HEAD/CI；按下一待开发补丁继续。只读取相关代码、做最小可回滚修改，提交并更新轻量文档。回复仅需变更、Commit、CI、阻塞及下一任务，不重复完整方案。
