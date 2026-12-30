<?php
declare(strict_types=1);
// H5: explicit per-editor mutation capabilities. No change to legacy read visibility.
const NW_H5_CAPS=['edit_page','publish_page','edit_post','publish_post','upload_media'];
function h5_policy_key(int $uid):string{if($uid<1)throw new DomainException('کاربر نامعتبر');return 'h5_editor_policy_'.$uid;}
function h5_default():array{return ['version'=>1,'revision'=>0,'caps'=>array_fill_keys(NW_H5_CAPS,true)];}
function h5_policy_parse(array $p):array{
 if(array_diff(array_keys($p),['version','revision','caps'])||count($p)!==3||($p['version']??null)!==1||!is_int($p['revision']??null)||$p['revision']<1||!is_array($p['caps']??null)||count($p['caps'])!==count(NW_H5_CAPS)||array_diff(array_keys($p['caps']),NW_H5_CAPS))throw new DomainException('ساختار دسترسی ویرایشگر نیازمند بررسی است.');
 $caps=[];foreach(NW_H5_CAPS as $k){if(!is_bool($p['caps'][$k]??null))throw new DomainException('مقدار دسترسی نامعتبر است.');$caps[$k]=$p['caps'][$k];}
 if(($caps['publish_page']&&!$caps['edit_page'])||($caps['publish_post']&&!$caps['edit_post']))throw new DomainException('انتشار به اجازه ویرایش همان نوع محتوا نیاز دارد.');
 return ['version'=>1,'revision'=>$p['revision'],'caps'=>$caps];
}
function h5_policy(int $uid,bool $lock=false):array{
 $r=one('SELECT value_json FROM nwcm_settings WHERE key_name=?'.($lock?' FOR UPDATE':''),[h5_policy_key($uid)]);
 return $r?h5_policy_parse(obj($r['value_json'])):h5_default();
}
function h5_cap(string $kind,bool $publish=false):string{if(!in_array($kind,['page','post'],true))throw new DomainException('نوع محتوا نامعتبر');return ($publish?'publish_':'edit_').$kind;}
function h5_can(?array $u,string $cap):bool{
 if(!$u||!in_array($cap,NW_H5_CAPS,true))return false;
 if($u['role']==='owner')return true;if($u['role']!=='editor'||($u['status']??'active')!=='active')return false;
 try{return h5_policy(num($u['id']))['caps'][$cap];}catch(DomainException|JsonException $ex){return false;}
}
function h5_need(?array $u,string $cap):void{if(!h5_can($u,$cap)){http_response_code(403);throw new DomainException('این عملیات در دسترسی فعلی شما فعال نیست.');}}
// Must be called inside transaction. Same user row locks policy mutation and protected writes.
function h5_lock(array $u,string $cap):void{
 $r=one('SELECT id,role,status FROM nwcm_users WHERE id=? FOR UPDATE',[num($u['id']??null)]);
 if(!$r||$r['status']!=='active'||!in_array($cap,NW_H5_CAPS,true)||($r['role']!=='owner'&&($r['role']!=='editor'||!h5_policy((int)$r['id'],true)['caps'][$cap]))){http_response_code(403);throw new DomainException('این عملیات در دسترسی فعلی شما فعال نیست.');}
}
function h5_save_policy(array $u,int $uid,int $expected,mixed $selected,mixed $confirmation):void{
 need($u,'owner');if($confirmation!=='APPLY_EDITOR_POLICY'||!is_array($selected)||!array_is_list($selected)||count($selected)>count(NW_H5_CAPS)||count(array_unique($selected,SORT_REGULAR))!==count($selected))throw new DomainException('تأیید یا فهرست دسترسی نامعتبر است.');
 foreach($selected as $v)if(!is_string($v)||!in_array($v,NW_H5_CAPS,true))throw new DomainException('دسترسی ناشناخته');
 $caps=array_fill_keys(NW_H5_CAPS,false);foreach($selected as $v)$caps[$v]=true;
 tx(function()use($u,$uid,$expected,$caps){
  $r=one('SELECT id,role,status FROM nwcm_users WHERE id=? FOR UPDATE',[$uid]);if(!$r||$r['role']!=='editor'||$uid===(int)$u['id']){http_response_code(403);throw new DomainException('تنظیم فقط برای حساب ویرایشگر است.');}
  $current=h5_policy($uid,true);if($expected!==$current['revision']){http_response_code(409);throw new DomainException('دسترسی تغییر کرده؛ دوباره صفحه را باز کنید.');}
  $next=h5_policy_parse(['version'=>1,'revision'=>$expected+1,'caps'=>$caps]);set_setting(h5_policy_key($uid),$next);audit($u,'editor.policy.save','user:'.$uid.' rev:'.$next['revision'].' caps:'.implode(',',array_keys(array_filter($caps))));
 });
}

