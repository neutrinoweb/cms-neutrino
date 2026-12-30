<?php
declare(strict_types=1);
function nwcm_c_tables():array{return ['nwcm_c_gateway_configs','nwcm_c_attempts'];}
function nwcm_c_ready():bool{try{return nwcm_b_ready()&&(bool)one("SELECT version FROM nwcm_migrations WHERE version='3.0.0'")&&(int)val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('nwcm_c_gateway_configs','nwcm_c_attempts')")===2;}catch(Throwable){return false;}}
function nwcm_c_schema(PDO $pdo):void{
 foreach(explode(';',file_get_contents(NW_ROOT.'/database/003-payments.sql')) as $stmt)if(trim($stmt)!=='')$pdo->exec($stmt);
 $expected=['nwcm_c_gateway_configs'=>'id,provider,unit,environment,secret_blob,active,created_at','nwcm_c_attempts'=>'id,order_id,config_id,provider,environment,unit,amount_irr,callback_hash,authority,transaction_id,provider_ref,observed_ref,proof_digest,state,reason,verify_count,verify_after,created_at,updated_at'];
 $columns=$pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION');$eng=$pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
 foreach($expected as $t=>$fields){$columns->execute([$t]);$eng->execute([$t]);if($columns->fetchAll(PDO::FETCH_COLUMN)!==explode(',',$fields)||strtolower((string)$eng->fetchColumn())!=='innodb')throw new DomainException('جدول پرداخت ناسازگار');}
 $q=$pdo->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='nwcm_c_attempts' AND NON_UNIQUE=0 GROUP BY INDEX_NAME");if(array_diff(['callback_hash','provider,environment,authority','provider,environment,provider_ref'],$q->fetchAll(PDO::FETCH_COLUMN)))throw new DomainException('ایندکس یکتای پرداخت ناسازگار');
 if(!$pdo->query("SELECT version FROM nwcm_migrations WHERE version='3.0.0'")->fetchColumn())foreach(array_keys($expected) as $t)if((int)$pdo->query('SELECT COUNT(*) FROM '.$t)->fetchColumn()>0)throw new DomainException('داده پرداخت بدون نشانگر نسخه موجود است.');
}
function nwcm_c_marker(PDO $pdo):void{$pdo->exec("INSERT IGNORE INTO nwcm_migrations(version) VALUES('3.0.0')");}
function nwcm_c_upgrade(array $u):void{need($u,'owner');if(!nwcm_b_ready()||nwcm_c_ready())throw new DomainException('ابتدا مرحله B را نصب کنید یا مرحله C قبلاً نصب شده.');$h=fopen(NW_PRIVATE.'/payment-upgrade.lock','c');if(!$h||!flock($h,LOCK_EX|LOCK_NB))throw new DomainException('ارتقا هم‌زمان است.');try{if(nwcm_c_ready())throw new DomainException('قبلاً نصب شده');$backup=create_backup($u);nwcm_c_schema(db());nwcm_c_marker(db());set_setting('commerce_sales',false);audit($u,'payment.migrate','content-backup:'.$backup);}finally{flock($h,LOCK_UN);fclose($h);}}
