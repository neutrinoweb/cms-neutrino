<?php
declare(strict_types=1);
function nwcm_e_enabled(string $purpose):bool{if(!in_array($purpose,['admin','chatbot'],true)||!nwcm_e_ready())return false;if(setting('h14_ai_builtin',false)===true)return true;$cap=$purpose==='admin'?'ai-content':'ai-chatbot';if(!nwcm_d_capability_enabled($cap))return false;$m=one("SELECT p.manifest_json FROM nwcm_d_module_state s JOIN nwcm_d_packages p ON p.id=s.active_package WHERE s.module_key=?",['nw-'.$cap]);return $m&&strtotime(obj($m['manifest_json'])['expires_utc'])>time();}
/** Built-in capability availability, not API activation; third-party signed extension validation is unchanged. */
function nwcm_h14_enable(array $u,string $consent):void{
 need($u,'owner');if($consent!=='H14_AI_BUILTIN'||!nwcm_e_ready())throw new DomainException('تأیید فعال‌سازی مرکز داخلی لازم است.');
 tx(function()use($u){
  // Serialise with the existing profile/image writers; only the active owner may migrate.
  if(!one("SELECT id FROM nwcm_users WHERE id=? AND role='owner' AND status='active' FOR UPDATE",[$u['id']]))throw new DomainException('مالک معتبر نیست.');
  if(setting('h14_ai_builtin',false)===true)return;
  // Do not resurrect credentials left active underneath expired/revoked signed capabilities.
  foreach(['admin','chatbot'] as $purpose)if(!nwcm_e_enabled($purpose))query('UPDATE nwcm_e_profiles SET active=0 WHERE purpose=? AND active=1',[$purpose]);
  if(!nwcm_e_enabled('admin')){
   foreach(rows("SELECT id FROM nwcm_users WHERE role='owner'") as $owner){
    $id=(int)$owner['id'];$c=nw_h7_config($id,true);if($c['active']){$c['active']=false;$c['revision']++;set_setting(nw_h7_key($id,'config'),$c);}
    $a=nw_h10_aval($id);if($a['active']){$a['active']=false;$a['revision']++;set_setting(nw_h10_setting($id,'aval'),$a);}
   }
  }
  set_setting('h14_ai_builtin',true);audit($u,'ai.builtin.enable','H14');
 });
}
function nwcm_e_need(string $purpose):void{if(!nwcm_e_enabled($purpose))throw new DomainException('قابلیت هوش مصنوعی نصب یا فعال نیست.');}
function nwcm_e_secret():string{return hash_hkdf('sha256',hex2bin(config()['secret']),32,'nwcm-e-2026-v1');}
function nwcm_e_encrypt(string $s,string $aad):string{$iv=random_bytes(12);$tag='';$c=openssl_encrypt($s,'aes-256-gcm',nwcm_e_secret(),OPENSSL_RAW_DATA,$iv,$tag,$aad,16);if($c===false)throw new RuntimeException('Encryption failed');return $iv.$tag.$c;}
function nwcm_e_decrypt(string $s,string $aad):string{$v=openssl_decrypt(substr($s,28),'aes-256-gcm',nwcm_e_secret(),OPENSSL_RAW_DATA,substr($s,0,12),substr($s,12,16),$aad);if($v===false)throw new DomainException('رمزگذاری ناسازگار؛ کلید را دوباره تنظیم کنید.');return $v;}
function nwcm_e_aad(array $p):string{return implode('|',[$p['owner_id'],$p['purpose'],$p['provider'],$p['route'],$p['model']]);}
function nwcm_e_actor(string $s):string{return hash_hmac('sha256',$s,nwcm_e_secret());}
function nwcm_e_limits(array $a):array{$b=[];foreach(['input_bytes'=>[1024,32768],'output_tokens'=>[64,2048],'profile_day_tokens'=>[4096,10000000],'actor_day_tokens'=>[1024,1000000],'profile_day_requests'=>[1,2000],'actor_day_requests'=>[1,300]] as $k=>$r)$b[$k]=num($a[$k]??null,$r[0],$r[1]);if($b['actor_day_tokens']>$b['profile_day_tokens']||$b['actor_day_requests']>$b['profile_day_requests'])throw new DomainException('سقف هر کاربر باید از سقف کل کمتر یا مساوی باشد.');return $b;}
function nwcm_e_configure(array $u,string $purpose,string $provider,string $model,string $route,string $key,array $limits,bool $active,string $consent):int{
 need($u,'owner');if(!in_array($purpose,['admin','chatbot'],true))throw new DomainException('کاربرد نامعتبر');nwcm_e_need($purpose);
 if($consent!=='BYOK_E_V1'||($key!==''&&!preg_match('/\A[\x21-\x7E]{16,512}\z/D',$key)))throw new DomainException('کلید یا رضایت نامعتبر');
 nwcm_e_profile_route($provider,$model,$route);$l=nwcm_e_limits($limits);$p=['owner_id'=>(int)$u['id'],'purpose'=>$purpose,'provider'=>$provider,'route'=>$route,'model'=>$model];
 return tx(function()use($u,$purpose,$provider,$route,$model,$key,$p,$active,$l){
 $owner=one("SELECT id FROM nwcm_users WHERE id=? AND role='owner' AND status='active' FOR UPDATE",[$u['id']]);if(!$owner)throw new DomainException('مالک معتبر نیست');
 // Blank key retains a credential only for the SAME owner/purpose/provider/model/route.
 // Changing the destination always requires a fresh explicit key.
 $old=one('SELECT * FROM nwcm_e_profiles WHERE owner_id=? AND purpose=? FOR UPDATE',[$u['id'],$purpose]);
 if($key===''){if(!$old||$old['provider']!==$provider||$old['route']!==$route||$old['model']!==$model)throw new DomainException('برای مدل یا سرویس جدید، کلید API را دوباره وارد کنید.');nwcm_e_decrypt($old['secret_blob'],nwcm_e_aad($old));$enc=$old['secret_blob'];}
 else $enc=nwcm_e_encrypt($key,nwcm_e_aad($p));

 if($purpose==='chatbot'&&$active&&one("SELECT id FROM nwcm_e_profiles WHERE purpose='chatbot' AND active=1 AND owner_id<>?",[$u['id']]))throw new DomainException('فقط یک تنظیم دستیار عمومی مجاز است.');
 query('INSERT INTO nwcm_e_profiles(owner_id,purpose,provider,route,model,secret_blob,active,input_bytes,output_tokens,profile_day_tokens,actor_day_tokens,profile_day_requests,actor_day_requests) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE provider=VALUES(provider),route=VALUES(route),model=VALUES(model),secret_blob=VALUES(secret_blob),active=VALUES(active),input_bytes=VALUES(input_bytes),output_tokens=VALUES(output_tokens),profile_day_tokens=VALUES(profile_day_tokens),actor_day_tokens=VALUES(actor_day_tokens),profile_day_requests=VALUES(profile_day_requests),actor_day_requests=VALUES(actor_day_requests)',array_merge([$u['id'],$purpose,$provider,$route,$model,$enc,(int)$active],array_values($l)));
 $id=(int)val('SELECT id FROM nwcm_e_profiles WHERE owner_id=? AND purpose=?',[$u['id'],$purpose]);audit($u,'ai.configure',(string)$id);return $id;});
}
function nwcm_e_state(array $r):array{
 $result=null;if(!empty($r['result_blob'])&&strtotime($r['expires_at'].' UTC')>time())$result=obj(nwcm_e_decrypt($r['result_blob'],'result|'.$r['id'].'|'.$r['actor_hash']));
 return ['id'=>(int)$r['id'],'state'=>$r['state'],'reason'=>$r['reason'],'result'=>$result,'usage'=>['reported_input'=>$r['input_tokens']===null?null:(int)$r['input_tokens'],'reported_output'=>$r['output_tokens']===null?null:(int)$r['output_tokens'],'reservation'=>(int)$r['reserved_tokens'],'charged_local'=>$r['charged_tokens']===null?null:(int)$r['charged_tokens']]];
}
function nwcm_e_reserve(int $id,string $actor,string $idem,string $system,string $input):array{
 if(!preg_match('/\A[a-f0-9]{64}\z/D',$idem)||!preg_match('/\A[a-f0-9]{64}\z/D',$actor))throw new DomainException('شناسه درخواست نامعتبر');
 return tx(function()use($id,$actor,$idem,$system,$input){
 $p=one("SELECT * FROM nwcm_e_profiles WHERE id=? FOR UPDATE",[$id]);if(!$p||!(int)$p['active']||!one("SELECT id FROM nwcm_users WHERE id=? AND role='owner' AND status='active'",[$p['owner_id']]))throw new DomainException('پروفایل فعال نیست');
 nwcm_e_need($p['purpose']);$key=nwcm_e_decrypt($p['secret_blob'],nwcm_e_aad($p));
 if(str_contains($system,$key)||str_contains($input,$key)||strlen($system)+strlen($input)>(int)$p['input_bytes'])throw new DomainException('ورودی بیش از سقف یا حاوی کلید است.');
 $h=hash_hmac('sha256',j([$p['provider'],$p['route'],$p['model'],(int)$p['output_tokens'],$system,$input]),nwcm_e_secret());$old=one('SELECT * FROM nwcm_e_requests WHERE profile_id=? AND actor_hash=? AND idem=?',[$id,$actor,$idem]);if($old){if(!hash_equals($h,$old['payload_hash']))throw new DomainException('شناسه تکراری با ورودی متفاوت');return ['replay'=>nwcm_e_state($old)];}
 $day=gmdate('Y-m-d');$cost=strlen($system)+strlen($input)+256+(int)$p['output_tokens'];$global=str_repeat('0',64);if($actor===$global)throw new DomainException('شناسه نامعتبر');
 foreach([$global,$actor] as $i=>$a){
 query('INSERT IGNORE INTO nwcm_e_daily(profile_id,day_utc,actor_hash) VALUES(?,?,?)',[$id,$day,$a]);$d=one('SELECT * FROM nwcm_e_daily WHERE profile_id=? AND day_utc=? AND actor_hash=? FOR UPDATE',[$id,$day,$a]);$prefix=$i?'actor':'profile';
 if((int)$d['used_tokens']+(int)$d['reserved_tokens']+$cost>(int)$p[$prefix.'_day_tokens']||(int)$d['requests']>=(int)$p[$prefix.'_day_requests']||($i&&$d['last_at']!==null&&strtotime($d['last_at'].' UTC')>time()-10))throw new DomainException('سقف مصرف یا فاصله درخواست؛ بعداً تلاش کنید.');
 query('UPDATE nwcm_e_daily SET reserved_tokens=reserved_tokens+?,requests=requests+1,last_at=UTC_TIMESTAMP() WHERE profile_id=? AND day_utc=? AND actor_hash=?',[$cost,$id,$day,$a]);
 }
 query("INSERT INTO nwcm_e_requests(profile_id,actor_hash,idem,payload_hash,day_utc,provider,route,model,reserved_tokens,expires_at) VALUES(?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP()+INTERVAL 24 HOUR)",[$id,$actor,$idem,$h,$day,$p['provider'],$p['route'],$p['model'],$cost]);
 return ['id'=>(int)db()->lastInsertId(),'p'=>$p,'key'=>$key];
 });
}
function nwcm_e_finish(int $id,array $p,array $response,array $parsed,?array $result):array{
 return tx(function()use($id,$p,$response,$parsed,$result){
 one('SELECT id FROM nwcm_e_profiles WHERE id=? FOR UPDATE',[$p['id']]);$r=one('SELECT * FROM nwcm_e_requests WHERE id=? FOR UPDATE',[$id]);if($r['state']!=='reserved')return nwcm_e_state($r);
 $usage=$parsed['usage'];$total=$usage?array_sum($usage):null;$state=$usage===null?'unknown':($result===null?'refused':'ok');$reason=$result===null&&$parsed['reason']==='ok'?'validation_refused':$parsed['reason'];if($total!==null&&($total>(int)$r['reserved_tokens']||$usage[1]>(int)$p['output_tokens'])){
 // A provider can exceed the locally estimated reservation. Record the reported actual usage,
 // refuse the output and stop new requests until the owner reviews/re-enables.
 $reason='reservation_overrun';$result=null;$state='refused';query('UPDATE nwcm_e_profiles SET active=0 WHERE id=?',[$p['id']]);
 }
 if($total!==null)foreach([str_repeat('0',64),$r['actor_hash']] as $a)query('UPDATE nwcm_e_daily SET reserved_tokens=reserved_tokens-?,used_tokens=used_tokens+? WHERE profile_id=? AND day_utc=? AND actor_hash=?',[$r['reserved_tokens'],$total,$r['profile_id'],$r['day_utc'],$a]);
 $rid=$response['rid']??null;if(!is_string($rid)||!preg_match('/\A[A-Za-z0-9._:-]{1,128}\z/D',$rid))$rid=null;
 $blob=$result===null?null:nwcm_e_encrypt(j($result),'result|'.$id.'|'.$r['actor_hash']);
 query('UPDATE nwcm_e_requests SET state=?,reason=?,input_tokens=?,output_tokens=?,charged_tokens=?,http_status=?,provider_request_id=?,result_blob=?,finished_at=UTC_TIMESTAMP() WHERE id=?',[$state,$reason,$usage[0]??null,$usage[1]??null,$total,(int)($response['status']??0),$rid,$blob,$id]);
 return nwcm_e_state(one('SELECT * FROM nwcm_e_requests WHERE id=?',[$id]));
 });
}
function nwcm_e_run(int $id,string $actor,string $idem,string $system,string $input,callable $validate,?callable $fixture=null):array{
 if($fixture===null&&!extension_loaded('curl'))throw new DomainException('PHP cURL نصب نیست. هیچ درخواستی ارسال نشد.');
 $r=nwcm_e_reserve($id,$actor,$idem,$system,$input);if(isset($r['replay']))return $r['replay'];
 try{$payload=nwcm_e_payload($r['p'],$system,$input);$response=($fixture??'nwcm_e_http')($r['p'],$r['key'],$payload);$parsed=nwcm_e_parse($r['p'],$response);}
 catch(Throwable){$response=['status'=>0,'rid'=>null];$parsed=['reason'=>'transport_error','usage'=>null,'text'=>null];}
 $result=null;try{if($parsed['text']!==null&&!str_contains($parsed['text'],$r['key'])&&!nwcm_e_sensitive_text($parsed['text']))$result=$validate($parsed['text']);}catch(Throwable){$result=null;}

 return nwcm_e_finish($r['id'],$r['p'],$response,$parsed,$result);
}
function nwcm_e_cleanup(array $u):void{need($u,'owner');query("UPDATE nwcm_e_requests r JOIN nwcm_e_profiles p ON p.id=r.profile_id SET r.result_blob=NULL WHERE p.owner_id=? AND r.expires_at<UTC_TIMESTAMP()",[$u['id']]);query("UPDATE nwcm_e_requests r JOIN nwcm_e_profiles p ON p.id=r.profile_id SET r.state='unknown',r.reason='stale_reservation' WHERE p.owner_id=? AND r.state='reserved' AND r.created_at<UTC_TIMESTAMP()-INTERVAL 10 MINUTE",[$u['id']]);}

