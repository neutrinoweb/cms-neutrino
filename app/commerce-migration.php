<?php
declare(strict_types=1);
const NWCMS_B_VERSION='2.0.0';
function nwcm_b_tables():array{return ['nwcm_modules','nwcm_b_categories','nwcm_b_products','nwcm_b_variants','nwcm_b_product_media','nwcm_customers','nwcm_b_shipping','nwcm_b_cart','nwcm_orders','nwcm_b_order_lines','nwcm_b_stock_moves','nwcm_b_receipts'];}
function nwcm_b_ready():bool{try{return (bool)one("SELECT version FROM nwcm_migrations WHERE version='2.0.0'")&&(int)val('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('.implode(',',array_fill(0,count(nwcm_b_tables()),'?')).')',nwcm_b_tables())===count(nwcm_b_tables());}catch(Throwable){return false;}}
function nwcm_b_schema(PDO $pdo):void{
 foreach(explode(';',file_get_contents(NW_ROOT.'/database/002-commerce.sql')) as $stmt)if(trim($stmt)!=='')$pdo->exec($stmt);
 // Refuse conflicting partial schemas rather than silently marking an incompatible database ready.
 $expected=[
 'nwcm_modules'=>'module_key,version,enabled,updated_at',
 'nwcm_b_categories'=>'id,slug,title,status,created_at',
 'nwcm_b_products'=>'id,category_id,slug,title,description,status,created_at,updated_at',
 'nwcm_b_variants'=>'id,product_id,sku,title,options_json,options_hash,price_irr,stock_qty,reserved_qty,status,created_at,updated_at',
 'nwcm_b_product_media'=>'product_id,media_id,sort_order',
 'nwcm_customers'=>'id,email,name,password_hash,status,created_at',
 'nwcm_b_shipping'=>'id,title,kind,price_irr,status,created_at',
 'nwcm_b_cart'=>'customer_id,variant_id,qty,updated_at',
 'nwcm_orders'=>'id,order_no,customer_id,checkout_key,status,subtotal_irr,shipping_irr,total_irr,shipping_snapshot,address_json,reserved_until,paid_at,fulfilled_at,created_at',
 'nwcm_b_order_lines'=>'id,order_id,variant_id,qty,unit_price_irr,line_total_irr,snapshot_json',
 'nwcm_b_stock_moves'=>'id,variant_id,order_id,actor_user_id,delta_stock,delta_reserved,reason,created_at',
 'nwcm_b_receipts'=>'id,order_id,provider,reference_no,amount_irr,proof_digest,verified_at'];
 $columns=$pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION");
 foreach($expected as $table=>$names){$columns->execute([$table]);if($columns->fetchAll(PDO::FETCH_COLUMN)!==explode(',',$names))throw new DomainException('جدول تجاری ناسازگار است؛ ارتقا متوقف شد: '.$table);}
 $unique=['nwcm_b_categories'=>['slug'],'nwcm_b_products'=>['slug'],'nwcm_b_variants'=>['sku','product_id,options_hash'],'nwcm_customers'=>['email'],'nwcm_b_cart'=>['customer_id,variant_id'],'nwcm_orders'=>['order_no','customer_id,checkout_key'],'nwcm_b_order_lines'=>['order_id,variant_id'],'nwcm_b_receipts'=>['order_id','provider,reference_no']];
 $indexes=$pdo->prepare("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND NON_UNIQUE=0 GROUP BY INDEX_NAME");
 foreach($unique as $table=>$keys){$indexes->execute([$table]);if(array_diff($keys,$indexes->fetchAll(PDO::FETCH_COLUMN)))throw new DomainException('ایندکس یکتای تجاری ناسازگار: '.$table);}
 $engine=$pdo->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?");foreach($expected as $table=>$names){$engine->execute([$table]);if(strtolower((string)$engine->fetchColumn())!=='innodb')throw new DomainException('جدول تجاری باید InnoDB باشد.');}
 if(!$pdo->query("SELECT version FROM nwcm_migrations WHERE version='2.0.0'")->fetchColumn())foreach(array_diff(array_keys($expected),['nwcm_modules']) as $table)if((int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn()>0)throw new DomainException('داده تجاری بدون نشانگر نسخه موجود است؛ ارتقای خودکار متوقف شد.');
 $pdo->exec("INSERT IGNORE INTO nwcm_modules(module_key,version,enabled) VALUES('commerce','2.0.0',0)");
 $ps=$pdo->prepare("INSERT IGNORE INTO nwcm_settings(key_name,value_json) VALUES(?,?)");$ps->execute(['commerce_sales','false']);
}
function nwcm_b_marker(PDO $pdo):void{$pdo->exec("INSERT IGNORE INTO nwcm_migrations(version) VALUES('2.0.0')");}
function nwcm_b_upgrade(array $u):void{
 need($u,'owner');if(nwcm_b_ready())throw new DomainException('مرحله B قبلاً نصب شده است.');
 $h=fopen(NW_PRIVATE.'/commerce-upgrade.lock','c');if(!$h||!flock($h,LOCK_EX|LOCK_NB))throw new DomainException('ارتقای دیگری در حال اجرا است.');
 try{if(nwcm_b_ready())throw new DomainException('مرحله B قبلاً نصب شده است.');$id=create_backup($u);nwcm_b_schema(db());nwcm_b_marker(db());audit($u,'commerce.migrate','backup:'.$id);}
 finally{flock($h,LOCK_UN);fclose($h);}
}
