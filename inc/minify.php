<?php
/**
 * CSS and JavaScript minifiers.
 * Both only remove comments and whitespace. Names and logic are never changed, and when a
 * file cannot be read with certainty the original is kept.
 */
defined('ABSPATH')||defined('VELOCITY_CLI')||exit;

function velocity_minify_css($css){
	$keep=[];
	$css=preg_replace_callback('~("(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'|url\(\s*+[^"\'\s)][^)]*+\)|/\*!.*?\*/)|/\*.*?\*/~s',function($m)use(&$keep){
		if(empty($m[1]))return ' ';
		$keep[]=$m[1];
		return "\x01".(count($keep)-1)."\x02";},$css);
	if($css===null)return null;
	$css=preg_replace('/\s+/',' ',$css);
	$css=preg_replace('/ ?([{};,]) ?/','$1',$css);
	// A space after a colon only appears in declarations and media conditions, never in selectors.
	$css=preg_replace('/(?<=[\w)-]): (?=\S)/',':',$css);
	$css=str_replace(';}','}',$css);
	// An empty custom property needs its space in older browsers.
	$css=preg_replace('/(--[\w-]+:)(?=[;}])/','$1 ',$css);
	$css=preg_replace_callback('/\x01(\d+)\x02/',function($m)use($keep){return $keep[$m[1]];},$css);
	return $css===null?null:trim($css);}

/** Makes relative paths absolute, so CSS keeps working when it is moved. */
function velocity_rebase_css($css,$url){
	$dir=preg_replace('#[^/]*$#','',strtok($url,'?#'));
	$abs=function($u)use($dir){
		$u=trim($u);
		if($u===''||preg_match('~^(?:[a-z][a-z0-9+.-]*:|/|#|%23)~i',$u))return $u;
		$u=$dir.$u;
		$u=str_replace('/./','/',$u);
		while(preg_match('~/(?!\.\./)[^/]+/\.\./~',$u)&&($n=preg_replace('~(?<=[^:/])/(?!\.\./)[^/]+/\.\./~','/',$u,1))!==$u)$u=$n;
		return $u;};
	return preg_replace_callback('~/\*.*?\*/|url\(\s*(["\']?)(.*?)\1\s*\)|(@import\s+)(["\'])(.*?)\4~is',function($m)use($abs){
		if($m[0][0]==='/')return $m[0];
		if(!empty($m[3]))return $m[3].'"'.$abs($m[5]).'"';
		if(stripos(ltrim($m[2]),'data:')===0)return $m[0];
		return 'url('.$m[1].$abs($m[2]).$m[1].')';},$css);}

function velocity_minify_js($js){
	$js=str_replace(["\r\n","\r"],"\n",$js);
	$len=strlen($js);$i=0;$out='';$prev='';$last='';$nl=false;$sp=false;$stack=[];
	$word='/^(?:return|typeof|case|do|else|in|instanceof|new|void|delete|throw|yield|await|of)$/';
	while($i<$len){
		$c=$js[$i];
		if($c===' '||$c==="\t"||$c==="\v"||$c==="\f"){$i+=strspn($js," \t\v\f",$i);$sp=true;continue;}
		if($c==="\n"){$nl=true;$i++;continue;}
		$tok='';$type='p';
		if($c==='/'&&$i+1<$len){
			$d=$js[$i+1];
			if($d==='/'){$e=strpos($js,"\n",$i);$i=$e===false?$len:$e;$nl=true;continue;}
			if($d==='*'){
				$e=strpos($js,'*/',$i+2);
				if($e===false)return null;
				$cm=substr($js,$i,$e+2-$i);
				$i=$e+2;
				if($cm[2]==='!'||strpos($cm,'@license')!==false||strpos($cm,'@preserve')!==false){$out.=($out===''||substr($out,-1)==="\n"?'':"\n").$cm."\n";$nl=false;$sp=false;}
				elseif(strpos($cm,"\n")!==false)$nl=true;else $sp=true;
				continue;}
			// Decide between division and a regular expression.
			$regex=$prev===''||($prev==='w'&&preg_match($word,$last))||($prev==='p'&&!in_array($last,[')',']','}','++','--'],true));
			if(!$regex&&($last===')'||$last==='}')&&preg_match('~\G/(?![*/=\s])(?:[^\\\\/\[\n]|\\\\.|\[(?:[^\]\\\\\n]|\\\\.)*\])+/[a-z]*\s*[.,;)\n]~A',$js,$m,0,$i))return null;
			if($regex){
				if(!preg_match('~\G/(?:[^\\\\/\[\n]|\\\\.|\[(?:[^\]\\\\\n]|\\\\.)*+\])++/[a-zA-Z]*~A',$js,$m,0,$i))return null;
				$tok=$m[0];$type='r';}}
		if($tok===''){
			if($c==='"'||$c==="'"){
				if(!preg_match($c==='"'?'~\G"(?:[^"\\\\\n]|\\\\[\s\S])*+"~A':"~\G'(?:[^'\\\\\n]|\\\\[\s\S])*+'~A",$js,$m,0,$i))return null;
				$tok=$m[0];$type='s';}
			elseif($c==='`'||($c==='}'&&$stack&&end($stack)===0)){
				// Template text is copied exactly. Code inside ${ } is minified like any other code.
				if($c==='}')array_pop($stack);
				if(!preg_match('~\G[`}](?:[^`\\\\$]|\\\\[\s\S]|\$(?!\{))*+(`|\$\{)~A',$js,$m,0,$i))return null;
				$tok=$m[0];
				if($m[1]==='${'){$stack[]=0;$type='t';}else $type='s';}
			elseif(preg_match('~\G(?:[\w$\\\\#@]|[^\x00-\x7f])++~A',$js,$m,0,$i)){
				$tok=$m[0];$type='w';
				if(ctype_digit($tok[0])&&preg_match('~\G(?:0[xXbBoO][\da-fA-F_]+n?|[\d_]*\.?[\d_]*(?:[eE][+-]?\d+)?n?)~A',$js,$m,0,$i)&&strlen($m[0])>strlen($tok))$tok=$m[0];}
			else{
				$two=substr($js,$i,2);
				$tok=$two==='++'||$two==='--'?$two:$c;
				if($stack){if($c==='{')$stack[count($stack)-1]++;elseif($c==='}')$stack[count($stack)-1]--;}}}
		$end=$out===''?'':$out[strlen($out)-1];
		if($nl){
			// A line break can end a statement, so it is only removed where it has no meaning.
			if($out!==''&&$end!=="\n"&&!($prev==='p'&&strpos('{;,([',$last)!==false)&&!($prev==='t'))$out.="\n";}
		elseif($sp&&$out!==''&&$end!=="\n"){
			$a=($prev==='p'&&strpos('{}()[];,=?:|&*',$last)!==false)||$prev==='t';
			$b=$type==='p'&&strpos('{}()[];,=?:|&*',$tok)!==false;
			if($type==='s'&&$tok[0]==='}')$b=true;
			if(!$a&&!$b)$out.=' ';}
		$out.=$tok;$i+=strlen($tok);$prev=$type==='t'?'t':$type;$last=$tok;
		if($type==='t'){$prev='t';$last='(';}
		$nl=$sp=false;}
	if($stack)return null;
	return trim($out);}
