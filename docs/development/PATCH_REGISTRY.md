# 补丁注册表（研发索引）

RC2 构建使用注册表 `ui/patches/manifest.json`、输入锁 `ui/patches/upstream.lock` 和注册器 `ui/patches/registry.py`。001–014 均为 active，整组构建和部署。

| ID | 任务/作用 | 现有实现或拟定位 | 依赖（拟） | 状态 |
|---|---|---|---|---|
| 001 | UI-01 入口与路由 | 001-navigation/patch.json | 基础 | 已迁移，CI 通过 |
| 002 | UI-05 节点计数 | 002-server-count/patch.json；原生 MachineController.fetch 的 `servers_count` | 001 | CI 通过 |
| 003 | UI-06 服务器表单 | 003-server-form/{patch.json,native-form.js,bridge.js,test_form.cjs}；n3t/TT | 001,012 | F3 已修复并通过本地真实 Chromium；锁定 CI 通过 |
| 004 | UI-11 服务器列表 | 004-server-list/{patch.json,native-list.js,bridge.js,test_list.cjs}；F3t/j3t/HGt/r3t/h3t | 002,003,012,013 | 本地真实 Chromium 通过；锁定 CI 通过 |
| 005 | UI-07 节点表单 | 005-node-form/{patch.json,anchors.json,contract.js,node-form.js,bridge.js,test_contract.cjs,test_form.cjs,verify_anchors.cjs}；v5t/rqt/o5t/qL | 001,003 | P04.3.1–3 已接线并激活；本地锁定产物与 Chromium 通过，锁定 CI 通过 |
| 006 | UI-10 节点列表 | 006-node-list/{patch.json,anchors.json,native-list.js,bridge.js,test_list.cjs,verify_anchors.cjs}；X5t/Q5t/HGt/Z5t/v5t | 001,004,005,012 | P04.4.1–2 已接线并激活；本地锁定产物与 Chromium 通过，锁定 CI 通过 |
| 007 | UI-08 节点操作 | 007-node-actions/{patch.json,contract.js,actions.js,bridge.js,test_contract.cjs,verify_anchors.cjs}；原生行操作与 Snell 安全接口 | 005,006 | P04.5.1–2 已接线并激活；本地 Chromium/契约通过，锁定 CI 通过；UAT 待跑 |
| 008 | 运行监控 | 008-monitor/{panel.html,render.js} | 012 | 已迁移，CI 通过 |
| 009 | 流量与对账 | 009-billing/{patch.json,panel.html,render.js,controller.js} | 012 | 已迁移，CI 通过 |
| 010 | 配置维护 | 010-maintenance/{panel.html,render.js,controller.js} | 012,013 | 已迁移，CI 通过 |
| 011 | UI-03/09 主题及响应式布局 | 011-theme/{patch.json,shell.css} | 012,013 | 已迁移，CI 通过 |
| 012 | UI-02/09 五模块布局、路由生命周期、旧按钮移除 | 012-layout/patch.json 及 JS 片段 | 001 | 已迁移，CI 通过 |
| 013 | UI-04 原生服务器详情、只读状态与跳转 | 013-machine-detail/patch.json 及 JS 片段 | 012 | 已迁移，CI 通过 |
| 014 | 原生 WebSocket 设置页的独立 Snell WSS 开关 | 014-watch-settings/{patch.json,settings.js,bridge.js} | 013 | 锁定前端 Chromium 通过，已部署测试环境 |

P01 已接入注册器；P02.2 增加替换/移除及声明式 JS 片段，构建按原有顺序拼装。P02.3 已迁移并移除旧模块文件，注册器新增 HTML 和纯片段补丁；共享刷新与运行闭包按原顺序组装，009 保留只读接口白名单。P02.4 已将 shell.css 原样迁入 011，注册器支持 CSS 片段。P03 的只读验证、完整组合和日志回滚已通过历史 CI。F3 已确认服务器开关失败源于必填字段 blur 校验导致 pointerdown/up 间布局重排，并以仅鼠标左键的 pointer-down capture 阻止该重排；键盘和触摸路径保留。005 只在显式选择 Snell 后加载扩展资源；006 使用独立 Snell 查询且移除原生写操作，普通 qL 和原生节点列表不受影响。

