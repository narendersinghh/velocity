<?php
defined('WP_UNINSTALL_PLUGIN')||exit;
delete_option('velocity');
delete_site_option('velocity_release');
foreach(['velocity_report','velocity_health','velocity_log','velocity_github','velocity_rate','velocity_share_wait','velocity_media','velocity_media_lock'] as $o)delete_option($o);
// The WebP files of the media library and the notes about them (_velocity_webp) stay, because pages can link to these files. Undo in the dashboard removes them.
