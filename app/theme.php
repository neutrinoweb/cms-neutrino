<?php
declare(strict_types=1);

/**
 * Neutrino CMS Stage B — declarative theme grammar v1 extension (backward compatible A).
 * Uploaded packages are read as bounded JSON, never extracted or executed.
 * Manifest SHA-256 confirms integrity, not authorship or publisher trust.
 */
const NW_THEME_MAX_ZIP_BYTES = 524288;
const NW_THEME_MAX_JSON_BYTES = 262144;

function nw_theme_error(string $message): never {
    throw new DomainException($message);
}
function nw_theme_keys(array $v,array $required,array $optional=[]): void {
    foreach ($required as $k) if (!array_key_exists($k,$v)) nw_theme_error('کلید لازم وجود ندارد: '.$k);
    foreach (array_keys($v) as $k) if (!is_string($k)||(!in_array($k,$required,true)&&!in_array($k,$optional,true))) nw_theme_error('کلید ناشناخته در ساختار قالب');
}
function nw_theme_str(mixed $v,int $max,string $field,bool $empty=false): string {
    if (!is_string($v)||strlen($v)>$max||(!$empty&&trim($v)==='')||preg_match('//u',$v)!==1||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v)) nw_theme_error('متن نامعتبر: '.$field);
    return $v;
}
function nw_theme_int(mixed $v,int $min,int $max,string $field): int {
    if (!is_int($v)||$v<$min||$v>$max) nw_theme_error('عدد نامعتبر: '.$field);
    return $v;
}
function nw_theme_slug(mixed $v): string {
    if (!is_string($v)||preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D',$v)!==1||strlen($v)>64) nw_theme_error('شناسه یا نامک نامعتبر');
    return $v;
}
function nw_theme_version(mixed $v): string {
    if (!is_string($v)||preg_match('/\A(?:0|[1-9][0-9]{0,3})\.(?:0|[1-9][0-9]{0,3})\.(?:0|[1-9][0-9]{0,3})\z/D',$v)!==1) nw_theme_error('نسخه قالب باید مانند 1.0.0 باشد');
    return $v;
}
function nw_theme_link(mixed $v): string {
    if (!is_string($v)||strlen($v)>80||preg_match('/\A(?:\?(?:page|post|product|nw_form)=[a-z0-9]+(?:-[a-z0-9]+)*|\?shop=1|#[a-z0-9]+(?:-[a-z0-9]+)*)\z/D',$v)!==1) nw_theme_error('لینک قالب باید داخلی و از نوع صفحه، نوشته، محصول، فرم یا فروشگاه باشد');
    if ($v!=='?shop=1'&&!str_starts_with($v,'#')) nw_theme_slug(substr($v,strpos($v,'=')+1));
    return $v;
}
function nw_theme_object(mixed $v): array {
    if (!is_array($v)||array_is_list($v)) nw_theme_error('ساختار شیء JSON نامعتبر');
    return $v;
}
function nw_theme_list(mixed $v,int $min,int $max): array {
    if (!is_array($v)||!array_is_list($v)||count($v)<$min||count($v)>$max) nw_theme_error('تعداد اجزای قالب مجاز نیست');
    return $v;
}
// G1 editor grammar. Optional styles are enum tokens, never user CSS.
function nw_g1_style(mixed $v):array {
 $v=nw_theme_object($v);nw_theme_keys($v,[],['desktop','tablet','mobile']);
 $out=[];$rules=['align'=>['start','center','end'],'space'=>['compact','normal','wide'],'width'=>['full','reading','narrow'],'surface'=>['plain','panel']];
 foreach(['desktop','tablet','mobile'] as $d)if(array_key_exists($d,$v)){
  $x=nw_theme_object($v[$d]);nw_theme_keys($x,[],array_keys($rules));$n=[];
  foreach($rules as $k=>$allowed)if(array_key_exists($k,$x)){if(!is_string($x[$k])||!in_array($x[$k],$allowed,true))nw_theme_error('تنظیم ظاهر نامعتبر');$n[$k]=$x[$k];}
  if($n)$out[$d]=$n;
 }
 if(!$out)nw_theme_error('تنظیم ظاهر خالی');return $out;
}
function nw_g1_rich(mixed $v):array {
 $out=[];$total=0;foreach(nw_theme_list($v,0,160) as $run){
  $r=nw_theme_object($run);nw_theme_keys($r,['text'],['marks','link']);
  $text=nw_theme_str($r['text'],10000,'rich.text',true);$total+=strlen($text);if($total>10000)nw_theme_error('متن غنی بیش از حد مجاز');
  $n=['text'=>$text];if(array_key_exists('marks',$r)){$m=nw_theme_list($r['marks'],1,3);foreach($m as $k)if(!is_string($k)||!in_array($k,['bold','italic','underline'],true))nw_theme_error('قالب‌بندی غیرمجاز');if(count(array_unique($m,SORT_STRING))!==count($m))nw_theme_error('قالب‌بندی تکراری');$n['marks']=array_values(array_intersect(['bold','italic','underline'],$m));}
  if(array_key_exists('link',$r))$n['link']=nw_theme_link($r['link']);$out[]=$n;
 }return $out;
}
function nw_g1_classes(array $style):string{
 $cls=['nwth-design'];foreach($style as $d=>$props)foreach($props as $k=>$v)$cls[]='nw-g-'.$d.'-'.$k.'-'.$v;return implode(' ',$cls);
}
function nw_g1_render_rich(array $runs):string{
 $html='';foreach($runs as $r){$t=nw_theme_escape($r['text']);foreach($r['marks']??[] as $m){$tag=['bold'=>'strong','italic'=>'em','underline'=>'u'][$m];$t='<'.$tag.'>'.$t.'</'.$tag.'>';}if(isset($r['link']))$t='<a href="'.nw_theme_escape($r['link']).'">'.$t.'</a>';$html.=$t;}return $html;
}
// H2 page content extension. Theme package schema v1 remains flat by explicit flag.
const NW_H2_MAX_DEPTH=2;const NW_H2_MAX_NODES=60;
function nw_h2_nodes(array $blocks):array { // only call on validated data
 $out=[];foreach($blocks as $b){$out[]=$b;if($b['type']==='group')$out=array_merge($out,nw_h2_nodes($b['children']));elseif($b['type']==='columns')foreach($b['columns'] as $col)$out=array_merge($out,nw_h2_nodes($col));}return $out;
}
function nw_h2_has_layout(array $blocks):bool{foreach($blocks as $b)if(in_array($b['type'],['group','columns'],true))return true;return false;}
function nw_theme_validate_blocks(array $blocks,bool $allowTree=true):array {$count=0;return nw_h2_validate_level($blocks,$allowTree,0,$count);}
function nw_h2_validate_level(array $blocks,bool $allowTree,int $depth,int &$count):array {
    if($depth>NW_H2_MAX_DEPTH)nw_theme_error('عمق چیدمان بیش از حد مجاز');nw_theme_list($blocks,0,NW_H2_MAX_NODES);
    $out=[];
    foreach ($blocks as $block) {
        $b=nw_theme_object($block);
        $style=array_key_exists('style',$b)?nw_g1_style($b['style']):null;unset($b['style']);
        $type=$b['type']??null;if(++$count>NW_H2_MAX_NODES)nw_theme_error('تعداد کل بلوک‌های چیدمان بیش از ۶۰ است');
        switch ($type) {
            case 'group':
                if(!$allowTree||$depth>=NW_H2_MAX_DEPTH)nw_theme_error('گروه در این سطح یا قالب مجاز نیست');nw_theme_keys($b,['type','children']);
                $n=['type'=>'group','children'=>nw_h2_validate_level(nw_theme_list($b['children'],0,NW_H2_MAX_NODES),$allowTree,$depth+1,$count)];break;
            case 'columns':
                if(!$allowTree||$depth>=NW_H2_MAX_DEPTH)nw_theme_error('ستون در این سطح یا قالب مجاز نیست');nw_theme_keys($b,['type','columns','layout','gap']);
                $layout=nw_theme_object($b['layout']);nw_theme_keys($layout,['desktop','tablet','mobile']);$l=[];foreach(['desktop','tablet','mobile'] as $d){if(!in_array($layout[$d],['row','stack'],true))nw_theme_error('چیدمان دستگاه نامعتبر');$l[$d]=$layout[$d];}
                if(!in_array($b['gap'],['compact','normal','wide'],true))nw_theme_error('فاصله ستون نامعتبر');$cols=[];foreach(nw_theme_list($b['columns'],2,3) as $col)$cols[]=nw_h2_validate_level(nw_theme_list($col,0,NW_H2_MAX_NODES),$allowTree,$depth+1,$count);
                $n=['type'=>'columns','columns'=>$cols,'layout'=>$l,'gap'=>$b['gap']];break;
            case 'hero':
                nw_theme_keys($b,['type','title','text'],['button_label','button_url']);
                $n=['type'=>'hero','title'=>nw_theme_str($b['title'],400,'hero.title'),'text'=>nw_theme_str($b['text'],2000,'hero.text',true)];
                if (array_key_exists('button_label',$b)!==array_key_exists('button_url',$b)) nw_theme_error('عنوان و آدرس دکمه باید با هم ثبت شوند');
                if (array_key_exists('button_label',$b)) $n+=['button_label'=>nw_theme_str($b['button_label'],180,'hero.button_label'),'button_url'=>nw_theme_link($b['button_url'])];
                break;
            case 'heading':
                nw_theme_keys($b,['type','text','level']);
                $n=['type'=>'heading','text'=>nw_theme_str($b['text'],500,'heading.text'),'level'=>nw_theme_int($b['level'],2,4,'heading.level')];
                break;
            case 'text':
                nw_theme_keys($b,['type','text']);
                $n=['type'=>'text','text'=>nw_theme_str($b['text'],10000,'text.text',true)];
                break;
            case 'rich-text':
                nw_theme_keys($b,['type','runs']);$n=['type'=>'rich-text','runs'=>nw_g1_rich($b['runs'])];break;
            case 'quote':
                nw_theme_keys($b,['type','text']);$n=['type'=>'quote','text'=>nw_theme_str($b['text'],5000,'quote.text',true)];break;
            case 'list':
                nw_theme_keys($b,['type','ordered','items']);if(!is_bool($b['ordered']))nw_theme_error('نوع فهرست نامعتبر');
                $n=['type'=>'list','ordered'=>$b['ordered'],'items'=>array_map(fn($x)=>nw_theme_str($x,1000,'list.item',true),nw_theme_list($b['items'],1,16))];break;
            case 'table':
                nw_theme_keys($b,['type','header','rows']);if(!is_bool($b['header']))nw_theme_error('سرستون نامعتبر');
                $rows=[];$width=null;foreach(nw_theme_list($b['rows'],1,12) as $r){$r=nw_theme_list($r,1,6);$width??=count($r);if(count($r)!==$width)nw_theme_error('جدول باید مستطیلی باشد');$rows[]=array_map(fn($x)=>nw_theme_str($x,1000,'table.cell',true),$r);}
                $n=['type'=>'table','header'=>$b['header'],'rows'=>$rows];break;
            case 'cards':
                nw_theme_keys($b,['type','title','items']);
                $items=[];
                foreach (nw_theme_list($b['items'],1,12) as $item) {
                    $item=nw_theme_object($item);nw_theme_keys($item,['title','text']);
                    $items[]=['title'=>nw_theme_str($item['title'],300,'cards.title'),'text'=>nw_theme_str($item['text'],1600,'cards.text',true)];
                }
                $n=['type'=>'cards','title'=>nw_theme_str($b['title'],400,'cards.section_title'),'items'=>$items];
                break;
            case 'cta':
                nw_theme_keys($b,['type','title','text','button_label','button_url']);
                $n=['type'=>'cta','title'=>nw_theme_str($b['title'],400,'cta.title'),'text'=>nw_theme_str($b['text'],2000,'cta.text',true),'button_label'=>nw_theme_str($b['button_label'],180,'cta.button_label'),'button_url'=>nw_theme_link($b['button_url'])];
                break;
            case 'blog-list':
                nw_theme_keys($b,['type','title','limit']);
                $n=['type'=>'blog-list','title'=>nw_theme_str($b['title'],400,'blog-list.title'),'limit'=>nw_theme_int($b['limit'],1,12,'blog-list.limit')];
                break;
            case 'product-list':
                nw_theme_keys($b,['type','title','limit'],['category_slug']);
                $n=['type'=>'product-list','title'=>nw_theme_str($b['title'],400,'product-list.title'),'limit'=>nw_theme_int($b['limit'],1,24,'product-list.limit')];
                if(array_key_exists('category_slug',$b))$n['category_slug']=nw_theme_slug($b['category_slug']);
                break;
            case 'product-detail':
                nw_theme_keys($b,['type','title']);
                $n=['type'=>'product-detail','title'=>nw_theme_str($b['title'],400,'product-detail.title')];
                break;
            case 'image':
                nw_theme_keys($b,['type','media_id','alt']);
                $n=['type'=>'image','media_id'=>nw_theme_int($b['media_id'],1,2147483647,'image.media_id'),'alt'=>nw_theme_str($b['alt'],400,'image.alt',true)];
                break;
            default:
                nw_theme_error('نوع بلوک ناشناخته یا غیرمجاز');
        }
        if($style!==null)$n['style']=$style;
        $out[]=$n;
    }
    if (strlen(json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>NW_THEME_MAX_JSON_BYTES) nw_theme_error('محتوای بلوک‌ها بیش از حد مجاز است');
    return $out;
}
function nw_theme_validate(array $theme): array {
    nw_theme_keys($theme,['id','name','version','settings','pages']);
    $id=nw_theme_slug($theme['id']);
    $name=nw_theme_str($theme['name'],200,'name');
    $version=nw_theme_version($theme['version']);
    $settings=nw_theme_object($theme['settings']);
    nw_theme_keys($settings,['background','surface','text','muted','accent']);
    $normalizedSettings=[];
    foreach (['background','surface','text','muted','accent'] as $k) {
        $v=$settings[$k];
        if (!is_string($v)||preg_match('/\A#[0-9a-fA-F]{6}\z/D',$v)!==1) nw_theme_error('رنگ نامعتبر: '.$k);
        $normalizedSettings[$k]=strtoupper($v);
    }
    $pages=[];$seen=[];
    foreach (nw_theme_list($theme['pages'],2,50) as $page) {
        $p=nw_theme_object($page);nw_theme_keys($p,['slug','title','blocks']);
        $slug=nw_theme_slug($p['slug']);
        if (isset($seen[$slug])) nw_theme_error('نامک تکراری در قالب');
        $seen[$slug]=true;
        if (!is_array($p['blocks'])) nw_theme_error('فهرست بلوک‌های قالب نامعتبر');
        $pages[]=['slug'=>$slug,'title'=>nw_theme_str($p['title'],300,'page.title'),'blocks'=>nw_theme_validate_blocks($p['blocks'],false)];
    }
    if (!isset($seen['home'],$seen['blog'])) nw_theme_error('قالب باید صفحه اصلی و وبلاگ داشته باشد');
    $result=['id'=>$id,'name'=>$name,'version'=>$version,'settings'=>$normalizedSettings,'pages'=>$pages];
    if (strlen(json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>NW_THEME_MAX_JSON_BYTES) nw_theme_error('محتوای قالب بیش از حد مجاز است');
    return $result;
}
function nw_theme_decode(string $json): array {
    try {$v=json_decode($json,true,32,JSON_THROW_ON_ERROR);}
    catch (JsonException $e) {nw_theme_error('فایل JSON قالب معتبر نیست');}
    return nw_theme_object($v);
}
function nw_theme_import(string $path): array {
    if (!class_exists('ZipArchive')) nw_theme_error('افزونه ZIP برای دریافت قالب لازم است');
    if (!is_file($path)||is_link($path)||!is_readable($path)||($size=filesize($path))===false||$size<1||$size>NW_THEME_MAX_ZIP_BYTES) nw_theme_error('حجم یا فایل بسته قالب نامعتبر است');
    $z=new ZipArchive();
    if ($z->open($path,ZipArchive::RDONLY|ZipArchive::CHECKCONS)!==true) nw_theme_error('بسته ZIP قالب خوانا نیست');
    try {
        if ($z->numFiles!==2) nw_theme_error('بسته باید دقیقاً دو فایل manifest.json و theme.json داشته باشد');
        $files=[];
        for ($i=0;$i<$z->numFiles;$i++) {
            $s=$z->statIndex($i,ZipArchive::FL_UNCHANGED);
            if (!is_array($s)||!isset($s['name'],$s['size'],$s['comp_size'])) nw_theme_error('اطلاعات فایل ZIP نامعتبر');
            $n=$s['name'];$max=$n==='manifest.json'?4096:NW_THEME_MAX_JSON_BYTES;
            if (!in_array($n,['manifest.json','theme.json'],true)||isset($files[$n])) nw_theme_error('مسیر، فایل اضافی یا تکراری در بسته قالب');
            if ($s['size']<1||$s['size']>$max||$s['comp_size']<1||$s['comp_size']>NW_THEME_MAX_ZIP_BYTES) nw_theme_error('حجم فایل داخل بسته نامعتبر');
            if (($s['encryption_method']??0)!==0) nw_theme_error('فایل رمزگذاری‌شده در بسته مجاز نیست');
            $os=0;$attrs=0;
            if (!$z->getExternalAttributesIndex($i,$os,$attrs,ZipArchive::FL_UNCHANGED)) nw_theme_error('ویژگی فایل ZIP قابل بررسی نیست');
            if ($os===ZipArchive::OPSYS_UNIX) {
                $kind=($attrs>>16)&0170000;
                // Some standard ZIP writers omit the file-type bits. Directory, symbolic links and special files are never accepted.
                if ($kind!==0&&$kind!==0100000) nw_theme_error('فایل غیرعادی یا پیوند نمادین در بسته مجاز نیست');
            }
            if (($attrs&0x10)!==0) nw_theme_error('پوشه در بسته قالب مجاز نیست');
            $data=$z->getFromIndex($i,$max+1,ZipArchive::FL_UNCHANGED);
            if (!is_string($data)||strlen($data)!==$s['size']||strlen($data)>$max) nw_theme_error('محتوای فایل ZIP نامعتبر');
            $files[$n]=$data;
        }
        if (!isset($files['manifest.json'],$files['theme.json'])) nw_theme_error('فایل لازم در بسته قالب وجود ندارد');
        $m=nw_theme_decode($files['manifest.json']);
        nw_theme_keys($m,['format','schema','id','name','version','files']);
        if ($m['format']!=='nwtheme'||$m['schema']!==1) nw_theme_error('نسخه ساختار بسته پشتیبانی نمی‌شود');
        $id=nw_theme_slug($m['id']);$name=nw_theme_str($m['name'],200,'name');$version=nw_theme_version($m['version']);
        $fs=nw_theme_object($m['files']);nw_theme_keys($fs,['theme.json']);
        $meta=nw_theme_object($fs['theme.json']);nw_theme_keys($meta,['size','sha256']);
        $hash=$meta['sha256'];
        if (!is_string($hash)||preg_match('/\A[a-f0-9]{64}\z/D',$hash)!==1||!is_int($meta['size'])||$meta['size']!==strlen($files['theme.json'])||!hash_equals($hash,hash('sha256',$files['theme.json']))) nw_theme_error('هش یا اندازه فایل قالب مطابقت ندارد');
        $theme=nw_theme_validate(nw_theme_decode($files['theme.json']));
        if ($theme['id']!==$id||$theme['name']!==$name||$theme['version']!==$version) nw_theme_error('مشخصات manifest و theme ناسازگار هستند');
        // Validate package-local page references. The page editor may later link to additional pages.
        $slugs=array_column($theme['pages'],'slug');
        foreach($theme['pages'] as $p)foreach($p['blocks'] as $b){
          $links=isset($b['button_url'])?[$b['button_url']]:[];if($b['type']==='rich-text')foreach($b['runs'] as $r)if(isset($r['link']))$links[]=$r['link'];
          foreach($links as $link)if(str_starts_with($link,'?page=')&&!in_array(substr($link,6),$slugs,true))nw_theme_error('لینک به صفحه تعریف‌نشده در قالب');
        }
        return $theme;
    } finally {$z->close();}
}
function nw_theme_escape(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
/**
 * Commerce rows are resolved by the trusted server, never imported from a theme.
 * Only normalized published catalogue data may cross into the renderer.
 */
function nw_theme_product_row(mixed $row): ?array {
    if(!is_array($row)||($row['status']??null)!=='published')return null;
    try {
        $slug=nw_theme_slug($row['slug']??null);
        $title=nw_theme_str($row['title']??null,500,'product.title');
        $description=nw_theme_str($row['description']??$row['excerpt']??'',20000,'product.description',true);
        $price=nw_theme_int($row['price_toman']??null,0,PHP_INT_MAX,'product.price');
        $category=$row['category_slug']??null;
        if($category!==null)$category=nw_theme_slug($category);
        $media=$row['media_id']??null;
        if($media!==null)$media=nw_theme_int($media,1,2147483647,'product.media_id');
        return ['slug'=>$slug,'title'=>$title,'description'=>$description,'price_toman'=>$price,'category_slug'=>$category,'media_id'=>$media];
    }catch(DomainException $ex){return null;}
}
function nw_theme_product_image(array $p,?callable $mediaUrl):string {
    $id=$p['media_id'];if($id===null||$mediaUrl===null)return '';
    $url=$mediaUrl($id);
    if(!is_string($url)||!in_array($url,['?media='.$id,'./?media='.$id],true))return '';
    return '<figure class="nwth-product-image"><img src="'.nw_theme_escape($url).'" alt="'.nw_theme_escape($p['title']).'" loading="lazy" decoding="async"></figure>';
}
function nw_theme_product_price(int $price):string {
    return '<span class="nwth-product-price">از <bdi dir="ltr">'.nw_theme_escape(preg_replace('/(?<=\d)(?=(?:\d{3})+$)/',',',(string)$price)).'</bdi> تومان</span>';
}
function nw_theme_render_blocks(array $blocks,array $posts=[],?callable $mediaUrl=null,array $commerce=[]): string {
    return nw_h2_render_level(nw_theme_validate_blocks($blocks),$posts,$mediaUrl,$commerce);
}
function nw_h2_render_level(array $blocks,array $posts,?callable $mediaUrl,array $commerce):string {
    $html='';$e='nw_theme_escape';
    foreach($blocks as $b) {
        if(isset($b['style']))$html.='<div class="'.nw_theme_escape(nw_g1_classes($b['style'])).'">';
        switch($b['type']) {
            case 'group':$html.='<div class="nwth-h2-group">'.nw_h2_render_level($b['children'],$posts,$mediaUrl,$commerce).'</div>';break;
            case 'columns':$cls='nwth-h2-columns nwth-h2-count-'.count($b['columns']).' nwth-h2-gap-'.$b['gap'];foreach($b['layout'] as $d=>$v)$cls.=' nwth-h2-'.$d.'-'.$v;$html.='<div class="'.$e($cls).'">';foreach($b['columns'] as $col)$html.='<div class="nwth-h2-column">'.nw_h2_render_level($col,$posts,$mediaUrl,$commerce).'</div>';$html.='</div>';break;
            case 'hero':
                $html.='<section class="nwth-hero"><div class="nwth-kicker">NEUTRINO / CORPORATE</div><h2>'.$e($b['title']).'</h2><p>'.$e($b['text']).'</p>';
                if(isset($b['button_url']))$html.='<a class="nwth-button" href="'.$e($b['button_url']).'">'.$e($b['button_label']).'<span aria-hidden="true"> ←</span></a>';
                $html.='</section>';break;
            case 'heading':
                $h='h'.$b['level'];$html.='<'.$h.' class="nwth-heading">'.$e($b['text']).'</'.$h.'>';break;
            case 'text':
                $html.='<p class="nwth-paragraph">'.$e($b['text']).'</p>';break;
            case 'rich-text':
                $html.='<p class="nwth-rich">'.nw_g1_render_rich($b['runs']).'</p>';break;
            case 'quote':
                $html.='<blockquote class="nwth-quote">'.$e($b['text']).'</blockquote>';break;
            case 'list':
                $tag=$b['ordered']?'ol':'ul';$html.='<'.$tag.' class="nwth-list">';foreach($b['items'] as $item)$html.='<li>'.$e($item).'</li>';$html.='</'.$tag.'>';break;
            case 'table':
                $html.='<div class="nwth-table-scroll" tabindex="0" role="region" aria-label="جدول محتوا"><table class="nwth-table">';
                foreach($b['rows'] as $i=>$row){if($i===0&&$b['header'])$html.='<thead>';if($i===($b['header']?1:0))$html.='<tbody>';$html.='<tr>';foreach($row as $cell){$tag=$i===0&&$b['header']?'th':'td';$html.='<'.$tag.($tag==='th'?' scope="col"':'').'>'.$e($cell).'</'.$tag.'>';}$html.='</tr>';if($i===0&&$b['header'])$html.='</thead>';}
                if(count($b['rows'])>($b['header']?1:0))$html.='</tbody>';$html.='</table></div>';break;
            case 'cards':
                $html.='<section class="nwth-card-section"><h2 class="nwth-heading">'.$e($b['title']).'</h2><div class="nwth-grid">';
                foreach($b['items'] as $i=>$item)$html.='<article class="nwth-card"><span class="nwth-index" aria-hidden="true">'.sprintf('%02d',$i+1).'</span><h3>'.$e($item['title']).'</h3><p>'.$e($item['text']).'</p></article>';
                $html.='</div></section>';break;
            case 'cta':
                $html.='<section class="nwth-cta"><div><h2>'.$e($b['title']).'</h2><p>'.$e($b['text']).'</p></div><a class="nwth-button" href="'.$e($b['button_url']).'">'.$e($b['button_label']).'</a></section>';break;
            case 'blog-list':
                $html.='<section class="nwth-card-section"><h2 class="nwth-heading">'.$e($b['title']).'</h2><div class="nwth-grid">';
                $count=0;
                foreach($posts as $post) {
                    if(!is_array($post)||!isset($post['slug'],$post['title'])||!is_string($post['title'])) continue;
                    if(isset($post['status'])&&$post['status']!=='published') continue;
                    try {$slug=nw_theme_slug($post['slug']);}catch(DomainException $ex){continue;}
                    $excerpt=$post['excerpt']??'';if(!is_string($excerpt))$excerpt='';
                    $html.='<article class="nwth-card nwth-post"><h3><a href="?post='.$e($slug).'">'.$e($post['title']).'</a></h3><p>'.$e($excerpt).'</p><a class="nwth-read" href="?post='.$e($slug).'">ادامه مطلب ←</a></article>';
                    if(++$count>=$b['limit'])break;
                }
                if($count===0)$html.='<p class="nwth-empty">'.($commerce['blog_search']??false?'نوشته‌ای مطابق جست‌وجو پیدا نشد.':'هنوز نوشته‌ای منتشر نشده است.').'</p>';
                $html.='</div></section>';break;
            case 'product-list':
                $html.='<section class="nwth-card-section nwth-catalog"><header class="nwth-product-header"><h2 class="nwth-heading">'.$e($b['title']).'</h2><a class="nwth-read" href="?shop=1">همه محصولات ←</a></header><div class="nwth-grid">';
                $count=0;$products=$commerce['products']??[];
                if(is_array($products))foreach($products as $raw) {
                    $p=nw_theme_product_row($raw);
                    if($p===null||(isset($b['category_slug'])&&$b['category_slug']!==$p['category_slug']))continue;
                    $description=$p['description'];
                    // Catalogue summary remains bounded in the public card; full body is resolved on product detail.
                    if(function_exists('mb_substr')&&mb_strlen($description,'UTF-8')>220)$description=mb_substr($description,0,220,'UTF-8').'…';
                    $html.='<article class="nwth-card nwth-product-card">'.nw_theme_product_image($p,$mediaUrl).'<h3><a href="?product='.$e($p['slug']).'">'.$e($p['title']).'</a></h3><p>'.$e($description).'</p><footer class="nwth-product-footer">'.nw_theme_product_price($p['price_toman']).'<a class="nwth-read" href="?product='.$e($p['slug']).'">جزئیات ←</a></footer></article>';
                    if(++$count>=$b['limit'])break;
                }
                if(!$count)$html.='<p class="nwth-empty">در این بخش هنوز محصول منتشرشده‌ای وجود ندارد.</p>';
                $html.='</div></section>';break;
            case 'product-detail':
                $p=nw_theme_product_row($commerce['product']??null);
                $html.='<section class="nwth-card-section nwth-product-detail"><h2 class="nwth-heading">'.$e($b['title']).'</h2>';
                if($p===null){$html.='<p class="nwth-empty">محصول در دسترس نیست.</p></section>';break;}
                $html.='<article class="nwth-card nwth-product-detail-grid">'.nw_theme_product_image($p,$mediaUrl).'<div><h3>'.$e($p['title']).'</h3>'.nw_theme_product_price($p['price_toman']).'<p>'.$e($p['description']).'</p><a class="nwth-read" href="?shop=1">بازگشت به فروشگاه ←</a></div></article></section>';
                break;
            case 'image':
                $url=$mediaUrl!==null?$mediaUrl($b['media_id']):null;
                // ID-only binding, never accept a theme-supplied path, protocol, encoded URL or external origin.
                if(is_string($url)&&strlen($url)<=200&&preg_match('~\A(?:\./)?\?media=[1-9][0-9]{0,9}\z~D',$url)===1)
                    $html.='<figure class="nwth-image"><img src="'.$e($url).'" alt="'.$e($b['alt']).'" loading="lazy" decoding="async"></figure>';
                else $html.='<div class="nwth-image-missing" role="note">تصویر انتخاب‌شده در دسترس نیست.</div>';
                break;
        }
        if(isset($b['style']))$html.='</div>';
    }
    return $html;
}
