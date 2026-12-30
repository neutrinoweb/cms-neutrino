<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/core.php';
require NW_ROOT.'/app/commerce-migration.php';
require NW_ROOT.'/app/commerce.php';
require NW_ROOT.'/app/payment-migration.php';
require NW_ROOT.'/app/extension-migration.php';
require NW_ROOT.'/app/ai-migration.php';
require NW_ROOT.'/app/commerce-plus-migration.php';
require NW_ROOT.'/app/commerce-plus.php';
if(is_file(NW_PRIVATE.'/maintenance.lock')){echo "Maintenance; no reservation release.\n";exit(0);}
if(!config()||!nwcm_b_ready()){echo "Commerce not installed.\n";exit(0);}
echo "Expired reservations released: ".nwcm_b_release_expired()."\n";
