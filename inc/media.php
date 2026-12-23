<?php
/** Converts images that are already in the media library to WebP. Originals are never changed, so everything can be undone. */
defined('ABSPATH')||exit;

/*
 * photo.jpg gets a neighbour photo.jpg.webp, and so does every smaller size.
 * One meta row "_velocity_webp" per image: a header of fixed width that the database can count and add up, then packed details.
 * Header: state (d=done, c=addresses changed too, s=skipped), flag (0=fine, 1=being worked on, 2=failed), 12 characters for quality and limits, bytes before, bytes after.
 */
const VELOCITY_HEAD=38;

/** Folder and web address of the uploads, once per request. */
function velocity_media_dir(){
	static $d=null;
	if($d===null){
		$u=wp_get_upload_dir();
		$d=[rtrim($u['basedir'],'/'),rtrim((string)$u['baseurl'],'/')];}
	return $d;}

/** Why nothing can be done on this site. Only converting needs WebP support and write access. */
function velocity_media_error($convert=true){
	if(is_multisite())return __('This is not available on multisite networks yet.','velocity');
	if(wp_is_stream(velocity_media_dir()[0]))return __('Your images are kept on another server, so they cannot be converted here.','velocity');
	if(!$convert)return '';
	if(!wp_image_editor_supports(['mime_type'=>'image/webp']))return __('Your server cannot create WebP images.','velocity');
	return wp_is_writable(velocity_media_dir()[0])?'':__('Velocity cannot write to the uploads folder.','velocity');}

/** Fingerprint of the settings that change the picture. A different one makes an image pending again. */
function velocity_media_sig($o){return substr(md5((int)$o['quality'].'|'.(int)$o['max_w'].'|'.(int)$o['max_h']),0,12);}

function velocity_media_state($set=null){
	if($set!==null)update_option('velocity_media',$set,false);
	// links: the link pass still has to run. linked: the database can contain addresses of WebP files. at, back: where the pass stopped and its direction.
	return array_merge(['links'=>0,'linked'=>0,'at'=>'','back'=>0],(array)($set??get_option('velocity_media',[])));}

/** Images the converter looks after: JPEG, PNG if wanted, and everything it converted before. */
function velocity_media_from($o){
	global $wpdb;
	return "FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta m ON m.post_id=p.ID AND m.meta_key='_velocity_webp' WHERE p.post_type='attachment' AND (p.post_mime_type IN ('image/jpeg'".(empty($o['png'])?'':",'image/png'").") OR LEFT(m.meta_value,1) IN ('c','d'))";}

/** Counted by the database from the headers in one query, so it is always right, also after images were deleted. */
function velocity_media_status(){
	global $wpdb;
	$o=velocity_opt('webp');
	$sig=velocity_media_sig($o);
	$want=$o['urls']==='change'?'c':'d';
	$r=['total'=>0,'done'=>0,'pending'=>0,'skipped'=>0,'before'=>0,'after'=>0,'changed'=>0,'mode'=>'','links'=>0,'error'=>velocity_media_error()];
	if(is_multisite())return $r;
	foreach($wpdb->get_results("SELECT LEFT(m.meta_value,14) k,COUNT(*) n,SUM(CAST(SUBSTRING(m.meta_value,15,12) AS UNSIGNED)) b,SUM(CAST(SUBSTRING(m.meta_value,27,12) AS UNSIGNED)) a ".velocity_media_from($o)." GROUP BY LEFT(m.meta_value,14)") as $x){
		$n=(int)$x->n;
		$k=(string)$x->k;
		$s=$k===''?'':$k[0];
		$now=substr($k,2)===$sig&&$k[1]!=='1';
		$r['total']+=$n;
		if($now&&($s==='s'||$k[1]==='2'))$r['skipped']+=$n;
		elseif($now&&$s===$want)$r['done']+=$n;
		else $r['pending']+=$n;
		if($s==='c')$r['changed']+=$n;
		if($s==='c'||($s==='d'&&$r['mode']===''))$r['mode']=$s==='c'?'change':'keep';
		if($s==='c'||$s==='d'){$r['before']+=(int)$x->b;$r['after']+=(int)$x->a;}}
	if($r['mode']==='keep'){
		// One converted image, so the browser can test what the server sends.
		$f=(string)$wpdb->get_var("SELECT f.meta_value FROM $wpdb->postmeta m JOIN $wpdb->postmeta f ON f.post_id=m.post_id AND f.meta_key='_wp_attached_file' WHERE m.meta_key='_velocity_webp' AND LEFT(m.meta_value,2)='d0' LIMIT 1");
		if($f!=='')$r['sample']=velocity_media_dir()[1].'/'.$f;}
	$t=velocity_media_state();
	$r['links']=(int)($want==='c'?$t['links']&&$r['changed']:$t['linked']);
	return $r;}

/** Only one request works at a time. The database decides, so this also holds with several web servers. */
function velocity_media_lock(){
	global $wpdb;
	for($i=0;$i<6;$i++){
		$v=sprintf('%.4F-%s',microtime(true),wp_generate_password(8,false));
		if($wpdb->query($wpdb->prepare("INSERT IGNORE INTO $wpdb->options (option_name,option_value,autoload) VALUES ('velocity_media_lock',%s,'no')",$v)))return $v;
		$old=$wpdb->get_var("SELECT option_value FROM $wpdb->options WHERE option_name='velocity_media_lock'");
		// Left behind by a process the server killed.
		if($old!==null&&(float)$old<time()-120&&$wpdb->query($wpdb->prepare("UPDATE $wpdb->options SET option_value=%s WHERE option_name='velocity_media_lock' AND option_value=%s",$v,$old)))return $v;
		usleep(500000);}
	return '';}

