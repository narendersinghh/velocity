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
		$was['seen']=VELOCITY_VER;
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

/** Sends after the page is finished, so nobody waits. */
function velocity_report_queue(){
	static $queued=false;
	if($queued)return;
	$queued=true;
	register_shutdown_function(function(){
		$g=velocity_github();
		$git=$g['repo']!==''&&$g['token']!==''&&$g['wait']<=time();
		$share=velocity_share_on();
		if(!$git&&!$share)return;
		if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();elseif(function_exists('litespeed_finish_request'))litespeed_finish_request();
		if($git)velocity_report();
		if($share)velocity_share();});}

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

/* ---------- What may leave this site ---------- */
/** Folders of plugins and themes that are on WordPress.org. Others are often made for one client and carry the client's name. */
function velocity_known(){
	$k=[];
	foreach(['plugins','themes'] as $t){$u=get_site_transient('update_'.$t);$k[$t]=array_keys(array_merge((array)($u->response??[]),(array)($u->no_update??[])));}
	$k['plugins']=array_map('dirname',$k['plugins']);
	$k['plugins'][]=dirname(plugin_basename(VELOCITY_FILE));
	return $k;}

/** Removes everything from a problem that points to this website. */
function velocity_mask($e,$known){
	$host=(string)wp_parse_url(home_url(),PHP_URL_HOST);
	$bare=(string)preg_replace('/^www\./i','',$host);
	// Only paths of WordPress, plugins and themes help. Page addresses and upload names can give the site away.
	$keep='(?:wp-(?:includes|admin)|wp-content/(?:plugins|themes|mu-plugins))/';
	foreach(['msg','file'] as $k){
		$x=preg_replace(['#(?:https?:)?//(?:www\.)?'.preg_quote($bare,'#').'(?::\d+)?(?:/(?!'.$keep.')[^\s"\'()<>]*)?#i','#(?<![\w./\]])/(?!'.$keep.')[\w%.~-][^\s"\'()<>]*#u'],['[site]','[path]'],$e[$k])??'';
		$x=str_ireplace([$host,$bare],'[site]',$x);
		$e[$k]=preg_replace_callback('#wp-content/(plugins|themes|mu-plugins)/([^/\s"\']+)#',function($m)use($known){return in_array($m[2],$known[$m[1]]??[],true)?$m[0]:'wp-content/'.$m[1].'/[custom]';},$x)??'';}
	if(!preg_match('#^(?:\[site\])?/?'.$keep.'#',$e['file']))$e['file']=$e['file']===''?'':'Inline script';
	$e['page']=$e['page']===''?'':($e['page']==='/'?'Home page':'Inner page');
	if(in_array($e['type'],['links','controls'],true))$e['msg']=preg_replace('/"[^"]*"/','"…"',$e['msg']);
	return $e;}

/** Versions that help to repeat a problem. */
function velocity_env($known,$all){
	require_once ABSPATH.'wp-admin/includes/plugin.php';
	$th=wp_get_theme();$up=$th->parent();
	$theme=$th->get('Name').' '.$th->get('Version').($up?' (child of '.$up->get('Name').')':'');
	if(!$all&&!in_array($th->get_stylesheet(),$known['themes'],true))$theme=$up&&in_array($th->get_template(),$known['themes'],true)?'child of '.$up->get('Name').' '.$up->get('Version'):'not on WordPress.org';
	$p=[];$other=0;
	foreach(get_plugins() as $f=>$x)if(is_plugin_active($f)){if($all||in_array(dirname($f),$known['plugins'],true))$p[]=$x['Name'].' '.$x['Version'];else $other++;}
	if($other)$p[]=$other.' not on WordPress.org';
	return ['theme'=>$theme,'plugins'=>$p,'features'=>array_keys(array_filter((array)velocity_settings()['on']))];}

/** Names of the features by key. */
function velocity_names(){
	require_once VELOCITY_DIR.'inc/features.php';
	$n=[];
	foreach(velocity_features() as $g)foreach($g[1] as $k=>$f)$n[$k]=$f[0];
	return $n;}

/* ---------- Anonymous reports to the developers of Velocity ---------- */
const VELOCITY_REPORTS_TO='https://velocity-reports.assetsweb.workers.dev/report';

/** Off until the owner says yes, here or in wp-config.php. */
function velocity_share_on(){return defined('VELOCITY_REPORTS')?(bool)VELOCITY_REPORTS:velocity_settings()['share']===1;}

/** Problems of Velocity, conflicts, and errors nobody could explain yet if they came back after an hour. Each is sent once per version, and again once it is proven. */
function velocity_shareable($e){
	if($e['by']==='site'&&$e['type']!=='conflict')return false;
	if($e['by']===''&&!$e['checked']&&$e['last']-$e['first']<HOUR_IN_SECONDS)return false;
	return ($e['seen']??'')===VELOCITY_VER&&($e['shared']??'')!==VELOCITY_VER.$e['by'];}

