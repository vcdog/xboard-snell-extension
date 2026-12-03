{{-- Additive native admin shell entry; no modification to compiled React assets. --}}
<link rel="stylesheet" href="/snell-extension/product.css">
<button type="button" id="xse-product-open" class="xse-launch">Snell 服务器管理</button>
<dialog id="xse-product-dialog" class="xse-dialog"
    data-api-base="/api/v2/{{ $secure_path }}/snell/product"
    data-panel-url="{{ rtrim(admin_setting('app_url') ?: request()->getSchemeAndHttpHost(), '/') }}"
    data-installer-url="https://raw.githubusercontent.com/vcdog/Xboard-Node/m6.9-uat-r2.5.3/deploy/snell/install-snell.sh">
    <header class="xse-header">
        <div><strong>Snell 服务器管理</strong><p>复用 Xboard Machine 身份，独立部署 xbctl-snell，不修改原生 xboard-node</p></div>
        <button type="button" id="xse-product-close">关闭</button>
    </header>
    <form id="xse-product-connect" class="xse-form">
        <label>Xboard 管理员 Bearer Token（仅保留在当前窗口内存）
            <input name="token" type="password" autocomplete="off" required maxlength="1024">
        </label>
        <button type="submit">连接管理后台</button>
    </form>
    <p id="xse-product-notice" role="status" aria-live="polite"></p>
    <div id="xse-product-content" hidden>
        <section>
            <h3>添加 Snell 服务器</h3>
            <p>先在 Xboard 原生服务器管理中创建 Machine，或选择已有 Machine。创建接入记录后，复制命令到目标 Linux 主机执行。</p>
            <form id="xse-product-scope" class="xse-form">
                <label>服务器名称<input name="name" required maxlength="100" placeholder="例如 UK-Snell-01"></label>
                <label>接入类型<select name="kind"><option value="machine" selected>Machine 模式（推荐）</option><option value="node">单节点模式（高级）</option></select></label>
                <label>选择原生 Machine<select name="native_machine_id" required><option value="">请选择 Xboard Machine</option></select></label>
                <button type="submit">生成一键安装命令</button>
            </form>
            <div id="xse-product-install-box" hidden>
                <p id="xse-product-install-info"></p>
                <p>在目标 Linux 服务器执行。命令包含该服务器的 Snell Scope 凭证，请勿转发或粘贴到工单、聊天记录。</p>
                <textarea id="xse-product-install-command" readonly rows="4" spellcheck="false" autocomplete="off"></textarea>
                <button type="button" id="xse-product-copy-command">复制安装命令</button>
                <button type="button" id="xse-product-clear-command">清除命令</button>
            </div>
            <div id="xse-product-secret-box" hidden>
                <p>单节点 Scope 凭证只在创建时返回一次，请安全保存。</p>
                <textarea id="xse-product-secret" readonly rows="2" spellcheck="false" autocomplete="off"></textarea>
                <button type="button" id="xse-product-copy">复制凭证</button>
                <button type="button" id="xse-product-clear">清除凭证</button>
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
            <summary>高级管理：Snell 节点、权限组、倍率及测试发布</summary>
            <section>
                <h3>Snell 节点配置</h3>
                <form id="xse-product-node" class="xse-form">
                    <label>授权范围<select name="scope_id" required></select></label>
                    <label>名称<input name="name" required maxlength="100"></label>
                    <label>域名 / IPv4<input name="host" required maxlength="253"></label>
                    <label>端口<input name="port" type="number" min="1024" max="65535" required></label>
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
                    <table><thead><tr><th>ID / 名称</th><th>Machine / Scope</th><th>地址</th><th>协议 / 倍率</th><th>状态</th><th>最近心跳/快照</th><th>操作</th></tr></thead>
                    <tbody id="xse-product-rows"></tbody></table>
                </div>
            </section>
        </details>
    </div>
</dialog>
<script defer src="/snell-extension/product.js"></script>
