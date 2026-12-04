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
      <button id="xsen-refresh" type="button">刷新</button><a href="#/server/manage?xse-native=1">原生批量操作 / 编辑排序 ↗</a>
    </div>
    <div class="xsen-scroll"><table><thead><tr><th><input id="xsen-all" type="checkbox" aria-label="选择当前页全部"></th><th><button type="button" id="xsen-sort-id">节点ID ↕</button></th><th>显隐</th><th>节点</th><th>部署方式</th><th>地址</th><th>在线人数</th><th>倍率</th><th>权限组</th><th>流量使用</th><th>操作</th></tr></thead><tbody id="xsen-rows"></tbody></table></div>
    <footer class="xsen-toolbar xsen-footer"><span id="xsen-count"></span><label>每页显示<select id="xsen-size"><option>10</option><option>20</option><option selected>50</option><option>100</option><option>500</option></select></label><span id="xsen-page"></span><button id="xsen-first" type="button" aria-label="跳转到第一页">«</button><button id="xsen-prev" type="button" aria-label="上一页">‹</button><button id="xsen-next" type="button" aria-label="下一页">›</button><button id="xsen-last" type="button" aria-label="跳转到最后一页">»</button></footer>
    <small>UAT 统一节点预览：原生节点的完整编辑、复制、批量操作及排序仍由原生页面处理；Snell 操作使用独立生命周期接口。</small>
  </div>
  <section id="xsen-editor" hidden>
    <div class="xsen-head"><h3 id="xsen-editor-title">添加节点</h3><button id="xsen-cancel" type="button">取消</button></div>
    <form id="xsen-form" autocomplete="off">
      <label>类型<select name="type"><option value="snell">Snell</option><optgroup label="原生协议（使用原生表单）"><option value="shadowsocks">Shadowsocks</option><option value="vmess">VMess</option><option value="trojan">Trojan</option><option value="hysteria">Hysteria</option><option value="vless">VLess</option><option value="tuic">TUIC</option><option value="socks">SOCKS</option><option value="naive">Naive</option><option value="http">HTTP</option><option value="mieru">Mieru</option><option value="anytls">AnyTLS</option></optgroup></select></label>
      <p id="xsen-native-form" hidden>所选协议由原生 XBoard 管理。<a id="xsen-native-create" href="#/server/manage?xse-native=1">返回原生页面添加节点 ↗</a></p>
      <div id="xsen-snell-fields">
        <h4>基础配置</h4>
        <label>节点名称<input name="name" maxlength="100" required></label>
        <label>服务器<select name="machine" required></select><small>仅允许选择已启用 Snell 接入的原生服务器；不重复创建 Machine。</small></label>
        <label>倍率<input name="rate" type="number" min="0.01" max="100" step="0.01" value="1.00" required></label>
        <label>权限组<select name="group_ids" multiple size="6" required></select></label>
        <h4>地址配置</h4>
        <div class="xsen-grid"><label>域名 / IPv4<input name="host" maxlength="253" required></label><label>端口<input name="port" type="number" min="1024" max="65535" required></label></div>
        <small>当前 Snell 接口仅支持相同的外部/内部端口，不支持动态端口范围。</small>
        <h4>协议配置</h4>
        <div class="xsen-grid"><label>Snell 版本<select name="version"><option value="6">Snell V6</option><option value="5">Snell V5</option></select></label><label>模式<select name="mode"><option value="default">default</option><option value="unshaped">unshaped</option></select></label></div>
        <small>当前后端仅验收 V5/V6，V5 固定 default。节点使用独立用户凭证。未实现的自定义 ID、标签、动态倍率、流量上限及 Shadow-TLS 不提供虚假可写字段。</small>
        <p>提交创建草稿，不自动激活或公开订阅。仅从未激活的草稿可编辑；退役保留计费证据。</p>
        <button id="xsen-save" type="submit" class="xsen-primary">提交</button>
      </div>
    </form>
  </section>
</dialog>
<script defer src="/snell-extension/node.js"></script>
