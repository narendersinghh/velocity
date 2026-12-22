<?php
/** Optimizes a finished page in one pass. Only loaded when a page is built, never for a cached page. */
defined('ABSPATH')||exit;
require_once VELOCITY_DIR.'inc/minify.php';

class Velocity_Optimizer{
	private $on;private $skip;private $dir;private $url;private $roots;private $imgs=0;private $hero=false;private $deferred=false;private $delayed=false;private $css=[];private $js=[];private $inline='';private $fonts=[];private $stats=null;private $base;
	/** Third-party tools that visitors do not need in the first seconds. */
	const THIRD=['googletagmanager.com'=>'Google Tag Manager','google-analytics.com'=>'Google Analytics','connect.facebook.net'=>'Meta Pixel','fbq('=>'Meta Pixel','static.hotjar.com'=>'Hotjar','hj('=>'Hotjar','clarity.ms'=>'Microsoft Clarity','analytics.tiktok.com'=>'TikTok Pixel','ttq.'=>'TikTok Pixel','snap.licdn.com'=>'LinkedIn Insight','_linkedin_partner_id'=>'LinkedIn Insight','sc-static.net'=>'Snapchat Pixel','pintrk('=>'Pinterest','s.pinimg.com'=>'Pinterest','static.ads-twitter.com'=>'X Pixel','platform.twitter.com'=>'X embeds','bat.bing.com'=>'Microsoft Ads','googlesyndication.com'=>'Google Ads','adsbygoogle'=>'Google Ads','googleadservices.com'=>'Google Ads','widget.intercom.io'=>'Intercom','Intercom('=>'Intercom','embed.tawk.to'=>'Tawk.to','Tawk_API'=>'Tawk.to','client.crisp.chat'=>'Crisp','$crisp'=>'Crisp','js.driftt.com'=>'Drift','js.hs-scripts.com'=>'HubSpot','js.hs-analytics.net'=>'HubSpot','static.zdassets.com'=>'Zendesk','cdn.livechatinc.com'=>'LiveChat','code.tidio.co'=>'Tidio','static.klaviyo.com'=>'Klaviyo','mc.yandex.ru'=>'Yandex Metrica','cdn.segment.com'=>'Segment','fullstory.com'=>'FullStory','cdn.mouseflow.com'=>'Mouseflow','cdn.onesignal.com'=>'OneSignal','disqus.com/embed'=>'Disqus','static.addtoany.com'=>'AddToAny','platform-api.sharethis.com'=>'ShareThis','salesiq.zoho'=>'Zoho SalesIQ','$zoho'=>'Zoho SalesIQ','wati.io'=>'WATI'];

	public function __construct($on){
		$this->on=$on;
		$this->skip=apply_filters('velocity_skip_files',velocity_lines('skip_files'));
		$this->dir=VELOCITY_CACHE.'/min';
		$this->url=content_url('cache/velocity/min');
		$this->base=preg_replace('#^https?:#','',home_url('/'));
		foreach([[content_url('/'),WP_CONTENT_DIR.'/'],[includes_url('/'),ABSPATH.WPINC.'/'],[site_url('/'),ABSPATH]] as $r)$this->roots[preg_replace('#^https?:#','',$r[0])]=$r[1];
		foreach(headers_list() as $h)if(preg_match('/^content-security-policy:.*(?:script|default)-src(?![^;]*data:)/i',$h))unset($this->on['defer_js']);}

	private function on($f){return !empty($this->on[$f]);}

	private function skipped($tag){
		foreach($this->skip as $s)if(stripos($tag,$s)!==false)return true;
		return false;}

	/** Finds the file on disk behind a local address. */
	private function path($url,$ext){
		$u=html_entity_decode(strtok(trim((string)$url),'?#'),ENT_QUOTES);
		if($u==='')return null;
		if($u[0]==='/'&&($u[1]??'')!=='/')$u=preg_replace('#^(//[^/]+).*#','$1',$this->base).$u;
		$u=preg_replace('#^https?:#i','',$u);
		foreach($this->roots as $r=>$d){
			if(stripos($u,$r)!==0)continue;
			$p=realpath($d.rawurldecode(substr($u,strlen($r))));
			if($p&&preg_match('/\.(?:'.$ext.')$/i',$p)&&is_file($p)&&strpos($p,(string)realpath($d))===0)return $p;}
		return null;}

