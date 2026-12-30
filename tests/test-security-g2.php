<?php
declare(strict_types=1);
// Executes the real protection function against explicitly simulated transaction storage.
// Native PHP/MariaDB concurrency and integration remain a separate gate.
require __DIR__.'/../app/security-g2.php';
$n=0;function check($ok,$msg){global $n;if(!$ok)throw new RuntimeException('FAIL '.$msg);echo 'PASS '.$msg."\n";$n++;}
$storage=[];$events=[];$clock=100;$writes=[];$email='accountA';
function login_bucket(string $email):array{return ['ip-fixture','pair-'.$email];}
function tx(callable $cb){global $storage,$writes;$old=$storage;$oldW=$writes;try{return $cb();}catch(Throwable $e){$storage=$old;$writes=$oldW;throw $e;}}
function query($s,$a){global $storage,$clock,$writes;$writes[]=[$s,$a];
 if(str_starts_with($s,'INSERT INTO nwcm_rate')){$storage[$a[0]]??=['attempts'=>0,'until'=>$clock+900];return;}
 if(str_starts_with($s,'UPDATE nwcm_rate SET attempts=')){[$n,$k]=$a;if(!isset($storage[$k]))throw new RuntimeException('fixture missing bucket');$storage[$k]['attempts']=$n;if(str_contains($s,'until_at=IF')&&$storage[$k]['until']<=$clock)$storage[$k]['until']=$clock+900;return;}
 throw new RuntimeException('unknown fixture SQL');
}
function one($s,$a){global $storage,$clock;if(!str_contains($s,'FOR UPDATE'))throw new RuntimeException('row locking absent');$r=$storage[$a[0]]??null;return $r?['attempts'=>$r['attempts'],'is_expired'=>(int)($r['until']<=$clock)]:null;}
function audit($u,$action,$subject){global $events;check($u===null,'security audit stores no account actor');$events[]=[$action,$subject];}
function blocked($email){try{login_rate($email);return false;}catch(DomainException){return http_response_code()===429;}}
// Test before output so header calls don't raise output warnings; use buffering for CLI.
ob_start();
check(nw_g2_rate_state(0,false,6)===['admitted'=>true,'first_block'=>false,'next'=>1],'initial admission');
check(nw_g2_rate_state(5,false,6)['admitted'],'last allowed attempt');
check(nw_g2_rate_state(6,false,6)===['admitted'=>false,'first_block'=>true,'next'=>7],'first denial sentinel');
check(nw_g2_rate_state(7,false,6)===['admitted'=>false,'first_block'=>false,'next'=>7],'repeated denied no increment');
check(nw_g2_rate_state(31,true,30)['admitted'],'expired IP resets');
for($i=0;$i<6;$i++)login_rate('accountA');
check($storage['ip-fixture']['attempts']===6&&$storage['pair-accountA']['attempts']===6,'six real limiter calls counted both buckets');
check(blocked('accountA'),'seventh pair denied');
check($storage['ip-fixture']['attempts']===6&&$storage['pair-accountA']['attempts']===7,'pair block only marks pair sentinel');
check(count($events)===1&&$events[0]===['security.login_throttled','pair_window'],'one safe pair threshold event');
for($i=0;$i<15;$i++)check(blocked('accountA'),'repeated denied pair');
check(count($events)===1&&$storage['pair-accountA']['attempts']===7,'repeated denial cannot flood events');
for($i=0;$i<24;$i++)login_rate('other-'.$i);
check($storage['ip-fixture']['attempts']===30,'IP existing threshold 30');
check(blocked('unknown'),'31st IP attempt denied');
check(!isset($storage['pair-unknown']),'blocked IP does not create attacker-selected pair bucket');
check(count($events)===2&&$events[1]===['security.login_throttled','ip_window'],'one safe IP threshold event');
for($i=0;$i<15;$i++)check(blocked('unique-'.$i),'blocked IP stays blocked');
check(count($events)===2,'bounded IP threshold logging');
$clock+=900;login_rate('accountA');check($storage['ip-fixture']['attempts']===1&&$storage['pair-accountA']['attempts']===1,'window expiry restores admissions');
nw_g2_security_event('security.login_failed','credential_rejected');check(end($events)===['security.login_failed','credential_rejected'],'failed credential event');
$before=count($events);nw_g2_security_event('security.login_failed','example@private.invalid');nw_g2_security_event('untrusted.action','x');check(count($events)===$before,'untrusted event or secret context rejected');
check(nw_g2_private_layout('/srv/site/public','/srv/site/private','/srv/site/public',false),'proper document root');
check(!nw_g2_private_layout('/srv/site','/srv/site/private','/srv/site/public',false),'parent document root rejected');
check(!nw_g2_private_layout('/srv/site/public','/srv/site/public/private','/srv/site/public',false),'private under public rejected');
check(!nw_g2_private_layout('/srv/site/public','/srv/site/private','/srv/site/public',true),'symlink private rejected');
check(!nw_g2_private_layout(null,'/srv/site/private','/srv/site/public',false),'missing document root not verified');
$h=nw_g2_headers_map(['Content-Security-Policy: default-src \'self\'; script-src \'self\'; object-src \'none\'; base-uri \'none\'; form-action \'self\'; frame-ancestors \'self\'','X-Content-Type-Options: nosniff','X-Frame-Options: SAMEORIGIN','Cache-Control: no-store','Strict-Transport-Security: max-age=86400']);
check(array_column(nw_g2_header_checks($h,true),1)===['ok','ok','ok','ok'],'strict headers verified');
$h['content-security-policy'].="; script-src 'unsafe-inline'";
check(nw_g2_header_checks($h,true)[0][1]==='bad','duplicate unsafe CSP not claimed safe');
unset($h['strict-transport-security']);check(nw_g2_header_checks($h,true)[3][1]==='bad','missing HSTS on HTTPS detected');
check(nw_g2_header_checks($h,false)[3][1]==='warn','local HTTP HSTS is warning not fake pass');
check(nw_g2_header_checks([],false)[0][1]==='bad','missing headers are failures');
echo 'G2 security tests: '.$n." passed\n";ob_end_flush();
