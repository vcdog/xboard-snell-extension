# 开发状态（滚动更新）

更新时间：2026-12-08。分支：`feature/snell-m69-r5-rc2-ui`。已核查代码基线 [ed5e611](https://github.com/vcdog/xboard-snell-extension/commit/ed5e6116b2d2e37b196bddde1c6f0f3890c4b41a)。

## 最近证据
- [RC2 native UI contract #47964868558](https://github.com/vcdog/xboard-snell-extension/actions/runs/47964868558)：success。
- [Validate and build #47964868569](https://github.com/vcdog/xboard-snell-extension/actions/runs/47964868569)：success。
- 上述 CI 针对 ed5e611；浏览器用真实锁定 bundle + 模拟 API，不是实际 UAT 业务验收。当前 UAT 部署版本及状态未重新核实，禁止将 CI 成功写成 UAT 已通过。

| 任务 | 状态 | 剩余验收/开发 |
|---|---|---|
| UI-01 左侧导航 | 已实现；CI 通过 | UAT 菜单位置、唯一入口 |
| UI-02 五个模块 | 已实现；CI 通过 | UAT 五模块实际业务 |
| UI-03 主题/响应式 | 已实现；CI 通过 | UAT 视觉验收 |
| UI-04 原生服务器详情 | 已实现只读卡片；CI 通过 | UAT 上下文跳转 |
| UI-05 原生服务器节点数 | 待开发 | 全协议准确计数、去重 |
| UI-06 原生服务器表单 | 待开发 | 新建/复用 SID、独立组件开关 |
| UI-07 原生 Snell 节点表单 | 待开发 | 新增/编辑与安全分流 |
| UI-08 原生节点操作融合 | 待开发 | 安全编辑/复制/重置/删除、详情 |
| UI-09 冗余入口及统一风格 | 部分完成；菜单清理 CI 通过 | 后续模块统一、完整 UAT |
| UI-10 Snell 专属节点列表 | 待开发 | 原生布局/组件复用、Snell 过滤 |
| UI-11 Snell 专属服务器列表 | 待开发 | 原生布局/组件复用、Snell 范围 |

现有 Snell 服务器、节点功能由 RC1 表单/控制器复用，不能据此宣称 UI-10/11 已完成。

## 下一步
1. P01/P02/P03：建立模块化补丁注册/加载、迁移现有 UI、单项及集成/回滚测试（均待开发）。
2. UI-05 → UI-06+11 → UI-07+08+10 → UI-09 收尾。
3. 通过 exact-commit CI 后再开展 UAT 候选构建及真实业务验收。

每次提交更新本文件：实际变更、证据链接、待办、阻塞项。未查证的状态写「未核实」，不要沿用过期 CI 结果。
