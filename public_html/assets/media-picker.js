'use strict';
(()=>{
 const el=(tag,cls,text)=>{const a=document.createElement(tag);if(cls)a.className=cls;if(text!==undefined)a.textContent=text;return a;};
 const intId=(value)=>{if(typeof value!=='number'&&typeof value!=='string')return null;const n=Number(value);return Number.isInteger(n)&&n>=1&&n<=2147483647?n:null;};
 const rowsOf=(media)=>{if(!Array.isArray(media))return [];const seen=new Set(),out=[];
  for(const row of media.slice(0,300)){if(!row||typeof row!=='object')continue;const id=intId(row.id);if(id===null||seen.has(id))continue;seen.add(id);
   out.push({id,original_name:typeof row.original_name==='string'?row.original_name:'تصویر '+id,alt_text:typeof row.alt_text==='string'?row.alt_text:'',width:Number(row.width)||0,height:Number(row.height)||0});}return out;};
 let active=null;
 const open=({media=[],selected=null,onChoose}={})=>{
  if(typeof onChoose!=='function')return;
  if(active?.open)active.close();
  const previous=document.activeElement,initialRows=rowsOf(media),dialog=el('dialog','nw-media-dialog');
  if(typeof dialog.showModal!=='function')return;
  active=dialog;
  dialog.setAttribute('aria-labelledby','nw-media-picker-title');dialog.setAttribute('aria-describedby','nw-media-picker-help');
  const body=el('div','nw-media-dialog-inner'),head=el('header','nw-media-dialog-head'),intro=el('div');
  const title=el('h2',null,'انتخاب تصویر از کتابخانه رسانه');title.id='nw-media-picker-title';
  const desc=el('p','muted','تصویر مورد نظر را انتخاب کنید. فقط فایل‌های ثبت‌شده و معتبر CMS قابل استفاده‌اند.');desc.id='nw-media-picker-help';intro.append(title,desc);
  const close=el('button','button','بستن');close.type='button';close.addEventListener('click',()=>dialog.close());head.append(intro,close);body.append(head);
  const searchLabel=el('label','field');searchLabel.append(el('span',null,'جست‌وجو در رسانه‌ها'));const search=el('input');search.type='search';search.placeholder='نام فایل، توضیح یا شناسه';search.autocomplete='off';searchLabel.append(search);body.append(searchLabel);
  const status=el('p','nw-media-status muted');status.setAttribute('aria-live','polite');body.append(status);
  const grid=el('div','nw-media-picker-grid');body.append(grid);
  const nav=el('div','h13-media-pages'),back=el('button','button','قبلی'),next=el('button','button','بعدی'),pos=el('span','muted');back.type=next.type='button';nav.append(back,pos,next);body.append(nav);let page=1,last=1,timer,controller;
  const note=el('div','nw-media-dialog-foot'),link=el('a','button','مدیریت و بارگذاری رسانه ↗');link.href='?admin=media';link.target='_blank';link.rel='noopener';
  note.append(el('span','muted','جست‌وجو در تمام رسانه‌های ثبت‌شده سایت انجام می‌شود.'),link);body.append(note);dialog.append(body);
  const render=(filtered,total=filtered.length,p=1,l=1)=>{
   grid.replaceChildren();page=p;last=l;back.disabled=page<=1;next.disabled=page>=last;pos.textContent='صفحه '+page+' از '+last;status.textContent=total+' تصویر ثبت‌شده';
   if(!filtered.length){grid.append(el('p','nw-media-empty muted','نتیجه‌ای برای این جست‌وجو یافت نشد.'));return;}
   for(const r of filtered){const card=el('button','nw-media-choice'+(intId(selected)===r.id?' current':''));card.type='button';card.dataset.mediaId=String(r.id);card.setAttribute('aria-label','انتخاب '+r.original_name);
    if(intId(selected)===r.id)card.setAttribute('aria-pressed','true');else card.setAttribute('aria-pressed','false');
    const im=el('img');im.src='?media='+r.id;im.alt=r.alt_text||'';im.loading='lazy';im.decoding='async';
    const name=el('strong',null,r.original_name),meta=el('small','muted',r.width>0&&r.height>0?r.width+' × '+r.height+' · #'+r.id:'#'+r.id);
    card.append(im,name,meta);card.addEventListener('click',()=>{dialog.close();onChoose({...r});});grid.append(card);
   }};
  const load=async(p=1)=>{controller?.abort();controller=new AbortController();const lock=controller;back.disabled=next.disabled=true;grid.replaceChildren();status.textContent='در حال جست‌وجو…';try{const params=new URLSearchParams({media_picker:'1',q:search.value.trim(),pg:String(p)});const r=await fetch('?'+params,{credentials:'same-origin',cache:'no-store',signal:lock.signal,headers:{'Accept':'application/json'}});const x=await r.json();if(!r.ok||!x.ok||!Array.isArray(x.items)||!Number.isInteger(x.total)||!Number.isInteger(x.page)||!Number.isInteger(x.last))throw new Error('Bad media response');if(lock!==controller||!dialog.open)return;render(rowsOf(x.items),x.total,x.page,x.last);}catch(e){if(e.name==='AbortError'||lock!==controller||!dialog.open)return;grid.replaceChildren();status.textContent='کتابخانه در دسترس نیست؛ دوباره جست‌وجو کنید.';const retry=el('button','button','تلاش دوباره');retry.type='button';retry.addEventListener('click',()=>load(p));grid.append(retry);}};
  search.maxLength=120;search.addEventListener('input',()=>{clearTimeout(timer);controller?.abort();back.disabled=next.disabled=true;grid.replaceChildren();status.textContent='در حال جست‌وجو…';timer=setTimeout(()=>load(1),200);});back.addEventListener('click',()=>load(page-1));next.addEventListener('click',()=>load(page+1));dialog.addEventListener('keydown',event=>{if(event.key==='Escape'){event.preventDefault();event.stopPropagation();dialog.close();}});dialog.addEventListener('click',event=>{if(event.target===dialog)dialog.close();});
  dialog.addEventListener('close',()=>{clearTimeout(timer);controller?.abort();dialog.remove();if(active===dialog)active=null;if(previous?.isConnected)previous.focus();},{once:true});
  document.body.append(dialog);dialog.showModal();render(initialRows.slice(0,30));load(1);search.focus();
 };
 window.NWMediaPicker={open,rowsOf};
})();
