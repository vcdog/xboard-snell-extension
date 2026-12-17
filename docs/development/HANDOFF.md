# 新会话开发交接入口

项目：vcdog/xboard-snell-extension  
当前面板分支 `feature/snell-rc2-v45-obfs-uat`

## 恢复上下文（只读必要信息）
1. 读取本文件、[DEVELOPMENT_STATUS](DEVELOPMENT_STATUS.md)；检查远程分支 HEAD 和对应 CI。
2. 按当前任务读取 [ARCHITECTURE](ARCHITECTURE.md)、[PATCH_REGISTRY](PATCH_REGISTRY.md) 的相关条目；需要定位原生组件时查 [UPSTREAM_ANCHORS](UPSTREAM_ANCHORS.md)。
3. 只获取当前补丁、相关函数、测试和必要后端契约。不要完整输出 bundle、重复全部 CI 日志或加载全量历史会话。失败日志优先提取失败步骤、错误、最小相关上下文。

## 当前交接

### 2026-12-17 · Snell 订阅节点标识（Xboard_test 试用）

在「系统设置 → 订阅设置」中，原生协议显示选项下方有独立开关。仅提供关闭和精简模式。未配置时默认精简，明确关闭的设置保持关闭。版本使用 ⁴、⁵、⁶，HTTP 混淆追加 ᴴ，Shadow-TLS v3 追加 ˢ。示例为奥地利①⁶ˢ、奥地利⑫⁴ᴴ。仅修改已授权的托管 Snell 订阅名称，保留面板原名和连接参数。切换后刷新订阅，核对节点与策略组成员同名。旧的手选策略可能需要重新选择一次。

标准适配器使用 `NativeSubscriptionLabels::name`。测试面板另有只读挂载的 Surge 和 ClashMeta 紧凑命名适配器，需在序号规范化后、重名处理前应用相同逻辑。使用 `python3 deploy/xboard-test/subscription-labels-compat.py SOURCE_DIR NEW_OUTPUT_DIR` 从未修改的兼容文件生成新副本。脚本校验原文件指纹，不覆盖输入。回退前先关闭开关，核对旧名称。回归入口为 `php panel/tests/subscription_labels_test.php` 和 `ui/rc2/browser.cjs`。

### 2026-12-16 · Surge 的 Shadow-TLS v3 节点参数

`Format::surge` 对通过现有校验并启用 Shadow-TLS v3 的条目下发 `reuse=true, tfo=true` 和 `test-url=http://www.gstatic.com/generate_204, test-timeout=10`。托管节点保留 `udp-relay=false`。普通 Snell、HTTP 混淆、Mihomo 和全局测速配置保持原样。无需变更节点二进制或数据库。

测试环境的单节点试验在 Surge iOS 上测得 198 ms，网页可访问。正式规则按传输配置生效，不依赖节点 ID、主机或端口。回归入口为 `php panel/tests/format_test.php`。部署后刷新订阅，核对每个启用 Shadow-TLS 的节点仅有一组测速参数，并检查普通节点未追加这些参数。

### 2026-12-15 · 原生服务器删除

基于 `84d66b9` 修复原生 `POST /server/machine/drop`。仅有历史心跳或已退役草稿的空服务器，在 Snell 心跳超过 60 秒、关闭接入或禁用原生服务器后可删除。未上报的空服务器仍可删除。保留 Scope 记录，关闭接入并清除可恢复凭证副本。尚有关联节点、维护或迁移、待对账或计费记录归属异常时返回 409。

曾激活的节点要先通过维护接口完成整机 `retire`，由节点端确认排空并通过账本核对。RC2 配置维护页目前仅查询状态。删除后保留历史结算、回执重放及审计记录，禁止再次启动维护。无新增迁移。回归入口为 `panel/tests/machine_drop_test.php` 和 `panel/tests/native_machine_product_e2e.py`。

