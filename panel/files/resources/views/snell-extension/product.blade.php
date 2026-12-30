{{-- Additive native admin shell entry; no modification to compiled React assets. --}}
<link rel="stylesheet" href="/snell-extension/product.css">
<button type="button" id="xse-product-open" class="xse-launch" hidden>Snell 扩展部署</button>
<dialog id="xse-product-dialog" class="xse-dialog"
    data-api-base="/api/v2/{{ $secure_path }}/snell/product"
    data-panel-url="{{ config('snell-extension.product_admin_origin') ?: config('app.url') }}"
    data-installer-url="https://raw.githubusercontent.com/vcdog/Xboard-Node/m6.9-uat-r2.5.3/deploy/snell/install-snell.sh"
    data-candidate-tag="{{ config('snell-extension.candidate_release_tag') }}"
    data-candidate-node="{{ config('snell-extension.candidate_node_revision') }}"
    data-candidate-core="{{ config('snell-extension.candidate_core_revision') }}">
    <header class="xse-header">
        <div><strong>Snell 服务器管理</strong><p>复用 Xboard Machine 身份，独立部署 xbctl-snell，不修改原生 xboard-node</p></div>
        <button type="button" id="xse-product-close">关闭</button>
    </header>
    <p class="xse-auth-note">使用当前 Xboard 管理员登录状态，无需再次输入 Token。管理请求仅发送至本环境。</p>
    <p id="xse-product-notice" role="status" aria-live="polite"></p>
    <div id="xse-product-content" hidden>
        <section>
            <h3>添加 Snell 服务器</h3>
            <p>先在 Xboard 原生服务器管理中创建 Machine，或选择已有 Machine。创建接入记录后，复制命令到目标 Linux 主机执行。</p>
            <form id="xse-product-scope" class="xse-form">
                <label>服务器名称<input name="name" required maxlength="100" placeholder="例如 UK-Snell-01"></label>
                <label>选择原生服务器<select name="native_machine_id" required><option value="">请选择 Xboard 已创建的服务器</option></select></label>
                <label id="xse-product-network-install" hidden>监听 IPv4<input name="network_listen_ip" value="0.0.0.0" maxlength="15">确认此主机的防火墙及出口策略已配置。</label>
                <div id="xse-product-tls-install" hidden><label>可选 Shadow-TLS 后端端口<input name="tls_port" type="number" min="443" max="65535" placeholder="443 远端 / 1024–65535 本地"></label><label>TLS 证书域名（SNI）<input name="tls_sni" maxlength="253" placeholder="例如 tls.example.com"></label></div>
                <button type="submit" id="xse-product-install-submit">生成一键安装命令</button>
                <p id="xse-product-install-gate" hidden>当前环境没有配置获准发布的安装包；请配置准确的候选 Tag 和组件版本，或使用旧版 UAT 实验入口。</p>
            </form>
            <div id="xse-product-install-box" hidden>
                <p id="xse-product-install-info"></p>
                <p>在目标 Linux 服务器执行。命令包含该服务器的 Snell Scope 凭证，请勿转发或粘贴到工单、聊天记录。</p>
                <textarea id="xse-product-install-command" readonly rows="4" spellcheck="false" autocomplete="off"></textarea>
                <button type="button" id="xse-product-copy-command">复制安装命令</button>
                <button type="button" id="xse-product-clear-command">清除命令</button>
            </div>
        </section>
        <section>
            <h3>Snell Machine 服务器状态</h3>
            <button type="button" id="xse-product-refresh">刷新状态</button>
            <div class="xse-table-wrap">
                <table><thead><tr><th>服务器</th><th>Machine ID</th><th>Scope ID</th><th>状态</th><th>最近心跳</th></tr></thead>
                <tbody id="xse-product-machine-rows"></tbody></table>
            </div>
            <p>在线状态来自 Machine inventory 心跳；尚未添加逻辑 Snell 节点时，服务器仍可显示已连接。</p>
        </section>
        <details id="xse-product-advanced">
            <summary>Snell 节点管理、权限组、倍率及订阅发布</summary>
            <section>
                <h3>Snell 节点配置</h3>
                <form id="xse-product-node" class="xse-form">
                    <label>授权范围<select name="scope_id" required></select></label>
                    <label>名称<input name="name" required maxlength="100"></label>
                    <label>域名 / IPv4<input name="host" required maxlength="253"></label>
                    <label>端口<input name="port" type="number" min="1024" max="65535" required></label>
                    <label>正常网络模式<input name="network_mode" type="checkbox">仅已启用网络模式的 Machine，需匹配新版独立节点组件</label>
                    <label>受控私网测试入口<input name="ingress_preview" type="checkbox">仅独立节点、私有 IPv4 与实验回显目标</label>
                    <label>版本<select name="version"><option value="6">Snell V6</option><option value="5">Snell V5</option></select></label>
                    <label>模式<select name="mode"><option value="default">default</option><option value="unshaped">unshaped</option></select></label>
                    <label>倍率<input name="rate" type="number" min="0.01" max="100" step="0.01" value="1.00" required></label>
                    <label>原生权限组（多选）<select name="group_ids" multiple size="5" required></select></label>
                    <button type="submit" id="xse-product-save">创建草稿</button>
                    <button type="button" id="xse-product-reset">新建</button>
                </form>
                <p>仅未激活的草稿可编辑。停止或退役保留历史结算，不代表流量已完全清算。</p>
            </section>
            <section>
                <h3>托管 Snell 节点</h3>
                <div class="xse-table-wrap">
                    <table><thead><tr><th>ID / 名称</th><th>Machine / Scope</th><th>地址</th><th>协议 / 倍率</th><th>权限组</th><th>累计原始流量（字节）</th><th>状态</th><th>最近心跳/快照</th><th>操作</th></tr></thead>
                    <tbody id="xse-product-rows"></tbody></table>
                </div>
            </section>
        </details>
    </div>
</dialog>
<script defer src="/snell-extension/product.js"></script>