function velocity_media_unlock($v){
	global $wpdb;
	$wpdb->query($wpdb->prepare("DELETE FROM $wpdb->options WHERE option_name='velocity_media_lock' AND option_value=%s",$v));}

/** One short piece of work. The browser calls this again until "finished" is true. */
function velocity_media_step($action,$cursor=''){
	$cursor=is_scalar($cursor)?(string)$cursor:'';
	$r=['cursor'=>$cursor,'finished'=>true,'worked'=>0,'failed'=>[]];
	$do=['convert'=>'velocity_media_convert','links'=>'velocity_media_links','undo'=>'velocity_media_undo','undo_links'=>'velocity_media_links'][$action]??'';
	$err=$do===''?__('Unknown action.','velocity'):velocity_media_error($action==='convert');
	if($err===''){
		$lock=velocity_media_lock();
		// Another tab is working. The same cursor is tried again.
		if($lock==='')$r['finished']=false;
		else{
			ignore_user_abort(true);
			if(function_exists('set_time_limit'))@set_time_limit(120);
			wp_raise_memory_limit('image');
			// Runs after a crash too, so the next call does not have to wait.
			register_shutdown_function('velocity_media_unlock',$lock);
			try{$r=$do($r,microtime(true)+5,$action==='undo_links'||velocity_opt('webp')['urls']!=='change');}
			catch(\Throwable $e){$err=$e->getMessage();}
			velocity_media_unlock($lock);}}
	$r['failed']=array_slice($r['failed'],0,5);
	$r['status']=velocity_media_status();
	if($err!=='')$r['status']['error']=$err;
	return $r;}

/** Everything the database knows about one image, read as raw bytes and without the object cache. */
function velocity_media_load($id){
	global $wpdb;
	$x=['id'=>(int)$id,'ids'=>[],'file'=>'','raw'=>'','backup'=>'','state'=>'','flag'=>'0','sig'=>'','before'=>0,'after'=>0,'body'=>[]];
	foreach($wpdb->get_results($wpdb->prepare("SELECT meta_id,meta_key,meta_value FROM $wpdb->postmeta WHERE post_id=%d AND meta_key IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes','_velocity_webp') ORDER BY meta_id",$id)) as $m){
		if(isset($x['ids'][$m->meta_key]))continue;
		$x['ids'][$m->meta_key]=(int)$m->meta_id;
		$v=(string)$m->meta_value;
		if($m->meta_key==='_wp_attached_file')$x['file']=$v;
		elseif($m->meta_key==='_wp_attachment_metadata')$x['raw']=$v;
		elseif($m->meta_key==='_wp_attachment_backup_sizes')$x['backup']=$v;
		elseif(strlen($v)>=VELOCITY_HEAD){
			$b=base64_decode(substr($v,VELOCITY_HEAD));
			if($b!==false&&$b!==''&&$b[0]==='z')$b=@gzinflate(substr($b,1));
			$x=['state'=>$v[0],'flag'=>$v[1],'sig'=>substr($v,2,12),'before'=>(int)substr($v,14,12),'after'=>(int)substr($v,26,12),'body'=>velocity_media_array((string)$b)]+$x;}}
	return $x;}

/** Unserializes to an array without ever creating objects. */
function velocity_media_array($raw){
	$a=$raw===''?null:@unserialize($raw,['allowed_classes'=>false]);
	return is_array($a)?$a:[];}

/** Packed as plain letters, so tools that search and replace in the database cannot damage it. */
function velocity_media_save(&$x){
	global $wpdb;
	$b=serialize($x['body']);
	$v=$x['state'].$x['flag'].$x['sig'].sprintf('%012d%012d',$x['before'],$x['after']).base64_encode(function_exists('gzdeflate')?'z'.gzdeflate($b):$b);
	if(isset($x['ids']['_velocity_webp']))$wpdb->update($wpdb->postmeta,['meta_value'=>$v],['meta_id'=>$x['ids']['_velocity_webp']]);
	elseif($wpdb->insert($wpdb->postmeta,['post_id'=>$x['id'],'meta_key'=>'_velocity_webp','meta_value'=>$v]))$x['ids']['_velocity_webp']=(int)$wpdb->insert_id;}

/** Writes file, metadata and type of an attachment, only where they differ. */
function velocity_media_write($x,$file,$raw,$mime){
	global $wpdb;
	if($file!==$x['file'])$wpdb->update($wpdb->postmeta,['meta_value'=>$file],['meta_id'=>$x['ids']['_wp_attached_file']]);
	if($raw!==$x['raw']&&isset($x['ids']['_wp_attachment_metadata']))$wpdb->update($wpdb->postmeta,['meta_value'=>$raw],['meta_id'=>$x['ids']['_wp_attachment_metadata']]);
	$wpdb->update($wpdb->posts,['post_mime_type'=>$mime],['ID'=>$x['id']]);
	clean_post_cache($x['id']);
	wp_cache_delete($x['id'],'post_meta');}

