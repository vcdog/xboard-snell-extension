{{-- Opt-in, source-owned route workspace. No patch to the compiled React bundle. --}}
<link rel="stylesheet" href="/snell-extension/machine.css">
<dialog id="xse-machine-preview" class="xse-machine" data-admin-base="/api/v2/{{ $secure_path }}">
  <header class="xsem-head">
    <div><h2>服务器管理</h2><p>原生 Machine · Snell 扩展 · UAT 适配预览</p></div>
    <a id="xsem-native" href="#/server/machine?xse-native=1">返回原生服务器管理</a>
  </header>
  <p id="xsem-notice" role="status" aria-live="polite"></p>
  <section class="xsem-toolbar">
    <button id="xsem-add" type="button">添加服务器</button>
    <button id="xsem-refresh" type="button">刷新</button>
    <span id="xsem-count"></span>
  </section>
  <div class="xsem-scroll">
    <table><thead><tr><th>ID</th><th>服务器名称</th><th>启用</th><th>原生节点数</th><th>最近原生心跳</th><th>操作</th></tr></thead><tbody id="xsem-list"></tbody></table>
  </div>
  <section id="xsem-editor" hidden>
    <h3 id="xsem-editor-title">新建服务器</h3>
    <form id="xsem-form" autocomplete="off">
      <label>服务器名称<input name="name" required maxlength="255"></label>
      <label>备注<textarea name="notes" rows="2"></textarea></label>
      <label class="xsem-switch"><span><strong>启用服务器</strong><small>控制原生 Machine 的服务接入。</small></span><input name="is_active" type="checkbox" role="switch" checked></label>
      <label class="xsem-switch"><span><strong>启用 Snell 协议扩展</strong><small>允许独立部署 xboard-node-snell；关闭不删除节点或历史账单。</small></span><input name="snell_enabled" type="checkbox" role="switch"></label>
      <div class="xsem-actions"><button id="xsem-cancel" type="button">取消</button><button id="xsem-save" type="submit">提交</button></div>
    </form>
  </section>
  <section id="xsem-detail" hidden>
    <div class="xsem-head"><div><h3 id="xsem-detail-title"></h3><p id="xsem-detail-state"></p></div><button id="xsem-detail-close" type="button">关闭详情</button></div>
    <div class="xsem-grid">
      <article><h4>xboard-node</h4><p id="xsem-native-state"></p><button id="xsem-native-command" type="button">获取原生安装命令</button></article>
      <article><h4>xboard-node-snell</h4><p id="xsem-snell-state"></p><p id="xsem-scope"></p><button id="xsem-bootstrap" type="button" disabled>重置未使用的 Snell Token</button><small>已运行或存在节点的 Scope 不允许直接轮换凭证。</small></article>
    </div>
    <div id="xsem-secrets" hidden>
      <p>仅在当前详情中显示。命令包含认证凭证，请勿发送给其他人；复制后及时清除。</p>
      <div id="xsem-native-secret" hidden><label>安装 xboard-node<textarea id="xsem-native-value" rows="3" readonly spellcheck="false" autocomplete="off"></textarea></label><button id="xsem-native-copy" type="button">复制原生命令</button></div>
      <div id="xsem-snell-secret" hidden><label>安装 xboard-node-snell<textarea id="xsem-snell-value" rows="3" readonly spellcheck="false" autocomplete="off"></textarea></label><button id="xsem-snell-copy" type="button">复制 Snell 命令</button></div>
      <button id="xsem-clear" type="button">清除命令</button>
    </div>
    <h4>关联节点（原生及 Snell）</h4>
    <div class="xsem-scroll"><table><thead><tr><th>ID</th><th>名称</th><th>协议</th><th>地址</th><th>配置状态</th></tr></thead><tbody id="xsem-nodes"></tbody></table></div>
    <p>心跳及配置状态不代表监听端口或数据面已验收。原生负载历史、节点新增/关联和高级操作暂时保留在原生管理入口。</p>
    <a href="#/server/machine?xse-native=1">原生服务器管理及高级 Snell 节点管理</a>
  </section>
</dialog>
<script defer src="/snell-extension/machine.js"></script>
