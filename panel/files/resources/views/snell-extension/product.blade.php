{{-- Additive native admin shell entry; no modification to compiled React assets. --}}
<link rel="stylesheet" href="/snell-extension/product.css">
<button type="button" id="xse-product-open" class="xse-launch">Snell 管理 · UAT</button>
<dialog id="xse-product-dialog" class="xse-dialog" data-api-base="/api/v2/{{ $secure_path }}/snell/product">
    <header class="xse-header">
        <div><strong>Snell Edition</strong><p>原生 Xboard 权限组及 Machine · 仅开发预览</p></div>
        <button type="button" id="xse-product-close">关闭</button>
    </header>
    <form id="xse-product-connect" class="xse-form">
        <label>原生管理员 Bearer Token（仅本次窗口内存）
            <input name="token" type="password" autocomplete="off" required maxlength="1024">
        </label>
        <button type="submit">连接管理 API</button>
    </form>
    <p id="xse-product-notice" role="status" aria-live="polite"></p>
    <div id="xse-product-content" hidden>
        <section>
            <h3>授权范围</h3>
            <form id="xse-product-scope" class="xse-form">
                <label>名称<input name="name" required maxlength="100"></label>
                <label>模式<select name="kind"><option value="node">单节点</option><option value="machine">原生 Machine</option></select></label>
                <label>Machine<select name="native_machine_id" disabled><option value="">请选择</option></select></label>
                <button type="submit">创建授权范围</button>
            </form>
            <div id="xse-product-secret-box" hidden>
                <p>新 Scope 凭证只返回一次。请安全保存到节点 token 文件，勿公开。</p>
                <textarea id="xse-product-secret" readonly rows="2" spellcheck="false" autocomplete="off"></textarea>
                <button type="button" id="xse-product-copy">复制凭证</button>
                <button type="button" id="xse-product-clear">清除显示</button>
            </div>
        </section>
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
            <h3>托管节点</h3>
            <button type="button" id="xse-product-refresh">刷新列表</button>
            <div class="xse-table-wrap">
                <table><thead><tr><th>ID / 名称</th><th>Machine / Scope</th><th>地址</th><th>协议 / 倍率</th><th>状态</th><th>最近授权快照</th><th>操作</th></tr></thead>
                <tbody id="xse-product-rows"></tbody></table>
            </div>
            <p>授权快照不等于监听就绪。受控测试发布还需实际就绪证明与显式订阅参数，不是正式公网服务。</p>
        </section>
    </div>
</dialog>
<script defer src="/snell-extension/product.js"></script>
