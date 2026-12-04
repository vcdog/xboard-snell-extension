{{-- Opt-in, source-owned route workspace. No patch to the compiled React bundle. --}}
<link rel="stylesheet" href="/snell-extension/machine.css">
<dialog id="xse-machine-preview" class="xse-machine" data-admin-base="/api/v2/{{ $secure_path }}">
  <header class="xsem-head">
    <div><h2>服务器管理</h2><p>用于查看服务器健康、负载与承载节点，并从运维视角快捷发起节点操作。</p></div>
    <a id="xsem-native" href="#/server/machine?xse-native=1">返回原生服务器管理</a>
  </header>
  <p id="xsem-notice" role="status" aria-live="polite"></p>
  <div id="xsem-list-view">
    <div class="xsem-summary">
      <article><span>服务器总数</span><strong id="xsem-total">—</strong></article>
      <article><span>在线服务器</span><strong id="xsem-online-count">—</strong></article>
      <article><span>离线/失联</span><strong id="xsem-offline-count">—</strong></article>
      <article><span>高负载</span><strong id="xsem-high-count">—</strong></article>
      <article><span>节点数</span><strong id="xsem-total-nodes">—</strong></article>
    </div>
    <div class="xsem-toolbar xsem-list-toolbar">
      <input id="xsem-search" aria-label="搜索服务器" placeholder="搜索服务器名称、SID 或备注">
      <select id="xsem-filter-state" aria-label="状态"><option value="">状态</option><option value="online">在线</option><option value="offline">离线</option><option value="never">从未上报</option><option value="disabled">禁用</option><option value="high">高负载</option></select>
      <select id="xsem-filter-nodes" aria-label="节点"><option value="">节点</option><option value="with">已承载</option><option value="empty">暂无承载</option><option value="snell">含 Snell 节点</option></select>
      <button id="xsem-add" type="button">＋ 添加服务器</button><button id="xsem-refresh" type="button">刷新</button>
    </div>
    <div class="xsem-inline"><span class="xsem-chip" id="xsem-summary-online"></span><span class="xsem-chip" id="xsem-summary-high"></span></div>
    <p class="xsem-list-help">适合集中查看服务器在线情况、承载节点数量与资源压力。任一已启用运行组件心跳在线即为在线；高负载暂按新鲜原生 CPU / 内存 / 磁盘任一项 ≥80% 判定。</p>
    <div class="xsem-scroll xsem-list-table"><table><thead><tr><th><button type="button" data-sort="name">服务器名称 ↕</button></th><th><button type="button" data-sort="state">状态 ↕</button></th><th>负载</th><th>节点数</th><th><button type="button" data-sort="heartbeat">最后心跳 ↕</button></th><th>操作</th></tr></thead><tbody id="xsem-list"></tbody></table></div>
    <div class="xsem-inline xsem-footer"><span id="xsem-count"></span><label>每页显示 <select id="xsem-size"><option selected>10</option><option>20</option><option>50</option><option>100</option><option>500</option></select></label><span>第</span><input id="xsem-page-input" type="number" min="1" value="1" aria-label="跳转页码"><span id="xsem-page"></span><button id="xsem-first" type="button" aria-label="跳转到第一页">«</button><button id="xsem-prev" type="button" aria-label="上一页">‹</button><button id="xsem-next" type="button" aria-label="下一页">›</button><button id="xsem-last" type="button" aria-label="跳转到最后一页">»</button></div>
    <small>服务器总数按唯一 Machine 统计，不因 Snell Scope 增加。负载仅取主机原生采样，缺失数据不按 0 处理。仅空服务器、未使用的 Snell Scope 可直接删除；存在关联或历史证据时必须先安全退役。</small>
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
      <article class="xsem-card"><div class="xsem-head"><h4>原生主机负载趋势</h4><div class="xsem-inline" id="xsem-history-ranges" aria-label="负载趋势时间范围"><button type="button" data-hours="1" aria-pressed="false">1h</button><button type="button" data-hours="6" aria-pressed="true">6h</button><button type="button" data-hours="12" aria-pressed="false">12h</button><button type="button" data-hours="24" aria-pressed="false">24h</button></div></div>
        <p id="xsem-history-status" role="status"></p><div id="xsem-history-chart" class="xsem-chart"></div><small id="xsem-history-legend" hidden>CPU（蓝） · 内存（绿） · 磁盘（橙） · 占用率 %</small>
      </article>
      <article class="xsem-card"><h4>负载</h4>
        <div class="xsem-metric"><span>CPU</span><output id="xsem-cpu">—</output><progress id="xsem-cpu-bar" max="100" value="0" hidden></progress></div>
        <div class="xsem-metric"><span>内存</span><output id="xsem-mem">—</output><progress id="xsem-mem-bar" max="100" value="0" hidden></progress></div>
        <div class="xsem-metric"><span>磁盘</span><output id="xsem-disk">—</output><progress id="xsem-disk-bar" max="100" value="0" hidden></progress></div>
        <div class="xsem-metric"><span>网络速率</span><output id="xsem-net">—</output></div>
        <small id="xsem-load-freshness"></small><small>原生 Machine 主机指标；进程专属指标另列，不重复叠加。</small>
      </article>
    </div>
    <article class="xsem-card"><h4>服务器 Token</h4><p>此 Token 用于 xboard-node 向面板认证，请妥善保管。</p>
      <div class="xsem-inline"><button id="xsem-view-native-token" type="button">查看 Token</button><button id="xsem-reset-native-token" type="button">重置 Token</button></div>
      <div id="xsem-native-token-box" hidden><label>原生 Machine Token<input id="xsem-native-token" readonly autocomplete="off" spellcheck="false"></label><button id="xsem-copy-native-token" type="button">复制 Token</button><button id="xsem-hide-native-token" type="button">隐藏 Token</button></div>
    </article>
    <article class="xsem-card"><h4>安装 xboard-node</h4><p>在目标服务器执行安装命令，以 Machine Mode 接入当前服务器。</p><button id="xsem-native-command" type="button">获取原生安装命令</button>
      <div id="xsem-native-secret" hidden><label>安装命令<textarea id="xsem-native-value" rows="3" readonly spellcheck="false" autocomplete="off"></textarea></label><button id="xsem-native-copy" type="button">复制原生命令</button></div>
    </article>
    <article class="xsem-card" id="xsem-snell-load-card" hidden>
      <h4>Snell 监督进程负载</h4>
      <p id="xsem-snell-host"></p><p id="xsem-snell-component"></p><small id="xsem-snell-load-freshness"></small>
      <h4>原生 xboard-node 组件负载（Snell 只读采样）</h4>
      <p id="xsem-native-component"></p><small>仅 Linux cgroup v2 标准 xboard-node.service 单元直属进程；不支持或进程归属不确定时显示未知。RSS 可能重复计入共享页，不代表服务认证状态。</small>
      <p id="xsem-snell-history-status" role="status"></p>
      <div class="xsem-load-grid">
        <div><h4>Snell 主机历史</h4><div id="xsem-snell-host-chart" class="xsem-chart"></div><small>CPU（蓝） · 内存（绿） · 状态文件系统（橙）</small></div>
        <div><h4>Snell 组件 CPU 历史</h4><div id="xsem-snell-cpu-chart" class="xsem-chart"></div><small>占整机 CPU 容量 %</small></div>
        <div><h4>Snell 组件 RSS 历史</h4><div id="xsem-snell-rss-chart" class="xsem-chart"></div><small>监督进程及子进程 RSS 合计（MiB）</small></div>
        <div><h4>原生组件 CPU 历史</h4><div id="xsem-native-cpu-chart" class="xsem-chart"></div><small>原生 service 占整机 CPU 容量 %</small></div>
        <div><h4>原生组件 RSS 历史</h4><div id="xsem-native-rss-chart" class="xsem-chart"></div><small>原生 service 直属进程 RSS 合计（MiB）</small></div>
      </div>
      <small>历史范围与上方 1h / 6h / 12h / 24h 一致。每分钟保留最后一次有效采样，跨维护代际和采样中断不连线。</small>
      <small>主机 CPU/内存只选一个来源，不叠加；Snell RSS 为监督进程与子进程 RSS 之和（共享页可能重复）。磁盘为 Snell 状态目录所在文件系统，并非单进程磁盘占用。</small>
    </article>
    <article class="xsem-card"><div class="xsem-head"><h4>安装 xboard-node-snell</h4><span id="xsem-scope" class="xsem-chip"></span></div><p id="xsem-snell-state"></p><p>独立 Scope 认证，不影响原生 Token。</p>
      <button id="xsem-bootstrap" type="button" disabled>重置未使用的 Snell Token</button><small>首次启用或未使用凭证可直接重置；已使用凭证请走下方排空维护。</small>
      <div id="xsem-snell-secret" hidden><label>安装命令<textarea id="xsem-snell-value" rows="3" readonly spellcheck="false" autocomplete="off"></textarea></label><button id="xsem-snell-copy" type="button">复制 Snell 命令</button></div>
    </article>
    <article id="xsem-maintenance" class="xsem-card" hidden>
      <div class="xsem-head"><h4>Snell 安全维护</h4><span id="xsem-maintenance-state"></span></div>
      <p id="xsem-maintenance-note"></p><small>维护暂停本机全部 Snell 接入，不影响原生 xboard-node。需要支持维护确认的新节点端。</small>
      <div class="xsem-inline"><button id="xsem-maint-rotate" type="button">安全轮换 Token</button><button id="xsem-maint-retire" type="button">退役 Snell 扩展</button><button id="xsem-maint-finish" type="button" disabled>完成维护</button><button id="xsem-maint-reissue" type="button" hidden>补发 Token</button><button id="xsem-maint-cancel" type="button" hidden>取消维护</button></div>
      <div id="xsem-rotation-secret" hidden><label>新 Snell Token（仅本次显示）<input id="xsem-rotation-token" readonly autocomplete="off" spellcheck="false"></label><button id="xsem-rotation-copy" type="button">复制新 Token</button>
        <small id="xsem-rotation-command"></small><small>停止 Snell 服务，将新 Token 放入 root 专用 0600 文件，再执行更新命令。启动后刷新详情确认新认证。不要使用旧安装器重新绑定。</small>
      </div>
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
