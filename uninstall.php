<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Borrar los ajustes del plugin al desinstalar
delete_option('stff_instances');