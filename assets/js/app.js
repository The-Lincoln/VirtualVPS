(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const csrf = $('meta[name="csrf-token"]').content;
  const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const state = { view: 'overview' };

  async function api(action, {method='GET',body=null,params={}}={}) {
    const headers = {};
    if (method !== 'GET') headers['X-CSRF-Token'] = csrf;
    if (body) headers['Content-Type'] = 'application/json';
    const response = await fetch(`api.php?${new URLSearchParams({action,...params})}`, {
      method, headers, body: body ? JSON.stringify(body) : null,
    });
    const result = await response.json().catch(() => ({ok:false,error:'Invalid server response.'}));
    if (!response.ok || !result.ok) throw new Error(result.error || 'Request failed.');
    return result;
  }
  function toast(message,type='success') {
    const id=`toast-${Date.now()}`;
    $('#toastBox').insertAdjacentHTML('beforeend',`<div id="${id}" class="toast text-bg-${type} border-0" role="status"><div class="d-flex"><div class="toast-body">${esc(message)}</div><button class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div></div>`);
    const el=document.getElementById(id);new bootstrap.Toast(el,{delay:3000}).show();el.addEventListener('hidden.bs.toast',()=>el.remove());
  }
  const pct=(n,total)=>Math.min(100,Math.round(Number(n)/Math.max(1,Number(total))*100));
  const progress=(n,total,label)=>`<div class="d-flex justify-content-between small mb-1"><span class="text-secondary">${esc(label)}</span><span>${esc(n)} / ${esc(total)}</span></div><div class="progress"><div class="progress-bar ${pct(n,total)>85?'bg-danger':pct(n,total)>65?'bg-warning':'bg-primary'}" style="width:${pct(n,total)}%"></div></div>`;
  const heading=(icon,title,action='')=>`<div class="d-flex justify-content-between align-items-center mb-3"><h5 class="mb-0"><i class="bi bi-${icon} me-2"></i>${title}</h5>${action}</div>`;
  const addButton=label=>`<button class="btn btn-sm btn-primary" data-action="show-form"><i class="bi bi-plus-lg"></i> ${label}</button>`;

  const views = {
    services:{title:'Services',icon:'gear',endpoint:'services.list',headers:['Service','Status','Port','Memory','CPU','Enabled','Actions'],render:items=>items.map(s=>`<tr><td>${esc(s.name)}</td><td><span class="badge badge-status-${esc(s.status)}">${esc(s.status)}</span></td><td>${esc(s.port||'—')}</td><td>${esc(s.memory_mb)} MB</td><td>${esc(s.cpu_percent)}%</td><td>${s.enabled?'enabled':'disabled'}</td><td><div class="btn-group btn-group-sm">${['start','restart','stop',s.enabled?'disable':'enable'].map(c=>`<button class="btn btn-outline-secondary" data-action="service" data-id="${s.id}" data-cmd="${c}">${c}</button>`).join('')}</div></td>`).join('')},
    users:{title:'Users',icon:'people',endpoint:'users.list',add:'New User',headers:['Username','Shell','Role','Status','Created','Actions'],render:items=>items.map(u=>`<tr><td>${esc(u.username)}</td><td><code>${esc(u.shell)}</code></td><td>${esc(u.role)}</td><td>${u.disabled?'disabled':'active'}</td><td>${esc(u.created_at)}</td><td>${del(u.id)}</td>`).join(''),form:[['username','Username','text'],['shell','Shell','select',[['/bin/bash','/bin/bash'],['/bin/sh','/bin/sh'],['/usr/sbin/nologin','nologin']]],['role','Role','select',[['user','User'],['readonly','Read-only']]]]},
    firewall:{title:'Firewall Rules',icon:'shield-lock',endpoint:'firewall.list',add:'Add Rule',headers:['Direction','Protocol','Port','Source','Action','Comment','Actions'],render:items=>items.map(r=>`<tr><td>${esc(r.direction)}</td><td>${esc(r.protocol)}</td><td>${esc(r.port||'—')}</td><td>${esc(r.source)}</td><td>${esc(r.action)}</td><td>${esc(r.comment||'—')}</td><td>${del(r.id)}</td>`).join(''),form:[['direction','Direction','select',[['in','Inbound'],['out','Outbound']]],['protocol','Protocol','select',[['tcp','TCP'],['udp','UDP'],['icmp','ICMP'],['any','Any']]],['port','Ports','text'],['source','Source','text'],['action','Action','select',[['allow','Allow'],['deny','Deny']]],['comment','Comment','text']]},
    cron:{title:'Cron Jobs',icon:'clock-history',endpoint:'cron.list',add:'Add Job',headers:['Schedule','Command','User','Status','Actions'],render:items=>items.map(c=>`<tr><td><code>${esc(c.schedule)}</code></td><td><code>${esc(c.command)}</code></td><td>${esc(c.user)}</td><td>${c.active?'active':'paused'}</td><td><button class="btn btn-sm btn-outline-warning" data-action="toggle" data-id="${c.id}">${c.active?'Pause':'Enable'}</button> ${del(c.id)}</td>`).join(''),form:[['schedule','Schedule','text'],['command','Command','text'],['user','Run as user','text']]},
    databases:{title:'Databases',icon:'database',endpoint:'databases.list',add:'Create Database',headers:['Name','Engine','Size','Created','Actions'],render:items=>items.map(d=>`<tr><td><code>${esc(d.name)}</code></td><td>${esc(d.engine)}</td><td>${esc(d.size_mb)} MB</td><td>${esc(d.created_at)}</td><td>${del(d.id)}</td>`).join(''),form:[['name','Name','text'],['engine','Engine','select',[['sqlite','SQLite'],['mysql','MySQL'],['postgres','PostgreSQL']]]]},
    dns:{title:'DNS Records',icon:'globe2',endpoint:'dns.list',add:'Add Record',headers:['Host','Type','Value','TTL','Actions'],render:items=>items.map(d=>`<tr><td><code>${esc(d.host)}</code></td><td>${esc(d.type)}</td><td><code>${esc(d.value)}</code></td><td>${esc(d.ttl)}s</td><td>${del(d.id)}</td>`).join(''),form:[['host','Host','text'],['type','Type','select',[['A','A'],['AAAA','AAAA'],['CNAME','CNAME'],['MX','MX'],['TXT','TXT']],],['value','Value','text'],['ttl','TTL in seconds','number']]},
  };
  function del(id){return `<button class="btn btn-sm btn-outline-danger" data-action="delete" data-id="${esc(id)}">Delete</button>`;}
  function formMarkup(form) {
    if(!form)return '';
    return `<form class="card p-3 mb-3 d-none" id="entryForm"><div class="row g-3">${form.map(([name,label,type,choices])=>`<div class="col-md-6"><label class="form-label" for="f-${name}">${label}</label>${type==='select'?`<select class="form-select" id="f-${name}" name="${name}">${choices.map(([v,l])=>`<option value="${esc(v)}">${esc(l)}</option>`).join('')}</select>`:`<input class="form-control" id="f-${name}" name="${name}" type="${type}" ${name==='ttl'?'min="60" value="3600"':''} ${name==='user'?'value="root"':''} required>`}</div>`).join('')}</div><div class="mt-3 d-flex gap-2"><button class="btn btn-primary" type="submit">Save</button><button class="btn btn-outline-secondary" type="button" data-action="hide-form">Cancel</button></div></form>`;
  }
  function table(headers,html) { return `<div class="card"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr>${headers.map(h=>`<th>${h}</th>`).join('')}</tr></thead><tbody>${html||`<tr><td colspan="${headers.length}" class="empty">No records yet</td></tr>`}</tbody></table></div></div>`; }

  async function overview() {
    const {host,metrics,services,logs}=await api('overview');
    $('#viewRoot').innerHTML=`<div class="d-flex justify-content-between align-items-start mb-4"><div><h4 class="mb-1">${esc(host.hostname)}</h4><div class="text-secondary small">${esc(host.os)} · ${esc(host.ip)} · ${esc(host.kernel)}</div><div class="small text-warning mt-1">Sample metrics only; no host OS commands are run.</div></div><button class="btn btn-sm btn-outline-secondary" data-action="refresh">Refresh</button></div>
    <div class="row g-3 mb-4"><div class="col-md-6 col-xl-3"><div class="stat-card"><div class="stat-label">CPU</div><div class="stat-value">${esc(metrics.cpu_percent)}%</div>${progress(metrics.cpu_percent,100,'simulated load')}</div></div><div class="col-md-6 col-xl-3"><div class="stat-card"><div class="stat-label">Memory</div><div class="stat-value">${(metrics.mem_used_mb/1024).toFixed(1)} GB</div>${progress(metrics.mem_used_mb,metrics.mem_limit_mb,'used MB')}</div></div><div class="col-md-6 col-xl-3"><div class="stat-card"><div class="stat-label">Disk</div><div class="stat-value">${esc(metrics.disk_used_gb)} GB</div>${progress(metrics.disk_used_gb,metrics.disk_limit_gb,'used GB')}</div></div><div class="col-md-6 col-xl-3"><div class="stat-card"><div class="stat-label">Services</div><div class="stat-value">${metrics.services_running}/${metrics.services_total}</div><div class="small text-secondary mt-2">running (simulated)</div></div></div></div>
    <div class="row g-3"><section class="col-xl-7"><div class="card p-3"><h6 class="section-title">Services</h6>${table(['Name','Status','Port','Memory'],services.map(s=>`<tr><td>${esc(s.name)}</td><td><span class="badge badge-status-${esc(s.status)}">${esc(s.status)}</span></td><td>${esc(s.port||'—')}</td><td>${esc(s.memory_mb)} MB</td></tr>`).join(''))}</div></section><section class="col-xl-5"><div class="card p-3"><h6 class="section-title">Recent activity</h6>${logs.map(l=>`<div class="log-line"><span class="ts">${esc(l.created_at)}</span> <span class="lvl-${esc(l.level)}">[${esc(l.level)}]</span> <strong>${esc(l.source)}</strong>: ${esc(l.message)}</div>`).join('')||'<div class="empty">No logs yet</div>'}</div></section></div>`;
  }
  async function listView(name) {
    const config=views[name],{items}=await api(config.endpoint);
    $('#viewRoot').innerHTML=`${heading(config.icon,config.title,config.add?addButton(config.add):'')}${formMarkup(config.form)}${table(config.headers,config.render(items))}`;
    if(config.form)$('#entryForm').addEventListener('submit',async ev=>{
      ev.preventDefault();const body=Object.fromEntries(new FormData(ev.currentTarget));
      const endpoint={users:'users.save',firewall:'firewall.add',cron:'cron.add',databases:'databases.add',dns:'dns.add'}[name];
      try{await api(endpoint,{method:'POST',body});toast('Saved successfully.');await render(name);}catch(error){toast(error.message,'danger');}
    });
  }
  async function logs() {
    const {items}=await api('logs.list',{params:{limit:200}});
    $('#viewRoot').innerHTML=`${heading('journal-text','System Logs',`<button class="btn btn-sm btn-outline-secondary" data-action="refresh">Reload</button>`)}<div class="card p-3">${items.map(l=>`<div class="log-line"><span class="ts">${esc(l.created_at)}</span> <span class="lvl-${esc(l.level)}">[${esc(l.level)}]</span> <strong>${esc(l.source)}</strong>: ${esc(l.message)}</div>`).join('')||'<div class="empty">No logs</div>'}</div>`;
  }
  async function settings() {
    const {items}=await api('settings.get'),fields=[['hostname','Hostname','text'],['ssh_port','SSH Port','number'],['cpu_limit_cores','CPU Limit (cores)','number'],['memory_limit_mb','Memory Limit (MB)','number'],['disk_limit_gb','Disk Limit (GB)','number'],['bandwidth_tb','Bandwidth (TB)','number']];
    $('#viewRoot').innerHTML=`${heading('sliders','VPS Settings')}<div class="alert alert-warning">These are dashboard demo values and do not change host configuration.</div><form class="card p-4" id="settingsForm"><div class="row g-3">${fields.map(([name,label,type])=>`<div class="col-md-6"><label class="form-label" for="s-${name}">${label}</label><input class="form-control" id="s-${name}" name="${name}" type="${type}" value="${esc(items[name]??'')}" required></div>`).join('')}</div><button class="btn btn-primary mt-4" type="submit">Save Settings</button></form>`;
    $('#settingsForm').addEventListener('submit',async ev=>{ev.preventDefault();try{await api('settings.save',{method:'POST',body:Object.fromEntries(new FormData(ev.currentTarget))});toast('Settings saved.');}catch(error){toast(error.message,'danger');}});
  }
  const renderers={overview,services:()=>listView('services'),users:()=>listView('users'),firewall:()=>listView('firewall'),cron:()=>listView('cron'),databases:()=>listView('databases'),dns:()=>listView('dns'),logs,settings};
  async function render(name) {
    state.view=renderers[name]?name:'overview';
    $$('#navMenu [data-view]').forEach(a=>a.classList.toggle('active',a.dataset.view===state.view));
    $('#viewRoot').innerHTML='<div class="text-center py-5"><div class="spinner-border"></div></div>';
    try{await renderers[state.view]();}catch(error){$('#viewRoot').innerHTML=`<div class="alert alert-danger">${esc(error.message)}</div>`;}
  }
  document.addEventListener('DOMContentLoaded',()=>{
    $$('#navMenu [data-view]').forEach(link=>link.addEventListener('click',ev=>{ev.preventDefault();history.replaceState(null,'',`#${link.dataset.view}`);render(link.dataset.view);}));
    $('#viewRoot').addEventListener('click',async ev=>{
      const button=ev.target.closest('[data-action]');if(!button)return;
      const action=button.dataset.action,view=state.view;
      if(action==='show-form'){$('#entryForm')?.classList.remove('d-none');return;}
      if(action==='hide-form'){$('#entryForm')?.classList.add('d-none');return;}
      if(action==='refresh'){render(view);return;}
      try{
        if(action==='service')await api('services.action',{method:'POST',body:{id:button.dataset.id,cmd:button.dataset.cmd}});
        else if(action==='toggle')await api('cron.toggle',{method:'POST',body:{id:button.dataset.id}});
        else if(action==='delete'){
          if(!confirm('Delete this item?'))return;
          const endpoint={users:'users.delete',firewall:'firewall.delete',cron:'cron.delete',databases:'databases.delete',dns:'dns.delete'}[view];
          await api(endpoint,{method:'POST',body:{id:button.dataset.id}});
        }else return;
        toast(action==='delete'?'Deleted.':'Updated.');await render(view);
      }catch(error){toast(error.message,'danger');}
    });
    render(location.hash.slice(1));
    setInterval(()=>{if(state.view==='overview'&&document.visibilityState==='visible')render('overview');},15000);
  });
})();
