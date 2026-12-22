<?php
/** Problem list: collects errors, keeps each one once, and can turn them into GitHub issues. Loaded only when there is something to record. */
defined('ABSPATH')||exit;

/** Removes numbers, addresses of this site and personal data, so the same problem always gets the same id. */
function velocity_clean($v,$n=300){
	$v=is_scalar($v)?wp_strip_all_tags((string)$v):'';
	$v=preg_replace(['/[\w.+-]+@[\w-]+\.[\w.-]+/','/([?&][\w-]+=)[^&\s"\']+/','/\b[a-f0-9]{24,}\b/i','/[\x00-\x1F\x7F]+/'],['[email]','$1…','[key]',' '],$v)??'';
	return mb_substr(trim(str_replace([untrailingslashit(ABSPATH),home_url()],'',$v)),0,$n);}

function velocity_log_all(){
	$l=get_option('velocity_log');
	return is_array($l)?$l:[];}

function velocity_log_id($type,$msg){return substr(md5($type.'|'.preg_replace('/\d+/','#',velocity_clean($msg))),0,12);}

/** Adds or updates problems. "by" is velocity, site or an empty string when nobody has checked yet. */
function velocity_log($items){
	$l=velocity_log_all();$old=$l;$now=time();
	foreach($items as $e){
		$msg=velocity_clean($e['msg']??'');
		if($msg==='')continue;
		$id=$e['id']??velocity_log_id($e['type'],$msg);
		$was=$l[$id]??null;
		if(!$was)$was=['type'=>$e['type'],'msg'=>$msg,'file'=>'','page'=>'','browser'=>'','by'=>'','feature'=>'','fixed'=>0,'checked'=>0,'issue'=>'','first'=>$now,'last'=>0];
		foreach(['file','page','browser'] as $k)if(!empty($e[$k])&&$was[$k]==='')$was[$k]=velocity_clean($e[$k],200);
		foreach(['by','feature','fixed','checked'] as $k)if(!empty($e[$k]))$was[$k]=is_string($e[$k])?sanitize_key($e[$k]):(int)$e[$k];
		// An hourly time stamp is enough. It keeps a repeated error from writing to the database each time.
		if($now-$was['last']>=HOUR_IN_SECONDS)$was['last']=$now;
		$l[$id]=$was;}
	if($l===$old)return $l;
	if(count($l)>40){uasort($l,function($a,$b){return $b['last']<=>$a['last'];});$l=array_slice($l,0,40,true);}
	update_option('velocity_log',$l,false);
	velocity_report_queue();
	return $l;}

/** PHP crashes. Called at the end of a request that died. */
function velocity_log_fatal($e){
	$f=wp_normalize_path($e['file']);
	$mine=strpos($f,wp_normalize_path(VELOCITY_DIR))===0;
	if(!$mine&&!velocity_on('watch'))return;
	$x=['type'=>'php','msg'=>strtok($e['message'],"\n"),'file'=>$f.':'.$e['line'],'page'=>strtok($_SERVER['REQUEST_URI']??'','?'),'by'=>$mine?'velocity':'site','checked'=>1];
	$s=velocity_settings(true);
	if($mine&&$s['autofix']){
		// These three do the heavy work while a page is built. Without them the site keeps running.
		$off=array_intersect(['unused_css','minify_js','minify_css'],array_keys(array_filter((array)$s['on'])));
		if($off){
			foreach($off as $k)unset($s['on'][$k]);
			$s['preset']='';
			update_option('velocity',$s,true);
			$x['fixed']=1;
			$x['feature']=reset($off);}}
	velocity_log([$x]);}