	private function edit($tag,$fn){
		$p=new WP_HTML_Tag_Processor($tag);
		if(!$p->next_tag())return $tag;
		$fn($p);
		return $p->get_updated_html();}

	private function cached($path,$ext,$salt,$make){
		$f=$this->dir.'/'.md5($path.'|'.filemtime($path).'|'.filesize($path).'|'.VELOCITY_VER.'|'.$salt).'.'.$ext;
		if(is_file($f))return $f;
		$d=$make((string)file_get_contents($path));
		if($d===null||!wp_mkdir_p($this->dir))return null;
		return velocity_write($f,$d)?$f:null;}

	public function run($html){
		$tag='(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>';
		$out=preg_replace_callback('#<!--.*?-->|<(script|style|noscript|textarea|template|svg|xmp)\b'.$tag.'.*?</\1\s*>|<(?:link|img|iframe)\b'.$tag.'#is',[$this,'tag'],$html);
		if($out===null)return $html;
		if($this->css)$out=$this->used_css($html,$out);
		$foot='';
		if($this->delayed||$this->css)$foot='<script id="velocity-js">'.file_get_contents(VELOCITY_DIR.'assets/delay.min.js').'</script>';
		if($foot!==''&&($at=strripos($out,'</body>'))!==false)$out=substr_replace($out,$foot,$at,0);elseif($foot!=='')$out.=$foot;
		if($this->fonts){
			require_once VELOCITY_DIR.'inc/fonts.php';
			velocity_fonts_queue($this->fonts);}
		return $out;}

	public function tag($m){
		$t=$m[0];
		switch(strtolower($m[1]??'')){
			case 'script':return $this->script($t);
			case 'style':return $this->on('minify_css')&&!$this->skipped($t)?preg_replace_callback('#^(<style\b[^>]*>)(.*)(</style\s*>)$#is',function($x){return $x[1].(velocity_minify_css($x[2])??$x[2]).$x[3];},$t)??$t:$t;
			case '':break;
			default:return $t;}
		if($t[1]==='!'||$this->skipped($t))return $t;
		$k=strtolower(substr($t,1,3));
		return $k==='lin'?$this->link($t):($k==='img'?$this->img($t):($k==='ifr'?$this->iframe($t):$t));}

