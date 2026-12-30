<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/core.php';foreach(['commerce-migration','payment-migration','extension-migration','ai-migration','f2-migration','f2-accounts','f2-mail-worker'] as $f)require NW_ROOT.'/app/'.$f.'.php';
try{if(!config()||!nwcm_f2_ready()){echo "F2 not installed.\n";exit(0);}if(is_file(NW_PRIVATE.'/maintenance.lock')){echo "Maintenance.\n";exit(0);}$r=nwcm_f2_mail_worker();echo 'Accepted by host MTA: '.$r['accepted'].'; failed: '.$r['failed'].'; expired: '.$r['expired']."\n";}catch(Throwable $x){fwrite(STDERR,"Account cron failed; check site health.\n");exit(2);}