/** File, metadata and type as they are without WebP. Later changes by other plugins are kept. */
function velocity_media_original($x){
	$mime=(string)get_post_field('post_mime_type',$x['id'],'raw');
	$b=$x['body'];
	if(!isset($b['file'],$b['meta'],$b['mime']))return [$x['file'],$x['raw'],$mime];
	// Edited in WordPress after the change: the edited picture stays.
	$same=$x['file']===$b['file'].'.webp'||$x['file']===$b['file'];
	$file=$same?$b['file']:$x['file'];
	if($same)$mime=$b['mime'];
	if(isset($b['new'])&&$b['new']===md5($x['raw']))return [$file,$b['meta'],$mime];
	$old=velocity_media_array($b['meta']);
	$now=velocity_media_array($x['raw']);
	$back=function($n,$o){
		if(!is_array($n)||!isset($n['file'],$o['file'])||$n['file']!==$o['file'].'.webp')return $n;
		foreach(['file','width','height','mime-type','filesize'] as $k)if(isset($o[$k]))$n[$k]=$o[$k];else unset($n[$k]);
		return $n;};
	$new=$back($now,$old);
	foreach((array)($new['sizes']??[]) as $k=>$s)$new['sizes'][$k]=$back($s,$old['sizes'][$k]??[]);
	return [$file,$new===$now?$x['raw']:serialize($new),$mime];}

/** File names of an image and its smaller sizes, all in the same folder. */
function velocity_media_names($file,$raw,$backup=''){
	$n=$file===''?[]:[wp_basename($file)=>1];
	$m=velocity_media_array($raw);
	foreach(array_merge((array)($m['sizes']??[]),velocity_media_array($backup)) as $s)if(is_array($s)&&isset($s['file'])&&is_string($s['file'])&&$s['file']!=='')$n[wp_basename($s['file'])]=1;
	return $n;}

function velocity_media_path($file){
	$p=path_join(velocity_media_dir()[0],$file);
	return $file===''||validate_file($file)===1||strpos(wp_normalize_path($p),wp_normalize_path(velocity_media_dir()[0]).'/')!==0?'':$p;}

/** Makes one WebP file. Returns 1 if it was saved, 0 if it would not be smaller, or the reason why it failed. */
function velocity_media_encode($src,$o,$force){
	$i=@getimagesize($src);
	$bad=__('The file is damaged or is not a real image.','velocity');
	if(!$i||!$i[0]||!$i[1]||!in_array($i[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG],true))return $bad;
	if($i[2]===IMAGETYPE_JPEG&&($i['channels']??3)===4)return __('It uses print colours (CMYK), which would look wrong after converting.','velocity');
	$head=(string)@file_get_contents($src,false,null,0,262144);
	if($i[2]===IMAGETYPE_PNG&&($a=strpos($head,'acTL'))!==false&&$a<(strpos($head,'IDAT')?:PHP_INT_MAX))return __('It is an animated PNG.','velocity');
	// Rotating and resizing need a second copy in memory. Better to skip than to crash. Imagick keeps its pictures elsewhere.
	$max=wp_convert_hr_to_bytes((string)ini_get('memory_limit'));
	$two=($o['max_w']>0&&$i[0]>$o['max_w'])||($o['max_h']>0&&$i[1]>$o['max_h'])||($i[2]===IMAGETYPE_JPEG&&strpos($head,"Exif\0\0")!==false);
	if($max>0&&!extension_loaded('imagick')&&$i[0]*$i[1]*($two?9:5)+memory_get_usage()>$max)return __('It is too large for the memory of your server.','velocity');
	$e=wp_get_image_editor($src,['mime_type'=>$i['mime'],'output_mime_type'=>'image/webp']);
	if(is_wp_error($e))return $bad;
	$gd=$e instanceof WP_Image_Editor_GD;
	if($i[2]===IMAGETYPE_JPEG){
		// Without this PHP extension nobody can tell which way is up.
		if($gd&&!function_exists('exif_read_data')&&strpos($head,"Exif\0\0")!==false)return __('Your server cannot read how the photo is rotated (PHP exif is missing).','velocity');
		$t=$e->maybe_exif_rotate();
		if(is_wp_error($t))return $t->get_error_message();}
	$s=$e->get_size();
	$fit=($o['max_w']>0&&$s['width']>$o['max_w'])||($o['max_h']>0&&$s['height']>$o['max_h']);
	if($fit&&is_wp_error($t=$e->resize($o['max_w']>0?(int)$o['max_w']:null,$o['max_h']>0?(int)$o['max_h']:null,false)))return $t->get_error_message();
	// GD cannot write a WebP from an image with a colour table.
	if($gd)(function(){
		if(empty($this->image)||imageistruecolor($this->image))return;
		imagepalettetotruecolor($this->image);
		imagealphablending($this->image,false);
		imagesavealpha($this->image,true);})->call($e);
	$e->set_quality((int)$o['quality']);
	$tmp=$src.'.tmp.webp';
	$r=$e->save($tmp,'image/webp');
	unset($e);
	$ok=!is_wp_error($r)&&($r['path']??'')===$tmp&&@getimagesize($tmp);
	if(!$ok){
		if(is_file($tmp))@unlink($tmp);
		return is_wp_error($r)?$r->get_error_message():__('The WebP file could not be saved. The disk may be full.','velocity');}
	if(!$fit&&!$force&&filesize($tmp)>=filesize($src)){@unlink($tmp);return 0;}
	// Renaming swaps the file in one moment, so a visitor never gets half an image.
	if(@rename($tmp,$src.'.webp'))return 1;
	@unlink($tmp);
	return __('Velocity cannot write to the uploads folder.','velocity');}