	private function link($t){
		$p=new WP_HTML_Tag_Processor($t);
		if(!$p->next_tag())return $t;
		$rel=strtolower(trim((string)$p->get_attribute('rel')));
		$href=(string)$p->get_attribute('href');
		if($this->on('google_fonts')&&strpos($href,'//fonts.googleapis.com/css')!==false&&($rel==='stylesheet'||$rel==='preload')){
			require_once VELOCITY_DIR.'inc/fonts.php';
			$f=velocity_fonts_url($href);
			if($f===null){$this->fonts[]=$href;return $t;}
			$p->set_attribute('href',$f);
			return $p->get_updated_html();}
		if($this->on('google_fonts')&&($rel==='preconnect'||$rel==='dns-prefetch')&&preg_match('#//fonts\.(?:googleapis|gstatic)\.com#',$href))return '';
		// Stylesheets that already load in a special way are left alone.
		if($rel!=='stylesheet'||$p->get_attribute('onload')!==null||$p->get_attribute('disabled')!==null)return $t;
		$path=$this->path($href,'css');
		if(!$path)return $t;
		$src=strtok($href,'?#');
		if($this->on('unused_css')){
			require_once VELOCITY_DIR.'inc/css.php';
			$f=$this->cached($path,'json','tree'.$src,function($c)use($src){
				$c=velocity_minify_css(velocity_rebase_css($c,$src));
				if($c===null||stripos($c,'</style')!==false)return null;
				$tree=velocity_css_parse(preg_replace('/^(?:\xEF\xBB\xBF)?@charset[^;]+;/i','',$c));
				$j=$tree===null?false:json_encode($tree,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
				return $j===false?null:$j;});
			$tree=$f?json_decode((string)file_get_contents($f),true,64):null;
			if(is_array($tree)){
				$this->css[]=['tree'=>$tree,'tag'=>$t,'href'=>$href,'media'=>(string)$p->get_attribute('media'),'id'=>(string)$p->get_attribute('id')];
				return "\x02velocity-css-".(count($this->css)-1)."\x03";}}
		if($this->on('minify_css')&&substr($path,-8)!=='.min.css'){
			$f=$this->cached($path,'css',$src,function($c)use($src){return velocity_minify_css(velocity_rebase_css($c,$src));});
			if($f){$p->set_attribute('href',$this->url.'/'.basename($f));return $p->get_updated_html();}}
		return $t;}

	private function used_css($html,$out){
		$words=$prefix=[];
		foreach($this->js as $path){
			$f=$this->cached($path,'json','words',function($c){return json_encode(velocity_js_words($c),JSON_INVALID_UTF8_IGNORE)?:null;});
			$w=$f?json_decode((string)file_get_contents($f),true):null;
			if(is_array($w)){$words+=$w[0];$prefix+=$w[1];}}
		$w=velocity_js_words($this->inline);
		$c=new Velocity_Css(velocity_page_tokens($html),$words+$w[0],$prefix+$w[1]);
		$text=$html;
		foreach($this->css as $i=>$x){$this->css[$i]['tree']=$c->filter($x['tree']);$text.=Velocity_Css::text($this->css[$i]['tree']);}
		$r=[];
		foreach($this->css as $i=>$x){
			$css=Velocity_Css::write($x['tree'],$text);
			// The full file follows on the first interaction, in the same place, as a safety net.
			$r["\x02velocity-css-$i\x03"]='<style'.($x['id']!==''?' id="'.esc_attr($x['id']).'"':'').($x['media']!==''&&$x['media']!=='all'?' media="'.esc_attr($x['media']).'"':'').' data-velocity-css="'.esc_url($x['href']).'">'.$css.'</style>';
			if($this->stats!==null)$this->stats['used']=($this->stats['used']??'').$css;}
		return strtr($out,$r);}

	/** Names the third-party tool behind a script, or returns an empty string. */
	private function third($t){
		if(strpos($t,'document.write')!==false)return '';
		$src=preg_match('/^<script\b[^>]*\ssrc\s*=/i',$t);
		foreach(self::THIRD as $k=>$n)if(strpos($t,$k)!==false){
			// Small setup snippets such as gtag() must exist early, because other scripts call them.
			if(!$src&&strpos($t,'createElement')===false&&$k!=='fbq('&&$k!=='adsbygoogle')continue;
			return $n;}
		return '';}

	private function script($t){
		if(!preg_match('#^(<script\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>)(.*)</script\s*>$#is',$t,$m))return $t;
		$p=new WP_HTML_Tag_Processor($m[1].'</script>');
		if(!$p->next_tag())return $t;
		$type=strtolower(trim((string)$p->get_attribute('type')));
		$js=in_array($type,['','text/javascript','application/javascript','application/x-javascript','text/ecmascript'],true);
		if(!$js)return $t;
		$src=(string)$p->get_attribute('src');
		if($this->skipped($t))return $t;
		if($this->on('delay_js')&&$this->third($t)!==''){
			$this->delayed=true;
			$p->set_attribute('type','text/velocity');
			if($src!==''){$p->set_attribute('data-src',$src);$p->remove_attribute('src');}
			return str_replace('</script>','',$p->get_updated_html()).$m[2].'</script>';}
		$async=$p->get_attribute('async')!==null;
		$defer=$p->get_attribute('defer')!==null;
		$edit=false;
		if($src!==''){
			$path=$this->path($src,'js');
			if($path){
				$this->js[]=$path;
				if($this->on('minify_js')&&!preg_match('/[.-]min\.js$/',$path)){
					$f=$this->cached($path,'js','m',function($c){return self::movable($c)?velocity_minify_js($c):null;});
					if($f){$p->set_attribute('src',$this->url.'/'.basename($f));$edit=true;}}}
			if($this->on('defer_js')&&!$async&&!$defer){$p->set_attribute('defer',true);$edit=true;}
			if($this->on('defer_js')&&!$async)$this->deferred=true;
			return $edit?$p->get_updated_html():$t;}
		$this->inline.=$m[2]."\n";
		// Inline code after a deferred file must wait its turn too, so the original order is kept exactly.
		if($this->on('defer_js')&&$this->deferred&&trim($m[2])!==''&&strpos($m[2],'document.write')===false&&strpos($m[2],'currentScript')===false){
			// Written by hand, because the HTML API removes data: addresses.
			return '<script defer src="data:text/javascript;charset=utf-8;base64,'.base64_encode($m[2]).'"'.substr($m[1],7).'</script>';}
		return $t;}

	/** Scripts that look at their own address would break if they were served from another folder. */
	private static function movable($c){return !preg_match('/currentScript|getElementsByTagName\(\s*["\']script["\']\s*\)|querySelector(?:All)?\(\s*["\']script|document\.scripts|\bimport\s*[({*"\']|\bimport\s+\w|\bexport\s|importScripts|import\.meta/',$c);}

	private function img($t){
		$p=new WP_HTML_Tag_Processor($t);
		if(!$p->next_tag())return $t;
		$this->imgs++;
		$cls=(string)$p->get_attribute('class');
		$src=(string)$p->get_attribute('src');
		$w=$p->get_attribute('width');$h=$p->get_attribute('height');
		if($this->on('dimensions')&&$w===null&&$h===null&&$src!==''&&!preg_match('/\bstyle\s*=\s*["\'](?:[^"\']*[;\s])?(?:width|height)\s*:/i',$t)&&($path=$this->path($src,'jpe?g|png|gif|webp|avif'))&&($s=@getimagesize($path))&&$s[0]&&$s[1]){
			$p->set_attribute('width',(string)$s[0]);
			$p->set_attribute('height',(string)$s[1]);
			$w=$s[0];
			if($this->stats!==null)$this->stats['dims']++;}
		$manual=preg_match('/skip-lazy|no-lazy|lazyload/i',$t);
		$high=strtolower((string)$p->get_attribute('fetchpriority'))==='high';
		if($high)$this->hero=true;
		$first=!$this->hero&&!$manual&&$this->imgs<=6&&($w===null||(int)$w>=300)&&!preg_match('/logo|icon|avatar|emoji/i',$cls.' '.$src)&&strpos($src,'data:')!==0;
		if($first&&$this->on('lcp')){
			$this->hero=true;
			$p->set_attribute('fetchpriority','high');
			$p->remove_attribute('loading');
			if($this->stats!==null)$this->stats['lcp']=$src;
			return $p->get_updated_html();}
		if($this->on('lazy')&&!$manual&&!$high&&!$first&&$this->imgs>3&&$p->get_attribute('loading')===null){
			$p->set_attribute('loading','lazy');
			if($p->get_attribute('decoding')===null)$p->set_attribute('decoding','async');
			if($this->stats!==null)$this->stats['lazy']++;}
		return $p->get_updated_html();}

	private function iframe($t){
		// The HTML API only reads an iframe that is closed.
		$p=new WP_HTML_Tag_Processor($t.'</iframe>');
		if(!$p->next_tag())return $t;
		$src=(string)$p->get_attribute('src');
		if($this->on('youtube')&&preg_match('#^(?:https?:)?//(?:www\.)?youtube(?:-nocookie)?\.com/embed/([\w-]{11})(?:\?(.*))?$#',$src,$m)&&$p->get_attribute('srcdoc')===null&&!preg_match('/autoplay=1|enablejsapi=1|list=/',$m[2]??'')){
			$play=esc_url(preg_replace('#^//#','https://',$src).(strpos($src,'?')===false?'?':'&').'autoplay=1');
			$title=esc_attr((string)$p->get_attribute('title')?:__('Play video','velocity'));
			$p->set_attribute('srcdoc','<style>*{margin:0}a{position:fixed;inset:0;display:block;background:#000}img{width:100%;height:100%;object-fit:cover}b{position:absolute;top:50%;left:50%;width:68px;height:48px;margin:-24px 0 0 -34px;border-radius:12px;background:#f00}b:after{content:"";position:absolute;top:14px;left:27px;border:solid transparent;border-width:10px 0 10px 17px;border-left-color:#fff}</style><a href="'.$play.'" aria-label="'.$title.'"><img src="https://i.ytimg.com/vi/'.$m[1].'/hqdefault.jpg" alt=""><b></b></a>');
			if($p->get_attribute('referrerpolicy')===null)$p->set_attribute('referrerpolicy','strict-origin-when-cross-origin');
			if($this->stats!==null)$this->stats['youtube']++;}
		if($this->on('lazy')&&$p->get_attribute('loading')===null&&$src!==''&&strpos($src,'about:')!==0){
			$p->set_attribute('loading','lazy');
			if($this->stats!==null)$this->stats['iframes']++;}
		return substr($p->get_updated_html(),0,-9);}

	/** Dry run for the analyzer. Uses the same code as a real page, so the numbers are not guesses. */
	public function stats($html){
		$gz=function($s){return strlen(gzencode($s,6));};
		$s=['html'=>$gz($html),'css'=>['files'=>0,'now'=>0,'min'=>0,'used'=>0,'outside'=>0],'js'=>['files'=>0,'now'=>0,'min'=>0,'blocking'=>0,'blockingBytes'=>0,'fixed'=>0,'outside'=>0],'third'=>[],'fonts'=>0,'emoji'=>strpos($html,'_wpemojiSettings')!==false,'migrate'=>0,'images'=>substr_count(strtolower($html),'<img'),'ms'=>0];
		$clean=preg_replace('#<!--.*?-->|<noscript\b.*?</noscript>#is','',$html)??$html;
		preg_match_all('#<link\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>#i',$clean,$m);
		foreach($m[0] as $t){
			$p=new WP_HTML_Tag_Processor($t);
			if(!$p->next_tag()||strtolower((string)$p->get_attribute('rel'))!=='stylesheet')continue;
			$h=(string)$p->get_attribute('href');
			if(strpos($h,'//fonts.googleapis.com')!==false){$s['fonts']++;continue;}
			$f=$this->path($h,'css');
			if(!$f){$s['css']['outside']++;continue;}
			$c=(string)file_get_contents($f);
			$s['css']['files']++;$n=$gz($c);$s['css']['now']+=$n;
			$s['css']['min']+=substr($f,-8)==='.min.css'?$n:min($n,$gz(velocity_minify_css($c)??$c));}
		$head=stripos($clean,'</head>')?:0;$at=0;
		preg_match_all('#<script\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>.*?</script\s*>#is',$clean,$m,PREG_OFFSET_CAPTURE);
		foreach($m[0] as $x){
			list($t,$at)=$x;
			$p=new WP_HTML_Tag_Processor($t);
			if(!$p->next_tag())continue;
			$type=strtolower((string)$p->get_attribute('type'));
			if($type!==''&&strpos($type,'javascript')===false)continue;
			if($n=$this->third($t))$s['third'][$n]=1;
			$src=(string)$p->get_attribute('src');
			if($src==='')continue;
			$block=$p->get_attribute('async')===null&&$p->get_attribute('defer')===null&&$at<$head;
			if($block)$s['js']['blocking']++;
			$f=$this->path($src,'js');
			if(!$f){$s['js']['outside']++;continue;}
			$c=(string)file_get_contents($f);$n=$gz($c);
			$s['js']['files']++;$s['js']['now']+=$n;
			if($block)$s['js']['blockingBytes']+=$n;
			if(strpos($f,'jquery-migrate')!==false)$s['migrate']=$n;
			if(preg_match('/[.-]min\.js$/',$f))$s['js']['min']+=$n;
			elseif(!self::movable($c)){$s['js']['fixed']++;$s['js']['min']+=$n;}
			else $s['js']['min']+=min($n,$gz(velocity_minify_js($c)??$c));}
		$s['third']=array_keys($s['third']);
		$this->stats=['dims'=>0,'lazy'=>0,'iframes'=>0,'youtube'=>0,'lcp'=>'','used'=>''];
		$this->on=['unused_css'=>1,'lazy'=>1,'lcp'=>1,'dimensions'=>1,'youtube'=>1];
		$t=microtime(true);
		$this->run($html);
		$s['ms']=round((microtime(true)-$t)*1000);
		$s['css']['used']=$this->stats['used']===''?0:$gz($this->stats['used']);
		unset($this->stats['used']);
		$s['cache']=velocity_cache_check();
		return $s+$this->stats;}}