### 2026-12-15 · 测试面板开启 Snell V4 草稿

在下方 WSS 部署的六个 Compose 文件之后追加同目录的 `compose.v45-drafts.yaml`。唯一变化为测试面板 `XSE_NATIVE_V45_OBFS=true`。保留这层配置才能在重新部署后继续选择 V4。仅回退 V4 时去掉此层并保留 WSS 镜像层。回退 WSS 镜像时应同时去掉这两层。

已在真实测试后台「节点管理 → 添加节点 → 协议类型 Snell → Snell 版本」核对 V4、V5、V6，选中 V4 后显示 HTTP 混淆，未提交节点。原有 nod8 已恢复 WSS 和 HTTPS 通信。新增的 Chromium 回归用例同时覆盖开关关闭和开启。保持 `XSE_NATIVE_V45_OBFS_SUBSCRIPTIONS` 关闭，真实客户端和订阅验收见 [V4/V5 测试计划](RC2-V45-HTTP-OBFS.md)。

### 2026-12-15 · 独立 Snell WSS 和节点自动发现

面板基于 `8f70e1c`，Node 的 `feature/snell-rc2-v45-obfs-node` 已通过 `09b190d` 合入 HTTP/1.1 Upgrade 修复 `1e00231`，核心沿用 `fc0e998`。本次新增的自动发现和开关代码来自本地工作区，尚未提交或推送。测试镜像标签 `watch-auto-c99293e6fadf` 和节点版本 `8cda0548a4e0` 分别是构建清单和工作区源码指纹，不能作为 Git 提交检出。

测试后台「系统管理 → 系统配置 → 节点配置」显示两个独立开关。已登录 Chrome 实测关闭后提示 HTTPS 轮询，再开启后恢复 1 个节点。原生 WS 保持关闭，未登录 GET 和 POST 均返回 403。外网后台脚本 SHA-256 与测试镜像内一致，前缀为 `1501056d4bbc`。

真实 nod8 分别用省略 `watch`、保留原有 `watch: true` 跑通关闭、HTTPS 持续更新、重连和 WSS 状态上报。两轮空 `sync.config` 通知后，分别在 516 ms 和 522 ms 观察到 HTTPS 心跳更新，采样间隔为 500 ms。节点原配置已按字节恢复，开关切换期间无需重启，原生节点进程未变。未做真实用户变更、扣费测试或生产部署。

测试 Compose 在原有五个文件之后追加 `.xse-uat-staging/watch-panel-c99293e6fadf/compose.watch-auto.yaml`，仅更换 xboard 镜像。回滚时核对当前 Compose 链，保留原有跳过迁移的启动脚本，去掉最后一层并恢复上一版 `df8117c` 测试镜像。nod8 原二进制及配置备份在 `/var/backups/xse-watch-8cda0548a4e0`。回滚须先正常停止 Snell 服务并确认无恢复标记，保留所有账本。配置约定见 [Snell Watch](../../deploy/xboard-test/SNELL-WATCH.md)。后续发布前需锁定提交并运行独立 CI，尤其是 Laravel 端到端用例。

## 历史交接
P04.7.8 / P05.3.3（2026-12-10）已部署测试：源码 `708f2460b7ff9671e26e426c57402ef40864a600` 两项 CI 全绿；锁定提交 `283ad21` 三项 CI 全绿，ARM64 artifact 16351323709 / run #48442467487 已在本地完整校验。主机以实际 RC1 `b72d96a...` 原生构建，13 补丁/recipe/7 输出 SHA 与 runner 一致；`xboard_test-xboard-1` 现为镜像 `df4b47c...`，外网后台入口 bundle `a41a9657...`。HTTP 200、Redis PONG、迁移账本及原 9 个挂载/端口/环境/兼容文件均保持，启动 fatal 0。新增测试-only 只读 entrypoint guard 跳过含迁移的自动 `xboard:update`，保留其余初始化与 supervisor，清理 config/view 缓存。私有 DB/Compose/env 备份、旧镜像、辅助脚本和证据在 `/acdata/dba_tools/Xboard/Xboard_test/.xse-uat-staging/arm64-283ad21/`；回滚前核对输入指纹，恢复旧 RC2 时继续使用 guard 并独立验健康。未做真实节点写操作或已登录浏览器视觉验收；live_uat_verified/production_ready 仍 false，生产未触碰。

