# 新会话开发交接入口

项目：vcdog/xboard-snell-extension  
分支：feature/snell-m69-r5-rc2-ui

## 恢复上下文（只读必要信息）
1. 读取本文件、[DEVELOPMENT_STATUS](DEVELOPMENT_STATUS.md)；检查远程分支 HEAD 和对应 CI。
2. 按当前任务读取 [ARCHITECTURE](ARCHITECTURE.md)、[PATCH_REGISTRY](PATCH_REGISTRY.md) 的相关条目；需要定位原生组件时查 [UPSTREAM_ANCHORS](UPSTREAM_ANCHORS.md)。
3. 只获取当前补丁、相关函数、测试和必要后端契约。不要完整输出 bundle、重复全部 CI 日志或加载全量历史会话。失败日志优先提取失败步骤、错误、最小相关上下文。

## 当前交接
上一已验收代码基线：e189a87（UI-05 两项 CI 成功）。P04.2 / UI-06+11 已新增 003-server-form、004-server-list：原生 n3t 可选 Snell，专属页强制开启；新建走 TT，已有 SID 走 capability，不重复创建 Machine；F3t 复用原生统计/表格/筛选，catalog 提供 Snell 独立状态/负载/节点数。旧服务器 DOM 隐藏兼容，专属列表不删除原生 Machine，停用接入需确认。安装凭证仅内存显示且关闭清除；候选安装器与 origin 校验保留。eb2a891 的 Validate and build #47987121833 通过，native UI #47987121667 失败（browser.cjs 原第 128 行，点击后立即读取 aria-checked 得到 false）。F1 `5381c8a` 的 Validate and build #48003288592 通过、native UI #48003288600 失败（等待 5 秒仍未切换），不能归因于断言时序。F2 只在 003 的 XseRc2InstallFields 替换 Snell 本地控制为原生 button role=switch、显式受控状态及点击处理，避免 Radix 隐藏输入与合成 click，保留原生外观、锁定/忙碌保护、键盘操作；真实浏览器新增 Space/Enter、无写请求断言。底层未切换原因仍未证实；必须核查 F2 exact-commit 两项 CI，若仍失败优先检查实际事件及状态生命周期，不跳过断言。通过后直接 UI-07+08+10，重点定位原生节点表单 v5t、协议注册和节点列表操作，新增 005/006/007 补丁。当前十项活动补丁共同构建，UAT 仍使用镜像/开关；禁止直接操作 UAT。

## 操作边界
- 原生主体、单一左侧入口（路由管理下方）、五模块、上下文集成；原生组件尽量复用。
- 锁定上游，最小增量、精确锚点、失败即停止。保留 RC1 fallback，不修改原始 bundle。
- 不触碰生产、真实用户数据、计费状态、迁移或运行组件；UAT 部署需现有流程及明确许可。
- 开发分支小批次原子提交；避免重写共享历史。必须区分已提交、CI 通过、真实 UAT 通过。不凭历史 CI 推断当前 HEAD。
- 每批结束更新状态、补丁/锚点（如变更）、本文件下一步；只保留最新交接，历史通过 Git 查阅。不要写入密钥、PSK、token、安装凭证或真实用户数据。

## 新会话直接复制
> 继续 vcdog/xboard-snell-extension 的 feature/snell-m69-r5-rc2-ui 分支。先读取 docs/development/HANDOFF.md 与 DEVELOPMENT_STATUS.md，核查当前 HEAD/CI；按下一待开发补丁继续。只读取相关代码、做最小可回滚修改，提交并更新轻量文档。回复仅需变更、Commit、CI、阻塞及下一任务，不重复完整方案。