function nwcm_e_reconcile(array $u,int $id,int $input,int $output,string $receipt):void{
 need($u,'owner');if($input<0||$output<0||$input>10000000||$output>10000000||!preg_match('/\A[A-Za-z0-9._:-]{1,128}\z/D',$receipt))throw new DomainException('مقادیر نامعتبر');
 tx(function()use($u,$id,$input,$output,$receipt){
 $s=one('SELECT r.profile_id FROM nwcm_e_requests r JOIN nwcm_e_profiles p ON p.id=r.profile_id WHERE r.id=? AND p.owner_id=?',[$id,$u['id']]);if(!$s)throw new DomainException('درخواست متعلق به مالک نیست.');
 one('SELECT id FROM nwcm_e_profiles WHERE id=? FOR UPDATE',[$s['profile_id']]);$r=one('SELECT * FROM nwcm_e_requests WHERE id=? FOR UPDATE',[$id]);
 if($r['state']!=='unknown'||$r['charged_tokens']!==null||!is_string($r['provider_request_id'])||!hash_equals($r['provider_request_id'],$receipt))throw new DomainException('درخواست نامعلوم دارای شناسه گزارش ارائه‌دهنده لازم است.');
 $total=$input+$output;foreach([str_repeat('0',64),$r['actor_hash']] as $a)query('UPDATE nwcm_e_daily SET reserved_tokens=reserved_tokens-?,used_tokens=used_tokens+? WHERE profile_id=? AND day_utc=? AND actor_hash=?',[$r['reserved_tokens'],$total,$r['profile_id'],$r['day_utc'],$a]);
 query("UPDATE nwcm_e_requests SET state='reconciled',reason='owner_receipt_statement',input_tokens=?,output_tokens=?,charged_tokens=?,finished_at=UTC_TIMESTAMP() WHERE id=?",[$input,$output,$total,$id]);audit($u,'ai.reconcile',(string)$id);
 });
}
