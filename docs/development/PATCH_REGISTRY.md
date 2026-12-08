# 补丁注册表（设计索引，非可执行 manifest）

当前实现仍在 `ui/rc2/`，尚未建立独立 `ui/patches/` 加载器。编号为规划中稳定 ID；现有能力迁移时保留行为和测试，不重复研发。

| ID | 任务/作用 | 现有实现或拟定位 | 依赖（拟） | 状态 |
|---|---|---|---|---|
| 001 | UI-01/02、UI-09 入口 | build.py / native-components.js / controller.js | 基础 | 已有，待拆分 |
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

P01/P02/P03 目标：`ui/patches/manifest.json`、`upstream.lock`、单项补丁目录、`ui/tools/`（apply/verify/rollback）、测试。具体文件名和依赖可在实现时校正，禁止先假定命令可用。

## 现有工具与构建
- `python3 ui/rc2/build.py <RC1面板目录> --check`：预检，不写文件。
- `python3 ui/rc2/build.py <RC1面板目录> --apply`：生成 overlay；仅在隔离构建目录执行。
- `ui/rc2/verify.py`、`ui/rc2/browser.cjs`、`.github/workflows/rc2-native-ui.yml`：锁定产物校验、浏览器模拟 API 验收。
- `deploy/xboard-test/Dockerfile.rc2-ui`、`compose.rc2-ui.yaml`：现有 UAT 构建入口。

新增补丁要求：固定输入指纹、精确唯一锚点、声明依赖、失败不发布、保留原始产物、单项及全量回归；不得将 6.52 MB bundle 提交为日常修改文件。回滚应以重新组合已验证补丁或切换原版本完成，不在运行中反复修改 minified 文件。
