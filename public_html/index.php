<?php
declare(strict_types=1);
ini_set('display_errors','0');ini_set('log_errors','1');
require dirname(__DIR__).'/app/core.php';
require NW_ROOT.'/app/theme.php';
require NW_ROOT.'/app/seo.php';
require NW_ROOT.'/app/install.php';
require NW_ROOT.'/app/content.php';
require NW_ROOT.'/app/media.php';
require NW_ROOT.'/app/backup.php';
require NW_ROOT.'/app/views.php';
require NW_ROOT.'/app/visual-editor.php';
require NW_ROOT.'/app/commerce-migration.php';
require NW_ROOT.'/app/commerce.php';
require NW_ROOT.'/app/commerce-views.php';
require NW_ROOT.'/app/commerce-actions.php';
require NW_ROOT.'/app/payment-migration.php';
require NW_ROOT.'/app/gateways.php';
require NW_ROOT.'/app/payments.php';
require NW_ROOT.'/app/payment-views.php';
require NW_ROOT.'/app/extension-migration.php';
require NW_ROOT.'/app/extensions.php';
require NW_ROOT.'/app/extension-views.php';
foreach(['ai-migration','ai-provider','ai-service','ai-content','ai-context','ai-image','voice-transcribe','ai-views'] as $e)require NW_ROOT.'/app/'.$e.'.php';
require NW_ROOT.'/app/commerce-plus-migration.php';
require NW_ROOT.'/app/commerce-plus.php';
require NW_ROOT.'/app/commerce-plus-views.php';
foreach(['f2-migration','f2-accounts','f2-views'] as $f)require NW_ROOT.'/app/'.$f.'.php';
headers_secure();
nw_seo_private_headers();
if(is_file(NW_PRIVATE.'/maintenance.lock')){http_response_code(503);header('Retry-After: 120');echo 'Maintenance';exit;}
$rootPath=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
$error=null;$u=null;
if(is_string($rootPath)&&preg_match('~/(?:private|app|database|bin|examples|tests)(?:/|$)~i',$rootPath)){http_response_code(404);exit;}
if(is_string($rootPath)&&preg_match('~[.]php$~i',$rootPath)&&!str_ends_with($rootPath,'/index.php')){http_response_code(404);exit;}
function problem(string $title,string $message,int $status):never{http_response_code($status);html_start($title);echo '<main class="auth-wrap"><section class="auth-card"><h1>'.e($title).'</h1><p>'.e($message).'</p><a class="button" href="?page=home">بازگشت به سایت</a></section></main>';html_end();exit;}
try{
 if(!https()&&!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true))problem('اتصال امن لازم است','برای استفاده از CMS از HTTPS استفاده کنید.',403);
 if(!nw_g2_runtime_layout()){
  if(is_file(NW_PRIVATE.'/config.php')||is_link(NW_PRIVATE.'/config.php'))problem('مسیر نصب نیازمند بررسی است','ریشه وب و پوشه خصوصی از هم جدا نیستند؛ تنظیمات نصب را اصلاح کنید. چیزی حذف نشود.',503);
  if(!isset($_GET['setup'])&&!post())qs('?setup=1');
  http_response_code(503);install_view('مسیر پوشه یا دسترسی هاست آماده نیست. راهنمای مرحله اول را ببینید.');exit;
 }
 $installed=config();
 if(!$installed&&(is_link(NW_PRIVATE.'/config.php')||file_exists(NW_PRIVATE.'/config.php')))problem('تنظیمات نصب نیازمند بررسی است','فایل تنظیمات موجود است اما معتبر نیست؛ با پشتیبان هاست بررسی کنید. فایل یا دیتابیس را حذف نکنید.',503);
 if(!$installed){
  // First visit after extracting the archive leads directly to the installer.
  // Never create a site merely by visiting the setup page.
  if(!isset($_GET['setup'])){
   if(!post())qs('?setup=1');
   problem('راه‌اندازی نصب لازم است','برای شروع به صفحه نصب مراجعه کنید.',403);
  }
  $req=install_requirements();
  if(!$req['Private directory']||!$req['Private storage خارج DocumentRoot']||!$req['DocumentRoot پوشه public']){
   http_response_code(503);install_view('مسیر پوشه یا دسترسی هاست آماده نیست. راهنمای مرحله اول را ببینید.');exit;
  }
  start_session();
  if(post()){
   $op=$_POST['action']??'';
   if($op==='setup_db_check'){
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
    try{echo j(install_check_connection());}catch(DomainException|JsonException $x){if(http_response_code()<400)http_response_code(400);echo j(['ok'=>false,'message'=>$x instanceof DomainException?$x->getMessage():'ورودی نامعتبر است.']);}catch(Throwable){http_response_code(500);echo j(['ok'=>false,'message'=>'بررسی کامل نشد؛ وضعیت هاست را بررسی کنید.']);}exit;
   }
   try{if($op==='setup_claim')install_claim();if($op!=='install')throw new DomainException('عملیات نامعتبر');install_cms();}catch(DomainException|JsonException $x){$error=$x instanceof DomainException?$x->getMessage():'ساختار ورودی نامعتبر است.';if(http_response_code()<400)http_response_code(400);}catch(Throwable $x){error_log('NW CMS install: '.get_class($x));$error='نصب انجام نشد. اتصال دیتابیس، مجوزها یا گزارش PHP را بررسی کنید.';http_response_code(400);}
  }
  install_view($error);exit;
 }
 if(isset($_GET['setup']))problem('نصب انجام شده','نصب مجدد از وب در دسترس نیست.',403);
 nwgsc_http(is_string($rootPath)?$rootPath:null);
 if(array_key_exists('nw_bridge',$_GET))nwbridge_http(is_string($rootPath)?$rootPath:null);
 start_session();
 nw_seo_route(is_string($rootPath)?$rootPath:null);
 $u=actor();
 if(array_intersect(['visual_editor','visual_canvas','visual_save','visual_preview'],array_keys($_GET)))nw_vv_http($u);
 $customer=nwcm_f2_guard(nwcm_b_customer());
 if(isset($_GET['pay_callback']))nwcm_c_callback_http();
 $section=is_string($_GET['admin']??null)?$_GET['admin']:'';
 if(array_key_exists('voice_transcribe',$_GET))nwvoice_http();
 if(array_key_exists('support_download',$_GET)){
  if(count($_GET)!==2||!is_string($_GET['support_role']??null)||!is_string($_GET['support_download'])||!preg_match('/\A([a-f0-9]{32})\.([a-f0-9]{32})\z/D',$_GET['support_download'],$m)||!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true))problem('پیوست در دسترس نیست','درخواست نامعتبر.',404);
  nw_support_download($u,$customer,$_GET['support_role'],$m[1],$m[2]);
 }
 if($section===''&&nwvoice_public_route()){headers_secure(false,true);$GLOBALS['nwvoice_page_allowed']=true;}

 if(array_key_exists('media_picker',$_GET))h13_media_http($u);
 if(array_key_exists('nwca',$_GET))nwca_http($u);
 if(array_key_exists('nwca_models',$_GET))nwca_models_route($u);
 if(array_key_exists('h7_image',$_GET))nw_h7_preview_http($u);
 if(isset($_GET['g1_preview']))g1_preview_http($u);
 if(array_key_exists('pattern_api',$_GET))g4_pattern_http($u);
 if(array_key_exists('h4_autosave',$_GET))h4_http($u);
 if(array_key_exists('h3_preview',$_GET))h3_shell_preview_http($u);
 if(array_key_exists('nw_form',$_GET)){if(count($_GET)!==1)problem('درخواست نامعتبر','مسیر فرم نامعتبر',400);nwfm_http_public();}
 if(post()){
  if(isset($_GET['ai_widget'])){if(($_POST['action']??'')!=='e_widget_ask')problem('درخواست نامعتبر','عملیات نامعتبر',400);nwcm_e_widget_reply($customer);}
  csrf_check();$action=txt($_POST['action']??'',60);
  try{
   if(str_starts_with($action,'f1_'))nwcm_f1_admin_action($u,$action);
   if(str_starts_with($action,'f2_'))nwcm_f2_action($u,$customer,$action);
   nwcm_f2_gate($customer,$action);
   if(nwcm_f2_ready()&&in_array($action,['shop_login','shop_register'],true))nwcm_f2_shop_auth($action);
   if(str_starts_with($action,'e_'))nwcm_e_action($u,$customer,$action);
   if(str_starts_with($action,'d_'))nwcm_d_action($u,$action);
   if(str_starts_with($action,'bridge_')){need($u,'owner');if($section!=='browser-bridge'||count($_GET)!==1)throw new DomainException('مسیر اتصال نامعتبر.');nwbridge_action($u,$action);}
   if(str_starts_with($action,'voice_')){need($u,'owner');if($section!=='ai')throw new DomainException('مسیر صوتی نامعتبر.');nwvoice_config_action($u,$action);}
   if(str_starts_with($action,'support_')){
    if($section==='support'&&array_diff(array_keys($_GET),['admin','ticket'])===[])nw_support_action($u,$customer,'owner',$action);
    if($section===''&&($_GET['support']??null)==='1'&&array_diff(array_keys($_GET),['support','ticket'])===[])nw_support_action($u,$customer,'customer',$action);
    throw new DomainException('مسیر پشتیبانی نامعتبر.');
   }

   if(str_starts_with($action,'seo_')){need($u,'owner');if($section!=='seo')throw new DomainException('مسیر سئو نامعتبر');nwgsc_action($u,$action);}
   if(str_starts_with($action,'nwfm_')){if($section!=='client-forms')throw new DomainException('مسیر فرم نامعتبر');nwfm_action($u,$action);}
   if(str_starts_with($action,'c_'))nwcm_c_action($u,$customer,$action);
   if(str_starts_with($action,'shop_'))nwcm_b_shop_action($customer,$action);
   if(str_starts_with($action,'b_')){if(!$u)need($u,'owner');nwcm_b_admin_action($u,$action);}
   if($action==='login'){if($u)qs('?admin=dashboard');$mail=email_address($_POST['email']??'');$pw=$_POST['password']??'';if(!is_string($pw)||strlen($pw)>200)throw new DomainException('ایمیل یا رمز صحیح نیست.');login($mail,$pw);qs('?admin=dashboard');}
   if(!$u){http_response_code(403);throw new DomainException('ابتدا وارد حساب شوید.');}
   if($action==='logout'){nwbridge_logout($u);audit($u,'logout','session');nw_g2_clear_session();qs('?admin=login');}
   $editActions=['create_content','save_content','publish_content','unpublish_content','restore_revision','upload_media','apply_theme_page_draft'];
   $ownerActions=['upload_theme','activate_theme','rollback_theme','save_settings','create_user','toggle_user','create_backup','restore_backup','h3_shell_save','h3_shell_publish','h3_shell_reset','h3_shell_rollback','h5_save_policy','h12_page_action'];
   if(in_array($action,$editActions,true))need($u,'edit');elseif(in_array($action,$ownerActions,true))need($u,'owner');else throw new DomainException('عملیات ناشناخته');
   switch($action){
    case 'h12_page_action':
     need($u,'owner');$id=num($_POST['id']??null);$op=txt($_POST['page_op']??'',15);h12_page_action($u,$id,num($_POST['revision']??null),num($_POST['generation']??null,0),slug($_POST['page_slug']??null),$op,$_POST['confirmation']??null);flash('سیاست برگه ثبت شد.');qs($op==='delete'?'?admin=pages':'?admin=pages&edit='.$id);
    case 'create_content':$kind=txt($_POST['kind']??'',5);$id=content_create($u,$kind,slug($_POST['slug']??''),txt($_POST['title']??'',120));flash('محتوا ایجاد شد.');qs('?admin='.($kind==='post'?'posts':'pages').'&edit='.$id);
    case 'save_content':case 'publish_content':case 'unpublish_content':case 'restore_revision':
     $id=num($_POST['id']??null);$rev=num($_POST['revision']??null);$r=content_row($id);$dest='?admin='.($r['kind']==='post'?'posts':'pages').'&edit='.$id;
     if($action==='save_content'){$doc=['title'=>$_POST['title']??'','description'=>$_POST['description']??'','excerpt'=>$_POST['excerpt']??'','blocks'=>obj($_POST['blocks_json']??'')];content_save($u,$id,$rev,$doc);h4_cleanup_after_save($u,$id,$doc,$_POST['h4_autosave_token']??null);}
     elseif($action==='publish_content')content_publish($u,$id,$rev);
     elseif($action==='unpublish_content')content_unpublish($u,$id,$rev);
     else content_restore_revision($u,$id,num($_POST['restore_rev']??null),$rev);
     flash('عملیات محتوا انجام شد.');qs($dest);
    case 'apply_theme_page_draft':$id=num($_POST['id']??null);theme_apply_page_draft($u,$id,num($_POST['revision']??null),num($_POST['theme_id']??null),$_POST['confirmation']??null);flash('بلوک‌های قالب در پیش‌نویس ذخیره شدند؛ صفحه عمومی تغییری نکرد.');qs('?admin=pages&edit='.$id);
    case 'upload_media':h5_need($u,'upload_media');$tmp=upload_tmp('image',8388608);$name=txt(basename((string)($_FILES['image']['name']??'image')),150);media_upload($u,$tmp,$name,txt($_POST['alt']??'',250,false));flash('تصویر به WebP امن تبدیل شد.');qs('?admin=media');
    case 'upload_theme':theme_upload($u,upload_tmp('theme',2097152));flash('قالب بررسی و نصب شد؛ هنوز فعال نشده است.');qs('?admin=themes');
    case 'activate_theme':theme_activate($u,num($_POST['theme_id']??null),($_POST['seed']??'')==='1');flash('قالب فعال شد.');qs('?admin=themes');
    case 'rollback_theme':theme_rollback($u);flash('قالب قبلی فعال شد؛ محتوا محفوظ است.');qs('?admin=themes');
    case 'h3_shell_save':case 'h3_shell_publish':case 'h3_shell_reset':case 'h3_shell_rollback':
     if($section!=='site-shell')throw new DomainException('مسیر ظاهر نامعتبر است.');$op=match($action){'h3_shell_save'=>'save','h3_shell_publish'=>'publish','h3_shell_reset'=>'reset_draft','h3_shell_rollback'=>'rollback'};$rev=filter_var($_POST['revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);if($rev===false)throw new DomainException('نسخه ظاهر نامعتبر است.');h3_shell_mutate($u,num($_POST['theme_id']??null),$rev,$op,$op==='save'?h3_shell_post_config($_POST):null,$_POST['confirmation']??null);flash('عملیات ظاهر سراسری انجام شد.');qs('?admin=site-shell');
    case 'save_settings':
     $title=txt($_POST['site_title']??'',120);$base=clean_base_url($_POST['base_url']??'');if(!str_starts_with($base,'https://')&&!preg_match('~\Ahttp://(?:localhost|127\.0\.0\.1)(?::[0-9]+)?(?:/|\z)~D',$base))throw new DomainException('نشانی تولید باید HTTPS باشد.');
     $footer=txt($_POST['footer']??'',250);$raw=txt($_POST['menu']??'',3200,false);$menu=[];foreach(preg_split('/\R/',$raw) as $line){if(trim($line)==='')continue;$s=slug(trim($line));if(in_array($s,$menu,true)||!one("SELECT id FROM nwcm_content WHERE kind='page' AND slug=? AND published_json IS NOT NULL",[$s]))throw new DomainException('منوی تکراری یا صفحه منتشرنشده');$menu[]=$s;}if(count($menu)>40)throw new DomainException('حداکثر ۴۰ مورد منو');
     tx(function()use($u,$title,$base,$footer,$menu){foreach(['site_title'=>$title,'base_url'=>$base,'footer'=>$footer,'menu'=>$menu] as $k=>$v)set_setting($k,$v);audit($u,'settings.save','site');});flash('تنظیمات ذخیره شد.');qs('?admin=settings');
    case 'create_user':
     $role=txt($_POST['role']??'',10);if(!in_array($role,['editor','viewer'],true))throw new DomainException('نقش غیرمجاز');try{query('INSERT INTO nwcm_users(email,name,password_hash,role) VALUES(?,?,?,?)',[email_address($_POST['email']??''),txt($_POST['name']??'',120),password_hash(password_value($_POST['password']??''),PASSWORD_DEFAULT),$role]);}catch(PDOException $x){if($x->getCode()==='23000')throw new DomainException('ایمیل قبلاً ثبت شده');throw $x;}audit($u,'user.create',$role);flash('کاربر ساخته شد.');qs('?admin=users');
    case 'h5_save_policy':if($section!=='users')throw new DomainException('مسیر دسترسی نامعتبر');h5_save_policy($u,num($_POST['user_id']??null),num($_POST['policy_revision']??null,0),$_POST['caps']??[],$_POST['confirmation']??null);flash('دسترسی ویرایشگر در درخواست بعدی اعمال می‌شود.');qs('?admin=users');
    case 'toggle_user':$id=num($_POST['user_id']??null);query("UPDATE nwcm_users SET status=IF(status='active','disabled','active') WHERE id=? AND role<>'owner'",[$id]);audit($u,'user.toggle',(string)$id);flash('وضعیت کاربر بررسی شد.');qs('?admin=users');
    case 'create_backup':create_backup($u);flash('نسخه پشتیبان سالم ایجاد شد.');qs('?admin=backups');
    case 'restore_backup':backup_restore($u,num($_POST['backup_id']??null),txt($_POST['confirmation']??'',20));flash('داده محتوایی بازیابی شد؛ حساب کاربران محفوظ است.');qs('?admin=backups');
   }
  }catch(DomainException|JsonException $x){$error=$x instanceof DomainException?$x->getMessage():'JSON نامعتبر';if(http_response_code()<400)http_response_code(400);}
  catch(Throwable $x){error_log('NW CMS action: '.get_class($x));$error='عملیات کامل نشد. گزارش سرور را بررسی کنید.';http_response_code(500);}
  if($section==='health'&&$u){nwcm_f2_health_view($u,$error);exit;}
  if(nwcm_f2_customer_route()){nwcm_f2_public_view(nwcm_f2_guard(nwcm_b_customer()),$error);exit;}
  if($section==='extensions'&&$u){nwcm_d_view($u,$error);exit;}
  if($section==='ai'&&allowed($u,'owner')){nwcm_e_admin_view($u,$error);exit;}
  if($section==='browser-bridge'&&allowed($u,'owner'))nwbridge_view($u,$error);
  if($section==='support'&&allowed($u,'owner'))nw_support_view($u,$customer,'owner',$error);
  if($section===''&&($_GET['support']??null)==='1'&&$customer)nw_support_view($u,$customer,'customer',$error);

  if($section==='seo'&&allowed($u,'owner'))nwseo_admin($u,$error);
  if($section==='client-forms'&&allowed($u,'owner'))nwfm_admin($u,$error);
  if($action==='c_pay'){nwcm_b_shop_view(nwcm_b_customer(),$error);exit;}
  if(in_array($section,['commerce-coupons','commerce-reports','commerce-returns'],true)&&$u){nwcm_f1_admin_view($u,$section,$error);exit;}
  if($section==='commerce-payments'&&$u){nwcm_c_admin_view($u,$error);exit;}
  if(str_starts_with($action,'shop_')){nwcm_b_shop_view(nwcm_b_customer(),$error);exit;}
  if(str_starts_with($section,'commerce-')&&$u){nwcm_b_admin_view($u,$section,$error);exit;}
  if($section==='login'||!$u){login_view($error);exit;}
  admin_view($u,$section?:'dashboard',$error);exit;
 }
 if(isset($_GET['media']))media_serve(num($_GET['media']),$u);
 if(isset($_GET['backup_download'])){need($u,'owner');backup_download(num($_GET['backup_download']));}
 if(isset($_GET['theme_css'])){
  $id=num($_GET['theme_css']);if($id!==(int)setting('active_theme')&&!allowed($u,'owner'))problem('یافت نشد','قالب در دسترس نیست.',404);
  $t=nw_theme_validate(obj(theme_row($id)['theme_json']));header('Content-Type: text/css; charset=utf-8');echo ':root{';foreach(['background','surface','text','muted','accent'] as $k)echo '--nwth-'.$k.':'.$t['settings'][$k].';';echo '}';exit;
 }
 if(isset($_GET['theme_preview'])){need($u,'owner');$id=num($_GET['theme_preview']);$t=nw_theme_validate(obj(theme_row($id)['theme_json']));$p=$t['pages'][0];foreach($t['pages'] as $candidate)if($candidate['slug']==='home')$p=$candidate;public_view(['title'=>$p['title'],'blocks'=>$p['blocks']],'page',$p['slug'],true,$id);exit;}
 if(isset($_GET['preview'])){need($u,'read');$r=content_row(num($_GET['preview']));public_view(obj($r['draft_json']),$r['kind'],$r['slug'],true);exit;}
 if($section!==''){if(!$u){login_view(null);exit;}if($section==='login')qs('?admin=dashboard');if($section==='health'){nwcm_f2_health_view($u);exit;}if($section==='security'){nw_g2_security_view($u);exit;}if($section==='ai'){nwcm_e_admin_view($u);exit;}if($section==='extensions'){nwcm_d_view($u);exit;}if($section==='seo')nwseo_admin($u);if($section==='browser-bridge'){if(count($_GET)!==1)problem('اتصال مرورگر','مسیر نامعتبر.',404);nwbridge_view($u);}if($section==='support'){if(array_diff(array_keys($_GET),['admin','ticket'])!==[])problem('پشتیبانی','مسیر نامعتبر.',404);nw_support_view($u,$customer,'owner');}if($section==='client-forms')nwfm_admin($u);if(in_array($section,['commerce-coupons','commerce-reports','commerce-returns'],true)){nwcm_f1_admin_view($u,$section);exit;}if($section==='commerce-payments'){nwcm_c_admin_view($u);exit;}if(str_starts_with($section,'commerce-')){nwcm_b_admin_view($u,$section,null);exit;}admin_view($u,$section,null);exit;}
 if(array_key_exists('support',$_GET)){if(($_GET['support']??null)!=='1'||array_diff(array_keys($_GET),['support','ticket'])!==[])problem('پشتیبانی','مسیر نامعتبر.',404);if(!$customer)qs('?customer=login');nw_support_view($u,$customer,'customer');}
 if(isset($_GET['ai'])){nwcm_e_public_view($customer);exit;}
 if(nwcm_f2_customer_route()){nwcm_f2_public_view($customer);exit;}
 if(isset($_GET['shop'])||isset($_GET['product'])||isset($_GET['cart'])||isset($_GET['customer'])||isset($_GET['order'])){nwcm_b_shop_view($customer);exit;}
 if(isset($_GET['sitemap']))nw_seo_sitemap();
 if(isset($_GET['robots']))nw_seo_robots();
 $kind=isset($_GET['post'])?'post':'page';$s=slug($_GET[$kind]??'home');$r=one('SELECT * FROM nwcm_content WHERE kind=? AND slug=? AND published_json IS NOT NULL'.h12_public_sql(),[$kind,$s]);if(!$r)problem('صفحه پیدا نشد','این صفحه در دسترس عمومی نیست.',404);public_view(obj($r['published_json']),$kind,$s);
}catch(DomainException|JsonException $x){problem('درخواست نامعتبر',$x instanceof DomainException?$x->getMessage():'ساختار داده نامعتبر است.',http_response_code()>=400?http_response_code():400);}
catch(Throwable $x){error_log('NW CMS: '.get_class($x));problem('خطای موقت','خطایی در سامانه رخ داده است. گزارش سرور را بررسی کنید.',500);}
