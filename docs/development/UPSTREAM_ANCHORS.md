# 上游锁定及锚点索引

用途：按索引直接定位小范围代码，避免每次读取完整 bundle。机器可执行锁定以 `ui/patches/upstream.lock` 为准，`ui/rc2/build.py` 通过注册器读取；下列是 2026-12-09 核查的基线，不是跨版本承诺。

| 对象 | 锁定值 |
|---|---|
| RC2 初始扩展基线（既有 runbook） | 79ebc0734cc2d321493775f4748be9cb5460e31a |
| cedar2025/Xboard | e68fec50ef48d86f7666c5ff5e758f2a6e9fa313 |
| cedar2025/xboard-admin-dist | ef5f43da335092cbff8fdf0ad7ff9b4d92d7d0d7 |
| public/assets/admin/assets/index-CEIYH7i8.js | Git blob 5330d58c30fd553a57624eef6992bd2bbaa9f828 |
| public/snell-extension/product.js | Git blob 893b284dc0caa729427dccb17c51850941ee9241 |
| public/snell-extension/product.css | Git blob f424823f2806e57914d92fc129957842c712043c |
| resources/views/snell-extension/product.blade.php | Git blob f78456b3ff57d818c66dd82566b3db921498e29e |
| config/snell-extension.php | Git blob e67b5f67954e2cf7a893e3b50a604292a76d7c4f |
| app/Http/Controllers/V2/Admin/Server/MachineController.php | RC1 adapter 后 Git blob 292036105962ba68a9aa42507a84a791dbecee75；上游 3026fb6817a2e4a125b74e0d8013f3992106bf61 |

## 已定位
| 区域 | 定位 | 来源 |
|---|---|---|
| 导航注册 | Vlt；id:"route-management" / href:"/server/route" | RC2 runbook / build.py |
| 导航渲染 | ect / tct / ict | RC2 runbook |
| 已认证机器路由 | path:"machine" / B3t | build.py |
| 原生服务器页面 | B3t → F3t；j3t 统计、HGt 表格、r3t 工具栏、h3t 列定义、g5t 状态 | 004-server-list/patch.json |
| 原生服务器计数 | MachineController.fetch → withCount('servers') → servers_count；002 新增 gate 控制的只读聚合 | 002-server-count/patch.json；ServerMachine.servers 原生关联 machine_id |
| 原生服务器详情 | A3t；I3t、R3t、M3t 相邻 JSX | RC2 runbook / build.py |
| 新增扩展页 | XseRc2Page；path:"snell" | 012-layout/page.js / 001-navigation/patch.json |
| 详情扩展卡 | XseRc2MachineCard；machineId、open、onNavigate | 013-machine-detail/native-card.js |
| 原生服务器表单 | n3t / t3t；TT → /server/machine/save；e3t 原生凭证弹窗 | 003-server-form/patch.json，R4 NativeMachineAdmin.save |
| Snell 专属列表 | F3t snellOnly；DT → native machine fetch；R4 catalog/capability；su.createPortal | 004-server-list 与 012-layout |
| 原生节点表单 | v5t / u4t；rqt/sqt 类型注册、s5t/o5t 协议字段、machine_id、qL → /server/manage/save；b5t 为下一个组件边界 | 005-node-form/{anchors.json,patch.json}；锁定 blob 9 个边界锚点及声明式操作实查 |
| 原生节点列表 | X5t 查询/状态与 NGt；Q5t 上下文及 HGt 表格；Z5t 列；x5t 工具栏；B5t 原生危险操作 | 006-node-list/{anchors.json,patch.json}；锁定 blob 9 个边界锚点；Snell 变体保留 HGt/Z5t 壳并移除选择、批量、排序和 B5t |
| 原生节点行操作 | 006 `XseRc2NodeColumns` 的 `actions` 列；007 `XseRc2NodeAction` 仅挂载 `xseSnellManaged` 行 | 006-node-list/native-list.js、007-node-actions/actions.js；普通 Z5t/B5t/qL 不进入 007 |

P04.7.1：直接核查锁定 blob 中 B5t：Vst/Wst/Ust/$st/Zst/Fat 为原生菜单；hQt 使用 iQt/sQt/oQt/lQt/cQt/aQt/uQt/dQt responsive alert。007 仅复用这些组件，不调用 B5t 或其原生 mutation。原生 Z5t actions size=50。

P04.7.2–4：F5t 原生显隐使用 oZt 与 sqt[e.type]；005 已注册 sqt.snell=#8b5cf6，006/007 复用该映射但不调用 F5t/XL。

P04.7.5：锁定 U5t 使用 Yot/Xot/Qot 展示运行状态；006 复用该 Tooltip 原语与已有 Snell /machine/status 数据，不使用原生 z5t 的原生 load_status 或伪造指标。

只使用 `ui/patches/{001-navigation,002-server-count,003-server-form,004-server-list,005-node-form,006-node-list,007-node-actions,012-layout,013-machine-detail}/patch.json` 及现有 `build.py` 中已验证的精确锚点；新增锚点必须对真实锁定产物检查出现次数、组件上下文和接口契约。007 为锁定 bundle 片段补丁，运行时依赖 006 的 actions 列锚点指纹，不重复修改 minified bundle。上游变化先重新预检，不沿用旧符号猜测。现有真实 bundle CI 在 `.github/workflows/rc2-native-ui.yml`。
