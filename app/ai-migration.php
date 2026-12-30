<?php
declare(strict_types=1);
function nwcm_e_tables():array{return ['nwcm_e_profiles','nwcm_e_daily','nwcm_e_requests'];}
function nwcm_e_ready():bool{try{return nwcm_d_ready()&&(bool)one("SELECT version FROM nwcm_migrations WHERE version='5.0.0'")&&(int)val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('nwcm_e_profiles','nwcm_e_daily','nwcm_e_requests')")===3;}catch(Throwable){return false;}}
function nwcm_e_schema(PDO $pdo):void{
 foreach(explode(';',file_get_contents(NW_ROOT.'/database/005-ai.sql')) as $s)if(trim($s)!=='')$pdo->exec($s);
 $expected=['nwcm_e_profiles'=>'id,owner_id,purpose,provider,route,model,secret_blob,active,input_bytes,output_tokens,profile_day_tokens,actor_day_tokens,profile_day_requests,actor_day_requests,updated_at','nwcm_e_daily'=>'profile_id,day_utc,actor_hash,used_tokens,reserved_tokens,requests,last_at','nwcm_e_requests'=>'id,profile_id,actor_hash,idem,payload_hash,day_utc,provider,route,model,state,reason,reserved_tokens,input_tokens,output_tokens,charged_tokens,http_status,provider_request_id,result_blob,created_at,finished_at,expires_at'];
 $col=$pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION');$eng=$pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
 foreach($expected as $t=>$fields){$col->execute([$t]);$eng->execute([$t]);if($col->fetchAll(PDO::FETCH_COLUMN)!==explode(',',$fields)||strtolower((string)$eng->fetchColumn())!=='innodb')throw new DomainException('جدول E ناسازگار');}
 $idx=$pdo->prepare("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND NON_UNIQUE=0 GROUP BY INDEX_NAME");
 foreach(['nwcm_e_profiles'=>'owner_id,purpose','nwcm_e_daily'=>'profile_id,day_utc,actor_hash','nwcm_e_requests'=>'profile_id,actor_hash,idem'] as $t=>$key){$idx->execute([$t]);if(!in_array($key,$idx->fetchAll(PDO::FETCH_COLUMN),true))throw new DomainException('ایندکس امنیتی E ناقص');}
 if(!$pdo->query("SELECT version FROM nwcm_migrations WHERE version='5.0.0'")->fetchColumn())foreach(nwcm_e_tables() as $t)if((int)$pdo->query('SELECT COUNT(*) FROM '.$t)->fetchColumn()>0)throw new DomainException('داده E بدون نشانگر؛ بررسی دستی لازم');
}
function nwcm_e_marker(PDO $pdo):void{$pdo->exec("INSERT IGNORE INTO nwcm_migrations(version) VALUES('5.0.0')");}
