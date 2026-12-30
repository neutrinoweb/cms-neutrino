<?php
declare(strict_types=1);
function install_requirements():array{
 $r=['PHP 8.3+'=>PHP_VERSION_ID>=80300,'OpenSSL'=>extension_loaded('openssl'),'PDO MySQL'=>extension_loaded('pdo_mysql'),'ZIP'=>class_exists('ZipArchive'),'mbstring'=>extension_loaded('mbstring'),'Fileinfo'=>extension_loaded('fileinfo'),'DOM'=>extension_loaded('dom'),'GD / WebP'=>extension_loaded('gd')&&function_exists('imagewebp')&&function_exists('imagecreatefromstring'),'Private directory'=>is_dir(NW_PRIVATE)&&is_writable(NW_PRIVATE)&&!is_link(NW_PRIVATE)];
 $public=realpath($_SERVER['DOCUMENT_ROOT']??'');$private=realpath(NW_PRIVATE);$pub=$public?nw_g2_path($public):'';$priv=$private?nw_g2_path($private):'';
 $r['Private storage خارج DocumentRoot']=$pub!==''&&$priv!==''&&$priv!==$pub&&!str_starts_with($priv.'/',$pub.'/')&&!is_link(NW_PRIVATE);
 $doc=$_SERVER['DOCUMENT_ROOT']??null;$r['DocumentRoot پوشه public']=is_string($doc)&&nw_g2_docroot_exact(NW_ROOT,NW_PUBLIC,$doc);
 $r['HTTPS یا localhost']=https()||in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true);return $r;
}
function install_token_value():?string{
 $path=NW_PRIVATE.'/setup.token';clearstatcache(true,$path);
 if(is_link(NW_PRIVATE)||is_link($path)||!is_file($path)||!is_readable($path))return null;
 $size=@filesize($path);if($size===false||$size>128)return null;
 $value=@file_get_contents($path,false,null,0,129);return is_string($value)&&strlen($value)<=128&&preg_match('/\A[a-f0-9]{64}\z/D',trim($value))===1?trim($value):null;
}
function install_token_ready():bool{return install_token_value()!==null;}
function install_config_commit(array $c):void{
 $dest=NW_PRIVATE.'/config.php';$tmp=NW_PRIVATE.'/config.'.bin2hex(random_bytes(10)).'.tmp';
 if(file_exists($dest)||is_link($dest))throw new RuntimeException('Config already exists');
 $h=@fopen($tmp,'x');if(!$h)throw new RuntimeException('Config unavailable');
 try{
  if(DIRECTORY_SEPARATOR!=='\\'&&!chmod($tmp,0600))throw new RuntimeException('Config permissions unavailable');
  $bytes="<?php\nreturn ".var_export($c,true).";\n";
  if(fwrite($h,$bytes)!==strlen($bytes)||!fflush($h)||(function_exists('fsync')&&!fsync($h)))throw new RuntimeException('Config incomplete');
  if(!fclose($h))throw new RuntimeException('Config close failed');$h=null;
  if(file_exists($dest)||is_link($dest)||!rename($tmp,$dest))throw new RuntimeException('Config could not be committed');
 }finally{if(is_resource($h))fclose($h);if(is_file($tmp)&&!is_link($tmp))@unlink($tmp);}
}
function install_suggest_base():string{
 $host=$_SERVER['HTTP_HOST']??'';
 if(!is_string($host)||!preg_match('/\A[A-Za-z0-9.-]+(?::[0-9]{1,5})?\z/D',$host))return 'https://example.com';
 $scheme=https()?'https':'http';
 if($scheme==='http'&&!preg_match('/\A(?:localhost|127\.0\.0\.1)(?::[0-9]{1,5})?\z/D',$host))return 'https://example.com';
 return $scheme.'://'.$host;
}
// Claim proves access to hosting private storage; never retain raw setup token in session.
function install_owner_ready():bool{
 $r=$_SESSION['install_owner']??null;$t=install_token_value();
 return session_status()===PHP_SESSION_ACTIVE&&$t!==null&&is_array($r)&&is_int($r['at']??null)&&$r['at']<=time()&&time()-$r['at']<=900&&is_string($r['proof']??null)&&hash_equals(hash_hmac('sha256','install-owner|'.session_id().'|'.$r['at'],$t),$r['proof']);
}
function install_owner_token(?string $manual=null):string{
 $expected=install_token_value();if($expected===null){http_response_code(403);throw new DomainException('فایل تأیید مالک هنوز آماده نیست.');}
 if($manual!==null&&$manual!==''){if(preg_match('/\A[a-f0-9]{64}\z/D',$manual)&&hash_equals($expected,$manual))return $expected;http_response_code(403);throw new DomainException('فایل تأیید مالک مطابقت ندارد.');}
 if(install_owner_ready())return $expected;
 http_response_code(403);throw new DomainException('تأیید مالک معتبر نیست یا منقضی شده است. فایل خصوصی را بررسی و دوباره تأیید کنید.');
}
function install_claim():never{
 csrf_check();if(in_array(false,install_requirements(),true))throw new DomainException('ابتدا پیش‌نیازهای نصب را اصلاح کنید.');
 if(file_exists(NW_PRIVATE.'/config.php')||is_link(NW_PRIVATE.'/config.php')){http_response_code(403);throw new DomainException('سامانه نصب شده است.');}
 $manual=$_POST['setup_token']??null;$expected=install_token_value();
 if(!is_string($manual)||$expected===null||!preg_match('/\A[a-f0-9]{64}\z/D',$manual)||!hash_equals($expected,$manual)){http_response_code(403);throw new DomainException('فایل مالک هنوز در پوشه خصوصی نیست یا با فایل دانلودشده مطابقت ندارد.');}
 if(!session_regenerate_id(true))throw new RuntimeException('Session rotation failed');$at=time();$_SESSION['install_owner']=['at'=>$at,'proof'=>hash_hmac('sha256','install-owner|'.session_id().'|'.$at,$expected)];
 qs('?setup=1');
}
function install_db_params(array $p):array{
 $host=txt($p['db_host']??'',253);$name=txt($p['db_name']??'',64);$user=txt($p['db_user']??'',120);$pw=$p['db_password']??null;
 if(!preg_match('/\A[A-Za-z0-9.:-]{1,253}\z/D',$host)||!preg_match('/\A[A-Za-z0-9_]{1,64}\z/D',$name)||!is_string($pw)||strlen($pw)>512)throw new DomainException('میزبان، نام یا رمز دیتابیس نامعتبر است؛ نام کامل را از پنل هاست کپی کنید.');
 return ['db_host'=>$host,'db_port'=>num($p['db_port']??3306,1,65535),'db_name'=>$name,'db_user'=>$user,'db_password'=>$pw];
}
function install_db_error(PDOException $x):string{
 $c=(int)($x->errorInfo[1]??0);return match($c){1044,1045=>'دسترسی دیتابیس تأیید نشد؛ نام کامل کاربر، رمز و اتصال کاربر به همین دیتابیس را بررسی کنید.',1049=>'نام دیتابیس شناخته نشد؛ نام کامل همراه پیشوند هاست را بررسی کنید.',2002,2003,2005=>'اتصال به سرویس دیتابیس برقرار نشد؛ میزبان، پورت و فعال‌بودن سرویس را در هاست بررسی کنید.',default=>'دیتابیس قابل بررسی نیست؛ مجوزها، وضعیت سرویس و گزارش خصوصی هاست را بررسی کنید.'};
}
function install_db_open(array $c):PDO{try{$pdo=db_config($c);$pdo->exec("SET time_zone='+00:00'");return $pdo;}catch(PDOException $x){throw new DomainException(install_db_error($x));}}
function install_allowed_tables():array{return array_merge(['nwcm_migrations','nwcm_settings','nwcm_users','nwcm_rate','nwcm_audit','nwcm_themes','nwcm_theme_history','nwcm_content','nwcm_revisions','nwcm_media','nwcm_media_refs','nwcm_backups'],nwcm_b_tables(),nwcm_c_tables(),nwcm_d_tables(),nwcm_e_tables(),nwcm_f1_tables(),nwcm_f2_tables());}
// Read only; reject other application's schema and existing business/customer data before DDL.
function install_db_scan(PDO $pdo,string $token,?string $email=null,?string $pw=null):string{
 $tables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);$allowed=install_allowed_tables();
 if(array_diff($tables,$allowed))throw new DomainException('دیتابیس باید مستقل و خالی باشد؛ جداول موجود دست نمی‌خورند. دیتابیس تازه انتخاب کنید.');
 if(!$tables)return 'empty';
 $prior=in_array('nwcm_users',$tables,true)?$pdo->query('SELECT id,email,password_hash FROM nwcm_users ORDER BY id LIMIT 1')->fetch():false;
 $skip=['nwcm_migrations','nwcm_settings','nwcm_modules'];
 if($prior){
  $marker=in_array('nwcm_settings',$tables,true)?$pdo->query("SELECT value_json FROM nwcm_settings WHERE key_name='install_proof'")->fetchColumn():false;
  if(!$marker||!hash_equals((string)json_decode($marker,true),hash('sha256',$token)))throw new DomainException('دیتابیس قبلاً نصب شده یا متعلق به نصب دیگری است؛ اطلاعات را بازنویسی نکنید.');
  if($email!==null&&($prior['email']!==$email||$pw===null||!password_verify($pw,$prior['password_hash'])))throw new DomainException('ادامه نصب نیمه‌کاره فقط با همان مشخصات مالک ممکن است.');
  // Resume only initial seed state, never re-key a database containing site/customer/AI data.
  foreach(['nwcm_users'=>1,'nwcm_themes'=>1,'nwcm_content'=>9,'nwcm_revisions'=>9] as $t=>$count)if(!in_array($t,$tables,true)||(int)$pdo->query('SELECT COUNT(*) FROM `'.$t.'`')->fetchColumn()!==$count)throw new DomainException('داده نصب قبلی وجود دارد؛ بازیابی تنظیمات یا دیتابیس جدید لازم است.');
  if((int)$pdo->query("SELECT COUNT(*) FROM nwcm_content WHERE kind='page' AND revision=1 AND published_json IS NOT NULL AND published_json=draft_json")->fetchColumn()!==9)throw new DomainException('محتوای تغییرکرده موجود است؛ نصب دوباره ایمن نیست.');
  $skip=array_merge($skip,['nwcm_users','nwcm_themes','nwcm_content','nwcm_revisions']);
 }
 foreach($tables as $t)if(!in_array($t,$skip,true)&&(int)$pdo->query('SELECT COUNT(*) FROM `'.$t.'`')->fetchColumn()!==0)throw new DomainException('داده قبلی CMS وجود دارد؛ نصب دوباره بدون بازیابی مجاز نیست.');
 if(in_array('nwcm_settings',$tables,true)){
  $keys=$pdo->query('SELECT key_name FROM nwcm_settings')->fetchAll(PDO::FETCH_COLUMN);$permitted=$prior?['commerce_sales','site_title','base_url','menu','footer','active_theme','install_proof','h14_ai_builtin']:['commerce_sales'];
  if(in_array('h14_ai_builtin',$keys,true)&&$pdo->query("SELECT value_json FROM nwcm_settings WHERE key_name='h14_ai_builtin'")->fetchColumn()!=='true')throw new DomainException('وضعیت نصب مرکز هوش مصنوعی نامعتبر است.');
  if(array_diff($keys,$permitted))throw new DomainException('تنظیمات نصب قبلی وجود دارد؛ دیتابیس را بازنویسی نکنید.');
  if(in_array('commerce_sales',$keys,true)&&$pdo->query("SELECT value_json FROM nwcm_settings WHERE key_name='commerce_sales'")->fetchColumn()!=='false')throw new DomainException('وضعیت فروش قبلی وجود دارد؛ نصب مجدد مجاز نیست.');
 }
 if(in_array('nwcm_migrations',$tables,true)&&(int)$pdo->query("SELECT COUNT(*) FROM nwcm_migrations WHERE version NOT IN ('1.0.0','2.0.0','3.0.0','4.0.0','5.0.0','6.0.0','7.0.0')")->fetchColumn()!==0)throw new DomainException('نسخه دیتابیس ناشناخته است؛ بازیابی یا دیتابیس تازه لازم است.');
 if(in_array('nwcm_modules',$tables,true)&&(int)$pdo->query("SELECT COUNT(*) FROM nwcm_modules WHERE module_key<>'commerce' OR enabled<>0 OR version<>'2.0.0'")->fetchColumn()!==0)throw new DomainException('ماژول فعال یا داده نصب قبلی وجود دارد.');
 return $prior?'resume-owner':'resume-schema';
}
// A missing config is not permission to reuse prior private media/backups/settings.
function install_private_fresh():void{
 foreach(new DirectoryIterator(NW_PRIVATE) as $f){if($f->isDot())continue;$n=$f->getFilename();if($f->isLink())throw new DomainException('فایل یا مسیر خصوصی غیرعادی وجود دارد؛ نصب را متوقف و با میزبان بررسی کنید.');
  if(in_array($n,['.htaccess','setup.token','install.lock'],true)&&$f->isFile())continue;
  if($n==='sessions'&&$f->isDir())continue; // existing web installer sessions are expected
  if(in_array($n,['media','backups','core-update'],true)&&$f->isDir()){$empty=true;foreach(new DirectoryIterator($f->getPathname()) as $x)if(!$x->isDot()){$empty=false;break;}if($empty)continue;}
  throw new DomainException('داده خصوصی قبلی یا فایل ناشناخته وجود دارد؛ نصب روی مسیر تازه یا بازیابی تنظیمات لازم است. چیزی حذف نمی‌شود.');
 }
}
function install_check_connection():array{
 csrf_check();if(in_array(false,install_requirements(),true))throw new DomainException('پیش‌نیازهای نصب آماده نیست.');$token=install_owner_token();install_private_fresh();
 $c=install_db_params($_POST);$pdo=install_db_open($c);try{$state=install_db_scan($pdo,$token);}catch(PDOException $x){throw new DomainException(install_db_error($x));}
 return ['ok'=>true,'status'=>$state,'message'=>match($state){'empty'=>'اتصال برقرار شد؛ دیتابیس خالی و آماده است. مجوز ایجاد جدول در زمان نصب بررسی می‌شود.','resume-owner'=>'نصب نیمه‌کاره متعلق به همین فایل است؛ همان مشخصات مدیر اولیه را وارد کنید.','resume-schema'=>'اتصال برقرار شد؛ شِمای نیمه‌کاره بدون داده قابل ادامه است.'}];
}
function install_cms():void{
 csrf_check();if(in_array(false,install_requirements(),true))throw new DomainException('پیش‌نیازهای نصب را بررسی کنید.');
 $manual=$_POST['setup_token']??null;$token=install_owner_token(is_string($manual)?$manual:null);
 if(file_exists(NW_PRIVATE.'/config.php')||is_link(NW_PRIVATE.'/config.php'))throw new DomainException('سامانه نصب شده است.');
 $lockPath=NW_PRIVATE.'/install.lock';if(is_link($lockPath)||file_exists($lockPath)&&!is_file($lockPath))throw new DomainException('فایل قفل نصب نامعتبر است.');
 $lock=@fopen($lockPath,'c');if(!$lock)throw new DomainException('فایل قفل نصب در دسترس نیست.');if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);throw new DomainException('نصب دیگری در حال اجرا است.');}
  $pdo=null;$dbLock=null;$success=false;
 try{
 $current=install_token_value();if($current===null||!hash_equals($current,$token)||(!install_owner_ready()&&(!is_string($manual)||!hash_equals($current,$manual)))){http_response_code(403);throw new DomainException('توکن نصب معتبر نیست.');}
 if(file_exists(NW_PRIVATE.'/config.php')||is_link(NW_PRIVATE.'/config.php'))throw new DomainException('سامانه نصب شده است.');
 install_private_fresh();$c=install_db_params($_POST)+['secret'=>bin2hex(random_bytes(32))];
 $email=email_address($_POST['email']??'');$name=txt($_POST['name']??'',120);$pw=password_value($_POST['password']??'');$title=txt($_POST['title']??'',120);$base=clean_base_url($_POST['base_url']??'');
 if(!str_starts_with($base,'https://')&&!preg_match('~\Ahttp://(?:localhost|127\.0\.0\.1)(?::[0-9]+)?(?:/|\z)~D',$base))throw new DomainException('نشانی تولید باید HTTPS باشد.');
 $pdo=install_db_open($c);
 // Cooperating installers in separate folders cannot race for the same database.
 $dbName=$pdo->query('SELECT DATABASE()')->fetchColumn();if(!is_string($dbName)||$dbName==='')throw new DomainException('انتخاب دیتابیس معتبر نیست.');
 $dbLock=hash('sha256','nwcm-install|'.$dbName);$q=$pdo->prepare('SELECT GET_LOCK(?,0)');$q->execute([$dbLock]);if((int)$q->fetchColumn()!==1){$dbLock=null;http_response_code(409);throw new DomainException('نصب دیگری روی همین دیتابیس در جریان است.');}
 install_db_scan($pdo,$token,$email,$pw);
 // MySQL DDL is not transactional. Known empty schema is safely resumable, existing data is not overwritten.
 $sql=file_get_contents(NW_ROOT.'/database/001-install.sql');foreach(explode(';',$sql) as $stmt)if(trim($stmt)!=='')$pdo->exec($stmt);
 nwcm_b_schema($pdo);nwcm_c_schema($pdo);nwcm_d_schema($pdo);nwcm_e_schema($pdo);nwcm_f1_schema($pdo);nwcm_f2_schema($pdo);
 $owner=$pdo->query('SELECT id,email,password_hash FROM nwcm_users ORDER BY id LIMIT 1')->fetch();
 if($owner){$q=$pdo->prepare("SELECT value_json FROM nwcm_settings WHERE key_name='install_proof'");$q->execute();$marker=$q->fetchColumn();
 if(!$marker||!hash_equals((string)json_decode($marker,true),hash('sha256',$token))||$owner['email']!==$email||!password_verify($pw,$owner['password_hash']))throw new DomainException('دیتابیس قبلاً نصب شده یا مشخصات نصب قبلی متفاوت است.');
 }else{
 $theme=nw_theme_import(NW_ROOT.'/examples/corporate.nwtheme.zip');
 $pdo->beginTransaction();try{
 $q=$pdo->prepare('INSERT INTO nwcm_users(email,name,password_hash,role) VALUES(?,?,?,?)');$q->execute([$email,$name,password_hash($pw,PASSWORD_DEFAULT),'owner']);$uid=(int)$pdo->lastInsertId();
 $q=$pdo->prepare('INSERT INTO nwcm_themes(theme_key,version,name,theme_json,sha256) VALUES(?,?,?,?,?)');$q->execute([$theme['id'],$theme['version'],$theme['name'],j($theme),hash('sha256',j($theme))]);$tid=(int)$pdo->lastInsertId();
 $menu=[];$q=$pdo->prepare('INSERT INTO nwcm_content(kind,slug,draft_json,published_json,published_at) VALUES(?,?,?,?,UTC_TIMESTAMP())');$rev=$pdo->prepare('INSERT INTO nwcm_revisions(content_id,rev_num,doc_json,actor) VALUES(?,1,?,?)');
 foreach($theme['pages'] as $page){$doc=['title'=>$page['title'],'description'=>'','excerpt'=>'','blocks'=>$page['blocks']];$d=j($doc);$q->execute(['page',$page['slug'],$d,$d]);$rev->execute([(int)$pdo->lastInsertId(),$d,$uid]);$menu[]=$page['slug'];}
 $q=$pdo->prepare('INSERT INTO nwcm_settings(key_name,value_json) VALUES(?,?)');foreach(['site_title'=>$title,'base_url'=>$base,'menu'=>$menu,'footer'=>'طراحی و مدیریت با نوترینو CMS','active_theme'=>$tid,'install_proof'=>hash('sha256',$token),'h14_ai_builtin'=>true] as $k=>$v)$q->execute([$k,j($v)]);
 $pdo->commit();
 }catch(Throwable $x){$pdo->rollBack();throw $x;}
 }
 nwcm_b_marker($pdo);nwcm_c_marker($pdo);nwcm_d_marker($pdo);nwcm_e_marker($pdo);nwcm_f1_marker($pdo);nwcm_f2_marker($pdo);
 install_config_commit($c);
 @unlink(NW_PRIVATE.'/setup.token');@chmod(NW_PRIVATE.'/config.php',0600);unset($_SESSION['install_owner']);$success=true;
 }catch(PDOException $x){throw new DomainException(install_db_error($x));}finally{if($pdo instanceof PDO&&$dbLock!==null)try{$q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$dbLock]);}catch(Throwable){}flock($lock,LOCK_UN);fclose($lock);}
 if($success){flash('نصب انجام شد؛ وارد حساب مدیر شوید.');qs('?admin=login');}
}