P04.7.8 UI 内容：按截图重点对齐显隐、节点、操作三列；修复 011 主题覆盖原生控件的问题，显隐恢复单行开关，节点恢复圆点+单行名称，协议/运行信息移入资源卡，操作恢复无边框省略号。发布确认/revision、监控身份/TTL、受限菜单不变。35 Node + 28 Python 单测及真实锁定 bundle Chromium 全流程通过（含浅色、深色/移动端、悬浮、操作和 RC1 回退）；当前源码 CI 已通过完整 PHP 与构建验证。

P04.2-F3 已定位并修复：空必填字段在开关点击期间触发 blur 校验，错误文本插入造成按钮在 pointerdown/up 之间移动，React onClick 丢失；003 现在仅对鼠标左键 pointer-down capture 调用 preventDefault，实际切换仍由 click 完成，键盘与触摸不变。本地锁定 bundle Chromium 已通过。

P04.3.1–3 / UI-07：005 已激活。v5t 原生弹窗增加 Snell 类型、V5/V6 字段、仅合格 Machine Scope 的服务器选择及独立资源桥。普通协议保持原 qL 载荷且不读取 Snell API；Snell 新增只走 `/create`，未使用草稿走 revision-checked `/edit`，Shadow-TLS 变化随后走 `/transport/draft`，enabled/stopped 仅走 `/metadata`，跨原生/Snell 转换被阻断，不隐式激活或发布。

P04.4.1–2 / UI-10：006 已激活。复用 X5t/Q5t/HGt/Z5t 原生表格壳；Snell 目录仅走有界 `/snell/product/index` 和独立缓存，提供 Machine/权限组/状态/搜索、发布与运行状态、BigInt 流量和汇总。原生选择、批量、排序及 B5t 写操作被移除，旧节点 DOM 隐藏 inert。9 个锁定锚点、3 项 006 单测和真实 Chromium 本地通过，失败路径不回退 `/server/manage/getNodes`。

P04.5.1–2 / UI-08：007 已激活。新增 `ui/patches/007-node-actions/`，以独立 React 行操作提供只读详情、005 草稿编辑入口、enabled/stopped 元数据编辑、受限复制、stop/enable/retire 和展示基线 reset。所有专用写入使用 scope/node/revision（reset 另带 expected_sequence），响应校验身份、版本、目标状态、display-only 和来源身份；确认框明确退役先停止、保留账单/审计证据且不链式操作。直达节点页打开复制时始终刷新 Machine/Scope 目录并通过 005 eligible 规则筛选；历史独立/退役只读，无原生写接口。4 项 007 契约测试、完整 30 项 JS 回归、注册器/事务测试和真实 Chromium 本地通过；完整 verify 已过锁定构建、005–007 锚点和语法，因本机无 `php` 停在 PHP lint，exact-commit CI/UAT 尚未运行，不宣称 CI/UAT 通过。

P04.6 / UI-09：RC2 活动页面只保留一个“Snell 扩展”菜单入口，旧“Snell 扩展部署”按钮被构建补丁移除；隐藏 inert 的服务器/节点旧 DOM 只供控制器兼容。006 的 007 计划占位已移除，Machine 上下文文案与实际按 SID 过滤的节点列表一致。该批次 exact-commit CI 已全绿；进入 P05.1/P05.2。

