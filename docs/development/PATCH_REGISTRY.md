# 补丁注册表（研发索引）

机器可读注册表：`ui/patches/manifest.json`，输入锁：`ui/patches/upstream.lock`，注册器：`ui/patches/registry.py`。已接入 RC2 构建，001 为首个 active 补丁（导航与路由），002–011 为 planned；其余既有功能仍由 `ui/rc2/` 实现。

| ID | 任务/作用 | 现有实现或拟定位 | 依赖（拟） | 状态 |
|---|---|---|---|---|
| 001 | UI-01/02、UI-09 入口 | 001-navigation/patch.json（导航/路由）；其余 build.py / native-components.js / controller.js | 基础 | 首批已迁移，CI 待核实 |
| 002 | UI-05 节点计数 | 原生机器统计及后端契约待核实 | 001 | 待开发 |
| 003 | UI-06 服务器表单 | 原生 n3t，提交契约待核实 | 001 | 待开发 |
| 004 | UI-11 服务器列表及 UI-04 详情 | 原生 B3t / A3t、现有只读卡片 | 001,002,003 | 部分已有，列表待开发 |
| 005 | UI-07 节点表单 | 原生表单定位/接口需复核 | 001,003 | 待开发 |
| 006 | UI-10 节点列表 | 原生列表及协议过滤待定位 | 001,005 | 待开发 |
| 007 | UI-08 节点操作 | 原生行操作与 Snell 安全接口 | 005,006 | 待开发 |
| 008 | 运行监控 | modules.html / controller.js | 001 | 已有只读，待拆分 |
| 009 | 流量与对账 | modules.html / controller.js | 001 | 已有只读，待拆分 |
| 010 | 配置维护 | modules.html / controller.js | 001 | 部分已有，待拆分 |
| 011 | UI-03/09 主题 | shell.css | 001 | 已有，待拆分 |

P01 已接入插入型锚点注册器；P02 迁移其余现有模块，按需扩展替换/片段组合能力；P03 完成独立测试及回滚机制。`ui/tools/` 的 apply/rollback 尚未实现。

## 现有工具与构建
- `python3 ui/patches/registry.py --list` / `--plan 001`：只读查看注册状态及依赖顺序（不能部署单个补丁）。
- `python3 ui/patches/registry.py --check <RC1面板目录>`：检查锁定输入、活动补丁锚点；不写面板。
- `python3 -m unittest discover -s ui/patches -p 'test_*.py' -v`：注册器单测。
- `python3 ui/rc2/build.py <RC1面板目录> --check`：预检，不写文件。
- `python3 ui/rc2/build.py <RC1面板目录> --apply`：生成 overlay；仅在隔离构建目录执行。
- `ui/rc2/verify.py`、`ui/rc2/browser.cjs`、`.github/workflows/rc2-native-ui.yml`：锁定产物校验、浏览器模拟 API 验收。
- `deploy/xboard-test/Dockerfile.rc2-ui`、`compose.rc2-ui.yaml`：现有 UAT 构建入口。

新增补丁要求：固定输入指纹、精确唯一锚点、声明依赖、失败不发布、保留原始产物、单项及全量回归；不得将 6.52 MB bundle 提交为日常修改文件。回滚应以重新组合已验证补丁或切换原版本完成，不在运行中反复修改 minified 文件。
