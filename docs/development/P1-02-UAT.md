# P1-02 第三阶段 · 双端联调记录

2026-12-30 北京时间。范围仅 Xboard_test、node8 的 xboard-node-snell.service、隔离 Docker Desktop。未改生产实例。

## 部署基线

- 面板功能提交 522e69a270eb9d0992bd8174ac8156a87ce48fd3，镜像 local/xboard-test-snell-uat:p102-7b5d0a3。后续测试和文档提交不改变镜像。
- 节点 7b5d0a3ea7fc387564323dec4033e7574edae284，Core c912a5b0f1ec67ac455d1b4e7bd766c0b18a02b8。重新从 Core Git 归档准备依赖，未使用旧的缓存内核源码。Linux amd64 运行标识 m6.9-uat-r5-p102-7b5d0a3。此标识只用于本次联调，没有发布 GitHub Release 或替换已批准的安装包。
- 节点二进制 SHA256 为 4a6aa847cd42232d642f3d9210cd6ac43f54b478de05805523acf8fbeabf113b。测试面板仅执行新增的 000035 迁移。12 个文件通过哈希检查，两项公开静态资源的 HTTPS 响应与构建一致。
- 测试服务采用独立的 92-p102.conf，未覆盖全局二进制、原有配置和账本。切换时六个账本均为 clean、Final=true、Pending=0。保留原有测试探测与归档任务。

## 验收结果

- 测试面板内以 Laravel HTTP Kernel 调用真实管理路由。未登录返回 403，未批准域名、存在 STLS 绑定时应用和旧 revision 重放均返回 409。探测返回 200，任务 1 最终 verified，node8 验证 www.amazon.com:443 用时 18 ms。独立 CLI 验证 29 ms。未切换当前握手域名。测试操作人仅在同一未提交事务内具备测试权限，提交前已撤销令牌和权限，复核仅保留禁用、零额度的审计账号。
- Surge 订阅路由 HTTP 200。58、71、72 下发 STLS v3 和既有 SNI，62、74 下发 HTTP 混淆。73 未勾选发布，订阅未包含该节点。六个节点的外网验证由独立测试账号及 Mihomo 执行，访问 HTTPS generate_204。未使用 iPhone 真机。
- 23:26:10 至 23:29:10 四轮、每轮间隔 60 秒，首次访问和计费回执均为 24/24。账户增量与回执合计均为 134639 字节。六个节点近七日查询均 balanced。

| 节点 | 端口 | 访问耗时中位数（ms） | 回执字节 |
|---|---:|---:|---:|
|58|41681|1169|22437|
|62|40681|812|22443|
|71|41682|1040.5|22441|
|72|41683|1106.5|22438|
|73|42691|774|22440|
|74|41685|802.5|22440|

## 切换异常

面板重建时旧版节点一次 inventory 失败，日志显示重试间隔 60 秒，剩余租约约 44 秒。23:24:10 访问成功，六个端口的回执在 23:25:02–03 才可见。23:25:10 的 58、62、71 首次访问失败，重试成功。23:23:10 采样结束至 23:27:10 采样结束的独立账号增量 134635 字节与按用户汇总的有效回执一致。这些记录说明切换窗口存在短时可用性影响。一次运行中的审计命令返回非零，未保留该次明细，随后完整复查和末次复查均通过。不能据此认定无损热切换。上线前应单独验证服务重建时间与重试退避、租约的关系，保留授权失效保护。

## 隔离回归及复现

Linux 测试日志中 internal/snell 123 项、snellctl 22 项、Machine 程序 35 项通过（含子测试）。仅回环网络缺少非回环地址，改用 Docker internal 网络后，内核四项监听、STLS 和指标测试及私网入口测试均通过。专用 CI 小磁盘、独立 Laravel 大型场景和长时故障场景未全部重跑。

当前测试机已有 STLS 绑定，禁止直接试切。新增跨仓库测试在独立 MariaDB 11.4.14 事务中运行 PHP 的 NativeMachineTLS 与 Go 的 ManagedTLS。通过标准输入输出传递真实 JSON 报文，域名解析和拨号仅指向本地 TLS 1.3 夹具。验证空配置、检测、应用确认、重新构造状态后重放、证书不匹配回退、恢复本机空配置及进程退出。八项通过，外层原生计费回归通过。此项测试仅覆盖配置状态机，不等同于在线变更有用户的监听。

复现时按 Node 的 scripts/build-approved-candidate.sh 准备对应 Core 和模块替换。在一个临时 JSON 文件的 Replace 对象中，将 Node 的 internal/snell/p102_pair_linux_test.go 绝对路径映射到本仓库 panel/tests/managed_tls_pair/pair.go.txt 绝对路径。使用 Linux amd64、CGO_ENABLED=0 运行下列命令。

```sh
go test -mod=mod -tags=xboard_snell_preview -overlay="$OVERLAY" -c -o "$TMPDIR/pair.test" ./internal/snell
```

在隔离的 native_billing_db_test.php 测试容器中将二进制只读挂载到 /pair.test，设置 XSE_CI_TLS_PAIR=1，挂载完整 panel/tests 并沿用原有一次性数据库配置。不得连接共享数据库。未设置该变量时不要求 Go 测试程序。

## 回滚条件

测试面板备份位于 Xboard_test/.xse-uat-staging/p102-7b5d0a3，含 test.sql.gz 和 compose.before.yaml。node8 的 /root/xse-p102-7b5d0a3/before.tar 已校验。若需回滚，先核实无待应用任务且无依赖面板覆盖的端点，正常停测试服务并确认全部最终采样及待补报。撤销本次测试 drop-in，恢复 91-p101i.conf 生效后启动测试服务，核对六节点，再用备份的测试 compose 配置仅重建 xboard_test 的 xboard。保留新表和现有计费数据，不用旧数据库或旧账本覆盖切换后的增量。若收尾异常则暂停回退并保留现场。
