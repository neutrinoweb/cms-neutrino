<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);require dirname(__DIR__).'/app/core.php';require NW_ROOT.'/app/commerce-migration.php';require NW_ROOT.'/app/payment-migration.php';require NW_ROOT.'/app/extension-migration.php';require NW_ROOT.'/app/extensions.php';require NW_ROOT.'/app/ai-migration.php';require NW_ROOT.'/app/commerce-plus-migration.php';require NW_ROOT.'/app/f2-migration.php';require NW_ROOT.'/app/full-backup.php';
try{$op=$argv[1]??'';if($op==='maintenance-on'){if(!is_file(NW_PRIVATE.'/maintenance.lock'))file_put_contents(NW_PRIVATE.'/maintenance.lock','OFFLINE',LOCK_EX);echo "Maintenance marker created. Drain all old requests and stop cron externally.\n";exit;}
 if($op==='maintenance-off'){if(is_file(NW_PRIVATE.'/core-update-journal.json'))throw new DomainException('Update recovery required');if(is_file(NW_PRIVATE.'/maintenance.lock'))unlink(NW_PRIVATE.'/maintenance.lock');echo "Maintenance marker removed.\n";exit;}
 // Passphrase and destination credentials via stdin only, never command-line argument or source.
 $pass=rtrim(fgets(STDIN)?:'',"\r\n");$path=$argv[2]??'';
 if($op==='create'){nwcm_d_backup_create($path,$pass);echo "Encrypted backup authenticated.\n";}
 elseif($op==='verify'){$d=nwcm_d_decrypt_snapshot($path,$pass);echo 'Authenticated backup: '.count($d['tables'])." tables, ".count($d['private'])." private files.\n";}
 elseif($op==='restore-isolated'){$dest=obj(rtrim(fgets(STDIN)?:'',"\r\n"));nwcm_d_restore_isolated($path,$pass,$dest,$argv[3]??'');echo "Isolated restore verified row and file checksums.\n";}
 else throw new DomainException('Unknown command');
}catch(Throwable $e){fwrite(STDERR,$e instanceof DomainException?$e->getMessage()."\n":"Operation failed; preserve source and isolated artifacts.\n");exit(2);}
