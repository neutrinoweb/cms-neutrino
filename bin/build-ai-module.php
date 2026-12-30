<?php
declare(strict_types=1);
// Offline owner-side issuer. No key embedded, uploaded packages are data only.
if(PHP_SAPI!=='cli')exit(1);require dirname(__DIR__).'/app/core.php';
try{
 $cap=$argv[1]??'';$version=$argv[2]??'';$seq=$argv[3]??'';$keyfile=$argv[4]??'';$out=$argv[5]??'';
 if(!in_array($cap,['ai-content','ai-chatbot'],true)||!preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/D',$version)||!preg_match('/\A[1-9][0-9]{0,8}\z/D',$seq)||!is_file($keyfile)||is_link($keyfile)||!is_dir(dirname($out))||file_exists($out)||is_link($out)||str_starts_with(realpath($keyfile).'/',realpath(NW_ROOT).'/')||str_starts_with(realpath(dirname($out)).'/',realpath(NW_ROOT).'/'))throw new DomainException('فرمت: capability version sequence private.pem output.zip; کلید و خروجی بیرون CMS');
 $pass=rtrim(fgets(STDIN)?:'',"\r\n");$priv=openssl_pkey_get_private(file_get_contents($keyfile),$pass);$details=$priv?openssl_pkey_get_details($priv):false;if(!$details||$details['type']!==OPENSSL_KEYTYPE_RSA||$details['bits']<3072||$details['bits']>4096)throw new DomainException('کلید RSA خصوصی 3072/4096 لازم است');
 $kid=hash('sha256',$details['key']);$settings=j(['enabled_hint'=>true,'label'=>$cap==='ai-content'?'دستیار محتوا':'دستیار سایت']);$m=j(['format'=>'NW-SIGNED/1','kind'=>'module','id'=>'nw-'.$cap,'version'=>$version,'sequence'=>(int)$seq,'cms_min'=>'5.0.0','cms_max'=>'7.0.0','expires_utc'=>gmdate('Y-m-d\TH:i:s\Z',time()+180*86400),'key_id'=>$kid,'dependencies'=>[],'capabilities'=>[$cap],'files'=>['settings.json'=>hash('sha256',$settings)]]);
 if(!openssl_sign($m,$sig,$priv,OPENSSL_ALGO_SHA256))throw new RuntimeException('sign');$z=new ZipArchive();if($z->open($out,ZipArchive::CREATE|ZipArchive::EXCL)!==true)throw new RuntimeException('ZIP');$z->addFromString('manifest.json',$m);$z->addFromString('manifest.sig',base64_encode($sig));$z->addFromString('settings.json',$settings);if(!$z->close())throw new RuntimeException('ZIP');chmod($out,0600);echo "Fingerprint: ".$kid."\nPublic PEM:\n".$details['key'];
}catch(Throwable $e){fwrite(STDERR,$e instanceof DomainException?$e->getMessage()."\n":"Issuer failed.\n");exit(2);}
