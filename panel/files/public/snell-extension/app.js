'use strict';
let base='',token='',state={agents:[],nodes:[],instances:[]};
const $=id=>document.getElementById(id);
const message=t=>{$('notice').textContent=t;};
async function request(path,data){
 if(!base||!token)throw Error('请先连接管理 API');
 const response=await fetch(base+path,{method:data===undefined?'GET':'POST',headers:{Authorization:'Bearer '+token,Accept:'application/json','Content-Type':'application/json'},body:data===undefined?undefined:JSON.stringify(data),cache:'no-store',redirect:'error'});
 if(!response.ok)throw Error('请求失败 HTTP '+response.status+'（请检查权限及参数）');
 return response.json();
}
function values(form){const data=Object.fromEntries(new FormData(form));for(const el of form.elements){if(el.type==='checkbox')data[el.name]=el.checked;else if(el.type==='number'||el.name==='agent_id'||el.name==='version')data[el.name]=Number(el.value);}return data;}
function row(body,cells,actions=[]){const tr=document.createElement('tr');for(const value of cells){const td=document.createElement('td');td.textContent=String(value??'—');tr.append(td);}if(actions.length){const td=document.createElement('td');for(const [label,fn]of actions){const b=document.createElement('button');b.type='button';b.textContent=label;b.className='secondary';b.onclick=()=>task(fn,b);td.append(b);}tr.append(td);}body.append(tr);}
function stamp(t){return t?new Date(Number(t)*1000).toLocaleString():'—';}
async function task(fn,button){if(button)button.disabled=true;try{await fn();message('操作成功');}catch(e){message(e.message);}finally{if(button)button.disabled=false;}}
async function refresh(){state=await request('/index');for(const key of ['agents','nodes','instances'])$(key).replaceChildren();const select=$('node').elements.agent_id,prev=select.value;select.replaceChildren();for(const a of state.agents){const o=document.createElement('option');o.value=a.id;o.textContent=`${a.id} · ${a.name}`;select.append(o);row($('agents'),[a.id,a.name,`${a.public_start}-${a.public_end}`,a.versions,stamp(a.last_seen),a.enabled?'启用':'禁用',a.billing?'扣费':'仅统计'],[[a.enabled?'禁用':'启用',async()=>{await request('/agent/update',{id:a.id,enabled:!a.enabled,billing:!!a.billing});await refresh();}],['重新生成注册凭证',async()=>{const x=await request('/agent/enrollment',{id:a.id});showEnrollment(x); }]]);}if(prev)select.value=prev;
 for(const n of state.nodes){const p=n.protocol_settings||{};row($('nodes'),[n.id,n.name,n.host,p.agent_id,p.version,n.enabled?'启用':'禁用',n.show?'展示':'隐藏'],[['编辑',()=>edit(n)]]);}
 for(const i of state.instances){row($('instances'),[i.id,i.node_id,i.user_id,`${i.port} / ${i.backend_port}`,i.desired?'运行':'停止',i.ready&&Date.now()/1000-Number(i.last_report)<180?'已监听':'未就绪',i.observed_u,i.observed_d,i.fault]);}}
function showEnrollment(x){$('enroll').hidden=false;$('enroll').textContent=`Agent ID: ${x.id}\nEnrollment token: ${x.enrollment_token}\n有效期: ${x.expires_in} 秒`;}
function edit(n){const f=$('node'),p=n.protocol_settings||{};for(const k of ['id','name','host','rate'])f.elements[k].value=n[k];f.elements.group_ids.value=(n.group_ids||[]).join(',');for(const k of ['agent_id','version','mode','shadow_host'])f.elements[k].value=p[k]??'';for(const k of ['shadow_tls','surge','mihomo'])f.elements[k].checked=!!p[k];for(const k of ['enabled','show'])f.elements[k].checked=!!n[k];f.scrollIntoView({behavior:'smooth'});}
$('connect').addEventListener('submit',e=>{e.preventDefault();task(async()=>{const path=$('api').value.trim().replace(/\/$/,'');if(!/^\/api\/v2\/[A-Za-z0-9_-]+\/snell$/.test(path))throw Error('仅允许当前站点的管理 API 路径');base=path;token=$('token').value.trim().replace(/^Bearer\s+/i,'');$('token').value='';await refresh();},e.submitter);});
$('agent').addEventListener('submit',e=>{e.preventDefault();task(async()=>{showEnrollment(await request('/agent/create',values(e.currentTarget||$('agent'))));await refresh();},e.submitter);});
$('node').addEventListener('submit',e=>{e.preventDefault();const data=values($('node'));data.group_ids=String(data.group_ids).split(',').map(x=>Number(x.trim())).filter(x=>Number.isInteger(x)&&x>0);data.id=data.id?Number(data.id):null;if(data.version!==6)data.mode='default';task(async()=>{await request('/node/save',data);await refresh();},e.submitter);});
$('newNode').onclick=()=>{$('node').reset();$('node').elements.id.value='';};