/** Converts one image with all its sizes. Returns the reason if it failed. */
function velocity_media_image($id,$o,$linked){
	global $wpdb;
	$sig=velocity_media_sig($o);
	$change=$o['urls']==='change';
	$x=velocity_media_load($id);
	$fail=function($why)use(&$x,$sig){
		$x['flag']='2';$x['sig']=$sig;$x['body']['why']=$why;
		if($x['state']==='')$x['state']='s';
		velocity_media_save($x);
		return $why;};
	list($file,$raw,$mime)=velocity_media_original($x);
	$path=velocity_media_path($file);
	$dir=dirname($path).'/';
	if($x['flag']==='1'){
		// The last try never came back.
		foreach(velocity_media_names($file,$raw) as $n=>$y)if(is_file($dir.$n.'.tmp.webp'))@unlink($dir.$n.'.tmp.webp');
		if($x['state']==='c'&&$file===$x['file']&&$raw===$x['raw'])$x['state']='s';
		return $fail(__('Your server stopped while converting this image. It is probably too large.','velocity'));}
	if($path===''||!is_file($path))return $fail(__('The file is missing.','velocity'));
	if(!preg_match('/\.(?:jpe?g|png)$/i',$path)){
		$why=$x['state']===''?__('The file name does not end in .jpg or .png.','velocity'):'';
		$fail($why);
		return $why;}
	// Somebody uploaded a file that already has the name we need.
	if(in_array($x['state'],['','s'],true)&&is_file($path.'.webp')&&$wpdb->get_var($wpdb->prepare("SELECT f.post_id FROM $wpdb->postmeta f LEFT JOIN $wpdb->postmeta v ON v.post_id=f.post_id AND v.meta_key='_velocity_webp' WHERE f.meta_key='_wp_attached_file' AND f.meta_value=%s AND v.meta_id IS NULL LIMIT 1",$file.'.webp'))){
		$x['body']['taken']=1;
		return $fail(__('Another image already uses the name of the WebP file.','velocity'));}
	$same=$x['sig']===$sig&&$x['flag']==='0'&&$x['state']!=='s';
	$no=$same?array_flip((array)($x['body']['no']??[])):[];
	$was=$x['state'];
	// Saved before the work starts: a crash skips this image next time, and the way back is known before anything changes.
	$x['body']=['q'=>(int)$o['quality'],'w'=>(int)$o['max_w'],'h'=>(int)$o['max_h'],'file'=>null,'meta'=>null,'mime'=>null];
	if($change||$was==='c')$x['body']=['file'=>$file,'meta'=>$raw,'mime'=>$mime]+$x['body'];
	$x['state']=$was===''||$was==='s'?($change?'c':'s'):$was;
	if($change&&$was==='d')$x['state']='c';
	$x['flag']='1';$x['sig']=$sig;
	velocity_media_save($x);
	$have=[];$bad=[];$why='';$before=$after=0;
	foreach(velocity_media_names($file,$raw) as $n=>$y){
		$f=$dir.$n;
		if(!preg_match('/\.(?:jpe?g|png)$/i',$n)||!is_file($f))continue;
		$w=$f.'.webp';
		$is=is_file($w);
		$k=$same&&$is&&filemtime($w)>=filemtime($f)?1:($same&&!$is&&isset($no[$n])?0:velocity_media_encode($f,$o,$is&&$linked));
		// A WebP that pages can already link to is never taken away here.
		if($k===0&&$is&&!$linked)@unlink($w);
		if($k===0)$bad[]=$n;
		if(is_string($k)&&$why==='')$why=$k;
		clearstatcache(true,$w);
		$b=filesize($f);
		$before+=$b;
		if($k!==0&&is_file($w)&&($s=@getimagesize($w))){$have[$n]=[$s[0],$s[1],filesize($w)];$b=$have[$n][2];}
		$after+=$b;}
	$x['flag']='0';$x['before']=$before;$x['after']=$after;
	$x['body']+=['no'=>$bad];
	if(!$have||!$change){
		if($was==='c')velocity_media_write($x,$file,$raw,$mime);
		$x['body']=['file'=>null,'meta'=>null,'mime'=>null]+$x['body'];
		$x['state']=$have?'d':'s';
		if(!$have&&$why==='')$x['body']['why']=__('It is already small.','velocity');}
	else{
		$m=$old=velocity_media_array($raw);
		$to=function($a,$n,$type)use($have){
			$a=['file'=>$a['file'].'.webp','width'=>$have[$n][0],'height'=>$have[$n][1],'filesize'=>$have[$n][2]]+$a;
			if($type)$a['mime-type']='image/webp';
			return $a;};
		$main=wp_basename($file);
		if(isset($have[$main])&&isset($m['file'])&&wp_basename($m['file'])===$main)$m=array_replace($m,$to($m,$main,false));
		foreach((array)($m['sizes']??[]) as $k=>$s)if(is_array($s)&&isset($s['file'])&&is_string($s['file'])&&isset($have[$s['file']]))$m['sizes'][$k]=array_replace($s,$to($s,$s['file'],true));
		$new=$m===$old?$raw:serialize($m);
		velocity_media_write($x,isset($have[$main])?$file.'.webp':$file,$new,isset($have[$main])?'image/webp':$mime);
		$x['body']['new']=md5($new);
		$x['state']='c';}
	if($why!==''&&!$have)return $fail($why);
	// Some sizes worked, so the image counts as done, but the reason is still worth telling.
	if($why!=='')$x['body']['why']=$why;
	velocity_media_save($x);
	return $why;}

