<?php
/** Creates the minified files in assets/ from src/ with the plugin's own minifier. Run: php bin/build.php */
if(PHP_SAPI!=='cli')exit;
define('VELOCITY_CLI',1);
require __DIR__.'/../inc/minify.php';
foreach(glob(__DIR__.'/../src/*') as $f){
	$x=pathinfo($f);
	$c=file_get_contents($f);
	$m=$x['extension']==='css'?velocity_minify_css($c):velocity_minify_js($c);
	if($m===null){fwrite(STDERR,"Could not minify {$x['basename']}\n");exit(1);}
	file_put_contents(__DIR__.'/../assets/'.$x['filename'].'.min.'.$x['extension'],$m);
	echo $x['basename'],' ',strlen($c),' -> ',strlen($m),"\n";}
