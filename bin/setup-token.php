<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$private=dirname(__DIR__).'/private';
if(is_link($private)||is_file($private.'/config.php')||is_link($private.'/config.php')){fwrite(STDERR,"Already installed.\n");exit(1);}
if(!is_dir($private)&&!mkdir($private,0700,true))exit(1);
@chmod($private,0700);
$file=$private.'/setup.token';
$old=umask(0077);$fh=@fopen($file,'x');umask($old);
if(!$fh){fwrite(STDERR,"Token already exists. Read private/setup.token locally.\n");exit(1);}
$token=bin2hex(random_bytes(32));
if((DIRECTORY_SEPARATOR!=='\\'&&!chmod($file,0600))||fwrite($fh,$token)!==strlen($token)||!fflush($fh)){fclose($fh);@unlink($file);fwrite(STDERR,"Token could not be saved securely.\n");exit(1);}
if(!fclose($fh)){@unlink($file);exit(1);}
echo "One-time setup token: $token\n";