function velocity_media_convert($r,$end,$back){
	global $wpdb;
	$o=velocity_opt('webp');
	$sig=velocity_media_sig($o);
	$last=(int)$r['cursor'];
	$t=velocity_media_state();
	// The name and the quality we ask for have to win over other settings and plugins.
	$own=['image_editor_output_format'=>'__return_empty_array','wp_image_resize_identical_dimensions'=>'__return_true','wp_editor_set_quality'=>function()use($o){return (int)$o['quality'];}];
	foreach($own as $h=>$f)add_filter($h,$f,PHP_INT_MAX);
	$done="'".implode("','",[($back?'d0':'c0').$sig,'s0'.$sig,'s2'.$sig,'c2'.$sig,'d2'.$sig])."'";
	$ids=$wpdb->get_col($wpdb->prepare('SELECT p.ID '.velocity_media_from($o)." AND p.ID>%d AND (m.meta_id IS NULL OR LEFT(m.meta_value,14) NOT IN ($done)) ORDER BY p.ID LIMIT 101",$last));
	$n=0;
	foreach($ids as $id){
		if($n===100||($n&&microtime(true)>$end))break;
		$n++;
		// From now on editors can insert WebP addresses, and the link pass has to start from the top.
		if(!$back&&(!$t['links']||!$t['linked']||$t['at']!==''))$t=velocity_media_state(['links'=>1,'linked'=>1]);
		$why=velocity_media_image((int)$id,$o,$t['linked']);
		if($why!=='')$r['failed'][]=['id'=>(int)$id,'name'=>wp_basename((string)get_post_meta($id,'_wp_attached_file',true)),'why'=>$why];
		$last=(int)$id;}
	foreach($own as $h=>$f)remove_filter($h,$f,PHP_INT_MAX);
	$r['worked']=$n;
	$r['cursor']=(string)$last;
	$r['finished']=$n===count($ids);
	if($r['finished']&&($t['linked']||!$back))velocity_purge();
	return $r;}

/** First every image points to its original again, then the WebP files go. In between nothing is missing. */
function velocity_media_undo($r,$end,$back){
	global $wpdb;
	if(velocity_media_state()['linked'])throw new \RuntimeException(__('The links in your content have to be changed back first.','velocity'));
	$files=$r['cursor']!==''&&$r['cursor'][0]==='f';
	$last=(int)substr($r['cursor'],1);
	$ids=$wpdb->get_col($wpdb->prepare("SELECT post_id FROM $wpdb->postmeta WHERE meta_key='_velocity_webp' AND post_id>%d".($files?'':" AND LEFT(meta_value,1)='c'").' ORDER BY post_id LIMIT 501',$last));
	$n=0;
	foreach($ids as $id){
		if($n===500||($n&&microtime(true)>$end))break;
		$n++;
		$last=(int)$id;
		if($files){velocity_media_remove($last,true);delete_post_meta($last,'_velocity_webp');continue;}
		$x=velocity_media_load($last);
		list($file,$raw,$mime)=velocity_media_original($x);
		velocity_media_write($x,$file,$raw,$mime);
		$x['state']='d';$x['flag']='0';
		velocity_media_save($x);}
	$r['worked']=$files?$n:0;
	$r['finished']=$n===count($ids);
	$r['cursor']=($files?'f':'m').$last;
	if(!$r['finished'])return $r;
	if($files){delete_option('velocity_media');return $r;}
	// Saved pages with WebP addresses have to go before the files do. This happens when the request ends, so the files wait for the next one.
	velocity_media_fresh();
	return ['cursor'=>'f0','finished'=>false]+$r;}

/** Deletes the files that WordPress does not know about, never anything outside the uploads folder. */
function velocity_media_remove($id,$undo){
	global $wpdb;
	$x=velocity_media_load($id);
	$path=velocity_media_path($x['file']);
	if($path===''||!empty($x['body']['taken']))return;
	$now=velocity_media_names($x['file'],$x['raw'],$x['backup']);
	$old=isset($x['body']['file'],$x['body']['meta'])?velocity_media_names($x['body']['file'],$x['body']['meta']):[];
	$dir=dirname($path).'/';
	$gone=[];
	foreach($now+$old as $n=>$y){
		$b=preg_replace('/(\.(?:jpe?g|png))\.webp$/i','$1',$n);
		if(!preg_match('/\.(?:jpe?g|png)$/i',$b))continue;
		if(is_file($dir.$b.'.tmp.webp'))$gone[]=$b.'.tmp.webp';
		// WordPress deletes the files it knows. If the original is lost, the WebP is all that is left.
		if(!isset($now[$b.'.webp'])&&is_file($dir.$b.'.webp')&&(!$undo||is_file($dir.$b)))$gone[]=$b.'.webp';
		if(!$undo&&isset($old[$b])&&!isset($now[$b])&&is_file($dir.$b))$gone[]=$b;}
	if(!$gone)return;
	if(!$undo){
		// Translation plugins create a second entry for the same file.
		$b=preg_replace('/(\.(?:jpe?g|png))\.webp$/i','$1',$x['file']);
		if($wpdb->get_var($wpdb->prepare("SELECT post_id FROM $wpdb->postmeta WHERE meta_key='_wp_attached_file' AND meta_value IN (%s,%s) AND post_id<>%d LIMIT 1",$b,$b.'.webp',$id)))return;}
	foreach($gone as $n)wp_delete_file_from_directory($dir.$n,velocity_media_dir()[0]);}

