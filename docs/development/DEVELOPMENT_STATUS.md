# 开发状态（滚动更新）


P04.8（2026-12-10，已部署测试）：补齐原生顺序的编辑、复制、重置流量、删除。包含原生弹窗编辑/真实维护流程、STLS 独立凭证复制、保留累计计费的新流量周期、可审计的逻辑删除。新增独立后端 overlay 与 exact-source Laravel HTTP CI；完成三项 CI 和 ARM64 候选验收后才部署测试。源码 `41fcf63` 的 Validate #48481984190、native UI #48481984183、backend HTTP #48481984359 均 success；ARM64 候选锁定为 actions1-41fcf63。ARM64 候选 #48482266361 已通过；测试镜像为 `m6.9-uat-r5-rc2-actions1-41fcf63`，image ID `40cffb3b...`。内外网 HTTP 200、Redis PONG、16 个输出摘要匹配、原挂载/端口/env 和迁移账本保持，fatal 0。未执行真实节点写操作 UAT，生产保持原样。详见 P05.4。

更新时间：2026-12-10。分支：`feature/snell-m69-r5-rc2-ui`。当前通过 CI 并部署测试的应用源码为 `41fcf63`（完整 SHA、三项 CI 与 ARM64 证据见 P04.8 / P05.4）。文档/构建编排提交与已验收应用源码分别记录。

## P04.7.8 — 节点列原生样式对齐（已部署测试）
- 按原生/扩展对照截图收口 006/007/011：011 旧主题不再覆盖原生节点宿主内部控件，移除节点外层重复卡片；显隐保留 36×20 原生开关、16px 滑块、协议色及原有确认/revision 规则，发布说明改为悬浮标题和辅助描述；节点列仅显示 10px 状态圆点及单行名称，V5/V6、STLS、运行说明移入资源卡；操作恢复原生 32×32 无边框 ghost 按钮、16px 省略号及现有受保护菜单。汇总并入工具栏，流量说明合并、状态复用原生 badge。
- 本地 35 项 Node、28 项 Python 单测和锁定 bundle 的真实 Chromium 全流程通过；增加控件尺寸、边框、单行布局、隐藏辅助文本及协议悬浮卡断言。浅色桌面、操作菜单和深色移动端截图使用模拟数据。源码 CI 已覆盖本机缺少 PHP 的完整验证，详见下一条证据。
- 按用户授权完成提交、推送、exact-commit CI、ARM64 候选和测试部署；实际运行版本及回滚材料见 P05.3.3。未执行真实节点写操作 UAT，`live_uat_verified=false`、`production_ready=false` 保持。

