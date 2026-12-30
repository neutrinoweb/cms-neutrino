<?php
declare(strict_types=1);
const NWCMS_VERSION='7.0.0-stage-f';
const NWCMS_EDITOR_VERSION='7.1.0-g1'; // no change to migration or signed module compatibility
const NWCMS_ADMIN_VERSION='7.2.0-g2';
define('NW_ROOT',dirname(__DIR__));
define('NW_PRIVATE',NW_ROOT.'/private');
require_once NW_ROOT.'/app/security-g2.php';
// The distribution has exactly one physical web directory. The choice is filesystem-derived,
// never a user-supplied path, query parameter or HTTP header. Logical signed paths remain public/.
define('NW_PUBLIC',nw_g2_public_dir(NW_ROOT)??'');
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function j(mixed $v):string{return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
function obj(mixed $v):array {if(!is_string($v))throw new DomainException('داده نامعتبر');$d=json_decode($v,true,40,JSON_THROW_ON_ERROR);if(!is_array($d))throw new DomainException('داده نامعتبر');return $d;}
function txt(mixed $v,int $max,bool $required=true):string{if(!is_string($v)||strlen($v)>4*$max||!preg_match('//u',$v)||mb_strlen($v)>$max||($required&&trim($v)===''))throw new DomainException('متن نامعتبر یا بیش از اندازه است.');return trim($v);}
function num(mixed $v,int $min=1,int $max=PHP_INT_MAX):int{$n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);if($n===false)throw new DomainException('شناسه یا نسخه نامعتبر');return (int)$n;}
function slug(mixed $v):string{if(!is_string($v)||!preg_match('/\A[a-z0-9][a-z0-9-]{0,78}[a-z0-9]\z|\A[a-z0-9]\z/D',$v))throw new DomainException('نشانی باید حروف کوچک انگلیسی، عدد یا خط تیره باشد.');return $v;}
function qs(string $url):never{header('Location: '.$url,true,303);exit;}
function post():bool{return ($_SERVER['REQUEST_METHOD']??'GET')==='POST';}
function config():?array{if(!is_file(NW_PRIVATE.'/config.php')||is_link(NW_PRIVATE.'/config.php'))return null;$x=require NW_PRIVATE.'/config.php';return is_array($x)?$x:null;}
function db_config(array $c):PDO{
 $host=$c['db_host']??'';$port=$c['db_port']??3306;$name=$c['db_name']??'';
 if(!is_string($host)||!preg_match('/\A[A-Za-z0-9.:-]{1,253}\z/D',$host)||!is_int($port)||$port<1||$port>65535||!is_string($name)||!preg_match('/\A[A-Za-z0-9_]{1,64}\z/D',$name))throw new DomainException('مشخصات دیتابیس نامعتبر');
 return new PDO('mysql:host='.$host.';port='.$port.';dbname='.$name.';charset=utf8mb4',$c['db_user'],$c['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_TIMEOUT=>5]);
}
function db():PDO{static $p;if(!$p){$c=config();if(!$c)throw new RuntimeException('Not installed');$p=db_config($c);$p->exec("SET time_zone='+00:00'");}return $p;}
function query(string $sql,array $args=[]):PDOStatement{$s=db()->prepare($sql);$s->execute($args);return $s;}
function rows(string $s,array $a=[]):array{return query($s,$a)->fetchAll();}
function one(string $s,array $a=[]):?array{$r=query($s,$a)->fetch();return $r===false?null:$r;}
function val(string $s,array $a=[]):mixed{return query($s,$a)->fetchColumn();}
function tx(callable $fn):mixed{$d=db();$d->beginTransaction();try{$v=$fn();$d->commit();return $v;}catch(Throwable $x){if($d->inTransaction())$d->rollBack();throw $x;}}
function setting(string $key,mixed $default=null):mixed{$r=one('SELECT value_json FROM nwcm_settings WHERE key_name=?',[$key]);return $r?json_decode($r['value_json'],true,40,JSON_THROW_ON_ERROR):$default;}
function set_setting(string $key,mixed $v):void{query('INSERT INTO nwcm_settings(key_name,value_json) VALUES(?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)',[$key,j($v)]);}
// H13: fixed response sizes are not storage/upload quotas. Sort clauses are internal constants.
function h13_q(string $key='q',int $max=120):string{if(!array_key_exists($key,$_GET))return '';return txt($_GET[$key],$max,false);}
function h13_filter(string $key,array $values):string{$v=h13_q($key,40);if(!in_array($v,$values,true))throw new DomainException('فیلتر نامعتبر است.');return $v;}
function h13_like(string $v):string{return '%'.str_replace(['!','%','_'],['!!','!%','!_'],$v).'%';}
function h13_page_number(string $key='pg'):int{return isset($_GET[$key])?num($_GET[$key],1):1;}
function h13_window(int $total,int $size,int $requested,bool $strict=false):array{
 if($total<0||$size<1||$size>100||$requested<1)throw new LogicException('pagination');$last=max(1,intdiv($total,$size)+($total%$size?1:0));if($strict&&$requested>$last){http_response_code(404);throw new DomainException('این صفحه از فهرست وجود ندارد.');}$page=min($requested,$last);return ['total'=>$total,'size'=>$size,'page'=>$page,'last'=>$last,'offset'=>($page-1)*$size];
}
function h13_query(string $sql,array $args,string $order,int $size,int $requested,bool $strict=false):array{
 $total=(int)val('SELECT COUNT(*) FROM ('.$sql.') h13_count',$args);$w=h13_window($total,$size,$requested,$strict);$w['rows']=rows($sql.' ORDER BY '.$order.' LIMIT '.$w['size'].' OFFSET '.$w['offset'],$args);return $w;
}
function h13_url(array $params,string $key='pg',int $page=1):string{unset($params[$key]);foreach($params as $k=>$v)if($v===''||$v===null)unset($params[$k]);if($page>1)$params[$key]=$page;return '?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);}
function h13_pager(array $w,array $params,string $key='pg',string $label='صفحه‌بندی'):void{
 $p=$w['page'];$last=$w['last'];$total=$w['total'];$start=$total?$w['offset']+1:0;$end=min($total,$w['offset']+$w['size']);echo '<nav class="h13-pager" aria-label="'.e($label).'"><span class="h13-pager-count" role="status">'.e($start).' تا '.e($end).' از '.e($total).' مورد · صفحه '.e($p).' از '.e($last).'</span><div class="h13-pager-links">';
 if($p>1)echo '<a class="button" rel="prev" href="'.e(h13_url($params,$key,$p-1)).'">قبلی</a>';$numbers=array_values(array_unique(array_filter([1,$p-2,$p-1,$p,$p+1,$p+2,$last],fn($n)=>$n>=1&&$n<=$last)));sort($numbers);$prev=0;foreach($numbers as $n){if($prev&&$n>$prev+1)echo '<span class="muted" aria-hidden="true">…</span>';if($n===$p)echo '<span class="button h13-current" aria-current="page">'.e($n).'</span>';else echo '<a class="button" href="'.e(h13_url($params,$key,$n)).'" aria-label="صفحه '.e($n).'">'.e($n).'</a>';$prev=$n;}if($p<$last)echo '<a class="button" rel="next" href="'.e(h13_url($params,$key,$p+1)).'">بعدی</a>';echo '</div></nav>';
}
function private_dir(string $name):string{if(!preg_match('/\A[a-z0-9-]+\z/D',$name))throw new RuntimeException('Invalid directory');$p=NW_PRIVATE.'/'.$name;if(is_link($p)||(!is_dir($p)&&!mkdir($p,0700,true))||!is_writable($p))throw new RuntimeException('Storage unavailable');return $p;}
function https():bool{return (!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off');}
function headers_secure(bool $cache=false,bool $voice=false):void{header('X-Content-Type-Options: nosniff');header('Referrer-Policy: same-origin');header('X-Frame-Options: SAMEORIGIN');header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'".($voice?"; media-src 'self' blob:":''));header('Permissions-Policy: camera=(), microphone='.($voice?'(self)':'()').', geolocation=()');if(https())header('Strict-Transport-Security: max-age=86400');if(!$cache)header('Cache-Control: no-store');}
function start_session():void{
 if(session_status()===PHP_SESSION_ACTIVE)return;
 ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');ini_set('session.use_cookies','1');ini_set('session.use_trans_sid','0');ini_set('session.gc_maxlifetime','3600');
 session_save_path(private_dir('sessions'));session_name('NWCMSESSID');
 session_set_cookie_params(['lifetime'=>0,'path'=>rtrim(dirname($_SERVER['SCRIPT_NAME']??'/'),'/\\').'/' ,'secure'=>https(),'httponly'=>true,'samesite'=>'Lax']);if(!session_start())throw new RuntimeException('Session unavailable');
 if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
}
function csrf():string{return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']??'').'">';}
function csrf_check():void{if(!isset($_POST['csrf'],$_SESSION['csrf'])||!is_string($_POST['csrf'])||!is_string($_SESSION['csrf'])||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){http_response_code(403);throw new DomainException('نشست درخواست منقضی یا نامعتبر است.');}}
function nw_g2_clear_session():void{
 $_SESSION=[];$params=session_get_cookie_params();
 if(ini_get('session.use_cookies'))setcookie(session_name(),'', ['expires'=>time()-42000,'path'=>$params['path'],'domain'=>$params['domain'],'secure'=>$params['secure'],'httponly'=>$params['httponly'],'samesite'=>$params['samesite']??'Lax']);
 session_destroy();
}
function actor():?array{if(empty($_SESSION['uid'])||!is_int($_SESSION['uid']))return null;if(time()-(int)($_SESSION['seen']??0)>3600||time()-(int)($_SESSION['logged']??0)>43200){$_SESSION=['csrf'=>bin2hex(random_bytes(32))];session_regenerate_id(true);return null;}$u=one("SELECT id,email,name,role,status FROM nwcm_users WHERE id=? AND status='active'",[$_SESSION['uid']]);if(!$u){$_SESSION=['csrf'=>bin2hex(random_bytes(32))];session_regenerate_id(true);return null;}$_SESSION['seen']=time();return $u;}
function allowed(?array $u,string $cap):bool{return $u!==null&&($cap==='read'||($cap==='edit'&&in_array($u['role'],['owner','editor'],true))||($cap==='owner'&&$u['role']==='owner'));}
function need(?array $u,string $cap):void{if(!allowed($u,$cap)){http_response_code(403);throw new DomainException('دسترسی لازم را ندارید.');}}
function audit(?array $u,string $action,string $subject):void{query('INSERT INTO nwcm_audit(actor,action_name,subject) VALUES(?,?,?)',[$u['id']??null,$action,substr($subject,0,120)]);}
function flash(string $s):void{$_SESSION['flash']=$s;}
function email_address(mixed $v):string{$s=txt($v,190);if(!filter_var($s,FILTER_VALIDATE_EMAIL))throw new DomainException('ایمیل نامعتبر');return strtolower($s);}
function password_value(mixed $v):string{if(!is_string($v)||strlen($v)<12||strlen($v)>72)throw new DomainException('رمز باید حداقل ۱۲ و حداکثر ۷۲ بایت داشته باشد.');return $v;}
function login_bucket(string $email):array{$ip=$_SERVER['REMOTE_ADDR']??'unknown';$hash=hash_hmac('sha256',$ip,config()['secret']);return [hash('sha256','ip:'.$hash),hash('sha256','acct:'.$email.':'.$hash)];}
function login(string $email,string $password):void{
 login_rate($email);$r=one("SELECT id,password_hash FROM nwcm_users WHERE email=? AND status='active'",[$email]);
 // fixed dummy bcrypt hash prevents obvious role/identity timing distinction
 $hash=$r['password_hash']??'$2y$12$/S9mK5uwDl9fU7l5Ea/7Vujz8SKOksZrXK/EFRthoZ33B5IUKSGty';
 if(strlen($password)>72||str_contains($password,chr(0))||!password_verify($password,$hash)||!$r){nw_g2_security_event('security.login_failed','credential_rejected');throw new DomainException('ایمیل یا رمز صحیح نیست.');}
 session_regenerate_id(true);$_SESSION=['uid'=>(int)$r['id'],'seen'=>time(),'logged'=>time(),'csrf'=>bin2hex(random_bytes(32))];
 $b=login_bucket($email);query('DELETE FROM nwcm_rate WHERE bucket=?',[$b[1]]);
 if(password_needs_rehash($r['password_hash'],PASSWORD_DEFAULT))query('UPDATE nwcm_users SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$r['id']]);
 audit(['id'=>(int)$r['id']],'login','session');
}
function clean_base_url(mixed $v):string{
 if(!is_string($v)||preg_match('/[\x00-\x20\x7F]/',$v)===1)throw new DomainException('نشانی پایه سایت معتبر نیست.');
 $s=txt($v,250);
 // Absolute owner-configured URL, ASCII host and literal path only. No userinfo, encoding, query, fragment or dot segments.
 if(preg_match('#\Ahttps?://(?:\[[0-9A-Fa-f:.]+\]|[A-Za-z0-9.-]+)(?::[0-9]{1,5})?(?:/[A-Za-z0-9._~-]+)*/?\z#D',$s)!==1)throw new DomainException('نشانی پایه سایت معتبر نیست.');
 $p=parse_url($s);if(!is_array($p)||!in_array($p['scheme']??'',['http','https'],true)||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment']))throw new DomainException('نشانی پایه سایت معتبر نیست.');
 $host=strtolower($p['host']);$port=$p['port']??null;$path=$p['path']??'';
 if(str_starts_with($host,'[')){$ip=substr($host,1,-1);if(filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV6)===false)throw new DomainException('میزبان سایت معتبر نیست.');}
 elseif(filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)===false){if(strlen($host)>253||preg_match('/\A[0-9.]+\z/D',$host)===1||preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*\z/D',$host)!==1)throw new DomainException('میزبان سایت معتبر نیست.');}
 if($port!==null&&($port<1||$port>65535))throw new DomainException('پورت سایت نامعتبر است.');
 if($p['scheme']==='http'&&!in_array($host,['localhost','127.0.0.1'],true))throw new DomainException('نشانی تولید باید HTTPS باشد.');
 foreach(explode('/',$path) as $segment)if($segment==='.'||$segment==='..')throw new DomainException('مسیر پایه سایت معتبر نیست.');
 return $p['scheme'].'://'.$host.($port!==null?':'.$port:'').rtrim($path,'/');
}
function url_for(string $kind,string $slug):string{return '?'.($kind==='post'?'post':'page').'='.rawurlencode($slug);}
function canonical(string $kind,string $slug):string{return nw_seo_url($kind,$slug);}
