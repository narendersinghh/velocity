<?php
/** Builds dist/velocity.zip and dist/velocity.json for a release. Run: php bin/package.php v0.1.0 */
if(PHP_SAPI!=='cli')exit;
$root=dirname(__DIR__).'/';
$fail=function($m){fwrite(STDERR,$m."\n");exit(1);};
$tag=$argv[1]??'';
$main=file_get_contents($root.'velocity.php');
$read=file_get_contents($root.'readme.txt');
$find=function($re,$s)use($fail){return preg_match($re,$s,$m)?trim($m[1]):$fail('Not found: '.$re);};
$v=$find('/^ \* Version:\s*(.+)$/m',$main);
if($tag!==$v&&$tag!=='v'.$v)$fail("The tag is \"$tag\" but velocity.php says version $v.");
if($find("/define\('VELOCITY_VER','([^']+)'\)/",$main)!==$v)$fail('VELOCITY_VER differs from the version in the plugin header.');
if($find('/^Stable tag:\s*(.+)$/m',$read)!==$v)$fail('The stable tag in readme.txt differs from the plugin version.');
$notes=$find('/^= '.preg_quote($v,'/').' =\s*\n(.*?)(?=^= |\z)/ms',$read);
$repo=$find("/define\('VELOCITY_REPO','([^']+)'\)/",$main);
@mkdir($root.'dist');
@unlink($root.'dist/velocity.zip');
$z=new ZipArchive;
if($z->open($root.'dist/velocity.zip',ZipArchive::CREATE)!==true)$fail('Could not create the zip file.');
foreach(['velocity.php','uninstall.php','readme.txt','LICENSE'] as $f)$z->addFile($root.$f,'velocity/'.$f);
foreach(['inc','src','assets'] as $d)foreach(glob($root.$d.'/*') as $f)$z->addFile($f,'velocity/'.$d.'/'.basename($f));
if(!$z->close())$fail('Could not write the zip file.');
$j=['version'=>$v,'package'=>"https://github.com/$repo/releases/download/$tag/velocity.zip",'requires'=>$find('/^ \* Requires at least:\s*(.+)$/m',$main),'requires_php'=>$find('/^ \* Requires PHP:\s*(.+)$/m',$main),'tested'=>$find('/^Tested up to:\s*(.+)$/m',$read),'date'=>gmdate('Y-m-d H:i').' GMT','notes'=>$notes];
file_put_contents($root.'dist/velocity.json',json_encode($j,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n");
echo "Velocity $v is ready in dist/\n";
