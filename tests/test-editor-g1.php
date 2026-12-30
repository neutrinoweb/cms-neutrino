<?php
declare(strict_types=1);
require __DIR__.'/../app/theme.php';
$count=0;function check($b,$s){global $count;if(!$b)throw new RuntimeException('FAIL '.$s);echo 'PASS '.$s."\n";$count++;}
function fail($b,$s){try{nw_theme_validate_blocks([$b]);throw new RuntimeException('FAIL accepted '.$s);}catch(DomainException){check(true,$s);}}
$rich=['type'=>'rich-text','runs'=>[['text'=>'<script>alert(1)</script>','marks'=>['bold','italic']],['text'=>'سایت','link'=>'?page=home']],'style'=>['desktop'=>['align'=>'center','space'=>'wide'],'mobile'=>['space'=>'compact']]];
$blocks=[$rich,['type'=>'quote','text'=>'<img src=x onerror=alert(1)>'],['type'=>'list','ordered'=>true,'items'=>['One','Two']],['type'=>'table','header'=>true,'rows'=>[['A','B'],['x','<svg>']]]];
$v=nw_theme_validate_blocks($blocks);check($v===$blocks,'canonical new structure');
$h=nw_theme_render_blocks($v);check(str_contains($h,'&lt;script&gt;')&&!str_contains($h,'<script>')&&!str_contains($h,'<img src=x')&&!str_contains($h,'<svg>'),'no raw executable markup');
check(str_contains($h,'<em><strong>')&&str_contains($h,'href="?page=home"'),'safe marks and internal link');
check(str_contains($h,'nw-g-mobile-space-compact')&&str_contains($h,'nw-g-desktop-align-center'),'token classes');
check(str_contains($h,'<ol class="nwth-list">')&&str_contains($h,'<table class="nwth-table">')&&str_contains($h,'<th scope="col">'),'list/table semantic markup');
foreach(['javascript:alert(1)','https://example.com','?page=x&action=delete','?page=../x'] as $u)fail(['type'=>'rich-text','runs'=>[['text'=>'x','link'=>$u]]],'rejected link '.$u);
foreach([['x'],null,['bold','bold'],['bold','x']] as $marks)fail(['type'=>'rich-text','runs'=>[['text'=>'x','marks'=>$marks]]],'invalid marks');
fail(['type'=>'rich-text','runs'=>[['text'=>"x\0"]]],'control bytes');
fail(['type'=>'rich-text','runs'=>[['text'=>str_repeat('x',10001)]]],'maximum byte size');
fail(['type'=>'rich-text','runs'=>array_fill(0,161,['text'=>'x'])],'max format runs');
fail(['type'=>'list','ordered'=>1,'items'=>['x']],'boolean list type');
fail(['type'=>'table','header'=>true,'rows'=>[['A','B'],['x']]],'ragged table');
fail(['type'=>'table','header'=>true,'rows'=>[array_fill(0,7,'x')]],'table max columns');
foreach([['mobile'=>['align'=>'center;display:none']],['mobile'=>null],['foo'=>['align'=>'center']],['desktop'=>['background'=>'url(x)']],null] as $style)fail(['type'=>'text','text'=>'hello','style'=>$style],'reject unsafe or malformed style');
foreach(['corporate.nwtheme.zip','corporate-shop.nwtheme.zip'] as $name){$doc=nw_theme_import(__DIR__.'/../examples/'.$name);check(nw_theme_validate($doc)===$doc,'old theme canonical '.$name);echo 'HASH '.$name.' '.hash('sha256',json_encode($doc)).' '.hash('sha256',implode('',array_map(fn($p)=>nw_theme_render_blocks($p['blocks']),$doc['pages'])))."\n";}
echo 'G1 tests: '.$count." passed\n";
