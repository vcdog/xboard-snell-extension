# Snell Watch 测试环境

仅适用于 `cloud-test.ijeko.com` 和 `xboard_test`。节点继续通过 HTTPS 获取授权、配置和账单回执。WSS 传递变更通知及可选的运行采样。面板只在收到有效的 inventory 或 snapshot 时更新 Scope 心跳。

1. 核对当前测试库、容器、Redis、挂载和镜像，保存上一版 Compose 配置及镜像。使用 `Dockerfile.rc2-actions` 和锁定的 RC1 基础镜像构建。保持测试 Compose 中的 `XSE_NATIVE_WATCH` 和 `XSE_NATIVE_WATCH_EVENTS` 开启，节点沿用原 Scope 凭据及 watch 配置。无需迁移。
2. 只更新测试项目的 xboard 服务。Supervisor 以 www 身份运行单个 Workerman 进程组。Caddy 对测试域名的升级请求转发到容器内 127.0.0.1:8077。不要发布 8077。
3. 仅在测试站点的 Nginx server 内引入 `snell-watch.nginx.conf`。核对外层 TLS 转发、17001 测试端口和有效配置差异，确保没有其他待加载变更。验证配置后平滑重载。禁止记录 Authorization、请求正文或凭据。
4. 核对真实节点的已认证连接、WSS 运行上报、HTTPS 刷新及原生状态。可通过测试节点空负载的 sync.config 通知观察快照请求加速。用隔离测试数据验证用户和权限变化，避免变更实际订阅。切断测试 Watch 后确认 HTTPS 仍更新，恢复后确认自动重连。
5. 回滚时仅撤掉本次增加的测试站点 include，验证配置并平滑重载，恢复上一版测试镜像与 Compose。保留数据卷、数据库及现有凭据。

连接状态按 Scope、节点、运行代次和配置版本隔离。Worker 每 5 秒发送心跳，正常关闭立即标记断开，异常停止后 15 秒过期。最近活动保留 24 小时。详情沿用手动刷新和 30 秒自动刷新。HTTP 上报与 WSS 采样可能交替出现，不能用单次采样的传输方式判断长连接。
