<?php
declare(strict_types=1);
function nwcm_f2_tables():array{return ['nwcm_f2_customer_state','nwcm_f2_tokens','nwcm_f2_outbox'];}
function nwcm_f2_ready():bool{try{return nwcm_e_ready()&&(bool)val("SELECT version FROM nwcm_migrations WHERE version='7.0.0'")&&(int)val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('nwcm_f2_customer_state','nwcm_f2_tokens','nwcm_f2_outbox')")===3;}catch(Throwable){return false;}}
function nwcm_f2_schema(PDO $pdo):void{
 foreach(explode(';',file_get_contents(NW_ROOT.'/database/007-account-health.sql')) as $q)if(trim($q)!=='')$pdo->exec($q);
 $expected=['nwcm_f2_customer_state'=>'customer_id,verified_at,auth_version,verify_required','nwcm_f2_tokens'=>'id,customer_id,purpose,token_hash,mail_generation,expires_at,used_at,created_at','nwcm_f2_outbox'=>'id,purpose,mail_generation,payload,status,created_at,expires_at,finished_at'];
 $col=$pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION');$eng=$pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$idx=$pdo->prepare("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND NON_UNIQUE=0 GROUP BY INDEX_NAME");
 foreach($expected as $t=>$fields){$col->execute([$t]);$eng->execute([$t]);$idx->execute([$t]);if($col->fetchAll(PDO::FETCH_COLUMN)!==explode(',',$fields)||strtolower((string)$eng->fetchColumn())!=='innodb'||!in_array($t==='nwcm_f2_customer_state'?'customer_id':'id',$idx->fetchAll(PDO::FETCH_COLUMN),true))throw new DomainException('جدول F2 ناسازگار');}
 $idx->execute(['nwcm_f2_tokens']);if(!in_array('token_hash',$idx->fetchAll(PDO::FETCH_COLUMN),true))throw new DomainException('ایندکس امنیتی F2 ناقص');
 if(!$pdo->query("SELECT version FROM nwcm_migrations WHERE version='7.0.0'")->fetchColumn())foreach(nwcm_f2_tables() as $t)if((int)$pdo->query('SELECT COUNT(*) FROM '.$t)->fetchColumn()>0)throw new DomainException('داده F2 بدون نشانگر؛ بررسی دستی لازم');
}
function nwcm_f2_marker(PDO $pdo):void{$pdo->exec("INSERT IGNORE INTO nwcm_migrations(version) VALUES('7.0.0')");}
function nwcm_f2_upgrade(array $u,string $confirmation):void{need($u,'owner');if(!nwcm_f1_ready()||$confirmation!=='BACKUP-CONFIRMED')throw new DomainException('ابتدا مرحله F1 (006) و بکاپ کامل دیتابیس و فایل خصوصی را بررسی کنید.');if(nwcm_f2_ready())return;nwcm_d_lock(function()use($u){nwcm_f2_schema(db());nwcm_f2_marker(db());audit($u,'f2.schema','007');});}
