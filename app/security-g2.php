<?php
declare(strict_types=1);
/** Application-level safeguards and read-only security diagnostics. Not an edge WAF. */
const NW_G2_LOGIN_WINDOW=900;
const NW_G2_IP_LIMIT=30;
const NW_G2_PAIR_LIMIT=6;
function nw_g2_rate_state(int $attempts,bool $expired,int $limit):array{
 $n=$expired?0:max(0,$attempts);
 return ['admitted'=>$n<$limit,'first_block'=>$n===$limit,'next'=>$n<=$limit?$n+1:$n];
}
function nw_g2_security_event(string $kind,string $context):void{
 // No request values (email, password, IP, cookie, URL, headers or tokens) are accepted.
 $map=['security.login_failed'=>['credential_rejected'],'security.login_throttled'=>['ip_window','pair_window']];
 if(!isset($map[$kind])||!in_array($context,$map[$kind],true))return;
 try{audit(null,$kind,$context);}catch(Throwable){error_log('NW CMS security audit unavailable');}
}
function login_rate(string $email):void{
 // Preserve the existing two limits, lock IP before the account+IP pair. Commit only an admitted attempt or the
 // first blocked occurrence (sentinel) so repeated 429s cannot write unlimited log events per window.
 $blocked=tx(function()use($email){$states=[];foreach(login_bucket($email) as $i=>$b){
  $limit=$i===0?NW_G2_IP_LIMIT:NW_G2_PAIR_LIMIT;
  query('INSERT INTO nwcm_rate(bucket,attempts,until_at) VALUES(?,0,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE bucket=bucket',[$b]);
  $r=one('SELECT attempts,(until_at<=UTC_TIMESTAMP()) AS is_expired FROM nwcm_rate WHERE bucket=? FOR UPDATE',[$b]);
  if(!$r)throw new RuntimeException('Rate limiter unavailable');
  $plan=nw_g2_rate_state((int)$r['attempts'],(bool)$r['is_expired'],$limit);
  if(!$plan['admitted']){
   if($plan['first_block'])query('UPDATE nwcm_rate SET attempts=? WHERE bucket=?',[$plan['next'],$b]);
   return ['first'=>$plan['first_block'],'context'=>$i===0?'ip_window':'pair_window'];
  }
  $states[]=[$b,$plan['next']];
 }
 foreach($states as [$b,$next])query('UPDATE nwcm_rate SET attempts=?,until_at=IF(until_at<=UTC_TIMESTAMP(),DATE_ADD(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),until_at) WHERE bucket=?',[$next,$b]);
 return null;});
 if($blocked!==null){if($blocked['first'])nw_g2_security_event('security.login_throttled',$blocked['context']);http_response_code(429);header('Retry-After: '.NW_G2_LOGIN_WINDOW);throw new DomainException('تعداد تلاش زیاد است؛ بعداً دوباره امتحان کنید.');}
}
function nw_g2_path(string $p):string{
 $p=rtrim(str_replace('\\','/',$p),'/');return DIRECTORY_SEPARATOR==='\\'?strtolower($p):$p;
}
// Support a conventional public/ package and a shared-host public_html/ package.
function nw_g2_public_dir(string $root):?string{
 $candidates=[];foreach(['public','public_html'] as $name){$p=$root.'/'.$name;if(is_link($p))return null;if(is_dir($p))$candidates[]=$p;elseif(file_exists($p))return null;}
 return count($candidates)===1?$candidates[0]:null;
}
function nw_g2_docroot_exact(string $root,string $expected,?string $docroot):bool{
 if($expected===''||!$docroot||is_link($expected)||is_link($expected.'/index.php')||!is_file($expected.'/index.php'))return false;
 $base=realpath($root);$web=realpath($expected);$doc=realpath($docroot);
 if(!$base||!$web||!$doc||nw_g2_path($web)!==nw_g2_path($doc)||nw_g2_path(dirname($web))!==nw_g2_path($base))return false;
 // Reject leftover private/source directories in the web root and external/symlinked siblings.
 foreach(['app','private','database','bin','examples','tests'] as $name){
  $inside=$expected.'/'.$name;if(file_exists($inside)||is_link($inside))return false;
  $p=$root.'/'.$name;if(is_link($p))return false;
  if(!file_exists($p)){if(in_array($name,['app','private','database'],true))return false;continue;}
  $real=realpath($p);if(!$real||!is_dir($p)||nw_g2_path(dirname($real))!==nw_g2_path($base)||nw_g2_path($real)===nw_g2_path($web))return false;
 }
 return true;
}
function nw_g2_runtime_layout():bool{
 $doc=$_SERVER['DOCUMENT_ROOT']??null;
 return is_string($doc)&&nw_g2_docroot_exact(NW_ROOT,NW_PUBLIC,$doc)&&nw_g2_private_layout(realpath($doc)?:null,realpath(NW_PRIVATE)?:null,realpath(NW_PUBLIC)?:null,is_link(NW_PRIVATE));
}
function nw_g2_private_layout(?string $public,?string $private,?string $expected,bool $link):bool{
 if(!$public||!$private||!$expected||$link)return false;
 $pub=nw_g2_path($public);$priv=nw_g2_path($private);
 return $pub!==''&&$priv!==''&&$pub===nw_g2_path($expected)&&$priv!==$pub&&!str_starts_with($priv.'/',$pub.'/');
}
function nw_g2_headers_map(array $lines):array{
 $out=[];foreach($lines as $line){if(!is_string($line)||!str_contains($line,':'))continue;[$k,$v]=explode(':',$line,2);$out[strtolower(trim($k))]=trim($v);}
 return $out;
}
function nw_g2_header_checks(array $h,bool $https):array{
 $csp=$h['content-security-policy']??'';
 $directives=[];foreach(explode(';',$csp) as $p){$p=trim($p);if($p==='')continue;[$key,$value]=array_pad(preg_split('/\s+/',$p,2),2,'');if(isset($directives[$key])){$directives[$key]='duplicate';continue;}$directives[$key]=trim($value);}
 $cspOk=true;foreach(['default-src'=>"'self'",'script-src'=>"'self'",'object-src'=>"'none'",'base-uri'=>"'none'",'form-action'=>"'self'",'frame-ancestors'=>"'self'"] as $k=>$v)if(($directives[$k]??null)!==$v)$cspOk=false;
 return [
 ['سیاست اجرای محتوا (CSP)',$cspOk?'ok':'bad',$cspOk?'دستورهای محدودکننده اسکریپت، فرم، فریم و شیء در پاسخ فعلی موجودند.':'هدر CSP مورد انتظار در پاسخ فعلی مشاهده نشد.'],
 ['جلوگیری از تفسیر نوع و فریم خارجی',strtolower($h['x-content-type-options']??'')==='nosniff'&&strtoupper($h['x-frame-options']??'')==='SAMEORIGIN'?'ok':'bad','هدرهای nosniff و SAMEORIGIN همین پاسخ بررسی شدند.'],
 ['عدم ذخیره صفحه مدیریتی در cache',preg_match('/(?:^|,)\s*no-store\s*(?:,|$)/i',$h['cache-control']??'')?'ok':'bad','هدر پاسخ همین صفحه بررسی شد.'],
 ['اجبار HTTPS مرورگر (HSTS)',$https?(preg_match('/(?:^|;)\s*max-age=[1-9][0-9]*(?:\s*;|$)/i',$h['strict-transport-security']??'')?'ok':'bad'):'warn',$https?'هدر HSTS فقط در درخواست HTTPS بررسی می‌شود؛ تنظیمات پراکسی خارج از دید PHP است.':'در HTTP محلی HSTS عمداً صادر نمی‌شود؛ تولید نیازمند HTTPS است.']
 ];
}
function nw_g2_security_checks():array{
 $checks=[];$add=static function(string $label,string $state,string $detail)use(&$checks){$checks[]=[$label,$state,$detail];};
 $local=in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true);$secure=https();
 $add('کانال ارتباطی',$secure?'ok':($local?'warn':'bad'),$secure?'درخواست فعلی HTTPS است؛ قدرت TLS میزبان جداگانه بررسی شود.':($local?'HTTP محلی برای آزمون؛ محیط مشتری فقط HTTPS.':'درخواست HTTPS نیست؛ تنظیم میزبان را اصلاح کنید.'));
 foreach(nw_g2_header_checks(nw_g2_headers_map(headers_list()),$secure) as $r)$checks[]=$r;
 $cookie=session_get_cookie_params();$session=session_status()===PHP_SESSION_ACTIVE&&ini_get('session.use_only_cookies')==='1'&&ini_get('session.use_strict_mode')==='1'&&ini_get('session.use_trans_sid')==='0'&&!empty($cookie['httponly'])&&($cookie['samesite']??'')==='Lax';
 $add('نشست و کوکی',$session?($secure&&!empty($cookie['secure'])?'ok':'warn'):'bad',$session?($secure&&!empty($cookie['secure'])?'HttpOnly، Secure، SameSite=Lax و strict mode فعال‌اند؛ URL session خاموش است.':'پارامترهای نشست فعال‌اند؛ کوکی Secure برای HTTPS لازم است.'):'پارامترهای نشستِ مورد انتظار در این درخواست تأیید نشدند.');
 $add('مدت نشست مدیر','control','در کد: انقضای عدم فعالیت ۶۰ دقیقه و سقف ۱۲ ساعت، بررسی وضعیت حساب در هر درخواست و تعویض شناسه ورود؛ آزمون چندنشستی بستر جدا لازم است.');
 $add('CSRF و سطح دسترسی','control','POSTها با توکن نشست و دسترسی سمت سرور بررسی می‌شوند؛ ارزیابی نفوذ کامل نیست.');
 $outside=nw_g2_runtime_layout();
 $add('جدایی پوشه خصوصی',$outside?'ok':'bad',$outside?'ریشه وب عمومی (public یا public_html) و فضای خصوصی واقعاً جدا هستند.':'ریشه وب یا جداسازی private تأیید نشد؛ میزبان باید مسیر را بررسی کند.');
 $cfg=NW_PRIVATE.'/config.php';$perm=@fileperms($cfg);$exists=is_file($cfg)&&!is_link($cfg);
 $add('مجوز تنظیمات خصوصی',!$exists?'bad':(DIRECTORY_SEPARATOR==='\\'?'warn':($perm!==false&&($perm&0077)===0?'ok':'warn')),!$exists?'فایل تنظیمات عادی نیست یا موجود نیست.':(DIRECTORY_SEPARATOR==='\\'?'سطح ACL ویندوز از این بررسی PHP قابل تأیید نیست.':'مجوز فایل در سیستم فعلی بررسی شد؛ دسترسی مالک هاست را کنترل کنید.'));
 $add('نمایش خطای داخلی',in_array(strtolower((string)ini_get('display_errors')),['','0','off'],true)?'ok':'warn','تنظیم display_errors همین درخواست بررسی شد.');
 $add('رسانه و قالب','control','رسانه به WebP بازکدگذاری می‌شود؛ قالب داده‌ای JSON با محدودیت حجم و مسیر است؛ HTML/PHP/JS دلخواه در قالب اجرا نمی‌شود.');
 $add('بسته افزونه و آپدیت','control','راستی‌آزمایی امضای کلید مورد اعتماد و هش بسته در موتور موجود؛ اعتبار کلید و منبع باید جداگانه بررسی شود.');
 $add('بکاپ','control','بکاپ محتوایی با هش و HMAC نصب اعتبارسنجی می‌شود؛ بکاپ کامل فایل+DB و بازیابی ایزوله لازم است.');
 try{
  $active=(int)val('SELECT COUNT(*) FROM nwcm_rate WHERE until_at>UTC_TIMESTAMP()');
  $add('محدودکننده ورود','ok','جدول محدودکننده خوانده شد؛ '.$active.' سطل زمانی فعال (نه شمار کاربران مسدود). حد ۳۰/IP و ۶/حساب+IP در ۱۵ دقیقه؛ مسدودسازی دائمی وجود ندارد.');
 }catch(Throwable){$add('محدودکننده ورود','warn','خواندن جدول محدودیت ورود ممکن نبود؛ مرکز سلامت و لاگ را بررسی کنید.');}
 $add('فایروال میزبان و آسیب‌پذیری','unknown','WAF، DDoS، TLS و به‌روز بودن نسخه PHP/سیستم‌عامل، پویش آسیب‌پذیری و نفوذ بیرونی در این کنترل قابل اثبات نیستند. از لایه محافظ میزبان و آزمون مستقل استفاده کنید.');
 return $checks;
}
function nw_g2_security_snapshot():array{
 try{
  $stats=['login'=>(int)val("SELECT COUNT(*) FROM nwcm_audit WHERE created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) AND action_name='login'"),'failed'=>(int)val("SELECT COUNT(*) FROM nwcm_audit WHERE created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) AND action_name='security.login_failed'"),'throttled'=>(int)val("SELECT COUNT(*) FROM nwcm_audit WHERE created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) AND action_name='security.login_throttled'")];
  $events=rows("SELECT action_name,created_at FROM nwcm_audit WHERE action_name IN ('login','logout','security.login_failed','security.login_throttled','user.create','user.toggle','extension.trust','extension.revoke','backup.restore') ORDER BY id DESC LIMIT 25");
  return ['readable'=>true,'stats'=>$stats,'events'=>$events];
 }catch(Throwable){return ['readable'=>false,'stats'=>[],'events'=>[]];}
}
function nw_g2_security_view(array $u):void{
 need($u,'owner'); // direct URL, not merely hidden navigation
 admin_shell($u,'security','مرکز امنیت',null);
 $checks=nw_g2_security_checks();$snapshot=nw_g2_security_snapshot();
 echo '<section class="g2-security-intro panel"><div class="g2-security-mark">'.ux_icon('shield').'</div><div><span class="eyebrow">SECURITY / APPLICATION LAYER</span><h2>وضعیت حفاظتی همین نصب</h2><p class="muted">کنترل‌های زنده و کنترل‌های موجود در کد جدا نمایش داده می‌شوند. این صفحه داده‌ای تغییر نمی‌دهد، رمز و IP نشان نمی‌دهد و جایگزین WAF هاست یا آزمون نفوذ نیست.</p></div><a class="button" href="?admin=security">'.ux_icon('refresh').' بررسی مجدد</a></section>';
 echo '<div class="g2-security-metrics metrics">';foreach([['login','ورود موفق','key'],['failed','ورود ناموفق ثبت‌شده','warning'],['throttled','عبور از آستانه ورود','shield']] as [$k,$label,$icon])echo '<article class="metric panel"><span class="metric-icon">'.ux_icon($icon).'</span><small>'.e($label).' · ۲۴ ساعت UTC</small><strong>'.($snapshot['readable']?e($snapshot['stats'][$k]):'—').'</strong><span class="muted">ثبت واقعی؛ رویداد جدید ناموفق از G2</span></article>';echo '</div>';
 if(!$snapshot['readable'])echo '<p class="notice error">گزارش ورود قابل خواندن نیست؛ شمارش صفر فرض نشده است.</p>';
 echo '<div class="g2-security-grid"><section class="panel g2-security-checks"><div class="panel-head"><div><h2>کنترل‌ها و اقدام پیشنهادی</h2><p class="muted">آماده، نیازمند بررسی، کنترل کد، خارج از دید</p></div></div>';
 $states=['ok'=>['check','تأیید در همین بررسی'],'warn'=>['warning','نیازمند توجه'],'bad'=>['warning','خطای مهم'],'control'=>['info','موجود در کد'],'unknown'=>['info','قابل اندازه‌گیری نیست']];
 foreach($checks as [$label,$state,$detail]){[$icon,$caption]=$states[$state];echo '<div class="g2-security-row"><span class="g2-status-icon state-'.e($state).'">'.ux_icon($icon).'</span><div><b>'.e($label).'</b><p class="muted">'.e($detail).'</p></div><span class="g2-status state-'.e($state).'">'.e($caption).'</span></div>';}echo '</section><aside><section class="panel"><div class="panel-head"><div><h2>رویدادهای اخیر امنیتی</h2><p class="muted">حداکثر ۲۵ مورد؛ بدون داده حساس</p></div></div>';
 $labels=['login'=>'ورود موفق مدیر','logout'=>'خروج مدیر','security.login_failed'=>'ورود ناموفق','security.login_throttled'=>'عبور از آستانه ورود','user.create'=>'ساخت کاربر','user.toggle'=>'تغییر وضعیت کاربر','extension.trust'=>'ثبت کلید مورد اعتماد','extension.revoke'=>'لغو کلید','backup.restore'=>'بازیابی بکاپ'];
 foreach($snapshot['events'] as $r){$k=$r['action_name'];if(!isset($labels[$k]))continue;echo '<div class="g2-event-row"><span class="g2-event-dot"></span><div><b>'.e($labels[$k]).'</b><small dir="ltr">'.e($r['created_at']).' UTC</small></div></div>';}
 if(!$snapshot['events'])echo '<div class="g2-empty">'.ux_icon('audit').'<p>'.($snapshot['readable']?'رویدادی در این فهرست ثبت نشده.':'گزارش رویداد در دسترس نیست.').'</p></div>';
 echo '<a class="button" href="?admin=audit">رویدادهای سیستم '.ux_icon('arrow').'</a></section><section class="panel"><h2>تکمیل امنیت میزبانی</h2><p class="muted">به‌روزرسانی PHP، WAF هاست، گواهی HTTPS، بررسی مجوزها و بکاپ کامل خارج از سایت را جدا بررسی کنید. محدودکننده فعلی فقط ورود مدیر است؛ کنترل‌های حساب مشتری مستقل‌اند.</p><div class="g2-action-links"><a class="button" href="?admin=health">'.ux_icon('health').' سلامت سایت</a><a class="button" href="?admin=backups">'.ux_icon('backups').' بکاپ‌ها</a><a class="button" href="?admin=extensions">'.ux_icon('plugins').' افزونه و آپدیت</a></div></section></aside></div>';
 admin_end();
}