/** Another plugin made new sizes under the old names. Older WebP copies would show the previous picture, so they go and the image waits for the next conversion. */
function velocity_media_stale($id,$m){
	if(is_multisite()||wp_is_stream(velocity_media_dir()[0]))return;
	$x=velocity_media_load($id);
	$path=velocity_media_path($x['file']);
	if($path===''||$x['state']!=='d'||!empty($x['body']['taken']))return;
	$dir=dirname($path).'/';
	$old=false;
	foreach(velocity_media_names($x['file'],serialize((array)$m),$x['backup']) as $n=>$y)if(preg_match('/\.(?:jpe?g|png)$/i',$n)&&is_file($dir.$n.'.webp')&&@filemtime($dir.$n)>@filemtime($dir.$n.'.webp')){wp_delete_file($dir.$n.'.webp');$old=true;}
	if(!$old)return;
	$x['sig']=str_repeat('0',12);
	velocity_media_save($x);}

/** Called before WordPress deletes an attachment. */
function velocity_media_deleted($id){if(!is_multisite()&&!wp_is_stream(velocity_media_dir()[0]))velocity_media_remove((int)$id,false);}

/** Forgets everything that was built from the old addresses. */
function velocity_media_fresh(){
	wp_cache_flush();
	try{
		if(class_exists('\Elementor\Plugin')&&isset(\Elementor\Plugin::$instance->files_manager))\Elementor\Plugin::$instance->files_manager->clear_cache();
		if(class_exists('FLBuilderModel')&&method_exists('FLBuilderModel','delete_asset_cache_for_all_posts'))FLBuilderModel::delete_asset_cache_for_all_posts();
		if(class_exists('ET_Core_PageResource')&&method_exists('ET_Core_PageResource','remove_static_resources'))ET_Core_PageResource::remove_static_resources('all','all');}
	catch(\Throwable $e){if(defined('WP_DEBUG')&&WP_DEBUG)error_log('Velocity: '.$e->getMessage());}
	velocity_purge();}

/** Finds addresses of files in this site's uploads folder, with normal or escaped slashes. Files on other hosts do not match. */
function velocity_media_regex(){
	static $re=null;
	if($re!==null)return $re;
	$h=function($u){$p=wp_parse_url($u);return strtolower(($p['host']??'').(isset($p['port'])?':'.$p['port']:''));};
	$base=velocity_media_dir()[1];
	$hosts=[$h($base),$h(home_url()),$h(site_url())];
	$local=in_array($hosts[0],[$hosts[1],$hosts[2]],true);
	if(!$local)$hosts=[$hosts[0]];
	$hosts=array_unique(array_map(function($x){return '(?:www\.)?'.preg_quote(preg_replace('/^www\./','',$x),'~');},array_filter($hosts)));
	$s='\\\\*+/';
	$path='';
	foreach(array_filter(explode('/',(string)wp_parse_url($base,PHP_URL_PATH)),'strlen') as $p)$path.=$s.preg_quote($p,'~');
	// Letters written as \u00e9 belong to the name, a quote written as \u0022 ends it.
	$name='(?:[^\s"\'<>\\\\/?#&()\[\]{}|,;:=*$`!^]|\\\\++u(?:(?!00[0-7])[0-9a-fA-F]{4}|002[dD]))++';
	return $re='~(?:(?:(?i:https?):|(?<!:))'.$s.$s.'(?i:'.implode('|',$hosts).')'.($local?'|(?<![\w.\-\\\\/:%@\])}\~\x80-\xff])':'').')'.$path.'((?:'.$s.$name.')++)~';}

/** Adds or removes ".webp" in a text, but only if the file it will point to exists. */
function velocity_media_text($v,$back){
	static $seen=[],$dir=null;
	if($dir===null)$dir=wp_basename((string)wp_parse_url(velocity_media_dir()[1],PHP_URL_PATH));
	if(strpos($v,$dir)===false||($back&&strpos($v,'.webp')===false))return $v;
	if(is_serialized($v))return velocity_media_unpack($v,$back);
	// Serialized data that is cut off or mixed with other text would break, so it stays as it is.
	if(preg_match('/(?<!\w)[aOCs]:\d+:[{"\\\\]/',$v))return $v;
	return preg_replace_callback(velocity_media_regex(),function($m)use($back,&$seen){
		if(!preg_match($back?'/^(.+\.(?:jpe?g|png))\.webp(\.*)$/is':'/^(.+\.(?:jpe?g|png))(\.*)$/is',$m[1],$p))return $m[0];
		$k=(int)$back.$p[1];
		if(!isset($seen[$k])){
			if(count($seen)>20000)$seen=[];
			$f=preg_replace_callback('/(?:\\\\+u[0-9a-fA-F]{4})+/',function($u){return (string)json_decode('"'.preg_replace('/\\\\+u/','\\\\u',$u[0]).'"');},$p[1]);
			$f=preg_replace('~\\\\+/~','/',$f).($back?'':'.webp');
			$d=velocity_media_dir()[0];
			$seen[$k]=strpos(rawurldecode($f),'..')===false&&strpos(rawurldecode($f),"\0")===false&&(is_file($d.rawurldecode($f))||is_file($d.$f));}
		return $seen[$k]?substr($m[0],0,strlen($m[0])-strlen($m[1])).$p[1].($back?'':'.webp').$p[2]:$m[0];},$v)??$v;}

