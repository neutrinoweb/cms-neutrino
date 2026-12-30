<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/core.php';require NW_ROOT.'/app/commerce-migration.php';require NW_ROOT.'/app/payment-migration.php';require NW_ROOT.'/app/extension-migration.php';require NW_ROOT.'/app/extensions.php';require NW_ROOT.'/app/ai-migration.php';
try{if(($argv[1]??'')!=='D-OFFLINE-BACKUP-VERIFIED'||!is_file(NW_PRIVATE.'/maintenance.lock')||is_link(NW_PRIVATE.'/maintenance.lock')||!nwcm_d_ready()||is_file(NW_PRIVATE.'/core-update-journal.json'))throw new DomainException('D نصب شده، بکاپ D تاییدشده و توقف کامل لازم است.');
nwcm_d_lock(function(){if(nwcm_e_ready())throw new DomainException('E قبلا نصب شده است');nwcm_e_schema(db());nwcm_e_marker(db());});echo "E migration complete. Maintenance remains ON.\n";
}catch(Throwable $e){fwrite(STDERR,$e instanceof DomainException?$e->getMessage()."\n":"Migration failed; retain maintenance and original D backup.\n");exit(2);}