P04.7.8 / P05.1-R3：源码 `708f2460b7ff9671e26e426c57402ef40864a600` 的 [Validate and build #48442026751](https://github.com/vcdog/xboard-snell-extension/actions/runs/48442026751) 和 [native UI #48442026801](https://github.com/vcdog/xboard-snell-extension/actions/runs/48442026801) 均 completed/success，完整 CI 已覆盖本地缺少的 PHP 检查。ARM64 候选锁更新为 `m6.9-uat-r5-rc2-ui1-708f246`；RC1、上游、Node/Core pin 及 13 补丁顺序保持不变。

P05.3.3（2026-12-10）：锁定提交 `283ad21` 的 Validate #48442467522、native UI #48442467670、[ARM64 offline candidate #48442467487](https://github.com/vcdog/xboard-snell-extension/actions/runs/48442467487) 均 completed/success。Artifact 16351323709 / ZIP SHA256 `e682af451502cd9e83b56c9c9603cc0f8eb005dd5a05b0ffb18bcdbf0f8fa827` 已在本地完整验证；主机仅传输已固定摘要的来源材料和源码，在保留的实际 RC1 `b72d96a...` 上原生构建，13 补丁、recipe 和全部 7 个输出 SHA 与 runner 一致。测试容器现运行 `sha256:df4b47c32d76a405db4d3b2e399ad5ff8756b33d4af334197938c487dc0ae6a7`，外网后台返回 `index-xse-rc2-a41a9657094a3819.js`。仅重建 `xboard_test` 的 `xboard`；原 9 个挂载、端口、环境及订阅兼容文件摘要不变，Redis PONG，HTTP 200，迁移账本不变，启动 fatal 日志 0。测试 staging 新增只读启动保护，跳过原 entrypoint 自动执行的 `xboard:update`（含迁移），保留其余初始化和 supervisor 命令，清理 config/view 缓存；未改生产、Node 或 DB/Redis 部署。数据库/Compose/env 私有备份、旧 RC2/RC1 镜像和健康证据保留于测试目录 `.xse-uat-staging/arm64-283ad21/`，回滚说明见 [RC2 UI 记录](../DEV2-M6.9-RC2-UI.md#p0533--p0478-native-column-alignment-test-deployment)。尚无真实写操作或已登录浏览器视觉验收结论。

## P05.1 — 已验收源码锁定（2026-12-09）
- RC2 代码基线 `6b1edc91d169800a25dfc90861a8fc5920ad42bb`；[Validate and build #48215962330](https://github.com/vcdog/xboard-snell-extension/actions/runs/48215962330) 与 [Snell RC2 native UI contract #48215962331](https://github.com/vcdog/xboard-snell-extension/actions/runs/48215962331) 的同一 head SHA 均 success。P04 / UI-01–11、001–013 全部通过该自动化门禁（真实锁定 bundle + 模拟 API，非真实 UAT）。
- 机器可读候选输入：[rc2-candidate.lock.json](../../deploy/xboard-test/rc2-candidate.lock.json)。本次锁的是实际通过 CI 的应用源码，而非后续维护文档提交。RC1 面板基线 a178e38 与该源码的 `panel/` 和 RC1 Dockerfile 无差异。
- Node/Core 与已发布的 RC1 prerelease 保持原 pin，已核查 release 471186577 的 AMD64/ARM64 资产 digest 与版本锁一致（未重新下载二进制）。不新增迁移、计费变更或节点升级。
- P05.2：离线候选镜像及校验/来源证据；构建成功、产物校验、实际 UAT 主机镜像/自定义挂载预检是不同门禁。P05.3 之前不部署，不触碰 DB、Redis、生产、真实用户。正式 UAT 尚未运行，production_ready=false。

## 最近证据（历史）
- [RC2 native UI contract #47984378671](https://github.com/vcdog/xboard-snell-extension/actions/runs/47984378671)：success。
- [Validate and build #47984378760](https://github.com/vcdog/xboard-snell-extension/actions/runs/47984378760)：success。
- 上述 CI 针对 e189a87；浏览器用真实锁定 bundle + 模拟 API，不是实际 UAT 业务验收。当前 UAT 部署版本及状态未重新核实，禁止将 CI 成功写成 UAT 已通过。
- P04.2 `eb2a891`：[Validate and build #47987121833](https://github.com/vcdog/xboard-snell-extension/actions/runs/47987121833) 成功；[RC2 native UI contract #47987121667](https://github.com/vcdog/xboard-snell-extension/actions/runs/47987121667) 失败。注册器、回滚预检与 12 项 JS 单测通过；真实 bundle 浏览器点击开关后立即读取 `aria-checked` 为 false（原第 128 行）。
- P04.2-F1 `5381c8a`：[Validate and build #48003288592](https://github.com/vcdog/xboard-snell-extension/actions/runs/48003288592) 成功；[RC2 native UI contract #48003288600](https://github.com/vcdog/xboard-snell-extension/actions/runs/48003288600) 失败，等待 5 秒后开关仍未切换，非单纯即时读取时序。
- P04.2-F2 `6b42efe`：[Validate and build #48008904511](https://github.com/vcdog/xboard-snell-extension/actions/runs/48008904511) 成功；[RC2 native UI #48008904455](https://github.com/vcdog/xboard-snell-extension/actions/runs/48008904455) 失败，browser.cjs:133 等待 aria-checked=true 超时；弹窗仍打开、无 pageerror、无写请求。F3 移除 Snell 状态打开后的 effect 重置，改为关闭→打开时明确初始化，保持 F2 按钮、提交、凭证及原测试；新增非浏览器表单回归。根因未完全证实。按暂停浏览器测试要求，本提交使用 [skip ci]，不宣称 CI 或 UAT 已通过。
- 本地 F3 复核已确定根因是 blur 校验插入错误文本导致 pointerdown/up 间按钮移动；`42dd539` 以鼠标左键 pointer-down capture 阻止重排，真实 Chromium 通过。005 表单及 006 Snell 专属节点列表也已通过锁定 bundle、本地单测和真实 Chromium；这些证据尚未替代 exact-commit CI。

| 任务 | 状态 | 剩余验收/开发 |
|---|---|---|
| UI-01 左侧导航 | 已实现；CI 通过 | UAT 菜单位置、唯一入口 |
| UI-02 五个模块 | 已实现；CI 通过 | UAT 五模块实际业务 |
| UI-03 主题/响应式 | 已实现；CI 通过 | UAT 视觉验收 |
| UI-04 原生服务器详情 | 已实现只读卡片；CI 通过 | UAT 上下文跳转 |
| UI-05 原生服务器节点数 | 002 CI 通过 | 全协议混合计数、退役排除、真实 UAT 对照 |
| UI-06 原生服务器表单 | 003 F3 本地真实 Chromium 通过 | 当前锁定 CI 已通过；UAT 新建/复用 SID 与独立凭证 |
| UI-07 原生 Snell 节点表单 | P04.3.1–3 已实现并激活；007 已接入草稿编辑入口；本地真实 Chromium 通过 | 当前锁定 CI 已通过；UAT |
| UI-08 原生节点操作融合 | P04.5.1/5.2 已实现并激活；本地 30 项 JS、注册器/事务单测和真实 Chromium 通过 | 当前锁定 CI 已通过；UAT 详情、编辑、复制、生命周期及展示基线 |
| UI-09 冗余入口及统一风格 | P04.6 已本地收口；单一菜单、无旧部署按钮、原生列表/操作及准确 Machine 上下文 | 当前锁定 CI 已通过；UAT 视觉与入口唯一性 |
| UI-10 Snell 专属节点列表 | P04.4.1–2 已实现并激活；本地真实 Chromium 通过 | 当前锁定 CI 已通过；UAT 数据对照 |
| UI-11 Snell 专属服务器列表 | 004 本地真实 Chromium 通过 | exact-commit CI；独立心跳与节点数真实 UAT |

Snell 服务器和节点列表均已切换至原生 React 组件变体；旧 DOM 隐藏并保持 inert，仅供控制器兼容。005 提供节点表单，006 提供独立 Snell 查询缓存、筛选与状态/统计，007 提供受 revision 约束的专用 Snell 行操作。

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
- P04.2 / UI-06+11：003 增量扩展原生 n3t 添加服务器，普通创建不发送 snell_enabled，Snell 创建显式 true；004 复用 F3t/j3t/HGt/r3t/h3t，按现有 catalog 关联 SID 并筛选启用 Snell 的机器，专属计数和独立状态，允许零节点；用 capability 启用已有 SID、确认停用接入；保留原生详情和 Snell 节点跳转，不提供删除 Machine。F2 浏览器失败后，F3 的布局重排根因和修复已由本地真实 Chromium 验证，exact-commit CI 仍待最终批次统一执行。

- P04.3.1 / UI-07：005 先完成锁定原生 v5t 表单锚点预检与纯函数写请求契约；实际锁定 bundle 的 9 个边界锚点唯一，21 组契约检查覆盖普通 qL 与 Snell product 分流、Machine Scope、V5/V6、草稿/已使用节点和独立 Shadow-TLS 边界。
- P04.3.2–3 / UI-07：005 已激活并注入锁定 v5t。Snell 目录仅在显式选择 Snell 时按上限分页加载，普通 qL 不读取/写入扩展 API；V4 不展示，V5/V6、Machine Scope、同端口和策略字段由 contract 双重校验。新增 `/create`、草稿 `/edit` + 独立 `/transport/draft`、已使用节点 `/metadata` 分流及跨协议阻断。真实 Chromium 已验证普通 qL、Snell `/create` 以及 006/007 列表动作进入草稿 `/edit` 的精确载荷。未改后端、部署或 UAT。
- P04.4.1–2 / UI-10：006 复用 X5t/Q5t/HGt/Z5t 原生表格壳，Snell 数据只从有界 `/snell/product/index` 读取并使用独立 query key；失败可见且不回退原生节点目录。列表提供 Machine/权限组/状态/搜索、准确的发布/运行状态、BigInt 流量、草稿/启用/停止/退役统计和 Machine URL 上下文。原生选择、批量、排序及 B5t 危险操作不进入 Snell 变体，旧节点 DOM 保留隐藏 inert。本地 9 个锁定锚点、3 项 006 单测和真实 Chromium（含读取失败、不回退、历史独立节点及大整数流量）通过；完整 verify 到 PHP 前通过，本机无 PHP。未改后端、部署或 UAT。
- P04.5.1–2 / UI-08：007 用独立 React 行操作替换 006 占位。详情只读显示 node/scope/revision、Machine/历史独立归属、V5/V6+mode、发布意图、运行与 BigInt 流量；Machine 草稿复用 005 `/edit`，enabled/stopped 仅元数据编辑；复制只接受已启用 Machine Scope，固定 `relocate_draft=false` 且不复制凭证/流量/发布状态；生命周期和展示基线操作均有二次确认、精确身份/版本/序列响应校验。历史独立和退役节点只读，专用桥仅允许 `/copy`、`/state`、`/metadata`、`/usage/reset`，无原生 `/server/manage` 写入。本地 4 项 007 契约测试、30 项前端/表单/列表/契约测试、19 项注册器及 9 项事务测试和真实 Chromium 全通过；锁定构建语法、锚点与预检通过，verify 在本机因无 `php` 停在 PHP lint 步骤，exact-commit CI/UAT 未宣称通过。
- P04.6 / UI-09：活动 RC2 仅保留路由管理下方一个“Snell 扩展”入口，旧“Snell 扩展部署”按钮不进入 RC2 页面；服务器/节点旧控制器 DOM 仅隐藏 inert 供兼容，不形成可操作入口。移除 006 已失效的“007 待启用”占位，Machine 详情进入节点页后明确显示节点已按 SID 筛选、服务器列表仍为全部已启用 Snell 服务器。浏览器回归覆盖入口唯一性、旧按钮缺失、旧 DOM 不可见、无占位及上下文文案；exact-commit CI/UAT 待跑。

## P04.7 — UAT UI 优化
- P04.7.1：按 UAT 截图将 007 节点操作列改为 B5t 同款原生 Vst/Wst/Ust/$st/Zst/Fat 下拉及 50px 操作列，复用原生 responsive alert 确认组件；保持原有 revision、复制、reset、状态及只读规则，新增状态菜单与键盘/取消回归。该批及后续 P04.7.2–6 已由 502466e 的 exact-commit CI 验收；P04.7.7 已通过。旧 P05.2 构建 [#48225535558](https://github.com/vcdog/xboard-snell-extension/actions/runs/48225535558) 已成功，仅为 6b1edc9 历史候选，不含 P04.7；不自动部署。
- P04.7.2–3：原生协议色显隐开关及 revision-bound /publication；P04.7.4：版本/STLS 标签；P04.7.5：新鲜服务器/节点指标 Tooltip；P04.7.6：草稿 Shadow-TLS 配置交互和端口校验；P04.7.7：CI/候选重锁。禁止新增不支持的 V4、绕过就绪条件或改变后端计费。

- P04.7.2–4：006 显隐复用原生 oZt 与 sqt.snell (#8b5cf6)，007 仅允许已启用托管网络节点通过 /publication 写发布意图、明确确认、响应 revision+1、拒绝不就绪开启、允许取消待就绪；不乐观标记已发布，独立目录每30秒刷新，目录失败禁用显隐。Snell V5/V6 标签同主色，Shadow-TLS 用 STLS 青色标签（无 V4 开放）。增加发布拒绝、pending/ready、颜色和只读回归；已纳入 502466e 的 exact-commit CI 验收。

- P04.7.5：006 节点状态圆点复用原生 Yot/Xot/Qot Tooltip，悬浮时只读 /machine/status，Machine/Scope 15 秒共享缓存，校验身份、节点 revision、采样 TTL、数值范围；CPU/内存/磁盘取 Snell Machine 真实主机采样，用户/连接取对应节点真实 runtime，未上报/过期显式未知；无 native fallback，无新增写接口。新增纯函数及真实 bundle 悬浮/缓存回归；已纳入 502466e 的 exact-commit CI 验收。

- P04.7.6：005 表单明确 V4 暂未支持、V5/V6、Shadow-TLS v3、本地 TLS 握手端口与 SNI，草稿且后端 capability 可用才允许修改。同一 Machine/Scope 当前 NativeShadowTLS::networkPortsAvailable 要求多个 wrapped 节点共享同一握手端口和 SNI，公网节点端口各自独立。先执行 transport 本地校验再发 /edit，避免相同端口/无效 SNI 导致部分保存；服务端仍负责原生/Snell 端口占用与共享策略，后续 transport 拒绝时明确提示基础草稿已保存并刷新，不自动重试、不改变运行及发布。新增两项回归；已纳入 502466e 的 exact-commit CI 验收。

- P04.7.5-F1：`e4380d9` / `239bc21` 的 native UI CI（[#48247507070](https://github.com/vcdog/xboard-snell-extension/actions/runs/48247507070)、[#48247682667](https://github.com/vcdog/xboard-snell-extension/actions/runs/48247682667)）均在 `browser.cjs:323` 因 `23%` 匹配可视卡片和 `role=tooltip` 辅助副本而违反 Playwright strict mode；两次 Validate and build 均通过，P04.7.1–4 两项 CI 均通过。仅修改浏览器测试定位，排除辅助副本并明确断言首次及再次悬浮只有一张可视资源卡片；保留 CPU/内存/磁盘/连接数、按需读取、缓存复用、关闭断言。未改运行代码、候选锁、部署或计费，修复提交 502466e 的 exact-commit CI 已通过。

- P04.7.7 / P05.1-R2：`502466e631c6301ccf315d9cdd92429b683bbbea` 的 [Validate and build #48267770769](https://github.com/vcdog/xboard-snell-extension/actions/runs/48267770769) 与 [Snell RC2 native UI contract #48267770557](https://github.com/vcdog/xboard-snell-extension/actions/runs/48267770557) 均为同一源码 SHA、completed/success；P04.7.5-F1 已验收，P04.7.1–6 收口。候选锁更新为 `m6.9-uat-r5-rc2-ui1-502466e`；原 RC1 panel/Dockerfile、上游、Node/Core pin 及 13 个补丁顺序不变。已核对 RC1 release 471186577 的两架构 asset digest，未重新下载二进制。旧候选 6b1edc9 仅作历史证据。P05.2-R2 由锁文件变更触发独立离线构建，须核实对应 workflow 成功、artifact 与校验/来源证据后方可交付。仍非实际 UAT 验收，production_ready=false，live_uat_verified=false。

- P05.2-R2：锁定提交 `2b1e034` 的 [offline candidate #48269936967](https://github.com/vcdog/xboard-snell-extension/actions/runs/48269936967) completed/success；[Validate and build #48269936329](https://github.com/vcdog/xboard-snell-extension/actions/runs/48269936329)、[native UI #48269936931](https://github.com/vcdog/xboard-snell-extension/actions/runs/48269936931) 同样 success。构建日志确认 13 补丁、7 文件、archive reload、5 项 SHA256 校验成功。[Artifact 16267491900](https://github.com/vcdog/xboard-snell-extension/actions/runs/48269936967/artifacts/16267491900) 244301711 bytes，expires 2026-12-23，ZIP digest sha256:ea4fcf7667b5ef4e5d1ec26cf3ab72a7edac86e33e75c0186ddf403d070fdbe7。仅 runner 校验与 artifact 元数据已核实，未下载到实际 UAT。
- P05.3.1：新增 `scripts/uat-rc2-preflight.py`，复用已有 MariaDB/Redis 只读隔离校验；校验候选文件/锁/来源、实际 RC1 镜像与 journal before 指纹、UAT 身份及挂载冲突。实际 RC1 ID 不同必须停止，不能绕过或直接覆盖；自定义挂载、合并 Compose、备份、部署批准仍为单独门禁。增加独立测试并接入 Validate and build；当前提交 CI 待核查。下一步由运维在真实 UAT 主机执行只读预检，取得结果后才可进入部署，不触碰生产。
- P05.3.2-ARM64（测试部署完成）：`59fcb29a0dce710a9a2ecf8107fcf7b02ac8e7bb` 的 [Validate #48309772982](https://github.com/vcdog/xboard-snell-extension/actions/runs/48309772982)、[native UI #48309772963](https://github.com/vcdog/xboard-snell-extension/actions/runs/48309772963) 与 [ARM64 offline candidate #48309773196](https://github.com/vcdog/xboard-snell-extension/actions/runs/48309773196) 均 completed/success。Artifact [16285744114](https://github.com/vcdog/xboard-snell-extension/actions/runs/48309773196/artifacts/16285744114) 为 `rc2-xboard-test-offline-candidate-linux-arm64`，241152812 bytes，ZIP digest `sha256:e406995e01cd13233205f89f5e99c1f6fc4702c7ad66630f4750825117201ce2`；下载后 ZIP 与包内五项 SHA、锁、来源、`linux/arm64` 及 archive reload 证据均通过。应用源码仍精确固定为 `502466e`。
- 真实 ARM64 主机预检通过候选来源、实际 RC1 标签/架构/环境、全部 journal-before 指纹、MariaDB 11.4.14 隔离账号、Redis 8.10.3 与 9 个挂载检查；实际 RC1 ID `b72d96a...` 与 runner 重建 RC1 `74cb3de...` 不同，工具按设计拒绝直接部署。未绕过：在测试 staging 以锁定 `502466e` 源码和实际 RC1 为基础原生构建，13 补丁、recipe 与 7 个 after SHA 均逐项等同 artifact journal，得到主机候选 `77fa351...`。
- 仅在 `/acdata/dba_tools/Xboard/Xboard_test` 使用 base + snell + subscription-compat + candidate override 重建 `xboard_test-xboard-1`；未迁移、未升级 Node、未替换 DB/Redis，原 RC1 与数据卷保留，挂载指纹及三个只读订阅兼容挂载不变。17001 返回 200，Redis PONG，fatal 日志 0。18076 映射后的进程是容器内 `127.0.0.1:8076` Workerman WebSocket（内部可达并对普通 HTTP 返回 400），宿主直连不是有效 HTTP 健康检查；该映射/监听边界作为独立部署卫生项，不影响本次同源后台验收。
- 真实 Chrome 只读验收：路由管理下方恰好一个“Snell 扩展”，旧“Snell 扩展部署”入口为 0；服务器页 2 台/4 个未退役节点，节点页 6 条（4 启用、2 退役、3 已发布），显隐开关、V5/V6 标签、资源状态和原生节点操作下拉均可见，浏览器控制台 error 为 0。未执行真实写操作，因此 `live_uat_verified=false`、`production_ready=false` 仍保持。

## 下一步
1. 若要把 `live_uat_verified` 置为 true，另行批准并执行服务器/节点表单与受保护写操作的真实 UAT；本次只读页面验收不能替代。
2. 单独审计 18076 的宿主发布与容器 loopback WebSocket 监听是否仍需保留；不得与 P04.7 UI 发布混合修改。
3. 继续保持测试面板观察和 RC1 回滚能力；正式发布及生产变更仍未授权。

每次提交更新本文件：实际变更、证据链接、待办、阻塞项。未查证的状态写「未核实」，不要沿用过期 CI 结果。