## P05.1 — 已验收源码锁定（2026-12-09）
- RC2 代码基线 `6b1edc91d169800a25dfc90861a8fc5920ad42bb`；[Validate and build #48215962330](https://github.com/vcdog/xboard-snell-extension/actions/runs/48215962330) 与 [Snell RC2 native UI contract #48215962331](https://github.com/vcdog/xboard-snell-extension/actions/runs/48215962331) 的同一 head SHA 均 success。P04 / UI-01–11、001–013 全部通过该自动化门禁（真实锁定 bundle + 模拟 API，非真实 UAT）。
- 机器可读候选输入：[rc2-candidate.lock.json](../../deploy/xboard-test/rc2-candidate.lock.json)。本次锁的是实际通过 CI 的应用源码，而非后续维护文档提交。RC1 面板基线 a178e38 与该源码的 `panel/` 和 RC1 Dockerfile 无差异。
- Node/Core 与已发布的 RC1 prerelease 保持原 pin，已核查 release 471186577 的 AMD64/ARM64 资产 digest 与版本锁一致（未重新下载二进制）。不新增迁移、计费变更或节点升级。
- P05.2：离线候选镜像及校验/来源证据；构建成功、产物校验、实际 UAT 主机镜像/自定义挂载预检是不同门禁。P05.3 之前不部署，不触碰 DB、Redis、生产、真实用户。正式 UAT 尚未运行，production_ready=false。

## P05.2 当前交接
候选构建脚本与独立 Actions Workflow 已提交；按锁定的 6b1edc9 源码构建 RC1+RC2，输出离线镜像、SHA256、journal、来源证据及专用 Compose override。只在 GitHub runner 构建，不运行服务、不发布。实际构建结果必须核查该次 workflow 和 artifact；未确认成功前不得写作候选包已交付。P05.3 实际主机预检、备份与部署仍需批准。

## 当前任务：P04.7 — UAT UI 优化
P04.7.1：按 UAT 截图将 007 节点操作列改为 B5t 同款原生 Vst/Wst/Ust/$st/Zst/Fat 下拉及 50px 操作列，复用原生 responsive alert 确认组件；保持原有 revision、复制、reset、状态及只读规则，新增状态菜单与键盘/取消回归。该批及后续 P04.7.2–6 已由 502466e 的 exact-commit CI 验收；P04.7.7 已通过。旧 P05.2 构建 [#48225535558](https://github.com/vcdog/xboard-snell-extension/actions/runs/48225535558) 已成功，仅为 6b1edc9 历史候选，不含 P04.7；不自动部署。

P04.7.2–4：006 显隐复用原生 oZt 与 sqt.snell (#8b5cf6)，007 仅允许已启用托管网络节点通过 /publication 写发布意图、明确确认、响应 revision+1、拒绝不就绪开启、允许取消待就绪；不乐观标记已发布，独立目录每30秒刷新，目录失败禁用显隐。Snell V5/V6 标签同主色，Shadow-TLS 用 STLS 青色标签（无 V4 开放）。增加发布拒绝、pending/ready、颜色和只读回归；已纳入 502466e 的 exact-commit CI 验收。

P04.7.5：006 节点状态圆点复用原生 Yot/Xot/Qot Tooltip，悬浮时只读 /machine/status，Machine/Scope 15 秒共享缓存，校验身份、节点 revision、采样 TTL、数值范围；CPU/内存/磁盘取 Snell Machine 真实主机采样，用户/连接取对应节点真实 runtime，未上报/过期显式未知；无 native fallback，无新增写接口。新增纯函数及真实 bundle 悬浮/缓存回归；已纳入 502466e 的 exact-commit CI 验收。

P04.7.6：005 表单明确 V4 暂未支持、V5/V6、Shadow-TLS v3、本地 TLS 握手端口与 SNI，草稿且后端 capability 可用才允许修改。同一 Machine/Scope 当前 NativeShadowTLS::networkPortsAvailable 要求多个 wrapped 节点共享同一握手端口和 SNI，公网节点端口各自独立。先执行 transport 本地校验再发 /edit，避免相同端口/无效 SNI 导致部分保存；服务端仍负责原生/Snell 端口占用与共享策略，后续 transport 拒绝时明确提示基础草稿已保存并刷新，不自动重试、不改变运行及发布。新增两项回归；已纳入 502466e 的 exact-commit CI 验收。

P04.7.5-F1：`e4380d9` / `239bc21` 的 native UI CI（[#48247507070](https://github.com/vcdog/xboard-snell-extension/actions/runs/48247507070)、[#48247682667](https://github.com/vcdog/xboard-snell-extension/actions/runs/48247682667)）均在 `browser.cjs:323` 因 `23%` 匹配可视卡片和 `role=tooltip` 辅助副本而违反 Playwright strict mode；两次 Validate and build 均通过，P04.7.1–4 两项 CI 均通过。仅修改浏览器测试定位，排除辅助副本并明确断言首次及再次悬浮只有一张可视资源卡片；保留 CPU/内存/磁盘/连接数、按需读取、缓存复用、关闭断言。未改运行代码、候选锁、部署或计费，修复提交 502466e 的 exact-commit CI 已通过。

P04.7.7 / P05.1-R2：`502466e631c6301ccf315d9cdd92429b683bbbea` 的 [Validate and build #48267770769](https://github.com/vcdog/xboard-snell-extension/actions/runs/48267770769) 与 [Snell RC2 native UI contract #48267770557](https://github.com/vcdog/xboard-snell-extension/actions/runs/48267770557) 均为同一源码 SHA、completed/success；P04.7.5-F1 已验收，P04.7.1–6 收口。候选锁更新为 `m6.9-uat-r5-rc2-ui1-502466e`；原 RC1 panel/Dockerfile、上游、Node/Core pin 及 13 个补丁顺序不变。已核对 RC1 release 471186577 的两架构 asset digest，未重新下载二进制。旧候选 6b1edc9 仅作历史证据。P05.2-R2 由锁文件变更触发独立离线构建，须核实对应 workflow 成功、artifact 与校验/来源证据后方可交付。仍非实际 UAT 验收，production_ready=false，live_uat_verified=false。

P05.2-R2：锁定提交 `2b1e034` 的 [offline candidate #48269936967](https://github.com/vcdog/xboard-snell-extension/actions/runs/48269936967) completed/success；[Validate and build #48269936329](https://github.com/vcdog/xboard-snell-extension/actions/runs/48269936329)、[native UI #48269936931](https://github.com/vcdog/xboard-snell-extension/actions/runs/48269936931) 同样 success。构建日志确认 13 补丁、7 文件、archive reload、5 项 SHA256 校验成功。[Artifact 16267491900](https://github.com/vcdog/xboard-snell-extension/actions/runs/48269936967/artifacts/16267491900) 244301711 bytes，expires 2026-12-23，ZIP digest sha256:ea4fcf7667b5ef4e5d1ec26cf3ab72a7edac86e33e75c0186ddf403d070fdbe7。仅 runner 校验与 artifact 元数据已核实，未下载到实际 UAT。

P05.3.1：新增 `scripts/uat-rc2-preflight.py`，复用已有 MariaDB/Redis 只读隔离校验；校验候选文件/锁/来源、实际 RC1 镜像与 journal before 指纹、UAT 身份及挂载冲突。实际 RC1 ID 不同必须停止，不能绕过或直接覆盖；自定义挂载、合并 Compose、备份、部署批准仍为单独门禁。增加独立测试并接入 Validate and build；当前提交 CI 待核查。下一步由运维在真实 UAT 主机执行只读预检，取得结果后才可进入部署，不触碰生产。

P05.3.2-ARM64 已完成测试部署：`59fcb29` 三项 CI 全绿，artifact 16285744114 / ZIP digest `e406995e...1ce2` 已下载并完成包内校验。真实主机预检确认 runner RC1 ID 与实际 RC1 不同后拒绝直接覆盖；随后严格以实际 RC1 + 锁定 `502466e` 原生构建，journal/recipe/7 个输出 SHA 与 artifact 一致，测试容器运行主机候选 `77fa351...`。Compose、数据卷和 3 个订阅兼容只读挂载保持不变，无迁移/Node/DB/Redis 变更。Chrome 只读验收单一左侧入口、2 台服务器、6 个节点、显隐/标签/资源/操作下拉及零控制台错误；未做真实写操作，`live_uat_verified=false`、`production_ready=false`。18076 是容器 loopback WebSocket 与宿主发布边界的独立待审计项；生产未触碰。

## 操作边界
- 原生主体、单一左侧入口（路由管理下方）、五模块、上下文集成；原生组件尽量复用。
- 锁定上游，最小增量、精确锚点、失败即停止。保留 RC1 fallback，不修改原始 bundle。
- 不触碰生产、真实用户数据、计费状态、迁移或运行组件；UAT 部署需现有流程及明确许可。
- 开发分支小批次原子提交；避免重写共享历史。必须区分已提交、CI 通过、真实 UAT 通过。不凭历史 CI 推断当前 HEAD。
- 每批结束更新状态、补丁/锚点（如变更）、本文件下一步；只保留最新交接，历史通过 Git 查阅。不要写入密钥、PSK、token、安装凭证或真实用户数据。

## 新会话直接复制
> 继续 vcdog/xboard-snell-extension 的 feature/snell-m69-r5-rc2-ui 分支。先读取 docs/development/HANDOFF.md 与 DEVELOPMENT_STATUS.md，核查当前 HEAD/CI；按下一待开发补丁继续。只读取相关代码、做最小可回滚修改，提交并更新轻量文档。回复仅需变更、Commit、CI、阻塞及下一任务，不重复完整方案。

RC2 V4/V5 HTTP obfs 独立候选：见 [实施与验收边界](RC2-V45-HTTP-OBFS.md)。

### Shadow-TLS 单端口连接质量监控

- 候选配对为 sing-box `c912a5b`、Xboard-Node `de33046`。先更新面板的 HTTPS 和 Snell Watch 接收端，再更新节点。回退时先还原节点。旧内核仍可上报基础计数。无需数据库迁移。
- 后台「Snell 扩展 → 运行监控」按监听实例显示累计数据。节点列表的资源提示显示摘要。只有当前传输代次且缓存未过期时才展示质量指标。监听重启清零，点击刷新获取最新上报。
- 成功率为外层已验证交接数除以交接与失败之和。进行中、维护取消、准入拒绝单列。平均耗时从 TCP 接入到外层验证交接，按成功样本计算。内层认证前失败与外层失败分开统计，超时、断开和其他失败均不推断为特定密码错误。
- Linux 在关闭前读取客户端方向 TCP_INFO，连接重传率为出现过本机发送重传的连接数除以成功采样的已关闭连接数。缺样显示暂无数据。长连接关闭后才计入，无法反映客户端发送方向的重传或链路丢包率。
- 遥测仅包含聚合数字。没有新增端口、额外握手服务、用户标识或密钥字段，不用于授权和扣量。

### 服务器详情的关联节点

- 在原生关联表内合并原生清单和当前服务器的 Snell 状态清单。启用数按配置计算，包含已停止节点的总数与服务器列表口径一致。退役节点不计入。
- Snell 行复用传输标签和带版本校验的启停确认。维护入口仅跳转到该服务器的维护查询，禁止通过原生接口绑定或解绑 Snell。原生关联、启停、解绑保持原流程。
- 前端和后端一起升级。测试环境 SID 15 预检只有 3 个 Snell 节点，未修改绑定。混合清单、停用确认、查询失败与恢复、仅原生和仅 Snell 路由由浏览器合成数据覆盖。