/** Receives script errors from visitors' browsers. Public, so it accepts very little. */
function velocity_rest_seen($q){
	$o=wp_parse_url((string)$q->get_header('origin'),PHP_URL_HOST);
	$b=$q->get_body();
	$j=strlen($b)<3000?json_decode($b,true):null;
	if(!velocity_on('watch')||!is_array($j)||strcasecmp((string)$o,(string)wp_parse_url(home_url(),PHP_URL_HOST))!==0)return new WP_Error('velocity','',['status'=>403]);
	$minute=(int)(time()/60);
	$r=(array)get_option('velocity_rate',[]);
	$n=($r['m']??0)===$minute?$r['n']:0;
	if($n>=6)return ['ok'=>false];
	$items=[];
	foreach(array_slice((array)($j['e']??[]),0,3) as $e){
		$m=velocity_clean($e[0]??'');$f=velocity_clean($e[1]??'',200);
		if(strlen($m)<8||preg_match('/^Script error|ResizeObserver loop/i',$m)||preg_match('/extension:\/\//i',$m.$f))continue;
		$items[]=['type'=>'js','msg'=>$m,'file'=>$f,'page'=>strtok(velocity_clean($j['p']??'/',200),'?'),'browser'=>velocity_browser($q->get_header('user_agent'))];}
	// Known problems do not count, new ones are limited to six a minute.
	$l=velocity_log_all();
	foreach($items as $e)if(!isset($l[velocity_log_id('js',$e['msg'])])){update_option('velocity_rate',['m'=>$minute,'n'=>$n+1],false);break;}
	if($items)velocity_log($items);
	return ['ok'=>true];}

function velocity_browser($ua){
	foreach(['Edg'=>'Edge','OPR'=>'Opera','SamsungBrowser'=>'Samsung Internet','Firefox'=>'Firefox','CriOS'=>'Chrome on iOS','Chrome'=>'Chrome','Version'=>'Safari'] as $k=>$n)if(preg_match('/\b'.$k.'\/(\d+)/',(string)$ua,$m))return $n.' '.$m[1].(strpos($ua,'Mobile')?', phone':'');
	return '';}

/* ---------- GitHub ---------- */
function velocity_github(){
	$g=array_merge(['repo'=>'','token'=>'','all'=>0,'error'=>'','wait'=>0,'day'=>'','sent'=>0],(array)get_option('velocity_github',[]));
	if(defined('VELOCITY_GITHUB_REPO'))$g['repo']=VELOCITY_GITHUB_REPO;
	if(defined('VELOCITY_GITHUB_TOKEN'))$g['token']=VELOCITY_GITHUB_TOKEN;
	return $g;}

function velocity_github_save($g){
	if(defined('VELOCITY_GITHUB_TOKEN'))$g['token']='';
	update_option('velocity_github',$g,false);}

function velocity_github_call($g,$method,$path,$body=null){
	$r=wp_remote_request('https://api.github.com/repos/'.$g['repo'].$path,['method'=>$method,'timeout'=>10,'headers'=>['Authorization'=>'Bearer '.$g['token'],'Accept'=>'application/vnd.github+json','X-GitHub-Api-Version'=>'2022-11-28','User-Agent'=>'Velocity-WordPress-Plugin','Content-Type'=>'application/json'],'body'=>$body===null?null:wp_json_encode($body)]);
	if(is_wp_error($r))return $r;
	$c=wp_remote_retrieve_response_code($r);
	$j=json_decode(wp_remote_retrieve_body($r),true);
	if($c>=200&&$c<300&&is_array($j))return $j;
	return new WP_Error('velocity',$c===401?__('GitHub does not accept this token.','velocity'):($c===403||$c===429?__('GitHub refused. The token needs the "Issues: read and write" permission.','velocity'):($c===404?__('GitHub cannot find this repository, or the token has no access to it.','velocity'):($c===410?__('Issues are switched off in this repository.','velocity'):sprintf(/* translators: %d: status code */__('GitHub answered with error %d.','velocity'),$c)))));}

