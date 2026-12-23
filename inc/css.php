<?php
/**
 * Removes CSS a page cannot use.
 * A rule is kept when every class, id and tag in its selector exists in the page, or when its
 * class names appear in one of the page's scripts (menus, popups, sliders). Anything uncertain is kept.
 */
defined('ABSPATH')||defined('VELOCITY_CLI')||exit;

/** Turns CSS into a small tree. Nodes: r = rule, g = group, f = font, k = keyframes, x = always keep. */
function velocity_css_parse($css){
	if(!preg_match_all('~"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'|url\(\s*+[^"\')][^)]*+\)|/\*.*?\*/|\\\\.|[{};]~s',$css,$m,PREG_OFFSET_CAPTURE))return [['x',$css]];
	$root=[];$stack=[&$root];$pre=[];$start=0;$deep=0;$open=0;
	foreach($m[0] as $t){
		list($c,$at)=$t;
		if($deep){
			// Inside a block that is handled as one piece.
			if($c==='{')$deep++;
			elseif($c==='}'&&--$deep===0){
				$sel=trim(substr($css,$start,$open-$start));
				$stack[count($stack)-1][]=velocity_css_node($sel,substr($css,$open,$at+1-$open));
				$start=$at+1;}
			continue;}
		if($c===';'){
			$x=trim(substr($css,$start,$at-$start));
			if($x!=='')$stack[count($stack)-1][]=['x',$x.';'];
			$start=$at+1;}
		elseif($c==='{'){
			$p=trim(preg_replace('~/\*.*?\*/~s','',substr($css,$start,$at-$start)));
			if(preg_match('/^@(?:media|supports|layer|container|scope|-moz-document)\b/i',$p)){
				$node=['g',$p,[]];
				$stack[count($stack)-1][]=&$node;
				$stack[]=&$node[2];
				unset($node);
				$start=$at+1;}
			else{$deep=1;$open=$at;}}
		elseif($c==='}'){
			if(count($stack)<2)return null;
			array_pop($stack);
			$start=$at+1;}}
	if($deep||count($stack)>1)return null;
	$x=trim(substr($css,$start));
	if($x!=='')$root[]=['x',$x];
	return $root;}

function velocity_css_node($sel,$body){
	$sel=trim(preg_replace('~/\*(?!!).*?\*/~s','',$sel));
	if($sel!==''&&$sel[0]==='@'){
		if(preg_match('/^@font-face/i',$sel)&&preg_match('/font-family\s*:\s*["\']?([^;"\'}]+)/i',$body,$m))return ['f',strtolower(trim($m[1])),$sel.$body];
		if(preg_match('/^@(?:-\w+-)?keyframes\s+["\']?([\w-]+)/i',$sel,$m))return ['k',$m[1],$sel.$body];
		return ['x',$sel.$body];}
	return ['r',$sel.$body,velocity_css_needs($sel)];}

/** What must exist in the page for each selector of a list. Null means the rule is always kept. */
function velocity_css_needs($sel){
	$s=preg_replace('~\[(?:[^\]"\']|"[^"]*"|\'[^\']*\')*\]~','',$sel);
	do{$s=preg_replace('~:[\w-]+\((?:[^()\\\\]|\\\\.)*\)~','',$s,-1,$n);}while($n);
	if($s===null||strpos($s,'(')!==false||strpos($s,'&')!==false)return null;
	$all=[];
	foreach(preg_split('~(?<!\\\\),~',$s) as $one){
		$one=preg_replace('~(?<!\\\\)::?[\w-]+~','',$one);
		$need=[];
		if(preg_match_all('~([.#])((?:\\\\[0-9a-f]{1,6}\s?|\\\\.|[\w-]|[^\x00-\x7f])+)~i',$one,$m,PREG_SET_ORDER))foreach($m as $x)$need[]=$x[1].velocity_css_unescape($x[2]);
		$rest=preg_replace('~[.#](?:\\\\[0-9a-f]{1,6}\s?|\\\\.|[\w-]|[^\x00-\x7f])+~i','',$one);
		if(preg_match_all('~[a-z][\w-]*~i',$rest,$m))foreach($m[0] as $x)$need[]=strtolower($x);
		if(!$need)return null;
		$all[]=array_values(array_unique($need));}
	return $all;}

function velocity_css_unescape($s){
	return preg_replace_callback('~\\\\(?:([0-9a-f]{1,6})\s?|(.))~is',function($m){return isset($m[2])?$m[2]:html_entity_decode('&#x'.$m[1].';',ENT_QUOTES,'UTF-8');},$s);}

/** Every class, id and tag in the page. */
function velocity_page_tokens($html){
	$t=array_fill_keys(['html','body','a','button','div','span','ul','ol','li','p','img','svg','path','g','use','input','label','iframe','video','canvas','figure','i','b','em','strong'],1);
	if(preg_match_all('~<([a-z][\w-]*)~i',$html,$m))foreach(array_unique($m[1]) as $x)$t[strtolower($x)]=1;
	if(preg_match_all('~\sclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))~i',$html,$m,PREG_SET_ORDER))foreach($m as $x)foreach(preg_split('/\s+/',html_entity_decode(end($x),ENT_QUOTES),-1,PREG_SPLIT_NO_EMPTY) as $c)$t['.'.$c]=1;
	if(preg_match_all('~\sid\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))~i',$html,$m,PREG_SET_ORDER))foreach($m as $x)$t['#'.html_entity_decode(end($x),ENT_QUOTES)]=1;
	return $t;}

/** Words in a script that could be class names, plus prefixes such as "is-" that scripts build names from. */
function velocity_js_words($js){
	preg_match_all('~[A-Za-z_][\w-]*~',$js,$m);
	$w=$p=[];
	foreach(array_unique($m[0]) as $x){
		$n=strlen($x);
		if($n<2)continue;
		if(($x[$n-1]==='-'||$x[$n-1]==='_')&&$n>2&&$x[0]!=='_')$p[$x]=1;
		else $w[$x]=1;}
	return [$w,$p];}

class Velocity_Css{
	private $page;private $words;private $prefix;private $keep;private $memo=[];
	public function __construct($page,$words,$prefix,$keep=[]){
		$this->keep=$keep;
		$this->page=$page;$this->words=$words;
		$this->prefix=$prefix?'~^(?:'.implode('|',array_map(function($p){return preg_quote($p,'~');},array_keys($prefix))).')~':'';}
	private function has($t){
		if(isset($this->memo[$t]))return $this->memo[$t];
		$r=isset($this->page[$t]);
		if(!$r&&($t[0]==='.'||$t[0]==='#')){
			$n=substr($t,1);
			$r=isset($this->words[$n])||($this->prefix!==''&&preg_match($this->prefix,$n));}
		return $this->memo[$t]=(bool)$r;}
	/** Parts of selectors the owner wants to keep. */
	private function kept($css){
		foreach($this->keep as $k)if(strpos(strtok($css,'{'),$k)!==false)return true;
		return false;}
	private function used($needs){
		if($needs===null)return true;
		foreach($needs as $n){
			$ok=true;
			foreach($n as $t)if(!$this->has($t)){$ok=false;break;}
			if($ok)return true;}
		return false;}
	/** First pass: drops unused rules. */
	public function filter($tree){
		$o=[];
		foreach($tree as $n){
			if($n[0]==='r'){if($this->used($n[2])||($this->keep&&$this->kept($n[1])))$o[]=['x',$n[1]];}
			elseif($n[0]==='g'){$k=$this->filter($n[2]);if($k)$o[]=['g',$n[1],$k];}
			else $o[]=$n;}
		return $o;}
	/** Second pass: writes CSS, keeping only fonts and animations that something still refers to. */
	public static function write($tree,$text){
		$o='';
		foreach($tree as $n){
			if($n[0]==='x')$o.=$n[1];
			elseif($n[0]==='g'){$k=self::write($n[2],$text);if($k!=='')$o.=$n[1].'{'.$k.'}';}
			elseif(stripos($text,$n[1])!==false)$o.=$n[2];}
		return $o;}
	/** Text of all kept rules, without fonts and animations. */
	public static function text($tree){
		$o='';
		foreach($tree as $n)if($n[0]==='x')$o.=$n[1];elseif($n[0]==='g')$o.=self::text($n[2]);
		return $o;}}