## 当前 CI 状态（2026-12-09）
锁定应用源码 `6b1edc91d169800a25dfc90861a8fc5920ad42bb` 的 [构建 CI #48215962330](https://github.com/vcdog/xboard-snell-extension/actions/runs/48215962330) 与 [原生 UI CI #48215962331](https://github.com/vcdog/xboard-snell-extension/actions/runs/48215962331) 已全绿；表中旧的 CI 待跑为历史开发状态。真实 UAT 仍待验收；001–013 仍必须完整组合，不能独立热部署。

P04.7.1：007 改用锁定 B5t 同款原生菜单与独立确认弹窗；006 操作列恢复 50px；业务契约不变。新 HEAD CI 待核实。

P04.7.2–4：006 显隐复用原生 oZt 与 sqt.snell (#8b5cf6)，007 仅允许已启用托管网络节点通过 /publication 写发布意图、明确确认、响应 revision+1、拒绝不就绪开启、允许取消待就绪；不乐观标记已发布，独立目录每30秒刷新，目录失败禁用显隐。Snell V5/V6 标签同主色，Shadow-TLS 用 STLS 青色标签（无 V4 开放）。增加发布拒绝、pending/ready、颜色和只读回归；本批 CI 待核实。

P04.7.5：006 节点状态圆点复用原生 Yot/Xot/Qot Tooltip，悬浮时只读 /machine/status，Machine/Scope 15 秒共享缓存，校验身份、节点 revision、采样 TTL、数值范围；CPU/内存/磁盘取 Snell Machine 真实主机采样，用户/连接取对应节点真实 runtime，未上报/过期显式未知；无 native fallback，无新增写接口。新增纯函数及真实 bundle 悬浮/缓存回归；待 exact-commit CI。

P04.7.6：005 表单明确 V4 暂未支持、V5/V6、Shadow-TLS v3、本地 TLS 握手端口与 SNI，草稿且后端 capability 可用才允许修改。同一 Machine/Scope 当前 NativeShadowTLS::networkPortsAvailable 要求多个 wrapped 节点共享同一握手端口和 SNI，公网节点端口各自独立。先执行 transport 本地校验再发 /edit，避免相同端口/无效 SNI 导致部分保存；服务端仍负责原生/Snell 端口占用与共享策略，后续 transport 拒绝时明确提示基础草稿已保存并刷新，不自动重试、不改变运行及发布。新增两项回归；待 exact-commit CI。

## 现有工具与构建
- `python3 ui/patches/registry.py --list` / `--plan 001`：只读查看注册状态及依赖顺序（不能部署单个补丁）。
- `python3 ui/patches/registry.py --check <RC1面板目录>`：检查锁定输入、活动补丁锚点；不写面板。
- `python3 -m unittest discover -s ui/patches -p 'test_*.py' -v`：注册器单测。
- `python3 ui/rc2/build.py <RC1面板目录> --check`：预检，不写文件。
- `python3 ui/patches/registry.py --check <RC1面板目录> --patch 009`：只读验证单补丁及依赖；可重复 --patch 组合，输出目标和片段 SHA256，不生成可部署页面。
- `python3 ui/rc2/build.py <RC1面板目录> --apply`：完整 RC2 组合构建；也可显式选择覆盖十三个活动补丁的依赖闭包，不接受缺项组合。
- `python3 ui/rc2/build.py <RC1面板目录> --status`：读取 `.xse-rc2-ui/journal.json`，校验受管文件与备份；unmanaged 不表示一定为 RC1。
- `python3 ui/rc2/build.py <RC1面板目录> --rollback`：离线恢复原 config/admin、UI-05 控制器与权限、清除受管新增文件；漂移拒绝，不清除无关文件。重复应用拒绝，异常可通过日志恢复。
- `python3 -m unittest discover -s ui/rc2 -p 'test_transaction.py' -v`：合成文件故障注入测试。
- 以上构建/回滚只允许在隔离离线构建目录使用，禁止在运行中的容器执行。十三个活动补丁共同构建，不支持独立热部署；UAT 仍按镜像/开关回滚。
- `ui/rc2/verify.py`、`ui/rc2/browser.cjs`、`.github/workflows/rc2-native-ui.yml`：锁定产物校验、浏览器模拟 API 验收。
- `deploy/xboard-test/Dockerfile.rc2-ui`、`compose.rc2-ui.yaml`：现有 UAT 构建入口。

新增补丁要求：固定输入指纹、精确唯一锚点、声明依赖、失败不发布、保留原始产物、单项及全量回归；不得将 6.52 MB bundle 提交为日常修改文件。回滚应以重新组合已验证补丁或切换原版本完成，不在运行中反复修改 minified 文件。