// H12 lifecycle markers are deliberately outside the editable content document.
// A missing marker preserves the H11.1 semantics. Existence of a hide marker is fail-closed in public SQL.
function h12_hide_key(int $id):string{return 'h12_hide_'.$id;}
function h12_index_key(int $id):string{return 'h12_noindex_'.$id;}
function h12_tomb_key(string $slug):string{return 'h12_tomb_'.hash('sha256',slug($slug));}
function h12_public_sql(string $alias='nwcm_content'):string{
 if(!in_array($alias,['nwcm_content','c'],true))throw new LogicException('content alias');
 return " AND ($alias.kind<>'page' OR NOT EXISTS (SELECT 1 FROM nwcm_settings h12s WHERE h12s.key_name=CONCAT('h12_hide_', $alias.id)))";
}
function h12_index_sql(string $alias='nwcm_content'):string{if(!in_array($alias,['nwcm_content','c'],true))throw new LogicException('content alias');return " AND ($alias.kind<>'page' OR NOT EXISTS (SELECT 1 FROM nwcm_settings h12i WHERE h12i.key_name=CONCAT('h12_noindex_', $alias.id)))";}
function h12_page_status(array $r):array{
 if($r['kind']!=='page')return ['visibility'=>'active','previous'=>'active','index'=>true,'generation'=>0];
 $id=(int)$r['id'];$m=setting(h12_hide_key($id),null);$i=setting(h12_index_key($id),null);$g=setting('h12_gen_'.$id,0);
 if(!is_int($g)||$g<0)throw new DomainException('نسخه سیاست صفحه نامعتبر است.');
 if($m!==null&&(!is_array($m)||count($m)!==3||array_diff(['slug','visibility','previous'],array_keys($m))||$m['slug']!==$r['slug']||!in_array($m['visibility'],['suspended','trash'],true)||!in_array($m['previous'],['active','suspended'],true)))throw new DomainException('وضعیت صفحه نیازمند بررسی است.');
 if($i!==null&&$i!==$r['slug'])throw new DomainException('سیاست ایندکس صفحه نیازمند بررسی است.');
 return ['visibility'=>$m['visibility']??'active','previous'=>$m['previous']??'active','index'=>$i===null,'generation'=>$g];
}
function h12_public_page_index(string $slug):bool{$r=one("SELECT id FROM nwcm_content WHERE kind='page' AND slug=?",[$slug]);return $r!==null&&!one('SELECT key_name FROM nwcm_settings WHERE key_name=?',[h12_index_key((int)$r['id'])]);}
function h12_forget_marker(string $key):void{query('DELETE FROM nwcm_settings WHERE key_name=?',[$key]);}
function h12_trash_guard(array $r):void{if($r['kind']==='page'&&h12_page_status($r)['visibility']==='trash')throw new DomainException('ابتدا برگه را از زباله‌دان بازیابی کنید.');}
function h12_slug_available(string $slug):void{if(one('SELECT key_name FROM nwcm_settings WHERE key_name=? FOR UPDATE',[h12_tomb_key($slug)]))throw new DomainException('نشانی حذف‌شده محفوظ است؛ نشانی جدید انتخاب کنید.');}
function h12_owner_lock(array $u):void{need($u,'owner');$r=one('SELECT id,role,status FROM nwcm_users WHERE id=? FOR UPDATE',[num($u['id']??null)]);if(!$r||$r['role']!=='owner'||$r['status']!=='active'){http_response_code(403);throw new DomainException('فقط مالک فعال.');}}
function h12_has_link(mixed $v,string $slug,bool $plain=false):bool{
 if(is_array($v)){foreach($v as $x)if(h12_has_link($x,$slug,$plain))return true;return false;}
 if(!is_string($v))return false;
 return ($plain&&$v===$slug)||preg_match('~(?:[?&]page=|/page/)'.preg_quote($slug,'~').'(?![a-z0-9-])~i',$v)===1;
}
function h12_refuse_dependencies(int $id,string $slug):void{
 // Scan retained drafts/publications and their revision history; never rewrite another document.
 // Bounds make an overly large archive fail closed rather than silently skip a link.
 $sources=[
 ['SELECT id,draft_json,published_json FROM nwcm_content WHERE id<>? LIMIT 20001 FOR UPDATE',[$id],['draft_json','published_json'],'محتوای دیگر'],
 ['SELECT doc_json FROM nwcm_revisions WHERE content_id<>? LIMIT 20001 FOR UPDATE',[$id],['doc_json'],'تاریخچه محتوای دیگر'],
 ['SELECT theme_json FROM nwcm_themes LIMIT 20001 FOR UPDATE',[],['theme_json'],'قالب نصب‌شده']
 ];
  $bytes=0;foreach($sources as [$sql,$args,$keys,$label]){$scan=query($sql,$args);$n=0;while($r=$scan->fetch()){if(++$n>20000)throw new DomainException('اسکن وابستگی بیش از سقف است؛ حذف متوقف شد.');foreach($keys as $k){if($r[$k]===null)continue;$bytes+=strlen($r[$k]);if($bytes>64*1024*1024)throw new DomainException('حجم بررسی وابستگی بیش از سقف ایمن است؛ حذف متوقف شد.');$doc=obj($r[$k]);if(h12_has_link($doc,$slug)||($k==='theme_json'&&in_array($slug,array_column($doc['pages']??[],'slug'),true)))throw new DomainException('وابستگی باقی است: '.$label.'؛ ابتدا پیوند یا الگو را بررسی کنید.');}}}
 $settings=query("SELECT key_name,value_json FROM nwcm_settings WHERE key_name='menu' OR key_name LIKE 'h3_shell_%' OR key_name LIKE 'h4_autosave_user_%' OR key_name LIKE 'g4_%' OR key_name LIKE '%notice%' OR key_name LIKE 'h10_image_plans_%' LIMIT 20001 FOR UPDATE");
 $n=0;while($sr=$settings->fetch()){if(++$n>20000||($bytes+=strlen((string)$sr['value_json']))>64*1024*1024)throw new DomainException('اسکن تنظیمات بیش از سقف ایمن است.');$key=$sr['key_name'];$data=json_decode((string)$sr['value_json'],true,40,JSON_THROW_ON_ERROR);if(str_starts_with($key,'h10_image_plans_'))foreach($data as $plan)if(($plan['target']['kind']??null)==='page'&&(int)($plan['target']['id']??0)===$id)throw new DomainException('طرح استودیو تصویر این برگه هنوز موجود است؛ ابتدا آن را تسویه و حذف کنید.');if(h12_has_link($data,$slug,true))throw new DomainException('وابستگی باقی است: تنظیمات منو، الگو یا نسخه موقت؛ ابتدا بررسی کنید.');}
}
function h12_page_action(array $u,int $id,int $expected,int $generation,string $slug,string $op,mixed $confirmation):void{
 need($u,'owner');$slug=slug($slug);if(!in_array($op,['index','noindex','suspend','resume','trash','restore','delete'],true))throw new DomainException('عملیات صفحه ناشناخته است.');
 tx(function()use($u,$id,$expected,$generation,$slug,$op,$confirmation){h12_owner_lock($u);$r=one('SELECT * FROM nwcm_content WHERE id=? FOR UPDATE',[$id]);if(!$r||$r['kind']!=='page'||$r['slug']!==$slug||(int)$r['revision']!==$expected){http_response_code(409);throw new DomainException('هویت یا نسخه برگه تغییر کرده است.');}$st=h12_page_status($r);if($st['generation']!==$generation){http_response_code(409);throw new DomainException('سیاست برگه تغییر کرده است؛ بازخوانی کنید.');}
 if($slug==='home'&&in_array($op,['suspend','resume','trash','restore','delete'],true))throw new DomainException('برگه خانه قابل تعلیق یا حذف نیست.');
 $key=h12_hide_key($id);$ikey=h12_index_key($id);$gkey='h12_gen_'.$id;$state=$st['visibility'];
 if(in_array($op,['index','noindex'],true)){if($state==='trash')throw new DomainException('ابتدا برگه را بازیابی کنید.');if($op==='index')h12_forget_marker($ikey);else set_setting($ikey,$slug);}
 elseif($op==='suspend'){if($state!=='active')throw new DomainException('وضعیت برگه تغییر کرده.');set_setting($key,['slug'=>$slug,'visibility'=>'suspended','previous'=>'active']);}
 elseif($op==='resume'){if($state!=='suspended')throw new DomainException('برگه معلق نیست.');h12_forget_marker($key);}
 elseif($op==='trash'){if($state==='trash')throw new DomainException('برگه در زباله‌دان است.');if($confirmation!=='TRASH')throw new DomainException('تأیید انتقال به زباله‌دان لازم است.');set_setting($key,['slug'=>$slug,'visibility'=>'trash','previous'=>$state]);}
 elseif($op==='restore'){if($state!=='trash')throw new DomainException('برگه در زباله‌دان نیست.');if($st['previous']==='suspended')set_setting($key,['slug'=>$slug,'visibility'=>'suspended','previous'=>'active']);else h12_forget_marker($key);}
 else {if($state!=='trash'||$confirmation!=='DELETE')throw new DomainException('فقط برگه زباله‌دان با عبارت دقیق DELETE قابل حذف دائمی است.');h12_refuse_dependencies($id,$slug);set_setting(h12_tomb_key($slug),['slug'=>$slug,'deleted_id'=>$id,'deleted_at'=>gmdate('c')]);query('DELETE FROM nwcm_content WHERE id=?',[$id]);h12_forget_marker($key);h12_forget_marker($ikey);h12_forget_marker($gkey);audit($u,'page.delete',$id.' '.$slug);return;}
 set_setting($gkey,$generation+1);audit($u,'page.'.$op,$id.' '.$slug);
 });
}
function h12_backup_markers():array{$out=[];$rows=rows("SELECT key_name,value_json FROM nwcm_settings WHERE key_name LIKE 'h12_hide_%' OR key_name LIKE 'h12_noindex_%' OR key_name LIKE 'h12_gen_%' OR key_name LIKE 'h12_tomb_%' ORDER BY key_name LIMIT 60001");if(count($rows)>60000)throw new DomainException('سقف تنظیمات H12');foreach($rows as $r)$out[$r['key_name']]=json_decode((string)$r['value_json'],true,40,JSON_THROW_ON_ERROR);return $out;}
function h12_validate_backup_markers(mixed $markers,array $content):array{
 if(!is_array($markers)||count($markers)>60000)throw new DomainException('سیاست برگه در بکاپ نامعتبر است.');$byId=[];$slugs=[];foreach($content as $r)if($r['kind']==='page'){$byId[(int)$r['id']]=$r['slug'];$slugs[$r['slug']]=true;}
 foreach($markers as $key=>$v){if(preg_match('/\Ah12_(hide|noindex|gen)_([1-9][0-9]*)\z/D',$key,$m)){$slug=$byId[(int)$m[2]]??null;if(!$slug)throw new DomainException('شناسه سیاست برگه در بکاپ موجود نیست.');if($m[1]==='gen'){if(!is_int($v)||$v<1)throw new DomainException('نسخه سیاست نامعتبر.');}elseif($m[1]==='noindex'){if($v!==$slug)throw new DomainException('سیاست ایندکس نامعتبر.');}elseif(!is_array($v)||count($v)!==3||array_diff(['slug','visibility','previous'],array_keys($v))||$v['slug']!==$slug||$slug==='home'||!in_array($v['visibility'],['trash','suspended'],true)||!in_array($v['previous'],['active','suspended'],true))throw new DomainException('وضعیت برگه نامعتبر.');}
 elseif(is_string($key)&&str_starts_with($key,'h12_tomb_')){if(!is_array($v)||count($v)!==3||array_diff(['slug','deleted_id','deleted_at'],array_keys($v))||!is_int($v['deleted_id'])||$v['deleted_id']<1||!is_string($v['deleted_at'])||$v['slug']==='home'||isset($slugs[$v['slug']])||isset($byId[$v['deleted_id']])||h12_tomb_key($v['slug'])!==$key)throw new DomainException('نشانی محفوظ نامعتبر.');}else throw new DomainException('سیاست ناشناخته در بکاپ.');}
 return $markers;
}
function h12_downgrade_preflight():void{if(one("SELECT key_name FROM nwcm_settings WHERE key_name LIKE 'h12_hide_%' OR key_name LIKE 'h12_noindex_%' OR key_name LIKE 'h12_tomb_%' LIMIT 1"))throw new DomainException('بازگشت به H11.1 امن نیست: سیاست انتشار/نشانی محفوظ فعال است. نسخه H12 را نگه دارید یا پس از بکاپ کامل و تصمیم مالک، وضعیت‌ها را حل کنید.');}

