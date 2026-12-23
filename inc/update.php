<?php
/** Updates from GitHub releases. Loaded only when WordPress itself looks for updates or shows the details of one. */
defined('ABSPATH')||exit;

/** Newest release, or the last one seen when GitHub cannot be reached. */
function velocity_release($fetch=true){
	$known=(array)get_site_option('velocity_release',[]);
	if(!$fetch)return $known;
	$base='https://github.com/'.VELOCITY_REPO.'/releases/';
	// A plain file, not the GitHub API: the API allows only 60 requests an hour for all sites on one server.
	$r=wp_safe_remote_get($base.'latest/download/velocity.json',['timeout'=>8,'limit_response_size'=>65536,'user-agent'=>'Velocity/'.VELOCITY_VER]);
	$j=wp_remote_retrieve_response_code($r)===200?json_decode(wp_remote_retrieve_body($r),true):null;
	$t=function($k)use($j){return isset($j[$k])&&is_string($j[$k])?$j[$k]:'';};
	$v=$t('version');
	// Only a proper version whose file sits in this repository's own release is accepted.
	if(!is_array($j)||!preg_match('/^\d+(?:\.\d+){1,3}$/D',$v)||!in_array($t('package'),[$base.'download/v'.$v.'/velocity.zip',$base.'download/'.$v.'/velocity.zip'],true))return $known;
	$new=['version'=>$v,'package'=>$t('package'),'date'=>sanitize_text_field($t('date')),'notes'=>substr(sanitize_textarea_field($t('notes')),0,8000)];
	foreach(['requires','tested','requires_php'] as $k)$new[$k]=preg_match('/^\d+(?:\.\d+){0,2}$/D',$t($k))?$t($k):'';
	if($new!==$known)update_site_option('velocity_release',$new);
	return $new;}

/** "7.1" covers 7.1.6 too, but WordPress compares the full numbers. */
function velocity_tested($t){
	$w=preg_replace('/-.*/','',get_bloginfo('version'));
	return $t!==''&&strpos($w.'.',$t.'.')===0?$w:$t;}

/** What WordPress needs to list the update. */
function velocity_update(){
	$r=velocity_release();
	if(!$r||($r['requires']!==''&&!is_wp_version_compatible($r['requires'])))return false;
	return ['slug'=>VELOCITY_SLUG,'version'=>$r['version'],'package'=>$r['package'],'url'=>'https://github.com/'.VELOCITY_REPO,'requires'=>$r['requires'],'tested'=>velocity_tested($r['tested']),'requires_php'=>$r['requires_php']];}

/** The "View details" window. */
function velocity_details(){
	$r=velocity_release(false)?:velocity_release();
	if(!$r)return new WP_Error('velocity_release',__('The release details could not be loaded from GitHub. Please try again later.','velocity'));
	$li='';
	foreach(array_filter(array_map('trim',explode("\n",$r['notes'])),'strlen') as $l)$li.='<li>'.esc_html(ltrim($l,'*- ')).'</li>';
	return (object)['name'=>'Velocity','slug'=>VELOCITY_SLUG,'version'=>$r['version'],'author'=>'<a href="https://www.digitalnil.com">Velocity Team</a>','homepage'=>'https://github.com/'.VELOCITY_REPO,'requires'=>$r['requires'],'tested'=>velocity_tested($r['tested']),'requires_php'=>$r['requires_php'],'last_updated'=>$r['date'],'download_link'=>$r['package'],'sections'=>['changelog'=>'<h4>'.esc_html($r['version']).'</h4><ul>'.$li.'</ul>']];}

/** Update that WordPress already knows about, for the notice in the dashboard. */
function velocity_waiting(){
	$f=plugin_basename(VELOCITY_FILE);
	$u=get_site_transient('update_plugins')->response[$f]??null;
	if(!$u||!current_user_can('update_plugins')||version_compare($u->new_version,VELOCITY_VER,'<=')||!is_php_version_compatible($u->requires_php??''))return null;
	return [$u->new_version,wp_nonce_url(self_admin_url('update.php?action=upgrade-plugin&plugin='.rawurlencode($f)),'upgrade-plugin_'.$f)];}

/** First request after an update: refresh the drop-in and drop pages built by the old version. */
function velocity_updated(){
	$s=velocity_settings(true);
	$s['ver']=VELOCITY_VER;
	// Reports to a repository of your own were removed in 0.2, together with the saved token.
	delete_option('velocity_github');
	update_option('velocity',$s,true);
	velocity_settings(true);
	require_once VELOCITY_DIR.'inc/setup.php';
	if(!velocity_foreign_dropin())velocity_apply($s);
	velocity_purge();}
