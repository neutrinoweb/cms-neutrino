<?php
declare(strict_types=1);
/** H6: trusted first-party handler; NW-SIGNED/1 packages contain only typed settings. */
const NW_NOTICE_CAP='site-notice';
const NW_NOTICE_ID='nw-site-notice';
const NW_NOTICE_KEY='h6_site_notice';
function nw_notice_plain(mixed $v,int $max,bool $req=true):string{
 $s=txt($v,$max,$req);if(preg_match('/[<>\x00-\x1f\x7f]/',$s))throw new DomainException('متن اطلاعیه نامعتبر است.');return $s;
}
function nw_notice_scopes(bool $shop):array{return ['home'=>'فقط خانه','pages'=>'همه برگه‌ها','posts'=>'فقط مقاله‌ها','content'=>'برگه‌ها و مقاله‌ها']+($shop?['catalog'=>'فقط ویترین و صفحه محصول','all-public'=>'محتوا و ویترین عمومی']:[]);}
function nw_notice_validate(array $d,array $cfg,bool $refs=false):array{
 $keys=['title','body','scope','tone','link_slug','link_label'];if(count($d)!==count($keys)||array_diff($keys,array_keys($d)))throw new DomainException('ساختار اطلاعیه نامعتبر است.');
 $title=nw_notice_plain($d['title'],60);$body=nw_notice_plain($d['body'],(int)$cfg['max_chars']);$scope=$d['scope'];$tone=$d['tone'];if(!is_string($scope)||!isset(nw_notice_scopes((bool)$cfg['allow_shop'])[$scope])||!is_string($tone)||!in_array($tone,['info','success','warning'],true))throw new DomainException('محدوده یا رنگ اطلاعیه نامعتبر');
 $slug=$d['link_slug'];$label=nw_notice_plain($d['link_label'],40,false);if(!is_string($slug)||($slug===''&&$label!=='')||($slug!==''&&$label===''))throw new DomainException('عنوان و مقصد پیوند باید با هم ثبت شوند.');
 if($slug!==''){slug($slug);if($refs&&!one("SELECT id FROM nwcm_content WHERE kind='page' AND slug=? AND published_json IS NOT NULL",[$slug]))throw new DomainException('فقط نشانی برگه منتشرشده مجاز است.');}
 return ['title'=>$title,'body'=>$body,'scope'=>$scope,'tone'=>$tone,'link_slug'=>$slug,'link_label'=>$label];
}
function nw_notice_state(bool $lock=false):array{
 $r=one('SELECT value_json FROM nwcm_settings WHERE key_name=?'.($lock?' FOR UPDATE':''),[NW_NOTICE_KEY]);if(!$r)return ['schema'=>1,'revision'=>0,'draft'=>null,'published'=>null];
 $s=obj($r['value_json']);if(count($s)!==4||array_diff(['schema','revision','draft','published'],array_keys($s))||($s['schema']??null)!==1||!is_int($s['revision']??null)||$s['revision']<1||strlen(j($s))>8192)throw new DomainException('داده اطلاعیه نیازمند بررسی است.');
 // Structural validation against maximum core limits. Active package policy checked separately; updates never silently truncate data.
 $all=['max_chars'=>100,'allow_shop'=>true];foreach(['draft','published'] as $k)if($s[$k]!==null){if(!is_array($s[$k]))throw new DomainException('داده اطلاعیه نامعتبر');$s[$k]=nw_notice_validate($s[$k],$all);}
 return $s;
}
function nw_notice_policy():?array{return nwcm_d_active_settings(NW_NOTICE_CAP);}
function nw_notice_mutate(array $u,string $op,int $expected,array $payload,mixed $confirmation):void{
 need($u,'owner');if(!in_array($op,['save','publish','withdraw','reset'],true)||$confirmation!==strtoupper('NOTICE_'.$op))throw new DomainException('عملیات اطلاعیه را صریحاً تأیید کنید.');
 nwcm_d_lock(function()use($u,$op,$expected,$payload){tx(function()use($u,$op,$expected,$payload){
  $r=one("SELECT s.status,p.manifest_json FROM nwcm_d_module_state s JOIN nwcm_d_packages p ON p.id=s.active_package WHERE s.module_key=? FOR UPDATE",[NW_NOTICE_ID]);if(!$r||$r['status']!=='active')throw new DomainException('ابتدا افزونه معتبر را فعال کنید.');$m=obj($r['manifest_json']);nwcm_d_assert_key($m,'module');
  $cfg=nw_notice_policy();if(!$cfg)throw new DomainException('افزونه اطلاعیه معتبر یا فعال نیست.');$s=nw_notice_state(true);
  if($s['revision']!==$expected){http_response_code(409);throw new DomainException('نسخه اطلاعیه تغییر کرده؛ دوباره بارگیری کنید.');}
  if($op==='save')$s['draft']=nw_notice_validate($payload,$cfg,true);
  elseif($op==='publish'){if(!$s['draft'])throw new DomainException('پیش‌نویس ثبت نشده است.');$s['published']=nw_notice_validate($s['draft'],$cfg,true);}
  elseif($op==='withdraw')$s['published']=null;
  else{$s['draft']=$s['published'];}
  $s['revision']++;set_setting(NW_NOTICE_KEY,$s);audit($u,'notice.'.$op,(string)$s['revision']);
 });});
}
function nw_notice_visible(array $d,string $kind,string $slug):bool{
 return match($d['scope']){'home'=>$kind==='page'&&$slug==='home','pages'=>$kind==='page','posts'=>$kind==='post','content'=>in_array($kind,['page','post'],true),'catalog'=>$kind==='catalog','all-public'=>in_array($kind,['page','post','catalog'],true),default=>false};
}
function nw_notice_render(array $cfg,array $context):void{
 // Registered slot only called on public content and catalogue/product. Never on previews, accounts, cart, checkout, or API.
 try{$s=nw_notice_state();$d=$s['published'];if($d===null)return;$d=nw_notice_validate($d,$cfg);if(!nw_notice_visible($d,$context['kind'],$context['slug']))return;}
 catch(Throwable $ex){return;}
 echo '<aside class="nw-site-notice nw-site-notice--'.e($d['tone']).'" aria-label="اطلاعیه سایت"><div class="nw-site-notice-copy"><small>اطلاعیه</small><strong>'.e($d['title']).'</strong><p>'.e($d['body']).'</p></div>';
 if($d['link_slug']!==''&&one("SELECT id FROM nwcm_content WHERE kind='page' AND slug=? AND published_json IS NOT NULL".h12_public_sql(),[$d['link_slug']]))echo '<a class="nw-site-notice-link" href="?page='.e(rawurlencode($d['link_slug'])).'">'.e($d['link_label']).'</a>';
 echo '</aside>';
}
function nw_notice_owner_view(array $cfg):void{
 $s=nw_notice_state();$d=$s['draft']??['title'=>'','body'=>'','scope'=>'home','tone'=>'info','link_slug'=>'','link_label'=>''];$live=$s['published'];$canPublish=false;
 if($s['draft'])try{nw_notice_validate($s['draft'],$cfg,true);$canPublish=true;}catch(DomainException $ex){}
 echo '<section class="panel" id="site-notice-settings"><div class="panel-head"><div><span class="eyebrow">SIGNED MODULE / SITE NOTICE</span><h2>'.e($cfg['label']).'</h2><p class="muted">اطلاعیه واقعی در صفحه عمومی؛ ذخیره پیش‌نویس هیچ تغییری در سایت نمی‌دهد. فعال‌سازی مجدد بسته معتبر ممکن است اطلاعیه قبلی را دوباره نمایش دهد؛ برای توقف دائمی انتشار، ابتدا آن را لغو کنید.</p></div><span class="badge">'.($live?'نسخه منتشرشده دارد':'بدون انتشار').' · نسخه '.e($s['revision']).'</span></div>';
 if($live){echo '<div class="notice"><b>نسخه منتشرشده:</b> '.e($live['title']).' · '.e($live['body']).'</div>';try{nw_notice_validate($live,$cfg);}catch(DomainException $ex){echo '<p class="notice error">نسخه قبلی با محدودیت بسته فعال سازگار نیست؛ نمایش عمومی متوقف است. پیش‌نویس را اصلاح و منتشر کنید.</p>';}}
 form_open('?admin=extensions');hidden('notice_revision',$s['revision']);echo '<div class="fields">';input('title','عنوان',$d['title'],'text','required maxlength="60"');input('body','پیام کوتاه',$d['body'],'text','required maxlength="'.e($cfg['max_chars']).'"');select_field('scope','محدوده نمایش',nw_notice_scopes((bool)$cfg['allow_shop']),$d['scope']);select_field('tone','نوع اطلاعیه',['info'=>'اطلاع‌رسانی','success'=>'خبر خوب','warning'=>'هشدار'],$d['tone']);$links=[''=>'بدون پیوند'];foreach(rows("SELECT slug,published_json FROM nwcm_content WHERE kind='page' AND published_json IS NOT NULL".h12_public_sql()." ORDER BY id LIMIT 200") as $p)$links[$p['slug']]=content_doc(obj($p['published_json']))['title'];if($d['link_slug']!==''&&!isset($links[$d['link_slug']])&&one("SELECT id FROM nwcm_content WHERE kind='page' AND slug=? AND published_json IS NOT NULL",[$d['link_slug']]))$links[$d['link_slug']]=$d['link_slug'].' (موقتاً غیرفعال)';select_field('link_slug','برگه مقصد (اختیاری)',$links,$d['link_slug']);input('link_label','متن پیوند (اختیاری)',$d['link_label'],'text','maxlength="40"');echo '</div><label class="check"><input type="checkbox" name="confirmation" value="NOTICE_SAVE" required> ثبت پیش‌نویس را تأیید می‌کنم.</label>';button('d_notice_save','ذخیره پیش‌نویس','primary');echo '</form><div class="grid-2">';
 foreach(['publish'=>'انتشار نسخه ذخیره‌شده','withdraw'=>'لغو انتشار','reset'=>'بازگردانی پیش‌نویس به نسخه منتشرشده'] as $op=>$label){if(($op==='publish'&&!$canPublish)||($op==='withdraw'&&!$live)||($op==='reset'&&$s['draft']===$live))continue;form_open('?admin=extensions');hidden('notice_revision',$s['revision']);echo '<label class="check"><input type="checkbox" name="confirmation" value="NOTICE_'.strtoupper($op).'" required> '.e($label).' را تأیید می‌کنم.</label>';button('d_notice_'.$op,$label,$op==='withdraw'?'danger':'');echo '</form>';}
 echo '</div></section>';
}