function content_doc(array $x):array{
 foreach(array_keys($x) as $key)if(!in_array($key,['title','description','excerpt','blocks'],true))throw new DomainException('فیلد محتوای ناشناخته');
 return ['title'=>txt($x['title']??'',120),'description'=>txt($x['description']??'',300,false),'excerpt'=>txt($x['excerpt']??'',500,false),'blocks'=>nw_theme_validate_blocks(is_array($x['blocks']??null)?$x['blocks']:throw new DomainException('بلوک نامعتبر'))];
}
function content_row(int $id):array{return one('SELECT * FROM nwcm_content WHERE id=?',[$id])??throw new DomainException('محتوا موجود نیست.');}
function media_ids(array $doc):array{$ids=[];foreach(nw_h2_nodes($doc['blocks']) as $b)if($b['type']==='image')$ids[]=num($b['media_id']);return array_values(array_unique($ids));}
function validate_media_refs(array $doc):void{foreach(media_ids($doc) as $id)if(!one('SELECT id FROM nwcm_media WHERE id=?',[$id]))throw new DomainException('تصویر انتخاب‌شده وجود ندارد.');}
function content_create(array $u,string $kind,string $slug,string $title):int{
 if(!in_array($kind,['page','post'],true))throw new DomainException('نوع نامعتبر');
 h5_need($u,h5_cap($kind));$doc=content_doc(['title'=>$title,'blocks'=>[['type'=>'heading','text'=>$title,'level'=>2]]]);
 try{return tx(function()use($u,$kind,$slug,$doc){h5_lock($u,h5_cap($kind));if($kind==='page')h12_slug_available($slug);query('INSERT INTO nwcm_content(kind,slug,draft_json) VALUES(?,?,?)',[$kind,$slug,j($doc)]);$id=(int)db()->lastInsertId();query('INSERT INTO nwcm_revisions(content_id,rev_num,doc_json,actor) VALUES(?,1,?,?)',[$id,j($doc),$u['id']]);audit($u,'content.create',(string)$id);return $id;});}
 catch(PDOException $x){if($x->getCode()==='23000')throw new DomainException('نشانی قبلاً استفاده شده است.');throw $x;}
}
function content_save(array $u,int $id,int $expected,array $doc):void{
 $kind=content_row($id)['kind'];h5_need($u,h5_cap($kind));$doc=content_doc($doc);validate_media_refs($doc);
 tx(function()use($u,$id,$expected,$doc,$kind){h5_lock($u,h5_cap($kind));$r=one('SELECT revision,kind,slug,id FROM nwcm_content WHERE id=? FOR UPDATE',[$id]);if(!$r||(int)$r['revision']!==$expected){http_response_code(409);throw new DomainException('نسخه تغییر کرده؛ صفحه را تازه‌سازی کنید. تغییر همکار بازنویسی نشد.');}
 h12_trash_guard($r);if($r['kind']==='post'&&nw_h2_has_layout($doc['blocks']))throw new DomainException('چیدمان تو در تو فقط برای برگه‌ها مجاز است.');
 $next=$expected+1;query('UPDATE nwcm_content SET revision=?,draft_json=? WHERE id=?',[$next,j($doc),$id]);query('INSERT INTO nwcm_revisions(content_id,rev_num,doc_json,actor) VALUES(?,?,?,?)',[$id,$next,j($doc),$u['id']]);audit($u,'content.save',(string)$id);});
}
function content_publish(array $u,int $id,int $expected):void{
 $kind=content_row($id)['kind'];h5_need($u,h5_cap($kind,true));tx(function()use($u,$id,$expected,$kind){h5_lock($u,h5_cap($kind,true));$r=one('SELECT * FROM nwcm_content WHERE id=? FOR UPDATE',[$id]);if(!$r||(int)$r['revision']!==$expected){http_response_code(409);throw new DomainException('نسخه نامعتبر یا قدیمی');}$doc=content_doc(obj($r['draft_json']));if($r['kind']==='page'&&h12_page_status($r)['visibility']!=='active')throw new DomainException('ابتدا برگه را فعال کنید؛ نسخه عمومی حفظ شد.');validate_media_refs($doc);if($r['kind']==='post'&&nw_h2_has_layout($doc['blocks']))throw new DomainException('چیدمان تو در تو فقط برای برگه‌ها مجاز است.');
 query('UPDATE nwcm_content SET published_json=draft_json,published_at=UTC_TIMESTAMP() WHERE id=?',[$id]);query('DELETE FROM nwcm_media_refs WHERE content_id=?',[$id]);foreach(media_ids($doc) as $mid)query('INSERT INTO nwcm_media_refs(content_id,media_id) VALUES(?,?)',[$id,$mid]);audit($u,'content.publish',(string)$id);});
}
function content_unpublish(array $u,int $id,int $expected):void{
 $kind=content_row($id)['kind'];h5_need($u,h5_cap($kind,true));tx(function()use($u,$id,$expected,$kind){h5_lock($u,h5_cap($kind,true));$r=one('SELECT id,kind,slug,revision FROM nwcm_content WHERE id=? FOR UPDATE',[$id]);if(!$r||(int)$r['revision']!==$expected)throw new DomainException('نسخه نامعتبر');if($r['kind']==='page'&&h12_page_status($r)['visibility']!=='active')throw new DomainException('ابتدا برگه را فعال کنید؛ نسخه عمومی حفظ شد.');if($r['kind']==='page'&&$r['slug']==='home')throw new DomainException('خانه را نمی‌توان از انتشار خارج کرد.');
 query('UPDATE nwcm_content SET published_json=NULL,published_at=NULL WHERE id=?',[$id]);query('DELETE FROM nwcm_media_refs WHERE content_id=?',[$id]);audit($u,'content.unpublish',(string)$id);});
}
function content_restore_revision(array $u,int $id,int $rev,int $expected):void{h5_need($u,h5_cap(content_row($id)['kind']));$r=one('SELECT doc_json FROM nwcm_revisions WHERE content_id=? AND rev_num=?',[$id,$rev]);if(!$r)throw new DomainException('نسخه پیدا نشد');content_save($u,$id,$expected,obj($r['doc_json']));}
function h13_content_list(string $kind,string $q,string $status,int $page):array{
 if(!in_array($kind,['page','post'],true))throw new DomainException('نوع نامعتبر');$sql='SELECT * FROM nwcm_content WHERE kind=?';$a=[$kind];if($q!==''){$sql.=" AND (JSON_UNQUOTE(JSON_EXTRACT(draft_json,'$.title')) LIKE ? ESCAPE '!' OR slug LIKE ? ESCAPE '!')";$a[]=$a[]=h13_like($q);}
 $visible=h12_public_sql();if($status==='published')$sql.=' AND published_json IS NOT NULL'.$visible;elseif($status==='draft')$sql.=' AND published_json IS NULL'.$visible;
 elseif(in_array($status,['suspended','trash'],true)&&$kind==='page'){$sql.=" AND EXISTS (SELECT 1 FROM nwcm_settings h WHERE h.key_name=CONCAT('h12_hide_',nwcm_content.id) AND JSON_UNQUOTE(JSON_EXTRACT(h.value_json,'$.visibility'))=?)";$a[]=$status;}
 elseif($status==='noindex'&&$kind==='page')$sql.=" AND EXISTS (SELECT 1 FROM nwcm_settings i WHERE i.key_name=CONCAT('h12_noindex_',nwcm_content.id))";elseif($status!=='')throw new DomainException('فیلتر محتوا نامعتبر.');return h13_query($sql,$a,'id DESC',30,$page);
}
function h13_blog_list(string $q,int $page,int $limit):array{
 $sql="SELECT slug,published_json,published_at,id FROM nwcm_content WHERE kind='post' AND published_json IS NOT NULL";$a=[];
 if($q!==''){$sql.=" AND (JSON_UNQUOTE(JSON_EXTRACT(published_json,'$.title')) LIKE ? ESCAPE '!' OR JSON_UNQUOTE(JSON_EXTRACT(published_json,'$.excerpt')) LIKE ? ESCAPE '!' OR slug LIKE ? ESCAPE '!')";$a=array_fill(0,3,h13_like($q));}
 $w=h13_query($sql,$a,'published_at DESC,id DESC',$limit,$page,true);$out=[];foreach($w['rows'] as $r){$d=content_doc(obj($r['published_json']));$out[]=['slug'=>$r['slug'],'title'=>$d['title'],'excerpt'=>$d['excerpt'],'status'=>'published'];}$w['rows']=$out;return $w;
}
function blog_posts():array{$out=[];foreach(rows("SELECT slug,published_json FROM nwcm_content WHERE kind='post' AND published_json IS NOT NULL ORDER BY published_at DESC,id DESC LIMIT 50") as $r){$d=content_doc(obj($r['published_json']));$out[]=['slug'=>$r['slug'],'title'=>$d['title'],'excerpt'=>$d['excerpt'],'status'=>'published'];}return $out;}
function menu_pages():array{$m=setting('menu',[]);if(!is_array($m))return [];$out=[];foreach(array_slice($m,0,40) as $slug){if(!is_string($slug))continue;$r=one("SELECT published_json FROM nwcm_content WHERE kind='page' AND slug=? AND published_json IS NOT NULL".h12_public_sql(),[$slug]);if($r){$d=obj($r['published_json']);$out[]=['slug'=>$slug,'title'=>$d['title']];}}return $out;}
function theme_current():array{$id=setting('active_theme');$r=one('SELECT theme_json FROM nwcm_themes WHERE id=?',[$id]);if(!$r)throw new RuntimeException('Theme unavailable');return nw_theme_validate(obj($r['theme_json']));}
function theme_row(int $id):array{return one('SELECT * FROM nwcm_themes WHERE id=?',[$id])??throw new DomainException('قالب موجود نیست');}
function theme_upload(array $u,string $tmp):void{
 $theme=nw_theme_import($tmp);$doc=j($theme);
 try{query('INSERT INTO nwcm_themes(theme_key,version,name,theme_json,sha256) VALUES(?,?,?,?,?)',[$theme['id'],$theme['version'],$theme['name'],$doc,hash('sha256',$doc)]);}catch(PDOException $x){if($x->getCode()==='23000')throw new DomainException('این نسخه قالب قبلاً نصب شده است.');throw $x;}audit($u,'theme.upload',$theme['id']);
}
function theme_activate(array $u,int $id,bool $seed):void{
 tx(function()use($u,$id,$seed){$locked=one("SELECT value_json FROM nwcm_settings WHERE key_name='active_theme' FOR UPDATE");$prev=(int)json_decode($locked['value_json'],true);$r=theme_row($id);$t=nw_theme_validate(obj($r['theme_json']));if(!hash_equals($r['sha256'],hash('sha256',j($t))))throw new DomainException('هش قالب با داده مطابقت ندارد.');
 if($prev===$id)return;set_setting('active_theme',$id);query('INSERT INTO nwcm_theme_history(theme_id,previous_id,actor) VALUES(?,?,?)',[$id,$prev?:null,$u['id']]);
 // Import only missing page slugs as drafts; existing content and publication untouched.
 if($seed)foreach($t['pages'] as $p){if(one("SELECT id FROM nwcm_content WHERE kind='page' AND slug=?",[$p['slug']])||one('SELECT key_name FROM nwcm_settings WHERE key_name=? FOR UPDATE',[h12_tomb_key($p['slug'])]))continue;$d=content_doc(['title'=>$p['title'],'blocks'=>$p['blocks']]);validate_media_refs($d);query("INSERT INTO nwcm_content(kind,slug,draft_json) VALUES('page',?,?)",[$p['slug'],j($d)]);$cid=(int)db()->lastInsertId();query('INSERT INTO nwcm_revisions(content_id,rev_num,doc_json,actor) VALUES(?,1,?,?)',[$cid,j($d),$u['id']]);}
 audit($u,'theme.activate',(string)$id);});
}
// Copy an active theme's matching layout to the saved DRAFT, never directly to publication.
function theme_page_template(int $themeId,string $slug):?array {
 $r=theme_row($themeId);$t=nw_theme_validate(obj($r['theme_json']));
 if(!hash_equals((string)$r['sha256'],hash('sha256',j($t))))throw new DomainException('هش قالب با داده مطابقت ندارد.');
 foreach($t['pages'] as $page)if($page['slug']===$slug)return ['name'=>$t['name'],'version'=>$t['version'],'page'=>$page];return null;
}
function theme_apply_page_draft(array $u,int $id,int $expected,int $themeId,mixed $confirmation):void {
 h5_need($u,'edit_page');
 if($confirmation!=='REPLACE_DRAFT')throw new DomainException('جایگزینی بلوک‌های پیش‌نویس باید صریحاً تأیید شود.');
 if($themeId<1||$themeId!==(int)setting('active_theme'))throw new DomainException('قالب فعال تغییر کرده؛ صفحه را تازه‌سازی کنید.');
 $r=content_row($id);if($r['kind']!=='page')throw new DomainException('الگوی قالب فقط برای صفحه سایت قابل اعمال است.');
 $template=theme_page_template($themeId,$r['slug']);if(!$template)throw new DomainException('الگوی متناظر این صفحه در قالب فعال وجود ندارد.');
 $doc=content_doc(obj($r['draft_json']));$doc['blocks']=$template['page']['blocks'];
 content_save($u,$id,$expected,$doc); // existing optimistic revision, audit and validation; no publish
}
function theme_rollback(array $u):void{$r=one('SELECT previous_id FROM nwcm_theme_history WHERE theme_id=? ORDER BY id DESC LIMIT 1',[setting('active_theme')]);if(!$r||!$r['previous_id'])throw new DomainException('نسخه قبلی موجود نیست');theme_activate($u,(int)$r['previous_id'],false);}