function velocity_share(){
	$todo=array_slice(array_filter(velocity_log_all(),'velocity_shareable'),0,10,true);
	if(!$todo||(int)get_option('velocity_share_wait')>time()||get_transient('velocity_sharing'))return;
	set_transient('velocity_sharing',1,60);
	$known=velocity_known();
	$names=velocity_names();
	$env=velocity_env($known,false);
	$cut=function($v,$n=80){return mb_substr((string)$v,0,$n);};
	$items=[];
	foreach($todo as $e){
		$e=velocity_mask($e,$known);
		$items[]=['type'=>$e['type'],'msg'=>$e['msg'],'file'=>$cut($e['file'],200),'page'=>$e['page'],'browser'=>$cut($e['browser']),'by'=>$e['by']==='velocity'?'velocity':'','feature'=>$e['feature'],'label'=>$cut($names[$e['feature']]??''),'fixed'=>(int)$e['fixed']];}
	$body=wp_json_encode(['v'=>1,'site'=>substr(hash_hmac('sha256','report'.home_url(),velocity_settings()['secret']),0,32),'velocity'=>VELOCITY_VER,'wp'=>$cut(get_bloginfo('version'),30),'php'=>PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,'theme'=>$cut($env['theme']),'features'=>$env['features'],'plugins'=>array_map($cut,array_slice($env['plugins'],0,40)),'items'=>$items]);
	// The usual user agent of WordPress contains the site address.
	$r=wp_remote_post(VELOCITY_REPORTS_TO,['timeout'=>5,'redirection'=>0,'user-agent'=>'Velocity/'.VELOCITY_VER,'headers'=>['Content-Type'=>'application/json'],'body'=>$body]);
	$c=(int)wp_remote_retrieve_response_code($r);
	// 400 and 413 would fail again, so they count as done.
	if(in_array($c,[202,400,413],true)){
		$l=velocity_log_all();
		foreach($todo as $id=>$e)if(isset($l[$id]))$l[$id]['shared']=VELOCITY_VER.$e['by'];
		update_option('velocity_log',$l,false);
		if(get_option('velocity_share_wait'))delete_option('velocity_share_wait');}
	else update_option('velocity_share_wait',time()+($c===429?HOUR_IN_SECONDS:6*HOUR_IN_SECONDS),false);
	delete_transient('velocity_sharing');}

/* ---------- Issue text ---------- */
/** Everything that came from outside sits in a code block, so it cannot add links or mentions. */
function velocity_issue($id,$e,$private=false){
	$plain=function($v){return str_replace(['`','@'],["'",'(at)'],(string)$v);};
	$names=velocity_names();
	$types=['js'=>'Script error','php'=>'PHP error','layout'=>'Layout change','shift'=>'Layout shift','links'=>'Link or button does not work','controls'=>'Menu or button does not respond','freeze'=>'Page freezes','load'=>'Page does not load','conflict'=>'Plugin conflict'];
	$t=$types[$e['type']]??'Problem';
	$known=velocity_known();
	// Everyone can read a public repository, so nothing may point to the website.
	if(!$private)$e=velocity_mask($e,$known);
	$x=velocity_env($known,$private);
	$rows=['Problem: '.$t,'Message: '.$e['msg'],'File: '.($e['file']?:'-'),'Page: '.($e['page']?:'-'),'Caused by: '.($e['by']==='velocity'?'Velocity':($e['by']==='site'?'theme or another plugin':'not checked yet')),'Feature: '.($e['feature']!==''?($names[$e['feature']]??$e['feature']):'-'),'Fixed on the site: '.($e['fixed']?'yes, the feature was turned off':'no'),'Browser: '.($e['browser']?:'-'),'First seen: '.gmdate('Y-m-d H:i',$e['first']).' UTC'];
	$env=['Site: '.($private?home_url():'hidden, code '.substr(hash_hmac('sha256',home_url(),velocity_settings()['secret']),0,10)),'Velocity: '.VELOCITY_VER,'WordPress: '.get_bloginfo('version'),'PHP: '.PHP_VERSION,'Server: '.($_SERVER['SERVER_SOFTWARE']??'-'),'Theme: '.$x['theme'],'Features on: '.implode(', ',$x['features']),'Plugins: '.implode(', ',$x['plugins'])];
	$block=function($a)use($plain){return "```text\n".implode("\n",array_map($plain,$a))."\n```\n";};
	return [mb_substr($t.($e['feature']!==''?' ['.($names[$e['feature']]??$e['feature']).']':'').': '.$plain($e['msg']),0,160),"Reported automatically by the Velocity plugin.\n\n".$block($rows)."\n**Website**\n\n".$block($env)."\nvelocity-id:$id\n"];}
