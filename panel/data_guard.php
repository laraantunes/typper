<?php
// data_guard.php - Keeps panel/data (key, password and sessions) out of the web

/**
 * Creates the data folder with its own .htaccess. It is a second layer over the rules
 * of the main .htaccess, for sites that replaced that file with their own.
 */
function typper_protect_data_dir(): string
{
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $htaccess = $dir . '/.htaccess';
    if (is_dir($dir) && !file_exists($htaccess)) {
        @file_put_contents($htaccess, <<<'HTACCESS'
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order allow,deny
    Deny from all
</IfModule>

HTACCESS);
    }

    return $dir;
}