/** Changes the texts inside serialized data and corrects their lengths, without creating any object. Anything unexpected: the value stays as it is. */
function velocity_media_unpack($v,$back){
	$i=$from=0;
	$len=strlen($v);
	$out='';
	$open=[];
	do{
		if(!preg_match('~\G(?:(\})|(?:N|[bidrR]:[^;"{}]+|E:\d+:"[^"]*");|a:(\d+):\{|O:\d+:"[^"]*":(\d+):\{|s:(\d+):"|C:\d+:"[^"]*":(\d+):\{)~',$v,$m,PREG_UNMATCHED_AS_NULL,$i))return $v;
		$i+=strlen($m[0]);
		$d=count($open)-1;
		if(isset($m[1])){
			if($d<0||$open[$d]!==0)return $v;
			array_pop($open);
			continue;}
		// Keys and values take turns. Keys are never changed.
		$key=false;
		if($d>=0){
			if($open[$d]<1)return $v;
			$key=$open[$d]%2===0;
			$open[$d]--;}
		if(isset($m[2])||isset($m[3])){$open[]=2*(int)($m[2]??$m[3]);continue;}
		if(isset($m[5])){
			$i+=(int)$m[5];
			if(($v[$i++]??'')!=='}')return $v;}
		if(!isset($m[4]))continue;
		$n=(int)$m[4];
		if(substr($v,$i+$n,2)!=='";')return $v;
		if(!$key){
			$t=substr($v,$i,$n);
			$new=velocity_media_text($t,$back);
			if($new!==$t){$out.=substr($v,$from,$i-strlen($m[0])-$from).'s:'.strlen($new).':"'.$new;$from=$i+$n;}}
		$i+=$n+2;}while($open&&$i<$len);
	return $open||$i!==$len?$v:$out.substr($v,$from);}

/** Tables that can contain links. Those of another WordPress in the same database are left out. */
function velocity_media_tables(){
	global $wpdb;
	$all=$wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($wpdb->prefix).'%'));
	sort($all,SORT_STRING);
	$l=strlen($wpdb->prefix);
	$other=[];
	foreach($all as $t)if(substr($t,-7)==='options'&&$t!==$wpdb->options&&in_array($p=substr($t,0,-7).'postmeta',$all,true))$other[]=substr($p,0,-8);
	return array_values(array_filter($all,function($t)use($wpdb,$l,$other){
		foreach($other as $p)if(strpos($t,$p)===0)return false;
		return $t!==$wpdb->users&&$t!==$wpdb->usermeta&&!preg_match('/(?<!b|cata)logs?(?![a-z])|session|cache|queue|actionscheduler|statistic|stats|^wf|[^\w$-]/i',substr($t,$l));}));}

/** Key column, text columns with their maximum length, and rows to leave out. Null if the table cannot be walked safely. */
function velocity_media_columns($t,$back){
	global $wpdb;
	$big=PHP_INT_MAX;
	if($t===$wpdb->posts)return ['ID',['post_content'=>$big,'post_excerpt'=>65535,'post_content_filtered'=>$big],$back?'':" AND post_type<>'revision'"];
	if($t===$wpdb->postmeta)return ['meta_id',['meta_value'=>$big]," AND meta_key NOT IN ('_velocity_webp','_wp_attached_file','_wp_attachment_metadata')"];
	if($t===$wpdb->options)return ['option_id',['option_value'=>$big]," AND option_name<>'cron' AND LEFT(option_name,8)<>'velocity' AND LEFT(option_name,11)<>'_transient_' AND LEFT(option_name,16)<>'_site_transient_'"];
	if($t===$wpdb->comments)return ['comment_ID',['comment_content'=>65535],''];
	$pk=[];$c=[];
	foreach($wpdb->get_results("SHOW COLUMNS FROM `$t`") as $x){
		$x=array_change_key_case((array)$x);
		$f=(string)$x['field'];
		$y=strtolower((string)$x['type']);
		if(strpos($f,'`')!==false)return null;
		if($x['key']==='PRI')$pk[$f]=$y;
		elseif(preg_match('/^(?:var)?char\((\d+)\)/',$y,$m)){if($m[1]>19)$c[$f]=-$m[1];}
		elseif(preg_match('/^(tiny|medium|long)?text/',$y,$m))$c[$f]=['tiny'=>255,'medium'=>16777215,'long'=>$big][$m[1]??'']??65535;}
	foreach($c as $f=>$y)if(preg_match('/guid|pass/i',$f))unset($c[$f]);
	return count($pk)===1&&$c&&preg_match('/int|^(?:var)?char/',reset($pk))?[key($pk),$c,strpos(reset($pk),'int')===false?' AND `'.key($pk)."`<>''":'']:null;}

