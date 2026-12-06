# M6.9 UAT-P0 — Snell 服务器一键部署

> 历史 R2.5.3 实验手册。R5 RC1 请使用 [最新 UAT 验收手册](DEV2-M6.9-R5-C7-LIVE-UAT.md) 与 deploy/xboard-test/compose.snell.yaml，不要使用下方旧版安装地址。

**目标：** 在独立的 Xboard-test 环境中，像安装原生 Xboard-Node 一样，一条命令部署 Snell 扩展服务。

## 1. 管理后台操作

1. 登录 Xboard-test 管理后台，进入原生「服务器管理」。
2. 创建一个 Machine，或选择已经存在的 Machine。
3. 打开「Snell 服务器管理」，选择该 Machine，填写服务器名称，点击「生成一键安装命令」。
4. 复制页面生成的命令。该命令包含专属 Snell Scope 凭证，创建时仅展示一次，不要转发或写入工单。

## 2. 目标服务器安装

在支持 systemd 的 Linux 主机上，以 root/sudo 执行管理后台生成的命令。命令会自动：

命令形式如下，实际 Machine ID、Scope ID、Token 和面板地址由管理后台自动填入：

~~~bash
curl -fsSL 'https://raw.githubusercontent.com/vcdog/Xboard-Node/m6.9-uat-r2.5.3/deploy/snell/install-snell.sh' | sudo bash -s -- --panel '<panel-url>' --token '<scope-token>' --scope-id <scope-id> --machine-id <machine-id>
~~~


- 按 CPU 架构选择 amd64 或 ARM64 UAT 安装包，并验证 GitHub Release SHA256 与包内文件校验和
- 安装独立的 xboard-node-snell、xbctl-snell 和 xboard-node-snell.service
- 写入独立 Machine / Scope 配置和权限为 0600 的凭证文件
- 启用并启动 Snell 服务，向 Xboard-test 汇报 Machine inventory 心跳

不需要手工解压、创建 systemd 文件或执行多条配置命令。

## 3. 验证

~~~bash
sudo xbctl-snell status
sudo xbctl-snell list
sudo xbctl-snell health
sudo systemctl status xboard-node-snell.service
~~~

管理后台「Snell Machine 服务器状态」出现在线，表示服务已成功连接。随后在「高级管理：Snell 节点」中创建逻辑 Snell 节点，配置域名、端口、权限组和倍率，再按 UAT 计划进行真实客户端及计费验收。

## 4. 与原生服务隔离

| 项目 | 原生服务 | Snell 扩展 |
|---|---|---|
| Binary | /usr/local/bin/xboard-node | /usr/local/bin/xboard-node-snell |
| CLI | /usr/local/bin/xbctl | /usr/local/bin/xbctl-snell |
| systemd | xboard-node.service | xboard-node-snell.service |
| 配置 | /etc/xboard-node/ | /etc/xboard-node-snell/ |
| 状态 | 原生数据目录 | /var/lib/xboard-node-snell/ |

Snell 安装、升级、停止和卸载不得修改原生服务。不要使用原生 install.sh 安装 Snell 扩展。

## 5. 回滚

先在管理后台停止 Snell Machine 的节点接入，再执行：

~~~bash
sudo xbctl-snell service stop
sudo xbctl-snell service disable
sudo xbctl-snell uninstall --yes
~~~

卸载只移除 Snell 程序和 systemd unit，保留配置、凭证、服务账户及计费状态目录，供核查和恢复使用。不要手动删除状态目录或恢复标记。

**范围：** 本手册只用于隔离的 Xboard-test UAT。此 UAT prerelease 不代表生产发布；ARM64 当前仅通过交叉编译和 ELF 校验，原生 ARM64 主机运行验收仍未完成。