/** Proven Velocity problems become issues. If the owner wants everything, an unchecked visitor error must come back an hour later first, which keeps one-time noise and junk out. */
function velocity_reportable($e,$g){return $e['issue']===''&&($e['by']==='velocity'||($g['all']&&($e['type']!=='js'||$e['checked']||$e['last']-$e['first']>=HOUR_IN_SECONDS)));}

/** Sends after the page is finished, so nobody waits for GitHub. */
function velocity_report_queue(){
	static $queued=false;
	if($queued)return;
	$queued=true;
	register_shutdown_function(function(){
		$g=velocity_github();
		if($g['repo']===''||$g['token']===''||$g['wait']>time())return;
		if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();elseif(function_exists('litespeed_finish_request'))litespeed_finish_request();
		velocity_report();});}

function velocity_report(){
	$g=velocity_github();
	$todo=array_filter(velocity_log_all(),function($e)use($g){return velocity_reportable($e,$g);});
	if(!$todo||$g['repo']===''||$g['token']===''||get_transient('velocity_sending'))return;
	set_transient('velocity_sending',1,60);
	$day=gmdate('Y-m-d');
	if($g['day']!==$day){$g['day']=$day;$g['sent']=0;}
	// Asked every time, because a private repository can be made public later. When in doubt it counts as public.
	$repo=velocity_github_call($g,'GET','');
	$private=!is_wp_error($repo)&&($repo['private']??false)===true;
	$open=velocity_github_call($g,'GET','/issues?state=open&labels=velocity-report&per_page=100');
	$err=is_wp_error($open)?$open->get_error_message():'';
	$links=[];
	foreach($err===''?array_slice($todo,0,5,true):[] as $id=>$e){
		if($g['sent']>=20)break;
		$g['sent']++;
		$known=null;
		foreach($open as $i)if(strpos((string)($i['body']??''),'velocity-id:'.$id)!==false){$known=$i;break;}
		list($title,$body)=velocity_issue($id,$e,$private);
		// The same problem on another site becomes a comment, not a second issue.
		$r=$known?velocity_github_call($g,'POST','/issues/'.(int)$known['number'].'/comments',['body'=>$body]):velocity_github_call($g,'POST','/issues',['title'=>$title,'body'=>$body,'labels'=>['velocity-report',$e['by']==='velocity'?'plugin':'site']]);
		if(is_wp_error($r)){$err=$r->get_error_message();break;}
		$links[$id]=esc_url_raw((string)($known['html_url']??$r['html_url']??''));}
	// Read again, because a visitor may have added something in the meantime.
	if($links){
		$l=velocity_log_all();
		foreach($links as $id=>$u)if(isset($l[$id]))$l[$id]['issue']=$u?:'sent';
		update_option('velocity_log',$l,false);}
	$g['error']=$err;
	$g['wait']=$err===''?0:time()+HOUR_IN_SECONDS;
	velocity_github_save($g);
	delete_transient('velocity_sending');}

