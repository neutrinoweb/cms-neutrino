<?php
declare(strict_types=1);
const NWCMS_BACKUP_TABLES=[
 'nwcm_themes'=>['id','theme_key','version','name','theme_json','sha256','created_at'],
 'nwcm_theme_history'=>['id','theme_id','previous_id','actor','created_at'],
 'nwcm_content'=>['id','kind','slug','draft_json','published_json','revision','published_at','updated_at'],
 'nwcm_revisions'=>['id','content_id','rev_num','doc_json','actor','created_at'],
 'nwcm_media'=>['id','storage_key','original_name','alt_text','sha256','width','height','size_bytes','created_at'],
 'nwcm_media_refs'=>['content_id','media_id']
];
function backup_path(string $key):string{if(!preg_match('/\A[a-f0-9]{64}\z/D',$key))throw new DomainException('بسته نامعتبر');return private_dir('backups').'/'.$key.'.zip';}
function create_backup(array $u):int{
 $key=bin2hex(random_bytes(32));$path=backup_path($key);$z=new ZipArchive();if($z->open($path,ZipArchive::CREATE|ZipArchive::EXCL)!==true)throw new RuntimeException('Backup unavailable');
 try{
 $snap=tx(function(){
 $data=['format'=>'nwcm-backup','schema'=>1,'created'=>gmdate('c'),'settings'=>[],'tables'=>[]];
 foreach(['site_title','base_url','menu','footer','active_theme'] as $k)$data['settings'][$k]=setting($k);
 $data['settings']['h12_page_lifecycle']=h12_backup_markers();
 foreach(NWCMS_BACKUP_TABLES as $t=>$cols){$n=(int)val("SELECT COUNT(*) FROM $t");if($n>20000)throw new DomainException('داده بیش از سقف بکاپ مرحله A است.');$data['tables'][$t]=rows('SELECT '.implode(',',$cols).' FROM '.$t);}
 $data['settings']['h12_page_lifecycle']=h12_validate_backup_markers($data['settings']['h12_page_lifecycle'],$data['tables']['nwcm_content']);return $data;});
 $total=0;foreach($snap['tables']['nwcm_media'] as $m){$p=media_path($m);if(!is_file($p)||is_link($p)||!hash_equals($m['sha256'],hash_file('sha256',$p)))throw new DomainException('تصویر فاقد سلامت است.');$total+=filesize($p);if($total>64*1024*1024)throw new DomainException('بکاپ تصویر بیش از ۶۴ مگابایت است.');if(!$z->addFile($p,'media/'.$m['storage_key'].'.webp'))throw new RuntimeException('Media backup error');}
 $json=j($snap);if(strlen($json)>16*1024*1024||!$z->addFromString('snapshot.json',$json))throw new DomainException('بکاپ داده بیش از سقف است.');
 if(!$z->close())throw new RuntimeException('Backup close');chmod($path,0600);$hash=hash_file('sha256',$path);$mac=hash_hmac('sha256',$hash,config()['secret']);
 return tx(function()use($u,$key,$hash,$mac,$path){query('INSERT INTO nwcm_backups(storage_key,sha256,mac,size_bytes) VALUES(?,?,?,?)',[$key,$hash,$mac,filesize($path)]);$id=(int)db()->lastInsertId();audit($u,'backup.create',(string)$id);return $id;});
 }catch(Throwable $x){@$z->close();@unlink($path);throw $x;}
}
function checked_backup(int $id):array{
 $r=one('SELECT * FROM nwcm_backups WHERE id=?',[$id]);if(!$r)throw new DomainException('بکاپ پیدا نشد');$p=backup_path($r['storage_key']);
 if(!is_file($p)||is_link($p)||!hash_equals($r['sha256'],hash_file('sha256',$p))||!hash_equals($r['mac'],hash_hmac('sha256',$r['sha256'],config()['secret'])))throw new DomainException('سلامت یا امضای بکاپ معتبر نیست.');
 return [$r,$p];
}
function backup_download(int $id):never{[$r,$p]=checked_backup($id);header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="neutrino-cms-backup-'.$id.'.zip"');header('Content-Length: '.filesize($p));readfile($p);exit;}
function backup_restore(array $u,int $id,string $confirmation):void{
 if($confirmation!=='RESTORE')throw new DomainException('برای بازیابی عبارت RESTORE را وارد کنید.');[$row,$path]=checked_backup($id);$z=new ZipArchive();if($z->open($path,ZipArchive::RDONLY)!==true)throw new DomainException('بسته معتبر نیست');
 try{
 $data=obj($z->getFromName('snapshot.json',16777217));if(($data['format']??null)!=='nwcm-backup'||($data['schema']??null)!==1||array_keys($data['tables']??[])!==array_keys(NWCMS_BACKUP_TABLES))throw new DomainException('ساختار نسخه پشتیبان ناسازگار است.');
 foreach(NWCMS_BACKUP_TABLES as $t=>$cols){foreach($data['tables'][$t] as $r){if(array_keys($r)!==$cols)throw new DomainException('ستون پشتیبان ناسازگار');}}
 foreach($data['tables']['nwcm_themes'] as $t)nw_theme_validate(obj($t['theme_json']));
 foreach($data['tables']['nwcm_content'] as $c){content_doc(obj($c['draft_json']));if($c['published_json']!==null)content_doc(obj($c['published_json']));}
 $h12=isset($data['settings']['h12_page_lifecycle'])?h12_validate_backup_markers($data['settings']['h12_page_lifecycle'],$data['tables']['nwcm_content']):null;if($h12===null&&h12_backup_markers()!==[])throw new DomainException('بازیابی نسخه قدیمی بدون سیاست برگه ممکن است صفحات پنهان را آشکار کند؛ از بکاپ کامل H12 استفاده کنید.');
 foreach($data['tables']['nwcm_media'] as $m){$p=media_path($m);$blob=$z->getFromName('media/'.$m['storage_key'].'.webp',8388609);if(!is_string($blob)||strlen($blob)>8388608||!hash_equals($m['sha256'],hash('sha256',$blob)))throw new DomainException('تصویر بکاپ معتبر نیست.');if(!is_file($p)||is_link($p)||!hash_equals($m['sha256'],hash_file('sha256',$p))){if(is_link($p))throw new DomainException('مسیر ذخیره نامعتبر');$tmp=$p.'.'.bin2hex(random_bytes(8)).'.tmp';if(file_put_contents($tmp,$blob,LOCK_EX)!==strlen($blob))throw new RuntimeException('Restore image');chmod($tmp,0600);if(!rename($tmp,$p))throw new RuntimeException('Restore image unavailable');}}
 // Preserve the current state as another verified snapshot before any destructive DB restore.
 create_backup($u);
 tx(function()use($data,$u,$id,$h12){
 foreach(['nwcm_media_refs','nwcm_revisions','nwcm_theme_history','nwcm_content','nwcm_themes'] as $t)query('DELETE FROM '.$t);
 foreach(['nwcm_themes','nwcm_theme_history','nwcm_content','nwcm_revisions','nwcm_media','nwcm_media_refs'] as $t){$cols=NWCMS_BACKUP_TABLES[$t];$sql='INSERT INTO '.$t.'('.implode(',',$cols).') VALUES('.implode(',',array_fill(0,count($cols),'?')).')';foreach($data['tables'][$t] as $r){if($t==='nwcm_media'&&($existing=one('SELECT storage_key,sha256 FROM nwcm_media WHERE id=?',[$r['id']]))){if($existing['storage_key']!==$r['storage_key']||$existing['sha256']!==$r['sha256'])throw new DomainException('شناسه رسانه با فایل موجود سازگار نیست.');continue;}query($sql,array_values($r));}}
 foreach(['site_title','base_url','menu','footer','active_theme'] as $k)set_setting($k,$data['settings'][$k]);if($h12!==null){foreach(h12_backup_markers() as $key=>$v)h12_forget_marker($key);foreach($h12 as $key=>$v)set_setting($key,$v);}audit($u,'backup.restore',(string)$id);
 });
 }finally{$z->close();}
}
