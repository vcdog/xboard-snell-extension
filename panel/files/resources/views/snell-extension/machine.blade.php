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
    <div class="xsem-head"><h3 id="xsem-detail-title"></h3><button id="xsem-detail-close" type="button" aria-label="关闭详情">×</button></div>
    <article class="xsem-card xsem-overview">
      <div><div class="xsem-inline"><span id="xsem-sid" class="xsem-chip"></span><span id="xsem-online" class="xsem-chip"></span><span id="xsem-cpu-badge"></span></div>
      <p id="xsem-native-state"></p><p id="xsem-detail-state"></p><p id="xsem-notes"></p></div>
      <div class="xsem-inline"><a id="xsem-add-node" class="xsem-primary" href="#/server/machine?xse-native=1">新增节点到此服务器 ↗</a><a id="xsem-manage-nodes" class="xsem-link" href="#/server/manage">前往节点管理 ↗</a><button id="xsem-detail-refresh" type="button">刷新详情</button></div>
      <small id="xsem-add-node-note">新增节点暂返回原生页面，请选择当前 SID 的服务器。</small>
    </article>
    <div class="xsem-load-grid">
      <article class="xsem-card"><div class="xsem-head"><h4>负载趋势</h4><div class="xsem-inline" id="xsem-history-ranges" aria-label="负载趋势时间范围"><button type="button" data-hours="1" aria-pressed="false">1h</button><button type="button" data-hours="6" aria-pressed="true">6h</button><button type="button" data-hours="12" aria-pressed="false">12h</button><button type="button" data-hours="24" aria-pressed="false">24h</button></div></div>
        <p id="xsem-history-status" role="status"></p><div id="xsem-history-chart" class="xsem-chart"></div><small id="xsem-history-legend" hidden>CPU（蓝） · 内存（绿） · 磁盘（橙） · 占用率 %</small>
      </article>
      <article class="xsem-card"><h4>负载</h4>
        <div class="xsem-metric"><span>CPU</span><output id="xsem-cpu">—</output><progress id="xsem-cpu-bar" max="100" value="0" hidden></progress></div>
        <div class="xsem-metric"><span>内存</span><output id="xsem-mem">—</output><progress id="xsem-mem-bar" max="100" value="0" hidden></progress></div>
        <div class="xsem-metric"><span>磁盘</span><output id="xsem-disk">—</output><progress id="xsem-disk-bar" max="100" value="0" hidden></progress></div>
        <div class="xsem-metric"><span>网络速率</span><output id="xsem-net">—</output></div>
        <small id="xsem-load-freshness"></small><small>原生 Machine 主机指标，不重复叠加 Snell 负载。</small>
      </article>
    </div>
    <article class="xsem-card"><h4>服务器 Token</h4><p>此 Token 用于 xboard-node 向面板认证，请妥善保管。</p>
      <div class="xsem-inline"><button id="xsem-view-native-token" type="button">查看 Token</button><button id="xsem-reset-native-token" type="button">重置 Token</button></div>
      <div id="xsem-native-token-box" hidden><label>原生 Machine Token<input id="xsem-native-token" readonly autocomplete="off" spellcheck="false"></label><button id="xsem-copy-native-token" type="button">复制 Token</button><button id="xsem-hide-native-token" type="button">隐藏 Token</button></div>
    </article>
    <article class="xsem-card"><h4>安装 xboard-node</h4><p>在目标服务器执行安装命令，以 Machine Mode 接入当前服务器。</p><button id="xsem-native-command" type="button">获取原生安装命令</button>
      <div id="xsem-native-secret" hidden><label>安装命令<textarea id="xsem-native-value" rows="3" readonly spellcheck="false" autocomplete="off"></textarea></label><button id="xsem-native-copy" type="button">复制原生命令</button></div>
    </article>
    <article class="xsem-card"><div class="xsem-head"><h4>安装 xboard-node-snell</h4><span id="xsem-scope" class="xsem-chip"></span></div><p id="xsem-snell-state"></p><p>独立 Scope 认证，不影响原生 Token。</p>
      <button id="xsem-bootstrap" type="button" disabled>重置未使用的 Snell Token</button><small>仅首次启用或未使用凭证重置时返回安装凭证；已使用凭证不可直接轮换。</small>
      <div id="xsem-snell-secret" hidden><label>安装命令<textarea id="xsem-snell-value" rows="3" readonly spellcheck="false" autocomplete="off"></textarea></label><button id="xsem-snell-copy" type="button">复制 Snell 命令</button></div>
    </article>
    <div id="xsem-secrets" hidden class="xsem-inline"><small>命令含认证凭证，请勿共享，使用后清除。</small><button id="xsem-clear" type="button">清除命令及 Token</button></div>
    <article class="xsem-card"><div class="xsem-head"><h4>关联节点</h4><div class="xsem-inline"><span id="xsem-node-count" class="xsem-chip"></span><span id="xsem-active-count" class="xsem-chip"></span><button id="xsem-associate" type="button">关联已有节点</button><a class="xsem-link" href="#/server/manage">前往节点管理 →</a></div></div>
      <div id="xsem-associate-box" hidden><label>选择未关联的原生节点<select id="xsem-associate-select"></select></label><button id="xsem-associate-save" type="button">确认关联</button><button id="xsem-associate-cancel" type="button">取消</button></div>
      <div class="xsem-scroll"><table><thead><tr><th>名称</th><th>类型</th><th>地址</th><th>已激活</th><th>操作</th></tr></thead><tbody id="xsem-nodes"></tbody></table></div>
      <small>激活为配置状态，不代表数据面在线；Snell 改绑需独立结算流程，暂不支持强制解除。</small>
    </article>
    <a href="#/server/machine?xse-native=1">返回完整原生服务器管理及高级 Snell 节点管理</a>
  </section>
</dialog>
<script defer src="/snell-extension/machine.js"></script>
