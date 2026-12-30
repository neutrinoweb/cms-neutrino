/* NeutrinoWeb CMS integration for VvvebJs; restricted document model, no HTML source import. */
'use strict';
(() => {
const $=id=>document.getElementById(id), cfg=JSON.parse($('nw-vv-config').value), names={hero:'قهرمان صفحه',heading:'عنوان',text:'متن', 'rich-text':'متن قالب‌دار',quote:'نقل قول',list:'فهرست',table:'جدول',cards:'کارت‌ها',cta:'فراخوان اقدام','blog-list':'مقالات پویا','product-list':'محصولات پویا','product-detail':'جزئیات محصول',image:'تصویر',group:'گروه',columns:'ستون‌ها'};
const clone=x=>JSON.parse(JSON.stringify(x));
const defaults={hero:{type:'hero',title:'عنوان نمایشی',text:'توضیح بخش آغازین'},heading:{type:'heading',text:'عنوان جدید',level:2},text:{type:'text',text:'متن جدید'},'rich-text':{type:'rich-text',runs:[{text:'متن قالب‌دار',marks:['bold']}]},quote:{type:'quote',text:'نقل قول'},list:{type:'list',ordered:false,items:['مورد اول']},table:{type:'table',header:true,rows:[['ستون اول','ستون دوم'],['متن','متن']]},cards:{type:'cards',title:'خدمات',items:[{title:'عنوان کارت',text:'توضیح کارت'}]},cta:{type:'cta',title:'عنوان فراخوان',text:'توضیح اقدام',button_label:'مشاهده',button_url:'?shop=1'},'blog-list':{type:'blog-list',title:'تازه‌ترین نوشته‌ها',limit:6},'product-list':{type:'product-list',title:'محصولات',limit:6},'product-detail':{type:'product-detail',title:'معرفی محصول'},image:{type:'image',media_id:Number(cfg.media[0]?.id)||0,alt:''},group:{type:'group',children:[]},columns:{type:'columns',layout:{desktop:'row',tablet:'row',mobile:'stack'},gap:'normal',columns:[[],[]]}};
let revision=cfg.revision, ready=false, dirty=false, busy=false, selected=null, savedSignature='';
const state=(message,error=false)=>{$('nw-vv-status').textContent=message;$('nw-vv-status').classList.toggle('nw-vv-error',error);};
const el=(doc,tag,cls='',text)=>{const n=doc.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=String(text);return n;};
const ui=(tag,cls,text)=>el(document,tag,cls,text), btn=(label,fn)=>{const b=ui('button','btn btn-light btn-sm button',label);b.type='button';b.addEventListener('click',fn);return b;};
const read=n=>JSON.parse(n.dataset.nwBlock), root=()=>Vvveb.Builder.frameDoc?.getElementById('nw-vv-root');
function styleClass(n,b){n.className='nw-vv-block';if(b.style){n.classList.add('nwth-design');for(const [d,properties] of Object.entries(b.style))for(const [k,v] of Object.entries(properties))n.classList.add(`nw-g-${d}-${k}-${v}`);}}
function columnsClass(c,b,len){c.className=`nwth-h2-columns nwth-h2-count-${len} nwth-h2-gap-${b.gap}`;for(const [d,v] of Object.entries(b.layout))c.classList.add(`nwth-h2-${d}-${v}`);}
function appendText(p,tag,cls,t){const n=el(p.ownerDocument,tag,cls,t);p.append(n);return n;}
function cardGrid(p,title){const s=el(p.ownerDocument,'section','nwth-card-section');appendText(s,'h2','nwth-heading',title);let grid=appendText(s,'div','nwth-grid');p.append(s);return grid;}
function image(p,id,alt){if(!Number.isInteger(id)||id<1){appendText(p,'p','nwth-image-missing','از کتابخانه تصویر انتخاب کنید.');return;}const f=appendText(p,'figure','nwth-image');const img=el(p.ownerDocument,'img');img.src='?media='+id;img.alt=alt||'';f.append(img);}
function renderLeaf(node,b){const d=node.ownerDocument, p=el(d,'div','nw-vv-content');
 switch(b.type){
  case 'hero':{const s=appendText(p,'section','nwth-hero');appendText(s,'div','nwth-kicker','NEUTRINO / CORPORATE');appendText(s,'h2','',b.title);appendText(s,'p','',b.text);if(b.button_label&&b.button_url)appendText(s,'span','nwth-button',b.button_label+' ←');break;}
  case 'heading':appendText(p,'h'+([2,3,4].includes(b.level)?b.level:2),'nwth-heading',b.text);break;
  case 'text':appendText(p,'p','nwth-paragraph',b.text);break;
  case 'rich-text':{const x=appendText(p,'p','nwth-rich');for(const r of b.runs){let n=d.createTextNode(r.text);for(const mark of r.marks||[]){const tag={bold:'strong',italic:'em',underline:'u'}[mark];if(tag){const w=d.createElement(tag);w.append(n);n=w;}}if(r.link){const a=el(d,'span','nw-vv-link');a.append(n);n=a;}x.append(n);}break;}
  case 'quote':appendText(p,'blockquote','nwth-quote',b.text);break;
  case 'list':{const x=appendText(p,b.ordered?'ol':'ul','nwth-list');for(const x0 of b.items)appendText(x,'li','',x0);break;}
  case 'table':{const t=appendText(appendText(p,'div','nwth-table-scroll'),'table','nwth-table');for(const [i,row] of b.rows.entries()){const tr=appendText(t,'tr','');for(const v of row)appendText(tr,b.header&&i===0?'th':'td','',v);}break;}
  case 'cards':{const g=cardGrid(p,b.title);b.items.forEach((v,i)=>{const a=appendText(g,'article','nwth-card');appendText(a,'span','nwth-index',String(i+1).padStart(2,'0'));appendText(a,'h3','',v.title);appendText(a,'p','',v.text);});break;}
  case 'cta':{const s=appendText(p,'section','nwth-cta');const inner=appendText(s,'div','');appendText(inner,'h2','',b.title);appendText(inner,'p','',b.text);appendText(s,'span','nwth-button',b.button_label);break;}
  case 'blog-list':{const g=cardGrid(p,b.title);for(const post of cfg.posts.slice(0,b.limit)){const a=appendText(g,'article','nwth-card nwth-post');appendText(a,'h3','',post.title);appendText(a,'p','',post.excerpt||'');}if(!cfg.posts.length)appendText(g,'p','nwth-empty','هنوز نوشته‌ای منتشر نشده است.');break;}
  case 'product-list':{const g=cardGrid(p,b.title),list=cfg.products.filter(v=>!b.category_slug||v.category_slug===b.category_slug).slice(0,b.limit);for(const product of list){const a=appendText(g,'article','nwth-card nwth-product-card');if(Number(product.media_id)>0)image(a,Number(product.media_id),product.title);appendText(a,'h3','',product.title);appendText(a,'p','',String(product.description||product.excerpt||'').slice(0,220));appendText(a,'b','nwth-product-price',String(product.price_toman||'')+' تومان');}if(!list.length)appendText(g,'p','nwth-empty','در این بخش هنوز محصول منتشرشده‌ای وجود ندارد.');break;}
  case 'product-detail':appendText(p,'h2','nwth-heading',b.title);appendText(p,'p','nwth-empty','جزئیات پویا در صفحه محصول نمایش داده می‌شود. برای نتیجه واقعی، پیش‌نمایش سرور را باز کنید.');break;
  case 'image':image(p,b.media_id,b.alt);break;
  default:throw Error('نوع بلوک ناشناخته');
 }
 node.replaceChildren(p);
}
function makeNode(b,doc){const n=el(doc,'section','nw-vv-block'), data=clone(b);n.dataset.nwType=b.type;
 if(b.type==='group'){delete data.children;const l=el(doc,'div','nwth-h2-group nw-vv-list');l.dataset.nwList='group';for(const child of b.children)l.append(makeNode(child,doc));n.append(l);}
 else if(b.type==='columns'){delete data.columns;const c=el(doc,'div');c.dataset.nwColumns='1';columnsClass(c,b,b.columns.length);for(const col of b.columns){const l=el(doc,'div','nwth-h2-column nw-vv-list');l.dataset.nwList='column';for(const child of col)l.append(makeNode(child,doc));c.append(l);}n.append(c);}
 else renderLeaf(n,b);
 n.dataset.nwBlock=JSON.stringify(data);styleClass(n,b);return n;
}
function checkBlock(n,depth,count){if(!n.matches('section.nw-vv-block[data-nw-type][data-nw-block]'))throw Error('بلوک غیرقابل تبدیل در بوم وجود دارد. ذخیره متوقف شد.');if(++count.n>60||depth>2)throw Error('سقف ۶۰ بلوک یا دو سطح چیدمان رد شده است.');const b=read(n);if(b.type!==n.dataset.nwType||!Object.hasOwn(names,b.type))throw Error('بلوک ناشناخته در بوم.');if(n.children.length!==1)throw Error('ساختار بلوک تغییر نامعتبر دارد.');const child=n.firstElementChild;
 if(b.type==='group'){if(depth>=2)throw Error('عمق گروه نامعتبر است.');if(!child.matches('.nw-vv-list[data-nw-list="group"]'))throw Error('گروه نامعتبر است.');b.children=serializeList(child,depth+1,count);}
 else if(b.type==='columns'){if(depth>=2)throw Error('عمق ستون نامعتبر است.');if(!child.matches('[data-nw-columns="1"]')||child.children.length<2||child.children.length>3)throw Error('ستون نامعتبر است.');b.columns=Array.from(child.children).map(x=>{if(!x.matches('.nw-vv-list[data-nw-list="column"]'))throw Error('ستون نامعتبر است.');return serializeList(x,depth+1,count);});}
 else if(!child.matches('.nw-vv-content'))throw Error('ساختار بلوک پشتیبانی نمی‌شود.');
 return b;
}
function serializeList(list,depth,count){if(!list||!list.matches('.nw-vv-list'))throw Error('بوم در دسترس نیست.');for(const n of list.childNodes)if(n.nodeType!==1&&n.textContent.trim())throw Error('متن بدون بلوک در بوم پشتیبانی نمی‌شود.');return Array.from(list.children).map(n=>checkBlock(n,depth,count));}
function serialize(){return serializeList(root(),0,{n:0});}
function signature(){return JSON.stringify(serialize());}
// Read-only gate: a context token is bound to the initial persisted revision.
window.NWVisualAIState=Object.freeze({canTransfer:()=>{try{return ready&&!busy&&!Vvveb.Builder.isDragging&&revision===cfg.revision&&signature()===savedSignature;}catch{return false;}}});
function refreshDirty(){try{dirty=signature()!==savedSignature;state(dirty?'تغییرات ذخیره نشده':'نسخه ذخیره‌شده · '+revision);}catch(x){dirty=true;state(x.message,true);}$('nw-vv-save').disabled=busy||!ready||!dirty;$('nw-vv-preview').disabled=busy||!ready;$('nw-vv-undo').disabled=busy||!ready||Vvveb.Undo.undoIndex<0;$('nw-vv-redo').disabled=busy||!ready||Vvveb.Undo.undoIndex>=Vvveb.Undo.mutations.length-1;}
function renderLayers(){const list=$('nw-vv-layers');list.replaceChildren();if(!root())return;
 const walk=(l,depth)=>{for(const n of l.children){if(!n.matches('.nw-vv-block'))continue;const b=read(n), row=btn('·'.repeat(depth)+' '+names[b.type],()=>select(n));row.classList.add('nw-vv-layer');if(n===selected)row.classList.add('selected');list.append(row);if(b.type==='group')walk(n.firstElementChild,depth+1);if(b.type==='columns')for(const c of n.firstElementChild.children)walk(c,depth+1);}};walk(root(),0);}
function select(n){selected=n&&n.isConnected?n:null;Vvveb.Builder.selectNode(selected);Vvveb.Builder.loadNodeComponent(selected);}
function updateData(node,fn){if(!node?.isConnected||busy)return;const b=read(node),old=node.dataset.nwBlock;fn(b);const s=JSON.stringify(b);if(s!==old){node.dataset.nwBlock=s;styleClass(node,b);if(b.type==='columns')columnsClass(node.firstElementChild,b,node.firstElementChild.children.length);else if(b.type!=='group')renderLeaf(node,b);Vvveb.Undo.addMutation({type:'attributes',target:node,attributeName:'data-nw-block',oldValue:old,newValue:s});}Vvveb.Builder.selectNode(node);}
function currentB(){return selected?read(selected):null;}
function formField(host,label,value,onChange,options={}){const l=ui('label','nw-vv-field');l.append(ui('span','',label));let input;if(options.choices){input=ui('select');input.className='form-select form-select-sm';for(const [v,t] of options.choices){const o=ui('option','',t);o.value=String(v);input.append(o);}}
 else { input=ui(options.area?'textarea':'input');input.className='form-control form-control-sm';if(options.area)input.rows=options.rows||3;else input.type=options.number?'number':'text';if(options.number){input.min=String(options.min||1);input.max=String(options.max||24);input.step='1';}if(options.maxLength)input.maxLength=options.maxLength;}
 input.value=String(value??'');input.addEventListener('change',()=>onChange(options.number?Number(input.value):input.value));l.append(input);host.append(l);return input;}
function prop(host,label,key,options={}){const b=currentB();return formField(host,label,b[key],v=>updateData(selected,x=>x[key]=options.omitEmpty&&v===''?(delete x[key],undefined):v),options);}
function boolean(host,label,value,onChange){const l=ui('label','nw-vv-check'),x=ui('input');x.type='checkbox';x.checked=value;x.addEventListener('change',()=>onChange(x.checked));l.append(x,ui('span','',label));host.append(l);}
function nestedEdit(host,b){const n=selected;
 const edit=(key,fn)=>updateData(n,x=>fn(x[key]));
 if(b.type==='cards'){prop(host,'عنوان بخش','title');for(const [i,v] of b.items.entries()){const g=ui('div','nw-vv-fieldcard');formField(g,'عنوان کارت '+(i+1),v.title,x=>edit('items',a=>a[i].title=x),{maxLength:300});formField(g,'توضیح',v.text,x=>edit('items',a=>a[i].text=x),{area:true,maxLength:1600});if(b.items.length>1)g.append(btn('حذف کارت',()=>{edit('items',a=>a.splice(i,1));properties();}));host.append(g);}if(b.items.length<12)host.append(btn('+ کارت',()=>{edit('items',a=>a.push({title:'کارت جدید',text:'توضیح'}));properties();}));}
 if(b.type==='list'){boolean(host,'شماره‌گذاری',b.ordered,v=>updateData(n,x=>x.ordered=v));for(const [i,v] of b.items.entries()){const g=ui('div','nw-vv-fieldcard');formField(g,'مورد '+(i+1),v,x=>edit('items',a=>a[i]=x),{area:true,maxLength:1000,rows:2});if(b.items.length>1)g.append(btn('حذف',()=>{edit('items',a=>a.splice(i,1));properties();}));host.append(g);}if(b.items.length<16)host.append(btn('+ مورد',()=>{edit('items',a=>a.push('مورد جدید'));properties();}));}
 if(b.type==='table'){boolean(host,'سرستون',b.header,v=>updateData(n,x=>x.header=v));const cols=b.rows[0].length;for(const [i,row] of b.rows.entries()){const g=ui('div','nw-vv-fieldcard');for(const [j,v] of row.entries())formField(g,`ردیف ${i+1}، ستون ${j+1}`,v,x=>edit('rows',a=>a[i][j]=x),{maxLength:1000});if(b.rows.length>1)g.append(btn('حذف ردیف',()=>{edit('rows',a=>a.splice(i,1));properties();}));host.append(g);}if(b.rows.length<12)host.append(btn('+ ردیف',()=>{edit('rows',a=>a.push(Array(cols).fill('')));properties();}));if(cols<6)host.append(btn('+ ستون',()=>{edit('rows',a=>a.forEach(r=>r.push('')));properties();}));if(cols>1)host.append(btn('حذف ستون آخر',()=>{if(confirm('ستون آخر و متن سلول‌های آن حذف شود؟')){edit('rows',a=>a.forEach(r=>r.pop()));properties();}}));}
 if(b.type==='rich-text'){for(const [i,r] of b.runs.entries()){const g=ui('div','nw-vv-fieldcard');formField(g,'بخش '+(i+1),r.text,v=>edit('runs',a=>a[i].text=v),{area:true,maxLength:10000});for(const [mark,label] of [['bold','پررنگ'],['italic','مورب'],['underline','زیرخط']])boolean(g,label,(r.marks||[]).includes(mark),v=>edit('runs',a=>{const m=new Set(a[i].marks||[]);if(v)m.add(mark);else m.delete(mark);if(m.size)a[i].marks=['bold','italic','underline'].filter(x=>m.has(x));else delete a[i].marks;}));formField(g,'لینک داخلی (اختیاری)',r.link||'',v=>edit('runs',a=>{if(v)a[i].link=v;else delete a[i].link;}),{maxLength:80});if(b.runs.length>1)g.append(btn('حذف بخش',()=>{edit('runs',a=>a.splice(i,1));properties();}));host.append(g);}if(b.runs.length<160)host.append(btn('+ بخش',()=>{edit('runs',a=>a.push({text:'متن جدید'}));properties();}));}
}
const styleRules={align:[['start','ابتدا'],['center','وسط'],['end','انتها']],space:[['compact','کم'],['normal','عادی'],['wide','زیاد']],width:[['full','کامل'],['reading','خواندنی'],['narrow','باریک']],surface:[['plain','ساده'],['panel','کادر']]};
function stylePanel(host){const d=ui('details','nw-vv-style');d.append(ui('summary','', 'ظاهر واکنش‌گرا'));for(const [device,label] of [['desktop','دسکتاپ'],['tablet','تبلت'],['mobile','موبایل']]){d.append(ui('h4','',label));for(const [key,kl] of [['align','تراز'],['space','فاصله'],['width','عرض'],['surface','سطح']]){const v=currentB().style?.[device]?.[key]||'';formField(d,kl,v,value=>updateData(selected,b=>{if(value){b.style??={};b.style[device]??={};b.style[device][key]=value;}else if(b.style?.[device]){delete b.style[device][key];if(!Object.keys(b.style[device]).length)delete b.style[device];if(!Object.keys(b.style).length)delete b.style;} }),{choices:[['','پیش‌فرض'],...styleRules[key]]});}}host.append(d);}
function properties(){const h=$('nw-vv-properties'),style=$('nw-vv-style');h.replaceChildren();style.replaceChildren();if(!selected?.isConnected||!selected.matches('.nw-vv-block')){selected=null;h.append(ui('p','muted','یک بلوک را در بوم انتخاب کنید.'));return;}const b=currentB(),n=selected;h.append(ui('h3','',names[b.type]));
 switch(b.type){case 'hero':case 'cta':prop(h,'عنوان','title',{maxLength:400});prop(h,'متن','text',{area:true,maxLength:2000});if(b.type==='hero'){boolean(h,'دکمه فراخوان',!!b.button_url,v=>{updateData(n,x=>{if(v){x.button_label='مشاهده';x.button_url='?shop=1';}else{delete x.button_url;delete x.button_label;}});properties();});}if(b.type==='cta'||b.button_url){prop(h,'عنوان دکمه','button_label',{maxLength:180});prop(h,'نشانی داخلی','button_url',{maxLength:80});}break;
 case 'heading':prop(h,'عنوان','text',{maxLength:500});formField(h,'سطح عنوان',b.level,v=>updateData(n,x=>x.level=Number(v)),{choices:[[2,'H2'],[3,'H3'],[4,'H4']]});break;
 case 'text':case 'quote':prop(h,'متن','text',{area:true,maxLength:b.type==='quote'?5000:10000});break;
 case 'cards':case 'list':case 'table':case 'rich-text':nestedEdit(h,b);break;
 case 'blog-list':case 'product-list':case 'product-detail':prop(h,'عنوان','title',{maxLength:400});if(b.type!=='product-detail')prop(h,'حداکثر تعداد','limit',{number:true,min:1,max:b.type==='blog-list'?12:24});if(b.type==='product-list')formField(h,'نامک دسته (اختیاری)',b.category_slug||'',v=>updateData(n,x=>{if(v)x.category_slug=v;else delete x.category_slug;}),{maxLength:64});h.append(ui('p','muted','داده فهرست از پایگاه داده سایت خوانده می‌شود و کپی ثابت ذخیره نمی‌شود.'));break;
 case 'image':prop(h,'متن جایگزین','alt',{maxLength:400});h.append(btn('انتخاب از رسانه',()=>window.NWMediaPicker?.open({media:cfg.media,selected:currentB().media_id,onChoose:m=>{updateData(n,x=>{x.media_id=Number(m.id);if(!x.alt)x.alt=m.alt_text||'';});properties();}})));h.append(ui('small','muted','شناسه رسانه: '+b.media_id));break;
 case 'group':h.append(ui('p','muted','بلوک‌ها را داخل گروه رها کنید.'));break;
 case 'columns':for(const [d,label] of [['desktop','دسکتاپ'],['tablet','تبلت'],['mobile','موبایل']])formField(h,label,b.layout[d],v=>updateData(n,x=>x.layout[d]=v),{choices:[['row','کنار هم'],['stack','زیر هم']]});prop(h,'فاصله ستون','gap',{choices:[['compact','کم'],['normal','عادی'],['wide','زیاد']]});h.append(ui('p','muted','درج یا جابه‌جایی بلوک‌ها داخل هر ستون.'));break;
 }
 stylePanel(style);
}
function addBlock(type){if(!ready||busy)return;if(type==='image'&&!cfg.media.length){state('ابتدا از مدیریت رسانه یک تصویر اضافه کنید.',true);return;}try{const node=makeNode(defaults[type],Vvveb.Builder.frameDoc),parent=selected?.isConnected?selected.parentElement:root(),next=selected?.isConnected?selected.nextSibling:null;parent.insertBefore(node,next);try{serialize();}catch(x){node.remove();throw x;}Vvveb.Undo.addMutation({type:'childList',target:parent,addedNodes:[node],nextSibling:node.nextSibling});select(node);node.scrollIntoView({block:'nearest'});}catch(x){state(x.message,true);}}
function removeBlock(){if(!selected?.isConnected||!confirm('بلوک و محتوای آن از پیش‌نویس حذف شود؟'))return;const n=selected;Vvveb.Undo.addMutation({type:'childList',target:n.parentNode,removedNodes:[n],nextSibling:n.nextSibling});n.remove();select(null);refreshDirty();}
function duplicate(){if(!selected?.isConnected)return;try{const node=selected.cloneNode(true),parent=selected.parentNode;selected.after(node);try{serialize();}catch(x){node.remove();throw x;}Vvveb.Undo.addMutation({type:'childList',target:parent,addedNodes:[node],nextSibling:node.nextSibling});select(node);}catch(x){state(x.message,true);}}
function move(dir){if(!selected?.isConnected||busy)return;if(dir<0&&!selected.previousElementSibling||dir>0&&!selected.nextElementSibling)return;dir<0?Vvveb.Builder.moveNodeUp(selected):Vvveb.Builder.moveNodeDown(selected);Vvveb.Builder.loadNodeComponent(selected);}
// Limit Vvveb to authenticated CMS blocks. Its actual component registry, palette,
// frame lifecycle, DOM drag-and-drop driver, selection/move and undo engine operate here.
Vvveb.imgBaseUrl='assets/vvveb/libs/builder/icons/';const icons={hero:'section.svg',heading:'heading.svg',text:'paragraph.svg','rich-text':'file_text.svg',quote:'blockquote.svg',list:'list.svg',table:'table.svg',cards:'container.svg',cta:'button.svg','blog-list':'file_text.svg','product-list':'products.svg','product-detail':'product.svg',image:'image.svg',group:'grid_row.svg',columns:'grid_column.svg'};
Vvveb.ComponentsGroup['بلوک‌ها']=Object.keys(defaults).filter(t=>t!=='image'||cfg.media.length>0).map(t=>'nw/'+t);
for(const type of Object.keys(defaults)){const node=el(document,'section','nw-vv-block');node.dataset.nwType=type;node.dataset.nwBlock=JSON.stringify(defaults[type]);Vvveb.Components.add('nw/'+type,{name:names[type],image:icons[type],attributes:{'data-nw-type':type},html:node.outerHTML,resizable:false,afterDrop:n=>{const b=clone(defaults[type]);const built=makeNode(b,n.ownerDocument);Array.from(built.attributes).forEach(a=>n.setAttribute(a.name,a.value));n.replaceChildren(...built.childNodes);return n;}});}
Vvveb.dragHtml='<div class="nw-vv-placeholder"></div>';Vvveb.dragIcon='html';
Vvveb.WysiwygEditor={isActive:false,init(){}}; // no contentEditable/paste of HTML, only typed text properties
Vvveb.StyleManager={init(){}};Vvveb.ColorPaletteManager={init(){}};Vvveb.StyleList={load(){}};Vvveb.NewSection={init(){}};
Vvveb.TreeList={loadComponents:renderLayers,selectComponent:renderLayers};Vvveb.Breadcrumb={loadBreadcrumb(){}};Vvveb.SectionList={loadSections(){}};
Vvveb.Builder._initBox=function(){ // original controls replaced only where they expose raw code or unbounded DOM
 $('drag-btn').addEventListener('mousedown',event=>{if(event.button!==0||!selected?.isConnected||busy)return;const b=Vvveb.Builder;b.dragMoveMutation={type:'move',target:selected,oldParent:selected.parentNode,oldNextSibling:selected.nextSibling};b.dragElement=el(b.frameDoc,'div','nw-vv-placeholder');b.isDragging=true;selected.classList.add('is-dragged');event.preventDefault();});
 $('up-btn').addEventListener('click',()=>move(-1));$('down-btn').addEventListener('click',()=>move(1));$('clone-btn').addEventListener('click',duplicate);$('delete-btn').addEventListener('click',removeBlock);
};
const selectNative=Vvveb.Builder.selectNode;Vvveb.Builder.selectNode=function(n){this.selectedEl=n||null;return selectNative.call(this,n);};
Vvveb.Builder.loadNodeComponent=function(n){selected=n?.matches?.('.nw-vv-block')&&n.isConnected?n:null;Vvveb.component={resizable:false};properties();renderLayers();};
Vvveb.Builder.nwValidateDrop=serialize;Vvveb.Builder.nwDropError=msg=>{refreshDirty();state(msg,true);};
Vvveb.Builder._getElementType=function(n){return [names[n?.dataset?.nwType]||'','BLOCK'];};
Vvveb.Builder.init('?visual_canvas='+cfg.id,()=>{});
// Pointer capture keeps real mouse/touch drags in parent, avoiding cross-origin
// sandbox input quirks. Coordinates are translated into the actual canvas DOM.
let pointerDrag=null;
document.addEventListener('pointerdown',e=>{
 const hit=e.target.closest('.components-list li[data-drag-type],#drag-btn');
 if(!ready||busy||e.button!==0||!hit||e.target.closest('.nw-vv-add'))return;
 try{hit.setPointerCapture(e.pointerId);pointerDrag={id:e.pointerId,host:hit};}catch(_){}
},true);
function translated(e){const b=Vvveb.Builder,r=b.iframe.getBoundingClientRect(),x=e.clientX-r.left,y=e.clientY-r.top;
 if(x<0||y<0||x>=r.width||y>=r.height)return null;
 const target=b.frameDoc.elementFromPoint(x,y);return target?{target,clientX:x,clientY:y}:null;
}
document.addEventListener('pointermove',e=>{if(pointerDrag?.id!==e.pointerId||!Vvveb.Builder.isDragging)return;
 const x=translated(e);if(x)Vvveb.Builder.nwMoveInCanvas(x);},true);
document.addEventListener('pointerup',e=>{if(pointerDrag?.id!==e.pointerId)return;const x=translated(e),b=Vvveb.Builder;pointerDrag=null;if(b.isDragging){if(x)b.nwMoveInCanvas(x);if(x)b.nwFinishInCanvas(x);else b.nwCancelDrag();}},true);
document.addEventListener('pointercancel',e=>{if(pointerDrag?.id!==e.pointerId)return;pointerDrag=null;Vvveb.Builder.nwCancelDrag();},true);

let initialized=false;
window.addEventListener('Vvveb.iframe.loaded',()=>{if(initialized){state('بوم جابه‌جا شده؛ صفحه را بازخوانی کنید.',true);ready=false;return;}try{if(Number(Vvveb.Builder.frameBody.dataset.nwRevision)!==revision)throw Error('نسخه بوم تغییر کرده است. صفحه را بازخوانی کنید.');savedSignature=signature();ready=true;initialized=true;
 for(const row of document.querySelectorAll('.components-list li[data-type]')){const type=row.dataset.type.slice(3),b=btn('+',()=>addBlock(type));b.classList.add('nw-vv-add');b.setAttribute('aria-label','افزودن '+names[type]);b.addEventListener('mousedown',e=>e.stopPropagation());row.append(b);}
 Vvveb.Builder.frameBody.addEventListener('vvveb.undo.add',()=>{renderLayers();refreshDirty();});Vvveb.Builder.frameBody.addEventListener('vvveb.undo.restore',()=>{for(const n of root().querySelectorAll('.nw-vv-block')){const b=read(n);styleClass(n,b);if(b.type==='columns')columnsClass(n.firstElementChild,b,n.firstElementChild.children.length);else if(b.type!=='group')renderLeaf(n,b);}select(null);refreshDirty();});
 renderLayers();refreshDirty();}catch(x){ready=false;state(x.message,true);}});
const toggleToolbar={
 toggleSidebar:()=>Vvveb.Gui.toggleSidebar(),
 toggleFileManager:()=>Vvveb.Gui.toggleFileManager(),
 toggleLeftColumn:()=>Vvveb.Gui.toggleLeftColumn(),
 toggleRightColumn:()=>Vvveb.Gui.toggleRightColumn(),
 toggleTreeList:()=>Vvveb.Gui.toggleTreeList(),
 darkMode:()=>{const html=document.documentElement;html.dataset.bsTheme=html.dataset.bsTheme==='dark'?'light':'dark';},
 fullscreen:()=>{if(document.fullscreenElement)document.exitFullscreen();else document.documentElement.requestFullscreen().catch(()=>{});},
 clearSearch:()=>{$('nw-vv-search').value='';$('nw-vv-search').dispatchEvent(new Event('input'));},
 toggleSections:()=>{for(const t of document.querySelectorAll('.components-list .header_check'))t.checked=!t.checked;}
};
document.addEventListener('click',e=>{const t=e.target.closest('[data-nw-action]');if(!t)return;const fn=toggleToolbar[t.dataset.nwAction];if(fn){e.preventDefault();fn();}});
document.addEventListener('click',e=>{if(e.target.closest('[aria-disabled="true"]'))e.preventDefault();});
$('nw-vv-search').addEventListener('input',e=>{const q=e.target.value.trim();for(const n of document.querySelectorAll('.components-list li[data-type]'))n.hidden=!!q&&!names[n.dataset.type.slice(3)].includes(q);});
for(const b of document.querySelectorAll('[data-vv-device]'))b.addEventListener('click',()=>{for(const x of document.querySelectorAll('[data-vv-device]')){x.classList.toggle('selected',x===b);x.setAttribute('aria-pressed',String(x===b));}$('canvas').classList.toggle('responsive',b.dataset.vvDevice!=='100%');$('iframe-wrapper').style.width=b.dataset.vvDevice;Vvveb.Builder.selectNode(selected);});
$('nw-vv-undo').addEventListener('click',()=>{if(ready&&!busy)Vvveb.Undo.undo();});$('nw-vv-redo').addEventListener('click',()=>{if(ready&&!busy)Vvveb.Undo.redo();});
async function save(){if(!ready||busy)return;try{const s=signature();if(s===savedSignature)return;busy=true;refreshDirty();state('در حال ذخیره پیش‌نویس…');const form=new URLSearchParams({csrf:cfg.csrf,revision:String(revision),blocks_json:s});const rr=await fetch('?visual_save='+cfg.id,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:form});const res=await rr.json();if(!rr.ok||!res.ok)throw Error(res.message||'ذخیره ناموفق بود.');revision=res.revision;savedSignature=s;Vvveb.Undo.reset();busy=false;refreshDirty();}catch(x){busy=false;refreshDirty();state(x.message,true);}}
$('nw-vv-save').addEventListener('click',save);document.addEventListener('keydown',e=>{if(document.querySelector('dialog[open]'))return;if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='s'){e.preventDefault();save();}});
$('nw-vv-preview').addEventListener('click',()=>{try{const f=ui('form');f.method='POST';f.action='?visual_preview='+cfg.id;f.target='_blank';f.rel='noopener';for(const [k,v] of Object.entries({csrf:cfg.csrf,revision,blocks_json:signature()})){const i=ui('input');i.type='hidden';i.name=k;i.value=String(v);f.append(i);}document.body.append(f);f.submit();f.remove();}catch(x){state(x.message,true);}});
window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue='';}});
})();