/** Text of an issue. Everything that came from outside sits in a code block, so it cannot add links or mentions. */
function velocity_issue($id,$e,$private=false){
	require_once VELOCITY_DIR.'inc/features.php';
	require_once ABSPATH.'wp-admin/includes/plugin.php';
	$plain=function($v){return str_replace(['`','@'],["'",'(at)'],(string)$v);};
	$names=[];
	foreach(velocity_features() as $grp)foreach($grp[1] as $k=>$f)$names[$k]=$f[0];
	$types=['js'=>'Script error','php'=>'PHP error','layout'=>'Layout change','shift'=>'Layout shift','links'=>'Link or button does not work','controls'=>'Menu or button does not respond','freeze'=>'Page freezes','load'=>'Page does not load','conflict'=>'Plugin conflict'];
	$t=$types[$e['type']]??'Problem';
	$plugins=[];
	$th=wp_get_theme();
	$theme=$th->get('Name').' '.$th->get('Version').($th->parent()?' (child of '.$th->parent()->get('Name').')':'');
	// Themes and plugins made for one client often carry the client's name. Those on WordPress.org are safe to name.
	$known=[];
	foreach(['plugins','themes'] as $k){$u=get_site_transient('update_'.$k);$known[$k]=array_merge((array)($u->response??[]),(array)($u->no_update??[]));}
	$folders=array_map('dirname',array_keys($known['plugins']));
	$folders[]=dirname(plugin_basename(VELOCITY_FILE));
	$other=0;
	foreach(get_plugins() as $f=>$p)if(is_plugin_active($f)){if($private||in_array(dirname($f),$folders,true))$plugins[]=$p['Name'].' '.$p['Version'];else $other++;}
	if($other)$plugins[]=$other.' not on WordPress.org';
	if(!$private){
		// Everyone can read a public repository, so nothing may point to the website.
		$host=(string)wp_parse_url(home_url(),PHP_URL_HOST);
		$bare=(string)preg_replace('/^www\./i','',$host);
		foreach(['msg','file'] as $k){
			$x=preg_replace('#(?:https?:)?//(?:www\.)?'.preg_quote($bare,'#').'(?::\d+)?(?:/(?!wp-(?:content|includes|admin)/)[^\s"\'()<>]*)?#i','[site]',$e[$k])??'';
			$x=str_ireplace([$host,$bare],'[site]',$x);
			$e[$k]=preg_replace_callback('#wp-content/(plugins|themes)/([^/\s"\']+)#',function($m)use($folders,$known){return in_array($m[2],$m[1]==='plugins'?$folders:array_keys($known['themes']),true)?$m[0]:'wp-content/'.$m[1].'/[custom]';},$x)??'';}
		if(!isset($known['themes'][$th->get_stylesheet()]))$theme=$th->parent()&&isset($known['themes'][$th->get_template()])?'child of '.$th->parent()->get('Name').' '.$th->parent()->get('Version'):'not on WordPress.org';
		if(!preg_match('#^(?:\[site\])?/?wp-(?:content|includes|admin)/#',$e['file']))$e['file']=$e['file']===''?'':'Inline script';
		$e['page']=$e['page']===''?'':($e['page']==='/'?'Home page':'Inner page');
		if(in_array($e['type'],['links','controls'],true))$e['msg']=preg_replace('/"[^"]*"/','"…"',$e['msg']);}
	$rows=['Problem: '.$t,'Message: '.$e['msg'],'File: '.($e['file']?:'-'),'Page: '.($e['page']?:'-'),'Caused by: '.($e['by']==='velocity'?'Velocity':($e['by']==='site'?'theme or another plugin':'not checked yet')),'Feature: '.($e['feature']!==''?($names[$e['feature']]??$e['feature']):'-'),'Fixed on the site: '.($e['fixed']?'yes, the feature was turned off':'no'),'Browser: '.($e['browser']?:'-'),'First seen: '.gmdate('Y-m-d H:i',$e['first']).' UTC'];
	$env=['Site: '.($private?home_url():'hidden, code '.substr(hash_hmac('sha256',home_url(),velocity_settings()['secret']),0,10)),'Velocity: '.VELOCITY_VER,'WordPress: '.get_bloginfo('version'),'PHP: '.PHP_VERSION,'Server: '.($_SERVER['SERVER_SOFTWARE']??'-'),'Theme: '.$theme,'Features on: '.implode(', ',array_keys(array_filter((array)velocity_settings()['on']))),'Plugins: '.implode(', ',$plugins)];
	$block=function($a)use($plain){return "```text\n".implode("\n",array_map($plain,$a))."\n```\n";};
	return [mb_substr($t.($e['feature']!==''?' ['.($names[$e['feature']]??$e['feature']).']':'').': '.$plain($e['msg']),0,160),"Reported automatically by the Velocity plugin.\n\n".$block($rows)."\n**Website**\n\n".$block($env)."\nvelocity-id:$id\n"];}
