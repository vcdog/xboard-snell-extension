# 补丁注册表（研发索引）

机器可读注册表：`ui/patches/manifest.json`，输入锁：`ui/patches/upstream.lock`，注册器：`ui/patches/registry.py`。已接入 RC2 构建；001–004、008–013 为 active；005–007 为 planned。013 继续负责原生详情扩展。

| ID | 任务/作用 | 现有实现或拟定位 | 依赖（拟） | 状态 |
|---|---|---|---|---|
| 001 | UI-01 入口与路由 | 001-navigation/patch.json | 基础 | 已迁移，CI 通过 |
| 002 | UI-05 节点计数 | 002-server-count/patch.json；原生 MachineController.fetch 的 `servers_count` | 001 | CI 通过 |
| 003 | UI-06 服务器表单 | 003-server-form/{patch.json,native-form.js,bridge.js,test_form.cjs}；n3t/TT | 001,012 | 已实现，F2 浏览器 CI 失败；F3 生命周期待验 |
| 004 | UI-11 服务器列表 | 004-server-list/{patch.json,native-list.js,bridge.js,test_list.cjs}；F3t/j3t/HGt/r3t/h3t | 002,003,012,013 | 已实现，F2 浏览器 CI 未完成；F3 待验 |
| 005 | UI-07 节点表单 | 005-node-form/{anchors.json,contract.js,verify_anchors.cjs,test_contract.cjs} | 001,003 | P04.3.1 契约与锚点完成；planned，P04.3.2 接线待开发 |
| 006 | UI-10 节点列表 | 原生列表及协议过滤待定位 | 001,005 | 待开发 |
| 007 | UI-08 节点操作 | 原生行操作与 Snell 安全接口 | 005,006 | 待开发 |
| 008 | 运行监控 | 008-monitor/{panel.html,render.js} | 012 | 已迁移，CI 通过 |
| 009 | 流量与对账 | 009-billing/{patch.json,panel.html,render.js,controller.js} | 012 | 已迁移，CI 通过 |
| 010 | 配置维护 | 010-maintenance/{panel.html,render.js,controller.js} | 012,013 | 已迁移，CI 通过 |
| 011 | UI-03/09 主题及响应式布局 | 011-theme/{patch.json,shell.css} | 012,013 | 已迁移，CI 通过 |
| 012 | UI-02/09 五模块布局、路由生命周期、旧按钮移除 | 012-layout/patch.json 及 JS 片段 | 001 | 已迁移，CI 通过 |
| 013 | UI-04 原生服务器详情、只读状态与跳转 | 013-machine-detail/patch.json 及 JS 片段 | 012 | 已迁移，CI 通过 |

P01 已接入注册器；P02.2 增加替换/移除及声明式 JS 片段，构建按原有顺序拼装。P02.3 已迁移并移除旧模块文件，注册器新增 HTML 和纯片段补丁；共享刷新与运行闭包按原顺序组装，009 保留只读接口白名单。P02.4 已将 shell.css 原样迁入 011，注册器支持 CSS 片段，删除旧路径；构建产物等价测试和暗色/移动端计算样式断言已加入 CI。P03 在既有 registry.py/build.py 上实现只读选补丁验证、完整组合和日志回滚，不另建重复工具目录。P03 CI 已通过；UI-05 新增锁定的原生控制器锚点，CI 已通过。UI-06/11 仅变更前端与构建组合，保留 002 控制器与 config 输出。F2 浏览器 CI 失败；F3 仅调整 003 原生新增弹窗打开事件初始化及表单单测，保留原浏览器断言、注册器与部署组合；暂停浏览器验收。

## 现有工具与构建
- `python3 ui/patches/registry.py --list` / `--plan 001`：只读查看注册状态及依赖顺序（不能部署单个补丁）。
- `python3 ui/patches/registry.py --check <RC1面板目录>`：检查锁定输入、活动补丁锚点；不写面板。
- `python3 -m unittest discover -s ui/patches -p 'test_*.py' -v`：注册器单测。
- `python3 ui/rc2/build.py <RC1面板目录> --check`：预检，不写文件。
- `python3 ui/patches/registry.py --check <RC1面板目录> --patch 009`：只读验证单补丁及依赖；可重复 --patch 组合，输出目标和片段 SHA256，不生成可部署页面。
- `python3 ui/rc2/build.py <RC1面板目录> --apply`：完整 RC2 组合构建；也可显式选择覆盖十个活动补丁的依赖闭包，不接受缺项组合。
- `python3 ui/rc2/build.py <RC1面板目录> --status`：读取 `.xse-rc2-ui/journal.json`，校验受管文件与备份；unmanaged 不表示一定为 RC1。
- `python3 ui/rc2/build.py <RC1面板目录> --rollback`：离线恢复原 config/admin、UI-05 控制器与权限、清除受管新增文件；漂移拒绝，不清除无关文件。重复应用拒绝，异常可通过日志恢复。
- `python3 -m unittest discover -s ui/rc2 -p 'test_transaction.py' -v`：合成文件故障注入测试。
- 以上构建/回滚只允许在隔离离线构建目录使用，禁止在运行中的容器执行。十个活动补丁共同构建，不支持独立热部署；UAT 仍按镜像/开关回滚。
- `ui/rc2/verify.py`、`ui/rc2/browser.cjs`、`.github/workflows/rc2-native-ui.yml`：锁定产物校验、浏览器模拟 API 验收。
- `deploy/xboard-test/Dockerfile.rc2-ui`、`compose.rc2-ui.yaml`：现有 UAT 构建入口。

新增补丁要求：固定输入指纹、精确唯一锚点、声明依赖、失败不发布、保留原始产物、单项及全量回归；不得将 6.52 MB bundle 提交为日常修改文件。回滚应以重新组合已验证补丁或切换原版本完成，不在运行中反复修改 minified 文件。
