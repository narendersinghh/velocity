<?php
/** Optimizes a finished page in one pass. Only loaded when a page is built, never for a cached page. */
defined('ABSPATH')||exit;
require_once VELOCITY_DIR.'inc/minify.php';

class Velocity_Optimizer{
	private $on;private $skip;private $opt=[];private $keep=[];private $dir;private $url;private $roots;private $imgs=0;private $hero=false;private $deferred=false;private $delayed=false;private $css=[];private $js=[];private $inline='';private $fonts=[];private $stats=null;private $base;
	/** Third-party tools that visitors do not need in the first seconds. */
	const THIRD=['googletagmanager.com'=>'Google Tag Manager','google-analytics.com'=>'Google Analytics','connect.facebook.net'=>'Meta Pixel','fbq('=>'Meta Pixel','static.hotjar.com'=>'Hotjar','hj('=>'Hotjar','clarity.ms'=>'Microsoft Clarity','analytics.tiktok.com'=>'TikTok Pixel','ttq.'=>'TikTok Pixel','snap.licdn.com'=>'LinkedIn Insight','_linkedin_partner_id'=>'LinkedIn Insight','sc-static.net'=>'Snapchat Pixel','pintrk('=>'Pinterest','s.pinimg.com'=>'Pinterest','static.ads-twitter.com'=>'X Pixel','platform.twitter.com'=>'X embeds','bat.bing.com'=>'Microsoft Ads','googlesyndication.com'=>'Google Ads','adsbygoogle'=>'Google Ads','googleadservices.com'=>'Google Ads','widget.intercom.io'=>'Intercom','Intercom('=>'Intercom','embed.tawk.to'=>'Tawk.to','Tawk_API'=>'Tawk.to','client.crisp.chat'=>'Crisp','$crisp'=>'Crisp','js.driftt.com'=>'Drift','js.hs-scripts.com'=>'HubSpot','js.hs-analytics.net'=>'HubSpot','static.zdassets.com'=>'Zendesk','cdn.livechatinc.com'=>'LiveChat','code.tidio.co'=>'Tidio','static.klaviyo.com'=>'Klaviyo','mc.yandex.ru'=>'Yandex Metrica','cdn.segment.com'=>'Segment','fullstory.com'=>'FullStory','cdn.mouseflow.com'=>'Mouseflow','cdn.onesignal.com'=>'OneSignal','disqus.com/embed'=>'Disqus','static.addtoany.com'=>'AddToAny','platform-api.sharethis.com'=>'ShareThis','salesiq.zoho'=>'Zoho SalesIQ','$zoho'=>'Zoho SalesIQ','wati.io'=>'WATI'];

	public function __construct($on){
		$this->on=$on;
		$this->skip=apply_filters('velocity_skip_files',velocity_lines(velocity_settings()['skip_files']));
		foreach(VELOCITY_OPT as $f=>$x){
			$o=velocity_opt($f);
			foreach(['skip','keep','add','pick'] as $k)if(isset($o[$k]))$o[$k]=velocity_lines($o[$k]);
			$this->opt[$f]=$o;}
		$this->keep=$this->opt['unused_css']['keep'];
		// The health check tries an exclusion before it suggests one.
		if(velocity_scanning()&&!empty($_GET['velocity_fix'])&&is_string($_GET['velocity_fix'])){$x=velocity_lines(wp_unslash($_GET['velocity_fix']));$this->skip=array_merge($this->skip,$x);$this->keep=array_merge($this->keep,$x);}
		$this->dir=VELOCITY_CACHE.'/min';
		$this->url=content_url('cache/velocity/min');
		$this->base=preg_replace('#^https?:#','',home_url('/'));
		foreach([[content_url('/'),WP_CONTENT_DIR.'/'],[includes_url('/'),ABSPATH.WPINC.'/'],[site_url('/'),ABSPATH]] as $r)$this->roots[preg_replace('#^https?:#','',$r[0])]=$r[1];
		foreach(headers_list() as $h)if(preg_match('/^content-security-policy:.*(?:script|default)-src(?![^;]*data:)/i',$h))unset($this->on['defer_js']);}

