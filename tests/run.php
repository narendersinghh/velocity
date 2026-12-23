<?php
/** Quick checks for the minifier, the CSS filter and the page cache rules. Run: php tests/run.php */
if(PHP_SAPI!=='cli')exit;
define('VELOCITY_CLI',1);
require __DIR__.'/../inc/minify.php';
require __DIR__.'/../inc/css.php';
$bad=0;
$is=function($name,$got,$want)use(&$bad){$ok=$got===$want;$bad+=!$ok;echo $ok?'ok   ':'FAIL ',$name,$ok?'':"\n     want ".var_export($want,true)."\n     got  ".var_export($got,true),"\n";};
$is('css: comments and spaces',velocity_minify_css("/* a */ .a {\n color: red ;\n}"),'.a{color:red}');
$is('css: calc keeps its spaces',velocity_minify_css('.a { width: calc(100% - 2px) }'),'.a{width:calc(100% - 2px)}');
$is('css: strings untouched',velocity_minify_css('.a:after { content: "a  {  b" }'),'.a:after{content:"a  {  b"}');
$is('css: relative address',velocity_rebase_css('.a{background:url(../i/b.png)}','https://x.test/t/css/s.css'),'.a{background:url(https://x.test/t/i/b.png)}');
$is('js: comments',velocity_minify_js("var a = 1; // one\nvar b = 2; /* two */"),"var a=1;var b=2;");
$is('js: regex is not a comment',velocity_minify_js('var r = /[/]\/\*/g;'),'var r=/[/]\/\*/g;');
$is('js: line break that matters',strpos((string)velocity_minify_js("var a = b\n(c)"),"\n")!==false,true);
$is('js: template text untouched',velocity_minify_js('var t = `a  ${ b }  // c`;'),'var t=`a  ${b}  // c`;');
$html='<html><body class="home"><div class="card" id="x"><p>Hi</p></div></body></html>';
list($w,$p)=velocity_js_words('el.classList.add("is-"+"open")');
$tree=velocity_css_parse('.card{color:red}.gone{color:blue}.card.is-open{color:green}@media (max-width:9px){.gone{top:0}#x{top:1px}}');
$css=Velocity_Css::write((new Velocity_Css(velocity_page_tokens($html),$w,$p))->filter($tree),$html);
$is('unused css: only what the page or its scripts use',$css,'.card{color:red}.card.is-open{color:green}@media (max-width:9px){#x{top:1px}}');
define('ABSPATH',__DIR__.'/');
require __DIR__.'/../inc/serve.php';
$ask=function($uri,$server=[],$cookies=[]){
	$_SERVER=$server+['REQUEST_METHOD'=>'GET','HTTP_HOST'=>'x.test','REQUEST_URI'=>$uri];$_COOKIE=$cookies;
	list($f,$why)=velocity_key(['dir'=>'','host'=>'x.test','base'=>'/','slash'=>true,'skip'=>'','mobile'=>false,'ignore'=>'/^utm_\w+$/','cookies'=>'/^wordpress_logged_in_.*$/','vary'=>['money']]);
	return $f??$why;};
$is('cache: a visitor',$ask('/a/?utm_source=x'),'/pages/x.test/a/index.html');
foreach(['logged in'=>['cookie','/a/',[],['wordpress_logged_in_1'=>'u']],'password in the request'=>['auth','/a/',['HTTP_AUTHORIZATION'=>'Bearer x']],'password from the server'=>['auth','/a/',['PHP_AUTH_USER'=>'u']],'form'=>['method','/a/',['REQUEST_METHOD'=>'POST']],'other host'=>['host','/a/',['HTTP_HOST'=>'evil.test']],'query'=>['query','/a/?b=1'],'folder above'=>['path','/../a/'],'hidden slash'=>['path','/a%2f..%2fb/'],'odd cookie value'=>['cookie','/a/',[],['money'=>'../x']]] as $n=>$x)$is('cache: not for '.$n,$ask($x[1],$x[2]??[],$x[3]??[]),$x[0]);
echo $bad?"$bad failed\n":"all passed\n";
exit($bad?1:0);
