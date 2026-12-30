'use strict';
(()=>{
 const root=document.querySelector('[data-nw-ai-widget]');if(!root)return;
 const dialog=root.querySelector('dialog'),launch=root.querySelector('.nw-ai-launch'),close=root.querySelector('.nw-ai-close'),form=root.querySelector('form'),log=root.querySelector('[role=log]'),status=root.querySelector('.nw-ai-status'),question=form.querySelector('textarea'),submit=form.querySelector('[type=submit]');
 if(!dialog||typeof dialog.showModal!=='function'){launch.addEventListener('click',()=>location.assign(form.querySelector('.nw-ai-actions a')?.getAttribute('href')||'?ai=1'));return;}
 const bubble=(text,cls)=>{const a=document.createElement('p');a.className=cls;a.textContent=text;log.append(a);while(log.children.length>24)log.firstElementChild.remove();log.scrollTop=log.scrollHeight;return a;};
 launch.addEventListener('click',()=>{if(!dialog.open){dialog.showModal();launch.setAttribute('aria-expanded','true');question.focus();}});
 close.addEventListener('click',()=>dialog.close());
 dialog.addEventListener('close',()=>{launch.setAttribute('aria-expanded','false');launch.focus();});
 let sending=false;
 form.addEventListener('submit',async ev=>{
  ev.preventDefault();if(sending||!form.reportValidity())return;const q=question.value.trim();if(!q)return;
  sending=true;submit.disabled=true;status.textContent='در حال دریافت پاسخ…';bubble(q,'nw-ai-user');
  const data=new URLSearchParams(new FormData(form));question.value='';
  try{
   const r=await fetch(form.getAttribute('action'),{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:data,redirect:'error',cache:'no-store'});
   if(!r.headers.get('content-type')?.includes('application/json'))throw Error('response');
   const d=await r.json();if(typeof d.next_id==='string'&&/^[a-f0-9]{64}$/.test(d.next_id))form.elements.idem.value=d.next_id;
   if(!r.ok||!d.ok){bubble(typeof d.message==='string'?d.message:'پاسخ قابل استفاده دریافت نشد.','nw-ai-answer');return;}
   if(d.answer?.type==='grounded_extract'&&Array.isArray(d.answer.citations)){
    for(const c of d.answer.citations.slice(0,3)){
     if(typeof c.quote!=='string'||typeof c.url!=='string'||typeof c.title!=='string'||!/^\?(?:page|post|product)=[a-z0-9-]+$/.test(c.url))continue;
     const a=bubble(c.quote,'nw-ai-answer'),link=document.createElement('a');link.textContent='منبع: '+c.title+' ↗';link.href=c.url;a.append(document.createElement('br'),link);
    }
    if(typeof d.answer.checked_at==='string'&&/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} UTC$/.test(d.answer.checked_at))bubble('زمان بررسی داده: '+d.answer.checked_at,'nw-ai-answer');
   }else bubble('در اطلاعات عمومی پاسخ قابل استناد پیدا نشد یا سرویس در دسترس نیست.','nw-ai-answer');
  }catch{bubble('ارتباط کامل نشد. ارسال خودکار مجدد انجام نمی‌شود؛ ممکن است درخواست قبلی هزینه داشته باشد.','nw-ai-answer');}
  finally{sending=false;submit.disabled=false;status.textContent='';question.focus();log.scrollTop=log.scrollHeight;}
 });
})();

