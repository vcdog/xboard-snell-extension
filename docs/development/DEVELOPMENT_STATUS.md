# 开发状态（滚动更新）

更新时间：2026-12-08。分支：`feature/snell-m69-r5-rc2-ui`。最近已验收代码基线 [e189a87](https://github.com/vcdog/xboard-snell-extension/commit/e189a872b0452ec523f4130b0e3f37ae033a3459)。

## 最近证据
- [RC2 native UI contract #47984378671](https://github.com/vcdog/xboard-snell-extension/actions/runs/47984378671)：success。
- [Validate and build #47984378760](https://github.com/vcdog/xboard-snell-extension/actions/runs/47984378760)：success。
- 上述 CI 针对 e189a87；浏览器用真实锁定 bundle + 模拟 API，不是实际 UAT 业务验收。当前 UAT 部署版本及状态未重新核实，禁止将 CI 成功写成 UAT 已通过。
- P04.2 `eb2a891`：[Validate and build #47987121833](https://github.com/vcdog/xboard-snell-extension/actions/runs/47987121833) 成功；[RC2 native UI contract #47987121667](https://github.com/vcdog/xboard-snell-extension/actions/runs/47987121667) 失败。注册器、回滚预检与 12 项 JS 单测通过；真实 bundle 浏览器点击开关后立即读取 `aria-checked` 为 false（原第 128 行）。
- P04.2-F1 `5381c8a`：[Validate and build #48003288592](https://github.com/vcdog/xboard-snell-extension/actions/runs/48003288592) 成功；[RC2 native UI contract #48003288600](https://github.com/vcdog/xboard-snell-extension/actions/runs/48003288600) 失败，等待 5 秒后开关仍未切换，非单纯即时读取时序。
- P04.2-F2 `6b42efe`：[Validate and build #48008904511](https://github.com/vcdog/xboard-snell-extension/actions/runs/48008904511) 成功；[RC2 native UI #48008904455](https://github.com/vcdog/xboard-snell-extension/actions/runs/48008904455) 失败，browser.cjs:133 等待 aria-checked=true 超时；弹窗仍打开、无 pageerror、无写请求。F3 移除 Snell 状态打开后的 effect 重置，改为关闭→打开时明确初始化，保持 F2 按钮、提交、凭证及原测试；新增非浏览器表单回归。根因未完全证实。按暂停浏览器测试要求，本提交使用 [skip ci]，不宣称 CI 或 UAT 已通过。

| 任务 | 状态 | 剩余验收/开发 |
|---|---|---|
| UI-01 左侧导航 | 已实现；CI 通过 | UAT 菜单位置、唯一入口 |
| UI-02 五个模块 | 已实现；CI 通过 | UAT 五模块实际业务 |
| UI-03 主题/响应式 | 已实现；CI 通过 | UAT 视觉验收 |
| UI-04 原生服务器详情 | 已实现只读卡片；CI 通过 | UAT 上下文跳转 |
| UI-05 原生服务器节点数 | 002 CI 通过 | 全协议混合计数、退役排除、真实 UAT 对照 |
| UI-06 原生服务器表单 | 003 已实现；F2 浏览器 CI 失败，F3 待验 | 原生新增默认关闭 Snell；新建/复用 SID；独立安装凭证 |
| UI-07 原生 Snell 节点表单 | P04.3.1 契约与锚点已实现（005 仍 planned） | P04.3.2 原生字段/桥接/提交接线；v4 后端阻塞 |
| UI-08 原生节点操作融合 | 待开发 | 安全编辑/复制/重置/删除、详情 |
| UI-09 冗余入口及统一风格 | 部分完成；菜单清理 CI 通过 | 后续模块统一、完整 UAT |
| UI-10 Snell 专属节点列表 | 待开发 | 原生布局/组件复用、Snell 过滤 |
| UI-11 Snell 专属服务器列表 | 004 已实现；F2 浏览器 CI 未完成，F3 待验 | 原生列表/统计/搜索筛选复用；独立心跳与节点数；真实 UAT |

Snell 服务器列表已切换至原生 React 组件变体；旧表单及列表 DOM 仅隐藏保留用于控制器兼容。节点页仍为 RC1 兼容实现，UI-07/08/10 尚待开发。

## 补丁批次
- P01：注册器、锁定文件、依赖排序、精确锚点内存变换及构建接入已通过 d6e7087 CI。
- P02.1：001 导航/路由已迁移并通过 CI。
- P02.2：012 五模块布局、013 原生服务器详情已拆分；支持替换/移除型锚点和声明式 JS 片段；新旧产物 SHA256 对照及真实 bundle 浏览器 CI 均已通过。
- P02.3：008/009/010 的 HTML、渲染及事件处理迁入对应目录；009 管理只读接口锚点，共享函数移入 012。旧 modules.html 和三个 controller 文件移除；CI 已通过。
- P02.4：011-theme 独立 CSS 补丁已迁移，注册器支持 CSS 片段，旧 shell.css 路径移除；新增完整产物 SHA256 对照及浏览器主题/响应式计算样式断言，CI 已通过。现有 RC2 七个活动补丁均已拆分，仍由统一构建组合。
- P03.1：独立补丁只读验证（依赖闭包、目标/片段 SHA256）及构建状态查询已实现。
- P03.2：可部署完整 RC2 组合、构建清单、隔离目录锁、先记录备份再逐文件原子替换、失败恢复已实现；当前七个基础补丁是不可随意拆除的运行组合。
- P03.3：基于日志安全回滚、重复应用拒绝、漂移拒绝、故障注入及真实锁定产物回归已编写；P03 exact-commit 两项 CI 已通过，补丁框架收口。未提供单补丁热部署。
- P04.1 / UI-05：002-server-count 在原生 MachineController.fetch 的原 `servers_count` 字段增加只读 inventory 聚合；托管 Snell 按非退役 Machine Scope 计数，其余按直接 machine_id，单节点仅归属一次。保留原生节点分发、状态、配置关闭时原生统计；锁定 RC1 控制器并纳入回滚日志。新增真实 SQLite SQL + PHP fetch shim 合约、原生浏览器数量断言及 P03 前端产物等价校验，UI-05 两项 CI 已通过。
- P04.2 / UI-06+11：003 增量扩展原生 n3t 添加服务器，普通创建不发送 snell_enabled，Snell 创建显式 true；004 复用 F3t/j3t/HGt/r3t/h3t，按现有 catalog 关联 SID 并筛选启用 Snell 的机器，专属计数和独立状态，允许零节点；用 capability 启用已有 SID、确认停用接入；保留原生详情和 Snell 节点跳转，不提供删除 Machine。保留候选安装器校验和一次性凭证；增加 JS 合约及模拟 API 浏览器测试。F2 构建通过、浏览器 CI 失败；F3 只修改 003 的状态初始化生命周期，新增单测；实际浏览器待验。

- P04.3.1 / UI-07：005 已新增锁定原生 v5t 表单锚点预检与纯函数写请求契约，实际锁定 bundle 的 9 个锚点均唯一且表单内锚点位于 v5t 边界；21 组 JS 契约检查通过。普通 qL 与 Snell product 接口分流；仅启用的 Machine Scope；仅 v5/v6（后端 create/edit 明确拒绝 v4）；未使用草稿 /edit，已使用节点仅显式 /metadata，Shadow-TLS 走独立 /transport/draft；不隐式创建、激活或发布。005 仍为 planned，未注入原生页面。下一步 P04.3.2 原生字段、资源桥接及提交接线，之后激活并做非浏览器锁定产物回归。F3 浏览器失败证据保留、暂停浏览器测试；本提交 [skip ci]，不宣称 CI/UAT 通过。

## 下一步
1. P04.2-F3 静态锚点和非浏览器回归通过后提交；待恢复浏览器测试时执行 exact-commit 两项 CI，仍失败则记录实际按钮事件和状态生命周期，不放宽断言。
2. 按用户要求暂挂 F3 浏览器验收，优先 P04.3.2 原生 Snell 节点表单接线；005 验证后依次 006/007，随后 UI-09 收尾。
3. 通过 exact-commit CI 后再开展 UAT 候选构建及真实业务验收。

每次提交更新本文件：实际变更、证据链接、待办、阻塞项。未查证的状态写「未核实」，不要沿用过期 CI 结果。