// Unpublished preview uses the same server grammar and renderer as publication.
function g1_preview_http(?array $u):never{
  if(!post())problem('روش نامعتبر','پیش‌نمایش بوم فقط با درخواست POST مجاز است.',405);
  need($u,'edit');csrf_check();
  $r=content_row(num($_POST['id']??null));h5_need($u,h5_cap($r['kind']));
  if((int)$r['revision']!==num($_POST['revision']??null))problem('نسخه تغییر کرده','پیش از پیش‌نمایش صفحه را تازه‌سازی کنید.',409);
  $raw=$_POST['blocks_json']??'';if(!is_string($raw)||strlen($raw)>NW_THEME_MAX_JSON_BYTES*2)throw new DomainException('حجم پیش‌نمایش نامعتبر');
  $d=content_doc(['title'=>$_POST['title']??'','description'=>$_POST['description']??'','excerpt'=>$_POST['excerpt']??'','blocks'=>obj($raw)]);
  validate_media_refs($d);if($r['kind']==='post'&&nw_h2_has_layout($d['blocks']))throw new DomainException('چیدمان تو در تو فقط برای برگه‌ها مجاز است.');public_view($d,$r['kind'],$r['slug'],true);exit;
 }

// G4 reusable page patterns: isolated copy-on-insert, never shared live references.
const NW_G4_PATTERN_KEY='g4_page_patterns';
function g4_pattern_blocks(array $raw):array{$b=nw_theme_validate_blocks($raw);if(count(nw_h2_nodes($b))<1||count(nw_h2_nodes($b))>20)throw new DomainException('حداکثر ۲۰ بلوک در کل درخت الگو.');return $b;}
function g4_pattern_library():array {
 $lib=setting(NW_G4_PATTERN_KEY,['revision'=>0,'items'=>[]]);
 if(!is_array($lib)||count($lib)!==2||!array_key_exists('revision',$lib)||!array_key_exists('items',$lib)||!is_int($lib['revision'])||$lib['revision']<0||!is_array($lib['items'])||!array_is_list($lib['items'])||count($lib['items'])>30||strlen(j($lib))>1048576)throw new DomainException('کتابخانه الگوها نیازمند بررسی است.');
 $ids=[];$out=[];foreach($lib['items'] as $p){if(!is_array($p)||count($p)!==5||array_diff(['id','name','description','owner','blocks'],array_keys($p))||!is_string($p['id'])||!preg_match('/\A[a-f0-9]{24}\z/D',$p['id'])||isset($ids[$p['id']])||!is_int($p['owner'])||$p['owner']<1||txt($p['name'],80)!==$p['name']||txt($p['description'],180,false)!==$p['description']||!is_array($p['blocks'])||!array_is_list($p['blocks'])||count($p['blocks'])<1||count($p['blocks'])>20||strlen(j($p['blocks']))>32768)throw new DomainException('ساختار الگو نامعتبر است.');$ids[$p['id']]=true;$out[]=['id'=>$p['id'],'name'=>$p['name'],'description'=>$p['description'],'owner'=>$p['owner'],'blocks'=>g4_pattern_blocks($p['blocks'])];}
 return ['revision'=>$lib['revision'],'items'=>$out];
}
function g4_pattern_mutate(array $u,string $op,int $expected,array $payload):array {
 h5_need($u,'edit_page');
 return tx(function()use($u,$op,$expected,$payload){
  h5_lock($u,'edit_page');
  // The installed singleton active_theme row is the serialization lock even before the library exists.
  if(!one("SELECT value_json FROM nwcm_settings WHERE key_name='active_theme' FOR UPDATE"))throw new DomainException('قالب فعال در دسترس نیست.');
  $lib=g4_pattern_library();if($lib['revision']!==$expected){http_response_code(409);throw new DomainException('کتابخانه تغییر کرده؛ دوباره آن را بارگیری کنید.');}
  if($op==='create'){
   if(count($lib['items'])>=30)throw new DomainException('حداکثر ۳۰ الگوی ذخیره‌شده قابل ذخیره است.');
   $name=txt($payload['name']??'',80);$desc=txt($payload['description']??'',180,false);$raw=$payload['blocks']??null;
   if(!is_array($raw)||!array_is_list($raw)||count($raw)<1||count($raw)>20||strlen(j($raw))>32768)throw new DomainException('حداکثر ۲۰ بلوک و ۳۲ کیلوبایت در هر الگو.');
   $blocks=g4_pattern_blocks($raw);validate_media_refs(['blocks'=>$blocks]);$id=bin2hex(random_bytes(12));
   $lib['items'][]=['id'=>$id,'name'=>$name,'description'=>$desc,'owner'=>(int)$u['id'],'blocks'=>$blocks];
  }elseif(in_array($op,['rename','delete'],true)){
   $id=$payload['id']??null;if(!is_string($id)||!preg_match('/\A[a-f0-9]{24}\z/D',$id))throw new DomainException('شناسه الگو نامعتبر است.');
   $idx=array_search($id,array_column($lib['items'],'id'),true);if($idx===false)throw new DomainException('الگو پیدا نشد.');
   if(!allowed($u,'owner')&&(int)$u['id']!==$lib['items'][$idx]['owner']){http_response_code(403);throw new DomainException('فقط سازنده الگو یا مدیر اصلی مجاز است.');}
   if($op==='delete'){if(($payload['confirmation']??null)!=='DELETE_PATTERN')throw new DomainException('حذف باید تأیید شود.');array_splice($lib['items'],$idx,1);}else{$lib['items'][$idx]['name']=txt($payload['name']??'',80);$lib['items'][$idx]['description']=txt($payload['description']??'',180,false);}
  }else throw new DomainException('عملیات الگو نامعتبر است.');
  $lib['revision']++;if(strlen(j($lib))>1048576)throw new DomainException('فضای کتابخانه الگو پر شده است.');set_setting(NW_G4_PATTERN_KEY,$lib);audit($u,'pattern.'.$op,$id);return $lib;
 });
}
function g4_pattern_http(?array $u):never {
 header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Robots-Tag: noindex, nofollow');
 try{if(!post()||count($_GET)!==1) {http_response_code(405);throw new DomainException('روش درخواست نامعتبر است.');}h5_need($u,'edit_page');csrf_check();$op=txt($_POST['operation']??'',12);if($op==='list'){$lib=g4_pattern_library();}else{$raw=$_POST['payload']??null;if(!is_string($raw)||strlen($raw)>65536)throw new DomainException('حجم درخواست نامعتبر است.');$rev=filter_var($_POST['library_revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);if($rev===false)throw new DomainException('نسخه کتابخانه نامعتبر است.');$lib=g4_pattern_mutate($u,$op,$rev,obj($raw));}echo j(['ok'=>true,'library'=>$lib]);}
 catch(DomainException|JsonException $x){if(http_response_code()<400)http_response_code(400);echo j(['ok'=>false,'message'=>$x instanceof DomainException?$x->getMessage():'JSON نامعتبر']);}
 catch(Throwable $x){error_log('NW G4 patterns: '.get_class($x));http_response_code(500);echo j(['ok'=>false,'message'=>'کتابخانه در دسترس نیست.']);}exit;
}

// H3 per-theme site shell: private saved draft, explicit public snapshot, one previous publication.
function h3_shell_key(int $themeId):string{if($themeId<1)throw new DomainException('قالب معتبر نیست.');$theme=one('SELECT theme_key,version,sha256 FROM nwcm_themes WHERE id=?',[$themeId]);if(!$theme||!is_string($theme['sha256'])||!preg_match('/\A[a-f0-9]{64}\z/D',$theme['sha256']))throw new DomainException('هویت قالب معتبر نیست.');return 'h3_shell_'.hash('sha256',j([$themeId,$theme['theme_key'],$theme['version'],$theme['sha256']]));}
function h3_shell_tokens():array{return ['logo_mode'=>['theme','text','media'],'header_layout'=>['standard','compact'],'footer_layout'=>['columns','compact'],'accent'=>['theme','mint','blue','gold','neutral'],'width'=>['theme','narrow','normal','wide'],'radius'=>['theme','compact','rounded']];}
function h3_shell_default():array{return ['enabled'=>false,'title'=>(string)setting('site_title','نوترینو CMS'),'logo_mode'=>'theme','logo_id'=>0,'header_layout'=>'standard','header_menu'=>array_column(menu_pages(),'slug'),'footer_text'=>(string)setting('footer',''),'footer_layout'=>'columns','footer_menu'=>array_column(menu_pages(),'slug'),'accent'=>'theme','width'=>'theme','radius'=>'theme'];}
function h3_shell_validate(array $raw,bool $refs=false):array{
 $keys=['enabled','title','logo_mode','logo_id','header_layout','header_menu','footer_text','footer_layout','footer_menu','accent','width','radius'];if(count($raw)!==count($keys)||array_diff($keys,array_keys($raw))||!is_bool($raw['enabled'])||!is_int($raw['logo_id'])||strlen(j($raw))>16384)throw new DomainException('ساختار ظاهر سراسری نامعتبر است.');
 $out=['enabled'=>$raw['enabled'],'title'=>txt($raw['title'],120),'logo_id'=>$raw['logo_id'],'footer_text'=>txt($raw['footer_text'],250,false)];
 foreach(h3_shell_tokens() as $k=>$allowed){if(!is_string($raw[$k])||!in_array($raw[$k],$allowed,true))throw new DomainException('توکن ظاهر نامعتبر است.');$out[$k]=$raw[$k];}
 if($out['logo_mode']==='media'){if($out['logo_id']<1||$out['logo_id']>2147483647||($refs&&!one('SELECT id FROM nwcm_media WHERE id=?',[$out['logo_id']])))throw new DomainException('تصویر نشان در دسترس نیست.');}elseif($out['logo_id']!==0)throw new DomainException('شناسه نشان با نوع آن سازگار نیست.');
 foreach(['header_menu','footer_menu'] as $k){$list=$raw[$k];if(!is_array($list)||!array_is_list($list)||count($list)>40)throw new DomainException('فهرست پیوندها نامعتبر است.');$out[$k]=[];foreach($list as $v){$v=slug($v);if(in_array($v,$out[$k],true)||($refs&&!one("SELECT id FROM nwcm_content WHERE kind='page' AND slug=? AND published_json IS NOT NULL",[$v])))throw new DomainException('پیوند تکراری یا صفحه منتشرنشده است.');$out[$k][]=$v;}}
 return array_replace(array_fill_keys($keys,null),$out);
}
function h3_shell_state(int $themeId):array{
 $raw=setting(h3_shell_key($themeId),null);if($raw===null)return ['revision'=>0,'draft'=>h3_shell_validate(h3_shell_default()),'published'=>null,'previous'=>null,'has_previous'=>false];
 $keys=['revision','draft','published','previous','has_previous'];if(!is_array($raw)||count($raw)!==5||array_diff($keys,array_keys($raw))||!is_int($raw['revision'])||$raw['revision']<1||!is_bool($raw['has_previous'])||!is_array($raw['draft']))throw new DomainException('ظاهر سراسری نیازمند بررسی است.');
 $p=$raw['published'];$prev=$raw['previous'];if(($p!==null&&!is_array($p))||($prev!==null&&!is_array($prev))||(!$raw['has_previous']&&$prev!==null))throw new DomainException('تاریخچه ظاهر نامعتبر است.');
 return ['revision'=>$raw['revision'],'draft'=>h3_shell_validate($raw['draft']),'published'=>$p===null?null:h3_shell_validate($p),'previous'=>$prev===null?null:h3_shell_validate($prev),'has_previous'=>$raw['has_previous']];
}
function h3_shell_mutate(array $u,int $themeId,int $expected,string $op,?array $config=null,mixed $confirmation=null):array{
 need($u,'owner');return tx(function()use($u,$themeId,$expected,$op,$config,$confirmation){$lock=one("SELECT value_json FROM nwcm_settings WHERE key_name='active_theme' FOR UPDATE");if(!$lock||$themeId!==(int)json_decode($lock['value_json'],true))throw new DomainException('قالب فعال تغییر کرده؛ دوباره بارگیری کنید.');$s=h3_shell_state($themeId);if($s['revision']!==$expected){http_response_code(409);throw new DomainException('ظاهر سراسری تغییر کرده؛ دوباره بارگیری کنید.');}
  if($op==='save'){$s['draft']=h3_shell_validate($config??[],true);}
  elseif($op==='reset_draft'){$s['draft']=h3_shell_validate(h3_shell_default(),true);}
  elseif($op==='publish'){if($confirmation!=='PUBLISH_SHELL')throw new DomainException('انتشار ظاهر سراسری نیاز به تأیید دارد.');$next=h3_shell_validate($s['draft'],true);if($next===$s['published'])return $s;$s['previous']=$s['published'];$s['has_previous']=true;$s['published']=$next;}
  elseif($op==='rollback'){if($confirmation!=='ROLLBACK_SHELL'||!$s['has_previous'])throw new DomainException('بازگشت ظاهر در دسترس یا تأیید نشده است.');$old=$s['previous'];if($old!==null)$old=h3_shell_validate($old,true);$s['previous']=$s['published'];$s['published']=$old;}
  else throw new DomainException('عملیات ظاهر ناشناخته است.');$s['revision']++;set_setting(h3_shell_key($themeId),$s);audit($u,'shell.'.$op,(string)$themeId);return $s;
 });
}
function h3_shell_post_config(array $post):array{
 $enabled=$post['enabled']??null;if(!in_array($enabled,['0','1'],true))throw new DomainException('وضعیت ظاهر نامعتبر است.');$mode=$post['logo_mode']??null;$id=$mode==='media'?num($post['logo_id']??null,1,2147483647):0;$out=['enabled'=>$enabled==='1','title'=>$post['title']??null,'logo_id'=>$id,'footer_text'=>$post['footer_text']??null];foreach(h3_shell_tokens() as $k=>$_)$out[$k]=$post[$k]??null;
 foreach(['header_menu','footer_menu'] as $k){$raw=txt($post[$k]??'',3200,false);$out[$k]=[];foreach(preg_split('/\R/',$raw) as $line)if(trim($line)!=='')$out[$k][]=trim($line);}
 return h3_shell_validate($out,true);
}
function h3_shell_public(?int $themeId=null):?array{
 $active=(int)setting('active_theme');$themeId??=$active;if($themeId!==$active||$themeId<1)return null;
 try{$s=setting(h3_shell_key($themeId),null);if($s===null)return null;if(!is_array($s)||!array_key_exists('published',$s))throw new DomainException('ظاهر عمومی نامعتبر است.');$p=$s['published'];if($p===null)return null;$p=h3_shell_validate($p);return $p['enabled']?$p:null;}catch(Throwable $x){error_log('NW H3 shell invalid: '.get_class($x));return null;}
}
function h3_shell_render_config(?int $themeId=null):?array{
 if(array_key_exists('h3_preview_config',$GLOBALS)){$cfg=$GLOBALS['h3_preview_config'];return is_array($cfg)&&$cfg['enabled']?$cfg:null;}
 return h3_shell_public($themeId);
}
function h3_shell_title(?int $themeId=null):string{return (string)(h3_shell_render_config($themeId)['title']??setting('site_title','نوترینو CMS'));}
function h3_shell_links(array $slugs):array{$out=[];foreach($slugs as $s){$r=one("SELECT published_json FROM nwcm_content WHERE kind='page' AND slug=? AND published_json IS NOT NULL".h12_public_sql(),[$s]);if($r){$d=obj($r['published_json']);$out[]=['slug'=>$s,'title'=>txt($d['title']??'',120)];}}return $out;}
function h3_shell_logo_public(int $id):bool{$p=h3_shell_public();return $p!==null&&$p['logo_mode']==='media'&&$p['logo_id']===$id;}
function h3_shell_preview_http(?array $u):never{
 need($u,'owner');if(!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)||array_diff(array_keys($_GET),['h3_preview','target'])||!is_string($_GET['h3_preview']??null))throw new DomainException('مسیر پیش‌نمایش نامعتبر است.');$kind=$_GET['h3_preview'];$tid=(int)setting('active_theme');$GLOBALS['h3_preview_config']=h3_shell_state($tid)['draft'];header('Cache-Control: no-store');header('X-Robots-Tag: noindex, nofollow');
 if(in_array($kind,['page','post'],true)){$slug=slug($_GET['target']??'');$r=one('SELECT published_json FROM nwcm_content WHERE kind=? AND slug=? AND published_json IS NOT NULL'.h12_public_sql(),[$kind,$slug]);if(!$r){http_response_code(404);throw new DomainException('محتوای عمومی برای پیش‌نمایش در دسترس نیست.');}public_view(obj($r['published_json']),$kind,$slug,true,$tid);exit;}
 if($kind==='shop'){if(isset($_GET['target']))throw new DomainException('مسیر پیش‌نمایش نامعتبر است.');$_GET=['shop'=>'1','h3_preview'=>'shop'];nwcm_b_shop_view(null);exit;}
 if($kind==='product'){$slug=slug($_GET['target']??'');$_GET=['product'=>$slug,'h3_preview'=>'product'];nwcm_b_shop_view(null);exit;}
 throw new DomainException('نوع پیش‌نمایش نامعتبر است.');
}

// H4 private temporary drafts, one per actor/content, bounded and never published automatically.
const NW_H4_AUTOSAVE_MAX_DOC=262144;const NW_H4_AUTOSAVE_MAX_STATE=1048576;const NW_H4_AUTOSAVE_MAX_RECORDS=5;
function h4_cache_key(int $uid):string{if($uid<1)throw new DomainException('کاربر نامعتبر');return 'h4_autosave_user_'.$uid;}
function h4_actor_lock(array $u):int{need($u,'edit');$uid=num($u['id']??null);$r=one('SELECT id,role,status FROM nwcm_users WHERE id=? FOR UPDATE',[$uid]);if(!$r||$r['status']!=='active'||!in_array($r['role'],['owner','editor'],true)){http_response_code(403);throw new DomainException('دسترسی ویرایش فعال نیست.');}return $uid;}
function h4_doc(array $raw,string $kind,bool $refs=true):array{$doc=content_doc($raw);if($kind==='post'&&nw_h2_has_layout($doc['blocks']))throw new DomainException('چیدمان تو در تو در مقاله مجاز نیست.');if(strlen(j($doc))>NW_H4_AUTOSAVE_MAX_DOC)throw new DomainException('حجم نسخه موقت از ۲۵۶ کیلوبایت بیشتر است؛ ذخیره دستی در دسترس است.');if($refs)validate_media_refs($doc);return $doc;}
function h4_hash(array $doc):string{return hash('sha256',j(content_doc($doc)));}
function h4_cache_read(int $uid,int $now):array{
 $raw=setting(h4_cache_key($uid),[]);if(!is_array($raw)||!array_is_list($raw)||count($raw)>NW_H4_AUTOSAVE_MAX_RECORDS||strlen(j($raw))>NW_H4_AUTOSAVE_MAX_STATE)throw new DomainException('نسخه‌های موقت نیازمند بررسی هستند.');$out=[];$ids=[];
 foreach($raw as $p){$keys=['id','kind','slug','base_revision','base_hash','token','updated_at','expires_at','doc'];if(!is_array($p)||count($p)!==count($keys)||array_diff($keys,array_keys($p))||!is_int($p['id'])||$p['id']<1||isset($ids[$p['id']])||!is_int($p['updated_at'])||!is_int($p['expires_at'])||$p['updated_at']<1||$p['expires_at']<=$p['updated_at']||$p['expires_at']-$p['updated_at']>7*86400)throw new DomainException('ساختار نسخه موقت نامعتبر است.');$ids[$p['id']]=true;if($p['expires_at']<=$now)continue;
  if(!in_array($p['kind'],['page','post'],true)||!is_int($p['base_revision'])||$p['base_revision']<1||!is_string($p['base_hash'])||!preg_match('/\A[a-f0-9]{64}\z/D',$p['base_hash'])||!is_string($p['token'])||!preg_match('/\A[a-f0-9]{32}\z/D',$p['token'])||!is_array($p['doc']))throw new DomainException('نسخه موقت نامعتبر است.');$p['slug']=slug($p['slug']);$p['doc']=h4_doc($p['doc'],$p['kind'],false);$out[]=array_replace(array_fill_keys($keys,null),$p);
 }
 if(count($out)!==count($raw))set_setting(h4_cache_key($uid),$out);return $out;
}
function h4_cache_write(int $uid,array $records):void{if(count($records)>NW_H4_AUTOSAVE_MAX_RECORDS||strlen(j($records))>NW_H4_AUTOSAVE_MAX_STATE)throw new DomainException('فضای نسخه‌های موقت پر شده؛ فقط نسخه دلخواه را از فهرست حذف کنید یا دستی ذخیره کنید.');set_setting(h4_cache_key($uid),$records);}
function h4_diff(array $old,array $new):array{$a=content_doc($old);$b=content_doc($new);$fields=[];foreach(['title','description','excerpt','blocks'] as $k)if($a[$k]!==$b[$k])$fields[]=$k;return ['fields'=>$fields,'before_blocks'=>count(nw_h2_nodes($a['blocks'])),'after_blocks'=>count(nw_h2_nodes($b['blocks'])),'before_root'=>count($a['blocks']),'after_root'=>count($b['blocks'])];}
function h4_record_meta(array $r):array{return ['id'=>$r['id'],'kind'=>$r['kind'],'slug'=>$r['slug'],'base_revision'=>$r['base_revision'],'token'=>$r['token'],'updated_at'=>$r['updated_at'],'expires_at'=>$r['expires_at']];}
function h4_cache_response(array $records,array $row,?array $u=null):array{if($u!==null)$records=array_values(array_filter($records,fn($r)=>h5_can($u,h5_cap($r['kind']))));$record=null;foreach($records as $p)if($p['id']===(int)$row['id']&&$p['kind']===$row['kind']&&$p['slug']===$row['slug']){$record=$p;break;}$current=content_doc(obj($row['draft_json']));$resp=['record'=>null,'current_revision'=>(int)$row['revision'],'items'=>array_map('h4_record_meta',$records)];if($record!==null){$resp['record']=h4_record_meta($record)+['doc'=>$record['doc'],'conflict'=>$record['base_revision']!==(int)$row['revision']||!hash_equals($record['base_hash'],h4_hash($current)),'diff'=>h4_diff($current,$record['doc'])];}return $resp;}
function h4_cache_operation(array $u,string $op,int $id,array $payload):array{
 need($u,'edit');if(!in_array($op,['get','save','discard','compare'],true))throw new DomainException('عملیات نسخه موقت نامعتبر است.');
 return tx(function()use($u,$op,$id,$payload){$uid=h4_actor_lock($u);$now=time();$records=h4_cache_read($uid,$now);$idx=array_search($id,array_column($records,'id'),true);$token=$payload['token']??'';if(!is_string($token)||($token!==''&&!preg_match('/\A[a-f0-9]{32}\z/D',$token)))throw new DomainException('شناسه نسخه موقت نامعتبر است.');
  if($op==='discard'){if($idx!==false)h5_lock($u,h5_cap($records[$idx]['kind']));if($idx===false||!hash_equals($records[$idx]['token'],$token)){http_response_code(409);throw new DomainException('نسخه موقت تغییر کرده؛ دوباره بررسی کنید.');}if(($payload['confirmation']??null)!=='DISCARD_AUTOSAVE')throw new DomainException('حذف نسخه موقت باید تأیید شود.');array_splice($records,$idx,1);h4_cache_write($uid,$records);audit($u,'autosave.discard',(string)$id);return ['items'=>array_map('h4_record_meta',array_values(array_filter($records,fn($r)=>h5_can($u,h5_cap($r['kind'])))))];}
  $row=content_row($id);h12_trash_guard($row);h5_lock($u,h5_cap($row['kind']));if(!in_array($row['kind'],['page','post'],true))throw new DomainException('نوع محتوا نامعتبر است.');
  if($op==='compare'){$rev=num($payload['compare_revision']??null);$old=one('SELECT doc_json FROM nwcm_revisions WHERE content_id=? AND rev_num=?',[$id,$rev]);if(!$old)throw new DomainException('نسخه برای مقایسه یافت نشد.');return ['compared_revision'=>$rev,'current_revision'=>(int)$row['revision'],'diff'=>h4_diff(obj($old['doc_json']),obj($row['draft_json']))];}
  if($op==='get')return h4_cache_response($records,$row,$u);
  if(($idx===false&&$token!=='')||($idx!==false&&!hash_equals($records[$idx]['token'],$token))){http_response_code(409);throw new DomainException('نسخه موقت دیگری برای این محتوا وجود دارد؛ دوباره بررسی کنید.');}
  if($idx!==false&&($records[$idx]['kind']!==$row['kind']||$records[$idx]['slug']!==$row['slug'])){http_response_code(409);throw new DomainException('هویت محتوای نسخه موقت تغییر کرده؛ پیش از ادامه آن را بررسی و در صورت نیاز حذف کنید.');}
  $base=num($payload['base_revision']??null);$days=num($payload['days']??null,1,7);if(!in_array($days,[1,3,7],true)||$base>(int)$row['revision'])throw new DomainException('نسخه مبنا یا مدت نگهداری نامعتبر است.');$old=one('SELECT doc_json FROM nwcm_revisions WHERE content_id=? AND rev_num=?',[$id,$base]);if(!$old)throw new DomainException('نسخه مبنا دیگر موجود نیست؛ ذخیره دستی یا بازخوانی را بررسی کنید.');
  $doc=h4_doc(is_array($payload['doc']??null)?$payload['doc']:throw new DomainException('محتوای نسخه موقت نامعتبر است.'),$row['kind']);$p=['id'=>$id,'kind'=>$row['kind'],'slug'=>$row['slug'],'base_revision'=>$base,'base_hash'=>h4_hash(obj($old['doc_json'])),'token'=>bin2hex(random_bytes(16)),'updated_at'=>$now,'expires_at'=>$now+$days*86400,'doc'=>$doc];
  if($idx===false)$records[]=$p;else $records[$idx]=$p;h4_cache_write($uid,$records);return h4_cache_response($records,$row,$u);
 });
}
function h4_cleanup_after_save(array $u,int $id,array $saved,mixed $token):void{
 if(!is_string($token)||!preg_match('/\A[a-f0-9]{32}\z/D',$token))return;try{tx(function()use($u,$id,$saved,$token){$uid=h4_actor_lock($u);$records=h4_cache_read($uid,time());$idx=array_search($id,array_column($records,'id'),true);if($idx===false||!hash_equals($records[$idx]['token'],$token))return;$r=content_row($id);h5_lock($u,h5_cap($r['kind']));if($r['kind']!==$records[$idx]['kind']||$r['slug']!==$records[$idx]['slug']||h4_hash($records[$idx]['doc'])!==h4_hash($saved)||h4_hash(obj($r['draft_json']))!==h4_hash($saved))return;array_splice($records,$idx,1);h4_cache_write($uid,$records);});}catch(Throwable $x){error_log('NW H4 cleanup: '.get_class($x));}
}
function h4_http(?array $u):never{
 header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Robots-Tag: noindex, nofollow');
 try{if(!post()||count($_GET)!==1){http_response_code(405);throw new DomainException('روش درخواست نامعتبر است.');}need($u,'edit');csrf_check();$raw=$_POST['payload']??null;if(!is_string($raw)||strlen($raw)>524288)throw new DomainException('حجم درخواست نسخه موقت نامعتبر است.');$payload=obj($raw);$allowed=['token','confirmation','base_revision','days','doc','compare_revision'];if(array_diff(array_keys($payload),$allowed))throw new DomainException('فیلد نسخه موقت ناشناخته است.');$op=txt($_POST['operation']??'',12);$result=h4_cache_operation($u,$op,num($_POST['id']??null),$payload);echo j(['ok'=>true]+$result);}
 catch(DomainException|JsonException $x){if(http_response_code()<400)http_response_code(400);echo j(['ok'=>false,'message'=>$x instanceof DomainException?$x->getMessage():'JSON نامعتبر']);}
 catch(Throwable $x){error_log('NW H4 autosave: '.get_class($x));http_response_code(500);echo j(['ok'=>false,'message'=>'نسخه موقت در دسترس نیست؛ ذخیره دستی را بررسی کنید.']);}exit;
}