// Optional voice capture. Microphone starts only from the user's click. Nothing is sent on stop.
(()=>{for(const root of document.querySelectorAll('[data-nw-voice]')){
 const form=root.closest('form'),target=form?.querySelector('textarea[name=question]'),start=root.querySelector('[data-voice-start]'),state=root.querySelector('[data-voice-state]'),live=root.querySelector('[data-voice-live]'),preview=root.querySelector('[data-voice-preview]'),canvas=root.querySelector('canvas'),pause=root.querySelector('[data-voice-pause]'),stop=root.querySelector('[data-voice-stop]'),cancel=root.querySelector('[data-voice-cancel]'),audio=root.querySelector('audio'),consent=root.querySelector('[data-voice-consent]'),send=root.querySelector('[data-voice-send]'),discard=root.querySelector('[data-voice-discard]');
 const AC=window.AudioContext||window.webkitAudioContext,OC=window.OfflineAudioContext||window.webkitOfflineAudioContext;
 const mime=window.MediaRecorder&&['audio/webm;codecs=opus','audio/ogg;codecs=opus','audio/mp4'].find(m=>MediaRecorder.isTypeSupported(m));
 if(!form||!target||!AC||!OC||!mime||!navigator.mediaDevices?.getUserMedia||!window.isSecureContext||!(document.permissionsPolicy?.allowsFeature('microphone')??document.featurePolicy?.allowsFeature('microphone')??true))continue;
 root.hidden=false;
 let stream=null,ctx=null,rec=null,analyser=null,frame=0,timer=0,chunks=[],blob=null,url=null,epoch=0,elapsed=0,since=0,wall=0,busy=false,controller=null;
 const say=t=>state.textContent=t;
 const clearVisual=()=>{cancelAnimationFrame(frame);frame=0;const g=canvas.getContext('2d');g.clearRect(0,0,canvas.width,canvas.height);};
 const stopTracks=()=>{if(stream)for(const track of stream.getTracks())track.stop();stream=null;};
 const clearPreview=()=>{if(url)URL.revokeObjectURL(url);url=null;audio.removeAttribute('src');audio.load();blob=null;consent.checked=false;preview.hidden=true;};
 const cleanup=(message='ضبط تا ۳۰ ثانیه')=>{epoch++;if(controller){controller.abort();controller=null;}if(rec&&rec.state!=='inactive')try{rec.stop();}catch{}rec=null;stopTracks();if(ctx)ctx.close().catch(()=>{});ctx=null;analyser=null;clearInterval(timer);clearVisual();clearPreview();chunks=[];elapsed=0;busy=false;live.hidden=true;start.disabled=false;send.disabled=false;discard.disabled=false;say(message);};
 const draw=()=>{if(!analyser||!rec||rec.state!=='recording')return;const g=canvas.getContext('2d'),samples=new Uint8Array(analyser.fftSize);analyser.getByteTimeDomainData(samples);g.clearRect(0,0,canvas.width,canvas.height);g.beginPath();g.strokeStyle='#ace7c5';g.lineWidth=1.5;for(let i=0;i<samples.length;i++){const x=i/(samples.length-1)*canvas.width,y=samples[i]/255*canvas.height;i?g.lineTo(x,y):g.moveTo(x,y);}g.stroke();frame=requestAnimationFrame(draw);};
 const duration=()=>elapsed+(rec?.state==='recording'?performance.now()-since:0);
 const wav=async(raw,ac)=>{const decoded=await ac.decodeAudioData(await raw.arrayBuffer());const length=Math.min(480000,Math.floor(decoded.duration*16000));if(length<8000)throw Error('short');const offline=new OC(1,length,16000),src=offline.createBufferSource();src.buffer=decoded;src.connect(offline.destination);src.start();const rendered=await offline.startRendering(),f=rendered.getChannelData(0),b=new ArrayBuffer(44+length*2),v=new DataView(b);const s=(i,x)=>{for(let k=0;k<x.length;k++)v.setUint8(i+k,x.charCodeAt(k));};s(0,'RIFF');v.setUint32(4,b.byteLength-8,true);s(8,'WAVEfmt ');v.setUint32(16,16,true);v.setUint16(20,1,true);v.setUint16(22,1,true);v.setUint32(24,16000,true);v.setUint32(28,32000,true);v.setUint16(32,2,true);v.setUint16(34,16,true);s(36,'data');v.setUint32(40,length*2,true);for(let i=0;i<length;i++){const x=Math.max(-1,Math.min(1,f[i]));v.setInt16(44+i*2,x<0?x*32768:x*32767,true);}return new Blob([b],{type:'audio/wav'});};
 const finish=()=>{if(rec&&rec.state!=='inactive'){rec.stop();stopTracks();clearInterval(timer);clearVisual();say('آماده‌سازی پیش‌نمایش محلی…');}};
 start.addEventListener('click',async()=>{
  if(busy||rec||blob)return;busy=true;start.disabled=true;const e=++epoch;say('در انتظار مجوز میکروفون…');
  try{const localCtx=new AC();ctx=localCtx;await localCtx.resume();const localStream=await navigator.mediaDevices.getUserMedia({audio:{channelCount:1,echoCancellation:false,noiseSuppression:false,autoGainControl:false},video:false});if(e!==epoch){localStream.getTracks().forEach(x=>x.stop());return;}stream=localStream;analyser=ctx.createAnalyser();analyser.fftSize=256;const source=ctx.createMediaStreamSource(stream),mute=ctx.createGain();mute.gain.value=0;source.connect(analyser);analyser.connect(mute);mute.connect(ctx.destination);rec=new MediaRecorder(stream,{mimeType:mime,audioBitsPerSecond:64000});chunks=[];let bytes=0;
   rec.ondataavailable=ev=>{if(e!==epoch)return;if(ev.data.size){bytes+=ev.data.size;if(bytes>2097152){cleanup('حجم ضبط بیش از سقف؛ دوباره ضبط کنید.');return;}chunks.push(ev.data);}};
   rec.onerror=()=>{if(e===epoch)cleanup('ضبط کامل نشد.');};
   rec.onstop=async()=>{if(e!==epoch)return;const local=ctx;rec=null;stopTracks();clearInterval(timer);clearVisual();live.hidden=true;
    try{const value=await wav(new Blob(chunks,{type:mime}),local);if(e!==epoch)return;blob=value;url=URL.createObjectURL(blob);audio.src=url;preview.hidden=false;consent.checked=false;send.disabled=false;say('پیش‌نمایش محلی؛ هنوز هیچ صوتی ارسال نشده.');}
    catch{if(e===epoch)cleanup('ضبط کوتاه است یا مرورگر نمی‌تواند صوت را تبدیل کند.');}
    finally{if(local)await local.close().catch(()=>{});if(ctx===local)ctx=null;chunks=[];busy=false;}
   };
   for(const track of stream.getTracks())track.addEventListener('ended',()=>{if(e===epoch&&rec?.state!=='inactive')finish();},{once:true});
   elapsed=0;wall=since=performance.now();rec.start(250);busy=false;live.hidden=false;pause.textContent='مکث';say('در حال ضبط · ۰ ثانیه');draw();
   timer=setInterval(()=>{if(!rec)return;const d=duration();if(d>=30000||performance.now()-wall>=45000){finish();return;}say((rec.state==='paused'?'مکث':'در حال ضبط')+' · '+Math.floor(d/1000)+' ثانیه');},150);
  }catch{if(e===epoch)cleanup('میکروفون در دسترس نیست یا مجوز داده نشد.');}
 });
 pause.addEventListener('click',()=>{if(!rec)return;if(rec.state==='recording'){elapsed+=performance.now()-since;rec.pause();clearVisual();pause.textContent='ادامه';say('مکث');}else if(rec.state==='paused'){since=performance.now();rec.resume();pause.textContent='مکث';rec.addEventListener('resume',()=>requestAnimationFrame(draw),{once:true});}});
 stop.addEventListener('click',finish);cancel.addEventListener('click',()=>cleanup('ضبط لغو شد؛ چیزی ارسال نشده.'));discard.addEventListener('click',()=>cleanup('ضبط حذف شد.'));
 send.addEventListener('click',async()=>{
  if(!blob||busy||!consent.checked){say('برای تبدیل همین فایل، رضایت را انتخاب کنید.');return;}
  const token=root.dataset.token,csrf=form.elements.csrf?.value;if(!token||!csrf)return;busy=true;send.disabled=true;discard.disabled=true;say('صوت ارسال شد؛ در حال تبدیل…');const e=epoch;controller=new AbortController();
  const data=new FormData();data.append('csrf',csrf);data.append('voice_token',token);data.append('consent','VOICE_SEND');data.append('recording',blob,'recording.wav');
  try{const r=await fetch('?voice_transcribe=1',{method:'POST',credentials:'same-origin',body:data,redirect:'error',cache:'no-store',signal:controller.signal});const d=await r.json();if(e!==epoch)return;if(typeof d.next_token==='string')root.dataset.token=d.next_token;else root.dataset.token='';
   if(!r.ok||!d.ok||typeof d.text!=='string')throw Error('response');const combined=(target.value.trim()?target.value.trim()+'\n':'')+d.text;target.value=Array.from(combined).slice(0,500).join('');target.dispatchEvent(new Event('input',{bubbles:true}));clearPreview();start.disabled=!root.dataset.token;say(d.truncated||Array.from(combined).length>500?'متن تا سقف ۵۰۰ نویسه درج شد؛ قبل از ارسال بررسی کنید.':'متن آماده است؛ پیش از ارسال آن را بررسی و ویرایش کنید.');target.focus();
  }catch{if(e===epoch){clearPreview();root.dataset.token='';start.disabled=true;say('تبدیل کامل نشد؛ ممکن است هزینه شده باشد. برای درخواست تازه صفحه را بازخوانی کنید.');}}finally{if(e===epoch){busy=false;send.disabled=false;discard.disabled=false;controller=null;}}
 });
 form.addEventListener('submit',()=>{if(rec||blob||stream)cleanup('ضبط محلی کنار گذاشته شد.');});
 form.closest('dialog')?.addEventListener('close',()=>cleanup('ضبط محلی کنار گذاشته شد.'));
 window.addEventListener('pagehide',()=>cleanup());
}})();
(()=>{for(const t of document.querySelectorAll('.nw-ai-composer textarea')){const grow=()=>{t.style.height='auto';t.style.height=Math.min(112,Math.max(38,t.scrollHeight))+'px';};t.addEventListener('input',grow);grow();}})();
