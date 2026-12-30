<?php
declare(strict_types=1);
require __DIR__.'/../app/theme.php';
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function reject(callable $fn,string $label):void {try{$fn();}catch(DomainException $ex){check(true,$label);return;}throw new RuntimeException('Unexpected acceptance: '.$label);}
$t=nw_theme_import(__DIR__.'/../examples/corporate.nwtheme.zip');
check(count($t['pages'])===9,'exactly nine pages');
check(array_column($t['pages'],'slug')===['home','about','services','projects','process','team','faq','blog','contact'],'all expected page slugs');
check(nw_theme_validate($t)===$t,'normalized schema round trip');
$html=nw_theme_render_blocks($t['pages'][0]['blocks'],[
 ['slug'=>'live-post','title'=>'نوشته منتشرشده','excerpt'=>'متن واقعی','status'=>'published'],
 ['slug'=>'draft-post','title'=>'نوشته پیش‌نویس','status'=>'draft']
]);
check(str_contains($html,'?post=live-post'),'dynamic published blog binding');
check(!str_contains($html,'draft-post'),'draft post excluded');
$danger='<img src=x onerror=alert(1)>';
$x=nw_theme_render_blocks([['type'=>'text','text'=>$danger],['type'=>'image','media_id'=>1,'alt'=>$danger]],[],fn()=>'?media=1');
check(!str_contains($x,$danger)&&str_contains($x,'&lt;img'),'XSS in text/alt escaped');
check(str_contains($x,'src="?media=1"'),'typed image binding');
$x=nw_theme_render_blocks([['type'=>'image','media_id'=>1,'alt'=>'']],[],fn()=>'https://external.example/a');
check(!str_contains($x,'https://')&&str_contains($x,'nwth-image-missing'),'external media rejected');
foreach(['https://external.example','javascript:alert(1)','//external.example','?page=../outside','?page=x&action=delete','?page=x%0d%0a','?page=x#y'] as $link)
    reject(fn()=>nw_theme_validate_blocks([['type'=>'cta','title'=>'x','text'=>'x','button_label'=>'x','button_url'=>$link]]),'unsafe link blocked '.$link);
reject(fn()=>nw_theme_validate_blocks([['type'=>'raw-html','html'=>'<script>bad</script>']]),'unrecognized raw HTML block rejected');
reject(fn()=>nw_theme_validate_blocks([['type'=>'image','media_id'=>'1','alt'=>'']]),'image ID must be integer');
reject(fn()=>nw_theme_validate_blocks([['type'=>'text','text'=>"x\0y"]]),'NUL rejected');
reject(fn()=>nw_theme_validate_blocks([['type'=>'heading','text'=>'x','level'=>1]]),'heading H1 reserved to public shell');
reject(fn()=>nw_theme_validate_blocks([['type'=>'blog-list','title'=>'x','limit'=>99]]),'blog list capped');
$b=$t;$b['settings']['accent']='url(javascript:bad)';reject(fn()=>nw_theme_validate($b),'CSS injection rejected');
$b=$t;$b['pages'][]=$b['pages'][0];reject(fn()=>nw_theme_validate($b),'duplicate page rejected');
$b=$t;array_pop($b['pages']);$b['pages']=array_values(array_filter($b['pages'],fn($p)=>$p['slug']!=='blog'));reject(fn()=>nw_theme_validate($b),'missing blog rejected');

function fixture(array $t,?callable $change=null):string {
 $p=tempnam(sys_get_temp_dir(),'nwtheme-');
 $data=json_encode($t,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 $m=['format'=>'nwtheme','schema'=>1,'id'=>$t['id'],'name'=>$t['name'],'version'=>$t['version'],'files'=>['theme.json'=>['size'=>strlen($data),'sha256'=>hash('sha256',$data)]]];
 $entries=['manifest.json'=>json_encode($m,JSON_UNESCAPED_UNICODE),'theme.json'=>$data];
 if($change)$entries=$change($entries,$m,$data);
 $z=new ZipArchive();if($z->open($p,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('Cannot write fixture');
 foreach($entries as $n=>$v){if(is_array($v)){[$v,$attr]=$v;$z->addFromString($n,$v);$z->setExternalAttributesName($n,ZipArchive::OPSYS_UNIX,$attr);}else $z->addFromString($n,$v);}
 $z->close();return $p;
}
function rejectZip(array $t,string $name,?callable $change=null):void{
 $p=fixture($t,$change);try{reject(fn()=>nw_theme_import($p),$name);}finally{unlink($p);}
}
rejectZip($t,'extra executable PHP',fn($f)=>$f+['shell.php'=>'<?php echo "no";']);
rejectZip($t,'extra JS',fn($f)=>$f+['app.js'=>'alert(1)']);
rejectZip($t,'traversal rejected',fn($f)=>['manifest.json'=>$f['manifest.json'],'../theme.json'=>$f['theme.json']]);
rejectZip($t,'absolute path rejected',fn($f)=>['manifest.json'=>$f['manifest.json'],'/theme.json'=>$f['theme.json']]);
rejectZip($t,'backslash path rejected',fn($f)=>['manifest.json'=>$f['manifest.json'],'dir\\theme.json'=>$f['theme.json']]);
rejectZip($t,'ZIP symlink rejected',fn($f)=>['manifest.json'=>$f['manifest.json'],'theme.json'=>[$f['theme.json'],0120777<<16]]);
rejectZip($t,'ZIP directory rejected',fn($f)=>['manifest.json'=>$f['manifest.json'],'theme.json'=>[$f['theme.json'],0040755<<16]]);
rejectZip($t,'ZIP content checksum mismatch',fn($f)=>array_replace($f,['theme.json'=>str_replace('nw-corporate','nw-corruptxx',$f['theme.json'])]));
rejectZip($t,'ZIP declared size mismatch',function($f,$m){$m['files']['theme.json']['size']++;return array_replace($f,['manifest.json'=>json_encode($m,JSON_UNESCAPED_UNICODE)]);});
rejectZip($t,'ZIP unsupported manifest version',function($f,$m){$m['schema']=2;return array_replace($f,['manifest.json'=>json_encode($m,JSON_UNESCAPED_UNICODE)]);});
rejectZip($t,'ZIP metadata mismatch',function($f,$m){$m['id']='other';return array_replace($f,['manifest.json'=>json_encode($m,JSON_UNESCAPED_UNICODE)]);});
rejectZip($t,'ZIP JSON uncompressed size cap',fn($f)=>array_replace($f,['theme.json'=>str_repeat('x',NW_THEME_MAX_JSON_BYTES+1)]));
$b=$t;$b['pages'][0]['blocks'][0]['button_url']='?page=does-not-exist';rejectZip($b,'package link to missing page');
$b=$t;$b['pages'][0]['blocks'][0]['script']='alert(1)';rejectZip($b,'package unknown executable property');
echo "ALL THEME TESTS PASSED\n";