/** Changes the text of one row. Returns null if somebody else saved the row at the same moment. */
function velocity_media_row($t,$pk,$cols,$row,$back,$sure){
	global $wpdb;
	$set=$and=[];
	$arg=[];
	foreach($cols as $c=>$max){
		$v=(string)$row->$c;
		if($v===''||($n=velocity_media_text($v,$back))===$v)continue;
		// The longer address has to fit, otherwise the old one stays. It still works.
		if($max<0?mb_strlen($n,'UTF-8')>-$max:strlen($n)>$max)continue;
		$set[]="`$c`=%s";$arg[]=$n;
		if(!$sure)$and[]="MD5(`$c`)=".$wpdb->prepare('%s',md5($v));}
	if(!$set)return 0;
	$arg[]=$row->$pk;
	return $wpdb->query($wpdb->prepare("UPDATE `$t` SET ".implode(',',$set)." WHERE `$pk`=%s",$arg).($and?' AND '.implode(' AND ',$and):''))?1:null;}

/** One pass over the whole database, a few rows at a time. */
function velocity_media_links($r,$end,$back){
	global $wpdb;
	$s=velocity_media_state();
	if($back&&!$s['linked'])return $r;
	// A closed tab goes on where it stopped.
	$at=$r['cursor']!==''?$r['cursor']:((int)$s['back']===(int)$back?(string)$s['at']:'');
	velocity_media_state(['links'=>1,'linked'=>1,'back'=>(int)$back,'at'=>$at]);
	list($table,$last)=array_pad(explode('|',$at,2),2,'');
	$like=$wpdb->prepare('%s','%'.$wpdb->esc_like(wp_basename((string)wp_parse_url(velocity_media_dir()[1],PHP_URL_PATH))).'%');
	foreach(velocity_media_tables() as $t){
		if(strcmp($t,$table)<0)continue;
		if($t!==$table)$last='';
		$table=$t;
		if(!($i=velocity_media_columns($t,$back)))continue;
		list($pk,$cols,$not)=$i;
		$sel="`$pk`,`".implode('`,`',array_keys($cols)).'`';
		$or='(`'.implode("` LIKE $like OR `",array_keys($cols))."` LIKE $like)$not";
		$stop=false;
		while(true){
			if(microtime(true)>$end){
				$r['cursor']=$t.'|'.$last;
				velocity_media_state(['at'=>$r['cursor'],'back'=>(int)$back,'links'=>1,'linked'=>1]);
				$r['finished']=false;
				return $r;}
			$min=$last===''?'1=1':$wpdb->prepare("`$pk`>%s",$last);
			// Looks at 5000 rows at most per query, so a huge table cannot run into a time limit.
			if($stop===false)$stop=$wpdb->get_var("SELECT `$pk` FROM `$t` WHERE $min ORDER BY `$pk` LIMIT 1 OFFSET 4999");
			$rows=$wpdb->get_results("SELECT $sel FROM `$t` WHERE $min".($stop===null?'':$wpdb->prepare(" AND `$pk`<=%s",$stop))." AND $or ORDER BY `$pk` LIMIT 40");
			foreach($rows as $row){
				$n=velocity_media_row($t,$pk,$cols,$row,$back,false);
				if($n===null&&($row=$wpdb->get_row($wpdb->prepare("SELECT $sel FROM `$t` WHERE `$pk`=%s",$row->$pk))))$n=velocity_media_row($t,$pk,$cols,$row,$back,true);
				$r['worked']+=(int)$n;
				if($row)$last=(string)$row->$pk;}
			if(count($rows)===40)continue;
			if($stop===null)break;
			$last=(string)$stop;
			$stop=false;}}
	$r['cursor']='';
	// After an undo the pass is due again, unless the images are changed back too.
	velocity_media_state(['links'=>(int)$back,'linked'=>(int)!$back]);
	velocity_media_fresh();
	return $r;}

/** Lines for .htaccess: the same address answers with the WebP neighbour if the browser can show it. */
function velocity_webp_rules(){
	return ['<IfModule mod_rewrite.c>','RewriteEngine On','RewriteCond %{HTTP_ACCEPT} image/webp','RewriteCond %{REQUEST_FILENAME}.webp -f','RewriteRule \.(?:jpe?g|png)$ %{REQUEST_URI}.webp [NC,T=image/webp,E=VELOCITY_WEBP:1,L]','</IfModule>','<IfModule mod_headers.c>','<FilesMatch "(?i)\.(?:jpe?g|png)(?:\.webp)?$">','Header merge Vary Accept','</FilesMatch>','</IfModule>','<IfModule mod_mime.c>','AddType image/webp .webp','</IfModule>'];}

/** The same for Nginx, which only the server owner can add. */
function velocity_webp_nginx(){
	$p=preg_quote((string)wp_parse_url(velocity_media_dir()[1],PHP_URL_PATH));
	return "# In the http block:\nmap \$http_accept \$velocity_webp {\n  default \"\";\n  \"~*image/webp\" \".webp\";\n}\n# In the server block, above other rules for images:\nlocation ~* \"^$p/.+\\.(?:jpe?g|png)$\" {\n  expires 1y;\n  add_header Vary Accept;\n  try_files \$uri\$velocity_webp \$uri =404;\n}";}
