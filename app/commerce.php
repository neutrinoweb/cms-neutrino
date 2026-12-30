<?php
declare(strict_types=1);
// Commerce stage B core. Payment entry is intentionally internal; Stage C supplies authenticated verification.
function nwcm_b_enabled():bool{return nwcm_b_ready()&&(int)val("SELECT enabled FROM nwcm_modules WHERE module_key='commerce'")===1;}
function nwcm_b_test_mode():bool{return getenv('NWCM_TEST_MODE')==='1'&&function_exists('nwcm_c_fixture_transport')&&str_starts_with((string)(config()['db_name']??''),'nwcm_c_fixture_')&&(PHP_SAPI==='cli'||(PHP_SAPI==='cli-server'&&in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)));}
function nwcm_b_sales_open():bool{return (!function_exists('nwcm_f1_integrity_ok')||nwcm_f1_integrity_ok())&&nwcm_b_enabled()&&setting('commerce_sales',false)===true&&(function_exists('nwcm_c_gateway_ready')&&nwcm_c_gateway_ready());}
function nwcm_b_need_ready():void{if(!nwcm_b_ready())throw new DomainException('ماژول فروشگاه نصب نشده است.');}
function nwcm_b_need_catalog():void{if(!nwcm_b_enabled()){http_response_code(404);throw new DomainException('فروشگاه در حال حاضر در دسترس نیست.');}}
function nwcm_b_need_sales():void{if(!nwcm_b_sales_open()){http_response_code(409);throw new DomainException('فروش و ایجاد سفارش تا تکمیل پرداخت بسته است.');}}
function nwcm_b_price(mixed $v):int{return num($v,0,1000000000000);}
function nwcm_b_irr(mixed $toman):int{return num($toman,0,100000000000)*10;}
function nwcm_b_money(int|string $irr):string{$n=(int)$irr;if($n<0||$n%10!==0)throw new RuntimeException('Invalid IRR display');return number_format(intdiv($n,10)).' تومان';}
function nwcm_b_admin_module(array $u,bool $enabled,bool $sales):void{
 need($u,'owner');nwcm_b_need_ready();if($sales&&(!$enabled||!function_exists('nwcm_c_gateway_ready')||!nwcm_c_gateway_ready()))throw new DomainException('تا اتصال و تأیید درگاه، امکان گشایش فروش نیست.');
 tx(function()use($u,$enabled,$sales){one("SELECT key_name FROM nwcm_settings WHERE key_name='commerce_sales' FOR UPDATE");if($sales&&(!function_exists('nwcm_c_gateway_ready')||!nwcm_c_gateway_ready()))throw new DomainException('درگاه آماده نیست؛ فروش بسته ماند.');query("UPDATE nwcm_modules SET enabled=? WHERE module_key='commerce'",[$enabled?1:0]);set_setting('commerce_sales',$sales);audit($u,'commerce.gate',($enabled?'catalog-on':'catalog-off').'/'.($sales?'sales-on':'sales-off'));});
}
function nwcm_b_customer():?array{
 if(!nwcm_b_ready()||!isset($_SESSION['custid'])||!is_int($_SESSION['custid']))return null;
 if(time()-(int)($_SESSION['cust_seen']??0)>3600||time()-(int)($_SESSION['cust_logged']??0)>43200){unset($_SESSION['custid'],$_SESSION['cust_seen'],$_SESSION['cust_logged']);return null;}
 $r=one("SELECT id,email,name,status FROM nwcm_customers WHERE id=? AND status='active'",[$_SESSION['custid']]);if(!$r){unset($_SESSION['custid'],$_SESSION['cust_seen'],$_SESSION['cust_logged']);return null;}$_SESSION['cust_seen']=time();return $r;
}
function nwcm_b_need_customer(?array $c):void{if(!$c){http_response_code(403);throw new DomainException('برای ادامه وارد حساب مشتری شوید.');}}
function nwcm_b_customer_login(string $email,string $password):void{
 nwcm_b_need_ready();login_rate('shop:'.$email);$r=one("SELECT id,password_hash FROM nwcm_customers WHERE email=? AND status='active'",[$email]);$hash=$r['password_hash']??'$2y$12$/S9mK5uwDl9fU7l5Ea/7Vujz8SKOksZrXK/EFRthoZ33B5IUKSGty';
 if(!password_verify($password,$hash)||!$r)throw new DomainException('ایمیل یا رمز صحیح نیست.');
 session_regenerate_id(true);$_SESSION=['custid'=>(int)$r['id'],'cust_seen'=>time(),'cust_logged'=>time(),'csrf'=>bin2hex(random_bytes(32))];
 $b=login_bucket('shop:'.$email);query('DELETE FROM nwcm_rate WHERE bucket=?',[$b[1]]);
 if(password_needs_rehash($r['password_hash'],PASSWORD_DEFAULT))query('UPDATE nwcm_customers SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$r['id']]);
}
function nwcm_b_customer_register(string $email,string $name,string $password):void{
 nwcm_b_need_catalog();login_rate('shop-register:'.$email);
 try{query('INSERT INTO nwcm_customers(email,name,password_hash) VALUES(?,?,?)',[$email,$name,password_hash($password,PASSWORD_DEFAULT)]);}catch(PDOException $x){if($x->getCode()==='23000')throw new DomainException('ساخت حساب ممکن نشد؛ اگر ثبت‌نام کرده‌اید وارد شوید.');throw $x;}
 nwcm_b_customer_login($email,$password);
}
function nwcm_b_customer_logout():void{unset($_SESSION['custid'],$_SESSION['cust_seen'],$_SESSION['cust_logged']);session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));}
function nwcm_b_sku(mixed $v):string{$s=txt($v,80);if(!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,79}\z/D',$s))throw new DomainException('SKU باید حروف لاتین، عدد و ._- باشد.');return strtoupper($s);}
function nwcm_b_options(mixed $raw):array{
 $s=txt($raw,1000,false);$out=[];if($s==='')return [];
 foreach(preg_split('/\R/u',$s) as $line){if(trim($line)==='')continue;$pair=explode('=',$line,2);if(count($pair)!==2)throw new DomainException('هر ویژگی به صورت نام=مقدار باشد.');$name=txt($pair[0],60);$value=txt($pair[1],80);if(isset($out[$name]))throw new DomainException('ویژگی تکراری');$out[$name]=$value;}
 if(count($out)>6)throw new DomainException('حداکثر ۶ ویژگی');ksort($out,SORT_STRING);$result=[];foreach($out as $name=>$value)$result[]=['name'=>(string)$name,'value'=>$value];return $result;
}
function nwcm_b_category_save(array $u,?int $id,string $slug,string $title,string $status):void{
 need($u,'owner');nwcm_b_need_ready();if(!in_array($status,['active','archived'],true))throw new DomainException('وضعیت دسته نامعتبر');
 try{if($id)query('UPDATE nwcm_b_categories SET title=?,status=? WHERE id=?',[$title,$status,$id]);else query('INSERT INTO nwcm_b_categories(slug,title,status) VALUES(?,?,?)',[$slug,$title,$status]);}catch(PDOException $x){if($x->getCode()==='23000')throw new DomainException('نشانی دسته تکراری است.');throw $x;}audit($u,'commerce.category',$slug);
}
function nwcm_b_product(int $id):array{return one('SELECT p.*,c.title category_title,c.slug category_slug,c.status category_status FROM nwcm_b_products p JOIN nwcm_b_categories c ON c.id=p.category_id WHERE p.id=?',[$id])??throw new DomainException('محصول پیدا نشد.');}
function nwcm_b_product_save(array $u,?int $id,int $cat,string $slug,string $title,string $description,string $status):int{
 need($u,'owner');nwcm_b_need_ready();if(!in_array($status,['draft','published','archived'],true))throw new DomainException('وضعیت محصول نامعتبر');
 try{return tx(function()use($u,$id,$cat,$slug,$title,$description,$status){
 $category=one('SELECT id,status FROM nwcm_b_categories WHERE id=? FOR UPDATE',[$cat]);if(!$category)throw new DomainException('دسته نامعتبر');
 if($id){$p=one('SELECT id FROM nwcm_b_products WHERE id=? FOR UPDATE',[$id]);if(!$p)throw new DomainException('محصول پیدا نشد.');}
 if($status==='published'&&($category['status']!=='active'||!$id||!one("SELECT id FROM nwcm_b_variants WHERE product_id=? AND status='active' AND price_irr>0 LIMIT 1",[$id])))throw new DomainException('برای انتشار دسته فعال و حداقل یک گونه فعال با قیمت مثبت لازم است.');
 if($id)query('UPDATE nwcm_b_products SET category_id=?,title=?,description=?,status=? WHERE id=?',[$cat,$title,$description,$status,$id]);else{query('INSERT INTO nwcm_b_products(category_id,slug,title,description,status) VALUES(?,?,?,?,?)',[$cat,$slug,$title,$description,$status]);$id=(int)db()->lastInsertId();}
 audit($u,'commerce.product',(string)$id);return $id;});}
 catch(PDOException $x){if($x->getCode()==='23000')throw new DomainException('نشانی محصول تکراری است.');throw $x;}
}
function nwcm_b_variant_save(array $u,int $pid,?int $id,string $sku,string $title,array $options,int $price,string $status):int {
 need($u,'owner');nwcm_b_need_ready();if($price<10||$price%10!==0||!in_array($status,['active','archived'],true))throw new DomainException('قیمت یا وضعیت گونه نامعتبر');
 try{return tx(function()use($u,$pid,$id,$sku,$title,$options,$price,$status){
 $p=one('SELECT status FROM nwcm_b_products WHERE id=? FOR UPDATE',[$pid]);if(!$p)throw new DomainException('محصول پیدا نشد.');$doc=j($options);$hash=hash('sha256',$doc);
 if($id){$v=one('SELECT id FROM nwcm_b_variants WHERE id=? AND product_id=? FOR UPDATE',[$id,$pid]);if(!$v)throw new DomainException('گونه متعلق به محصول نیست.');if($status==='archived'&&$p['status']==='published'&&!one("SELECT id FROM nwcm_b_variants WHERE product_id=? AND id<>? AND status='active' LIMIT 1",[$pid,$id]))throw new DomainException('ابتدا محصول را از انتشار خارج کنید؛ آخرین گونه فعال قابل بایگانی نیست.');
 query('UPDATE nwcm_b_variants SET sku=?,title=?,options_json=?,options_hash=?,price_irr=?,status=? WHERE id=?',[$sku,$title,$doc,$hash,$price,$status,$id]);}
 else{query('INSERT INTO nwcm_b_variants(product_id,sku,title,options_json,options_hash,price_irr,status) VALUES(?,?,?,?,?,?,?)',[$pid,$sku,$title,$doc,$hash,$price,$status]);$id=(int)db()->lastInsertId();}
 audit($u,'commerce.variant',(string)$id);return $id;});}
 catch(PDOException $x){if($x->getCode()==='23000')throw new DomainException('SKU یا ترکیب ویژگی‌ها تکراری است.');throw $x;}
}
function nwcm_b_gallery_save(array $u,int $pid,array $ids):void{
 need($u,'owner');nwcm_b_need_ready();nwcm_b_product($pid);if(count($ids)>12||count($ids)!==count(array_unique($ids)))throw new DomainException('حداکثر ۱۲ تصویر یکتا');
 tx(function()use($u,$pid,$ids){foreach($ids as $mid)if(!one('SELECT id FROM nwcm_media WHERE id=?',[$mid]))throw new DomainException('تصویر نامعتبر');query('DELETE FROM nwcm_b_product_media WHERE product_id=?',[$pid]);foreach($ids as $pos=>$mid)query('INSERT INTO nwcm_b_product_media(product_id,media_id,sort_order) VALUES(?,?,?)',[$pid,$mid,$pos]);audit($u,'commerce.gallery',(string)$pid);});
}
function nwcm_b_stock_locked(int $variant,int $stockDelta,int $reserveDelta,string $reason,?int $order=null,?int $actor=null):void{
 $r=one('SELECT stock_qty,reserved_qty FROM nwcm_b_variants WHERE id=? FOR UPDATE',[$variant]);if(!$r)throw new DomainException('گونه پیدا نشد');$stock=(int)$r['stock_qty']+$stockDelta;$reserved=(int)$r['reserved_qty']+$reserveDelta;
 if($stock<0||$stock>1000000||$reserved<0||$reserved>$stock)throw new DomainException('موجودی آزاد کافی نیست یا رزرو فعال وجود دارد.');
 query('UPDATE nwcm_b_variants SET stock_qty=?,reserved_qty=? WHERE id=?',[$stock,$reserved,$variant]);query('INSERT INTO nwcm_b_stock_moves(variant_id,order_id,actor_user_id,delta_stock,delta_reserved,reason) VALUES(?,?,?,?,?,?)',[$variant,$order,$actor,$stockDelta,$reserveDelta,$reason]);
}
function nwcm_b_stock_adjust(array $u,int $variant,int $delta):void{need($u,'owner');nwcm_b_need_ready();if($delta===0||$delta<-1000000||$delta>1000000)throw new DomainException('تعدیل موجودی نامعتبر');tx(function()use($u,$variant,$delta){nwcm_b_stock_locked($variant,$delta,0,'adjust',null,(int)$u['id']);audit($u,'commerce.stock',(string)$variant);});}
function nwcm_b_shipping_save(array $u,?int $id,string $title,string $kind,int $price,string $status):void{
 need($u,'owner');nwcm_b_need_ready();if(!in_array($kind,['pickup','delivery'],true)||!in_array($status,['active','archived'],true)||$price<0||$price%10!==0)throw new DomainException('روش ارسال نامعتبر');
 if($id)query('UPDATE nwcm_b_shipping SET title=?,kind=?,price_irr=?,status=? WHERE id=?',[$title,$kind,$price,$status,$id]);else query('INSERT INTO nwcm_b_shipping(title,kind,price_irr,status) VALUES(?,?,?,?)',[$title,$kind,$price,$status]);audit($u,'commerce.shipping',$title);
}
function nwcm_b_catalog(string $search='',string $category='',int $limit=60):array{
 if(!nwcm_b_enabled())return [];
 $s="SELECT p.id,p.slug,p.title,p.description,p.status,c.slug category_slug, MIN(v.price_irr) price_irr,(SELECT media_id FROM nwcm_b_product_media m WHERE m.product_id=p.id ORDER BY sort_order LIMIT 1) media_id FROM nwcm_b_products p JOIN nwcm_b_categories c ON c.id=p.category_id JOIN nwcm_b_variants v ON v.product_id=p.id AND v.status='active' WHERE p.status='published' AND c.status='active'";$args=[];
 if($search!==''){$s.=" AND (p.title LIKE ? OR p.description LIKE ?)";$args[]='%'.$search.'%';$args[]='%'.$search.'%';}
 if($category!==''){$s.=' AND c.slug=?';$args[]=$category;}
 $s.=' GROUP BY p.id,p.slug,p.title,p.description,p.status,c.slug ORDER BY p.id DESC LIMIT '.max(1,min(100,$limit));$out=[];
 foreach(rows($s,$args) as $r){$out[]=$r+['price_toman'=>intdiv((int)$r['price_irr'],10),'excerpt'=>mb_substr($r['description'],0,180)];}return array_map(function($r){$r['media_id']=$r['media_id']===null?null:(int)$r['media_id'];return $r;},$out);
}
function h13_catalog_page(string $search,string $category,int $page):array{
 nwcm_b_need_catalog();$sql="SELECT p.id,p.slug,p.title,p.description,p.status,c.slug category_slug,(SELECT MIN(v.price_irr) FROM nwcm_b_variants v WHERE v.product_id=p.id AND v.status='active') price_irr,(SELECT media_id FROM nwcm_b_product_media m WHERE m.product_id=p.id ORDER BY sort_order LIMIT 1) media_id FROM nwcm_b_products p JOIN nwcm_b_categories c ON c.id=p.category_id WHERE p.status='published' AND c.status='active' AND EXISTS(SELECT 1 FROM nwcm_b_variants v WHERE v.product_id=p.id AND v.status='active')";$a=[];
 if($search!==''){$sql.=" AND (p.title LIKE ? ESCAPE '!' OR p.description LIKE ? ESCAPE '!' OR p.slug LIKE ? ESCAPE '!')";$a=array_fill(0,3,h13_like($search));}if($category!==''){$sql.=' AND c.slug=?';$a[]=$category;}
 $w=h13_query($sql,$a,'p.id DESC',24,$page,true);foreach($w['rows'] as &$r){$r['price_toman']=intdiv((int)$r['price_irr'],10);$r['excerpt']=mb_substr($r['description'],0,180);$r['media_id']=$r['media_id']===null?null:(int)$r['media_id'];}unset($r);return $w;
}
function nwcm_b_public_product(string $slug):?array{
 if(!nwcm_b_enabled())return null;$r=one("SELECT p.*,c.slug category_slug,(SELECT MIN(price_irr) FROM nwcm_b_variants WHERE product_id=p.id AND status='active') price_irr,(SELECT media_id FROM nwcm_b_product_media WHERE product_id=p.id ORDER BY sort_order LIMIT 1) media_id FROM nwcm_b_products p JOIN nwcm_b_categories c ON c.id=p.category_id WHERE p.slug=? AND p.status='published' AND c.status='active'",[$slug]);if(!$r||$r['price_irr']===null)return null;$r['price_toman']=intdiv((int)$r['price_irr'],10);$r['media_id']=$r['media_id']===null?null:(int)$r['media_id'];return $r;
}
function nwcm_b_media_public(int $id):bool{return nwcm_b_enabled()&&(bool)one("SELECT m.media_id FROM nwcm_b_product_media m JOIN nwcm_b_products p ON p.id=m.product_id JOIN nwcm_b_categories c ON c.id=p.category_id WHERE m.media_id=? AND p.status='published' AND c.status='active' LIMIT 1",[$id]);}
function nwcm_b_cart_set(int $customer,int $variant,int $qty,bool $add=false):void{
 nwcm_b_need_catalog();if($qty<0||$qty>99)throw new DomainException('تعداد نامعتبر');
 tx(function()use($customer,$variant,$qty,$add){$c=one("SELECT id FROM nwcm_customers WHERE id=? AND status='active' FOR UPDATE",[$customer]);if(!$c)throw new DomainException('مشتری نامعتبر');
 if($qty===0){query('DELETE FROM nwcm_b_cart WHERE customer_id=? AND variant_id=?',[$customer,$variant]);return;}
 $v=one("SELECT v.stock_qty,v.reserved_qty FROM nwcm_b_variants v JOIN nwcm_b_products p ON p.id=v.product_id JOIN nwcm_b_categories c ON c.id=p.category_id WHERE v.id=? AND v.status='active' AND p.status='published' AND c.status='active'",[$variant]);if(!$v)throw new DomainException('محصول قابل خرید نیست.');
 $old=one('SELECT qty FROM nwcm_b_cart WHERE customer_id=? AND variant_id=?',[$customer,$variant]);$new=$qty+($add?(int)($old['qty']??0):0);if($new>99||$new>(int)$v['stock_qty']-(int)$v['reserved_qty'])throw new DomainException('موجودی آزاد کافی نیست.');
 if(!$old&&(int)val('SELECT COUNT(*) FROM nwcm_b_cart WHERE customer_id=?',[$customer])>=30)throw new DomainException('حداکثر ۳۰ گونه در سبد خرید.');
 query('INSERT INTO nwcm_b_cart(customer_id,variant_id,qty) VALUES(?,?,?) ON DUPLICATE KEY UPDATE qty=VALUES(qty)',[$customer,$variant,$new]);});
}
function nwcm_b_cart_rows(int $customer,bool $lock=false):array{
 return rows("SELECT k.variant_id,k.qty,v.sku,v.title variant_title,v.options_json,v.price_irr,v.stock_qty,v.reserved_qty,v.status variant_status,p.id product_id,p.title product_title,p.slug,p.status product_status,c.status category_status FROM nwcm_b_cart k JOIN nwcm_b_variants v ON v.id=k.variant_id JOIN nwcm_b_products p ON p.id=v.product_id JOIN nwcm_b_categories c ON c.id=p.category_id WHERE k.customer_id=? ORDER BY k.variant_id".($lock?' FOR UPDATE':''),[$customer]);
}
function nwcm_b_quote(int $customer,int $shipping,bool $lock=false,string $coupon=""):array {
 $items=nwcm_b_cart_rows($customer,$lock);if(!$items)throw new DomainException('سبد خرید خالی است.');$method=one("SELECT * FROM nwcm_b_shipping WHERE id=? AND status='active'".($lock?' FOR UPDATE':''),[$shipping]);if(!$method)throw new DomainException('روش ارسال در دسترس نیست.');
 $lines=[];$sub=0;foreach($items as $r){$qty=(int)$r['qty'];$price=(int)$r['price_irr'];if($qty<1||$qty>99||$price<10||$price%10!==0||$r['variant_status']!=='active'||$r['product_status']!=='published'||$r['category_status']!=='active'||$qty>(int)$r['stock_qty']-(int)$r['reserved_qty'])throw new DomainException('سبد به‌روزرسانی لازم دارد؛ قیمت یا موجودی تغییر کرده است.');
 $total=$price*$qty;$sub+=$total;if($sub>10000000000000)throw new DomainException('مبلغ سفارش بیش از سقف است.');
 $lines[]=['variant_id'=>(int)$r['variant_id'],'qty'=>$qty,'unit_price_irr'=>$price,'line_total_irr'=>$total,'product_id'=>(int)$r['product_id'],'product_title'=>$r['product_title'],'slug'=>$r['slug'],'variant_title'=>$r['variant_title'],'sku'=>$r['sku'],'options'=>obj($r['options_json'])];}
 $ship=(int)$method['price_irr'];$q=['customer_id'=>$customer,'lines'=>$lines,'subtotal_irr'=>$sub,'shipping_irr'=>$ship,'total_irr'=>$sub+$ship,'shipping'=>['id'=>(int)$method['id'],'title'=>$method['title'],'kind'=>$method['kind'],'price_irr'=>$ship]];
 if($coupon!==''){if(!function_exists('nwcm_f1_coupon_quote'))throw new DomainException('کد تخفیف در دسترس نیست');$c=nwcm_f1_coupon_quote($coupon,$customer,$sub,$ship,$lock);$q['coupon']=$c;$q['total_irr']-=$c['discount_irr'];}
 if(function_exists('nwcm_f1_ready')&&nwcm_f1_ready()&&$q['total_irr']>1000000000000)throw new DomainException('مبلغ نهایی بیش از سقف درگاه است.');
 $q['signature']=hash_hmac('sha256',j($q),config()['secret']);return $q;
}
function nwcm_b_checkout(int $customer,int $shipping,string $key,string $signature,array $address,string $coupon=""):array{
 nwcm_b_need_sales();if(!preg_match('/\A[a-f0-9]{64}\z/D',$key)||!preg_match('/\A[a-f0-9]{64}\z/D',$signature))throw new DomainException('درخواست خرید نامعتبر');
 nwcm_b_release_expired();
 return tx(function()use($customer,$shipping,$key,$signature,$address,$coupon){
 one("SELECT key_name FROM nwcm_settings WHERE key_name='commerce_sales' FOR UPDATE");
 if(!one("SELECT id FROM nwcm_customers WHERE id=? AND status='active' FOR UPDATE",[$customer]))throw new DomainException('مشتری نامعتبر');
 $old=one('SELECT * FROM nwcm_orders WHERE customer_id=? AND checkout_key=? FOR UPDATE',[$customer,$key]);if($old)return $old;
 if(!nwcm_b_sales_open())throw new DomainException('فروش بسته است.');
 $q=nwcm_b_quote($customer,$shipping,true,$coupon);if(!hash_equals($q['signature'],$signature)){http_response_code(409);throw new DomainException('مبلغ یا اقلام سفارش تغییر کرده؛ دوباره مرور کنید.');}
 $name=txt($address['recipient']??'',120);$phone=strtr(txt($address['phone']??'',30),array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789')));if(!preg_match('/\A[0-9+() -]{7,30}\z/D',$phone))throw new DomainException('شماره تماس نامعتبر');$delivery=$q['shipping']['kind']==='delivery';
 $addr=['recipient'=>$name,'phone'=>$phone,'address'=>txt($address['address']??'',400,$delivery),'postal_code'=>txt($address['postal_code']??'',30,$delivery)];
 $number='NWC-'.strtoupper(bin2hex(random_bytes(10)));query("INSERT INTO nwcm_orders(order_no,customer_id,checkout_key,subtotal_irr,shipping_irr,total_irr,shipping_snapshot,address_json,reserved_until) VALUES(?,?,?,?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 MINUTE))",[$number,$customer,$key,$q['subtotal_irr'],$q['shipping_irr'],$q['total_irr'],j($q['shipping']),j($addr)]);$oid=(int)db()->lastInsertId();
 foreach($q['lines'] as $l){query('INSERT INTO nwcm_b_order_lines(order_id,variant_id,qty,unit_price_irr,line_total_irr,snapshot_json) VALUES(?,?,?,?,?,?)',[$oid,$l['variant_id'],$l['qty'],$l['unit_price_irr'],$l['line_total_irr'],j($l)]);nwcm_b_stock_locked($l['variant_id'],0,$l['qty'],'reserve',$oid);}
 if(isset($q['coupon']))nwcm_f1_reserve_coupon($oid,$customer,$q['coupon']);if(function_exists('nwcm_f1_event'))nwcm_f1_event($oid,'reserved');query('DELETE FROM nwcm_b_cart WHERE customer_id=?',[$customer]);return one('SELECT * FROM nwcm_orders WHERE id=?',[$oid]);});
}
/** An issued or uncertain gateway request may still be charged. Until provider reconciliation,
 * keep the reservation. Stage B without the C table retains normal expiry/cancel behavior.
 * If the C marker exists but table is missing, fail closed instead of releasing stock. */
function nwcm_b_payment_attempt_table():bool{
 $present=(int)val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='nwcm_c_attempts'")===1;
 if(!$present&&one("SELECT version FROM nwcm_migrations WHERE version='3.0.0'"))throw new DomainException('ساختار پرداخت ناقص است؛ آزادسازی رزرو متوقف شد.');
 return $present;
}
function nwcm_b_payment_hold(int $order,bool $lock=false):bool{
 return nwcm_b_payment_attempt_table()&&(bool)one('SELECT id FROM nwcm_c_attempts WHERE order_id=? ORDER BY id DESC LIMIT 1'.($lock?' FOR UPDATE':''),[$order]);
}
/** Only a durable, provider-verified attempt may settle an expired reservation that was kept on hold. */
function nwcm_b_verified_hold(int $order,string $provider,string $reference,int $amount,string $proof):bool{
 if(!nwcm_b_payment_attempt_table())return false;
 $env=$provider==='fixture'?'fixture':'live';$p=$provider;$r=$reference;
 if($env==='fixture'){if(!nwcm_b_test_mode()||!str_contains($reference,'-'))return false;[$p,$r]=explode('-',$reference,2);}
 if(!in_array($p,['zarinpal','bitpay'],true))return false;
 return (bool)one("SELECT id FROM nwcm_c_attempts WHERE order_id=? AND provider=? AND environment=? AND provider_ref=? AND amount_irr=? AND proof_digest=? AND state='verified' LIMIT 1 FOR UPDATE",[$order,$p,$env,$r,$amount,$proof]);
}
function nwcm_b_release_order_locked(array $order,string $state):void{
 if($order['status']!=='pending'||!in_array($state,['unpaid','cancelled'],true))return;
 if(nwcm_b_payment_hold((int)$order['id'],true))throw new DomainException('تلاش پرداخت موجود است؛ ابتدا تطبیق مالی با پذیرنده لازم است.');
 foreach(rows('SELECT variant_id,qty FROM nwcm_b_order_lines WHERE order_id=? ORDER BY variant_id',[$order['id']]) as $l)nwcm_b_stock_locked((int)$l['variant_id'],0,-(int)$l['qty'],'release',(int)$order['id']);
 if(function_exists('nwcm_f1_coupon_state'))nwcm_f1_coupon_state((int)$order['id'],'released');query("UPDATE nwcm_orders SET status=? WHERE id=? AND status='pending'",[$state,$order['id']]);if(function_exists('nwcm_f1_event'))nwcm_f1_event((int)$order['id'],$state);
}
function nwcm_b_release_expired(int $limit=100):int{
 if(!nwcm_b_ready())return 0;$count=0;$exclude=nwcm_b_payment_attempt_table()?" AND NOT EXISTS (SELECT 1 FROM nwcm_c_attempts a WHERE a.order_id=nwcm_orders.id)":'';
 foreach(rows("SELECT id FROM nwcm_orders WHERE status='pending' AND reserved_until<=UTC_TIMESTAMP()".$exclude." ORDER BY id LIMIT ".max(1,min($limit,100))) as $r){
 $count+=tx(function()use($r){$o=one("SELECT * FROM nwcm_orders WHERE id=? AND status='pending' AND reserved_until<=UTC_TIMESTAMP() FOR UPDATE",[$r['id']]);if(!$o||nwcm_b_payment_hold((int)$o['id'],true))return 0;nwcm_b_release_order_locked($o,'unpaid');return 1;});}
 return $count;
}
function nwcm_b_cancel(int $id,?int $customer,?array $u=null):void{
 nwcm_b_need_ready();if($u)need($u,'owner');elseif(!$customer)throw new DomainException('دسترسی نامعتبر');
 tx(function()use($id,$customer,$u){$o=one('SELECT * FROM nwcm_orders WHERE id=?'.($u?'':' AND customer_id=?').' FOR UPDATE',$u?[$id]:[$id,$customer]);if(!$o){http_response_code(404);throw new DomainException('سفارش موجود نیست.');}
 if($o['status']!=='pending')throw new DomainException('فقط سفارش در انتظار پرداخت قابل لغو است.');nwcm_b_release_order_locked($o,'cancelled');if($u)audit($u,'order.cancel',(string)$id);});
}
// This is an internal server contract. NO HTTP action invokes it in B.
// Call only after Stage C server-side provider verification with immutable amount and reference.
function nwcm_b_settle_verified(int $orderId,string $provider,string $reference,int $amountIrr,string $proofDigest):array{
 nwcm_b_need_ready();if(!preg_match('/\A[a-z0-9_-]{1,40}\z/D',$provider)||!preg_match('/\A[A-Za-z0-9_.:-]{1,120}\z/D',$reference)||!preg_match('/\A[a-f0-9]{64}\z/D',$proofDigest)||$amountIrr<10||$amountIrr%10!==0||($provider==='fixture'&&!nwcm_b_test_mode()))throw new DomainException('رسید تأییدشده نامعتبر');
 return tx(function()use($orderId,$provider,$reference,$amountIrr,$proofDigest){
 $o=one('SELECT * FROM nwcm_orders WHERE id=? FOR UPDATE',[$orderId]);if(!$o||(int)$o['total_irr']!==$amountIrr)throw new DomainException('مبلغ یا سفارش رسید نامعتبر است.');
 $existing=one('SELECT * FROM nwcm_b_receipts WHERE order_id=? OR (provider=? AND reference_no=?) FOR UPDATE',[$orderId,$provider,$reference]);if($existing){if((int)$existing['order_id']===$orderId&&$existing['provider']===$provider&&$existing['reference_no']===$reference&&(int)$existing['amount_irr']===$amountIrr&&in_array($o['status'],['paid','fulfilled'],true))return $o;throw new DomainException('مرجع پرداخت تکراری یا ناسازگار');}
 if($o['status']!=='pending'||(strtotime($o['reserved_until'].' UTC')<=time()&&!nwcm_b_verified_hold($orderId,$provider,$reference,$amountIrr,$proofDigest)))throw new DomainException('رزرو آزاد یا سفارش بسته است؛ تأیید دیرهنگام نیازمند تطبیق مالی است.');
 $lines=rows('SELECT variant_id,qty FROM nwcm_b_order_lines WHERE order_id=? ORDER BY variant_id',[$orderId]);if(!$lines)throw new DomainException('سفارش بدون اقلام');
 foreach($lines as $l)nwcm_b_stock_locked((int)$l['variant_id'],-(int)$l['qty'],-(int)$l['qty'],'settle',$orderId);
 query('INSERT INTO nwcm_b_receipts(order_id,provider,reference_no,amount_irr,proof_digest) VALUES(?,?,?,?,?)',[$orderId,$provider,$reference,$amountIrr,$proofDigest]);query("UPDATE nwcm_orders SET status='paid',paid_at=UTC_TIMESTAMP() WHERE id=?",[$orderId]);if(function_exists('nwcm_f1_coupon_state'))nwcm_f1_coupon_state($orderId,'redeemed');if(function_exists('nwcm_f1_event'))nwcm_f1_event($orderId,'paid_verified');audit(null,'order.verified',(string)$orderId);return one('SELECT * FROM nwcm_orders WHERE id=?',[$orderId]);});
}
function nwcm_b_fulfill(array $u,int $id):void{need($u,'owner');nwcm_b_need_ready();tx(function()use($u,$id){$o=one('SELECT * FROM nwcm_orders WHERE id=? FOR UPDATE',[$id]);if(!$o||$o['status']!=='paid'||!one('SELECT id FROM nwcm_b_receipts WHERE order_id=? AND amount_irr=?',[$id,$o['total_irr']]))throw new DomainException('تحویل فقط پس از ثبت رسید معتبر ممکن است.');query("UPDATE nwcm_orders SET status='fulfilled',fulfilled_at=UTC_TIMESTAMP() WHERE id=?",[$id]);if(function_exists('nwcm_f1_event'))nwcm_f1_event($id,'fulfilled');audit($u,'order.fulfill',(string)$id);});}
function nwcm_b_order_for_customer(int $id,int $customer):array{$o=one('SELECT * FROM nwcm_orders WHERE id=? AND customer_id=?',[$id,$customer]);if(!$o){http_response_code(404);throw new DomainException('سفارش موجود نیست.');}return $o;}
