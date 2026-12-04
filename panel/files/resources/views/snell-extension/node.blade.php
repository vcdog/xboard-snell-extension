{{-- Version-owned node management preview. Original React route remains available. --}}
<link rel="stylesheet" href="/snell-extension/node.css">
<dialog id="xse-node-preview" data-admin-base="/api/v2/{{ $secure_path }}">
  <header class="xsen-head"><div><h2>节点管理</h2><p>管理所有节点，包括添加、删除、编辑等操作。</p></div><div class="xsen-actions"><button id="xsen-add" type="button" class="xsen-primary">＋ 添加节点</button><a href="#/server/manage?xse-native=1" id="xsen-native">返回完整原生节点管理</a></div></header>
  <p id="xsen-notice" role="status" aria-live="polite"></p>
  <div id="xsen-list">
    <div class="xsen-toolbar">
      <input id="xsen-search" aria-label="搜索节点" placeholder="搜索节点名称、ID 或地址">
      <label><span>类型</span><select id="xsen-type" aria-label="类型"></select></label>
      <label><span>服务器</span><select id="xsen-machine" aria-label="服务器"></select></label>
      <label><span>权限组</span><select id="xsen-group" aria-label="权限组"></select></label>
      <button id="xsen-refresh" type="button">刷新</button>
      <select id="xsen-batch" aria-label="批量操作"><option value="">操作</option><option value="show">显示所选原生节点</option><option value="hide">隐藏所选原生节点</option><option value="enable">激活所选原生节点</option><option value="disable">停用所选原生节点</option><option value="reset">重置所选原生节点流量</option><option value="delete">删除所选独立原生节点</option><option value="snell-enable">启用所选 Snell 节点</option><option value="snell-stop">停止所选 Snell 节点</option><option value="snell-retire">退役所选 Snell 节点</option></select><button id="xsen-batch-run" type="button">执行</button>
      <button id="xsen-sort-edit" type="button">编辑排序</button><a href="#/server/manage?xse-native=1">更多原生操作 ↗</a>
    </div>
    <div class="xsen-scroll"><table><thead><tr><th><input id="xsen-all" type="checkbox" aria-label="选择当前页全部"></th><th><button type="button" id="xsen-sort-id">节点ID ↕</button></th><th>显隐</th><th>节点</th><th>部署方式</th><th>地址</th><th title="原生：最近流量用户；Snell：实际会话用户。活跃 IP 用户、授权用户与连接数另列。">在线人数</th><th>倍率</th><th>权限组</th><th>流量使用</th><th>操作</th></tr></thead><tbody id="xsen-rows"></tbody></table></div>
    <footer class="xsen-toolbar xsen-footer"><span id="xsen-count"></span><label>每页显示<select id="xsen-size"><option>10</option><option>20</option><option selected>50</option><option>100</option><option>500</option></select></label><span id="xsen-page"></span><button id="xsen-first" type="button" aria-label="跳转到第一页">«</button><button id="xsen-prev" type="button" aria-label="上一页">‹</button><button id="xsen-next" type="button" aria-label="下一页">›</button><button id="xsen-last" type="button" aria-label="跳转到最后一页">»</button></footer>
    <small>原生节点支持显隐、批量启停及流量重置；独立原生节点支持复制与删除。Machine 关联节点须先解除关联再删除；Snell 发布、启停、退役使用独立接口，混合批量操作禁止。完整原生编辑仍使用原生页面。</small>
  </div>
  <section id="xsen-order-editor" hidden>
    <div class="xsen-head"><h3>编辑排序</h3><button id="xsen-order-cancel" type="button">取消</button></div>
    <p>调整全部未退役节点的统一顺序，不受当前筛选和分页影响；只修改展示排序，不改变显隐、接入或计费。</p>
    <div class="xsen-scroll"><table><thead><tr><th>顺序</th><th>节点</th><th>类型</th><th>操作</th></tr></thead><tbody id="xsen-order-rows"></tbody></table></div>
    <div class="xsen-actions"><button id="xsen-order-save" type="button" class="xsen-primary">保存排序</button></div>
  </section>
  <section id="xsen-migrate-editor" hidden>
    <div class="xsen-head"><h3>迁移已使用 Snell 节点</h3><button id="xsen-migrate-cancel" type="button">取消</button></div>
    <p>先复制源节点到目标服务器形成未激活草稿。启动维护会暂停源服务器全部 Snell 接入，待节点端排空及面板审计通过后，在服务器详情中完成迁移并激活目标。</p>
    <label>目标草稿<select id="xsen-migrate-target"></select></label>
    <button id="xsen-migrate-begin" type="button" class="xsen-primary">启动迁移维护</button>
  </section>
  <section id="xsen-policy-editor" hidden>
    <div class="xsen-head"><h3>已使用节点安全计费变更</h3><button id="xsen-policy-cancel" type="button">取消</button></div>
    <p id="xsen-policy-node"></p><p>变更将暂停该 Machine 的全部 Snell 节点。旧账单及历史 Grant 保留；必须等待真实节点排空并在服务器详情确认，才应用新策略。</p>
    <form id="xsen-policy-form" autocomplete="off">
      <label>固定倍率<input name="rate" type="number" min="0.01" max="100" step="0.01" required></label>
      <label>累计流量上限（字节，0 为不限）<input name="transfer_enable" type="text" inputmode="numeric" pattern="[0-9]+" required></label>
      <label><input name="rate_time_enable" type="checkbox">启用分时倍率</label>
      <label>分时倍率（每行 HH:MM-HH:MM,倍率）<textarea name="rate_time_ranges" rows="4"></textarea></label>
      <button type="submit" class="xsen-primary">申请排空及计费变更</button>
    </form>
  </section>
  <section id="xsen-transport-editor" hidden>
    <div class="xsen-head"><h3>Shadow-TLS V3 传输配置（回环研发）</h3><button id="xsen-transport-cancel" type="button">取消</button></div>
    <p id="xsen-transport-node"></p><p>仅支持 127.0.0.1 本机测试。两个测试端口必须与本机 Snell Machine 的显式配置一致，不会启动公网监听或公开订阅。外层密码由面板生成并加密保存，不在页面回显；每次配置变更轮换外层密码。</p>
    <form id="xsen-transport-form" autocomplete="off">
      <label><input type="checkbox" name="shadowtls_enabled">启用 Shadow-TLS V3</label>
      <div id="xsen-transport-fields">
        <label>TLS 测试证书 SNI<input name="sni" maxlength="253"></label>
        <div class="xsen-grid"><label>本机 TLS 测试端口<input name="handshake_port" type="number" min="1024" max="65535"></label><label>本机 TCP Echo 测试端口<input name="target_port" type="number" min="1024" max="65535"></label></div>
        <label><input type="checkbox" name="rotate_password">仅轮换现有外层密码（也需排空已使用节点）</label>
      </div>
      <small id="xsen-transport-hint"></small>
      <button type="submit" class="xsen-primary">保存传输配置</button>
    </form>
  </section>
  <section id="xsen-meta-editor" hidden>
    <div class="xsen-head"><h3>编辑节点名称及标签</h3><button id="xsen-meta-cancel" type="button">取消</button></div>
    <p>仅修改展示信息，不改变接入、权限组、倍率、协议、端口或计费。使用流量插件的已激活节点需额外审核。</p>
    <form id="xsen-meta-form" autocomplete="off">
      <label>节点名称<input name="name" required maxlength="100"></label>
      <label>标签（每行一个，最多 20 个）<textarea name="tags" rows="5" maxlength="660"></textarea></label>
      <button type="submit" class="xsen-primary">保存</button>
    </form>
  </section>
  <section id="xsen-editor" hidden>
    <div class="xsen-head"><h3 id="xsen-editor-title">添加节点</h3><button id="xsen-cancel" type="button">取消</button></div>
    <form id="xsen-form" autocomplete="off">
      <label>类型<select name="type"><option value="snell">Snell</option><optgroup label="原生协议（使用原生表单）"><option value="shadowsocks">Shadowsocks</option><option value="vmess">VMess</option><option value="trojan">Trojan</option><option value="hysteria">Hysteria</option><option value="vless">VLess</option><option value="tuic">TUIC</option><option value="socks">SOCKS</option><option value="naive">Naive</option><option value="http">HTTP</option><option value="mieru">Mieru</option><option value="anytls">AnyTLS</option></optgroup></select></label>
      <p id="xsen-native-form" hidden>所选协议由原生 XBoard 管理。<a id="xsen-native-create" href="#/server/manage?xse-native=1">返回原生页面添加节点 ↗</a></p>
      <div id="xsen-snell-fields">
        <p id="xsen-copy-note" hidden role="status"></p>
        <h4>基础配置</h4>
        <label>节点名称<input name="name" maxlength="100" required></label>
        <label>服务器<select name="machine" required></select><small>仅允许选择已启用 Snell 接入的原生服务器；不重复创建 Machine。</small></label>
        <label>倍率<input name="rate" type="number" min="0.01" max="100" step="0.01" value="1.00" required></label>
        <label>权限组<select name="group_ids" multiple size="6" required></select></label>
        <label>自定义 ID（可选，不替换数据库主键）<input name="code" maxlength="64" pattern="[A-Za-z0-9_.-]+"></label>
        <label>节点累计流量上限（字节，0 为不限）<input name="transfer_enable" type="text" inputmode="numeric" pattern="[0-9]+" value="0"><small>达到已结算上限后停止新增授权；已有连接及待结算流量仍可能超过上限。</small></label>
        <label><input name="rate_time_enable" type="checkbox"> 启用分时倍率</label>
        <label>分时倍率（每行 HH:MM-HH:MM,倍率）<textarea name="rate_time_ranges" rows="3" placeholder="00:00-06:59,0.50"></textarea><small>按面板时区，起止分钟均含；跨午夜拆成两段。需开启 XSE_NATIVE_TIME_RATE。</small></label>
        <h4>地址配置</h4>
        <div class="xsen-grid"><label>域名 / IPv4<input name="host" maxlength="253" required></label><label>端口<input name="port" type="number" min="1024" max="65535" required></label></div>
        <small>当前 Snell 接口仅支持相同的外部/内部端口，不支持动态端口范围。</small>
        <h4>协议配置</h4>
        <div class="xsen-grid"><label>Snell 版本<select name="version"><option value="6">Snell V6</option><option value="5">Snell V5</option></select></label><label>模式<select name="mode"><option value="default">default</option><option value="unshaped">unshaped</option></select></label></div>
        <small>当前后端仅验收 V5/V6，V5 固定 default。节点使用独立用户凭证。标签使用名称及标签编辑入口；符合条件的草稿可保存后进入 Shadow-TLS 回环研发配置。</small>
        <p>提交创建草稿，不自动激活或公开订阅。仅从未激活的草稿可编辑；退役保留计费证据。</p>
        <button id="xsen-save" type="submit" class="xsen-primary">提交</button>
      </div>
    </form>
  </section>
</dialog>
<script defer src="/snell-extension/node.js"></script>
