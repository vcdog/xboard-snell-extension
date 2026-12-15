# Snell Watch 测试环境

仅适用于 `cloud-test.ijeko.com` 和 `xboard_test`。节点继续通过 HTTPS 获取授权、配置和账单回执。WSS 传递变更通知及可选的运行采样。面板只在收到有效的 inventory 或 snapshot 时更新 Scope 心跳。

## 后台开关与自动发现

打开原生 WebSocket 设置页（`#/config/system/server`），在原生开关下方使用「Snell WSS 实时通知」。保存会单独提交布尔值到管理员接口 `/snell/product/watch`，不写入原生 `server_ws_enable`。原生 Xboard-Node 无需重启或修改配置，原生 `/ws/` 反代保持不变。

测试环境先开启 `XSE_NATIVE_WATCH` 并配置反代。未保存开关时沿用该环境设置，保存后使用独立的 `xse_snell_watch_enabled`。环境开关关闭时后台不能强行开启。Worker 心跳超过 15 秒未更新时停止发布可用信号。后台显示的连接数只统计当前 Worker 上已通过认证的不同节点。

支持自动发现的 xboard-node-snell 沿用 HTTPS 地址和 Scope 凭据。从通过校验的计费快照读取单个 `X-Snell-Watch: 1`，在同一域名通过 HTTP/1.1 Upgrade 连接 `/api/v2/server/snell/native/watch`。无需更换用户连接域名、证书或监听端口。

| 节点配置 | 行为 |
| --- | --- |
| 省略 `watch` | 自动发现。旧面板不返回响应头时继续 HTTPS 轮询。 |
| `watch: true` | 服从面板开关。兼容不返回响应头的旧面板，沿用旧版主动连接行为。 |
| `watch: false` | 本机明确禁用。要启用自动发现，移除此字段并重启该 Snell 服务一次。 |

关闭开关会断开现有 Watch，重新开启后节点在下次有效快照时自动重连。旧节点需要先升级才能识别响应头。重复或非法响应头按关闭处理。通知只触发 HTTPS 刷新，不能延长租约、改变授权或确认扣费。

## 部署和回滚

1. 核对当前测试库、容器、Redis、挂载和镜像，保存上一版 Compose 配置及镜像。使用 `Dockerfile.rc2-actions` 和锁定的 RC1 基础镜像构建。保持测试 Compose 中的 `XSE_NATIVE_WATCH` 和 `XSE_NATIVE_WATCH_EVENTS` 开启。无需迁移。
2. 只更新测试项目的 xboard 服务。Supervisor 以 www 身份运行单个 Workerman 进程组。Caddy 对测试域名的升级请求转发到容器内 127.0.0.1:8077。不要发布 8077。
3. 仅在测试站点的 Nginx server 内引入 `snell-watch.nginx.conf`。核对外层 TLS 转发、17001 测试端口和有效配置差异，确保没有其他待加载变更。验证配置后平滑重载。禁止记录 Authorization、请求正文或凭据。
4. 核对真实节点的已认证连接、WSS 运行上报、HTTPS 刷新及原生状态。可通过测试节点空负载的 sync.config 通知观察快照请求加速。用隔离测试数据验证用户和权限变化，避免变更实际订阅。切断测试 Watch 后确认 HTTPS 仍更新，恢复后确认自动重连。
5. 回滚时仅撤掉本次增加的测试站点 include，验证配置并平滑重载，恢复上一版测试镜像与 Compose。保留数据卷、数据库及现有凭据。

连接状态按 Scope、节点、运行代次和配置版本隔离。Worker 每 5 秒发送心跳，正常关闭立即标记断开，异常停止后 15 秒过期。最近活动保留 24 小时。详情沿用手动刷新和 30 秒自动刷新。HTTP 上报与 WSS 采样可能交替出现，不能用单次采样的传输方式判断长连接。