	private function on($f){return !empty($this->on[$f]);}

	private static function has($tag,$list){
		foreach($list as $s)if(stripos($tag,$s)!==false)return true;
		return false;}

	/** Left alone for every feature, or only for the one that is named. */
	private function skipped($tag,$f=''){return self::has($tag,$f===''?$this->skip:$this->opt[$f]['skip']);}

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
		// An empty file means it did not work, so the same file is not tried again for every page.
		if(is_file($f))return filesize($f)?$f:null;
		$d=(string)$make((string)file_get_contents($path));
		return wp_mkdir_p($this->dir)&&velocity_write($f,$d)&&$d!==''?$f:null;}

	public function run($html){
		if($this->on('youtube'))$html=$this->videos($html);
		$tag='(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>';
		$out=preg_replace_callback('#<!--.*?-->|<(script|style|noscript|textarea|template|svg|xmp)\b'.$tag.'.*?</\1\s*>|<(?:link|img|iframe)\b'.$tag.'#is',[$this,'tag'],$html);
		if($out===null)return $html;
		if($this->css)$out=$this->used_css($html,$out);
		$foot='';
		if($this->delayed||($this->css&&$this->opt['unused_css']['full']!=='never'))$foot='<script id="velocity-js" data-wait="'.(int)$this->opt['delay_js']['wait'].'"'.($this->opt['unused_css']['full']==='load'?' data-full':'').'>'.file_get_contents(VELOCITY_DIR.'assets/delay.min.js').'</script>';
		if($foot!==''&&($at=strripos($out,'</body>'))!==false)$out=substr_replace($out,$foot,$at,0);elseif($foot!=='')$out.=$foot;
		if($this->fonts){
			require_once VELOCITY_DIR.'inc/fonts.php';
			velocity_fonts_queue($this->fonts);}
		return $out;}

	public function tag($m){
		$t=$m[0];
		switch(strtolower($m[1]??'')){
			case 'script':return $this->script($t);
			case 'style':return $this->on('minify_css')&&$this->opt['minify_css']['inline']&&!$this->skipped($t)&&!$this->skipped($t,'minify_css')?preg_replace_callback('#^(<style\b[^>]*>)(.*)(</style\s*>)$#is',function($x){return $x[1].(velocity_minify_css($x[2])??$x[2]).$x[3];},$t)??$t:$t;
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
		if($this->on('unused_css')&&!$this->skipped($t,'unused_css')){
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
		if($this->on('minify_css')&&!$this->skipped($t,'minify_css')&&substr($path,-8)!=='.min.css'){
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
		$c=new Velocity_Css(velocity_page_tokens($html),$words+$w[0],$prefix+$w[1],$this->keep);
		$full=$this->opt['unused_css']['full']!=='never';
		$text=$html;
		foreach($this->css as $i=>$x){$this->css[$i]['tree']=$c->filter($x['tree']);$text.=Velocity_Css::text($this->css[$i]['tree']);}
		$r=[];
		foreach($this->css as $i=>$x){
			$css=Velocity_Css::write($x['tree'],$text);
			// The full file follows later, in the same place, as a safety net.
			$r["\x02velocity-css-$i\x03"]='<style'.($x['id']!==''?' id="'.esc_attr($x['id']).'"':'').($x['media']!==''&&$x['media']!=='all'?' media="'.esc_attr($x['media']).'"':'').($full?' data-velocity-css="'.esc_url($x['href']).'"':'').'>'.$css.'</style>';
			if($this->stats!==null)$this->stats['used']=($this->stats['used']??'').$css;}
		return strtr($out,$r);}

	/** Names the third-party tool behind a script, or returns an empty string. */
	private function third($t){
		if(strpos($t,'document.write')!==false)return '';
		$src=preg_match('/^<script\b[^>]*\ssrc\s*=/i',$t);
		foreach($this->opt['delay_js']['add'] as $x)if(stripos($t,$x)!==false)return $x;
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
		if($this->on('delay_js')&&!$this->skipped($t,'delay_js')&&$this->third($t)!==''){
			$this->delayed=true;
			$p->set_attribute('type','text/velocity');
			if($src!==''){$p->set_attribute('data-src',$src);$p->remove_attribute('src');}
			return str_replace('</script>','',$p->get_updated_html()).$m[2].'</script>';}
		$async=$p->get_attribute('async')!==null;
		$defer=$p->get_attribute('defer')!==null;
		$edit=false;
		$wait=$this->on('defer_js')&&!$this->skipped($t,'defer_js')&&!($this->opt['defer_js']['jquery']&&$src!==''&&preg_match('#/jquery(?:-migrate)?(?:[.-][\d.]+)?(?:\.min|\.slim)*\.js#i',$src));
		if($src!==''){
			$path=$this->path($src,'js');
			if($path){
				$this->js[]=$path;
				if($this->on('minify_js')&&!$this->skipped($t,'minify_js')&&!preg_match('/[.-]min\.js$/',$path)){
					$f=$this->cached($path,'js','m',function($c){return self::movable($c)?velocity_minify_js($c):null;});
					if($f){
						$p->set_attribute('src',$this->url.'/'.basename($f));
						// Lets the health check name the real file behind an error.
						if(velocity_scanning())$p->set_attribute('data-velocity-from',$src);
						$edit=true;}}}
			if($wait&&!$async&&!$defer){$p->set_attribute('defer',true);$edit=true;}
			if($wait&&!$async)$this->deferred=true;
			return $edit?$p->get_updated_html():$t;}
		$this->inline.=$m[2]."\n";
		// Inline code after a deferred file must wait its turn too, so the original order is kept exactly.
		if($wait&&$this->deferred&&trim($m[2])!==''&&strpos($m[2],'document.write')===false&&strpos($m[2],'currentScript')===false){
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
		if($this->on('dimensions')&&!$this->skipped($t,'dimensions')&&$w===null&&$h===null&&$src!==''&&!preg_match('/\bstyle\s*=\s*["\'](?:[^"\']*[;\s])?(?:width|height)\s*:/i',$t)&&($path=$this->path($src,'jpe?g|png|gif|webp|avif'))&&($s=@getimagesize($path))&&$s[0]&&$s[1]){
			$p->set_attribute('width',(string)$s[0]);
			$p->set_attribute('height',(string)$s[1]);
			$w=$s[0];
			if($this->stats!==null)$this->stats['dims']++;}
		$manual=preg_match('/skip-lazy|no-lazy|lazyload/i',$t);
		$high=strtolower((string)$p->get_attribute('fetchpriority'))==='high';
		if($high)$this->hero=true;
		$o=$this->opt['lcp'];
		if($o['pick'])$first=!$this->hero&&self::has($t,$o['pick']);
		else $first=!$this->hero&&!$manual&&$this->imgs<=6&&($w===null||(int)$w>=$o['min'])&&!self::has($t,$o['skip'])&&!preg_match('/logo|icon|avatar|emoji/i',$cls.' '.$src)&&strpos($src,'data:')!==0;
		if($first&&$this->on('lcp')){
			$this->hero=true;
			$p->set_attribute('fetchpriority','high');
			$p->remove_attribute('loading');
			if($this->stats!==null)$this->stats['lcp']=$src;
			return $p->get_updated_html();}
		if($this->on('lazy')&&!$manual&&!$high&&!$first&&$this->imgs>$this->opt['lazy']['first']&&!$this->skipped($t,'lazy')&&$p->get_attribute('loading')===null){
			$p->set_attribute('loading','lazy');
			if($p->get_attribute('decoding')===null)$p->set_attribute('decoding','async');
			if($this->stats!==null)$this->stats['lazy']++;}
		return $p->get_updated_html();}

	/** Permissions name YouTube, because a plain list would only apply to the thumbnail page. */
	const ALLOW='accelerometer https://www.youtube.com https://www.youtube-nocookie.com; autoplay https://www.youtube.com https://www.youtube-nocookie.com; clipboard-write https://www.youtube.com https://www.youtube-nocookie.com; encrypted-media https://www.youtube.com https://www.youtube-nocookie.com; fullscreen https://www.youtube.com https://www.youtube-nocookie.com; gyroscope https://www.youtube.com https://www.youtube-nocookie.com; picture-in-picture https://www.youtube.com https://www.youtube-nocookie.com; web-share https://www.youtube.com https://www.youtube-nocookie.com';

	/** Video id in any kind of YouTube address, or an empty string. Channels and bare playlists have no thumbnail. */
	private static function youtube_id($u){return preg_match('~^(?:https?:)?(?://)?(?:www\.|m\.)?(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:(?:watch)?\?(?:.*&)?vi?=|(?:embed|v|vi|shorts|live)/))([\w-]{11})(?![\w-])~i',trim((string)$u),$m)&&!in_array($m[1],['videoseries','live_stream'],true)?$m[1]:'';}

	/** The small page shown until the click: thumbnail, play button and a link that opens the player in the same frame. */
	private function poster($id,$url,$title,$img=''){
		if($this->stats!==null)$this->stats['youtube']++;
		$play=esc_url(preg_replace('#^(?:https?:)?//#','https://',$url).(strpos($url,'?')===false?'?':'&').'autoplay=1');
		$thumb='https://i.ytimg.com/vi/'.$id.'/';
		// Large players switch to the sharp thumbnail. YouTube sends a 120 pixel image when it has none.
		$big=$img===''&&$this->opt['youtube']['sharp']?' onload="if(innerWidth>480&&!this.b){var t=this,i=t.b=new Image;i.onload=function(){if(i.naturalWidth>120)t.src=i.src};i.src=\''.$thumb.'maxresdefault.jpg\'}"':'';
		return '<!doctype html><style>*{margin:0}a{position:fixed;inset:0;display:block;background:#000}img{width:100%;height:100%;object-fit:cover}b{position:absolute;top:50%;left:50%;width:68px;height:48px;margin:-24px 0 0 -34px;border-radius:12px;background:#212121cc}a:hover b,a:focus b{background:#f00}b:after{content:"";position:absolute;top:14px;left:27px;border:solid transparent;border-width:10px 0 10px 17px;border-left-color:#fff}</style><a href="'.$play.'" referrerpolicy="strict-origin-when-cross-origin" aria-label="'.esc_attr($title!==''?$title:__('Play video','velocity')).'"><img src="'.esc_url($img!==''?$img:$thumb.'hqdefault.jpg').'" alt=""'.$big.'><b></b></a>';}

	private function player($id,$args,$style,$title='',$img='',$host='www.youtube.com'){
		if($this->opt['youtube']['nocookie'])$host='www.youtube-nocookie.com';
		$args=array_filter($args,function($v){return $v!==null&&$v!=='';});
		$u='https://'.$host.'/embed/'.$id.'?'.http_build_query($args+['playsinline'=>1],'','&');
		return '<iframe src="'.esc_url($u).'" srcdoc="'.htmlspecialchars($this->poster($id,$u,$title,$img),ENT_QUOTES).'" title="'.esc_attr($title!==''?$title:__('YouTube video','velocity')).'" allow="'.self::ALLOW.'" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" style="'.$style.'"></iframe>';}

	/** Videos that page builders create with JavaScript. Their empty box gets the thumbnail, and their script is told to skip it. */
	private function videos($html){
		if(strpos($html,'video/youtube')!==false)$html=preg_replace_callback('#<video\b((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>(?:(?!</video).)*+</video>#is',function($m){
			if(strpos($m[0],'video/youtube')===false||$this->skipped($m[0])||$this->skipped($m[0],'youtube')||!preg_match('/\ssrc\s*=\s*["\']([^"\']*youtu[^"\']*)/i',$m[0],$s)||!($id=self::youtube_id(html_entity_decode($s[1]))))return $m[0];
			$p=new WP_HTML_Tag_Processor($m[0]);
			if(!$p->next_tag()||$p->get_attribute('autoplay')!==null)return $m[0];
			$w=(int)$p->get_attribute('width')?:16;$h=(int)$p->get_attribute('height')?:9;
			return $this->player($id,['loop'=>$p->get_attribute('loop')!==null?1:null,'playlist'=>$p->get_attribute('loop')!==null?$id:null],"display:block;width:100%;height:auto;aspect-ratio:$w/$h;border:0",'',(string)$p->get_attribute('poster'));},$html)??$html;
		if(!preg_match_all('/youtube_url|data-e-type="e-youtube"/',$html,$all,PREG_OFFSET_CAPTURE))return $html;
		// From the last one to the first, so earlier positions stay correct.
		foreach(array_reverse($all[0]) as $x){
			$at=strrpos(substr($html,0,$x[1]),'<div');
			if($at===false||!preg_match('#\G<div\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>#i',$html,$m,0,$at))continue;
			$tag=$m[0];$end=$at+strlen($tag);
			if($end<$x[1]||$this->skipped($tag)||$this->skipped($tag,'youtube'))continue;
			$p=new WP_HTML_Tag_Processor($tag);
			$p->next_tag();
			$s=json_decode((string)$p->get_attribute('data-settings'),true);
			if(!is_array($s)||!empty($s['autoplay']))continue;
			$args=['controls'=>empty($s['controls'])?0:null,'start'=>$s['start']??null,'end'=>$s['end']??null,'mute'=>empty($s['mute'])?null:1,'cc_load_policy'=>empty($s['cc_load_policy'])?null:1];
			if($x[0]==='youtube_url'){
				$box='<div class="elementor-video"></div>';
				$pos=strpos($html,$box,$end);
				$next=strpos($html,'data-settings=',$end);
				$id=self::youtube_id($s['youtube_url']??'');
				// A cover image chosen by the author already waits for a click.
				if(($s['video_type']??'')!=='youtube'||!$id||$pos===false||($next!==false&&$next<$pos)||(!empty($s['show_image_overlay'])&&!empty($s['image_overlay']['url'])))continue;
				$args['rel']=empty($s['rel'])?0:1;
				$host=empty($s['yt_privacy'])?'www.youtube.com':'www.youtube-nocookie.com';
				$s['video_type']='velocity';}
			else{
				$id=self::youtube_id($s['source']??'');
				if(!$id||substr($html,$end,6)!=='</div>')continue;
				$box='';$pos=$end;
				$args['rel']=empty($s['rel'])?1:0;
				$host=empty($s['privacy'])?'www.youtube.com':'www.youtube-nocookie.com';
				$s['source']='';}
			if(!empty($s['loop']))$args+=['loop'=>1,'playlist'=>$id];
			$html=substr_replace($html,$this->player($id,$args,'display:block;width:100%;height:100%;border:0','','',$host),$pos,strlen($box));
			$p->set_attribute('data-settings',wp_json_encode($s));
			$html=substr_replace($html,$p->get_updated_html(),$at,strlen($tag));}
		return $html;}

	private function iframe($t){
		// The HTML API only reads an iframe that is closed.
		$p=new WP_HTML_Tag_Processor($t.'</iframe>');
		if(!$p->next_tag())return $t;
		$src=(string)$p->get_attribute('src');
		// Lazy-load plugins keep the real address in data-src.
		$real=$src===''||strpos($src,'about:')===0||strpos($src,'data:')===0?(string)($p->get_attribute('data-src')??$p->get_attribute('data-lazy-src')):$src;
		if($this->on('youtube')&&!$this->skipped($t,'youtube')&&$p->get_attribute('srcdoc')===null&&($id=self::youtube_id($real))&&strpos($real,'/embed/')&&!preg_match('/[?&;]autoplay=1/',$real)){
			if($this->opt['youtube']['nocookie']&&stripos($real,'nocookie')===false){
				$real=preg_replace('#//(?:www\.)?youtube\.com/#i','//www.youtube-nocookie.com/',$real);
				if($src!=='')$p->set_attribute('src',$src=$real);}
			$p->set_attribute('srcdoc',$this->poster($id,$real,(string)$p->get_attribute('title')));
			$p->set_attribute('allow',self::ALLOW);
			if($p->get_attribute('referrerpolicy')===null)$p->set_attribute('referrerpolicy','strict-origin-when-cross-origin');}
		if($this->on('lazy')&&$this->opt['lazy']['iframes']&&!$this->skipped($t,'lazy')&&$p->get_attribute('loading')===null&&$src!==''&&strpos($src,'about:')!==0){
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
