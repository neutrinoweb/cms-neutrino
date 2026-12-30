<?php
declare(strict_types=1);
// H9 owner-only SEO tools; no external fetch, no arbitrary upload or executable content.
const NWGSC_KEY='h9_google_verification';
const NWSEO_BATCH=20;
function nwgsc_name(mixed $v):string{
 if(!is_string($v)||!preg_match('/\Agoogle[a-f0-9]{16}\.html\z/D',$v))throw new DomainException('نام فایل تأیید Google معتبر نیست. فایل اصلی دانلودشده را بدون تغییر انتخاب کنید.');
 return $v;
}
function nwgsc_bytes(string $name,mixed $v):string{
 nwgsc_name($name);if(!is_string($v)||strlen($v)>256||!in_array($v,['google-site-verification: '.$name,'google-site-verification: '.$name."\n",'google-site-verification: '.$name."\r\n"],true))throw new DomainException('محتوای فایل با نام Google مطابقت ندارد؛ فقط متن اصلی یک‌خطی مجاز است.');
 return $v;
}
function nwgsc_state(bool $lock=false):array{
 $r=one('SELECT value_json FROM nwcm_settings WHERE key_name=?'.($lock?' FOR UPDATE':''),[NWGSC_KEY]);
 if(!$r)return ['revision'=>0,'file'=>null];
 $s=obj($r['value_json']);if(array_keys($s)!==['revision','file']||!is_int($s['revision'])||$s['revision']<1)throw new DomainException('تنظیمات تأیید نیازمند بررسی است.');
 if($s['file']!==null){$f=$s['file'];if(!is_array($f)||array_keys($f)!==['name','bytes','base','sha256','saved_at']||!is_string($f['base'])||clean_base_url($f['base'])!==$f['base']||!is_int($f['saved_at'])||$f['saved_at']<1||!is_string($f['sha256'])||!hash_equals($f['sha256'],hash('sha256',nwgsc_bytes(nwgsc_name($f['name']),$f['bytes']))))throw new DomainException('تنظیمات تأیید نیازمند بررسی است.');}
 return $s;
}
function nwgsc_collision(string $name):bool{
 if(NW_PUBLIC==='')return true;$p=NW_PUBLIC.'/'.nwgsc_name($name);clearstatcache(true,$p);return is_link($p)||file_exists($p);
}
function nwgsc_mutate(array $u,string $op,int $rev,mixed $confirm,?string $name=null,?string $bytes=null):array{
 need($u,'owner');if(!in_array($op,['save','delete'],true)||$confirm!==($op==='save'?'GSC_PUBLISH':'GSC_REMOVE'))throw new DomainException('تأیید صریح لازم است.');
 if($op==='save'){nwgsc_bytes(nwgsc_name($name),$bytes);if(nwgsc_collision($name))throw new DomainException('فایلی با این نام در public موجود است؛ سیستم آن را بازنویسی نمی‌کند.');}
 // Owner row + existing setting row; first creation protected by site-wide settings lock row.
 return tx(function()use($u,$op,$rev,$name,$bytes){
  $r=one('SELECT id,role,status FROM nwcm_users WHERE id=? FOR UPDATE',[(int)$u['id']]);if(!$r||$r['role']!=='owner'||$r['status']!=='active'){http_response_code(403);throw new DomainException('مالک فعال لازم است.');}
  $baseRow=one('SELECT value_json FROM nwcm_settings WHERE key_name=? FOR UPDATE',['base_url']);
  if(!$baseRow)throw new DomainException('نشانی پایه سایت موجود نیست.');$base=clean_base_url(json_decode($baseRow['value_json'],true,16,JSON_THROW_ON_ERROR));$s=nwgsc_state(true);
  if($s['revision']!==$rev){http_response_code(409);throw new DomainException('نسخه تنظیمات تغییر کرده است؛ بازخوانی کنید.');}
  if($op==='delete'){if(!$s['file']||$name!==$s['file']['name'])throw new DomainException('درخواست حذف با فایل ثبت‌شده یکسان نیست.');$s['file']=null;}
  else{if(nwgsc_collision($name))throw new DomainException('فایل عمومی موجود است؛ بازنویسی انجام نشد.');$s['file']=['name'=>$name,'bytes'=>$bytes,'base'=>$base,'sha256'=>hash('sha256',$bytes),'saved_at'=>time()];}
  $s['revision']++;set_setting(NWGSC_KEY,$s);audit($u,'seo.google.'.$op,'verification-file');return $s;
 });
}
function nwgsc_request_origin(string $base):bool{
 $p=parse_url($base);$host=$_SERVER['HTTP_HOST']??null;if(!is_string($host)||strlen($host)>255)return false;
 $expected=strtolower($p['host']??'');$port=$p['port']??null;$default=($p['scheme']??'')==='https'?443:80;$seen=strtolower($host);
 if((($p['scheme']??'')==='https')!==https())return false;
 if($port!==null&&$port!==$default)return $seen===$expected.':'.$port;
 return $seen===$expected||$seen===$expected.':'.$default;
}
function nwgsc_http(?string $path):void{
 if(!is_string($path)||!preg_match('~(?:^|/)(google[a-f0-9]{16}\.html)\z~D',$path,$m))return;
 $name=$m[1];$base=nw_seo_base();$method=$_SERVER['REQUEST_METHOD']??'GET';
 if(!in_array($method,['GET','HEAD'],true)){header('Allow: GET, HEAD');http_response_code(405);exit;}
 if($_GET!==[]||$base===null||!nwgsc_request_origin($base)||$path!==rtrim((string)(parse_url($base,PHP_URL_PATH)??''),'/').'/'.$name||nwgsc_collision($name)){http_response_code(404);exit;}
 try{$f=nwgsc_state()['file'];}catch(DomainException|JsonException $x){http_response_code(404);exit;}
 if(!$f||$f['name']!==$name||$f['base']!==$base){http_response_code(404);exit;}
 // Exact safe bytes; no session, redirect, HTML/script or physical file write.
 header('Content-Type: text/html; charset=utf-8');header('X-Robots-Tag: noindex, nofollow');header('Cache-Control: no-store');header('Content-Length: '.strlen($f['bytes']));
 if($method==='GET')echo $f['bytes'];exit;
}
function nwgsc_action(array $u,string $action):never{
 if($action==='seo_google_save'){
  $tmp=upload_tmp('google_file',256);$f=$_FILES['google_file'];$name=nwgsc_name($f['name']??null);
  if(isset($f['full_path'])&&$f['full_path']!==$name)throw new DomainException('مسیر پوشه یا نام فایل نامعتبر است.');
  $bytes=file_get_contents($tmp,false,null,0,257);nwgsc_mutate($u,'save',num($_POST['seo_revision']??null,0),$_POST['confirmation']??null,$name,$bytes);
 }elseif($action==='seo_google_delete')nwgsc_mutate($u,'delete',num($_POST['seo_revision']??null,0),$_POST['confirmation']??null,nwgsc_name($_POST['google_name']??null));
 else throw new DomainException('عملیات نامعتبر');
 flash('تنظیم فایل عمومی Google تغییر کرد؛ تأیید نهایی در Search Console جداست.');qs('?admin=seo');
}
function nwseo_owner(array $u):void{need($u,'owner');}
function nwseo_active():bool{return nwcm_d_capability_enabled('seo-insights');}
function nwseo_registry_link(array $cfg):void{echo '<div class="panel"><h3>'.e($cfg['label']).'</h3><p>تحلیل محتوای منتشرشده، پیوندها، تصاویر و راهنمای عملی؛ بدون تماس خارجی.</p><a class="button" href="?admin=seo">باز کردن مرکز سئو</a></div>';}
function nwseo_issue(array &$issues,string $level,string $code,string $text):void{if(count($issues)<34)$issues[]=['level'=>$level,'code'=>$code,'text'=>$text];elseif(count($issues)===34)$issues[]=['level'=>'note','code'=>'issue-cap','text'=>'تعداد یافته‌های این مسیر به سقف گزارش رسیده؛ موارد اضافی فهرست نشده‌اند.'];}
function nwseo_link(string $href):?bool{
 static $cache=[];if(array_key_exists($href,$cache))return $cache[$href];if(count($cache)>=300)return null;
 if($href==='?shop=1')return $cache[$href]=nwcm_b_enabled();
 if(preg_match('/\A\?(page|post|product)=([a-z0-9-]{1,80})\z/D',$href,$m))return $cache[$href]=nw_seo_resource_public($m[1],$m[2]);
 if(preg_match('/\A\?nw_form=([a-z0-9-]{1,64})\z/D',$href,$m))return $cache[$href]=(bool)(nwfm_settings()&&one('SELECT id FROM nwcm_forms WHERE slug=? AND enabled=1',[$m[1]]));
 return null; // No remote URL fetch, anchor or protected-route checks.
}
function nwseo_media(int $id):?bool{
 static $cache=[];if(array_key_exists($id,$cache))return $cache[$id];if(count($cache)>=300)return null;
 $r=one('SELECT * FROM nwcm_media WHERE id=?',[$id]);if(!$r)return $cache[$id]=false;
 $key=$r['storage_key']??null;$dir=NW_PRIVATE.'/media';if(!is_string($key)||!preg_match('/\A[a-f0-9]{64}\z/D',$key)||is_link($dir)||!is_dir($dir))return $cache[$id]=false;$p=$dir.'/'.$key.'.webp';
 return $cache[$id]=is_file($p)&&!is_link($p)&&(int)$r['size_bytes']===filesize($p)&&(bool)(one('SELECT m.media_id FROM nwcm_media_refs m JOIN nwcm_content c ON c.id=m.content_id WHERE m.media_id=? AND c.published_json IS NOT NULL'.h12_public_sql('c').' LIMIT 1',[$id])||nwcm_b_media_public($id)||h3_shell_logo_public($id));
}
function nwseo_markup(string $html,array &$issues):array{
 $m=['h1'=>0,'headings'=>0,'images'=>0,'links'=>0,'unchecked_links'=>0];
 if(!class_exists('DOMDocument')){nwseo_issue($issues,'note','dom','افزونه PHP DOM موجود نیست؛ تحلیل ساختار خروجی HTML اجرا نشد.');return $m;}
 $d=new DOMDocument();$prev=libxml_use_internal_errors(true);
 try{$d->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}
 finally{libxml_clear_errors();libxml_use_internal_errors($prev);}
 $xp=new DOMXPath($d);$last=0;
 foreach($xp->query('//h1|//h2|//h3|//h4|//h5|//h6') as $h){$n=(int)substr($h->nodeName,1);$m['headings']++;if($n===1)$m['h1']++;if($last&&$n>$last+1)nwseo_issue($issues,'warn','heading-gap','پرش از H'.$last.' به H'.$n.'؛ سلسله‌مراتب عنوان‌ها را مرور کنید.');if(trim($h->textContent)==='')nwseo_issue($issues,'warn','heading-empty','عنوان خالی در ساختار محتوا.');$last=$n;}
 if($m['h1']!==1)nwseo_issue($issues,'warn','h1','تعداد H1 در محتوای اصلی '.$m['h1'].'؛ ساختار عنوان اصلی را بررسی کنید.');
 $seen=[];foreach($xp->query('//img') as $im){$m['images']++;$src=$im->getAttribute('src');$alt=trim($im->getAttribute('alt'));if($alt==='')nwseo_issue($issues,'warn','alt','تصویر بدون متن جایگزین؛ اگر صرفاً تزئینی نیست توضیح معنادار وارد کنید.');elseif(preg_match('/\A(?:image|photo|picture|تصویر|عکس|img)(?:[\s0-9_.-]*)\z/ui',$alt))nwseo_issue($issues,'note','alt-generic','متن جایگزین عمومی است؛ نقش تصویر را توضیح دهید.');if(preg_match('/\A\?media=([1-9][0-9]{0,9})\z/D',$src,$x)&&!isset($seen[$src])){$seen[$src]=true;if(count($seen)<=80){$ok=nwseo_media((int)$x[1]);if($ok===false)nwseo_issue($issues,'critical','media','رسانه '.$x[1].' در مسیر عمومی محتوای منتشرشده در دسترس نیست یا فایل ناقص است.');elseif($ok===null&&!in_array('media-budget',array_column($issues,'code'),true))nwseo_issue($issues,'note','media-budget','سقف کل بررسی رسانه این صفحه گزارش رسیده؛ برخی موارد بررسی نشدند.');}}}
 $links=[];foreach($xp->query('//a[@href]') as $a){$href=$a->getAttribute('href');$m['links']++;if(isset($links[$href]))continue;$links[$href]=true;if(count($links)>100){$m['unchecked_links']++;continue;}$ok=nwseo_link($href);if($ok===false)nwseo_issue($issues,'critical','link','پیوند داخلی منتشرشده در دسترس نیست: '.$href);elseif($ok===null)$m['unchecked_links']++;}
 if(count($seen)>80||count($links)>100)nwseo_issue($issues,'note','limit','سقف بررسی پیوند/رسانه در این مسیر رسیده است؛ همه موارد بررسی نشدند.');
 return $m;
}
function nwseo_analyze(array $r,string $site,array $posts,array $catalog):array{
 $kind=$r['kind'];$slug=$r['slug'];$issues=[];$canonical='';$title='';$description='';$html='';$structured='not-applicable';$valid=false;
 try{$canonical=nw_seo_url($kind,$slug);$valid=$canonical!==''&&nw_seo_canonical_allowed($canonical);}catch(DomainException){}
 if(!$valid)nwseo_issue($issues,'critical','canonical','نشانی canonical معتبر وجود ندارد؛ تنظیم نشانی دقیق سایت و نامک را بررسی کنید.');elseif($kind==='page'&&!h12_public_page_index($slug)){$valid=false;$canonical='';nwseo_issue($issues,'note','owner-noindex','مالک Noindex را فعال کرده است؛ صفحه عمومی است اما خارج از sitemap.');}
 try{
 if($kind==='product'){
  $p=nwcm_b_public_product($slug);if(!$p)throw new DomainException('not public');
  $title=$p['title'];$description=mb_substr($p['description'],0,300);$html='<h1>'.e($title).'</h1>'.nw_theme_render_blocks([['type'=>'product-detail','title'=>'معرفی محصول']],[],fn(int $id)=>'?media='.$id,['product'=>$p]);
  foreach(rows('SELECT media_id FROM nwcm_b_product_media WHERE product_id=? ORDER BY sort_order LIMIT 81',[$p['id']]) as $v)$html.='<img src="?media='.e($v['media_id']).'" alt="'.e($title).'">';
  $html.='<h2>انتخاب گونه</h2>';$structured='absent';nwseo_issue($issues,'note','product-schema','رندر فعلی Product JSON-LD ندارد؛ قیمت و موجودی قابل مشاهده جایگزین داده ساختاریافته نیستند.');
  if($p['media_id']===null)nwseo_issue($issues,'warn','product-image','محصول تصویر اصلی ندارد.');
 }else{
  $d=content_doc(obj($r['published_json']));$title=$d['title'];$description=$d['description'];$html='<h1>'.e($title).'</h1>'.nw_theme_render_blocks($d['blocks'],$posts,fn(int $id)=>'?media='.$id,['products'=>$catalog]);
 }
 }catch(DomainException|JsonException){nwseo_issue($issues,'critical','document','داده منتشرشده معتبر یا قابل نمایش نیست. ویرایش و انتشار اصلاح‌شده لازم است.');$valid=false;}
 $titleLen=mb_strlen($title.' | '.$site);$descLen=mb_strlen($description);
 if(trim($title)==='')nwseo_issue($issues,'critical','title','عنوان محتوای منتشرشده خالی است.');
 elseif($titleLen<25||$titleLen>70)nwseo_issue($issues,'note','title-length','عنوان کامل '.$titleLen.' نویسه است؛ وضوح و اختصار را بررسی کنید.');
 if(trim($description)==='')nwseo_issue($issues,'warn','description','توضیح متای محتوا خالی است؛ خلاصه اختصاصی بنویسید.');
 elseif($descLen<70||$descLen>170)nwseo_issue($issues,'note','description-length','توضیح متا '.$descLen.' نویسه است؛ خلاصه روشن و اختصاصی را بررسی کنید.');
 $metrics=nwseo_markup($html,$issues);
 return ['kind'=>$kind,'slug'=>$slug,'id'=>(int)$r['id'],'title'=>$title,'title_length'=>$titleLen,'description_length'=>$descLen,'canonical'=>$canonical,'expected_indexable'=>$valid,'expected_sitemap'=>$canonical!==''&&$valid,'structured_data'=>$structured,'metrics'=>$metrics,'issues'=>$issues];
}
function nwseo_batch(string $kind,int $page):array{
 if(!in_array($kind,['all','page','post','product'],true)||$page<1||$page>2501)throw new DomainException('فیلتر یا صفحه نامعتبر');
 $commerce=nwcm_b_enabled();$parts=[];$args=[];
 if($kind!=='product'){$q="SELECT id,kind,slug,published_json FROM nwcm_content WHERE published_json IS NOT NULL AND kind IN ('page','post')".h12_public_sql();if($kind!=='all'){$q.=' AND kind=?';$args[]=$kind;}$parts[]=$q;}
 if($commerce&&in_array($kind,['all','product'],true))$parts[]="SELECT p.id,'product' kind,p.slug,NULL published_json FROM nwcm_b_products p JOIN nwcm_b_categories c ON c.id=p.category_id WHERE p.status='published' AND c.status='active' AND EXISTS(SELECT 1 FROM nwcm_b_variants v WHERE v.product_id=p.id AND v.status='active')";
 $total=0;$items=[];if($parts){$sql=implode(' UNION ALL ',$parts);$total=(int)val('SELECT COUNT(*) FROM ('.$sql.') nwseo_rows',$args);$data=rows('SELECT * FROM ('.$sql.') nwseo_rows ORDER BY kind,id LIMIT '.NWSEO_BATCH.' OFFSET '.(($page-1)*NWSEO_BATCH),$args);$site=h3_shell_title();$sharedError=false;try{$posts=blog_posts();}catch(DomainException|JsonException){$posts=[];$sharedError=true;}$catalog=$commerce?nwcm_b_catalog():[];foreach($data as $r){$result=nwseo_analyze($r,$site,$posts,$catalog);if($sharedError&&$r['kind']!=='product')nwseo_issue($result['issues'],'critical','shared-blog','حداقل یک نوشته منتشرشده نامعتبر است؛ رندر مشترک ممکن است شکست بخورد.');$items[]=$result;}}
 $names=[];foreach($items as $i=>$row)if($row['title']!=='')$names[$row['title']][]=$i;foreach($names as $idx)if(count($idx)>1)foreach($idx as $i)nwseo_issue($items[$i]['issues'],'warn','title-duplicate','عنوان تکراری میان مسیرهای همین دسته بررسی؛ عنوان اختصاصی بنویسید.');
 return ['total'=>$total,'page'=>$page,'items'=>$items,'kind'=>$kind,'sitemap_over_limit'=>$total>50000,'commerce'=>$commerce];
}
function nwseo_filtered(array $items,string $severity):array{
 if($severity==='all')return $items;
 if(!in_array($severity,['critical','warn','note','clean'],true))throw new DomainException('فیلتر نامعتبر');
 return array_values(array_filter($items,fn($r)=>$severity==='clean'?$r['issues']===[]:in_array($severity,array_column($r['issues'],'level'),true)));
}
function nwseo_csv_cell(mixed $v):string{$s=(string)$v;return preg_match('/\A[\s\x00-\x1f]*[=+@-]/u',$s)?"'".$s:$s;}
function nwseo_export(array $items):never{
 header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="neutrino-seo-audit.csv"');header('Cache-Control: no-store');
 $out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['kind','slug','title','canonical','expected_indexable','expected_sitemap','title_chars','meta_chars','issues'],',','"','');
 foreach($items as $r)fputcsv($out,array_map('nwseo_csv_cell',[$r['kind'],$r['slug'],$r['title'],$r['canonical'],$r['expected_indexable']?'yes':'no',$r['expected_sitemap']?'yes':'no',$r['title_length'],$r['description_length'],implode(' | ',array_column($r['issues'],'text'))]),',','"','');fclose($out);exit;
}
function nwseo_admin(array $u,?string $error=null):never{
 nwseo_owner($u);$kind=is_string($_GET['seo_kind']??null)?$_GET['seo_kind']:'all';$severity=is_string($_GET['seo_level']??null)?$_GET['seo_level']:'all';$page=num($_GET['seo_page']??1,1,2501);
 if(!in_array($severity,['all','critical','warn','note','clean'],true))throw new DomainException('فیلتر نامعتبر');$active=nwseo_active();$batch=$active?nwseo_batch($kind,$page):null;$items=$batch?nwseo_filtered($batch['items'],$severity):[];
 if(isset($_GET['seo_export'])){if(!$active){http_response_code(403);throw new DomainException('افزونه تحلیل فعال نیست.');}nwseo_export($items);}
 admin_shell($u,'seo','مرکز سئو و Search Console',$error);
 echo '<section class="panel h9-seo-panel h9-seo-verification"><div class="panel-head"><div><span class="eyebrow">SEARCH CONSOLE / OWNERSHIP</span><h2>تأیید مالکیت Google با فایل HTML</h2><p class="muted">فایل اصلی Google را انتخاب کنید. فقط همان متن یک‌خطی در نشانی ریشه عمومی ارائه می‌شود؛ هیچ فایل اجرایی روی هاست ذخیره نمی‌شود. تأیید Google را خودتان در Search Console انجام دهید.</p></div></div>';
 $s=nwgsc_state();$f=$s['file'];if($f){$local=$f['base']===nw_seo_base()&&!nwgsc_collision($f['name']);echo '<p class="badge '.($local?'':'gray').'">'.($local?'ثبت شده؛ مسیر را باز و بررسی کنید، تأیید Google نامعلوم':'نشانی پایه تغییر کرده یا فایل فیزیکی تداخل دارد').'</p><p><a href="'.e($f['base'].'/'.$f['name']).'" target="_blank" rel="noopener" dir="ltr">'.e($f['base'].'/'.$f['name']).'</a></p>';form_open('?admin=seo');hidden('seo_revision',$s['revision']);hidden('google_name',$f['name']);echo '<label class="check"><input type="checkbox" name="confirmation" value="GSC_REMOVE" required> حذف فایل متعلق به این تنظیم ممکن است تأیید مالکیت را از بین ببرد.</label>';button('seo_google_delete','حذف فایل ثبت‌شده','danger');echo '</form>';}
 else echo '<p class="muted">هیچ فایل Google در CMS ثبت نشده است.</p>';
 form_open('?admin=seo','enctype="multipart/form-data"');hidden('seo_revision',$s['revision']);echo '<label class="field h9-seo-upload"><span>فایل HTML اصلی Google</span><input type="file" name="google_file" accept=".html,text/html" required></label><label class="check"><input type="checkbox" name="confirmation" value="GSC_PUBLISH" required> '.($f?'فایل فعلی را با فایل جدید جایگزین می‌کنم؛ ممکن است تأیید قبلی از دست برود.':'مالکیت انتشار عمومی این فایل را تأیید می‌کنم.').'</label>';button('seo_google_save',$f?'جایگزینی فایل تأیید':'ثبت و ارائه فایل عمومی','primary');echo '</form><p><a href="https://search.google.com/search-console" target="_blank" rel="noopener">باز کردن Search Console</a> · <a href="?sitemap=1" target="_blank" rel="noopener">نقشه سایت</a> · <a href="?robots=1" target="_blank" rel="noopener">robots.txt</a></p></section>';
 if(!$active){echo '<section class="panel"><h2>تحلیل‌گر سئو</h2><p>افزونه امضاشده SEO Insights را از مدیریت افزونه‌ها نصب و فعال کنید. فایل Google به صورت مستقل محفوظ می‌ماند.</p><a class="button" href="?admin=extensions">مدیریت افزونه‌ها</a></section>';admin_end();exit;}
 echo '<section class="panel h9-seo-panel"><div class="panel-head"><div><span class="eyebrow">ON-SITE AUDIT / LIVE CONTENT</span><h2>تحلیل محتوای منتشرشده</h2><p class="muted">داده محلی و HTML تولیدشده از renderer محتوا؛ بدون crawler خارجی. طول‌ها توصیه تحریریه هستند، نه معیار ثابت Google. canonical و sitemap مورد انتظار از تنظیمات؛ وضعیت ایندکس یا رتبه نامعلوم. بررسی حداکثر ۲۰ مسیر در هر صفحه.</p></div></div>';
 $counts=['critical'=>0,'warn'=>0,'note'=>0];foreach($batch['items'] as $r)foreach($r['issues'] as $i)$counts[$i['level']]++;
 echo '<div class="h9-seo-stats"><div><small>مسیرهای انتخاب‌شده</small><b>'.e($batch['total']).'</b></div><div><small>بحرانی در این صفحه</small><b>'.e($counts['critical']).'</b></div><div><small>هشدار در این صفحه</small><b>'.e($counts['warn']).'</b></div><div><small>پیشنهاد در این صفحه</small><b>'.e($counts['note']).'</b></div></div>';
 if($batch['sitemap_over_limit'])echo '<p class="notice error">تعداد مسیرهای فیلترشده بیش از سقف sitemap است؛ تقسیم نقشه لازم است.</p>';
 echo '<form method="get" class="inline-create"><input type="hidden" name="admin" value="seo">';select_field('seo_kind','نوع محتوا',['all'=>'همه','page'=>'برگه','post'=>'نوشته','product'=>'محصول'],$kind);select_field('seo_level','یافته همین صفحه',['all'=>'همه','critical'=>'بحرانی','warn'=>'هشدار','note'=>'پیشنهاد','clean'=>'بدون یافته'],$severity);echo '<button class="button primary">بررسی</button></form>';
 $q='?admin=seo&seo_kind='.rawurlencode($kind).'&seo_level='.rawurlencode($severity).'&seo_page=';echo '<div class="h9-seo-tools"><span>صفحه '.e($page).' | '.e(count($items)).' نتیجه پس از فیلتر</span><a class="button" href="'.e($q.$page.'&seo_export=1').'">خروجی CSV همین صفحه</a></div>';
 foreach($items as $r){$edit='?admin='.($r['kind']==='product'?'commerce-products':($r['kind']==='page'?'pages':'posts')).'&edit='.$r['id'];echo '<article class="h9-seo-row"><div class="h9-seo-rowhead"><div><b>'.e($r['title']?:$r['slug']).'</b><small dir="ltr">'.e($r['kind'].' / '.$r['slug']).'</small></div><a class="button" href="'.e($edit).'">ویرایش</a><a class="button" href="'.e('?'.$r['kind'].'='.$r['slug']).'" target="_blank" rel="noopener">مشاهده عمومی</a></div><p class="muted">عنوان '.e($r['title_length']).' نویسه · متا '.e($r['description_length']).' · H1 '.e($r['metrics']['h1']).' · تصاویر '.e($r['metrics']['images']).' · پیوندها '.e($r['metrics']['links']).' ('.e($r['metrics']['unchecked_links']).' بررسی‌نشده) · '.($r['expected_indexable']?'قابل ایندکس مورد انتظار':(in_array('owner-noindex',array_column($r['issues'],'code'),true)?'Noindex (تنظیم مالک)':'نیازمند بررسی canonical')).' · '.($r['expected_sitemap']?'عضو مورد انتظار sitemap':'خارج از sitemap').'</p><code dir="ltr">'.e($r['canonical']).'</code>';
 if(!$r['issues'])echo '<p class="muted">هیچ یافته‌ای در کنترل‌های اجراشده نیست؛ تضمین رتبه نیست.</p>';
 else{echo '<ul>';foreach($r['issues'] as $i)echo '<li class="h9-seo-'.e($i['level']).'"><b>'.e(['critical'=>'بحرانی','warn'=>'هشدار','note'=>'پیشنهاد'][$i['level']]).'</b> '.e($i['text']).'</li>';echo '</ul>';}echo '</article>';}
 if(!$items)echo '<p class="muted">موردی در این صفحه/فیلتر نیست.</p>';echo '<div class="h9-seo-tools">';
 if($page>1)echo '<a class="button" href="'.e($q.($page-1)).'">صفحه قبل</a>';
 if($page*NWSEO_BATCH<$batch['total']&&$page<2501)echo '<a class="button" href="'.e($q.($page+1)).'">صفحه بعد</a>';
 echo '</div><p class="muted">راهنما: بررسی نگارش، داده ساختاریافته، Core Web Vitals، لینک خارجی، نمایش Google، و ایندکس واقعی جداگانه لازم است. تغییرات فقط از ویرایشگر و انتشار صریح اعمال می‌شوند.</p></section>';admin_end();exit;
}
