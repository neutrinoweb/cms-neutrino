'use strict';
(()=>{
 const root=document.querySelector('#post-editor');if(!root)return;
 const form=document.querySelector('#post-editor-form'),data=document.querySelector('#post-blocks-data'),mediaData=document.querySelector('#post-media-data'),container=document.querySelector('#post-block-list'),toolbar=document.querySelector('#post-insert-toolbar'),status=document.querySelector('#post-writing-status');
 if(!form||!data||!mediaData||!container||!toolbar||!status)return;
 const can=root.dataset.editable==='1',el=(tag,cls,text)=>{const a=document.createElement(tag);if(cls)a.className=cls;if(text!==undefined)a.textContent=text;return a;};
 let blocks,media;
 try{blocks=JSON.parse(data.value||'[]');media=JSON.parse(mediaData.value||'[]');if(!Array.isArray(blocks)||!Array.isArray(media))throw new Error('Invalid editor state');}
 catch(error){status.textContent='محتوای ذخیره‌شده قابل خواندن نیست. برای جلوگیری از بازنویسی، ذخیره غیرفعال شد.';document.querySelectorAll('button[value=save_content],button[value=publish_content],button[value=unpublish_content],button[value=restore_revision]').forEach(x=>x.disabled=true);document.addEventListener('submit',e=>{if(e.target===form||e.target.id==='post-publish-form'||e.target.querySelector('button[value=restore_revision]'))e.preventDefault();});return;}
 const G=window.NWG1;const types={...G.types,hero:'سربرگ معرفی',heading:'عنوان بخش',text:'پاراگراف',cards:'شبکه کارت‌ها',cta:'دعوت به اقدام','blog-list':'آخرین مقالات',image:'تصویر','product-list':'فهرست محصولات','product-detail':'جزئیات محصول'};
 const make=(type,level=2)=>({
  text:{type:'text',text:''},heading:{type:'heading',text:'عنوان بخش',level},hero:{type:'hero',title:'عنوان معرفی',text:''},cards:{type:'cards',title:'کارت‌های معرفی',items:[{title:'عنوان کارت',text:''}]},cta:{type:'cta',title:'دعوت به اقدام',text:'',button_label:'اطلاعات بیشتر',button_url:'?page=contact'},'blog-list':{type:'blog-list',title:'آخرین مقالات',limit:6},'product-list':{type:'product-list',title:'محصولات',limit:6},'product-detail':{type:'product-detail',title:'جزئیات محصول'}
 })[type]||G.makers[type]?.();
 let active=blocks.length-1,dirty=false,removed=null,submitting=false,device='desktop',group=null,groupAt=0,styleOpen=-1,previewOpen=false;
 const button=(label,fn,cls='button')=>{const b=el('button',cls,label);b.type='button';b.disabled=!can;b.addEventListener('click',fn);return b;};
 const clone=x=>JSON.parse(JSON.stringify(x));
 const metaInputs=[...form.querySelectorAll('input[name=title],input[name=description],textarea[name=excerpt]')],snap=()=>JSON.stringify({blocks,meta:metaInputs.map(x=>x.value)});const baseline=snap();let prior=baseline,back=[],forward=[];let undoBtn,redoBtn;let h4=null;const guarded=[...document.querySelectorAll('button[value=publish_content],button[value=unpublish_content],button[value=restore_revision]')];const setDirty=(key=null)=>{const now=snap(),t=Date.now();if(now!==prior){if(!key||group!==key||t-groupAt>1000){back.push(prior);if(back.length>80)back.shift();}forward=[];prior=now;group=key;groupAt=t;dirty=now!==baseline;setPreview(false);}sync();};
 const countWords=()=>{let parts=[];for(const b of blocks){for(const k of ['title','text','alt'])if(typeof b[k]==='string')parts.push(b[k]);if(b.runs)for(const run of b.runs)parts.push(run.text);if(b.rows)for(const row of b.rows)parts.push(...row);if(Array.isArray(b.items))for(const item of b.items){if(typeof item==='string')parts.push(item);if(item&&typeof item.title==='string')parts.push(item.title);if(item&&typeof item.text==='string')parts.push(item.text);}}return parts.join(' ').trim().split(/\s+/u).filter(Boolean).length;};
 const sync=()=>{data.value=JSON.stringify(blocks);if(undoBtn)undoBtn.disabled=!can||!back.length;if(redoBtn)redoBtn.disabled=!can||!forward.length;guarded.forEach(x=>{x.disabled=!can||dirty;x.title=dirty?'ابتدا تغییرات را ذخیره یا واگرد کنید.':'';});status.textContent=blocks.length+' بلوک · '+countWords()+' واژه · '+(dirty?'تغییرات ذخیره نشده':'نسخه ذخیره‌شده');h4?.changed();};
 const selectCard=(i)=>{active=i;container.querySelectorAll('.post-block-card').forEach((x,n)=>x.classList.toggle('active',n===i));navigatorList?.querySelectorAll('button').forEach(x=>{const on=Number(x.dataset.index)===i;x.classList.toggle('selected',on);x.setAttribute('aria-current',on?'true':'false');});};
 const focusCard=(i)=>{const card=container.children[i];if(card?.classList.contains('post-block-card')){card.querySelector('textarea,input,select,button')?.focus();card.scrollIntoView({block:'nearest'});}};
 const modify=(fn,focus=false)=>{if(!can)return;fn();setDirty();render();if(focus)focusCard(active);};
 const insert=(b)=>{if(blocks.length>=60){alert('حداکثر ۶۰ بلوک در یک نوشته مجاز است.');return;}modify(()=>{const i=Math.min(Math.max(active+1,0),blocks.length);blocks.splice(i,0,b);active=i;},true);};
 const pickImage=(b=null)=>{if(!can)return;if(!window.NWMediaPicker){alert('کتابخانه رسانه بارگیری نشده است.');return;}window.NWMediaPicker.open({media,selected:b?.media_id,onChoose:r=>{if(b){modify(()=>{b.media_id=r.id;if(!b.alt)b.alt=r.alt_text||'';});}else insert({type:'image',media_id:r.id,alt:r.alt_text||''});}});};
 const addType=(type,level)=>{if(type==='image')pickImage();else {const b=make(type,level);if(b)insert(b);}};
 const barButtons=[['+ متن غنی','rich-text'],['+ پاراگراف ساده','text'],['عنوان H2','heading',2],['عنوان H3','heading',3],['+ تصویر','image'],['+ دکمه / CTA','cta']];
 for(const [label,type,level] of barButtons)toolbar.append(button(label,()=>addType(type,level),type==='rich-text'?'button primary':'button'));
 const more=el('select','post-more-blocks');more.setAttribute('aria-label','بلوک‌های بیشتر');for(const [v,t] of [['','بلوک‌های بیشتر'],['list',types.list],['quote',types.quote],['table',types.table],['hero',types.hero],['cards',types.cards],['blog-list',types['blog-list']],['product-list',types['product-list']],['product-detail',types['product-detail']]]){const o=el('option',null,t);o.value=v;more.append(o);}more.disabled=!can;more.addEventListener('change',()=>{if(more.value)addType(more.value);more.value='';});toolbar.append(more);
 function recall(from,to){if(!can||!from.length)return;to.push(snap());const x=JSON.parse(from.pop());blocks=x.blocks;metaInputs.forEach((el,i)=>el.value=x.meta[i]);active=Math.min(active,blocks.length-1);if(active<0&&blocks.length)active=0;prior=snap();dirty=prior!==baseline;group=null;styleOpen=Math.min(styleOpen,blocks.length-1);setPreview(false);render();}
 undoBtn=button('واگرد',()=>recall(back,forward));redoBtn=button('از نو',()=>recall(forward,back));toolbar.append(undoBtn,redoBtn);
 function field(card,label,value,onChange,{kind='text',opts=[],max=0,required=false,cls=''}={}){
  const wrap=el('label','field');wrap.append(el('span',null,label));const x=el(kind==='textarea'?'textarea':kind==='select'?'select':'input',cls);
  if(kind==='select')for(const [v,t] of opts){const o=el('option',null,t);o.value=String(v);x.append(o);}else if(kind!=='textarea')x.type=kind;
  x.value=String(value??'');x.disabled=!can;if(max)x.maxLength=max;if(required)x.required=true;
  x.addEventListener('input',()=>{if(!can)return;onChange(x.value);setDirty(x);renderNavigator();});x.addEventListener('change',()=>{if(!can)return;onChange(x.value);setDirty();renderNavigator();});wrap.append(x);card.append(wrap);return x;
 }
 const textField=(card,label,v,set,opts={})=>field(card,label,v,set,{kind:'textarea',max:10000,cls:'post-paragraph',...opts});
 const shortField=(card,label,v,set,max=400,required=true)=>field(card,label,v,set,{max,required});
 function renderBlock(b,i){
  const card=el('article','post-block-card'+(active===i?' active':''));card.setAttribute('aria-label',(i+1)+' · '+(types[b.type]||'بلوک'));card.dataset.blockIndex=String(i);card.dataset.blockType=b.type||'';card.addEventListener('focusin',()=>selectCard(i));
  const controls=el('div','post-block-bar'),badge=el('span','badge gray',(i+1)+' · '+(types[b.type]||'بلوک ناشناخته'));controls.append(badge);
  if(can){
   const actions=el('div','post-block-actions');
   const up=button('',()=>modify(()=>{[blocks[i-1],blocks[i]]=[blocks[i],blocks[i-1]];active=i-1;},true));up.append(window.NWG2.icon('up'));up.disabled=i===0;up.setAttribute('aria-label','انتقال بلوک به بالا');
   const down=button('',()=>modify(()=>{[blocks[i],blocks[i+1]]=[blocks[i+1],blocks[i]];active=i+1;},true));down.append(window.NWG2.icon('down'));down.disabled=i===blocks.length-1;down.setAttribute('aria-label','انتقال بلوک به پایین');
   const duplicate=button('تکثیر',()=>{if(blocks.length>=60)return;modify(()=>{blocks.splice(i+1,0,clone(b));active=i+1;},true);});duplicate.disabled=blocks.length>=60;
   const del=button('حذف',()=>modify(()=>{removed={index:i,block:clone(b)};blocks.splice(i,1);active=Math.min(i,blocks.length-1);}), 'button danger');
   actions.append(up,down,duplicate,del);controls.append(actions);
  }
  card.append(controls);
  if(b.type==='text'){
   textField(card,'متن پاراگراف',b.text,v=>b.text=v);
   if(can)card.append(button('تبدیل به عنوان H2',()=>{if(new TextEncoder().encode(b.text).length>500){alert('برای تبدیل به عنوان، ابتدا متن را به حداکثر ۵۰۰ بایت کوتاه کنید؛ متن فعلی حفظ شد.');return;}modify(()=>{blocks[i]={type:'heading',level:2,text:b.text.trim()?b.text:'عنوان بخش',...(b.style?{style:b.style}:{})};active=i;},true);}));
   if(can)card.append(button('تبدیل به متن غنی',()=>modify(()=>{blocks[i]={type:'rich-text',runs:[{text:b.text}],...(b.style?{style:b.style}:{})};active=i;},true)));
  }else if(['rich-text','list','table'].includes(b.type)){G.controls(b,card,can,fn=>{fn();setDirty(document.activeElement);renderNavigator();},fn=>modify(fn));}
  else if(b.type==='quote'){textField(card,'نقل‌قول',b.text,v=>b.text=v,{max:5000});}
  else if(b.type==='heading'){
   field(card,'عنوان',b.text,v=>b.text=v,{max:500,required:true,cls:'post-heading'});
   field(card,'سطح عنوان',b.level,v=>b.level=Number(v),{kind:'select',opts:[[2,'H2 · بخش اصلی'],[3,'H3 · زیربخش'],[4,'H4 · زیربخش جزئی']]});
   if(can)card.append(button('تبدیل به پاراگراف',()=>modify(()=>{blocks[i]={type:'text',text:b.text,...(b.style?{style:b.style}:{})};active=i;},true)));
  }else if(b.type==='image'){
   const im=el('img','post-image-preview');const id=Number(b.media_id);if(Number.isInteger(id)&&id>0&&id<=2147483647){im.src='?media='+id;im.alt=b.alt||'';im.loading='lazy';card.append(im);}
   if(can)card.append(button('انتخاب / تغییر تصویر',()=>pickImage(b)));
   shortField(card,'متن جایگزین تصویر',b.alt,v=>{b.alt=v;im.alt=v;},250,false);
  }else if(b.type==='hero'||b.type==='cta'){
   shortField(card,'عنوان',b.title,v=>b.title=v);textField(card,'توضیحات',b.text,v=>b.text=v,{max:2000});
   if('button_label'in b){shortField(card,'متن دکمه',b.button_label,v=>b.button_label=v,180);shortField(card,'مسیر داخلی دکمه',b.button_url,v=>b.button_url=v,80);}
   if(can&&b.type==='hero')card.append(button('button_label'in b?'حذف دکمه':'افزودن دکمه',()=>modify(()=>{if('button_label'in b){delete b.button_label;delete b.button_url;}else{b.button_label='اطلاعات بیشتر';b.button_url='?page=contact';}})));
  }else if(b.type==='cards'){
   shortField(card,'عنوان شبکه',b.title,v=>b.title=v);
   b.items.forEach((item,n)=>{const section=el('div','post-card-fields');section.append(el('span','muted','کارت '+(n+1)));shortField(section,'عنوان کارت',item.title,v=>item.title=v,300);textField(section,'توضیح کارت',item.text,v=>item.text=v,{max:1600});if(can&&b.items.length>1)section.append(button('حذف کارت',()=>modify(()=>b.items.splice(n,1))));card.append(section);});
   if(can&&b.items.length<12)card.append(button('افزودن کارت',()=>modify(()=>b.items.push({title:'کارت جدید',text:''}))));
  }else if(b.type==='blog-list'||b.type==='product-list'||b.type==='product-detail'){
   shortField(card,'عنوان',b.title,v=>b.title=v);card.append(el('p','muted','داده واقعی منتشرشده از CMS تأمین می‌شود؛ پیش‌نمایش نسخه ذخیره‌شده را ببینید.'));
   if(b.type!=='product-detail')field(card,'تعداد موارد',b.limit,v=>b.limit=Number(v),{kind:'select',opts:Array.from({length:b.type==='product-list'?24:12},(_,n)=>[n+1,String(n+1)])});
   if(b.type==='product-list')shortField(card,'نامک دسته (اختیاری)',b.category_slug||'',v=>{if(v)b.category_slug=v;else delete b.category_slug;},64,false);
  }else card.append(el('p','muted','این بلوک بدون تغییر نگهداری شده است.'));
  const details=el('details','g3-post-style');details.open=styleOpen===i;details.append(el('summary',null,'ظاهر واکنش‌گرا · '+({desktop:'دسکتاپ',tablet:'تبلت',mobile:'موبایل'}[device])));const controlsHost=el('div');details.append(controlsHost);
  function paintStyle(){if(!details.open||controlsHost.childNodes.length)return;G.styleEditor(b,controlsHost,can,fn=>{fn();setDirty();controlsHost.replaceChildren();paintStyle();},device);}
  details.addEventListener('toggle',()=>{if(details.open){styleOpen=i;for(const other of container.querySelectorAll('.g3-post-style[open]'))if(other!==details)other.open=false;paintStyle();}else if(styleOpen===i){styleOpen=-1;}});paintStyle();card.append(details);
  return card;
 }
 const navigatorPanel=el('section','panel g3-post-navigator'),navHead=el('h3',null,'ساختار نوشته'),navigatorList=el('nav','g3-post-nav-list'),navigatorSearch=el('input');navigatorList.setAttribute('aria-label','لایه‌های نوشته');navigatorSearch.type='search';navigatorSearch.placeholder='جست‌وجوی عنوان یا بلوک';navigatorSearch.setAttribute('aria-label','جست‌وجوی لایه‌های نوشته');const navigatorDetails=el('details','g3-post-nav-details');const navigatorSummary=el('summary',null,'ساختار نوشته و جست‌وجوی بلوک‌ها');navigatorDetails.append(navigatorSummary,navigatorSearch,navigatorList);navigatorPanel.append(navHead,navigatorDetails);const narrow=matchMedia('(max-width:1020px)');function placeNavigator(){if(narrow.matches){toolbar.after(navigatorPanel);navigatorDetails.open=false;}else{root.querySelector('.post-editor-side')?.prepend(navigatorPanel);navigatorDetails.open=true;}}placeNavigator();narrow.addEventListener('change',placeNavigator);
 const normalize=x=>String(x).toLowerCase().replace(/ي/g,'ی').replace(/ك/g,'ک').trim();
 function renderNavigator(){navigatorList.replaceChildren();const q=normalize(navigatorSearch.value);for(const [i,b] of blocks.entries()){const text=(b.title||b.text||b.runs?.map(r=>r.text).join('')||'').trim().slice(0,70);const name=(types[b.type]||'بلوک')+(text?' · '+text:'');if(q&&!normalize(name).includes(q))continue;const a=el('button','button'+(i===active?' selected':''),(i+1)+' · '+name);a.type='button';a.dataset.index=i;a.setAttribute('aria-current',i===active?'true':'false');a.addEventListener('click',()=>{selectCard(i);focusCard(i);});navigatorList.append(a);}if(!navigatorList.children.length)navigatorList.append(el('p','muted','نتیجه‌ای یافت نشد.'));}
 navigatorSearch.addEventListener('input',renderNavigator);
 const previewButton=document.querySelector('#g1-post-preview'),previewWrap=document.querySelector('#g1-post-frame-wrap'),previewFrame=previewWrap?.querySelector('iframe');
 const deviceGroup=el('div','g3-post-devices device-switch');deviceGroup.setAttribute('role','group');deviceGroup.setAttribute('aria-label','اندازه پیش‌نمایش و تنظیم ظاهر');for(const [d,label] of Object.entries({desktop:'دسکتاپ',tablet:'تبلت',mobile:'موبایل'})){const b=el('button','button'+(d===device?' selected':''),label);b.type='button';b.dataset.postDevice=d;b.setAttribute('aria-pressed',String(d===device));b.addEventListener('click',()=>{device=d;for(const x of deviceGroup.children){x.classList.toggle('selected',x===b);x.setAttribute('aria-pressed',String(x===b));}if(previewWrap)previewWrap.className='saved-preview g3-post-preview-shell device-'+d;render();});deviceGroup.append(b);}
 const previewMeasure=el('span','g3-preview-measure muted'),wideBtn=el('button','button','نمای بزرگ');wideBtn.type='button';wideBtn.setAttribute('aria-pressed','false');wideBtn.hidden=true;let wide=false;function wideView(open){wide=open;document.body.classList.toggle('editor-fullscreen',open);root.classList.toggle('g3-wide-preview',open);wideBtn.setAttribute('aria-pressed',String(open));wideBtn.textContent=open?'خروج از نمای بزرگ':'نمای بزرگ';}wideBtn.addEventListener('click',()=>wideView(!wide));function measurePreview(){if(previewOpen&&previewFrame)previewMeasure.textContent='عرض واقعی: '+Math.round(previewFrame.getBoundingClientRect().width)+'px';}if(previewFrame&&typeof ResizeObserver==='function')new ResizeObserver(measurePreview).observe(previewFrame);
 if(previewButton){previewButton.setAttribute('aria-pressed','false');previewButton.setAttribute('aria-controls','g1-post-frame-wrap');previewButton.before(deviceGroup);previewButton.after(wideBtn,previewMeasure);previewWrap.className='saved-preview g3-post-preview-shell device-desktop';previewButton.addEventListener('click',()=>setPreview(!previewOpen));}else toolbar.after(deviceGroup);
 function setPreview(open){if(!previewButton)return;if(open===previewOpen)return;previewOpen=open;previewWrap.hidden=!open;wideBtn.hidden=!open;if(!open){previewMeasure.textContent='';if(wide)wideView(false);}previewButton.setAttribute('aria-pressed',String(open));previewButton.classList.toggle('selected',open);previewButton.textContent=open?'بازگشت به نگارش':'پیش‌نمایش تغییرات محلی';if(open){sync();G.preview(form,previewFrame.name,data);measurePreview();}}
 function render(){container.replaceChildren();if(!blocks.length)container.append(el('p','muted','مقاله خالی است؛ از ابزار بالا نخستین بلوک را اضافه کنید.'));blocks.forEach((b,i)=>container.append(renderBlock(b,i)));renderNavigator();sync();}
 for(const f of metaInputs){f.disabled=!can;f.addEventListener('input',()=>setDirty(f));}form.addEventListener('focusout',()=>{group=null;});
 form.addEventListener('submit',()=>{sync();submitting=true;});
 document.addEventListener('submit',event=>{if(dirty&&(event.target.id==='post-publish-form'||event.target.querySelector('button[value=restore_revision]'))){event.preventDefault();status.textContent='ابتدا تغییرات مقاله را ذخیره یا واگرد کنید.';}});document.addEventListener('keydown',e=>{if(e.key==='Escape'&&wide&&!document.querySelector('dialog[open]')){e.preventDefault();wideView(false);wideBtn.focus();return;}if(!can||e.defaultPrevented||e.isComposing||e.altKey||document.querySelector('dialog[open]')||!(e.ctrlKey||e.metaKey))return;const k=e.key.toLowerCase(),editing=document.activeElement?.isContentEditable||['INPUT','TEXTAREA','SELECT'].includes(document.activeElement?.tagName);if(k==='s'){e.preventDefault();const save=form.querySelector('button[value=save_content]');if(save)form.requestSubmit(save);}else if(!editing&&k==='z'){e.preventDefault();e.shiftKey?recall(forward,back):recall(back,forward);}else if(!editing&&k==='y'){e.preventDefault();recall(forward,back);}});
 window.addEventListener('beforeunload',event=>{if(dirty&&!submitting){event.preventDefault();event.returnValue='';}});
 render();if(can&&window.NWH4){h4=window.NWH4.attach({form,getDoc:()=>({title:form.elements.title.value,description:form.elements.description.value,excerpt:form.elements.excerpt.value,blocks}),isDirty:()=>dirty,applyDoc:d=>modify(()=>{blocks=d.blocks;form.elements.title.value=d.title;form.elements.description.value=d.description;form.elements.excerpt.value=d.excerpt;active=blocks.length-1;})});}
})();
