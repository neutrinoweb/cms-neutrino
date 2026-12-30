<?php
declare(strict_types=1);
// Optional bounded support workspace. Encrypted JSON settings; no filesystem upload or schema migration.
const NWSUP_INDEX='h10_support_index';
const NWSUP_RATE='h10_support_rate';
const NWSUP_MAX=100;
const NWSUP_TICKET_LIMIT=2097152;
const NWSUP_TOTAL_LIMIT=8388608;
const NWSUP_FILE_LIMIT=1048576;
function nw_support_active():bool{return nwcm_b_ready()&&nwcm_d_capability_enabled('support-tickets');}
function nw_support_registry(array $cfg):void{echo '<div class="panel"><h3>'.e($cfg['label']).'</h3><p>پشتیبانی خصوصی مشتریان با پیام و پیوست محدود؛ داده پس از غیرفعال‌سازی محفوظ است.</p><a class="button" href="?admin=support">باز کردن پشتیبانی</a></div>';}
function nw_support_storage_ready():void{
 $p=db();if($p->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'&&(int)$p->query('SELECT @@max_allowed_packet')->fetchColumn()<4*1024*1024)throw new DomainException('سقف packet دیتابیس کمتر از ۴MiB است؛ پشتیبانی فایل آماده نیست.');
}
function nw_support_prepare(array $u,string $id):void{need($u,'owner');if($id!=='nw-support-tickets'||!nwcm_b_ready())throw new DomainException('ابتدا حساب مشتری نصب شود.');nw_support_storage_ready();}
function nw_support_id(mixed $v):string{if(!is_string($v)||!preg_match('/\A[a-f0-9]{32}\z/D',$v))throw new DomainException('شناسه پشتیبانی نامعتبر.');return $v;}
function nw_support_key(string $id):string{return 'h10_ticket_'.nw_support_id($id);}
function nw_support_lock_site():void{if(!one("SELECT key_name FROM nwcm_settings WHERE key_name='base_url' FOR UPDATE"))throw new DomainException('تنظیمات نصب آماده نیست.');}
function nw_support_actor(?array $u,?array $c,string $role,bool $lock=false):array{
 if(!nw_support_active()){http_response_code(404);throw new DomainException('افزونه پشتیبانی فعال نیست.');}
 if($role==='owner'){need($u,'owner');$r=one("SELECT id,role,status FROM nwcm_users WHERE id=? AND role='owner' AND status='active'".($lock?' FOR UPDATE':''),[(int)$u['id']]);}
 elseif($role==='customer'){nwcm_b_need_customer($c);$r=one("SELECT id,status FROM nwcm_customers WHERE id=? AND status='active'".($lock?' FOR UPDATE':''),[(int)$c['id']]);}
 else throw new DomainException('نقش نامعتبر.');
 if(!$r){http_response_code(403);throw new DomainException('حساب فعال لازم است.');}
 return ['role'=>$role,'id'=>(int)$r['id']];
}
function nw_support_cipher(string $plain,string $aad):string{return base64_encode(nwcm_e_encrypt($plain,'h10-support|'.$aad));}
function nw_support_plain(string $blob,string $aad):string{
 if(strlen($blob)>NWSUP_TICKET_LIMIT)throw new DomainException('ذخیره پشتیبانی خارج از سقف.');
 $raw=base64_decode($blob,true);if($raw===false||strlen($raw)<29)throw new DomainException('داده پشتیبانی نامعتبر.');
 return nwcm_e_decrypt($raw,'h10-support|'.$aad);
}
function nw_support_index():array{
 $idx=setting(NWSUP_INDEX,[]);if(!is_array($idx)||count($idx)>NWSUP_MAX)throw new DomainException('فهرست پشتیبانی نامعتبر.');
 $sum=0;foreach($idx as $id=>$r){nw_support_id($id);if(!is_array($r)||array_keys($r)!==['customer','title','status','revision','created','updated','messages','size','order']||!is_int($r['customer'])||$r['customer']<1||!is_string($r['title'])||strlen($r['title'])>800||!in_array($r['status'],['open','closed'],true)||!is_int($r['revision'])||$r['revision']<1||!is_int($r['created'])||!is_int($r['updated'])||!is_int($r['messages'])||$r['messages']<1||$r['messages']>20||!is_int($r['size'])||$r['size']<1||$r['size']>NWSUP_TICKET_LIMIT||($r['order']!==null&&(!is_int($r['order'])||$r['order']<1)))throw new DomainException('فهرست پشتیبانی نامعتبر.');
 $sum+=$r['size'];}if($sum>NWSUP_TOTAL_LIMIT)throw new DomainException('سقف داده پشتیبانی.');return $idx;
}
function nw_support_meta(array $idx,string $id,array $a):array{
 $r=$idx[nw_support_id($id)]??null;if(!$r||($a['role']==='customer'&&$r['customer']!==$a['id'])){http_response_code(404);throw new DomainException('تیکت در دسترس نیست.');}return $r;
}
function nw_support_doc(string $id,array $r):array{
 $blob=setting(nw_support_key($id),null);
 if(!is_string($blob)||strlen($blob)!==$r['size'])throw new DomainException('داده پشتیبانی نامعتبر.');
 $d=obj(nw_support_plain($blob,$id.'|'.$r['customer']));
 if(array_keys($d)!==['messages']||!is_array($d['messages'])||!array_is_list($d['messages'])||count($d['messages'])!==$r['messages'])throw new DomainException('گفتگوی پشتیبانی نامعتبر.');
 $seen=[];foreach($d['messages'] as $m){if(!is_array($m)||array_keys($m)!==['id','role','text','time','attachment']||!in_array($m['role'],['owner','customer'],true)||!is_string($m['text'])||mb_strlen($m['text'])>2000||!is_int($m['time']))throw new DomainException('پیام نامعتبر.');$mid=nw_support_id($m['id']);if(isset($seen[$mid]))throw new DomainException('پیام تکراری.');$seen[$mid]=true;
 if($m['attachment']!==null){$f=$m['attachment'];if(!is_array($f)||array_keys($f)!==['id','name','type','size','sha','bytes','removed']||!is_string($f['name'])||!in_array($f['type'],['webp','txt'],true)||!is_int($f['size'])||$f['size']<1||$f['size']>NWSUP_FILE_LIMIT||!is_string($f['sha'])||!preg_match('/\A[a-f0-9]{64}\z/D',$f['sha'])||!is_bool($f['removed'])||($f['removed']&&$f['bytes']!==null)||(!$f['removed']&&!is_string($f['bytes'])))throw new DomainException('پیوست نامعتبر.');nw_support_id($f['id']);}}
 return $d;
}
function nw_support_file_name(mixed $name):string{
 if(!is_string($name)||mb_strlen($name)>100||strlen($name)>300||!preg_match('//u',$name)||$name===''||str_starts_with($name,'.')||preg_match('~[\\\\/<>\x00-\x1f\x7f]~u',$name))throw new DomainException('نام پیوست نامعتبر.');return $name;
}
function nw_support_prepare_file(string $name,string $bytes):array{
 nw_support_file_name($name);$n=strlen($bytes);if($n<1||$n>NWSUP_FILE_LIMIT)throw new DomainException('حداکثر حجم پیوست ۱MiB.');
 $ext=strtolower((string)pathinfo($name,PATHINFO_EXTENSION));$mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
 if($ext==='txt'){
  if($mime!=='text/plain'||!preg_match('//u',$bytes)||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$bytes)||preg_match('~<\?(?:php|=)|<script\b|<html\b|^#!~i',$bytes))throw new DomainException('فقط متن ساده UTF-8 بدون کد اجرایی پذیرفته می‌شود.');$type='txt';
 }else{
  $types=['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp'];
  if(!isset($types[$ext])||$mime!==$types[$ext])throw new DomainException('فقط PNG/JPEG/WebP یا TXT معتبر.');
  $size=@getimagesizefromstring($bytes);if(!is_array($size)||$size[0]<1||$size[1]<1||$size[0]>3000||$size[1]>3000||$size[0]*$size[1]>4000000)throw new DomainException('تصویر پیوست حداکثر ۴ مگاپیکسل و عرض/ارتفاع ۳۰۰۰.');
  $im=@imagecreatefromstring($bytes);if(!$im)throw new DomainException('تصویر معتبر نیست.');
  ob_start();try{$ok=imagewebp($im,null,82);$out=ob_get_clean();}catch(Throwable $x){ob_end_clean();throw $x;}finally{imagedestroy($im);}
  if(!$ok||!is_string($out)||strlen($out)<1||strlen($out)>NWSUP_FILE_LIMIT||(new finfo(FILEINFO_MIME_TYPE))->buffer($out)!=='image/webp')throw new DomainException('خروجی ایمن تصویر بیش از سقف یا نامعتبر.');$bytes=$out;$type='webp';
 }
 return ['id'=>bin2hex(random_bytes(16)),'name'=>$name,'type'=>$type,'size'=>strlen($bytes),'sha'=>hash('sha256',$bytes),'bytes'=>base64_encode($bytes),'removed'=>false];
}
function nw_support_upload():?array{
 $f=$_FILES['support_file']??null;if($f===null||($f['error']??null)===UPLOAD_ERR_NO_FILE)return null;
 $tmp=upload_tmp('support_file',NWSUP_FILE_LIMIT);$name=nw_support_file_name($f['name']??null);if(isset($f['full_path'])&&$f['full_path']!==$name)throw new DomainException('مسیر پیوست نامعتبر.');
 $bytes=file_get_contents($tmp,false,null,0,NWSUP_FILE_LIMIT+1);if(!is_string($bytes))throw new DomainException('پیوست خوانده نشد.');return nw_support_prepare_file($name,$bytes);
}
function nw_support_rate(array $a,bool $create):void{
 $day=gmdate('Y-m-d');$s=setting(NWSUP_RATE,['day'=>$day,'actors'=>[]]);if(!is_array($s)||($s['day']??null)!==$day)$s=['day'=>$day,'actors'=>[]];
 if(!is_array($s['actors']??null)||count($s['actors'])>120)throw new DomainException('سقف درخواست پشتیبانی.');
 $k=$a['role'].':'.$a['id'];$r=$s['actors'][$k]??['create'=>0,'messages'=>0];
 if((!isset($s['actors'][$k])&&count($s['actors'])>=120)||($a['role']==='customer'&&($r['messages']>=20||($create&&$r['create']>=5)))||($a['role']==='owner'&&$r['messages']>=100)){http_response_code(429);throw new DomainException('سقف روزانه پشتیبانی رسیده است.');}
 $r['messages']++;if($create)$r['create']++;$s['actors'][$k]=$r;set_setting(NWSUP_RATE,$s);
}
function nw_support_save_doc(array &$idx,string $id,array &$r,array $d):void{
 $blob=nw_support_cipher(j($d),$id.'|'.$r['customer']);$size=strlen($blob);$used=array_sum(array_column($idx,'size'))-($idx[$id]['size']??0);
 if($size>NWSUP_TICKET_LIMIT||$used+$size>NWSUP_TOTAL_LIMIT)throw new DomainException('سقف ذخیره تیکت یا کل پشتیبانی رسیده؛ پیوست قبلی را با تأیید حذف کنید یا از مالک کمک بگیرید.');
 $r['size']=$size;$r['messages']=count($d['messages']);$r['updated']=time();$idx[$id]=$r;set_setting(nw_support_key($id),$blob);set_setting(NWSUP_INDEX,$idx);
}
function nw_support_message(array $a,string $text,?array $file):array{return ['id'=>bin2hex(random_bytes(16)),'role'=>$a['role'],'text'=>$text,'time'=>time(),'attachment'=>$file];}
function nw_support_mutate(?array $u,?array $c,string $role,string $op,array $p,?array $file=null):string{
 // Extension lifecycle and all writers serialize through existing lock + DB site row, no new lock files.
 nw_support_actor($u,$c,$role);nw_support_storage_ready();
 return nwcm_d_lock(fn()=>tx(function()use($u,$c,$role,$op,$p,$file){
  nw_support_lock_site();$a=nw_support_actor($u,$c,$role,true);$idx=nw_support_index();
  if($op==='create'){
   if($a['role']!=='customer'||count($idx)>=NWSUP_MAX)throw new DomainException('سقف تیکت یا نقش نامعتبر.');
   $title=txt($p['title']??'',120);$text=txt($p['text']??'',2000);$order=null;
   if(($p['order']??'')!==''){$order=num($p['order']);if(!one('SELECT id FROM nwcm_orders WHERE id=? AND customer_id=?',[$order,$a['id']])){http_response_code(404);throw new DomainException('سفارش در دسترس نیست.');}}
   nw_support_rate($a,true);$id=bin2hex(random_bytes(16));if(isset($idx[$id])||setting(nw_support_key($id))!==null)throw new RuntimeException('Ticket ID collision.');
   $r=['customer'=>$a['id'],'title'=>nw_support_cipher($title,$id.'|title|'.$a['id']),'status'=>'open','revision'=>1,'created'=>time(),'updated'=>time(),'messages'=>1,'size'=>0,'order'=>$order];
   nw_support_save_doc($idx,$id,$r,['messages'=>[nw_support_message($a,$text,$file)]]);audit($role==='owner'?$u:null,'support.create',$id);return $id;
  }
  $id=nw_support_id($p['ticket']??null);$r=nw_support_meta($idx,$id,$a);
  if(num($p['revision']??null)!==$r['revision']){http_response_code(409);throw new DomainException('تیکت تغییر کرده است؛ بازخوانی کنید.');}
  if($op==='reply'){
   if($r['status']!=='open'||$r['messages']>=20)throw new DomainException('تیکت بسته است یا سقف ۲۰ پیام رسیده.');
   $text=txt($p['text']??'',2000);nw_support_rate($a,false);$d=nw_support_doc($id,$r);$d['messages'][]=nw_support_message($a,$text,$file);$r['revision']++;nw_support_save_doc($idx,$id,$r,$d);
  }elseif(in_array($op,['close','reopen'],true)){
   if(($p['confirm']??null)!=='SUPPORT_'.$op)throw new DomainException('تأیید وضعیت لازم است.');
   $next=$op==='close'?'closed':'open';if($r['status']!==$next){$r['status']=$next;$r['revision']++;$r['updated']=time();$idx[$id]=$r;set_setting(NWSUP_INDEX,$idx);}
  }elseif($op==='remove'){
   if(($p['confirm']??null)!=='SUPPORT_remove')throw new DomainException('تأیید حذف پیوست لازم است.');$aid=nw_support_id($p['attachment']??null);$d=nw_support_doc($id,$r);$found=false;
   foreach($d['messages'] as &$m)if($m['attachment']&&$m['attachment']['id']===$aid&&!$m['attachment']['removed']&&($role==='owner'||$m['role']==='customer')){$m['attachment']['bytes']=null;$m['attachment']['removed']=true;$found=true;break;}unset($m);
   if(!$found){http_response_code(404);throw new DomainException('پیوست در دسترس نیست.');}$r['revision']++;nw_support_save_doc($idx,$id,$r,$d);
  }elseif($op==='purge'){
   if($role!=='owner'||$r['status']!=='closed'||($p['confirm']??null)!=='SUPPORT_PURGE'||($p['purge_id']??null)!==$id)throw new DomainException('حذف کامل فقط مالک، تیکت بسته و تأیید شناسه دقیق.');
   query('DELETE FROM nwcm_settings WHERE key_name=?',[nw_support_key($id)]);unset($idx[$id]);set_setting(NWSUP_INDEX,$idx);audit($u,'support.purge',$id);return '';
  }else throw new DomainException('عملیات پشتیبانی نامعتبر.');
  audit($role==='owner'?$u:null,'support.'.$op,$id);return $id;
 }));
}
function nw_support_download(?array $u,?array $c,string $role,string $id,string $aid):never{
 $a=nw_support_actor($u,$c,$role);$idx=nw_support_index();$r=nw_support_meta($idx,$id,$a);$d=nw_support_doc($id,$r);
 foreach($d['messages'] as $m){$f=$m['attachment'];if($f&&$f['id']===$aid&&!$f['removed']){
  $raw=base64_decode($f['bytes'],true);if($raw===false||strlen($raw)!==$f['size']||!hash_equals($f['sha'],hash('sha256',$raw)))break;
  header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="ticket-'.$aid.'.'.$f['type'].'"');header('Content-Length: '.strlen($raw));header('Cache-Control: no-store');header('X-Robots-Tag: noindex, nofollow');if(($_SERVER['REQUEST_METHOD']??'GET')==='GET')echo $raw;exit;
 }}
 http_response_code(404);exit;
}
function nw_support_composer(string $path,string $action,?string $id=null,int $rev=0):void{
 form_open($path,'enctype="multipart/form-data" class="nw-support-composer" data-nw-support-form');if($id!==null){hidden('ticket',$id);hidden('revision',$rev);}
 echo '<div class="nw-support-input"><label class="nw-support-plus" title="افزودن پیوست"><span class="sr-only">افزودن پیوست</span><span aria-hidden="true">+</span><input type="file" name="support_file" accept=".png,.jpg,.jpeg,.webp,.txt" aria-label="افزودن پیوست"></label><textarea rows="1" name="text" maxlength="2000" required aria-label="پیام پشتیبانی" placeholder="پیام خود را بنویسید…"></textarea><button type="submit" class="nw-support-send" name="action" value="'.e($action).'" aria-label="ارسال پیام" title="ارسال پیام">←</button></div><div class="nw-support-file-status"><span>حداکثر یک پیوست PNG/JPEG/WebP/TXT، ۱MiB.</span><button type="button" class="button" data-nw-support-clear hidden>حذف انتخاب</button></div></form>';
}
function nw_support_view(?array $u,?array $c,string $role,?string $error=null):never{
 $a=nw_support_actor($u,$c,$role);$owner=$role==='owner';$base=$owner?'?admin=support':'?support=1';$idx=nw_support_index();$id=isset($_GET['ticket'])?nw_support_id($_GET['ticket']):null;if($id!==null){$r=nw_support_meta($idx,$id,$a);$d=nw_support_doc($id,$r);$title=nw_support_plain($r['title'],$id.'|title|'.$r['customer']);}
 if($owner)admin_shell($u,'support','پشتیبانی مشتریان',$error);else{nwcm_b_public_shell('پشتیبانی خصوصی',$c);notice($error);}
 echo '<section class="panel nw-support-panel"><div class="panel-head"><div><h2>'.($id?'گفتگوی پشتیبانی':'تیکت‌های پشتیبانی').'</h2><p class="muted">پیام و پیوست فقط برای مشتری این تیکت و مالک مجاز سایت. حداکثر ۱۰۰ تیکت، ۲۰ پیام/تیکت، ذخیره محدود رمزگذاری‌شده. فایل‌ها عمومی یا ارسال به AI نیستند.</p></div><a class="button" href="'.e($base).'">فهرست</a></div>';
 if($id!==null){
  echo '<h3>'.e($title).'</h3><p class="muted" dir="ltr">'.e($id).'</p>';
  if($r['order']!==null&&($order=one('SELECT order_no FROM nwcm_orders WHERE id=? AND customer_id=?',[$r['order'],$r['customer']])))echo '<p>سفارش: <a href="'.e($owner?'?admin=commerce-orders&id='.$r['order']:'?order='.$r['order']).'">'.e($order['order_no']).'</a></p>';
  echo '<div class="nw-support-log" role="log" aria-label="گفتگو">';foreach($d['messages'] as $m){echo '<article class="nw-support-msg '.($m['role']===$role?'mine':'').'"><small>'.e($m['role']==='owner'?'پشتیبانی':'مشتری').' · '.e(gmdate('Y-m-d H:i',$m['time'])).' UTC</small><p>'.nl2br(e($m['text']),false).'</p>';
   if($f=$m['attachment']){if($f['removed'])echo '<span class="muted">پیوست حذف شده است.</span>';else{echo '<a class="button" href="'.e('?support_download='.$id.'.'.$f['id'].'&support_role='.$role).'">دانلود '.e($f['name']).' ('.e(number_format($f['size']/1024,1)).' KiB)</a>';if($owner||$m['role']==='customer'){form_open($base.'&ticket='.$id,'class="nw-support-remove"');hidden('ticket',$id);hidden('revision',$r['revision']);hidden('attachment',$f['id']);echo '<label class="check"><input type="checkbox" name="confirm" value="SUPPORT_remove" required> حذف فایل</label>';button('support_remove','حذف پیوست');echo '</form>';}}}echo '</article>';}echo '</div>';
  if($r['status']==='open'&&$r['messages']<20)nw_support_composer($base.'&ticket='.$id,'support_reply',$id,$r['revision']);else echo '<p class="muted">پاسخ جدید در تیکت بسته یا تکمیل سقف پیام ممکن نیست.</p>';
  $op=$r['status']==='open'?'close':'reopen';form_open($base.'&ticket='.$id);hidden('ticket',$id);hidden('revision',$r['revision']);echo '<label class="check"><input type="checkbox" name="confirm" value="SUPPORT_'.e($op).'" required> تأیید تغییر وضعیت</label>';button('support_'.$op,$op==='close'?'بستن تیکت':'باز کردن تیکت');echo '</form>';
  if($owner&&$r['status']==='closed'){form_open($base.'&ticket='.$id);hidden('ticket',$id);hidden('revision',$r['revision']);echo '<details><summary>پاک‌سازی دائمی تیکت بسته</summary><p class="notice error">تمام پیام‌ها و پیوست‌های این تیکت از داده جاری حذف می‌شوند؛ بکاپ قبلی ممکن است باقی باشد. فقط پس از تهیه بکاپ و بررسی سیاست نگهداری.</p>';input('purge_id','شناسه دقیق تیکت','','text','required dir="ltr"');echo '<label class="check"><input type="checkbox" name="confirm" value="SUPPORT_PURGE" required> حذف دائمی را تأیید می‌کنم</label>';button('support_purge','حذف دائمی','danger');echo '</details></form>';}
 }else{
  if(!$owner){form_open($base,'enctype="multipart/form-data" class="nw-support-composer" data-nw-support-form');input('title','عنوان درخواست','','text','required maxlength="120"');$orders=[''=>'بدون سفارش'];foreach(rows('SELECT id,order_no FROM nwcm_orders WHERE customer_id=? ORDER BY id DESC LIMIT 20',[$a['id']]) as $o)$orders[$o['id']]=$o['order_no'];select_field('order','سفارش مرتبط (اختیاری)',$orders,'');echo '<div class="nw-support-input"><label class="nw-support-plus" title="افزودن پیوست"><span aria-hidden="true">+</span><input type="file" name="support_file" accept=".png,.jpg,.jpeg,.webp,.txt" aria-label="افزودن پیوست"></label><textarea rows="1" name="text" maxlength="2000" required aria-label="پیام پشتیبانی" placeholder="پیام خود را بنویسید…"></textarea><button type="submit" class="nw-support-send" name="action" value="support_create" aria-label="ثبت تیکت">←</button></div><div class="nw-support-file-status"><span>حداکثر یک پیوست PNG/JPEG/WebP/TXT، ۱MiB.</span><button type="button" class="button" data-nw-support-clear hidden>حذف انتخاب</button></div></form>';}
  uasort($idx,fn($x,$y)=>$y['updated']<=>$x['updated']);$count=0;
  if($owner)echo '<p>فضای ثبت‌شده: '.e(number_format(array_sum(array_column($idx,'size'))/1048576,2)).' / 8 MiB · '.e(count($idx)).' / 100 تیکت.</p>';
  foreach($idx as $tid=>$r){if(!$owner&&$r['customer']!==$a['id'])continue;$count++;$title=nw_support_plain($r['title'],$tid.'|title|'.$r['customer']);echo '<a class="list-row" href="'.e($base.'&ticket='.$tid).'"><span>'.e($title).' <small>'.e($r['messages']).' پیام</small></span><span class="badge">'.($r['status']==='open'?'باز':'بسته').'</span></a>';}
  if(!$count)echo '<p class="muted">تیکتی ثبت نشده است.</p>';
 }
 echo '</section><script src="assets/support-composer.js?v=h10" defer></script>';
 if($owner)admin_end();else nwcm_b_public_end();exit;
}
function nw_support_action(?array $u,?array $c,string $role,string $action):never{
 $op=substr($action,8);$a=nw_support_actor($u,$c,$role);
 $file=in_array($op,['create','reply'],true)?nw_support_upload():null;
 $id=nw_support_mutate($u,$c,$role,$op,$_POST,$file);flash('عملیات پشتیبانی ثبت شد.');$base=$role==='owner'?'?admin=support':'?support=1';qs($base.($id!==''?'&ticket='.$id:''));
}
