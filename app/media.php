<?php
declare(strict_types=1);
function upload_tmp(string $field,int $limit):string{
 $f=$_FILES[$field]??null;if(!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])||!is_int($f['size']??null)||$f['size']<1||$f['size']>$limit)throw new DomainException('فایل آپلودشده معتبر یا در اندازه مجاز نیست.');return $f['tmp_name'];
}
function media_prepare_webp(string $data,string $path):array{
 if(strlen($data)<1||strlen($data)>8*1024*1024)throw new DomainException('حجم تصویر نامعتبر');$type=(new finfo(FILEINFO_MIME_TYPE))->buffer($data);$i=@getimagesizefromstring($data);
 if(!in_array($type,['image/png','image/jpeg','image/webp'],true)||!is_array($i)||$i[0]<1||$i[1]<1||$i[0]*$i[1]>20000000||$i[0]>8000||$i[1]>8000)throw new DomainException('فقط PNG/JPEG/WebP معتبر؛ حداکثر ۲۰ مگاپیکسل.');
 if(is_file($path)||is_link($path))throw new DomainException('تصویر موقت قبلاً موجود است.');$im=@imagecreatefromstring($data);if(!$im)throw new DomainException('تصویر خوانده نشد.');$temp=$path.'.'.bin2hex(random_bytes(8)).'.tmp';
 try{if(!imagewebp($im,$temp,85)||!is_file($temp)||filesize($temp)<1||filesize($temp)>8*1024*1024)throw new DomainException('خروجی تصویر نامعتبر است.');chmod($temp,0600);if(!rename($temp,$path))throw new RuntimeException('Media unavailable');return ['path'=>$path,'sha'=>hash_file('sha256',$path),'width'=>$i[0],'height'=>$i[1],'bytes'=>filesize($path)];}
 catch(Throwable $x){@unlink($temp);@unlink($path);throw $x;}finally{imagedestroy($im);}
}
function media_insert_prepared(array $u,string $key,string $name,string $alt,array $image):int{
 h5_lock($u,'upload_media');query('INSERT INTO nwcm_media(storage_key,original_name,alt_text,sha256,width,height,size_bytes) VALUES(?,?,?,?,?,?,?)',[$key,$name,$alt,$image['sha'],$image['width'],$image['height'],$image['bytes']]);$id=(int)db()->lastInsertId();audit($u,'media.upload',(string)$id);return $id;
}
function media_upload(array $u,string $tmp,string $name,string $alt):int{
 h5_need($u,'upload_media');$data=@file_get_contents($tmp);if(!is_string($data))throw new DomainException('تصویر خوانده نشد.');$key=bin2hex(random_bytes(32));$path=private_dir('media').'/'.$key.'.webp';$image=media_prepare_webp($data,$path);
 try{return tx(fn()=>media_insert_prepared($u,$key,$name,$alt,$image));}catch(Throwable $x){@unlink($path);throw $x;}
}
function media_path(array $r):string{$k=$r['storage_key'];if(!is_string($k)||!preg_match('/\A[a-f0-9]{64}\z/D',$k))throw new RuntimeException('Invalid media key');return private_dir('media').'/'.$k.'.webp';}
function h13_media_list(string $q,int $page):array{
 $sql='SELECT id,original_name,alt_text,width,height,size_bytes FROM nwcm_media WHERE 1=1';$a=[];$order='id DESC';if($q!==''){$sql.=" AND (original_name LIKE ? ESCAPE '!' OR alt_text LIKE ? ESCAPE '!'";$a=[h13_like($q),h13_like($q)];if(preg_match('/\A[1-9][0-9]{0,9}\z/D',$q)){$sql.=' OR id=?';$a[]=$q;$order='CASE WHEN id='.(int)$q.' THEN 0 ELSE 1 END,id DESC';}$sql.=')';}return h13_query($sql,$a,$order,30,$page);
}
function h13_media_http(?array $u):never{
 header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
 try{need($u,'read');if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'||($_GET['media_picker']??null)!=='1'||array_diff(array_keys($_GET),['media_picker','q','pg']))throw new DomainException('مسیر رسانه نامعتبر.');$w=h13_media_list(h13_q(),h13_page_number());$rows=[];foreach($w['rows'] as $r)$rows[]=['id'=>(int)$r['id'],'original_name'=>$r['original_name'],'alt_text'=>$r['alt_text'],'width'=>(int)$r['width'],'height'=>(int)$r['height']];echo j(['ok'=>true,'items'=>$rows,'total'=>$w['total'],'page'=>$w['page'],'last'=>$w['last']]);}
 catch(DomainException|JsonException $x){if(http_response_code()<400)http_response_code(400);echo j(['ok'=>false,'error'=>'دسترسی یا درخواست نامعتبر است.']);}catch(Throwable $x){http_response_code(503);echo j(['ok'=>false,'error'=>'کتابخانه موقتاً در دسترس نیست.']);}exit;
}
// Retain the names of images already present in an editor even if older than the first page.
function h13_editor_media(array $doc):array{$rows=h13_media_list('',1)['rows'];$ids=media_ids($doc);if($ids){$q='SELECT id,original_name,alt_text,width,height,size_bytes FROM nwcm_media WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')';$rows=array_merge(rows($q,$ids),$rows);}$map=[];foreach($rows as $r)$map[(int)$r['id']]=$r;return array_values($map);}
function media_serve(int $id,?array $u):never{
 $r=one('SELECT * FROM nwcm_media WHERE id=?',[$id]);if(!$r||(!$u&&!one('SELECT m.media_id FROM nwcm_media_refs m JOIN nwcm_content c ON c.id=m.content_id WHERE m.media_id=? AND c.published_json IS NOT NULL'.h12_public_sql('c').' LIMIT 1',[$id])&&!nwcm_b_media_public($id)&&!h3_shell_logo_public($id))){http_response_code(404);exit;}
 $p=media_path($r);if(!is_file($p)||is_link($p)||!hash_equals($r['sha256'],hash_file('sha256',$p))){http_response_code(404);exit;}
 header('Content-Type: image/webp');header('Content-Length: '.filesize($p));header('Cache-Control: '.($u||h3_shell_logo_public($id)?'private, no-store':'public, max-age=300'));readfile($p);exit;
}
