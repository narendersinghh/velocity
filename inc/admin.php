<?php
/** Menu entry and the few admin actions. Loaded on every admin page, so it stays small. */
defined('ABSPATH')||exit;

add_action('admin_menu',function(){
	$h=add_menu_page('Velocity','Velocity','manage_options','velocity','velocity_page','dashicons-performance',80);
	add_action('load-'.$h,function()use($h){require_once VELOCITY_DIR.'inc/page.php';velocity_page_load($h);});});

add_filter('plugin_action_links_'.plugin_basename(VELOCITY_FILE),function($l){array_unshift($l,'<a href="'.esc_url(admin_url('admin.php?page=velocity')).'">'.esc_html__('Dashboard','velocity').'</a>');return $l;});

add_action('admin_post_velocity_purge',function(){
	if(!current_user_can('manage_options'))wp_die(esc_html__('You are not allowed to do this.','velocity'),403);
	check_admin_referer('velocity_purge');
	if(!empty($_GET['url']))velocity_purge(esc_url_raw(wp_unslash($_GET['url'])));else velocity_purge();
	wp_safe_redirect(wp_get_referer()?:admin_url());
	exit;});

/** Asked once. Nothing is sent before the answer. */
function velocity_ask($class){
	if(velocity_settings()['share']!==''||defined('VELOCITY_REPORTS')||!current_user_can('manage_options'))return;
	$u=function($v){return esc_url(wp_nonce_url(admin_url('admin-post.php?action=velocity_share&yes='.$v),'velocity_share'));};
	echo '<div class="',esc_attr($class),'"><p><b>',esc_html__('Help fix bugs in Velocity?','velocity'),'</b> ',esc_html__('Velocity can report faults to its developers, but only when a health check has proven that Velocity causes them. A report contains the error text, the file or page element, the feature behind it and the versions of WordPress, PHP, theme and plugins. The site address and visitor data are never included. Reports appear in a public list of issues.','velocity'),'</p><p><a class="button button-primary" href="',$u(1),'">',esc_html__('Yes, send reports','velocity'),'</a> <a class="button" href="',$u(0),'">',esc_html__('No','velocity'),'</a></p></div>';}

add_action('load-plugins.php',function(){add_action('admin_notices',function(){velocity_ask('notice notice-info');});});

add_action('admin_post_velocity_share',function(){
	if(!current_user_can('manage_options'))wp_die(esc_html__('You are not allowed to do this.','velocity'),403);
	check_admin_referer('velocity_share');
	velocity_share_set(!empty($_GET['yes']));
	wp_safe_redirect(wp_get_referer()?:admin_url('admin.php?page=velocity'));
	exit;});

function velocity_share_set($yes){
	$s=velocity_settings(true);
	$s['share']=(int)$yes;
	update_option('velocity',$s,true);
	velocity_settings(true);
	require_once VELOCITY_DIR.'inc/problems.php';
	velocity_report_queue();}
