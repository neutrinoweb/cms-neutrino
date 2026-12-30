<?php
declare(strict_types=1);
// Optional public speech-to-text, separate from chat and content/image keys. No audio/transcript persistence.
const NWVOICE_URL='https://api.openai.com/v1/audio/transcriptions';
const NWVOICE_MODEL='gpt-transcribe';
const NWVOICE_MAX=960044; // canonical 30 seconds, mono PCM16 16 kHz + 44-byte header.
function nwvoice_key(int $uid):string{return 'h10_voice_config_'.$uid;}
function nwvoice_state_key(int $uid):string{return 'h10_voice_state_'.$uid;}
function nwvoice_config(int $uid,bool $lock=false):array{
 $r=one('SELECT value_json FROM nwcm_settings WHERE key_name=?'.($lock?' FOR UPDATE':''),[nwvoice_key($uid)]);
 if(!$r)return ['revision'=>0,'active'=>false,'limit'=>3,'secret'=>null];
 $x=obj($r['value_json']);if(array_keys($x)!==['revision','active','limit','secret']||!is_int($x['revision'])||$x['revision']<1||!is_bool($x['active'])||!is_int($x['limit'])||$x['limit']<1||$x['limit']>20||($x['secret']!==null&&(!is_string($x['secret'])||strlen($x['secret'])>800))||($x['active']&&$x['secret']===null))throw new DomainException('تنظیم صوتی نیازمند بررسی است.');return $x;
}
function nwvoice_owner():?int{
 if(!class_exists('CURLStringFile')||!extension_loaded('curl')||!function_exists('nwcm_e_chat_profile'))return null;
 try{$p=nwcm_e_chat_profile();if(!$p)return null;$r=one("SELECT owner_id FROM nwcm_e_profiles WHERE id=? AND purpose='chatbot' AND active=1",[$p['id']]);if(!$r)return null;$uid=(int)$r['owner_id'];$cfg=nwvoice_config($uid);return $cfg['active']&&$cfg['secret']!==null?$uid:null;}catch(Throwable){return null;}
}
function nwvoice_public_route():bool{
 if(nwvoice_owner()===null)return false;$method=$_SERVER['REQUEST_METHOD']??'GET';
 if(!in_array($method,['GET','HEAD'],true)&&!($method==='POST'&&($_GET['ai']??null)==='1'&&($_POST['action']??null)==='e_ask'))return false;
 try{
  if($_GET===[])return nw_seo_resource_public('page','home');
  if(count($_GET)===1&&isset($_GET['page']))return nw_seo_resource_public('page',slug($_GET['page']));
  if(count($_GET)===1&&isset($_GET['post']))return nw_seo_resource_public('post',slug($_GET['post']));
  if(count($_GET)===1&&isset($_GET['product']))return nwcm_e_product_snapshot(slug($_GET['product']),null,true)!==null;
  if(($_GET['shop']??null)==='1'&&array_diff(array_keys($_GET),['shop','q','category'])===[])return nwcm_b_enabled();
  if(($_GET['ai']??null)==='1'&&array_diff(array_keys($_GET),['ai','for_product'])===[])return !isset($_GET['for_product'])||nwcm_e_product_snapshot(slug($_GET['for_product']),null,true)!==null;
 }catch(Throwable){return false;}return false;
}
function nwvoice_admin_view(array $u):void{
 need($u,'owner');$x=nwvoice_config((int)$u['id']);$enabled=nwcm_e_enabled('chatbot');
 if(!$enabled&&$x['secret']===null)return;
 echo '<section class="panel"><div class="panel-head"><div><h2>ورودی صوتی دستیار عمومی</h2><p class="muted">اختیاری و مستقل از API متن/تصویر. OpenAI gpt-transcribe: فقط ضبط ۳۰ ثانیه‌ای پس از رضایت و تبدیل درخواستی کاربر. هیچ صوت یا متن تبدیل‌شده در CMS ذخیره نمی‌شود؛ سیاست نگهداری سرویس‌دهنده مستقل است. سقف تعداد تلاش است نه سقف پولی.</p></div><span class="badge '.($x['active']&&nwvoice_owner()===(int)$u['id']?'':'gray').'">'.($x['active']&&nwvoice_owner()===(int)$u['id']?'آماده محلی':'خاموش/غیرقابل استفاده').'</span></div>';
 if($enabled){form_open('?admin=ai');hidden('voice_revision',$x['revision']);echo '<label>کلید مستقل صوتی OpenAI<input type="password" name="voice_key" maxlength="512" autocomplete="new-password"><small class="muted">'.($x['secret']?'کلید موجود رمزگذاری شده؛ خالی = نگه داشتن':'کلید جدید لازم است').'</small></label><label>سقف تلاش روز UTC<input type="number" min="1" max="20" required name="voice_limit" value="'.e($x['limit']).'"></label><label class="check"><input type="checkbox" name="voice_active" value="1" '.($x['active']?'checked':'').'> فعال‌سازی ورودی صوتی کاربران</label><label class="check"><input type="checkbox" name="confirmation" value="VOICE_CONFIG" required> هزینه احتمالی، پردازش صوت غیرحساس و سیاست داده ارائه‌دهنده را می‌پذیرم.</label>';button('voice_configure','ذخیره تنظیم صوتی','primary');echo '</form>';}
 if($x['secret']!==null){form_open('?admin=ai');hidden('voice_revision',$x['revision']);echo '<label class="check"><input type="checkbox" name="confirmation" value="VOICE_CLEAR" required> حذف کلید مستقل صوتی و توقف درخواست تازه</label>';button('voice_clear','حذف کلید صوتی','danger');echo '</form>';}
 $s=nwvoice_state((int)$u['id']);echo '<p class="muted">تلاش امروز: '.e(count($s['records'])).' / '.e($x['limit']).' · حداکثر ۳ تلاش در روز برای IP · هزینه و usage قطعی در حساب ارائه‌دهنده.</p></section>';
}
function nwvoice_config_action(array $u,string $action):never{
 need($u,'owner');$uid=(int)$u['id'];$op=$action==='voice_configure'?'save':($action==='voice_clear'?'clear':'');
 if($op===''||($_POST['confirmation']??null)!==($op==='save'?'VOICE_CONFIG':'VOICE_CLEAR'))throw new DomainException('تأیید تنظیم صوتی لازم است.');
 tx(function()use($u,$uid,$op){
  if(!one("SELECT id FROM nwcm_users WHERE id=? AND role='owner' AND status='active' FOR UPDATE",[$uid])){http_response_code(403);throw new DomainException('مالک معتبر نیست.');}
  $x=nwvoice_config($uid,true);if(num($_POST['voice_revision']??null,0)!==$x['revision']){http_response_code(409);throw new DomainException('تنظیم صوتی تغییر کرده؛ بازخوانی کنید.');}
  if($op==='clear'){$x['secret']=null;$x['active']=false;}
  else{
   nwcm_e_need('chatbot');$key=txt($_POST['voice_key']??'',512,false);if($key!==''&&!preg_match('/\A[\x21-\x7e]{16,512}\z/D',$key))throw new DomainException('کلید صوتی نامعتبر.');
   $x['limit']=num($_POST['voice_limit']??null,1,20);$x['active']=($_POST['voice_active']??'')==='1';
   if($key!=='')$x['secret']=base64_encode(nwcm_e_encrypt($key,'h10-voice|'.$uid.'|'.NWVOICE_MODEL));
   if($x['active']&&$x['secret']===null)throw new DomainException('کلید مستقل صوتی لازم است.');
  }
  $x['revision']++;set_setting(nwvoice_key($uid),$x);audit($u,'voice.config',$op);
 });flash('تنظیم صوتی ذخیره شد؛ فقط درخواست‌های جدید کنترل می‌شوند.');qs('?admin=ai');
}
function nwvoice_state(int $uid,bool $lock=false):array{
 $day=gmdate('Y-m-d');$r=one('SELECT value_json FROM nwcm_settings WHERE key_name=?'.($lock?' FOR UPDATE':''),[nwvoice_state_key($uid)]);
 if(!$r)return ['day'=>$day,'records'=>[]];$s=obj($r['value_json']);if(($s['day']??null)!==$day)return ['day'=>$day,'records'=>[]];
 if(array_keys($s)!==['day','records']||!is_array($s['records'])||!array_is_list($s['records'])||count($s['records'])>20)throw new DomainException('شمارنده صوتی نامعتبر.');
 $seen=[];foreach($s['records'] as $x){if(!is_array($x)||array_keys($x)!==['id','ip','time','state']||!is_string($x['id'])||!preg_match('/\A[a-f0-9]{32}\z/D',$x['id'])||isset($seen[$x['id']])||!is_string($x['ip'])||!preg_match('/\A[a-f0-9]{64}\z/D',$x['ip'])||!is_int($x['time'])||!in_array($x['state'],['reserved','success','unknown','failed'],true))throw new DomainException('شمارنده صوتی نامعتبر.');$seen[$x['id']]=true;}return $s;
}
function nwvoice_token(int $uid):string{
 $t=time();$n=bin2hex(random_bytes(16));$msg=$t.'.'.$n;return $msg.'.'.hash_hmac('sha256','voice|'.$uid.'|'.session_id().'|'.$msg,nwcm_e_secret());
}
function nwvoice_token_id(int $uid,mixed $v):string{
 if(!is_string($v)||!preg_match('/\A([0-9]{10})\.([a-f0-9]{32})\.([a-f0-9]{64})\z/D',$v,$m)||session_id()===''||time()-(int)$m[1]>900||(int)$m[1]>time()+5||gmdate('Y-m-d',(int)$m[1])!==gmdate('Y-m-d')||!hash_equals(hash_hmac('sha256','voice|'.$uid.'|'.session_id().'|'.$m[1].'.'.$m[2],nwcm_e_secret()),$m[3]))throw new DomainException('شناسه ضبط منقضی یا نامعتبر است؛ صفحه را تازه کنید.');
 return $m[2];
}
function nwvoice_validate_wav(string $wav):int{
 $n=strlen($wav);if($n<16044||$n>NWVOICE_MAX||substr($wav,0,4)!=='RIFF'||substr($wav,8,8)!=='WAVEfmt '||substr($wav,36,4)!=='data')throw new DomainException('صوت WAV استاندارد ۰٫۵ تا ۳۰ ثانیه لازم است.');
 $h=unpack('Vriff',substr($wav,4,4));$f=unpack('Vsize/vformat/vchannels/Vrate/Vbyterate/valign/vbits',substr($wav,16,20));$d=unpack('Vbytes',substr($wav,40,4));
 if($h['riff']!==$n-8||$f!==['size'=>16,'format'=>1,'channels'=>1,'rate'=>16000,'byterate'=>32000,'align'=>2,'bits'=>16]||$d['bytes']!==$n-44||$d['bytes']%2!==0)throw new DomainException('ساختار PCM صوت نامعتبر.');return $d['bytes'];
}
function nwvoice_reserve(int $uid,string $id):string{
 return tx(function()use($uid,$id){
  if(!one("SELECT id FROM nwcm_users WHERE id=? AND role='owner' AND status='active' FOR UPDATE",[$uid])||nwvoice_owner()!==$uid){http_response_code(403);throw new DomainException('ورودی صوتی فعال نیست.');}
  $cfg=nwvoice_config($uid,true);$s=nwvoice_state($uid,true);$ip=hash_hmac('sha256','voice-ip|'.($_SERVER['REMOTE_ADDR']??'unknown'),nwcm_e_secret());$count=0;
  foreach($s['records'] as &$r){if($r['id']===$id){http_response_code(409);throw new DomainException('این ضبط قبلاً ارسال شده؛ تکرار خودکار انجام نمی‌شود.');}if($r['ip']===$ip)$count++;if($r['state']==='reserved'){if(time()-$r['time']<120){http_response_code(429);throw new DomainException('درخواست صوتی دیگری در جریان است.');}$r['state']='unknown';}}unset($r);
  if(count($s['records'])>=$cfg['limit']||$count>=3){http_response_code(429);throw new DomainException('سقف روزانه ورودی صوتی رسیده است.');}
  $raw=base64_decode($cfg['secret']??'',true);if($raw===false||strlen($raw)<29)throw new DomainException('کلید صوتی نامعتبر.');
  $key=nwcm_e_decrypt($raw,'h10-voice|'.$uid.'|'.NWVOICE_MODEL);if(!preg_match('/\A[\x21-\x7e]{16,512}\z/D',$key))throw new DomainException('کلید صوتی نامعتبر.');
  $s['records'][]=['id'=>$id,'ip'=>$ip,'time'=>time(),'state'=>'reserved'];set_setting(nwvoice_state_key($uid),$s);return $key;
 });
}
function nwvoice_finish(int $uid,string $id,string $state):void{
 tx(function()use($uid,$id,$state){one('SELECT id FROM nwcm_users WHERE id=? FOR UPDATE',[$uid]);$s=nwvoice_state($uid,true);foreach($s['records'] as &$r)if($r['id']===$id&&$r['state']==='reserved'){$r['state']=$state;set_setting(nwvoice_state_key($uid),$s);break;}unset($r);});
}
function nwvoice_transport(string $key,string $wav):array{
 $ch=curl_init(NWVOICE_URL);$buf='';curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>['model'=>NWVOICE_MODEL,'file'=>new CURLStringFile($wav,'recording.wav','audio/wav'),'response_format'=>'json'],CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Accept: application/json'],CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>45,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_WRITEFUNCTION=>function($h,$s)use(&$buf){if(strlen($buf)+strlen($s)>32768)return 0;$buf.=$s;return strlen($s);}]);
 $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);return ['status'=>$status,'error'=>$ok===false,'body'=>$buf];
}
function nwvoice_parse(array $r):array{
 if(($r['error']??true)!==false)return ['state'=>'unknown','text'=>null,'truncated'=>false];
 if(($r['status']??0)!==200)return ['state'=>'failed','text'=>null,'truncated'=>false];$body=$r['body']??null;
 if(!is_string($body)||strlen($body)>32768)return ['state'=>'unknown','text'=>null,'truncated'=>false];
 try{$d=obj($body);$text=$d['text']??null;if(!is_string($text)||!preg_match('//u',$text)||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$text)||trim($text)==='')throw new DomainException('transcript');$text=trim($text);return ['state'=>'success','text'=>mb_substr($text,0,500),'truncated'=>mb_strlen($text)>500];}catch(DomainException|JsonException){return ['state'=>'unknown','text'=>null,'truncated'=>false];}
}
function nwvoice_http(?callable $fixture=null):never{
 header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Robots-Tag: noindex, nofollow');$uid=null;$id=null;$reserved=false;
 try{
  if(!post()||count($_GET)!==1||($_GET['voice_transcribe']??null)!=='1'){http_response_code(405);throw new DomainException('روش درخواست نامعتبر.');}
  $base=parse_url((string)setting('base_url'));$origin=($base['scheme']??'').'://'.($base['host']??'').(isset($base['port'])?':'.$base['port']:'');
  if(!is_string($_SERVER['HTTP_ORIGIN']??null)||!hash_equals($origin,$_SERVER['HTTP_ORIGIN'])||!in_array($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin',['same-origin','none'],true)){http_response_code(403);throw new DomainException('درخواست باید از همین سایت ارسال شود.');}
  csrf_check();$uid=nwvoice_owner();if($uid===null){http_response_code(404);throw new DomainException('ورودی صوتی فعال نیست.');}
  if(($_POST['consent']??null)!=='VOICE_SEND')throw new DomainException('رضایت ارسال صوت لازم است.');
  $id=nwvoice_token_id($uid,$_POST['voice_token']??null);$tmp=upload_tmp('recording',NWVOICE_MAX);$wav=file_get_contents($tmp,false,null,0,NWVOICE_MAX+1);if(!is_string($wav))throw new DomainException('صوت خوانده نشد.');nwvoice_validate_wav($wav);
  $key=nwvoice_reserve($uid,$id);$reserved=true;
  // Do not store or log audio, transcript, provider raw response or API credential.
  try{$r=$fixture?$fixture($key,$wav):nwvoice_transport($key,$wav);$p=nwvoice_parse($r);}catch(Throwable){$p=['state'=>'unknown','text'=>null,'truncated'=>false];}
  nwvoice_finish($uid,$id,$p['state']);$reserved=false;
  if($p['state']!=='success'){http_response_code(502);echo j(['ok'=>false,'message'=>'تبدیل صوت کامل نشد؛ ممکن است سرویس‌دهنده هزینه دریافت کرده باشد. ارسال خودکار مجدد انجام نمی‌شود.','next_token'=>nwvoice_token($uid)]);exit;}
  echo j(['ok'=>true,'text'=>$p['text'],'truncated'=>$p['truncated'],'next_token'=>nwvoice_token($uid)]);exit;
 }catch(DomainException|JsonException $x){if(http_response_code()<400)http_response_code(400);echo j(['ok'=>false,'message'=>$x instanceof DomainException?$x->getMessage():'درخواست نامعتبر']);}
 catch(Throwable){http_response_code(500);echo j(['ok'=>false,'message'=>'تبدیل کامل نشد؛ تکرار خودکار انجام نمی‌شود.']);}
 finally{if($reserved&&$uid!==null&&$id!==null)try{nwvoice_finish($uid,$id,'unknown');}catch(Throwable){}}
 exit;
}
function nwvoice_controls(?int $uid):void{
 if($uid===null)return;
 echo '<div class="nw-voice" data-nw-voice data-token="'.e(nwvoice_token($uid)).'" hidden><div class="nw-voice-record"><button type="button" class="nw-voice-mic" data-voice-start aria-label="ضبط صدا" title="ضبط صدا"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="9" y="3" width="6" height="12" rx="3"/><path d="M5 11v1a7 7 0 0 0 14 0v-1M12 19v3M9 22h6"/></svg></button><span data-voice-state role="status">ضبط تا ۳۰ ثانیه</span></div><div class="nw-voice-live" data-voice-live hidden><canvas width="210" height="34" aria-label="شکل موج واقعی میکروفون"></canvas><div class="nw-voice-actions"><button type="button" data-voice-pause>مکث</button><button type="button" data-voice-stop>توقف</button><button type="button" data-voice-cancel>لغو</button></div></div><div class="nw-voice-preview" data-voice-preview hidden><audio controls preload="metadata"></audio><label class="nw-ai-consent"><input type="checkbox" data-voice-consent> رضایت ارسال همین صوت غیرحساس به OpenAI و هزینه احتمالی</label><div class="nw-voice-actions"><button type="button" data-voice-send>تبدیل به متن</button><button type="button" data-voice-discard>حذف ضبط</button></div></div></div>';
}
