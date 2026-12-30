<?php
declare(strict_types=1);
/** VvvebJs adapter. Only validated NW CMS documents cross this boundary, never HTML/PHP/JS. */
function nw_vv_page(?array $u,int $id):array{
 h5_need($u,'edit_page');$r=content_row($id);
 if($r['kind']!=='page'){http_response_code(404);throw new DomainException('صفحه پیدا نشد.');}
 h12_trash_guard($r);return $r;
}
function nw_vv_block_tree(array $blocks,array $posts,array $catalog):string{
 $html='';foreach($blocks as $b){$type=$b['type'];$data=$b;
 if($type==='group')unset($data['children']);elseif($type==='columns')unset($data['columns']);
 $cls='nw-vv-block'.(isset($b['style'])?' '.nw_g1_classes($b['style']):'');
 $html.='<section class="'.e($cls).'" data-nw-type="'.e($type).'" data-nw-block="'.e(j($data)).'">';
 if($type==='group')$html.='<div class="nwth-h2-group nw-vv-list" data-nw-list="group">'.nw_vv_block_tree($b['children'],$posts,$catalog).'</div>';
 elseif($type==='columns'){$c='nwth-h2-columns nwth-h2-count-'.count($b['columns']).' nwth-h2-gap-'.$b['gap'];foreach($b['layout'] as $d=>$v)$c.=' nwth-h2-'.$d.'-'.$v;
 $html.='<div class="'.e($c).'" data-nw-columns="1">';foreach($b['columns'] as $col)$html.='<div class="nw-vv-list nwth-h2-column" data-nw-list="column">'.nw_vv_block_tree($col,$posts,$catalog).'</div>';$html.='</div>';}
 else{$leaf=$b;unset($leaf['style']);$html.='<div class="nw-vv-content">'.nw_theme_render_blocks([$leaf],$posts,fn(int $id):string=>'?media='.$id,['products'=>$catalog]).'</div>';}
 $html.='</section>';}return $html;
}
function nw_vv_canvas(array $r,array $d):never{
 // A same-origin canvas is required for Vvveb DOM inspection; scripts and form actions are forbidden.
 header("Content-Security-Policy: default-src 'self'; script-src 'none'; style-src 'self'; img-src 'self' data:; font-src 'self'; object-src 'none'; base-uri 'none'; form-action 'none'; frame-src 'none'; frame-ancestors 'self'; sandbox allow-same-origin");
 header('Cache-Control: no-store');header('X-Robots-Tag: noindex, nofollow');
 $tid=(int)setting('active_theme');echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>بوم ویرایش</title><link rel="stylesheet" href="assets/app.css?v=g1-install-ux"><link rel="stylesheet" href="assets/public-theme.css?v=h13">';if($tid)echo '<link rel="stylesheet" href="?theme_css='.e($tid).'">';echo '<link rel="stylesheet" href="assets/vvveb-adapter.css?v=1"></head><body class="public-site nw-vv-canvas" data-nw-revision="'.e($r['revision']).'"><main class="site-main nw-vv-list" id="nw-vv-root" data-nw-list="root">'.nw_vv_block_tree($d['blocks'],blog_posts(),nwcm_b_catalog('', '',60)).'</main></body></html>';exit;
}
function nw_vv_editor(array $u,array $r,array $d):never{
 header('Cache-Control: no-store');header('X-Robots-Tag: noindex, nofollow');
 $id=(int)$r['id'];$url='?admin=pages&amp;edit='.$id;
 $config=['id'=>$id,'revision'=>(int)$r['revision'],'csrf'=>$_SESSION['csrf'],'media'=>h13_editor_media($d),'posts'=>array_slice(blog_posts(),0,12),'products'=>array_map(fn($p)=>['slug'=>$p['slug'],'title'=>$p['title'],'excerpt'=>$p['excerpt'],'description'=>$p['description']??$p['excerpt'],'category_slug'=>$p['category_slug'],'price_toman'=>(string)$p['price_toman'],'media_id'=>$p['media_id']],nwcm_b_catalog('', '',60))];
 $assistant='';if(function_exists('nwca_mount')){ob_start();try{nwca_mount($u,'pages',$id);$assistant=(string)ob_get_contents();}finally{ob_end_clean();}}
 $shell=file_get_contents(NW_ROOT.'/app/visual-editor-shell.html');if(!is_string($shell))throw new RuntimeException('Editor shell unavailable');
 echo strtr($shell,['{{BACK_URL}}'=>$url,'{{PAGE_TITLE}}'=>e($d['title']),'{{CONFIG_JSON}}'=>e(j($config)),'{{AI_ASSISTANT}}'=>$assistant]);exit;
}
function nw_vv_document(array $r):array{
 $expected=num($_POST['revision']??null);if((int)$r['revision']!==$expected){http_response_code(409);throw new DomainException('نسخه صفحه تغییر کرده است. پیش از تغییر دوباره بازخوانی کنید.');}
 $raw=$_POST['blocks_json']??null;if(!is_string($raw)||strlen($raw)>NW_THEME_MAX_JSON_BYTES*2)throw new DomainException('حجم محتوای بصری نامعتبر است.');
 // Retain original title, excerpt and SEO; the frontend cannot submit these fields.
 $d=content_doc(obj($r['draft_json']));$d['blocks']=obj($raw);$d=content_doc($d);validate_media_refs($d);return $d;
}
function nw_vv_http(?array $u):never{
 $keys=array_intersect(['visual_editor','visual_canvas','visual_save','visual_preview'],array_keys($_GET));
 if(count($keys)!==1)throw new DomainException('مسیر ویرایش بصری نامعتبر است.');$key=reset($keys);
 $allowed=$key==='visual_canvas'?[$key,'r']:[$key];if(array_diff(array_keys($_GET),$allowed))throw new DomainException('پارامتر ویرایش نامعتبر است.');
 if(isset($_GET['r'])&&(!is_string($_GET['r'])||!preg_match('/\A[0-9.]{1,24}\z/D',$_GET['r'])))throw new DomainException('پارامتر بوم نامعتبر است.');
 $method=$_SERVER['REQUEST_METHOD']??'GET';$write=in_array($key,['visual_save','visual_preview'],true);
 if(($write&&$method!=='POST')||(!$write&&!in_array($method,['GET','HEAD'],true))){http_response_code(405);throw new DomainException('روش درخواست نامعتبر است.');}
 if($key==='visual_save'){
  header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
  try{csrf_check();$r=nw_vv_page($u,num($_GET[$key]));if(array_diff(array_keys($_POST),['csrf','revision','blocks_json']))throw new DomainException('فیلد ارسال نامعتبر است.');$d=nw_vv_document($r);content_save($u,(int)$r['id'],(int)$r['revision'],$d);echo j(['ok'=>true,'revision'=>(int)$r['revision']+1]);}
  catch(DomainException|JsonException $x){if(http_response_code()<400)http_response_code(400);echo j(['ok'=>false,'message'=>$x instanceof DomainException?$x->getMessage():'ساختار ورودی نامعتبر است.']);}
  catch(Throwable $x){http_response_code(500);error_log('NW visual save: '.get_class($x));echo j(['ok'=>false,'message'=>'ذخیره انجام نشد. گزارش سرور را بررسی کنید.']);}exit;
 }
 $r=nw_vv_page($u,num($_GET[$key]));$d=content_doc(obj($r['draft_json']));
 if($key==='visual_preview'){csrf_check();if(array_diff(array_keys($_POST),['csrf','revision','blocks_json']))throw new DomainException('فیلد ارسال نامعتبر است.');$d=nw_vv_document($r);public_view($d,'page',$r['slug'],true);exit;}
 if($key==='visual_canvas')nw_vv_canvas($r,$d);nw_vv_editor($u,$r,$d);
}
