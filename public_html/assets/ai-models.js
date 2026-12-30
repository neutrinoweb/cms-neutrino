'use strict';
document.querySelectorAll('[data-nwca-models],[data-nwca-image-models]').forEach(b=>{
 const f=b.form,s=f.querySelector('[data-nwca-model-status]'),image=b.dataset.nwcaImageModels;
 const picker=f.querySelector('[data-nwca-model-picker]'),options=f.querySelector('[data-nwca-model-options]');
  if(options)options.addEventListener('change',()=>{if(options.value)f.elements.profile.value=options.value;});
 const clear=()=>{if(picker){picker.hidden=true;options.replaceChildren(new Option('انتخاب مدل',''));}};
 for(const field of ['profile','key'])if(f.elements[field])f.elements[field].addEventListener('change',clear);
 b.addEventListener('click',async()=>{
  const consent=f.elements[image==='openai'?'image_consent':image==='avalai'?'studio_consent':'consent'];
  if(!consent.checked){s.textContent='ابتدا رضایت ارسال کلید را تأیید کنید.';return;}
  clear();b.disabled=true;s.textContent='در حال استعلام فهرست…';
  try{
   const data=new FormData();
   data.set('csrf',f.elements.csrf.value);data.set('consent',consent.value);
   data.set('purpose',image?'image_'+image:f.elements.purpose.value);
   data.set('profile',image||f.elements.profile.value);
   data.set('key',f.elements[image==='openai'?'image_key':image==='avalai'?'studio_key':'key'].value);
   const r=await fetch('?nwca_models=1',{method:'POST',body:data,credentials:'same-origin'}),x=await r.json();
   if(!r.ok||!x.ok)throw Error(x.message||'خطای بررسی اتصال');
   if(x.state!=='metadata_ok'){s.textContent='خطای اتصال: '+x.state;return;}
   if(options&&Array.isArray(x.supported)){
    for(const v of x.supported)if([...f.elements.profile.options].some(o=>o.value===v))options.add(new Option(v,v));
    picker.hidden=options.length<2;
   }
   s.textContent='فهرست کلید دریافت شد: '+x.count+' شناسه؛ '+x.compatible_count+' مدل '+(image?'تصویر':'متن')+' سازگار با فهرست مستند CMS. '+(image?(x.supported.join('، ')||'هیچ‌کدام'):'مدل انتخابی '+(x.selected_found?'موجود':'ناموجود'))+' · دسترسی تولید واقعی هنوز آزمون نشده است.';
  }catch(e){s.textContent=e.message||'خطای ارتباط';}finally{b.disabled=false;}
 });
});
