<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);require dirname(__DIR__).'/app/core.php';
try{
 $version=$argv[1]??'';$seq=$argv[2]??'';$keyfile=$argv[3]??'';$out=$argv[4]??'';
 if(!preg_match('/\A(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})\z/D',$version)||!preg_match('/\A[1-9][0-9]{0,8}\z/D',$seq)||!is_file($keyfile)||is_link($keyfile)||!is_dir(dirname($out))||file_exists($out)||is_link($out))throw new DomainException('فرمت: version sequence private.pem output.nwmodule');
 $root=nw_g2_path(realpath(NW_ROOT)).'/';if(str_starts_with(nw_g2_path(realpath($keyfile)).'/',$root)||str_starts_with(nw_g2_path(realpath(dirname($out))).'/',$root))throw new DomainException('کلید و خروجی خارج از CMS لازم است.');
 $pass=rtrim(fgets(STDIN)?:'',"\r\n");$priv=openssl_pkey_get_private(file_get_contents($keyfile),$pass);$details=$priv?openssl_pkey_get_details($priv):false;if(!$details||$details['type']!==OPENSSL_KEYTYPE_RSA||$details['bits']<3072||$details['bits']>4096)throw new DomainException('کلید RSA خصوصی 3072/4096 لازم است');
 $mf=num($argv[5]??'25',1,100);$nf=num($argv[6]??'12',1,12);$label=txt($argv[7]??'فرم‌ساز درخواست مشتری',80);if(preg_match('/[<>\x00-\x1f]/',$label))throw new DomainException('نام نامعتبر');
 $kid=hash('sha256',$details['key']);$settings=j(['max_forms'=>$mf,'max_fields'=>$nf,'label'=>$label]);$m=j(['format'=>'NW-SIGNED/1','kind'=>'module','id'=>'nw-client-forms','version'=>$version,'sequence'=>(int)$seq,'cms_min'=>'7.0.0','cms_max'=>'7.0.0','expires_utc'=>gmdate('Y-m-d\TH:i:s\Z',time()+180*86400),'key_id'=>$kid,'dependencies'=>[],'capabilities'=>['client-forms'],'files'=>['settings.json'=>hash('sha256',$settings)]]);
 if(!openssl_sign($m,$sig,$priv,OPENSSL_ALGO_SHA256))throw new RuntimeException('sign');$z=new ZipArchive();if($z->open($out,ZipArchive::CREATE|ZipArchive::EXCL)!==true)throw new RuntimeException('ZIP');$z->addFromString('manifest.json',$m);$z->addFromString('manifest.sig',base64_encode($sig));$z->addFromString('settings.json',$settings);if(!$z->close())throw new RuntimeException('ZIP');chmod($out,0600);echo "Fingerprint: ".$kid."\nPublic PEM:\n".$details['key'];
}catch(Throwable $e){fwrite(STDERR,$e instanceof DomainException?$e->getMessage()."\n":"Issuer failed.\n");exit(2);}
