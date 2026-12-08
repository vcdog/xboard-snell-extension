# 补丁注册表（研发索引）

机器可读注册表：`ui/patches/manifest.json`，输入锁：`ui/patches/upstream.lock`，注册器：`ui/patches/registry.py`。已接入 RC2 构建；001、008、009、010、011、012、013 为 active；002–007 为 planned。013 只负责已有原生详情，不占用未来 004 服务器列表编号。

| ID | 任务/作用 | 现有实现或拟定位 | 依赖（拟） | 状态 |
|---|---|---|---|---|
| 001 | UI-01 入口与路由 | 001-navigation/patch.json | 基础 | 已迁移，CI 通过 |
| 002 | UI-05 节点计数 | 原生机器统计及后端契约待核实 | 001 | 待开发 |
| 003 | UI-06 服务器表单 | 原生 n3t，提交契约待核实 | 001 | 待开发 |
| 004 | UI-11 服务器列表 | 原生 B3t；详情由 013 实现 | 001,002,003 | 待开发 |
| 005 | UI-07 节点表单 | 原生表单定位/接口需复核 | 001,003 | 待开发 |
| 006 | UI-10 节点列表 | 原生列表及协议过滤待定位 | 001,005 | 待开发 |
| 007 | UI-08 节点操作 | 原生行操作与 Snell 安全接口 | 005,006 | 待开发 |
| 008 | 运行监控 | 008-monitor/{panel.html,render.js} | 012 | 已迁移，CI 通过 |
| 009 | 流量与对账 | 009-billing/{patch.json,panel.html,render.js,controller.js} | 012 | 已迁移，CI 通过 |
| 010 | 配置维护 | 010-maintenance/{panel.html,render.js,controller.js} | 012,013 | 已迁移，CI 通过 |
| 011 | UI-03/09 主题及响应式布局 | 011-theme/{patch.json,shell.css} | 012,013 | 已迁移，CI 待核实 |
| 012 | UI-02/09 五模块布局、路由生命周期、旧按钮移除 | 012-layout/patch.json 及 JS 片段 | 001 | 已迁移，CI 通过 |
| 013 | UI-04 原生服务器详情、只读状态与跳转 | 013-machine-detail/patch.json 及 JS 片段 | 012 | 已迁移，CI 通过 |

P01 已接入注册器；P02.2 增加替换/移除及声明式 JS 片段，构建按原有顺序拼装。P02.3 已迁移并移除旧模块文件，注册器新增 HTML 和纯片段补丁；共享刷新与运行闭包按原顺序组装，009 保留只读接口白名单。P02.4 已将 shell.css 原样迁入 011，注册器支持 CSS 片段，删除旧路径；构建产物等价测试和暗色/移动端计算样式断言已加入 CI。P03 完成独立测试、组合构建及回滚机制。`ui/tools/` 的 apply/rollback 尚未实现。

## 现有工具与构建
- `python3 ui/patches/registry.py --list` / `--plan 001`：只读查看注册状态及依赖顺序（不能部署单个补丁）。
- `python3 ui/patches/registry.py --check <RC1面板目录>`：检查锁定输入、活动补丁锚点；不写面板。
- `python3 -m unittest discover -s ui/patches -p 'test_*.py' -v`：注册器单测。
- `python3 ui/rc2/build.py <RC1面板目录> --check`：预检，不写文件。
- `python3 ui/rc2/build.py <RC1面板目录> --apply`：生成 overlay；仅在隔离构建目录执行。
- `ui/rc2/verify.py`、`ui/rc2/browser.cjs`、`.github/workflows/rc2-native-ui.yml`：锁定产物校验、浏览器模拟 API 验收。
- `deploy/xboard-test/Dockerfile.rc2-ui`、`compose.rc2-ui.yaml`：现有 UAT 构建入口。

新增补丁要求：固定输入指纹、精确唯一锚点、声明依赖、失败不发布、保留原始产物、单项及全量回归；不得将 6.52 MB bundle 提交为日常修改文件。回滚应以重新组合已验证补丁或切换原版本完成，不在运行中反复修改 minified 文件。
