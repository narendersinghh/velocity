<?php
/**
 * Serves cached pages. The advanced-cache.php drop-in loads this file before WordPress,
 * so it only uses plain PHP. The plugin reuses velocity_key() when it stores a page,
 * which guarantees that reading and writing always agree on the file name.
 */
defined('ABSPATH')||exit;

/** Cleans a URL path. Returns null when the path must not be cached. */
function velocity_path($p){
	$p=preg_replace_callback('/[^A-Za-z0-9\/_.~%-]/',function($m){return rawurlencode($m[0]);},$p);
	$p=preg_replace_callback('/%[0-9A-Fa-f]{2}/',function($m){return strtolower($m[0]);},$p);
	if($p===''||$p[0]!=='/'||strpos($p,'//')!==false||strpos($p,'/.')!==false||stripos($p,'%2f')!==false||stripos($p,'%00')!==false||stripos($p,'.php')!==false||strlen($p)>1500)return null;
	if(preg_match('/\.(?!html?$)[a-z0-9]{2,5}$/i',$p))return null;
	foreach(explode('/',$p) as $s)if(strlen($s)>240)return null;
	return $p;}

/** Returns [file, reason]. File is null when this request must not use the cache. */
function velocity_key($c){
	if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true))return [null,'method'];
	// A page built for somebody with a password in the request may show more than others are allowed to see.
	if(!empty($_SERVER['HTTP_AUTHORIZATION'])||!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])||isset($_SERVER['PHP_AUTH_USER']))return [null,'auth'];
	$host=strtolower($_SERVER['HTTP_HOST']??'');
	if($host!==$c['host'])return [null,'host'];
	$u=explode('?',$_SERVER['REQUEST_URI']??'/',2);
	if(isset($u[1])&&$u[1]!==''){
		parse_str($u[1],$q);
		foreach($q as $k=>$v)if(!preg_match($c['ignore'],(string)$k))return [null,'query'];}
	$p=velocity_path($u[0]);
	if($p===null)return [null,'path'];
	if($p!=='/'&&(substr($p,-1)==='/')!==$c['slash']&&$p!==$c['base'])return [null,'slash'];
	if($c['skip']!==''&&preg_match($c['skip'],$p))return [null,'excluded'];
	$vary='';
	foreach($_COOKIE as $k=>$v){
		$k=(string)$k;
		if(preg_match($c['cookies'],$k)&&$v!=='0'&&$v!=='')return [null,'cookie'];
		if(in_array($k,$c['vary'],true)){
			if(!is_string($v)||!preg_match('/^[\w-]{1,12}$/',$v))return [null,'cookie'];
			$vary.='-'.$v;}}
	$https=(!empty($_SERVER['HTTPS'])&&strtolower($_SERVER['HTTPS'])!=='off')||($_SERVER['SERVER_PORT']??'')==='443'||strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https';
	$ua=$_SERVER['HTTP_USER_AGENT']??'';
	$m=$c['mobile']&&(($_SERVER['HTTP_SEC_CH_UA_MOBILE']??'')==='?1'||preg_match('/Mobile|Android|Silk\/|Kindle|BlackBerry|Opera Mini|Opera Mobi/',$ua));
	if($m&&!($c['tablets']??true)&&preg_match('/iPad|Tablet|Silk\/|Kindle|Android(?!.*Mobile)/',$ua))$m=false;
	return [$c['dir'].'/pages/'.str_replace(':','_',$host).rtrim($p,'/').'/index'.($https?'-s':'').($m?'-m':'').$vary.'.html',''];}

/** Asks the server to rebuild a page without making a visitor wait. */
function velocity_ping($c,$uri){
	$h=explode(':',$c['host']);
	$ssl=$c['https'];
	$ctx=stream_context_create(['ssl'=>['verify_peer'=>false,'verify_peer_name'=>false,'SNI_enabled'=>true,'peer_name'=>$h[0]]]);
	$f=@stream_socket_client(($ssl?'ssl://':'tcp://').$h[0].':'.($h[1]??($ssl?443:80)),$n,$e,1,STREAM_CLIENT_CONNECT,$ctx);
	if(!$f)return;
	stream_set_timeout($f,1);
	fwrite($f,"GET $uri HTTP/1.1\r\nHost: {$c['host']}\r\nUser-Agent: ".str_replace(["\r","\n"],'',$_SERVER['HTTP_USER_AGENT']??'Velocity')."\r\nX-Velocity-Refresh: {$c['key']}\r\nConnection: Close\r\n\r\n");
	fclose($f);}

function velocity_serve($c){
	list($f)=velocity_key($c);
	$GLOBALS['velocity_file']=$f;
	if($f===null)return;
	if(isset($_SERVER['HTTP_X_VELOCITY_REFRESH'])&&hash_equals($c['key'],$_SERVER['HTTP_X_VELOCITY_REFRESH'])){ignore_user_abort(true);return;}
	$t=@filemtime($f);
	if(!$t)return;
	$age=time()-$t;
	$stale=$age>$c['ttl'];
	if($stale){
		if(!($c['stale']??true))return;
		// Past the grace period the visitor gets a freshly built page.
		if($age>$c['ttl']+7200)return;
		$lock=$f.'.lock';
		$l=@filemtime($lock);
		$stale=!$l||time()-$l>60;
		if($stale)@touch($lock);}
	$hdr=is_file($f.'.hdr')?json_decode((string)file_get_contents($f.'.hdr'),true):null;
	if(is_array($hdr))foreach($hdr as $h)header($h);
	$lm=gmdate('D, d M Y H:i:s',$t).' GMT';
	header('Content-Type: text/html; charset='.$c['charset']);
	header('Last-Modified: '.$lm);
	header('Cache-Control: max-age=0, must-revalidate');
	header('Vary: Accept-Encoding, Cookie'.($c['mobile']?', User-Agent':''));
	header('X-Velocity: '.($age>$c['ttl']?'STALE':'HIT'));
	if(($_SERVER['HTTP_IF_MODIFIED_SINCE']??'')===$lm)http_response_code(304);
	elseif(strpos($_SERVER['HTTP_ACCEPT_ENCODING']??'','gzip')!==false&&!ini_get('zlib.output_compression')&&is_file($f.'.gz')){
		header('Content-Encoding: gzip');
		header('Content-Length: '.filesize($f.'.gz'));
		readfile($f.'.gz');}
	else readfile($f);
	if($stale){
		if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
		elseif(function_exists('litespeed_finish_request'))litespeed_finish_request();
		else flush();
		velocity_ping($c,$_SERVER['REQUEST_URI']);}
	exit;}
