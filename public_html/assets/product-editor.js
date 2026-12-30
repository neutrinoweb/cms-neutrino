'use strict';
document.addEventListener('DOMContentLoaded',()=>{
 const root=document.querySelector('[data-product-editor]');if(!root)return;
 const q=(s,r=root)=>r.querySelector(s),all=(s,r=root)=>Array.from(r.querySelectorAll(s));
 const tabs=all('.product-tabs [data-product-tab]'),panels=all('[data-product-panel]');
 const key='nwcm-product-tab-'+root.dataset.productId;
 const available=new Set(panels.map(p=>p.dataset.productPanel));
 function activate(name){if(!available.has(name))name='info';panels.forEach(p=>p.hidden=p.dataset.productPanel!==name);tabs.forEach(t=>{if(t.dataset.productTab===name)t.setAttribute('aria-current','page');else t.removeAttribute('aria-current');});try{sessionStorage.setItem(key,name)}catch{}}
 function desired(){let tab=location.hash.replace(/^#product-/,'');if(available.has(tab))return tab;try{tab=sessionStorage.getItem(key)}catch{}return available.has(tab)?tab:'info'}
 all('[data-product-tab]').forEach(a=>a.addEventListener('click',()=>activate(a.dataset.productTab)));
 window.addEventListener('hashchange',()=>activate(desired()));activate(desired());
 // Structured variant controls preserve the exact existing textarea contract.
 all('.product-variant-form').forEach(form=>{
  const field=q('textarea[name=options]',form),fallback=q('[data-variant-fallback]',form),enhanced=q('[data-variant-options]',form),rows=q('[data-variant-rows]',form),add=q('[data-variant-add]',form),err=q('[data-variant-error]',form);if(!field||!rows)return;
  const make=(tag,attrs={},text='')=>{let e=document.createElement(tag);for(let [k,v] of Object.entries(attrs))e.setAttribute(k,v);if(text)e.textContent=text;return e};
  function sync(){
   const items=all('.product-option-row',rows);let values=[],seen=new Set(),message='';
   items.forEach(item=>{const [n,v]=all('input',item);let name=n.value.trim(),val=v.value.trim();
    n.setCustomValidity('');v.setCustomValidity('');
    if(!name&&!val)return;
    if(!name||name.includes('=')||/[\r\n]/.test(name)||seen.has(name)){n.setCustomValidity('نام ویژگی معتبر و غیرتکراری وارد کنید.');message='نام ویژگی معتبر و غیرتکراری وارد کنید.'}
    if(!val||/[\r\n]/.test(val)){v.setCustomValidity('مقدار ویژگی را کامل کنید.');message='مقدار ویژگی را کامل کنید.'}
    if(name)seen.add(name);values.push(name+'='+val);
   });
   field.value=values.join('\n');add.disabled=items.length>=6;err.textContent=message;
   return !message;
  }
  function row(name='',value=''){
   if(all('.product-option-row',rows).length>=6)return;
   let el=make('div',{class:'product-option-row'}),nl=make('label',{class:'field'}),vl=make('label',{class:'field'});nl.append(make('span',{},'نام ویژگی'));vl.append(make('span',{},'مقدار'));
   let n=make('input',{type:'text',maxlength:'60',placeholder:'مثلاً رنگ'}),v=make('input',{type:'text',maxlength:'80',placeholder:'مثلاً مشکی'});n.value=name;v.value=value;nl.append(n);vl.append(v);
   let del=make('button',{type:'button',class:'button', 'aria-label':'حذف ویژگی'},'حذف');el.append(nl,vl,del);rows.append(el);
   n.addEventListener('input',sync);v.addEventListener('input',sync);del.addEventListener('click',()=>{el.remove();sync()});sync();
  }
  const lines=field.value.split(/\r?\n/).filter(Boolean);
  if(lines.length>6||lines.some(s=>!s.includes('=')))return; // preserve fallback if an unexpected historical format exists
  lines.forEach(s=>{const i=s.indexOf('=');row(s.slice(0,i),s.slice(i+1))});
  fallback.hidden=true;enhanced.hidden=false;add.addEventListener('click',()=>row());
  form.addEventListener('submit',e=>{if(!sync()){e.preventDefault();form.reportValidity()}});sync();
 });
 // Visual gallery preserves exact newline-ID input, including selected media beyond current library page.
 const field=q('textarea[name=gallery]'),fallback=q('[data-gallery-fallback]'),enhanced=q('[data-gallery-enhanced]'),selected=q('[data-gallery-selected]'),note=q('[data-gallery-note]'),count=q('[data-gallery-count]');
 if(!field||!selected)return;
 const media=new Map(all('[data-gallery-media]').map(m=>[m.dataset.galleryMedia,m.dataset.mediaName||'']));
 let ids=field.value.split(/\s+/).filter(Boolean);if(ids.some(id=>!/^\d+$/.test(id))||ids.length>12||new Set(ids).size!==ids.length)return;
 const make=(tag,attrs={},text='')=>{let e=document.createElement(tag);for(let [k,v] of Object.entries(attrs))e.setAttribute(k,v);if(text)e.textContent=text;return e};
 const toggles=all('[data-gallery-toggle]');
 function render(){field.value=ids.join('\n');count.textContent=ids.length+'/12';selected.replaceChildren();
  if(!ids.length)selected.append(make('p',{class:'muted'},'هنوز تصویری انتخاب نشده است.'));
  ids.forEach((id,i)=>{const card=make('div',{class:'product-selected-card'}),img=make('img',{src:'?media='+encodeURIComponent(id),alt:media.get(id)||'تصویر '+id,loading:'lazy'}),label=make('small',{},(i===0?'کاور · ':'')+'#'+id+' '+(media.get(id)||'')),controls=make('div',{class:'product-gallery-actions'});
   const earlier=make('button',{type:'button',class:'button','aria-label':'انتقال تصویر به قبل'},'↑'),later=make('button',{type:'button',class:'button','aria-label':'انتقال تصویر به بعد'},'↓'),remove=make('button',{type:'button',class:'button','aria-label':'حذف تصویر از گالری'},'حذف');earlier.disabled=i===0;later.disabled=i===ids.length-1;
   earlier.addEventListener('click',()=>{[ids[i-1],ids[i]]=[ids[i],ids[i-1]];render()});later.addEventListener('click',()=>{[ids[i+1],ids[i]]=[ids[i],ids[i+1]];render()});remove.addEventListener('click',()=>{ids.splice(i,1);render()});
   controls.append(earlier,later,remove);card.append(img,label,controls);selected.append(card);
  });
  toggles.forEach(t=>{let on=ids.includes(t.dataset.galleryToggle);t.setAttribute('aria-pressed',String(on));t.textContent=on?'حذف از انتخاب':'انتخاب تصویر';t.disabled=!on&&ids.length>=12});
 }
 toggles.forEach(t=>{t.hidden=false;t.addEventListener('click',()=>{const id=t.dataset.galleryToggle;if(ids.includes(id))ids=ids.filter(x=>x!==id);else if(ids.length<12)ids.push(id);else{note.textContent='حداکثر ۱۲ تصویر مجاز است.';return}note.textContent='';render()})});
 const browse=q('[data-gallery-browse]');if(browse)browse.addEventListener('click',()=>{if(!window.NWMediaPicker){note.textContent='کتابخانه در دسترس نیست.';return;}window.NWMediaPicker.open({onChoose:r=>{const id=String(r.id);media.set(id,r.original_name||'');if(ids.includes(id)){note.textContent='این تصویر قبلاً انتخاب شده است.';}else if(ids.length>=12){note.textContent='حداکثر ۱۲ تصویر مجاز است.';}else{ids.push(id);note.textContent='تصویر به انتخاب اضافه شد؛ ذخیره جداگانه است.';}render();}});});
 fallback.hidden=true;enhanced.hidden=false;render();
});
