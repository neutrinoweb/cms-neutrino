<?php
declare(strict_types=1);
function nwcm_b_admin_action(array $u,string $action):never{
 need($u,'owner');
 if($action==='b_upgrade'){nwcm_b_upgrade($u);flash('مرحله B با بکاپ محتوا ارتقا یافت؛ فروش بسته است.');qs('?admin=commerce-modules');}
 nwcm_b_need_ready();
 switch($action){
 case 'b_module_save':nwcm_b_admin_module($u,($_POST['catalog']??'')==='1',($_POST['sales']??'')==='1');qs('?admin=commerce-modules');
 case 'b_category_save':nwcm_b_category_save($u,isset($_POST['id'])?num($_POST['id']):null,slug($_POST['slug']??''),txt($_POST['title']??'',120),txt($_POST['status']??'',12));flash('دسته ذخیره شد.');qs('?admin=commerce-categories');
 case 'b_product_save':$id=nwcm_b_product_save($u,isset($_POST['id'])?num($_POST['id']):null,num($_POST['category_id']??null),slug($_POST['slug']??''),txt($_POST['title']??'',160),txt($_POST['description']??'',10000,false),txt($_POST['status']??'',12));flash('محصول ذخیره شد.');qs('?admin=commerce-products&edit='.$id);
 case 'b_variant_save':$pid=num($_POST['product_id']??null);nwcm_b_variant_save($u,$pid,isset($_POST['variant_id'])?num($_POST['variant_id']):null,nwcm_b_sku($_POST['sku']??''),txt($_POST['title']??'',120),nwcm_b_options($_POST['options']??''),nwcm_b_irr($_POST['price_toman']??null),txt($_POST['status']??'',12));flash('گونه ذخیره شد.');qs('?admin=commerce-products&edit='.$pid);
 case 'b_gallery_save':$pid=num($_POST['product_id']??null);$ids=[];foreach(preg_split('/\R/',txt($_POST['gallery']??'',500,false)) as $l)if(trim($l)!=='')$ids[]=num(trim($l));nwcm_b_gallery_save($u,$pid,$ids);flash('گالری ذخیره شد.');qs('?admin=commerce-products&edit='.$pid);
 case 'b_stock_adjust':nwcm_b_stock_adjust($u,num($_POST['variant_id']??null),num($_POST['delta']??null,-1000000,1000000));flash('تعدیل ثبت شد.');qs('?admin=commerce-stock');
 case 'b_shipping_save':nwcm_b_shipping_save($u,isset($_POST['id'])?num($_POST['id']):null,txt($_POST['title']??'',120),txt($_POST['kind']??'',10),nwcm_b_irr($_POST['price_toman']??null),txt($_POST['status']??'',12));flash('روش تحویل ذخیره شد.');qs('?admin=commerce-shipping');
 case 'b_customer_toggle':$id=num($_POST['customer_id']??null);query("UPDATE nwcm_customers SET status=IF(status='active','disabled','active') WHERE id=?",[$id]);audit($u,'commerce.customer.toggle',(string)$id);qs('?admin=commerce-customers');
 case 'b_order_cancel':$id=num($_POST['order_id']??null);nwcm_b_cancel($id,null,$u);flash('رزرو سفارش آزاد شد.');qs('?admin=commerce-orders&id='.$id);
 case 'b_order_fulfill':$id=num($_POST['order_id']??null);nwcm_b_fulfill($u,$id);flash('تحویل ثبت شد.');qs('?admin=commerce-orders&id='.$id);
 default:throw new DomainException('عملیات فروشگاه نامعتبر');
 }
}
function nwcm_b_shop_action(?array $c,string $action):never{
 nwcm_b_need_ready();
 switch($action){
 case 'shop_login':$pw=$_POST['password']??null;if(!is_string($pw)||strlen($pw)>200)throw new DomainException('ایمیل یا رمز صحیح نیست.');nwcm_b_customer_login(email_address($_POST['email']??''),$pw);qs('?customer=orders');
 case 'shop_register':nwcm_b_customer_register(email_address($_POST['email']??''),txt($_POST['name']??'',120),password_value($_POST['password']??''));qs('?customer=orders');
 case 'shop_logout':nwcm_b_need_customer($c);nwcm_b_customer_logout();qs('?customer=login');
 }
 nwcm_b_need_customer($c);$id=(int)$c['id'];
 switch($action){
 case 'shop_cart_add':case 'shop_cart_set':nwcm_b_cart_set($id,num($_POST['variant_id']??null),num($_POST['qty']??null,$action==='shop_cart_add'?1:0,99),$action==='shop_cart_add');flash('سبد به‌روزرسانی شد.');qs('?cart=1');
 case 'shop_coupon':nwcm_f1_need();$code=nwcm_f1_code($_POST['coupon']??'');$_SESSION['f1_coupon']=['customer'=>$id,'code'=>$code];qs('?cart=1');
 case 'shop_return_request':$order=num($_POST['order_id']??null);nwcm_f1_return_request($id,$order,nwcm_b_irr($_POST['requested_toman']??null),txt($_POST['reason']??'',1200),txt($_POST['request_key']??'',64));flash('درخواست بررسی بازگشت ثبت شد؛ وجهی مسترد نشده است.');qs('?order='.$order);
 case 'shop_checkout':$o=nwcm_b_checkout($id,num($_POST['shipping_id']??null),txt($_POST['checkout_key']??'',64),txt($_POST['signature']??'',64),['recipient'=>$_POST['recipient']??'','phone'=>$_POST['phone']??'','address'=>$_POST['address']??'','postal_code'=>$_POST['postal_code']??''],function_exists('nwcm_f1_code')?nwcm_f1_code($_POST['coupon']??''):'');unset($_SESSION['f1_coupon']);qs('?order='.$o['id']);
 case 'shop_cancel':$order=num($_POST['order_id']??null);nwcm_b_cancel($order,$id);flash('سفارش لغو شد؛ رزرو آزاد شد.');qs('?order='.$order);
 default:throw new DomainException('عملیات مشتری نامعتبر');
 }
}
