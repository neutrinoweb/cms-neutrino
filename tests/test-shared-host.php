<?php
declare(strict_types=1);
require __DIR__.'/../app/core.php';
require NW_ROOT.'/app/install.php';
require NW_ROOT.'/app/extensions.php';
require NW_ROOT.'/app/core-updater.php';
$n=0;function ck(bool $b,string $label):void{global $n;if(!$b)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";$n++;}
function reject_target(string $p):void{try{nwcm_d_core_target($p);}catch(DomainException){ck(true,'reject '.$p);return;}throw new RuntimeException('accepted '.$p);}
$web=NW_PUBLIC;ck($web!==''&&in_array(basename($web),['public','public_html'],true),'recognized layout');
ck(nw_g2_docroot_exact(NW_ROOT,$web,$web),'real exact document root');
ck(!nw_g2_docroot_exact(NW_ROOT,$web,NW_ROOT),'reject parent as document root');
ck(!nw_g2_docroot_exact(NW_ROOT,$web,NW_PRIVATE),'reject private as document root');
ck(!nw_g2_docroot_exact(NW_ROOT,$web,null),'reject missing document root');
$_SERVER['DOCUMENT_ROOT']=$web;$_SERVER['REMOTE_ADDR']='127.0.0.1';
ck(nw_g2_runtime_layout(),'runtime separation');
$r=install_requirements();ck($r['DocumentRoot پوشه public']&&$r['Private storage خارج DocumentRoot'],'installer layout gates');
$_SERVER['DOCUMENT_ROOT']=NW_ROOT;
$r=install_requirements();ck(!$r['DocumentRoot پوشه public']&&!$r['Private storage خارج DocumentRoot'],'installer rejects parent');
$_SERVER['DOCUMENT_ROOT']=$web;
ck(realpath(nwcm_d_core_target('public/index.php'))===realpath($web.'/index.php'),'signed public path mapped');
ck(realpath(nwcm_d_core_target('public/assets/app.css'))===realpath($web.'/assets/app.css'),'signed asset mapped');
ck(realpath(nwcm_d_core_target('app/core.php'))===realpath(NW_ROOT.'/app/core.php'),'signed app path unchanged');
reject_target('private/config.php');reject_target('public/assets/../index.php');reject_target('public/assets/missing-fixture.css');reject_target('public_html/index.php');
$file=$web.'/google1111111111111111.html';
if(file_exists($file)||is_link($file))throw new RuntimeException('Unexpected fixture exists');
try{ck(!nwgsc_collision(basename($file)),'no verification collision');file_put_contents($file,'fixture');ck(nwgsc_collision(basename($file)),'physical verification collision detected');}finally{if(is_file($file))unlink($file);}
$wrong=NW_ROOT.'/'.(basename($web)==='public'?'public_html':'public');
if(file_exists($wrong)||is_link($wrong))throw new RuntimeException('Unexpected alternate exists');
mkdir($wrong);
try{ck(nw_g2_public_dir(NW_ROOT)===null,'ambiguous layouts rejected');}finally{rmdir($wrong);}
$nested=$web.'/private';mkdir($nested);
try{ck(!nw_g2_docroot_exact(NW_ROOT,$web,$web),'reject exposed residual private directory');}finally{rmdir($nested);}
echo "TOTAL $n\n";
