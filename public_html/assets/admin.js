'use strict';
(()=>{
const sidebar=document.querySelector('#cms-sidebar'),toggle=document.querySelector('.nav-toggle'),main=document.querySelector('#cms-main'),overlay=document.querySelector('.g2-nav-overlay'),header=document.querySelector('.topbar');
if(!sidebar||!toggle||!main)return;
document.body.classList.add('g2-js');
const mobile=matchMedia('(max-width:850px)'),search=document.querySelector('#nav-search'),closeNav=document.querySelector('.g2-nav-close');
const focusable=el=>[...el.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),summary,[tabindex="0"]')].filter(x=>x.getClientRects().length&&!x.hidden);
let drawer=false;
function setDrawer(open,restore=true){
 drawer=!!open&&mobile.matches;
 toggle.setAttribute('aria-expanded',String(drawer));
 sidebar.classList.toggle('open',drawer);if(overlay)overlay.hidden=!drawer;
 if(drawer){
  sidebar.setAttribute('role','dialog');sidebar.setAttribute('aria-modal','true');
  main.inert=true;header.inert=true;document.body.classList.add('g2-drawer-open');(closeNav||search)?.focus();
 }else{
  sidebar.removeAttribute('role');sidebar.removeAttribute('aria-modal');
  main.inert=false;header.inert=false;document.body.classList.remove('g2-drawer-open');
  if(restore&&mobile.matches)toggle.focus();
 }
}
toggle.addEventListener('click',()=>setDrawer(!drawer));closeNav?.addEventListener('click',()=>setDrawer(false));overlay?.addEventListener('click',()=>setDrawer(false));
mobile.addEventListener('change',()=>setDrawer(false,false));
sidebar.querySelectorAll('.nav-link').forEach(l=>l.addEventListener('click',()=>{if(drawer)setDrawer(false,false);}));
document.addEventListener('keydown',e=>{
 if(!drawer)return;
 if(e.key==='Escape'){e.preventDefault();setDrawer(false);return;}
 if(e.key==='Tab'){const f=focusable(sidebar);if(!f.length)return;const first=f[0],last=f[f.length-1];if(e.shiftKey&&(document.activeElement===first||!sidebar.contains(document.activeElement))){e.preventDefault();last.focus();}else if(!e.shiftKey&&(document.activeElement===last||!sidebar.contains(document.activeElement))){e.preventDefault();first.focus();}}
});
const normalize=s=>s.toLocaleLowerCase().replace(/ي/g,'ی').replace(/ك/g,'ک').trim();
const groups=[...sidebar.querySelectorAll('.nav-group')];let saved=null;
if(search){search.addEventListener('input',()=>{
 let q=normalize(search.value);if(q&&!saved)saved=groups.map(g=>g.open);let matches=0;
 groups.forEach((g,i)=>{const links=[...g.querySelectorAll('.nav-link')];let count=0;for(const link of links){const show=!q||normalize(link.textContent).includes(q);link.hidden=!show;if(show)count++;}g.hidden=count===0;matches+=count;if(q&&count)g.open=true;else if(!q&&saved)g.open=saved[i];});
 if(!q)saved=null;document.querySelector('#nav-empty').hidden=matches>0;
});}
const dialog=document.querySelector('.g2-command-dialog'),openBtn=document.querySelector('.g2-command-open'),closeBtn=document.querySelector('.g2-command-close'),field=document.querySelector('#g2-command-input'),results=document.querySelector('.g2-command-results'),count=document.querySelector('.g2-command-count');
if(dialog&&openBtn&&closeBtn&&field&&results&&count&&typeof dialog.showModal==='function'){
 const items=[...sidebar.querySelectorAll('.nav-link')].map(a=>({label:a.textContent.trim(),href:a.getAttribute('href'),group:a.closest('.nav-group')?.querySelector('summary')?.textContent.trim()||'',icon:a.querySelector('use')?.getAttribute('href')?.split('#').pop()||'pages'})).filter(x=>/^\?admin=[a-z-]+$/.test(x.href));
 let current=0,visible=[],previous=null;
 function choose(i){if(!visible.length)return;current=(i+visible.length)%visible.length;const links=[...results.querySelectorAll('a')];links.forEach((a,n)=>a.classList.toggle('active',n===current));links[current]?.scrollIntoView({block:'nearest'});}
 function render(){results.replaceChildren();const q=normalize(field.value);visible=items.filter(x=>!q||normalize(x.label+' '+x.group+' '+x.href).includes(q));current=0;visible.forEach((it,i)=>{const link=document.createElement('a');link.className='g2-command-result';link.href=it.href;link.append(window.NWG2.icon(it.icon));const title=document.createElement('span');title.textContent=it.label;const section=document.createElement('small');section.textContent=it.group;link.append(title,section);link.addEventListener('focus',()=>choose(i));results.append(link);});
 count.textContent=visible.length?visible.length+' بخش قابل دسترس':'نتیجه‌ای یافت نشد.';choose(0);
 }
 function open(){if(dialog.open)return;previous=drawer?toggle:document.activeElement;if(drawer)setDrawer(false,false);field.value='';dialog.showModal();render();field.focus();}
 openBtn.addEventListener('click',open);closeBtn.addEventListener('click',()=>dialog.close());dialog.addEventListener('close',()=>{if(previous&&previous.isConnected&&!previous.inert&&previous.getClientRects().length)previous.focus();else openBtn.focus();});
 field.addEventListener('input',render);field.addEventListener('keydown',e=>{if(e.key==='ArrowDown'){e.preventDefault();choose(current+1);}else if(e.key==='ArrowUp'){e.preventDefault();choose(current-1);}else if(e.key==='Enter'&&visible.length){e.preventDefault();results.querySelectorAll('a')[current]?.click();}});
 document.addEventListener('keydown',e=>{if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'&&!document.activeElement?.isContentEditable&&!['INPUT','TEXTAREA','SELECT'].includes(document.activeElement?.tagName)){e.preventDefault();open();}});
}
// Search is purely client-side and does not change content or publication.
document.querySelectorAll('[data-table-filter]').forEach(input=>{const key=input.dataset.tableFilter,table=document.getElementById(key),total=document.getElementById(key+'-count'),empty=document.getElementById(key+'-empty');if(!table)return;const rows=[...table.querySelectorAll('tbody tr')];const update=()=>{const q=normalize(input.value);let n=0;for(const row of rows){const show=!q||normalize([...row.cells].slice(0,2).map(c=>c.textContent).join(' ')).includes(q);row.hidden=!show;if(show)n++;}if(total)total.textContent=n+' مورد از '+rows.length;if(empty)empty.hidden=n!==0;};input.addEventListener('input',update);update();});
})();
(()=>{const button=document.querySelector('[data-copy-ai-draft]'),text=document.querySelector('#nw-ai-draft-copy'),status=document.querySelector('[data-copy-status]');if(!button||!text||!status)return;button.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(text.value);status.textContent='متن کپی شد؛ در پیش‌نویس جای‌گذاری کنید.';}catch{text.focus();text.select();status.textContent='متن انتخاب شد؛ با Ctrl+C کپی کنید.';}});})();
// H3: menu picker + saved-draft guard + private preview device. No network or publication here.
(()=>{const form=document.querySelector('#h3-shell-form');if(!form)return;const status=document.querySelector('#h3-dirty'),controls=[...form.querySelectorAll('input:not([type=hidden]),select,textarea')].filter(x=>!x.name.startsWith('pick_'));const snap=()=>JSON.stringify(controls.map(x=>x.value));const baseline=snap();const actions=[...document.querySelectorAll('button[value=h3_shell_publish],button[value=h3_shell_rollback],button[value=h3_shell_reset]')];let submitting=false;function sync(){const dirty=snap()!==baseline;status.textContent=dirty?'تغییر ذخیره‌نشده؛ ابتدا پیش‌نویس را ذخیره کنید.':'پیش‌نویس ذخیره‌شده';for(const a of actions){a.disabled=dirty;a.title=dirty?'ابتدا تغییرات را ذخیره یا صفحه را بازخوانی کنید.':'';}}
form.addEventListener('input',sync);form.addEventListener('change',sync);form.addEventListener('submit',()=>{submitting=true;});window.addEventListener('beforeunload',e=>{if(!submitting&&snap()!==baseline){e.preventDefault();e.returnValue='';}});for(const b of form.querySelectorAll('[data-h3-add]'))b.addEventListener('click',()=>{const name=b.dataset.h3Add,select=form.elements['pick_'+name],target=form.elements[name];if(!select?.value||!target)return;const rows=target.value.split(/\r?\n/).map(x=>x.trim()).filter(Boolean);if(rows.includes(select.value)){status.textContent='این صفحه قبلاً در فهرست قرار دارد.';return;}if(rows.length>=40){status.textContent='حداکثر ۴۰ پیوند مجاز است.';return;}rows.push(select.value);target.value=rows.join('\n');target.dispatchEvent(new Event('input',{bubbles:true}));target.focus();});
const frame=document.querySelector('.h3-preview-frame');for(const b of document.querySelectorAll('[data-h3-device]'))b.addEventListener('click',()=>{for(const x of document.querySelectorAll('[data-h3-device]')){x.classList.toggle('selected',x===b);x.setAttribute('aria-pressed',String(x===b));}frame.classList.toggle('h3-preview-mobile',b.dataset.h3Device==='mobile');});sync();})();

// H12: explicit page-only confirmations. Server enforces role, identity, generation and exact literal independently.
(()=>{for(const open of document.querySelectorAll('[data-h12-open]')){const dialog=document.getElementById('h12-'+open.dataset.h12Open+'-dialog');if(!dialog)continue;const input=dialog.querySelector('[data-h12-confirm]'),submit=dialog.querySelector('[data-h12-delete]');const reset=()=>{if(input){input.value='';submit.disabled=true;}};open.addEventListener('click',()=>{reset();dialog.showModal();(input||dialog.querySelector('[data-h12-close]')).focus();});for(const b of dialog.querySelectorAll('[data-h12-close]'))b.addEventListener('click',()=>dialog.close());dialog.addEventListener('close',()=>{reset();open.focus();});if(input)input.addEventListener('input',()=>{submit.disabled=input.value!=='DELETE';});}})();
