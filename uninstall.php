<?php
defined('WP_UNINSTALL_PLUGIN')||exit;
delete_option('velocity');
delete_site_option('velocity_release');
foreach(['velocity_report','velocity_health','velocity_log','velocity_github','velocity_rate','velocity_share_wait'] as $o)delete_option($o);
