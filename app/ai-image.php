<?php
declare(strict_types=1);
/** H7 image generation: one documented provider, own credentials, no text/visitor profile or token budget. */
const NW_H7_IMAGE_MODEL='gpt-image-2.6-flare';
const NW_H7_IMAGE_URL='https://api.openai.com/v1/images/generations';
const NW_H7_IMAGE_SIZES=['1024x1024','1536x1024','1024x1536'];
const NW_H7_IMAGE_QUALITIES=['low','medium'];
const NW_H7_IMAGE_TTL=86400;
const NW_H7_IMAGE_HISTORY=604800;
const NW_H7_IMAGE_MAX=8388608;
function nw_h7_need(?array $u):void{need($u,'owner');nwcm_e_need('admin');}
function nw_h7_owner_lock(array $u):int{
 need($u,'owner');$id=num($u['id']??null);$r=one("SELECT id,role,status FROM nwcm_users WHERE id=? FOR UPDATE",[$id]);if(!$r||$r['role']!=='owner'||$r['status']!=='active'){http_response_code(403);throw new DomainException('مالک معتبر نیست.');}return $id;
}
function nw_h7_lock(array $u):int{nw_h7_need($u);return nw_h7_owner_lock($u);}
function nw_h7_key(int $id,string $part):string{if($id<1||!in_array($part,['config','state'],true))throw new DomainException('شناسه نامعتبر');return 'h7_image_'.$part.'_'.$id;}
function nw_h7_aad(int $id):string{return 'h7-image|'.$id.'|openai|'.NW_H7_IMAGE_MODEL;}
function nw_h7_config(int $id,bool $lock=false):array{
 $r=one('SELECT value_json FROM nwcm_settings WHERE key_name=?'.($lock?' FOR UPDATE':''),[nw_h7_key($id,'config')]);if(!$r)return ['schema'=>1,'revision'=>0,'active'=>false,'limit'=>3,'encrypted'=>null];
 $c=obj($r['value_json']);if(count($c)!==5||array_diff(['schema','revision','active','limit','encrypted'],array_keys($c))||$c['schema']!==1||!is_int($c['revision'])||$c['revision']<1||!is_bool($c['active'])||!is_int($c['limit'])||$c['limit']<1||$c['limit']>10||($c['encrypted']!==null&&(!is_string($c['encrypted'])||strlen($c['encrypted'])>1024||base64_decode($c['encrypted'],true)===false))||($c['active']&&$c['encrypted']===null))throw new DomainException('تنظیم تصویر نیازمند بررسی است.');return $c;
}
function nw_h7_read_key(array $c,int $id):string{
 if(!is_string($c['encrypted']))throw new DomainException('کلید تصویر تنظیم نشده.');$bin=base64_decode($c['encrypted'],true);if($bin===false)throw new DomainException('کلید نامعتبر');$key=nwcm_e_decrypt($bin,nw_h7_aad($id));if(!preg_match('/\A[\x21-\x7e]{16,512}\z/D',$key))throw new DomainException('کلید نامعتبر');return $key;
}
function nw_h7_configure(array $u,int $rev,int $limit,string $key,bool $active,string $consent,string $op='save'):void{
 if($op==='save')nw_h7_need($u);else need($u,'owner');if($consent!=='H7_IMAGE_CONFIG'||!in_array($op,['save','disable','forget'],true)||$limit<1||$limit>10||($key!==''&&!preg_match('/\A[\x21-\x7e]{16,512}\z/D',$key)))throw new DomainException('تنظیم یا رضایت تصویر نامعتبر است.');
 tx(function()use($u,$rev,$limit,$key,$active,$op){$id=$op==='save'?nw_h7_lock($u):nw_h7_owner_lock($u);$c=nw_h7_config($id,true);if($c['revision']!==$rev){http_response_code(409);throw new DomainException('تنظیم تغییر کرده؛ دوباره بارگیری کنید.');}
 if($op==='save'){$c['limit']=$limit;if($key!=='')$c['encrypted']=base64_encode(nwcm_e_encrypt($key,nw_h7_aad($id)));if($active)nw_h7_read_key($c,$id);$c['active']=$active;}
 elseif($op==='disable')$c['active']=false;else{$c['active']=false;$c['encrypted']=null;}
 $c['revision']++;set_setting(nw_h7_key($id,'config'),$c);audit($u,'image.config.'.$op,(string)$c['revision']);});
}
function nw_h7_token(int $id):string{$issued=time();$nonce=bin2hex(random_bytes(16));$raw=$issued.'.'.$nonce;return $raw.'.'.hash_hmac('sha256','h7-image|'.$id.'|'.$raw,nwcm_e_secret());}
function nw_h7_token_id(int $id,mixed $token):string{
 if(!is_string($token)||!preg_match('/\A([0-9]{10})\.([a-f0-9]{32})\.([a-f0-9]{64})\z/D',$token,$m)||((int)$m[1])>time()+5||time()-(int)$m[1]>900||!hash_equals(hash_hmac('sha256','h7-image|'.$id.'|'.$m[1].'.'.$m[2],nwcm_e_secret()),$m[3]))throw new DomainException('شناسه ارسال منقضی یا نامعتبر است؛ صفحه را تازه‌سازی کنید.');return $m[2];
}
function nw_h7_id(mixed $id):string{if(!is_string($id)||!preg_match('/\A[a-f0-9]{32}\z/D',$id))throw new DomainException('شناسه تصویر نامعتبر');return $id;}
// Unregistered preview bytes live in the existing private media namespace so D full backup/restore recognizes them.
// No nwcm_media row exists until explicit save; public media handler cannot address preview bytes.
function nw_h7_path(int $uid,string $id):string{if($uid<1)throw new DomainException('کاربر نامعتبر');return private_dir('media').'/'.hash('sha256','h7-image|'.$uid.'|'.nw_h7_id($id)).'.webp';}
function nw_h7_remove_file(int $uid,string $id,?string $recordedSha=null):void{
 // No recorded preview ownership => do not remove an unknown collision or interrupted pre-commit orphan.
 if($recordedSha===null||!preg_match('/\A[a-f0-9]{64}\z/D',$recordedSha))return;$p=nw_h7_path($uid,$id);
 if(one('SELECT id FROM nwcm_media WHERE storage_key=?',[basename($p,'.webp')]))return;
 if(is_file($p)&&!is_link($p))@unlink($p);
}
function nw_h7_state(int $id,bool $lock=false):array{
 $r=one('SELECT value_json FROM nwcm_settings WHERE key_name=?'.($lock?' FOR UPDATE':''),[nw_h7_key($id,'state')]);if(!$r)return ['schema'=>1,'day'=>gmdate('Y-m-d'),'attempts'=>0,'records'=>[]];
 $s=obj($r['value_json']);if(count($s)!==4||array_diff(['schema','day','attempts','records'],array_keys($s))||$s['schema']!==1||!is_string($s['day'])||!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D',$s['day'])||!is_int($s['attempts'])||$s['attempts']<0||$s['attempts']>10||!is_array($s['records'])||!array_is_list($s['records'])||count($s['records'])>90||strlen(j($s))>100000)throw new DomainException('گزارش تصویر نیازمند بررسی است.');
 $seen=[];foreach($s['records'] as $a){$k=['id','created','status','size','quality','reason','sha','bytes','usage','rid','model','media_id'];if(!is_array($a)||count($a)!==count($k)||array_diff($k,array_keys($a))||isset($seen[nw_h7_id($a['id'])])||!is_int($a['created'])||$a['created']<1||!in_array($a['status'],['reserved','preview','saved','discarded','expired','unknown'],true)||!in_array($a['size'],NW_H7_IMAGE_SIZES,true)||!in_array($a['quality'],NW_H7_IMAGE_QUALITIES,true)||!is_string($a['reason'])||strlen($a['reason'])>100||($a['sha']!==null&&(!is_string($a['sha'])||!preg_match('/\A[a-f0-9]{64}\z/D',$a['sha'])))||!is_int($a['bytes'])||$a['bytes']<0||$a['bytes']>NW_H7_IMAGE_MAX||($a['usage']!==null&&nw_h7_usage($a['usage'])===null)||($a['rid']!==null&&(!is_string($a['rid'])||!preg_match('/\A[A-Za-z0-9._:-]{1,128}\z/D',$a['rid'])))||($a['model']!==null&&!is_string($a['model']))||($a['media_id']!==null&&(!is_int($a['media_id'])||$a['media_id']<1)))throw new DomainException('ساختار گزارش تصویر نامعتبر است.');$seen[$a['id']]=true;}
 return $s;
}
function nw_h7_usage(mixed $u):?array{
 if(!is_array($u))return null;$out=[];foreach(['input_tokens','output_tokens','total_tokens'] as $k){if(!is_int($u[$k]??null)||$u[$k]<0||$u[$k]>10000000)return null;$out[$k]=$u[$k];}
 if($out['total_tokens']!==$out['input_tokens']+$out['output_tokens'])return null;return $out;
}
function nw_h7_write_state(int $id,array $s):void{if(count($s['records'])>90||strlen(j($s))>100000)throw new DomainException('سقف گزارش تصویر');set_setting(nw_h7_key($id,'state'),$s);}
function nw_h7_clean_locked(int $uid,array $s):array{
 $now=time();if($s['day']!==gmdate('Y-m-d')){$s['day']=gmdate('Y-m-d');$s['attempts']=0;}$keep=[];
 foreach($s['records'] as $r){
  if($r['status']==='reserved'&&$now-$r['created']>300){$r['status']='unknown';$r['reason']='interrupted';nw_h7_remove_file($uid,$r['id'],$r['sha']);}
  if($r['status']==='preview'&&$now-$r['created']>=NW_H7_IMAGE_TTL){$r['status']='expired';$r['reason']='preview_expired';nw_h7_remove_file($uid,$r['id'],$r['sha']);}
  if(in_array($r['status'],['saved','discarded','expired','unknown'],true))nw_h7_remove_file($uid,$r['id'],$r['sha']);
  if($now-$r['created']<NW_H7_IMAGE_HISTORY)$keep[]=$r;else nw_h7_remove_file($uid,$r['id'],$r['sha']);
 }$s['records']=$keep;return $s;
}
function nw_h7_payload(string $prompt,string $size,string $quality):array{
 $prompt=txt($prompt,2000);if(nwcm_e_sensitive_text($prompt)||preg_match('/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i',$prompt)||preg_match('/(?:\+98|0098|0)9[0-9]{9}\b/',$prompt))throw new DomainException('ورودی احتمالاً داده شخصی یا محرمانه دارد.');if(!in_array($size,NW_H7_IMAGE_SIZES,true)||!in_array($quality,NW_H7_IMAGE_QUALITIES,true))throw new DomainException('اندازه یا کیفیت تصویر نامعتبر');
 return ['model'=>NW_H7_IMAGE_MODEL,'prompt'=>$prompt,'n'=>1,'size'=>$size,'quality'=>$quality,'output_format'=>'png','background'=>'opaque','stream'=>false,'moderation'=>'auto'];
}
function nw_h7_http(array $body,string $key):array{
 if(!extension_loaded('curl'))return ['status'=>0,'error'=>'curl_unavailable','body'=>'','rid'=>null];$curl=curl_init(NW_H7_IMAGE_URL);$buf='';$rid=null;
 curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>j($body),CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json','Authorization: Bearer '.$key],CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>90,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_WRITEFUNCTION=>function($h,$s)use(&$buf){if(strlen($buf)+strlen($s)>12*1024*1024)return 0;$buf.=$s;return strlen($s);},CURLOPT_HEADERFUNCTION=>function($h,$s)use(&$rid){if(preg_match('/^x-request-id:\s*([A-Za-z0-9._:-]{1,128})\s*$/i',$s,$m))$rid=$m[1];return strlen($s);}]);
 $ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$err=$ok===false?(curl_errno($curl)===CURLE_OPERATION_TIMEDOUT?'timeout':'transport_error'):null;curl_close($curl);return ['status'=>$status,'error'=>$err,'body'=>$buf,'rid'=>$rid];
}
function nw_h7_parse(array $body,array $r):array{
 $out=['bytes'=>null,'usage'=>null,'reason'=>'bad_response','model'=>null,'rid'=>null];$rid=$r['rid']??null;if(is_string($rid)&&preg_match('/\A[A-Za-z0-9._:-]{1,128}\z/D',$rid))$out['rid']=$rid;
 if(($r['error']??null)!==null){$out['reason']=in_array($r['error'],['timeout','curl_unavailable','transport_error'],true)?$r['error']:'transport_error';return $out;}
 if(($r['status']??0)!==200){$out['reason']=match($r['status']??0){400=>'bad_request',401,403=>'auth_error',402=>'payment_required',404=>'model_not_found',429=>'rate_limited',default=>'http_error'};return $out;}
 if(!is_string($r['body']??null)||strlen($r['body'])>12*1024*1024)return $out;
 try{$d=json_decode($r['body'],true,32,JSON_THROW_ON_ERROR);}catch(JsonException){return $out;}if(!is_array($d))return $out;$out['usage']=nw_h7_usage($d['usage']??null);
 $model=$d['model']??null;if($model!==null&&(!is_string($model)||($model!==$body['model']&&!preg_match('/\A'.preg_quote($body['model'],'/').'-[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D',$model)))){$out['reason']='model_mismatch';return $out;}$out['model']=$model;
 if(isset($d['size'])&&$d['size']!==$body['size']||isset($d['output_format'])&&$d['output_format']!=='png'||!is_array($d['data']??null)||!array_is_list($d['data'])||count($d['data'])!==1||!is_array($d['data'][0])||!is_string($d['data'][0]['b64_json']??null))return $out;
 $b=$d['data'][0]['b64_json'];if(strlen($b)>11200000||!preg_match('/\A[A-Za-z0-9+\/=]+\z/D',$b))return $out;$raw=base64_decode($b,true);if($raw===false||strlen($raw)>NW_H7_IMAGE_MAX||substr($raw,0,8)!=="\x89PNG\r\n\x1a\n")return $out;
 $i=@getimagesizefromstring($raw);[$w,$h]=array_map('intval',explode('x',$body['size']));if(!$i||$i[2]!==IMAGETYPE_PNG||$i[0]!==$w||$i[1]!==$h){$out['reason']='dimensions_or_format';return $out;}
 $out['bytes']=$raw;$out['reason']=$out['usage']===null?'image_usage_unknown':'ok';return $out;
}
function nw_h7_reserve(array $u,array $body,string $token,string $consent):array{
 nw_h7_need($u);if($consent!=='H7_IMAGE_SEND')throw new DomainException('رضایت ارسال تصویر لازم است.');$uid=num($u['id']);$id=nw_h7_token_id($uid,$token);
 return tx(function()use($u,$uid,$id,$body){nw_h7_lock($u);$c=nw_h7_config($uid,true);$s=nw_h7_clean_locked($uid,nw_h7_state($uid,true));foreach($s['records'] as $r)if($r['id']===$id){nw_h7_write_state($uid,$s);return ['send'=>false,'record'=>$r];}
 if(!$c['active'])throw new DomainException('پروفایل تولید تصویر فعال نیست.');$key=nw_h7_read_key($c,$uid);if(str_contains($body['prompt'],$key))throw new DomainException('کلید نباید در پرامپت باشد.');
 if($s['attempts']>=$c['limit'])throw new DomainException('سقف روزانه تلاش تولید تصویر پر شده است.');$pending=0;foreach($s['records'] as $r){if($r['status']==='reserved')throw new DomainException('درخواست تصویر دیگری در حال پردازش است.');if($r['status']==='preview')$pending++;}if($pending>=5)throw new DomainException('حداکثر ۵ پیش‌نمایش موقت؛ ابتدا ذخیره یا حذف کنید.');
 $r=['id'=>$id,'created'=>time(),'status'=>'reserved','size'=>$body['size'],'quality'=>$body['quality'],'reason'=>'reserved','sha'=>null,'bytes'=>0,'usage'=>null,'rid'=>null,'model'=>null,'media_id'=>null];$s['records'][]=$r;$s['attempts']++;nw_h7_write_state($uid,$s);audit($u,'image.reserve',$id);return ['send'=>true,'record'=>$r,'key'=>$key];});
}
function nw_h7_generate(array $u,string $prompt,string $size,string $quality,string $token,string $consent,?callable $fixture=null):array{
 $body=nw_h7_payload($prompt,$size,$quality);$res=nw_h7_reserve($u,$body,$token,$consent);if(!$res['send'])return $res['record'];$uid=num($u['id']);$id=$res['record']['id'];$parsed=['bytes'=>null,'usage'=>null,'reason'=>'transport_error','model'=>null,'rid'=>null];
 try{$response=$fixture?$fixture($body,$res['key']):nw_h7_http($body,$res['key']);$parsed=nw_h7_parse($body,$response);}catch(Throwable){/* No retry, raw provider errors/secret not logged. */}
 unset($res['key'],$response,$body['prompt']);$path=null;$image=null;
 if($parsed['bytes']!==null){try{$path=nw_h7_path($uid,$id);$image=media_prepare_webp($parsed['bytes'],$path); }catch(Throwable){$parsed['reason']='image_storage_failed';$image=null;}}unset($parsed['bytes']);
 try{return tx(function()use($u,$uid,$id,$parsed,$image){$uid=nw_h7_lock($u);$s=nw_h7_state($uid,true);$i=array_search($id,array_column($s['records'],'id'),true);if($i===false||$s['records'][$i]['status']!=='reserved')throw new DomainException('درخواست دیگر قابل تسویه نیست.');$r=$s['records'][$i];$r['status']=$image?'preview':'unknown';$r['reason']=$parsed['reason'];$r['usage']=$parsed['usage'];$r['rid']=$parsed['rid'];$r['model']=$parsed['model'];if($image){$r['sha']=$image['sha'];$r['bytes']=$image['bytes'];}$s['records'][$i]=$r;nw_h7_write_state($uid,$s);audit($u,'image.finish',$id.' '.$r['status']);return $r;});}catch(Throwable $x){if($path!==null&&$image!==null)nw_h7_remove_file($uid,$id,$image['sha']);throw $x;}
}
function nw_h7_preview_file(int $uid,array $r):string{
 if($r['status']!=='preview'||time()-$r['created']>=NW_H7_IMAGE_TTL||!is_string($r['sha']))throw new DomainException('پیش‌نمایش در دسترس نیست.');$p=nw_h7_path($uid,$r['id']);if(!is_file($p)||is_link($p)||filesize($p)!==$r['bytes']||!hash_equals($r['sha'],hash_file('sha256',$p)))throw new DomainException('پیش‌نمایش در دسترس نیست.');return $p;
}
function nw_h7_preview_http(?array $u):never{
 header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');try{nw_h7_need($u);if(!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)||count($_GET)!==1)throw new DomainException('مسیر نامعتبر');$uid=num($u['id']);$id=nw_h7_id($_GET['h7_image']??null);$s=nw_h7_state($uid);$i=array_search($id,array_column($s['records'],'id'),true);if($i===false)throw new DomainException('تصویر در دسترس نیست.');$p=nw_h7_preview_file($uid,$s['records'][$i]);header('Content-Type: image/webp');header('Content-Length: '.filesize($p));if(($_SERVER['REQUEST_METHOD']??'GET')==='GET')readfile($p);exit;}catch(Throwable){http_response_code(404);exit;}
}
function nw_h7_save_or_discard(array $u,string $id,string $op,string $alt,string $confirm,string $visualReview=''):?int{
 if($op==='save')nw_h7_need($u);else need($u,'owner');nw_h7_id($id);if(!in_array($op,['save','discard'],true)||$confirm!=='H7_IMAGE_'.strtoupper($op))throw new DomainException('عملیات تصویر باید تأیید شود.');$uid=num($u['id']);$dest=null;$mid=null;$previewSha=null;
 try{$mid=tx(function()use($u,$uid,$id,$op,$alt,$visualReview,&$dest,&$previewSha){if($op==='save')nw_h7_lock($u);else nw_h7_owner_lock($u);$s=nw_h7_state($uid,true);$i=array_search($id,array_column($s['records'],'id'),true);if($i===false)throw new DomainException('تصویر در دسترس نیست.');$r=$s['records'][$i];$previewSha=$r['sha'];if($op==='save'&&$r['status']==='saved')return $r['media_id'];if($op==='discard'&&$r['status']==='discarded')return null;if($r['status']!=='preview')throw new DomainException('تصویر موقت در دسترس نیست.');$mid=null;
 if($op==='save'){if(nw_h10_is_studio($uid,$id)&&$visualReview!=='H10_VISUAL_OK')throw new DomainException('بازبینی بصری و تأیید جدا لازم است.');$p=nw_h7_preview_file($uid,$r);h5_lock($u,'upload_media');$key=bin2hex(random_bytes(32));$dest=private_dir('media').'/'.$key.'.webp';$dims=@getimagesize($p);[$w,$h]=array_map('intval',explode('x',$r['size']));if(!$dims||$dims[2]!==IMAGETYPE_WEBP||$dims[0]!==$w||$dims[1]!==$h||is_file($dest)||is_link($dest)||!copy($p,$dest))throw new DomainException('انتقال امن تصویر ناموفق');chmod($dest,0600);if(!hash_equals($r['sha'],hash_file('sha256',$dest)))throw new DomainException('هش انتقال نامعتبر');$prepared=['sha'=>$r['sha'],'width'=>$w,'height'=>$h,'bytes'=>$r['bytes']];$mid=media_insert_prepared($u,$key,'ai-image-'.$id.'.webp',txt($alt,250,false),$prepared);$r['status']='saved';$r['media_id']=$mid;}
 else $r['status']='discarded';$r['reason']=$op==='save'?'saved_to_media':'discarded';$s['records'][$i]=$r;nw_h7_write_state($uid,$s);nw_h10_item_sync($uid,$id,$r);audit($u,'image.'.$op,$id);return $mid;});}catch(Throwable $x){if($dest!==null&&is_file($dest)&&!is_link($dest))@unlink($dest);throw $x;}nw_h7_remove_file($uid,$id,$previewSha);return $mid;
}
function nw_h7_cleanup(array $u,string $confirm):void{need($u,'owner');if($confirm!=='H7_IMAGE_CLEANUP')throw new DomainException('تأیید پاکسازی لازم است.');tx(function()use($u){$uid=nw_h7_owner_lock($u);nw_h7_write_state($uid,nw_h7_clean_locked($uid,nw_h7_state($uid,true)));audit($u,'image.cleanup','expired_only');});}

function nw_h7_handle(array $u,string $action,?callable $fixture=null):never{
 if(count($_GET)!==1||($_GET['admin']??null)!=='ai')throw new DomainException('مسیر تولید تصویر نامعتبر');
 if(str_starts_with($action,'e_image_studio_'))nw_h10_handle($u,$action,$fixture);
 switch($action){
 case 'e_image_configure':nw_h7_configure($u,num($_POST['image_revision']??null,0),num($_POST['image_limit']??null,1,10),txt($_POST['image_key']??'',512,false),($_POST['image_active']??'')==='1',txt($_POST['image_consent']??'',40));flash('تنظیم تصویر ذخیره شد.');break;
 case 'e_image_disable':case 'e_image_forget':nw_h7_configure($u,num($_POST['image_revision']??null,0),1,'',false,txt($_POST['image_consent']??'',40),$action==='e_image_disable'?'disable':'forget');flash('ارسال درخواست‌های جدید تصویر متوقف شد.');break;
 case 'e_image_generate':$r=nw_h7_generate($u,txt($_POST['image_prompt']??'',2000),txt($_POST['image_size']??'',20),txt($_POST['image_quality']??'',10),txt($_POST['image_idem']??'',120),txt($_POST['image_consent']??'',40),$fixture);flash('وضعیت درخواست تصویر: '.$r['status'].' · '.$r['reason']);break;
 case 'e_image_save':case 'e_image_discard':$studio=nw_h10_is_studio(num($u['id']),nw_h7_id($_POST['image_id']??null));$id=nw_h7_save_or_discard($u,nw_h7_id($_POST['image_id']??null),$action==='e_image_save'?'save':'discard',txt($_POST['image_alt']??'',250,false),txt($_POST['image_consent']??'',40),txt($_POST['visual_review']??'',40,false));flash($id?'تصویر در رسانه‌ها ثبت شد؛ هنوز منتشر نشده است.':'پیش‌نمایش موقت حذف شد.');if($studio)qs('?admin=ai#h10-image-studio');break;
 case 'e_image_cleanup':nw_h7_cleanup($u,txt($_POST['image_consent']??'',40));flash('پیش‌نمایش‌های منقضی بررسی شدند.');break;
 default:throw new DomainException('عملیات تصویر نامعتبر');
 }qs('?admin=ai#h7-images');
}
function nw_h7_view(array $u):void{
 nw_h7_need($u);$uid=num($u['id']);$c=nw_h7_config($uid);$s=nw_h7_state($uid);$today=$s['day']===gmdate('Y-m-d')?$s['attempts']:0;
 nw_h10_view($u);
 echo '<section class="panel h7-image-panel" id="h7-images"><div class="panel-head"><div><span class="eyebrow">AI IMAGE STUDIO / H7</span><h2>ساخت تصویر محصول و مقاله</h2><p class="muted">تولید واقعی از طریق کلید اختصاصی تصویر OpenAI؛ مستقل از دستیار عمومی و مدل‌های متن. تنها مسیر مستند OpenAI · GPT-Image-2.6 Flare پشتیبانی می‌شود. در ایران دسترسی حساب/هاست خودتان را بررسی کنید. هزینه قطعی از صورتحساب ارائه‌دهنده، نه سقف محلی.</p></div><span class="badge">'.e($today).' / '.e($c['limit']).' تلاش امروز UTC</span></div>';
 echo '<details class="ai-profile" '.(!$c['active']?'open':'').'><summary>کلید و سقف تولید تصویر</summary><p class="muted">کلید جدا رمزگذاری می‌شود؛ نمایش داده نمی‌شود. سقف روزانه تعداد تلاش است؛ حتی پاسخ نامعلوم یا قطع ارتباط یک تلاش محسوب می‌شود. تنظیم سقف پولی در حساب ارائه‌دهنده لازم است.</p>';form_open('?admin=ai');hidden('image_revision',$c['revision']);echo '<div class="fields">';input('image_key','کلید اختصاصی OpenAI (خالی = حفظ کلید قبلی)','','password','maxlength="512" autocomplete="new-password"');input('image_limit','سقف تلاش روزانه (۱ تا ۱۰)',$c['limit'],'number','min="1" max="10" required');echo '</div><label class="check"><input type="checkbox" name="image_active" value="1" '.($c['active']?'checked':'').'> اجازه ارسال درخواست تصویر</label><label class="check"><input type="checkbox" name="image_consent" value="H7_IMAGE_CONFIG" required> هزینه و سیاست داده ارائه‌دهنده را می‌پذیرم.</label>';button('e_image_configure','ذخیره تنظیم تصویر','primary');echo '<button type="button" class="button" data-nwca-image-models="openai">فهرست مدل‌های تصویر کلید OpenAI</button><p role="status" data-nwca-model-status></p></form>';
 if($c['encrypted']!==null)foreach(['disable'=>'توقف درخواست‌های جدید','forget'=>'حذف کلید ذخیره‌شده'] as $op=>$label){form_open('?admin=ai');hidden('image_revision',$c['revision']);echo '<label class="check"><input type="checkbox" name="image_consent" value="H7_IMAGE_CONFIG" required> '.e($label).' را تأیید می‌کنم.</label>';button('e_image_'.$op,$label,$op==='forget'?'danger':'');echo '</form>';}echo '</details>';
 if($c['active']){echo '<details class="ai-profile"><summary>ساخت سریع یک تصویر بدون طرح (H7)</summary>';form_open('?admin=ai','class="h7-image-form"');hidden('image_idem',nw_h7_token($uid));echo '<div class="fields">';select_field('image_size','اندازه',['1024x1024'=>'مربع ۱۰۲۴×۱۰۲۴','1536x1024'=>'افقی ۱۵۳۶×۱۰۲۴','1024x1536'=>'عمودی ۱۰۲۴×۱۵۳۶'],'1024x1024');select_field('image_quality','کیفیت',['low'=>'اقتصادی / Low','medium'=>'متوسط / Medium'],'low');echo '</div>';textarea('image_prompt','دستور طراحی (فقط متن غیرحساس)','','rows="4" maxlength="2000" required placeholder="موضوع محصول، رنگ و ترکیب‌بندی، بافت و پس‌زمینه را توضیح دهید"');echo '<p class="muted">یک تصویر در هر درخواست. بدون ارسال فایل، نشانی خارجی یا داده محرمانه. مدل ارائه‌دهنده سیاست تعدیل محتوا را اعمال می‌کند. در خطا یا قطع اتصال درخواست خودکار تکرار نمی‌شود.</p><label class="check"><input type="checkbox" name="image_consent" value="H7_IMAGE_SEND" required> ارسال این متن و هزینه احتمالی یک درخواست را تأیید می‌کنم.</label>';button('e_image_generate','ساخت یک تصویر','primary');echo '</form></details>';}
 echo '<h3>نتیجه‌ها و پیش‌نمایش‌های خصوصی</h3><p class="muted">پیش‌نمایش تا ۲۴ ساعت، گزارش محدود ۷ روز؛ زمان انقضا در درخواست بعدی اعمال می‌شود. تصویر با تأیید جدا به کتابخانه رسانه می‌رود و برای انتخاب در مقاله یا محصول آماده است؛ خودکار منتشر نمی‌شود.</p><div class="h7-image-results">';
 foreach(array_reverse($s['records']) as $r){if(nw_h10_is_studio($uid,$r['id'])||time()-$r['created']>=NW_H7_IMAGE_HISTORY)continue;$preview=$r['status']==='preview'&&time()-$r['created']<NW_H7_IMAGE_TTL;$label=match($r['status']){'preview'=>$preview?'پیش‌نمایش آماده':'منقضی','saved'=>'ذخیره‌شده در رسانه','discarded'=>'حذف‌شده','expired'=>'منقضی','reserved'=>time()-$r['created']>300?'وضعیت نامعلوم':'در حال پردازش',default=>'وضعیت نامعلوم / ناموفق'};
 echo '<article class="panel h7-image-result"><div class="panel-head"><span class="badge">'.e($label).'</span><small dir="ltr">'.e($r['size']).' / '.e($r['quality']).'</small></div>';if($preview)echo '<img loading="lazy" src="?h7_image='.e($r['id']).'" alt="پیش‌نمایش خصوصی تصویر تولیدشده">';
 echo '<p class="muted">'.e(gmdate('Y-m-d H:i',$r['created'])).' UTC · '.e($r['reason']).'</p><p class="muted">توکن گزارش‌شده تصویر: '.e($r['usage']['input_tokens']??'نامعلوم').' ورودی · '.e($r['usage']['output_tokens']??'نامعلوم').' خروجی؛ هزینه از ارائه‌دهنده.</p>';
 if($r['rid'])echo '<small dir="ltr">Request: '.e($r['rid']).'</small>';if($preview){form_open('?admin=ai');hidden('image_id',$r['id']);if(nw_h10_is_studio($uid,$r['id']))echo '<label class="check"><input type="checkbox" name="visual_review" value="H10_VISUAL_OK" required> تصویر را از نظر خوانایی، شباهت تکراری و داده حساس بررسی و تأیید کردم.</label>';input('image_alt','متن جایگزین (اختیاری)','','text','maxlength="250"');echo '<label class="check"><input type="checkbox" name="image_consent" value="H7_IMAGE_SAVE" required> ثبت تصویر خصوصی در رسانه‌ها را تأیید می‌کنم.</label>';button('e_image_save','ذخیره در رسانه‌ها','primary');echo '</form>';form_open('?admin=ai');hidden('image_id',$r['id']);echo '<label class="check"><input type="checkbox" name="image_consent" value="H7_IMAGE_DISCARD" required> حذف پیش‌نمایش موقت را تأیید می‌کنم.</label>';button('e_image_discard','حذف پیش‌نمایش','danger');echo '</form>';}
 if($r['media_id'])echo '<a class="button" href="?admin=media">کتابخانه رسانه · #'.e($r['media_id']).'</a> <a class="button" href="?admin=posts">نوشته‌ها</a> <a class="button" href="?admin=commerce-products">محصولات</a>';echo '</article>';}
 echo '</div>';form_open('?admin=ai');echo '<label class="check"><input type="checkbox" name="image_consent" value="H7_IMAGE_CLEANUP" required> پاکسازی نسخه‌های موقت منقضی را تأیید می‌کنم.</label>';button('e_image_cleanup','پاکسازی موقت');echo '</form></section>';
}

// Local deletion remains available to the owner even after signed AI capability disabled. No generation, preview or save.
function nw_h7_local_cleanup_view(array $u):void{
 need($u,'owner');$uid=num($u['id']);$c=nw_h7_config($uid);$s=nw_h7_state($uid);nw_h10_cleanup_view($u);if($c['revision']===0&&!$s['records'])return;
 echo '<section class="panel" id="h7-cleanup"><h2>مدیریت داده محلی تصویر (قابلیت خاموش)</h2><p class="muted">ساخت، نمایش و ثبت تصویر غیرفعال است. برای حذف کلید شخصی یا پیش‌نمایش موقت نیازی به فعال‌سازی دوباره افزونه نیست.</p>';
 if($c['encrypted']!==null){form_open('?admin=ai');hidden('image_revision',$c['revision']);echo '<label class="check"><input type="checkbox" name="image_consent" value="H7_IMAGE_CONFIG" required> حذف کلید ذخیره‌شده را تأیید می‌کنم.</label>';button('e_image_forget','حذف کلید ذخیره‌شده','danger');echo '</form>';}
 foreach($s['records'] as $r)if($r['status']==='preview'){form_open('?admin=ai');hidden('image_id',$r['id']);echo '<p class="muted">'.e(gmdate('Y-m-d H:i',$r['created'])).' UTC · '.e($r['size']).'</p><label class="check"><input type="checkbox" name="image_consent" value="H7_IMAGE_DISCARD" required> حذف این پیش‌نمایش را تأیید می‌کنم.</label>';button('e_image_discard','حذف پیش‌نمایش','danger');echo '</form>';}
 form_open('?admin=ai');echo '<label class="check"><input type="checkbox" name="image_consent" value="H7_IMAGE_CLEANUP" required> پاکسازی نسخه‌های منقضی را تأیید می‌کنم.</label>';button('e_image_cleanup','پاکسازی موقت');echo '</form></section>';
}

// H10 asset plans: owner-specific, durable bounded settings; reuse H7 private image records and media approval.
// No dynamic URL, no automatic requests, no changes to visitor or editorial keys.
function nw_h10_registry():array{return [
 'openai'=>['base'=>'https://api.openai.com/v1','reference_field'=>'image[]','models'=>['gpt-image-2.6-flare','gpt-image-2.6-sunburst']],
 'avalai'=>['base'=>'https://api.avalai.ir/v1','reference_field'=>'image','models'=>['gpt-image-2.6-flare','gpt-image-2.6-sunburst']],
];}
function nw_h10_route(string $provider,string $model,string $mode):array{
 $g=nw_h10_registry()[$provider]??null;if(!$g||!in_array($model,$g['models'],true)||!in_array($mode,['generate','edit'],true))throw new DomainException('مسیر و مدل تصویر پشتیبانی نشده.');
 return ['url'=>$g['base'].'/images/'.($mode==='edit'?'edits':'generations'),'field'=>$g['reference_field']];
}
function nw_h10_setting(int $uid,string $part):string{if($uid<1||!in_array($part,['aval','styles','plans'],true))throw new DomainException('تنظیم نامعتبر');return 'h10_image_'.$part.'_'.$uid;}
function nw_h10_list(int $uid,string $part):array{
 $v=setting(nw_h10_setting($uid,$part),[]);$max=$part==='styles'?8:20;
 if(!is_array($v)||!array_is_list($v)||count($v)>$max||strlen(j($v))>250000)throw new DomainException('ساختار استودیو نیازمند بررسی است.');
 $ids=[];foreach($v as $r){
  if($part==='styles'){nw_h10_validate_style($r);if(isset($ids[$r['name']]))throw new DomainException('نام سبک تکراری');$ids[$r['name']]=true;continue;}
  if(!is_array($r)||count($r)!==14||array_diff(['id','created','target','purpose','mode','provider','model','size','quality','reference','background','style','brief','items'],array_keys($r)))throw new DomainException('ساختار طرح نامعتبر.');
  $pid=nw_h7_id($r['id']);if(isset($ids[$pid])||!is_int($r['created'])||$r['created']<1||!in_array($r['purpose'],['cover','gallery'],true)||!in_array($r['mode'],['generate','edit','frame'],true)||!in_array($r['size'],NW_H7_IMAGE_SIZES,true)||!in_array($r['quality'],NW_H7_IMAGE_QUALITIES,true))throw new DomainException('طرح نامعتبر');
  $ids[$pid]=true;$t=$r['target'];if(!is_array($t)||count($t)!==5||array_diff(['kind','id','title','description','sha'],array_keys($t))||!in_array($t['kind'],['product','post','page'],true)||!is_int($t['id'])||$t['id']<1||!is_string($t['sha']))throw new DomainException('هدف نامعتبر');
  $digest=$t['sha'];$t=['kind'=>$t['kind'],'id'=>$t['id'],'title'=>$t['title'],'description'=>$t['description']];if(!hash_equals(hash('sha256',j($t)),$digest))throw new DomainException('هش هدف نامعتبر');nw_h10_text($t['title'],160);nw_h10_text($t['description'],300,false);
  nw_h10_validate_style($r['style']);nw_h10_text($r['brief'],450,false);nw_h10_validate_ref($r['reference']);nw_h10_validate_ref($r['background']);if($r['background']!==null&&$r['mode']!=='frame')throw new DomainException('پس‌زمینه محلی نامعتبر');
  if($r['mode']==='frame'){if($r['provider']!=='local'||$r['model']!=='local-gd')throw new DomainException('مسیر محلی نامعتبر');}else nw_h10_route($r['provider'],$r['model'],$r['mode']);
  if(!is_array($r['items'])||!array_is_list($r['items'])||count($r['items'])<1||count($r['items'])>6||($r['purpose']==='cover'&&count($r['items'])!==1)||($r['purpose']==='gallery'&&$t['kind']!=='product'))throw new DomainException('آیتم طرح نامعتبر');
  foreach($r['items'] as $k=>$it){if(!is_array($it)||count($it)!==8||array_diff(['id','index','status','media_id','sha','dhash','reason','reference'],array_keys($it))||isset($ids[nw_h7_id($it['id'])])||$it['index']!==$k+1||!in_array($it['status'],['planned','reserved','preview','saved','discarded','unknown'],true)||($it['media_id']!==null&&(!is_int($it['media_id'])||$it['media_id']<1))||($it['sha']!==null&&(!is_string($it['sha'])||!preg_match('/\A[a-f0-9]{64}\z/D',$it['sha'])))||($it['dhash']!==null&&(!is_string($it['dhash'])||!preg_match('/\A[01]{64}\z/D',$it['dhash'])))||!is_string($it['reason'])||strlen($it['reason'])>100)throw new DomainException('آیتم نامعتبر');$ids[$it['id']]=true;nw_h10_validate_ref($it['reference']);}
 }
 return $v;
}
function nw_h10_validate_style(mixed $v):void{if(!is_array($v)||count($v)!==3||array_diff(['name','instructions','color'],array_keys($v)))throw new DomainException('سبک نامعتبر');nw_h10_text($v['name'],70);nw_h10_text($v['instructions'],500);nw_h10_color($v['color']);}
function nw_h10_validate_ref(mixed $v):void{if($v===null)return;if(!is_array($v)||count($v)!==2||!is_int($v['id']??null)||$v['id']<1||!is_string($v['sha']??null)||!preg_match('/\A[a-f0-9]{64}\z/D',$v['sha']))throw new DomainException('مرجع نامعتبر');}
function nw_h10_write(int $uid,string $part,array $v):void{
 if(count($v)>($part==='styles'?8:20)||strlen(j($v))>250000)throw new DomainException('سقف ذخیره استودیو.');set_setting(nw_h10_setting($uid,$part),array_values($v));
}
function nw_h10_aval(int $uid):array{
 $v=setting(nw_h10_setting($uid,'aval'),['revision'=>0,'active'=>false,'encrypted'=>null]);
 if(!is_array($v)||count($v)!==3||!is_int($v['revision']??null)||$v['revision']<0||!is_bool($v['active']??null)||!array_key_exists('encrypted',$v)||($v['encrypted']!==null&&(!is_string($v['encrypted'])||strlen($v['encrypted'])>1024||base64_decode($v['encrypted'],true)===false))||($v['active']&&$v['encrypted']===null))throw new DomainException('تنظیم ارائه‌دهنده نامعتبر.');return $v;
}
function nw_h10_key(array $c,int $uid):string{
 if(!is_string($c['encrypted']))throw new DomainException('کلید تصویر تنظیم نشده.');$v=nwcm_e_decrypt(base64_decode($c['encrypted'],true),'h10-image|'.$uid.'|avalai');
 if(!preg_match('/\A[\x21-\x7e]{16,512}\z/D',$v))throw new DomainException('کلید نامعتبر.');return $v;
}
function nw_h10_aval_save(array $u,int $rev,string $key,bool $active,string $consent,string $op):void{
 if($op==='save')nw_h7_need($u);else need($u,'owner');
 if($consent!=='H10_PROVIDER'||!in_array($op,['save','forget'],true)||($key!==''&&!preg_match('/\A[\x21-\x7e]{16,512}\z/D',$key)))throw new DomainException('رضایت یا کلید نامعتبر.');
 tx(function()use($u,$rev,$key,$active,$op){$uid=$op==='save'?nw_h7_lock($u):nw_h7_owner_lock($u);$c=nw_h10_aval($uid);if($rev!==$c['revision'])throw new DomainException('تنظیم تغییر کرده.');
 if($op==='forget'){$c['active']=false;$c['encrypted']=null;}else{if($key!=='')$c['encrypted']=base64_encode(nwcm_e_encrypt($key,'h10-image|'.$uid.'|avalai'));$c['active']=$active;if($active)nw_h10_key($c,$uid);}
 $c['revision']++;set_setting(nw_h10_setting($uid,'aval'),$c);audit($u,'image.studio.provider',$op);});
}
function nw_h10_text(mixed $v,int $limit,bool $req=true):string{
 $t=txt($v,$limit,$req);if(nwcm_e_sensitive_text($t)||preg_match('/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i',$t)||preg_match('/(?:\+98|0098|0)9[0-9]{9}\b/',$t))throw new DomainException('متن ممکن است حاوی داده شخصی یا محرمانه باشد.');return $t;
}
function nw_h10_color(mixed $v):string{if(!is_string($v)||!preg_match('/\A#[a-fA-F0-9]{6}\z/D',$v))throw new DomainException('رنگ نامعتبر');return strtolower($v);}
function nw_h10_style(array $u,string $name,string $instructions,string $color):void{
 nw_h7_need($u);$name=nw_h10_text($name,70);$instructions=nw_h10_text($instructions,500);$color=nw_h10_color($color);
 tx(function()use($u,$name,$instructions,$color){$uid=nw_h7_lock($u);$s=nw_h10_list($uid,'styles');$i=array_search($name,array_column($s,'name'),true);$r=['name'=>$name,'instructions'=>$instructions,'color'=>$color];if($i===false)$s[]=$r;else $s[$i]=$r;nw_h10_write($uid,'styles',$s);audit($u,'image.studio.style','saved');});
}
function nw_h10_target(string $kind,int $id):array{
 if($kind==='product'){
  if(!nwcm_b_ready())throw new DomainException('ماژول فروشگاه آماده نیست.');$r=one("SELECT id,title,description,status FROM nwcm_b_products WHERE id=? AND status IN ('draft','published')",[$id]);if(!$r)throw new DomainException('محصول در دسترس نیست.');
  $title=$r['title'];$desc=$r['description'];
 }elseif(in_array($kind,['post','page'],true)){
  $r=one('SELECT id,kind,slug,draft_json,revision FROM nwcm_content WHERE id=? AND kind=?',[$id,$kind]);if(!$r)throw new DomainException('نوشته یا برگه در دسترس نیست.');h12_trash_guard($r);$doc=content_doc(obj($r['draft_json']));$title=$doc['title'];$desc=$doc['description'].' '.$doc['excerpt'];
 }else throw new DomainException('نوع محتوا نامعتبر.');
 // Only title/summary, not document bodies, orders, stock, customer fields, or raw HTML are ever used.
 $title=nw_h10_text(mb_substr(trim(strip_tags($title)),0,160),160);
 $desc=nw_h10_text(mb_substr(trim(strip_tags($desc)),0,300),300,false);$a=['kind'=>$kind,'id'=>$id,'title'=>$title,'description'=>$desc];$a['sha']=hash('sha256',j($a));return $a;
}
function nw_h10_ref(int $id,?string $sha=null):array{
 $r=one('SELECT id,storage_key,sha256,width,height,size_bytes FROM nwcm_media WHERE id=?',[$id]);if(!$r||($sha!==null&&!hash_equals($sha,$r['sha256']))||(int)$r['size_bytes']>4*1024*1024||(int)$r['width']*(int)$r['height']>6000000)throw new DomainException('تصویر مرجع در دسترس یا در اندازه مجاز نیست.');
 $p=media_path($r);if(is_link($p)||!is_file($p)||!hash_equals($r['sha256'],hash_file('sha256',$p)))throw new DomainException('تصویر مرجع تغییر کرده.');$i=@getimagesize($p);if(!$i||$i[2]!==IMAGETYPE_WEBP||$i[0]!=(int)$r['width']||$i[1]!=(int)$r['height'])throw new DomainException('فرمت مرجع نامعتبر.');return $r+['path'=>$p];
}
function nw_h10_upload(array $u):int{
 nw_h7_need($u);if(($_POST['studio_consent']??'')!=='H10_LOCAL_UPLOAD')throw new DomainException('رضایت آپلود لازم است.');
 $p=upload_tmp('studio_reference',4*1024*1024);$bytes=file_get_contents($p);$i=@getimagesizefromstring($bytes);
 if(!$i||$i[0]*$i[1]>6000000||!in_array((new finfo(FILEINFO_MIME_TYPE))->buffer($bytes),['image/png','image/jpeg','image/webp'],true))throw new DomainException('فقط PNG/JPEG/WebP تا ۶ مگاپیکسل.');
 return media_upload($u,$p,'studio-reference-'.bin2hex(random_bytes(6)).'.webp','مرجع خصوصی استودیو');
}
function nw_h10_plan(array $u,array $p):array{
 nw_h7_need($u);
 $choice=txt($p['studio_target_key']??'',50,false);if($choice!==''&&$choice!=='manual'){if(!preg_match('/\A(product|post|page):([1-9][0-9]{0,18})\z/D',$choice,$m))throw new DomainException('هدف نامعتبر.');$kind=$m[1];$target=nw_h10_target($kind,num($m[2]));}else{$kind=txt($p['studio_kind']??'',10);$target=nw_h10_target($kind,num($p['studio_target']??null));}$purpose=txt($p['studio_purpose']??'',10);$mode=txt($p['studio_mode']??'',10);$provider=txt($p['studio_provider']??'',20,false);$model=txt($p['studio_model']??'',60,false);
 if(!in_array($purpose,['cover','gallery'],true)||($purpose==='gallery'&&$kind!=='product')||!in_array($mode,['generate','edit','frame'],true))throw new DomainException('نوع طرح نامعتبر.');
 $count=num($p['studio_count']??null,1,6);if($purpose==='cover'&&$count!==1)throw new DomainException('کاور دقیقاً یک تصویر است.');
 $size=txt($p['studio_size']??'',20);$quality=txt($p['studio_quality']??'',10);if(!in_array($size,NW_H7_IMAGE_SIZES,true)||!in_array($quality,NW_H7_IMAGE_QUALITIES,true))throw new DomainException('اندازه یا کیفیت نامعتبر.');
 if($mode==='frame'){$provider='local';$model='local-gd';}else nw_h10_route($provider,$model,$mode);
 $refId=num($p['studio_ref']??'0',0);$refs=[];$refList=txt($p['studio_refs']??'',150,false);if($refList!==''){if($mode!=='frame'||$count<2||$refId!==0||!preg_match('/\A[1-9][0-9]*(?:,\s*[1-9][0-9]*)*\z/D',$refList))throw new DomainException('فهرست مرجع تنها برای چند قاب با مرجع تکی صفر است.');$ids=array_map(fn($v)=>num(trim($v)),explode(',',$refList));if(count($ids)!==$count||count(array_unique($ids))!==$count)throw new DomainException('هر قاب باید اسکرین‌شات جداگانه داشته باشد.');foreach($ids as $x){$r=nw_h10_ref($x);$refs[]=['id'=>$x,'sha'=>$r['sha256']];}if(count(array_unique(array_column($refs,'sha')))!==$count)throw new DomainException('اسکرین‌شات تکراری مجاز نیست.');}else{if(($mode!=='generate')!==($refId>0)||($mode==='frame'&&$count>1))throw new DomainException('برای هر قاب در گالری، مرجع جداگانه لازم است.');}$ref=$refId?nw_h10_ref($refId):null;$bgId=num($p['studio_background']??'0',0);if($bgId&&$mode!=='frame')throw new DomainException('پس‌زمینه رسانه فقط در قاب محلی مجاز است.');$bg=$bgId?nw_h10_ref($bgId):null;
 $brief=nw_h10_text($p['studio_brief']??'',450,false);$styleName=nw_h10_text($p['studio_style']??'',70);$uid=num($u['id']);
 return tx(function()use($u,$uid,$target,$purpose,$mode,$provider,$model,$count,$size,$quality,$refId,$ref,$refs,$bgId,$bg,$brief,$styleName){
  nw_h7_lock($u);$styles=nw_h10_list($uid,'styles');$i=array_search($styleName,array_column($styles,'name'),true);if($i===false)throw new DomainException('ابتدا سبک نام‌دار را ذخیره کنید.');$style=$styles[$i];
  $plans=nw_h10_list($uid,'plans');$plan=['id'=>bin2hex(random_bytes(16)),'created'=>time(),'target'=>$target,'purpose'=>$purpose,'mode'=>$mode,'provider'=>$provider,'model'=>$model,'size'=>$size,'quality'=>$quality,'reference'=>$ref?['id'=>$refId,'sha'=>$ref['sha256']]:null,'background'=>$bg?['id'=>$bgId,'sha'=>$bg['sha256']]:null,'style'=>$style,'brief'=>$brief,'items'=>[]];
  for($k=0;$k<$count;$k++)$plan['items'][]=['id'=>bin2hex(random_bytes(16)),'index'=>$k+1,'status'=>'planned','media_id'=>null,'sha'=>null,'dhash'=>null,'reason'=>'','reference'=>$refs[$k]??null];
  $plans[]=$plan;nw_h10_write($uid,'plans',$plans);audit($u,'image.studio.plan',$plan['id']);return $plan;
 });
}
function nw_h10_prompt(array $p,int $index):string{
 $topic=$p['target']['title'];$desc=$p['target']['description'];$design=$p['style']['instructions'];$color=$p['style']['color'];$brief=$p['brief'];
 $angle=['نمای معرفی اصلی با ترکیب خوانا','نمای قابلیت اصلی با اشیای مفهومی','نمای کاربرد با ترکیب‌بندی متفاوت','نمای جزئیات و مزیت بصری','نمای مینیمال از زاویه دیگر','نمای جمع‌بندی با فضای متنی خلوت'][$index-1];
 $s="تصویر بازاریابی برای ".$topic."\nموضوع: ".$desc."\nراهنمای ثابت برند: ".$design." | رنگ ".$color."\nنوع: ".$p['purpose']." | طرح ".$index.": ".$angle."\nراهنمای تکمیلی: ".$brief."\nرستر حرفه‌ای، نه رابط کاربری یا اسکرین‌شات ساختگی، بدون ادعای غیرمستند یا متن اضافه.";
 if($p['mode']==='edit')$s.="\nتصویر مرجع صرفاً الگوی بصری است. رابط کاربری واقعی را فقط در حالت قاب محلی استفاده کنید.";
 return nw_h10_text($s,2000);
}
function nw_h10_http(array $body,string $key,array $route,?string $ref=null):array{
 if(!extension_loaded('curl'))return ['status'=>0,'error'=>'curl_unavailable','body'=>'','rid'=>null];$curl=curl_init($route['url']);$buf='';$rid=null;
 $headers=['Accept: application/json','Authorization: Bearer '.$key];if($ref!==null){
  // Documented multipart API. Keep optional generation-only fields off edit requests.
  $data=['model'=>$body['model'],'prompt'=>$body['prompt'],'n'=>'1','size'=>$body['size'],'quality'=>$body['quality'],'output_format'=>'png',$route['field']=>new CURLFile($ref,'image/webp','reference.webp')];
 }else{$headers[]='Content-Type: application/json';$data=j($body);}
 curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$data,CURLOPT_HTTPHEADER=>$headers,CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>90,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_WRITEFUNCTION=>function($h,$s)use(&$buf){if(strlen($buf)+strlen($s)>12*1024*1024)return 0;$buf.=$s;return strlen($s);},CURLOPT_HEADERFUNCTION=>function($h,$s)use(&$rid){if(preg_match('/^(?:x-request-id|avalai-request-id):\s*([A-Za-z0-9._:-]{1,128})\s*$/i',$s,$m))$rid=$m[1];return strlen($s);}]);
 $ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$err=$ok===false?(curl_errno($curl)===CURLE_OPERATION_TIMEDOUT?'timeout':'transport_error'):null;curl_close($curl);return ['status'=>$status,'error'=>$err,'body'=>$buf,'rid'=>$rid];
}
function nw_h10_frame(array $plan,int $index,string $reference,?string $background=null):string{
 [$w,$h]=array_map('intval',explode('x',$plan['size']));$src=@imagecreatefromwebp($reference);if(!$src)throw new DomainException('تصویر مرجع خوانده نشد.');
 $im=imagecreatetruecolor($w,$h);try{
  $hex=substr($plan['style']['color'],1);$r=hexdec(substr($hex,0,2));$g=hexdec(substr($hex,2,2));$b=hexdec(substr($hex,4,2));
  for($y=0;$y<$h;$y++){$t=$y/max(1,$h-1);$p=imagecolorallocate($im,(int)(14+$r*.12*$t),(int)(19+$g*.16*$t),(int)(22+$b*.12*$t));imageline($im,0,$y,$w,$y,$p);}
  if($background!==null){$bg=@imagecreatefromwebp($background);if(!$bg)throw new DomainException('پس‌زمینه خوانده نشد.');try{$bw=imagesx($bg);$bh=imagesy($bg);$scale=max($w/$bw,$h/$bh);$cropW=(int)floor($w/$scale);$cropH=(int)floor($h/$scale);imagecopyresampled($im,$bg,0,0,(int)(($bw-$cropW)/2),(int)(($bh-$cropH)/2),$w,$h,$cropW,$cropH);imagealphablending($im,true);$shade=imagecolorallocatealpha($im,7,10,12,72);imagefilledrectangle($im,0,0,$w-1,$h-1,$shade);}finally{imagedestroy($bg);}}
  $accent=imagecolorallocate($im,$r,$g,$b);$edge=imagecolorallocate($im,46,57,61);$card=imagecolorallocate($im,18,24,28);$shadow=imagecolorallocate($im,6,9,10);
  $margin=(int)(min($w,$h)*(.075+.012*($index-1)));$bar=(int)(min($w,$h)*.045);$maxW=$w-2*$margin-24;$maxH=$h-2*$margin-$bar-24;
  $sw=imagesx($src);$sh=imagesy($src);$scale=min($maxW/$sw,$maxH/$sh);$dw=max(1,(int)floor($sw*$scale));$dh=max(1,(int)floor($sh*$scale));$x=(int)(($w-$dw)/2);$y=(int)(($h-$dh+$bar)/2);
  imagefilledrectangle($im,$x-10+7,$y-$bar-5+9,$x+$dw+10+7,$y+$dh+10+9,$shadow);
  imagefilledrectangle($im,$x-12,$y-$bar-8,$x+$dw+12,$y+$dh+12,$edge);imagefilledrectangle($im,$x-10,$y-$bar-6,$x+$dw+10,$y+$dh+10,$card);
  for($k=0;$k<3;$k++)imagefilledellipse($im,$x+8+$k*18,$y-(int)($bar/2),9,9,$k===0?$accent:$edge);
  imagefilledrectangle($im,$x-10,$y-$bar-6,$x+$dw+10,$y-$bar-4,$accent);
  imagecopyresampled($im,$src,$x,$y,0,0,$dw,$dh,$sw,$sh);
  // Actual input raster is fit without crop, never AI-generated UI. No external send.
  ob_start();imagepng($im);$raw=ob_get_clean();if(!is_string($raw)||strlen($raw)>NW_H7_IMAGE_MAX)throw new DomainException('خروجی قاب نامعتبر.');return $raw;
 }finally{imagedestroy($im);imagedestroy($src);}
}
function nw_h10_dhash(string $path):string{
 $im=@imagecreatefromwebp($path);if(!$im)throw new DomainException('تصویر بازخوانی نشد.');$sm=imagecreatetruecolor(9,8);imagecopyresampled($sm,$im,0,0,0,0,9,8,imagesx($im),imagesy($im));$bits='';
 for($y=0;$y<8;$y++)for($x=0;$x<8;$x++){$a=imagecolorat($sm,$x,$y);$b=imagecolorat($sm,$x+1,$y);$lum=fn($v)=>299*(($v>>16)&255)+587*(($v>>8)&255)+114*($v&255);$bits.=$lum($a)>$lum($b)?'1':'0';}imagedestroy($sm);imagedestroy($im);return $bits;
}
function nw_h10_duplicate(int $uid,string $item,array $im,string $dh):string{
 if(one('SELECT id FROM nwcm_media WHERE sha256=? LIMIT 1',[$im['sha']]))return 'duplicate_exact';
 foreach(nw_h7_state($uid,true)['records'] as $r)if($r['id']!==$item&&$r['sha']===$im['sha']&&in_array($r['status'],['preview','saved'],true))return 'duplicate_exact';
 foreach(nw_h10_list($uid,'plans') as $p)foreach($p['items'] as $r)if($r['id']!==$item&&in_array($r['status'],['preview','saved'],true)&&is_string($r['dhash'])&&strlen($r['dhash'])===64){if($r['sha']===$im['sha'])return 'duplicate_exact';{$d=0;for($k=0;$k<64;$k++)if($dh[$k]!==$r['dhash'][$k])$d++;if($d<=6)return 'near_duplicate';}}
 return '';
}
function nw_h10_find(array $plans,string $planId,string $itemId):array{
 $i=array_search(nw_h7_id($planId),array_column($plans,'id'),true);if($i===false)throw new DomainException('طرح پیدا نشد.');
 $k=array_search(nw_h7_id($itemId),array_column($plans[$i]['items'],'id'),true);if($k===false)throw new DomainException('آیتم طرح پیدا نشد.');return [$i,$k];
}
function nw_h10_execute(array $u,string $planId,string $itemId,string $consent,?callable $fixture=null):array{
 nw_h7_need($u);$uid=num($u['id']);
 $reservation=tx(function()use($u,$uid,$planId,$itemId,$consent){
  nw_h7_lock($u);$plans=nw_h10_list($uid,'plans');[$i,$k]=nw_h10_find($plans,$planId,$itemId);$p=$plans[$i];$item=$p['items'][$k];
  $local=$p['mode']==='frame';if($consent!==($local?'H10_LOCAL_FRAME':'H10_PAID_IMAGE'))throw new DomainException('تأیید آگاهانه این آیتم لازم است.');
  if($item['status']!=='planned')return ['send'=>false,'item'=>$item]; // No repeated request for same item, including unknown costs.
  $now=nw_h10_target($p['target']['kind'],$p['target']['id']);if(!hash_equals($p['target']['sha'],$now['sha']))throw new DomainException('عنوان یا موضوع تغییر کرده است. یک طرح جدید ثبت کنید.');
  $refMeta=$item['reference']??$p['reference'];$ref=$refMeta?nw_h10_ref($refMeta['id'],$refMeta['sha']):null;$bg=$p['background']?nw_h10_ref($p['background']['id'],$p['background']['sha']):null;
  $c=nw_h7_config($uid,true);$key=null;$route=null;$body=null;
  if(!$local){
   $route=nw_h10_route($p['provider'],$p['model'],$p['mode']);$cred=$p['provider']==='avalai'?nw_h10_aval($uid):$c;
   if(!$cred['active'])throw new DomainException('پروفایل تصویر این ارائه‌دهنده فعال نیست.');
   $key=$p['provider']==='avalai'?nw_h10_key($cred,$uid):nw_h7_read_key($cred,$uid);
   $body=nw_h7_payload(nw_h10_prompt($p,$item['index']),$p['size'],$p['quality']);$body['model']=$p['model'];
   if(str_contains($body['prompt'],$key))throw new DomainException('کلید نباید در پرامپت باشد.');
  }
  $s=nw_h7_clean_locked($uid,nw_h7_state($uid,true));if(!$local&&$s['attempts']>=$c['limit'])throw new DomainException('سقف روزانه تلاش تصویر پر است.');
  $pending=0;foreach($s['records'] as $r){if($r['id']===$itemId)throw new DomainException('آیتم قبلاً ثبت شده.');if($r['status']==='reserved')throw new DomainException('درخواست دیگری در جریان است.');if($r['status']==='preview')$pending++;}
  if($pending>=5)throw new DomainException('ابتدا پیش‌نمایش‌های قبلی را ذخیره یا حذف کنید.');
  $r=['id'=>$itemId,'created'=>time(),'status'=>'reserved','size'=>$p['size'],'quality'=>$p['quality'],'reason'=>'reserved','sha'=>null,'bytes'=>0,'usage'=>null,'rid'=>null,'model'=>null,'media_id'=>null];
  $s['records'][]=$r;if(!$local)$s['attempts']++;nw_h7_write_state($uid,$s);
  $plans[$i]['items'][$k]['status']='reserved';nw_h10_write($uid,'plans',$plans);audit($u,'image.studio.reserve',$itemId);
  return ['send'=>true,'plan'=>$p,'item'=>$item,'key'=>$key,'route'=>$route,'ref'=>$ref,'background'=>$bg,'body'=>$body,'profile_revision'=>$local?null:$cred['revision']];
 });
 if(!$reservation['send'])return $reservation['item'];
 $p=$reservation['plan'];$local=$p['mode']==='frame';$parsed=['bytes'=>null,'usage'=>null,'reason'=>'transport_error','model'=>null,'rid'=>null];$image=null;$dh=null;$path=nw_h7_path($uid,$itemId);
 try{
  if($reservation['ref'])$reservation['ref']=nw_h10_ref((int)$reservation['ref']['id'],$reservation['ref']['sha256']);
  if($local){if($reservation['background'])$reservation['background']=nw_h10_ref((int)$reservation['background']['id'],$reservation['background']['sha256']);$parsed['bytes']=nw_h10_frame($p,$reservation['item']['index'],$reservation['ref']['path'],$reservation['background']['path']??null);$parsed['reason']='local_frame_no_api';$parsed['model']='local-gd';}
  else{$r=$fixture?$fixture($reservation['body'],$reservation['key'],$reservation['route'],$reservation['ref']['path']??null):nw_h10_http($reservation['body'],$reservation['key'],$reservation['route'],$reservation['ref']['path']??null);$parsed=nw_h7_parse($reservation['body'],$r);}
 }catch(Throwable){/* no retry, no raw secret or provider JSON logged */}
 unset($reservation['key'],$r);
 if(is_string($parsed['bytes'])){
  try{$image=media_prepare_webp($parsed['bytes'],$path);$dh=nw_h10_dhash($path);}catch(Throwable){$parsed['reason']='image_storage_failed';if($image)nw_h7_remove_file($uid,$itemId,$image['sha']);$image=null;}
 }unset($parsed['bytes']);
 try{$result=tx(function()use($u,$uid,$planId,$itemId,$parsed,$image,$dh,$reservation){
  nw_h7_lock($u);$plans=nw_h10_list($uid,'plans');[$i,$k]=nw_h10_find($plans,$planId,$itemId);$s=nw_h7_state($uid,true);$idx=array_search($itemId,array_column($s['records'],'id'),true);
  if($idx===false||$s['records'][$idx]['status']!=='reserved'||$plans[$i]['items'][$k]['status']!=='reserved')throw new DomainException('درخواست دیگر قابل تسویه نیست.');
  $p=$plans[$i];$allowed=true;try{$now=nw_h10_target($p['target']['kind'],$p['target']['id']);if(!hash_equals($now['sha'],$p['target']['sha']))$allowed=false;if($p['mode']!=='frame'){$prof=$p['provider']==='avalai'?nw_h10_aval($uid):nw_h7_config($uid,true);if(!$prof['active']||$prof['revision']!==$reservation['profile_revision'])$allowed=false;}}catch(Throwable){$allowed=false;}$r=$s['records'][$idx];$dup=$image?nw_h10_duplicate($uid,$itemId,$image,$dh):'';$r['status']=$allowed&&$image&&$dup!=='duplicate_exact'?'preview':'unknown';$r['reason']=!$allowed?'context_or_profile_changed':($dup?:$parsed['reason']);$r['usage']=$parsed['usage'];$r['rid']=$parsed['rid'];$r['model']=$parsed['model'];
  if($image){$r['sha']=$image['sha'];$r['bytes']=$image['bytes'];}
  $s['records'][$idx]=$r;nw_h7_write_state($uid,$s);$it=$plans[$i]['items'][$k];$it['status']=$r['status'];$it['reason']=$r['reason'];$it['sha']=$r['sha'];$it['dhash']=$dh;$plans[$i]['items'][$k]=$it;nw_h10_write($uid,'plans',$plans);audit($u,'image.studio.finish',$itemId.' '.$r['status']);return $r;
 });if($result['status']!=='preview'&&$image)nw_h7_remove_file($uid,$itemId,$image['sha']);return $result;}
 catch(Throwable $x){if($image)nw_h7_remove_file($uid,$itemId,$image['sha']);throw $x;}
}
function nw_h10_item_sync(int $uid,string $id,array $record):void{
 $plans=nw_h10_list($uid,'plans');foreach($plans as $i=>$p)foreach($p['items'] as $k=>$it)if($it['id']===$id){
  $plans[$i]['items'][$k]['status']=$record['status'];$plans[$i]['items'][$k]['media_id']=$record['media_id'];$plans[$i]['items'][$k]['reason']=$record['reason'];nw_h10_write($uid,'plans',$plans);return;
 }
}
function nw_h10_delete_plan(array $u,string $id,string $consent):void{
 need($u,'owner');if($consent!=='H10_DELETE_PLAN')throw new DomainException('تأیید حذف سابقه لازم است.');
 tx(function()use($u,$id){$uid=nw_h7_owner_lock($u);$plans=nw_h10_list($uid,'plans');$i=array_search(nw_h7_id($id),array_column($plans,'id'),true);if($i===false)throw new DomainException('طرح پیدا نشد.');$records=nw_h7_clean_locked($uid,nw_h7_state($uid,true));foreach($plans[$i]['items'] as $it){$k=array_search($it['id'],array_column($records['records'],'id'),true);if($k!==false&&in_array($records['records'][$k]['status'],['reserved','preview'],true))throw new DomainException('ابتدا پیش‌نمایش یا درخواست در جریان را تسویه کنید.');}nw_h7_write_state($uid,$records);array_splice($plans,$i,1);nw_h10_write($uid,'plans',$plans);audit($u,'image.studio.history','deleted');});
}
function nw_h10_handle(array $u,string $action,?callable $fixture):never{
 switch($action){
 case 'e_image_studio_aval':case 'e_image_studio_forget':nw_h10_aval_save($u,num($_POST['studio_revision']??null,0),txt($_POST['studio_key']??'',512,false),($_POST['studio_active']??'')==='1',txt($_POST['studio_consent']??'',50),$action==='e_image_studio_aval'?'save':'forget');flash('تنظیم ارائه‌دهنده تصویر ذخیره شد.');break;
 case 'e_image_studio_upload':$id=nw_h10_upload($u);flash('مرجع خصوصی در کتابخانه ثبت شد؛ شناسه رسانه: '.$id);break;
 case 'e_image_studio_style':nw_h10_style($u,txt($_POST['studio_name']??'',70),txt($_POST['studio_instructions']??'',500),txt($_POST['studio_color']??'',7));flash('سبک برند ذخیره شد.');break;
 case 'e_image_studio_plan':nw_h10_plan($u,$_POST);flash('طرح خصوصی ثبت شد؛ هیچ API فراخوانی نشد.');break;
 case 'e_image_studio_run':$r=nw_h10_execute($u,nw_h7_id($_POST['studio_plan']??null),nw_h7_id($_POST['studio_item']??null),txt($_POST['studio_consent']??'',50),$fixture);flash('نتیجه آیتم: '.$r['status'].' · '.$r['reason']);break;
 case 'e_image_studio_delete':nw_h10_delete_plan($u,nw_h7_id($_POST['studio_plan']??null),txt($_POST['studio_consent']??'',50));flash('سابقه طرح حذف شد؛ رسانه‌ها و محتوای سایت تغییر نکردند.');break;
 default:throw new DomainException('عملیات استودیو نامعتبر.');}
 qs('?admin=ai#h10-image-studio');
}
function nw_h10_view(array $u):void{
 nw_h7_need($u);$uid=num($u['id']);$styles=nw_h10_list($uid,'styles');$plans=nw_h10_list($uid,'plans');$av=nw_h10_aval($uid);$c=nw_h7_config($uid);$state=nw_h7_state($uid);$today=$state['day']===gmdate('Y-m-d')?$state['attempts']:0;
 echo '<section class="panel" id="h10-image-studio"><div class="panel-head"><div><span class="eyebrow">ASSET STUDIO / H10</span><h2>استودیو یکپارچه دارایی تصویری</h2><p class="muted">ساخت کاور و گالری برای محصول، مقاله یا برگه با سبک ثابت. پیش‌نمایش خصوصی؛ بدون جایگزینی خودکار گالری. هر آیتم درخواست مستقل با رضایت جدا.</p></div><span class="badge">'.e($today).' / '.e($c['limit']).' تلاش API امروز UTC</span></div>';
 echo '<details class="ai-profile"><summary>مرکز مدل‌ها و قابلیت‌ها</summary><p>متن: پروفایل مدیریت و بازدیدکننده بالاتر، جدا از کلید تصویر. تصویر: OpenAI و AvalAI، Flare و Sunburst؛ تولید و ویرایش مستند. صوت و ویدیو: مسیرهای مستند ارائه‌دهنده وجود دارند، اجرای آنها در این استودیو فعال نیست. مدل یا آدرس سفارشی پذیرفته نمی‌شود.</p><div class="table-wrap"><table><thead><tr><th>ارائه‌دهنده</th><th>مدل متن (پروفایل بالا)</th><th>تصویر</th><th>صوت/ویدیو</th></tr></thead><tbody>';
 foreach(nwcm_e_registry() as $name=>$reg)echo '<tr><td>'.e($name).'</td><td>'.e(implode(' · ',array_keys($reg['models']))).'</td><td>'.(isset(nw_h10_registry()[$name])?'Flare / Sunburst':'فعال نیست').'</td><td>'.(in_array($name,['openai','avalai'],true)?'مستند؛ اجرای H10-A غیرفعال':'فعال نیست').'</td></tr>';echo '</tbody></table></div><p><a href="https://developers.openai.com/api/docs/guides/image-generation" rel="noopener noreferrer" target="_blank">مستندات OpenAI</a> · <a href="https://docs.avalai.ir/fa/api-reference/images" rel="noopener noreferrer" target="_blank">مستندات AvalAI</a></p><p class="muted">کلید OpenAI و سقف مشترک ۱ تا ۱۰ از بخش H7 پایین‌تر. کلید AvalAI مستقل و رمزگذاری‌شده. هزینه قطعی از ارائه‌دهنده؛ سقف تلاش پولی نیست. دسترسی مدل با حساب/هاست مشتری باید بررسی شود.</p>';
 form_open('?admin=ai');hidden('studio_revision',$av['revision']);input('studio_key','کلید اختصاصی تصویر AvalAI (خالی = حفظ کلید قبلی)','','password','maxlength="512" autocomplete="new-password"');echo '<label class="check"><input type="checkbox" name="studio_active" value="1" '.($av['active']?'checked':'').'> مجاز برای ارسال تصویر</label><label class="check"><input type="checkbox" name="studio_consent" value="H10_PROVIDER" required> هزینه و سیاست داده را می‌پذیرم.</label>';button('e_image_studio_aval','ذخیره پروفایل AvalAI','primary');echo '<button type="button" class="button" data-nwca-image-models="avalai">فهرست مدل‌های تصویر کلید AvalAI</button><p role="status" data-nwca-model-status></p></form>';
 if($av['encrypted']!==null){form_open('?admin=ai');hidden('studio_revision',$av['revision']);echo '<label class="check"><input type="checkbox" name="studio_consent" value="H10_PROVIDER" required> حذف کلید مستقل AvalAI را تأیید می‌کنم.</label>';button('e_image_studio_forget','حذف کلید AvalAI','danger');echo '</form>';}echo '</details>';
 echo '<details class="ai-profile"><summary>۱ · سبک ثابت برند ('.count($styles).'/۸)</summary><p class="muted">نام تکراری همان سبک را به‌روز می‌کند؛ طرح‌های قبلی نسخه سبک خود را حفظ می‌کنند. فقط متن غیرحساس؛ رنگ برای قاب محلی نیز استفاده می‌شود.</p>';form_open('?admin=ai');echo '<div class="fields">';input('studio_name','نام سبک','','text','required maxlength="70"');input('studio_color','رنگ اصلی','#a7eac8','color','required');echo '</div>';textarea('studio_instructions','راهنمای ثابت طراحی','','rows="3" maxlength="500" required');button('e_image_studio_style','ذخیره سبک','primary');echo '</form><ul>';foreach($styles as $s)echo '<li>'.e($s['name']).' · '.e($s['color']).' · '.e($s['instructions']).'</li>';echo '</ul></details>';
 echo '<details class="ai-profile"><summary>۲ · مرجع اختیاری یا اسکرین‌شات واقعی</summary><p class="muted">PNG/JPEG/WebP حداکثر ۴ مگابایت و ۶ مگاپیکسل. مرجع در کتابخانه رسانه خصوصی ثبت می‌شود و شناسه می‌گیرد؛ هیچ ارسال خارجی در این مرحله نیست. از داده شخصی، کلیدها و تصویر محرمانه خودداری کنید.</p>';form_open('?admin=ai','enctype="multipart/form-data"');echo '<label>فایل مرجع<input type="file" name="studio_reference" accept="image/png,image/jpeg,image/webp" required></label><label class="check"><input type="checkbox" name="studio_consent" value="H10_LOCAL_UPLOAD" required> ذخیره محلی خصوصی را تأیید می‌کنم.</label>';button('e_image_studio_upload','ثبت مرجع محلی');echo '</form><p><a href="?admin=media">کتابخانه رسانه و شناسه رسانه</a></p></details>';
 echo '<h3>۳ · برنامه ساخت تصویر ('.count($plans).'/۲۰ طرح)</h3>';
 if(!$styles)echo '<p class="muted">ابتدا یک سبک نام‌دار ذخیره کنید.</p>';else{
  form_open('?admin=ai');$targets=['manual'=>'انتخاب دستی شناسه قدیمی‌تر'];
  if(nwcm_b_ready())foreach(rows("SELECT id,title,status FROM nwcm_b_products WHERE status IN ('draft','published') ORDER BY id DESC LIMIT 20") as $r)$targets['product:'.$r['id']]='محصول #'.$r['id'].' · '.$r['title'].' ('.$r['status'].')';
  foreach(rows('SELECT id,kind,slug,draft_json FROM nwcm_content ORDER BY id DESC LIMIT 20') as $r){try{h12_trash_guard($r);$doc=content_doc(obj($r['draft_json']));$targets[$r['kind'].':'.$r['id']]=($r['kind']==='page'?'برگه':'مقاله').' #'.$r['id'].' · '.$doc['title'];}catch(Throwable){}}
  $selected=count($targets)>1?array_keys($targets)[1]:'manual';$deep=$_GET['studio_product']??null;if(is_string($deep)&&preg_match('/\A[1-9][0-9]{0,18}\z/D',$deep)&&nwcm_b_ready()){$r=one("SELECT id,title,status FROM nwcm_b_products WHERE id=? AND status IN ('draft','published')",[$deep]);if($r){$selected='product:'.$r['id'];$targets[$selected]='محصول #'.$r['id'].' · '.$r['title'].' ('.$r['status'].')';}}$pre=$_GET['published_product']??null;if(is_string($pre)&&preg_match('/\A[a-z0-9][a-z0-9-]{0,79}\z/D',$pre)&&nwcm_b_ready()){$r=one("SELECT id,title,status FROM nwcm_b_products WHERE slug=? AND status='published'",[$pre]);if($r){$selected='product:'.$r['id'];$targets[$selected]='محصول #'.$r['id'].' · '.$r['title'];}}select_field('studio_target_key','انتخاب محصول، مقاله یا برگه',$targets,$selected);echo '<details><summary>هدف قدیمی‌تر (شناسه دستی)</summary><div class="fields">';select_field('studio_kind','نوع هدف',['product'=>'محصول','post'=>'مقاله','page'=>'برگه'],'product');input('studio_target','شناسه عددی هدف','','number','min="1"');echo '</div></details><div class="fields">';select_field('studio_purpose','نوع دارایی',['cover'=>'کاور (۱ تصویر)','gallery'=>'گالری محصول (۱ تا ۶)'],'cover');input('studio_count','تعداد آیتم',1,'number','min="1" max="6" required');select_field('studio_style','سبک برند',array_combine(array_column($styles,'name'),array_column($styles,'name')),$styles[0]['name']);select_field('studio_mode','روش',['generate'=>'تولید از متن (API)','edit'=>'ویرایش مرجع سبک (API)','frame'=>'قاب واقعی اسکرین‌شات (محلی، رایگان)'],'generate');select_field('studio_provider','ارائه‌دهنده تصویر',['openai'=>'OpenAI','avalai'=>'AvalAI'],'openai');select_field('studio_model','مدل تصویر',['gpt-image-2.6-flare'=>'GPT Image 2.6 Flare','gpt-image-2.6-sunburst'=>'GPT Image 2.6 Sunburst'],'gpt-image-2.6-flare');select_field('studio_size','ابعاد',['1024x1024'=>'مربع','1536x1024'=>'افقی','1024x1536'=>'عمودی'],'1536x1024');select_field('studio_quality','کیفیت API',['low'=>'اقتصادی','medium'=>'متوسط'],'low');input('studio_ref','شناسه مرجع تکی (صفر = بدون مرجع)',0,'number','min="0" required');input('studio_refs','شناسه‌های جدا برای چند قاب (با ویرگول)','','text','maxlength="150" placeholder="مثال: 21, 22, 23"');input('studio_background','شناسه تصویر پس‌زمینه اختیاری برای قاب محلی',0,'number','min="0" required');echo '</div>';textarea('studio_brief','راهنمای ویژه این محتوا','','rows="3" maxlength="450"');echo '<p class="muted">ثبت طرح فقط محلی است. برای قاب، مدل/کیفیت API نادیده گرفته می‌شوند. پس از ثبت، متن دقیق هر آیتم نمایش داده می‌شود و اجرای جدا لازم است.</p>';button('e_image_studio_plan','ثبت طرح خصوصی','primary');echo '</form>';}
 echo '<h3>۴ · سابقه، پیش‌نمایش و تأیید انتخابی</h3><p class="muted">تکرار دقیق هش مسدود می‌شود؛ شباهت تقریبی dHash فقط هشدار است، خطا دارد و جای بررسی انسان نیست. نتیجه را برای خوانایی، مفهوم، عدم وجود اطلاعات حساس و عدم نمایش رابط ساختگی بررسی کنید. تأیید هر تصویر در همین آیتم، فقط ثبت در رسانه، سپس انتخاب و انتشار دستی.</p>';
 foreach(array_reverse($plans) as $p){echo '<details class="panel"><summary>'.e($p['target']['title']).' · '.e($p['purpose']).' · '.e(count($p['items'])).' آیتم · '.e($p['style']['name']).'</summary><p class="muted">'.e($p['target']['kind']).' #'.e($p['target']['id']).' · '.e($p['provider'].' / '.$p['model']).' · '.e($p['size']).' · '.e(gmdate('Y-m-d H:i',$p['created'])).' UTC</p><p><a class="button" href="?admin='.($p['target']['kind']==='product'?'commerce-products':($p['target']['kind']==='post'?'posts':'pages')).'&amp;edit='.e($p['target']['id']).'">رفتن به ویرایش هدف برای انتخاب رسانه</a></p>';
 if($p['reference'])echo '<p>مرجع رسانه #'.e($p['reference']['id']).' · '.($p['mode']==='frame'?'هرگز به خارج ارسال نمی‌شود.':'فقط با تأیید هر آیتم به ارائه‌دهنده ارسال می‌شود.').'</p>';if($p['background'])echo '<p>پس‌زمینه تصویری #'.e($p['background']['id']).' · محلی، بدون ارسال خارجی</p>';echo '<div class="h7-image-results">';
 foreach($p['items'] as $it){$i=array_search($it['id'],array_column($state['records'],'id'),true);$r=$i!==false?$state['records'][$i]:null;$status=$r['status']??($it['status']==='preview'||$it['status']==='reserved'?'تاریخچه منقضی یا نامعلوم':$it['status']);$label=['planned'=>'آماده اجرا','preview'=>'آماده بررسی','saved'=>'پذیرفته و ثبت‌شده','discarded'=>'رد و حذف‌شده','expired'=>'منقضی','reserved'=>'در جریان','unknown'=>'ناموفق یا نامعلوم'][$status]??$status;echo '<article class="panel h7-image-result"><div class="panel-head"><strong>آیتم '.e($it['index']).'</strong><span class="badge">'.e($label).'</span></div>';if(!empty($it['reference']))echo '<p>مرجع اختصاصی #'.e($it['reference']['id']).' · فقط محلی</p>';echo '<p class="muted">'.e($r['reason']??$it['reason']).'</p>';
  if($it['status']==='planned'){
   if($p['mode']!=='frame')echo '<details><summary>متن دقیق ارسالی برای این تصویر</summary><p>'.e(nw_h10_prompt($p,$it['index'])).'</p></details>';
   form_open('?admin=ai');hidden('studio_plan',$p['id']);hidden('studio_item',$it['id']);echo '<label class="check"><input type="checkbox" name="studio_consent" value="'.($p['mode']==='frame'?'H10_LOCAL_FRAME':'H10_PAID_IMAGE').'" required> '.($p['mode']==='frame'?'ساخت قاب محلی از پیکسل‌های واقعی مرجع را تأیید می‌کنم.':'ارسال متن و در حالت ویرایش تصویر مرجع به ارائه‌دهنده و هزینه احتمالی یک درخواست را تأیید می‌کنم.').'</label>';button('e_image_studio_run','ساخت این آیتم','primary');echo '</form>';
  }elseif($status==='preview'&&$r&&time()-$r['created']<NW_H7_IMAGE_TTL){
   echo '<img loading="lazy" src="?h7_image='.e($it['id']).'" alt="پیش‌نمایش خصوصی" width="220"><p><a class="button" target="_blank" rel="noopener" href="?h7_image='.e($it['id']).'">مشاهده تصویر در اندازه واقعی</a></p><p class="muted">مصرف گزارش‌شده: '.($p['mode']==='frame'?'بدون API':e($r['usage']['total_tokens']??'نامعلوم').' توکن کل').' · '.e($r['reason']).'</p>';
   if($r['reason']==='near_duplicate')echo '<p class="notice">هشدار: تصویر از نظر هش تقریبی شبیه نتیجه قبلی است. پیش از پذیرش مقایسه کنید.</p>';
   form_open('?admin=ai');hidden('image_id',$r['id']);input('image_alt','متن جایگزین (اختیاری)','','text','maxlength="250"');echo '<label class="check"><input type="checkbox" name="visual_review" value="H10_VISUAL_OK" required> خوانایی، مفهوم، نبود اطلاعات حساس و عدم تکرار ناخواسته را بررسی کردم.</label><label class="check"><input type="checkbox" name="image_consent" value="H7_IMAGE_SAVE" required> ثبت این تصویر در رسانه خصوصی را تأیید می‌کنم.</label>';button('e_image_save','پذیرش و ثبت این تصویر','primary');echo '</form>';
   form_open('?admin=ai');hidden('image_id',$r['id']);echo '<label class="check"><input type="checkbox" name="image_consent" value="H7_IMAGE_DISCARD" required> حذف همین پیش‌نمایش را تأیید می‌کنم.</label>';button('e_image_discard','رد این تصویر','danger');echo '</form>';
  }
  if($it['media_id'])echo '<p>رسانه ثبت‌شده #'.e($it['media_id']).' · انتخاب و انتشار دستی در ادیتور مقصد.</p><a class="button" href="?media='.e($it['media_id']).'" target="_blank" rel="noopener">بازکردن رسانه</a>';echo '</article>';
 }echo '</div>';form_open('?admin=ai');hidden('studio_plan',$p['id']);echo '<label class="check"><input type="checkbox" name="studio_consent" value="H10_DELETE_PLAN" required> حذف فقط سابقه این طرح، بدون حذف رسانه‌ها را تأیید می‌کنم.</label>';button('e_image_studio_delete','حذف سابقه طرح','danger');echo '</form></details>';}
 echo '</section>';
}

function nw_h10_is_studio(int $uid,string $id):bool{foreach(nw_h10_list($uid,'plans') as $p)foreach($p['items'] as $it)if($it['id']===$id)return true;return false;}
function nw_h10_cleanup_view(array $u):void{
 need($u,'owner');$av=nw_h10_aval(num($u['id']));if($av['encrypted']===null)return;
 echo '<section class="panel"><h2>کلید محلی استودیو تصویر (قابلیت خاموش)</h2>';form_open('?admin=ai');hidden('studio_revision',$av['revision']);echo '<label class="check"><input type="checkbox" name="studio_consent" value="H10_PROVIDER" required> حذف کلید مستقل AvalAI را تأیید می‌کنم.</label>';button('e_image_studio_forget','حذف کلید AvalAI','danger');echo '</form></section>';
}
