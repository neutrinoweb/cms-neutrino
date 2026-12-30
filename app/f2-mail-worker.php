<?php
declare(strict_types=1);
function nwcm_f2_mail_body(string $kind,array $p):array{
 $to=nwcm_f2_sender($p['to']??null);$code=nwcm_f2_code($p['code']??null);$base=clean_base_url(setting('base_url',''));
 $path=$kind==='test'?'?admin=health':($kind==='verify'?'?customer=verify':'?customer=reset');$title=match($kind){'test'=>'Neutrino CMS - mail delivery test','verify'=>'Neutrino CMS - verify your email','reset'=>'Neutrino CMS - password reset',default=>throw new DomainException('Mail type')};
 $body="Neutrino CMS\n\n".($kind==='test'?'Inbox confirmation code / کد تایید دریافت ایمیل':($kind==='verify'?'Email verification code / کد تایید ایمیل':'Password reset code / کد بازیابی رمز'))."\n\n".$code."\n\n".$base.'/'.$path."\n\nThis one-time code expires soon. If you did not request it, ignore this message.\n";
 return [$to,$title,$body];
}
function nwcm_f2_mail_transport(string $to,string $subject,string $body,string $sender):bool{
 if(!function_exists('mail'))return false;
 // No custom recipient/header/template/action from the request; one validated recipient and fixed templates only.
 // No shell parameters or arbitrary SMTP server; configured hosting MTA, not direct SMTP credentials.
 return @mail(nwcm_f2_sender($to),$subject,$body,['From'=>nwcm_f2_sender($sender),'MIME-Version'=>'1.0','Content-Type'=>'text/plain; charset=UTF-8','Content-Transfer-Encoding'=>'8bit']);
}
function nwcm_f2_mail_worker(?callable $fixture=null):array{
 if(PHP_SAPI!=='cli'||!nwcm_f2_ready()||is_file(NW_PRIVATE.'/maintenance.lock'))throw new DomainException('اجرا فقط از خط فرمان و خارج حالت نگهداری');
 if($fixture!==null&&(getenv('NWCM_F2_TEST_MODE')!=='1'||!str_starts_with((string)(config()['db_name']??''),'nwcm_f2_fixture_')))throw new DomainException('Fixture unavailable');
 $counts=['accepted'=>0,'failed'=>0,'expired'=>0];
 // A claimed message is never retried automatically: uncertain MTA acceptance must not duplicate delivery.
 for($i=0;$i<10;$i++){
  $r=tx(function(){ $row=one("SELECT * FROM nwcm_f2_outbox WHERE status='queued' ORDER BY id LIMIT 1 FOR UPDATE");if(!$row)return null;query("UPDATE nwcm_f2_outbox SET status='sending',payload=NULL WHERE id=?",[$row['id']]);return $row;});if(!$r)break;$result='expired';
  try{$c=nwcm_f2_mail_config();$ttl=strtotime($r['expires_at'].' UTC');if($ttl>time()&&is_string($r['payload'])&&isset($c['generation'],$c['sender'])&&hash_equals($c['generation'],$r['mail_generation'])&&($r['purpose']==='test'||(($c['enabled']??false)&&!empty($c['verified_at'])))){
    $p=nwcm_f2_decrypt($r['payload']);$valid=false;$hash=nwcm_f2_hash(nwcm_f2_code($p['code']??null));
    if($r['purpose']==='test')$valid=is_string($c['challenge_hash']??null)&&hash_equals($c['challenge_hash'],$hash)&&($c['challenge_until']??0)>time();
    else $valid=(bool)one("SELECT t.id FROM nwcm_f2_tokens t JOIN nwcm_customers c ON c.id=t.customer_id WHERE t.token_hash=? AND t.purpose=? AND t.mail_generation=? AND t.used_at IS NULL AND t.expires_at>UTC_TIMESTAMP() AND c.status='active' AND c.email=?",[$hash,$r['purpose'],$r['mail_generation'],$p['to']??'']);
    if($valid){[$to,$subject,$body]=nwcm_f2_mail_body($r['purpose'],$p);$result=($fixture??'nwcm_f2_mail_transport')($to,$subject,$body,$c['sender'])?'accepted':'failed';}
   }}catch(Throwable $x){$result='failed';error_log('NW CMS F2 mail worker: '.get_class($x));}
  query('UPDATE nwcm_f2_outbox SET status=?,finished_at=UTC_TIMESTAMP(),payload=NULL WHERE id=? AND status=\'sending\'',[$result,$r['id']]);$counts[$result]++;
 }
 query("UPDATE nwcm_f2_outbox SET status='expired',payload=NULL,finished_at=UTC_TIMESTAMP() WHERE status IN ('queued','sending') AND expires_at<=UTC_TIMESTAMP()");
 query("DELETE FROM nwcm_f2_outbox WHERE finished_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 DAY) LIMIT 500");query("DELETE FROM nwcm_f2_tokens WHERE expires_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) LIMIT 500");
 set_setting('f2_cron_last',gmdate('Y-m-d H:i:s'));return $counts;
}
