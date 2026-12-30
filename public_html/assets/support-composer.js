'use strict';
(()=>{for(const form of document.querySelectorAll('[data-nw-support-form]')){
 const file=form.querySelector('input[type=file]'),status=form.querySelector('.nw-support-file-status span'),clear=form.querySelector('[data-nw-support-clear]'),text=form.querySelector('textarea');if(!file||!status||!clear||!text)continue;
 const initial=status.textContent;const sync=()=>{const f=file.files?.[0];clear.hidden=!f;status.textContent=f?f.name+' · '+Math.ceil(f.size/1024)+' KiB':initial;file.setCustomValidity(f&&f.size>1048576?'حداکثر حجم پیوست ۱MiB است.':'');};
 file.addEventListener('change',sync);clear.addEventListener('click',()=>{file.value='';sync();file.focus();});
 const height=()=>{text.style.height='auto';text.style.height=Math.min(112,Math.max(38,text.scrollHeight))+'px';};text.addEventListener('input',height);height();sync();
}})();
