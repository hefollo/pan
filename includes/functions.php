<?php
require_once __DIR__.'/space.php';
require_once __DIR__.'/ai_moderation.php';
/*
 * 之前没有设置任何超时：一旦对方接口（快捷登录接口、IP归属地接口）不通或者很慢，
 * curl 会一直挂着占住 PHP 进程，用户多点几次就把进程池占满，整站跟着卡死。
 * 这几个调用都是取一小段 JSON，给一个默认上限足够用；确实需要更久的调用可以自己传 $timeout。
 */
function get_curl($url, $post=0, $referer=0, $cookie=0, $header=0, $ua=0, $nobaody=0, $timeout=15, $ssl_verify=false)
{
	$ch = curl_init();
	curl_setopt($ch, CURLOPT_URL, $url);
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
	curl_setopt($ch, CURLOPT_TIMEOUT, max(5, intval($timeout)));
	/*
	 * 默认不校验证书是这套程序一直以来的行为（有些存储/登录接口用的是自签证书），
	 * 但支付相关的请求必须校验：不校验的话，能插到中间的人可以冒充支付宝，
	 * 把一份真实的“已支付”响应重放给我们，签名是真的，验签照样过。
	 */
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $ssl_verify ? true : false);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $ssl_verify ? 2 : false);
	$httpheader[] = "Accept: */*";
	$httpheader[] = "Accept-Encoding: gzip,deflate,sdch";
	$httpheader[] = "Accept-Language: zh-CN,zh;q=0.8";
	$httpheader[] = "Connection: close";
	curl_setopt($ch, CURLOPT_HTTPHEADER, $httpheader);
	if ($post) {
		curl_setopt($ch, CURLOPT_POST, 1);
		curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
	}
	if ($header) {
		curl_setopt($ch, CURLOPT_HEADER, true);
	}
	if ($cookie) {
		curl_setopt($ch, CURLOPT_COOKIE, $cookie);
	}
	if($referer){
		curl_setopt($ch, CURLOPT_REFERER, $referer);
	}
	if ($ua) {
		curl_setopt($ch, CURLOPT_USERAGENT, $ua);
	}
	else {
		curl_setopt($ch, CURLOPT_USERAGENT, "Mozilla/5.0 (Linux; U; Android 4.0.4; es-mx; HTC_One_X Build/IMM76D) AppleWebKit/534.30 (KHTML, like Gecko) Version/4.0");
	}
	if ($nobaody) {
		curl_setopt($ch, CURLOPT_NOBODY, 1);
	}
	curl_setopt($ch, CURLOPT_ENCODING, "gzip");
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
	$ret = curl_exec($ch);
	curl_close($ch);
	return $ret;
}
/*
 * 取访问者 IP。$type 对应后台「用户IP地址设置」：
 *   0 X-Forwarded-For（老行为，头可以伪造，只适合前面是自己可控的反代）
 *   1 X-Real-IP
 *   2 REMOTE_ADDR（直连时最准）
 *   3 自动校验来源：只认站长指定的反向代理传来的地址，以及请求确实来自 CF 的 IP 段时的
 *     CF-Connecting-IP，否则一律用 REMOTE_ADDR —— 套了 CF、或前面有自己的反向代理的站点应该用这个
 *
 * 四种方式都支持 IPv6：原来只匹配 IPv4，CF 转发过来的 IPv6 用户会识别不出来，
 * 退回 REMOTE_ADDR 变成 CF 边缘节点的地址，所有 IPv6 用户被算成同一个人。
 */
function real_ip($type=0){
	$remote = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';

	if($type >= 3)return trusted_client_ip();
	if($type >= 2)return $remote !== '' ? $remote : '0.0.0.0';

	if($type <= 0){
		//X-Forwarded-For 是「客户端, 代理1, 代理2」的链，最左边那个才是访问者
		if(!empty($_SERVER['HTTP_X_FORWARDED_FOR'])){
			foreach(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']) as $item){
				$item = trim($item);
				//去掉 IPv6 的方括号写法和端口号
				if(substr($item, 0, 1) === '[' && strpos($item, ']') !== false){
					$item = substr($item, 1, strpos($item, ']') - 1);
				}
				if(filter_var($item, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)){
					return $item;
				}
			}
		}
		if(!empty($_SERVER['HTTP_CLIENT_IP']) && filter_var($_SERVER['HTTP_CLIENT_IP'], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)){
			return $_SERVER['HTTP_CLIENT_IP'];
		}
	}
	if(!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && filter_var($_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP)){
		return $_SERVER['HTTP_CF_CONNECTING_IP'];
	}
	if(!empty($_SERVER['HTTP_X_REAL_IP']) && filter_var($_SERVER['HTTP_X_REAL_IP'], FILTER_VALIDATE_IP)){
		return $_SERVER['HTTP_X_REAL_IP'];
	}
	return $remote !== '' ? $remote : '0.0.0.0';
}

/*
 * 限流用的统计维度。
 *
 * IPv4 用完整地址；IPv6 用 /64 前缀 —— 一个家庭宽带会分到一整个 /64，
 * 里面每台设备、甚至每次连接的地址都不一样，按完整地址限流等于没限。
 * 结果是规范化过的字符串，可以直接存库和比较。
 */
function client_ip_key($ip = null){
	if($ip === null){
		global $clientip;
		$ip = $clientip;
	}
	$bin = @inet_pton($ip);
	if($bin === false)return (string)$ip;
	if(strlen($bin) === 4)return $ip;              //IPv4 原样
	//IPv6：后 64 位清零，取 /64 前缀
	$prefix = substr($bin, 0, 8).str_repeat(chr(0), 8);
	$text = @inet_ntop($prefix);
	return $text === false ? $ip : $text.'/64';
}

function get_ip_city($ip)
{
	$url = 'http://whois.pconline.com.cn/ipJson.jsp?json=true&ip=';
	$city = get_curl($url . $ip);
	$city = mb_convert_encoding($city, "UTF-8", "GB2312");
	$city = json_decode($city, true);
	if ($city['city']) {
		$location = $city['pro'].$city['city'];
	} else {
		$location = $city['pro'];
	}
	if($location){
		return $location;
	}else{
		return false;
	}
}
function daddslashes($string) {
	if(is_array($string)) {
		foreach($string as $key => $val) {
			$string[$key] = daddslashes($val);
		}
	} else {
		$string = addslashes($string);
	}
	return $string;
}

function strexists($string, $find) {
	return !(strpos($string, $find) === FALSE);
}

function dstrpos($string, $arr) {
	if(empty($string)) return false;
	foreach((array)$arr as $v) {
		if(strpos($string, $v) !== false) {
			return true;
		}
	}
	return false;
}

function checkmobile() {
	$useragent = strtolower($_SERVER['HTTP_USER_AGENT']);
	$ualist = array('android', 'midp', 'nokia', 'mobile', 'iphone', 'ipod', 'blackberry', 'windows phone');
	if((dstrpos($useragent, $ualist) || strexists($_SERVER['HTTP_ACCEPT'], "VND.WAP") || strexists($_SERVER['HTTP_VIA'],"wap")))
		return true;
	else
		return false;
}
function authcode($string, $operation = 'DECODE', $key = '', $expiry = 0) {
	$ckey_length = 4;
	$key = md5($key);
	$keya = md5(substr($key, 0, 16));
	$keyb = md5(substr($key, 16, 16));
	$keyc = $ckey_length ? ($operation == 'DECODE' ? substr($string, 0, $ckey_length): substr(md5(microtime()), -$ckey_length)) : '';
	$cryptkey = $keya.md5($keya.$keyc);
	$key_length = strlen($cryptkey);
	$string = $operation == 'DECODE' ? base64_decode(substr($string, $ckey_length)) : sprintf('%010d', $expiry ? $expiry + time() : 0).substr(md5($string.$keyb), 0, 16).$string;
	$string_length = strlen($string);
	$result = '';
	$box = range(0, 255);
	$rndkey = array();
	for($i = 0; $i <= 255; $i++) {
		$rndkey[$i] = ord($cryptkey[$i % $key_length]);
	}
	for($j = $i = 0; $i < 256; $i++) {
		$j = ($j + $box[$i] + $rndkey[$i]) % 256;
		$tmp = $box[$i];
		$box[$i] = $box[$j];
		$box[$j] = $tmp;
	}
	for($a = $j = $i = 0; $i < $string_length; $i++) {
		$a = ($a + 1) % 256;
		$j = ($j + $box[$a]) % 256;
		$tmp = $box[$a];
		$box[$a] = $box[$j];
		$box[$j] = $tmp;
		$result .= chr(ord($string[$i]) ^ ($box[($box[$a] + $box[$j]) % 256]));
	}
	if($operation == 'DECODE') {
		if(((int)substr($result, 0, 10) == 0 || (int)substr($result, 0, 10) - time() > 0) && substr($result, 10, 16) == substr(md5(substr($result, 26).$keyb), 0, 16)) {
			return substr($result, 26);
		} else {
			return '';
		}
	} else {
		return $keyc.str_replace('=', '', base64_encode($result));
	}
}

function random($length, $numeric = 0) {
	$seed = base_convert(md5(microtime().$_SERVER['DOCUMENT_ROOT']), 16, $numeric ? 10 : 35);
	$seed = $numeric ? (str_replace('0', '', $seed).'012340567890') : ($seed.'zZ'.strtoupper($seed));
	$hash = '';
	$max = strlen($seed) - 1;
	for($i = 0; $i < $length; $i++) {
		$hash .= $seed[mt_rand(0, $max)];
	}
	return $hash;
}
function showmsg($content = '未知的异常',$type = 4,$back = false)
{
switch($type)
{
case 1:
	$panel="success";
break;
case 2:
	$panel="info";
break;
case 3:
	$panel="warning";
break;
case 4:
	$panel="danger";
break;
}

echo '<div class="panel panel-'.$panel.'">
	  <div class="panel-heading">
		<h3 class="panel-title">提示信息</h3>
		</div>
		<div class="panel-body">';
echo $content;

if ($back) {
	echo '<hr/><a href="'.$back.'"><< 返回上一页</a>';
}
else
	echo '<hr/><a href="javascript:history.back(-1)"><< 返回上一页</a>';

echo '</div>
	</div>';
	exit;
}

/*
 * 全站通用提示页。
 *
 * 它可能在很早的时候被调用（比如 common.php 里还没装完站就报缺 install.lock），
 * 所以 $conf 和外观相关的函数都要先探一下再用，探不到就退回 CSS 变量的默认值，
 * 任何情况下都不会变成裸页。
 *
 * 配色不自己写死：整页挂 body.theme-<当前外观> 并引站点样式表，
 * 拿到的就是这套外观真正在用的 --page-bg / --surface / --text / --primary，
 * 后台改过的自定义换色和渐变也一起输出，跟前台完全一致。
 * 结构和 404.html 是一套（errorpage-*），那边是静态文件不能跑 PHP，只能各留一份。
 *
 * $msg 允许带 HTML：好几个调用点会传 <h2>/<ul> 这类排版。
 * $actions 是底部按钮，每项 ['text'=>, 'href'=>, 'primary'=>bool]；
 * 不传就是「返回上一页 + 返回首页」，传空数组表示一个都不要。
 */
function sysmsg($msg = '未知的异常', $title = '站点提示信息', $actions = null) {
	global $conf, $siteurl;

	//当前外观。函数或样式表缺一个就当没有外观，页面走 CSS 变量里的默认蓝白配色
	$theme = '';
	$body_class = '';
	if(function_exists('site_theme_keys') && defined('ROOT') && is_file(ROOT.'assets/css/style.css')){
		$theme = isset($conf['site_theme']) ? $conf['site_theme'] : default_site_theme();
		if(!in_array($theme, site_theme_keys(), true))$theme = default_site_theme();
		$body_class = function_exists('theme_chain_classes') ? theme_chain_classes($theme, 'theme-') : 'theme-'.$theme;
		//布局型外观的配色变量同样定义在 body.theme-* 上，layout-theme 只是结构类，
		//这里没有侧栏和导航条，跟着挂上是为了和 404.html 保持一致
		if(in_array($theme, layout_theme_keys(), true))$body_class .= ' layout-theme';
	}
	//站点根地址。装在子目录里时 '/assets/...' 会指错地方，所以优先用 common.php 算好的 $siteurl
	$base = (isset($siteurl) && $siteurl !== '') ? $siteurl : '/';
	$sitename = (isset($conf['title']) && $conf['title'] !== '') ? $conf['title'] : '';
	//「参数错误」这种一句话的提示居中，跟标题对齐才好看；
	//带段落、列表、小标题的长文必须左对齐，居中排出来没法读
	$body_class_text = preg_match('/<(p|ul|ol|h[1-6]|div|table|pre|blockquote)\b/i', $msg) ? '' : ' errorpage-body-center';

	if($actions === null){
		$actions = [
			['text'=>'返回上一页', 'href'=>'javascript:history.back(-1)', 'primary'=>true],
			['text'=>'返回首页', 'href'=>$base],
		];
	}
	$data = [
		'title_html' => strip_tags($title),
		'icon_html' => site_icon_tags($base),
		'base' => $base,
		//后台给这套外观单独配过颜色才有输出，没配就都是空串
		'recolor_html' => ($theme !== '' && function_exists('theme_recolor_tag')) ? theme_recolor_tag($theme, 'front', $base).theme_gradient_style($theme) : '',
		'body_class' => $body_class,
		'sitename' => $sitename,
		'body_class_text' => $body_class_text,
		'msg_html' => $msg,
		'actions' => [],
	];
	foreach($actions ? $actions : [] as $a){
		if(!is_array($a) || !isset($a['text']))continue;
		$data['actions'][] = ['text'=>$a['text'], 'href'=>isset($a['href']) ? $a['href'] : $base, 'primary'=>!empty($a['primary'])];
	}
	$data['has_actions'] = !empty($actions);
	/*
	 * 页面是主题可覆盖的模板 shell/sysmsg（DEC-20261025-003）。这一页是各种出错时的兜底，
	 * 模板引擎本身出了问题（文件没传全之类）也得能显示，所以失败时退回一个最简页面。
	 */
	$html = '';
	if(function_exists('theme_tpl_render')){
		try{
			$html = theme_tpl_render('shell/sysmsg', $data, $theme !== '' ? $theme : default_site_theme());
		}catch(\Throwable $e){
			$html = '';
		}
	}
	if($html === ''){
		$html = '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><title>'.strip_tags($title).'</title></head><body><h1>'.strip_tags($title).'</h1><div>'.$msg.'</div></body></html>';
	}
	echo $html;
	exit;
}

/*
 * 账号被停用时的整页提示。
 *
 * 原来只有「当前用户已被禁止登录」一句，看到的人既不知道为什么、也不知道能做什么，
 * 只会反复去点登录。这里把三件事说清楚：现在是什么状态、可能是什么原因、下一步找谁。
 * UID 单独拎出来放，是因为申诉时站长要靠它在用户管理里定位到人。
 *
 * 不给「返回上一页」：上一页就是登录跳转，点回去会再走一遍第三方授权又弹回这里。
 */
function user_blocked_msg($userrow){
	global $siteurl;
	$uid = isset($userrow['uid']) ? intval($userrow['uid']) : 0;
	$nick = isset($userrow['nickname']) ? trim((string)$userrow['nickname']) : '';

	$note = '<b>账号 UID：'.$uid.'</b>';
	if($nick !== '')$note .= '<br/>昵称：'.htmlspecialchars($nick, ENT_QUOTES, 'UTF-8');
	$note .= '<br/>申诉时请把这个 UID 一起发给管理员。';

	$msg = '<p>这个账号已被本站管理员停用，暂时无法登录，也不能继续上传或管理文件。</p>'
		.'<div class="errorpage-note">'.$note.'</div>'
		.'<h3>可能的原因</h3>'
		.'<ul>'
		.'<li>上传或分享的内容被判定违反了本站规定；</li>'
		.'<li>收到他人举报，经人工复核后确认属实；</li>'
		.'<li>账号存在异常操作，例如批量刷量、恶意占用空间。</li>'
		.'</ul>'
		.'<h3>接下来可以做什么</h3>'
		.'<p>如果你认为这是误判，请联系站点管理员申诉并附上上面的 UID。管理员解除停用后，重新登录即可继续使用，<b>停用期间你已上传的文件不会被删除</b>。</p>';

	sysmsg($msg, '账号已被停用', [['text'=>'返回首页', 'href'=>(isset($siteurl) && $siteurl !== '') ? $siteurl : '/', 'primary'=>true]]);
}

if(!function_exists("is_https")){
	function is_https() {
		if(isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443){
			return true;
		}elseif(isset($_SERVER['HTTPS']) && (strtolower($_SERVER['HTTPS']) == 'on' || $_SERVER['HTTPS'] == '1')){
			return true;
		}elseif(isset($_SERVER['HTTP_X_CLIENT_SCHEME']) && $_SERVER['HTTP_X_CLIENT_SCHEME'] == 'https'){
			return true;
		}elseif(isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https'){
			return true;
		}elseif(isset($_SERVER['REQUEST_SCHEME']) && $_SERVER['REQUEST_SCHEME'] == 'https'){
			return true;
		}elseif(isset($_SERVER['HTTP_EWS_CUSTOME_SCHEME']) && $_SERVER['HTTP_EWS_CUSTOME_SCHEME'] == 'https'){
			return true;
		}
		return false;
	}
}

function checkRefererHost(){
	if(!$_SERVER['HTTP_REFERER'])return false;
	$url_arr = parse_url($_SERVER['HTTP_REFERER']);
	$http_host = $_SERVER['HTTP_HOST'];
	if(strpos($http_host,':'))$http_host = substr($http_host, 0, strpos($http_host, ':'));
	return $url_arr['host'] === $http_host;
}

function checkIfActive($string) {
	$array=explode(',',$string);
	$php_self=substr($_SERVER['REQUEST_URI'],strrpos($_SERVER['REQUEST_URI'],'/')+1,strrpos($_SERVER['REQUEST_URI'],'.')-strrpos($_SERVER['REQUEST_URI'],'/')-1);
	if (in_array($php_self,$array)){
		return 'active';
	}elseif (isset($_GET['m']) && in_array($_GET['m'],$array)){
		return 'active';
	}else
		return null;
}

function getAllSetting() {
	global $DB;
	$conf = array();
	$result = $DB->getAll("SELECT * FROM pre_config");
	foreach($result as $row){
		//cache 和 update_cache（每个更新源一份：update_cache、update_cache_gitea）都是几十 KB 的内部缓存，
		//没有任何页面当配置项读，放进 $conf 只会让每一个请求（包括每一次下载）都多背一份，跳过
		if($row['k']=='cache' || strpos($row['k'], 'update_cache')===0) continue;
		$conf[ $row['k'] ] = $row['v'];
	}
	return $conf;
}
function getSetting($k){
	global $DB;
	return $DB->getColumn("SELECT v FROM pre_config WHERE k=:k LIMIT 1", [':k'=>$k]);
}

/* ===== 用户上传 API 密钥 ===== */

function api_auth_mode(){
	//原来有 public / user / vip 三种访问模式，现在谁能用上传 API 由会员等级决定：
	//游客等级带「上传 API」就等于允许匿名上传。这里只为还在读它的地方保留一个等价的返回值
	$guest = level_builtin(1);
	return intval($guest['api']) === 1 ? 'public' : 'user';
}

function api_key_limit(){
	global $conf;
	$value = isset($conf['api_key_limit']) ? intval($conf['api_key_limit']) : 5;
	return max(1, min(20, $value));
}

function api_key_default_expire_days(){
	global $conf;
	$value = isset($conf['api_key_expire_days']) ? intval($conf['api_key_expire_days']) : 365;
	return max(0, min(3650, $value));
}

function api_key_hash($key){
	return hash_hmac('sha256', (string)$key, SYS_KEY);
}

function api_request_token(){
	$header = '';
	if(!empty($_SERVER['HTTP_AUTHORIZATION']))$header = trim($_SERVER['HTTP_AUTHORIZATION']);
	elseif(!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION']))$header = trim($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
	if($header !== '' && preg_match('/^Bearer\s+(.+)$/i', $header, $match))return trim($match[1]);
	return !empty($_SERVER['HTTP_X_API_KEY']) ? trim($_SERVER['HTTP_X_API_KEY']) : '';
}

function normalize_api_ip_list($value, &$error = ''){
	$error = '';
	$items = preg_split('/[|,\s]+/', trim((string)$value), -1, PREG_SPLIT_NO_EMPTY);
	$result = [];
	foreach($items as $item){
		$parts = explode('/', $item, 2);
		if(filter_var($parts[0], FILTER_VALIDATE_IP) === false){ $error = 'IP 白名单中包含无效地址：'.$item; return ''; }
		if(isset($parts[1])){
			if($parts[1] === '' || !ctype_digit($parts[1])){ $error = 'CIDR 格式不正确：'.$item; return ''; }
			$max = strpos($parts[0], ':') !== false ? 128 : 32;
			if(intval($parts[1]) < 0 || intval($parts[1]) > $max){ $error = 'CIDR 前缀超出范围：'.$item; return ''; }
			$item = $parts[0].'/'.intval($parts[1]);
		}else{
			$item = $parts[0];
		}
		$result[] = $item;
	}
	return implode('|', array_values(array_unique($result)));
}

function api_ip_allowed($ip, $whitelist){
	$whitelist = trim((string)$whitelist);
	if($whitelist === '')return true;
	$ip_binary = @inet_pton((string)$ip);
	foreach(explode('|', $whitelist) as $rule){
		if(strpos($rule, '/') !== false){
			if(ip_in_cidr($ip, $rule))return true;
		}else{
			$rule_binary = @inet_pton($rule);
			if($ip_binary !== false && $rule_binary !== false && hash_equals($rule_binary, $ip_binary))return true;
		}
	}
	return false;
}

function create_user_api_key($uid, $name, $allow_ip = '', $expire_days = null){
	global $DB;
	$uid = intval($uid);
	$name = trim(strip_tags((string)$name));
	if($uid <= 0 || $name === '')return ['ok'=>false, 'msg'=>'请填写密钥名称'];
	$user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid'=>$uid]);
	if(!$user || intval($user['enable']) !== 1)return ['ok'=>false, 'msg'=>'账号不存在或已被停用'];
	$level = user_level($user);
	if(!level_is_admin($level) && empty($level['api']))return ['ok'=>false, 'msg'=>'当前账号的会员等级不能使用上传接口'];
	$name_length = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
	if($name_length > 32)return ['ok'=>false, 'msg'=>'密钥名称不能超过 32 个字'];
	$error = '';
	$allow_ip = normalize_api_ip_list($allow_ip, $error);
	if($error !== '')return ['ok'=>false, 'msg'=>$error];
	$count = intval($DB->getColumn("SELECT count(*) FROM pre_api_key WHERE uid=:uid", [':uid'=>$uid]));
	if($count >= api_key_limit())return ['ok'=>false, 'msg'=>'每个账号最多创建 '.api_key_limit().' 把 API 密钥'];
	$expire_days = $expire_days === null ? api_key_default_expire_days() : max(0, min(3650, intval($expire_days)));
	$expiretime = $expire_days > 0 ? date('Y-m-d H:i:s', strtotime('+'.$expire_days.' days')) : null;
	$key = 'pan_'.bin2hex(random_bytes(32));
	$ok = $DB->exec("INSERT INTO pre_api_key (`uid`,`name`,`key_prefix`,`key_hash`,`enable`,`allow_ip`,`expiretime`,`addtime`) VALUES (:uid,:name,:prefix,:hash,1,:allow_ip,:expiretime,NOW())", [
		':uid'=>$uid, ':name'=>$name, ':prefix'=>substr($key, 0, 12), ':hash'=>api_key_hash($key),
		':allow_ip'=>$allow_ip, ':expiretime'=>$expiretime
	]);
	if($ok === false)return ['ok'=>false, 'msg'=>'创建密钥失败['.$DB->error().']'];
	return ['ok'=>true, 'key'=>$key, 'id'=>$DB->lastInsertId(), 'expiretime'=>$expiretime];
}

function authenticate_user_api_key($key, $ip){
	global $DB;
	$key = trim((string)$key);
	if(!preg_match('/^pan_[a-f0-9]{64}$/i', $key))return ['ok'=>false, 'msg'=>'API 密钥格式不正确'];
	$row = $DB->getRow("SELECT * FROM pre_api_key WHERE key_hash=:hash LIMIT 1", [':hash'=>api_key_hash($key)]);
	if(!$row || intval($row['enable']) !== 1)return ['ok'=>false, 'msg'=>'API 密钥无效或已停用'];
	if(!empty($row['expiretime']) && strtotime($row['expiretime']) <= time())return ['ok'=>false, 'msg'=>'API 密钥已过期'];
	if(!api_ip_allowed($ip, $row['allow_ip']))return ['ok'=>false, 'msg'=>'当前 IP 不在该密钥的白名单中'];
	$user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid'=>intval($row['uid'])]);
	if(!$user || intval($user['enable']) !== 1)return ['ok'=>false, 'msg'=>'密钥所属账号不存在或已被停用'];
	if(empty($row['lasttime']) || strtotime($row['lasttime']) < time() - 60){
		$DB->exec("UPDATE pre_api_key SET lasttime=NOW(),lastip=:ip WHERE id=:id", [':ip'=>$ip, ':id'=>intval($row['id'])]);
	}
	return ['ok'=>true, 'key'=>$row, 'user'=>$user];
}
/* ===== 购买套餐 / 支付宝当面付 ===== */

/*
 * 购买功能是否可用：开关打开 + 支付参数配置完整 + 至少有一个上架套餐
 */
/*
 * 登录态里的会话校验串。
 *
 * 有密码的账号要把密码哈希也算进去：这样改完密码，其它设备上的登录态立刻失效。
 *
 * 原来的条件是 type==='mail'，现在快捷登录的账号也能给自己设密码，改成"只要有密码就算进去"。
 * 没设过密码的账号取到的仍然是空串，老 cookie 一个都不会掉线。
 *
 * 注意 $row 必须是 pre_user 里那一行本身（主身份）：一个账号可以绑多种登录方式，
 * 但会话串只认主身份的 type/openid，用绑定表里的身份算会对不上。
 */
function user_session_hash($row){
	global $password_hash;
	$pwd = !empty($row['password']) ? $row['password'] : '';
	return md5($row['type'].$row['openid'].$pwd.$password_hash);
}

/*
 * ===== 账号绑定 =====
 *
 * pre_user.type/openid 是注册时用的那套身份（主身份），后来绑上去的存在 pre_user_bind。
 * 主身份不允许解绑：会话串是拿它算的，解掉等于把自己锁在门外，
 * 也因此"至少保留一种登录方式"这条约束天然成立，不用另外判断。
 */
function bindable_login_types(){
	global $conf;
	//没配接口地址就不是"能绑"，判断口径和登录页的 $has_oauth 保持一致
	if(empty($conf['login_apiurl']) || empty($conf['login_appid']) || empty($conf['login_appkey'])) return [];
	$types = [];
	if(!empty($conf['login_qq'])) $types['qq'] = 'QQ';
	if(!empty($conf['login_wx'])) $types['wx'] = '微信';
	return $types;
}

function login_type_name($type){
	$names = ['qq'=>'QQ', 'wx'=>'微信', 'mail'=>'邮箱'];
	return isset($names[$type]) ? $names[$type] : $type;
}

/*
 * 快捷登录按钮外观（后台「用户登录设置」）：每种方式可以改按钮底色、图标颜色和图标，
 * 全部留空就是原来的样子（底色跟外观走 + Font Awesome 图标）。不改数据库，存在 pre_config。
 * 图标可以填 Font Awesome 4 的图标名（fa-xxx），也可以填图片地址（http(s):// 或站内相对路径）。
 */
function login_btn_defaults(){
	return [
		'qq' => ['title'=>'QQ 登录', 'class'=>'btn-info', 'icon'=>'fa-qq', 'preview'=>'#12b7f5'],
		'wx' => ['title'=>'微信登录', 'class'=>'btn-success', 'icon'=>'fa-wechat', 'preview'=>'#07c160'],
	];
}

function login_btn_setting_keys(){
	$keys = [];
	foreach(array_keys(login_btn_defaults()) as $type){
		$keys[] = 'login_'.$type.'_color';
		$keys[] = 'login_'.$type.'_icon_color';
		$keys[] = 'login_'.$type.'_icon';
	}
	return $keys;
}

/*
 * 保存前规范化：颜色只收 #RGB / #RRGGBB；图标只收 fa- 图标名、http(s) 地址或站内相对路径。
 * 不合格返回 false 并给出原因，由保存接口整单拒绝，免得站长以为存上了。
 * 前台输出时还会再转义一次，这里主要是挡住写进 style / src 里会出问题的东西。
 */
function login_btn_normalize($k, $v, &$err = null){
	$v = trim((string)$v);
	if($v === '')return '';
	if(substr($k, -6) === '_color'){
		if(preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $v))return strtolower($v);
		$err = '按钮颜色要填 #RGB 或 #RRGGBB 形式的颜色值，例如 #12b7f5';
		return false;
	}
	//允许把 Font Awesome 的完整写法「fa fa-xxx」原样粘进来
	if(preg_match('/^(?:fa\s+)?(fa-[a-z0-9-]+)$/i', $v, $m))return strtolower($m[1]);
	if(preg_match('#^https?://[^\s"\'<>\\\\]+$#i', $v))return $v;
	if(strpos($v, '//') !== 0 && strpos($v, '..') === false && preg_match('#^/?[a-z0-9_\-./]+$#i', $v))return $v;
	$err = '自定义图标要填 Font Awesome 图标名（如 fa-comments）、http(s):// 开头的图片地址或站内相对路径';
	return false;
}

//按底色挑图标颜色：只改了底色、没指定图标颜色时，免得浅底配白图标看不见
function login_btn_contrast($hex){
	$hex = ltrim($hex, '#');
	if(strlen($hex) === 3)$hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
	$r = hexdec(substr($hex, 0, 2)); $g = hexdec(substr($hex, 2, 2)); $b = hexdec(substr($hex, 4, 2));
	return ($r * 299 + $g * 587 + $b * 114) / 1000 > 160 ? '#1f2937' : '#ffffff';
}

//登录页的快捷登录按钮。外观 CSS 给 btn-info / btn-success 的底色带了 !important，内联样式也得带
function login_btn_html($type){
	global $conf;
	$defs = login_btn_defaults();
	if(!isset($defs[$type]))return '';
	$def = $defs[$type];
	$get = function($k) use ($conf){
		$v = isset($conf[$k]) ? $conf[$k] : '';
		$ok = login_btn_normalize($k, $v);
		return $ok === false ? '' : $ok;
	};
	$bg = $get('login_'.$type.'_color');
	$fg = $get('login_'.$type.'_icon_color');
	$icon = $get('login_'.$type.'_icon');
	if($fg === '' && $bg !== '')$fg = login_btn_contrast($bg);
	$style = '';
	if($bg !== '')$style .= 'background:'.$bg.'!important;border-color:'.$bg.'!important;';
	if($fg !== '')$style .= 'color:'.$fg.'!important;';
	if($icon === '')$icon = $def['icon'];
	$is_img = strpos($icon, 'fa-') !== 0;
	if(!$is_img){
		$inner = '<i class="fa '.htmlspecialchars($icon, ENT_QUOTES, 'UTF-8').'"></i>';
	}else{
		$inner = '<img class="loginbtn-img" src="'.htmlspecialchars($icon, ENT_QUOTES, 'UTF-8').'" alt="">';
	}
	return '<a href="javascript:connect(\''.$type.'\')" class="btn '.$def['class'].' btn-fab loginbtn'.($is_img ? ' has-img' : '').'" title="'.$def['title'].'"'
		.($style !== '' ? ' style="'.$style.'"' : '').'>'.$inner.'</a>';
}

/*
 * 按登录方式找账号：先查主身份，再查绑定表。登录入口都要走这里，
 * 否则绑过去的身份登不进来。
 */
function find_user_by_identity($type, $openid){
	global $DB;
	$row = $DB->getRow("SELECT * FROM pre_user WHERE type=:t AND openid=:o LIMIT 1", [':t'=>$type, ':o'=>$openid]);
	if($row)return $row;
	$uid = $DB->getColumn("SELECT uid FROM pre_user_bind WHERE type=:t AND openid=:o LIMIT 1", [':t'=>$type, ':o'=>$openid]);
	if(!$uid)return false;
	$row = $DB->getRow("SELECT * FROM pre_user WHERE uid=:u LIMIT 1", [':u'=>intval($uid)]);
	return $row ? $row : false;
}

/*
 * 某个账号已绑定的身份列表（不含主身份）
 */
function user_bind_list($uid){
	global $DB;
	$rows = $DB->getAll("SELECT * FROM pre_user_bind WHERE uid=".intval($uid)." ORDER BY id ASC");
	return is_array($rows) ? $rows : [];
}

/*
 * 账号的全部登录方式，主身份排第一，统一成同一种结构给界面用
 */
function user_identities($row){
	$list = [[
		'type' => $row['type'],
		'openid' => $row['openid'],
		'primary' => true,
		'addtime' => isset($row['addtime']) ? $row['addtime'] : '',
	]];
	foreach(user_bind_list($row['uid']) as $b){
		$list[] = [
			'type' => $b['type'],
			'openid' => $b['openid'],
			'primary' => false,
			'addtime' => $b['addtime'],
		];
	}
	return $list;
}

/*
 * 这个账号有没有某种登录方式（主身份或绑定都算）
 */
function user_has_login_type($row, $type){
	foreach(user_identities($row) as $i){
		if($i['type'] === $type)return true;
	}
	return false;
}

/*
 * 这个身份是不是已经被别人占了。$exclude_uid 传当前账号，
 * 这样"我自己已经绑过了"和"被别人绑走了"能分开提示。
 */
function identity_owner_uid($type, $openid){
	$row = find_user_by_identity($type, $openid);
	return $row ? intval($row['uid']) : 0;
}

/*
 * 账号被删掉时要把绑定行一起清掉：identity 上是唯一索引，
 * 留着孤儿行会让那个 QQ / 邮箱以后再也绑不上任何账号。
 */
function delete_user_binds($uid){
	global $DB;
	return $DB->exec("DELETE FROM pre_user_bind WHERE uid=:u", [':u'=>intval($uid)]);
}

/*
 * 邮箱归一化：统一小写去空格。
 * 不做 Gmail 那种去点号/去 +别名 的处理——那会让用户觉得"我明明填的是另一个邮箱"，
 * 而且对 QQ、163 这些国内邮箱本来就不适用。
 */
function normalize_email($email){
	return strtolower(trim((string)$email));
}

/*
 * 邮箱注册是否可用：开关打开 + 至少有一个发信通道配好了
 */
function is_mail_reg_open(){
	global $conf;
	if(empty($conf['mail_reg_open']))return false;
	if(empty($conf['userlogin']))return false;
	return is_mail_ready();
}


/*
 * 站里有没有邮箱账号（注册时用邮箱的、以及快捷登录后来绑了邮箱的，都算）。
 * 结果在会话里缓存 5 分钟，不用每次打开登录页都查两次表。
 *
 * 关掉注册之后，邮箱登录入口和找回密码入口都要靠它：新人不再进来，
 * 但老用户还得能登录、能把密码找回来。
 */
function has_mail_user(){
	global $DB;
	if(isset($_SESSION['has_mail_user']) && isset($_SESSION['has_mail_user_time']) && $_SESSION['has_mail_user_time'] + 300 > time()){
		return (bool)$_SESSION['has_mail_user'];
	}
	$has = ($DB->getColumn("SELECT uid FROM pre_user WHERE type='mail' LIMIT 1")
		|| $DB->getColumn("SELECT uid FROM pre_user_bind WHERE type='mail' LIMIT 1")) ? true : false;
	$_SESSION['has_mail_user'] = $has;
	$_SESSION['has_mail_user_time'] = time();
	return $has;
}

/*
 * 找回密码是否可用。
 *
 * 门槛故意不跟着 mail_reg_open 走：关掉注册只是不再收新用户，
 * 已经注册的人仍然要能把密码找回来，否则他们就被永久锁在门外了。
 * 相关决定：DEC-20260919-003。
 */
function is_mail_reset_open(){
	global $conf;
	if(empty($conf['userlogin']))return false;
	if(!is_mail_ready())return false;
	return has_mail_user();
}
/*
 * 邮箱域名限制：旧设置默认黑名单，白名单只放行明确列出的完整域名。
 * 找回密码不套用注册白名单，避免切换后已有账号无法找回；原黑名单行为保留。
 */
function mail_domain_denied($email, $for_registration = true){
	global $conf;
	$allow_mode = isset($conf['mail_domain_mode']) && $conf['mail_domain_mode'] === 'allow';
	if($allow_mode && !$for_registration)return false;
	$key = $allow_mode ? 'mail_domain_allow' : 'mail_domain_deny';
	$list = isset($conf[$key]) ? trim($conf[$key]) : '';
	if($list === '')return $allow_mode;
	$at = strrpos($email, '@');
	if($at === false)return true;
	$domain = strtolower(trim(substr($email, $at + 1)));
	foreach(preg_split('/[\s,，;；]+/', $list) as $item){
		$item = strtolower(trim($item));
		if($item !== '' && $item === $domain)return !$allow_mode;
	}
	return $allow_mode;
}

// 写入发信记录之前就可能失败。只在 PHP 错误日志里记步骤和数据库错误号，不记录邮箱或验证码。
function mail_code_db_error($purpose, $step){
	global $DB;
	$errno = preg_match('/^\[(\d+)\]/', (string)$DB->error(), $match) ? $match[1] : 'unknown';
	error_log('[mail-code] purpose='.$purpose.' step='.$step.' db_errno='.$errno);
	return ['code'=>-1, 'msg'=>'验证码服务暂时不可用，请稍后重试或联系站长'];
}

/*
 * 发一封验证码邮件。
 *
 * 频率限制有三道：同邮箱的发送间隔、同邮箱每天上限、同 IP 每天上限。
 * 不做限制的话，别人可以拿这个接口当免费发信机去骚扰任意邮箱。
 *
 * 返回 ['code'=>0|-1, 'msg'=>...]
 */
function send_mail_code($email, $purpose, $uid = 0){
	global $DB, $conf;
	$email = normalize_email($email);
	if(!filter_var($email, FILTER_VALIDATE_EMAIL))return ['code'=>-1, 'msg'=>'邮箱格式不正确'];

	//限流用的是伪造不了的来源 IP，不是后台配置的那个展示用 IP
	$ip = trusted_client_ip();
	$interval = isset($conf['mail_send_interval']) ? max(0, intval($conf['mail_send_interval'])) : 60;
	$daily = isset($conf['mail_daily_limit']) ? intval($conf['mail_daily_limit']) : 10;
	$ip_daily = isset($conf['mail_ip_daily_limit']) ? intval($conf['mail_ip_daily_limit']) : 20;
	$hour_limit = isset($conf['mail_hour_limit']) ? intval($conf['mail_hour_limit']) : 50;
	$site_daily = isset($conf['mail_site_daily']) ? intval($conf['mail_site_daily']) : 200;

	if($interval > 0){
		// 子查询没有历史记录时返回 NULL，和查询失败的 false 分开。
		$last = $DB->getColumn("SELECT (SELECT addtime FROM pre_mailcode WHERE email=:e ORDER BY id DESC LIMIT 1)", [':e'=>$email]);
		if($last === false)return mail_code_db_error($purpose, 'interval');
		if($last && strtotime($last) + $interval > time()){
			$wait = strtotime($last) + $interval - time();
			return ['code'=>-1, 'msg'=>'验证码刚发过，请 '.$wait.' 秒后再试'];
		}
	}
	// 邮箱、IP 和站点限额合并统计，只查一次最近一天的记录。查询失败不能当做零次放行。
	if($daily > 0 || $ip_daily > 0 || $hour_limit > 0 || $site_daily > 0){
		$counts = $DB->getRow("SELECT COUNT(CASE WHEN email=:e THEN 1 END) AS email_count,
			COUNT(CASE WHEN ip=:ip THEN 1 END) AS ip_count,
			COUNT(CASE WHEN addtime > DATE_SUB(NOW(), INTERVAL 1 HOUR) THEN 1 END) AS hour_count,
			COUNT(*) AS day_count FROM pre_mailcode WHERE addtime > DATE_SUB(NOW(), INTERVAL 1 DAY)",
			[':e'=>$email, ':ip'=>$ip]);
		if(!$counts)return mail_code_db_error($purpose, 'limits');
		if($daily > 0 && $counts['email_count'] >= $daily)return ['code'=>-1, 'msg'=>'该邮箱今天的验证码次数已用完，请明天再试'];
		if($ip_daily > 0 && $counts['ip_count'] >= $ip_daily)return ['code'=>-1, 'msg'=>'当前网络今天的发送次数已用完，请明天再试'];
		if($hour_limit > 0 && $counts['hour_count'] >= $hour_limit)return ['code'=>-1, 'msg'=>'当前发信量已达上限，请稍后再试'];
		if($site_daily > 0 && $counts['day_count'] >= $site_daily)return ['code'=>-1, 'msg'=>'今天的发信量已达上限，请明天再试'];
	}

	$expire = isset($conf['mail_code_expire']) ? max(1, intval($conf['mail_code_expire'])) : 10;
	$code = str_pad(strval(random_int(0, 999999)), 6, '0', STR_PAD_LEFT);

	//同一用途的旧验证码先作废，避免用户拿着上一封的码来用
	if($DB->exec("UPDATE pre_mailcode SET used=1, status=3 WHERE email=:e AND purpose=:p AND used=0", [':e'=>$email, ':p'=>$purpose]) === false){
		return mail_code_db_error($purpose, 'invalidate');
	}

	$titles = ['register'=>'注册账号', 'reset'=>'找回密码', 'changemail'=>'更换邮箱', 'bindmail'=>'绑定邮箱'];
	$what = isset($titles[$purpose]) ? $titles[$purpose] : '验证邮箱';
	$site = isset($conf['title']) ? $conf['title'] : '本站';
	$subject = '【'.$site.'】'.$what.'验证码：'.$code;
	$html = '<div style="font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Arial,sans-serif;font-size:14px;color:#333;line-height:1.8">'
		.'<p>你正在'.htmlspecialchars($site, ENT_QUOTES, 'UTF-8').'进行<b>'.$what.'</b>操作，验证码是：</p>'
		.'<p style="margin:18px 0;font-size:30px;font-weight:700;letter-spacing:6px;color:#2563eb">'.$code.'</p>'
		.'<p>验证码 '.$expire.' 分钟内有效，请勿转发给他人。</p>'
		.'<p style="color:#888;font-size:12px;margin-top:20px">如果这不是你本人的操作，忽略这封邮件即可，你的账号不会有任何变化。</p>'
		.'</div>';

	/*
	 * 记录必须在发送之前落库：否则发送失败的请求不计入任何限制，
	 * 同一个邮箱可以无限次重试，每次都真去连一次 SMTP，直接把进程和邮件服务器压死。
	 */
	$id = $DB->insert('mailcode', [
		'email' => $email,
		'code' => $code,
		'purpose' => $purpose,
		'uid' => intval($uid),
		'ip' => $ip,
		'used' => 0,
		'trycount' => 0,
		'addtime' => 'NOW()',
		'expiretime' => date('Y-m-d H:i:s', time() + $expire * 60),
	]);
	if(!$id)return mail_code_db_error($purpose, 'insert');

	$mailer = mailer();
	$res = $mailer->send($email, $subject, $html);
	if(empty($res['ok'])){
		//没发出去的码直接作废，免得它挡住用户下一次重新获取；失败原因存进记录供后台排查
		$DB->exec("UPDATE pre_mailcode SET used=1, status=2, errmsg=:e WHERE id=:id",
			[':e'=>mb_substr((string)$res['msg'], 0, 250, 'UTF-8'), ':id'=>$id]);
		//完整的失败详情（含 SMTP 会话）另外写文件，那里面可能带服务器信息，不进数据库
		log_mail_error($email, $purpose, $res['msg'], $mailer->attempts());
		return ['code'=>-1, 'msg'=>'验证码发送失败，请稍后重试或联系站长'];
	}
	$DB->exec("UPDATE pre_mailcode SET sender=:s WHERE id=:id",
		[':s'=>isset($res['sender']) ? mb_substr($res['sender'], 0, 20, 'UTF-8') : '', ':id'=>$id]);
	//这张表现在兼作发信记录，保留 30 天再清，不然还没来得及查就被删了
	if(mt_rand(1, 20) === 1){
		$DB->exec("DELETE FROM pre_mailcode WHERE addtime < DATE_SUB(NOW(), INTERVAL 30 DAY)");
	}
	return ['code'=>0, 'msg'=>'验证码已发送到 '.$email.'，'.$expire.' 分钟内有效'];
}

/*
 * 校验验证码。校验通过会把它标记成已用，不能重复使用。
 * 输错累计 5 次直接作废，防止拿 6 位数字硬撞。
 */
/*
 * 校验验证码。
 *
 * $consume=false 表示只校验、先不作废：调用方后面还有别的校验（比如找回密码要判断
 * 新密码是不是和当前密码一样），那些校验失败时这张码必须还能再用一次，否则用户改一下
 * 密码重新提交就会撞上「请先获取验证码」——码在上一次失败里已经被吃掉了。
 * 真正生效之后由调用方自己调 consume_mail_code() 作废。
 *
 * 不作废也不会被拿来爆破：走到这一步说明码已经对了，攻击者手上必须先有正确的码；
 * 输错的那几次照样计 trycount，满 5 次仍然直接作废。
 */
function verify_mail_code($email, $code, $purpose, $consume = true){
	global $DB;
	$email = normalize_email($email);
	$code = trim((string)$code);
	if(!preg_match('/^[0-9]{6}$/', $code))return ['code'=>-1, 'msg'=>'验证码格式不正确'];

	$row = $DB->getRow("SELECT * FROM pre_mailcode WHERE email=:e AND purpose=:p AND used=0 ORDER BY id DESC LIMIT 1",
		[':e'=>$email, ':p'=>$purpose]);
	if(!$row)return ['code'=>-1, 'msg'=>'请先获取验证码'];
	if(strtotime($row['expiretime']) < time()){
		$DB->exec("UPDATE pre_mailcode SET used=1, status=3 WHERE id=:id", [':id'=>$row['id']]);
		return ['code'=>-1, 'msg'=>'验证码已过期，请重新获取'];
	}
	if(intval($row['trycount']) >= 5){
		$DB->exec("UPDATE pre_mailcode SET used=1, status=3 WHERE id=:id", [':id'=>$row['id']]);
		return ['code'=>-1, 'msg'=>'验证码错误次数过多，请重新获取'];
	}
	if(!hash_equals($row['code'], $code)){
		$DB->exec("UPDATE pre_mailcode SET trycount=trycount+1 WHERE id=:id", [':id'=>$row['id']]);
		return ['code'=>-1, 'msg'=>'验证码不正确'];
	}
	//用掉就作废；$consume=false 时留给调用方在真正生效之后再作废
	if($consume)consume_mail_code($row['id']);
	return ['code'=>0, 'msg'=>'验证通过', 'row'=>$row];
}

/*
 * 作废一张已经校验通过的验证码。配合 verify_mail_code($email,$code,$purpose,false) 使用：
 * 业务真正做完（比如密码已经落库）之后再调，中途失败的话码还留着，用户不用重新要一遍。
 */
function consume_mail_code($id){
	global $DB;
	return $DB->exec("UPDATE pre_mailcode SET used=1, status=1 WHERE id=:id", [':id'=>intval($id)]);
}

/*
 * 发信失败的详情写到临时目录，方便站长排查；前台只看到一句笼统的提示
 */
function log_mail_error($email, $purpose, $msg, $attempts){
	$file = sys_get_temp_dir().'/pan_mail_error.log';
	$text = date('Y-m-d H:i:s')."\t".$purpose."\t".$email."\t".$msg."\n";
	foreach((array)$attempts as $a){
		$text .= "    ".$a['name'].': '.$a['msg']."\n";
	}
	@file_put_contents($file, $text, FILE_APPEND | LOCK_EX);
}

/*
 * 密码规则：6-32 位，必须同时有字母和数字。
 * 太松的话撞库一撞一个准，太严又会被用户骂，这个程度比较平衡。
 */
function check_password_rule($pwd){
	$len = strlen($pwd);
	if($len < 6 || $len > 32)return '密码长度需要 6-32 位';
	if(!preg_match('/[a-zA-Z]/', $pwd) || !preg_match('/[0-9]/', $pwd))return '密码需要同时包含字母和数字';
	return '';
}

/*
 * 签发登录态：写 cookie，并把这次会话里游客上传的文件归到账号名下。
 * 快捷登录和邮箱登录都走这里，保证两边行为一致。
 */
function user_login_session($uid, $row){
	global $DB;
	$uid = intval($uid);
	$claimed = true;
	if(isset($_SESSION['fileids']) && count($_SESSION['fileids']) > 0){
		$ids = array_reverse($_SESSION['fileids']);
		if(count($ids) > 60)$ids = array_splice($ids, 0, 60);
		$claimed = space_claim_guest_files($uid, $ids);
		if(!$claimed)$_SESSION['space_claim_notice'] = '登录前上传的文件未能归入账号：'.space_error().'。原游客文件已保留，退出账号后可继续管理。';
		else unset($_SESSION['space_claim_notice']);
	}
	//游客建的文件夹一起转过去，上面转过去的文件 folder_id 不变，登录后还在原来的文件夹里
	if($claimed && function_exists('folder_transfer_guest'))folder_transfer_guest($uid);
	$expiretime = time() + 2592000;
	$token = authcode("{$uid}\t".user_session_hash($row)."\t{$expiretime}", 'ENCODE', SYS_KEY);
	set_auth_cookie("user_token", $token, $expiretime, '/');
	unset($_SESSION['user_block']);
	return true;
}

/*
 * 出一道算术题，答案存在会话里。
 *
 * 只用加减乘、结果控制在 0~20，中文界面下一眼就能算出来；
 * 不画图，所以没有 GD 扩展的服务器也能用。
 */
function make_captcha(){
	$ops = ['+', '-', '×'];
	$op = $ops[array_rand($ops)];
	if($op === '+'){
		$a = random_int(1, 10); $b = random_int(1, 9); $answer = $a + $b;
	}elseif($op === '-'){
		//保证不出现负数，免得用户纠结
		$a = random_int(2, 18); $b = random_int(1, $a - 1); $answer = $a - $b;
	}else{
		$a = random_int(2, 6); $b = random_int(2, 5); $answer = $a * $b;
	}
	$_SESSION['captcha_answer'] = $answer;
	$_SESSION['captcha_time'] = time();
	return $a.' '.$op.' '.$b.' = ?';
}

/*
 * 校验算术题。
 *
 * 不管对错都换一道新题：答案只有 0~30 这么些可能，
 * 不换的话拿同一道题挨个试很快就能蒙对。
 * 连续答错太多次就锁一会儿，防止脚本一边换题一边硬猜。
 */
function check_captcha($input){
	$answer = isset($_SESSION['captcha_answer']) ? $_SESSION['captcha_answer'] : null;
	$time = isset($_SESSION['captcha_time']) ? intval($_SESSION['captcha_time']) : 0;
	//先记下错误次数，验证通过再清零
	$fails = isset($_SESSION['captcha_fail']) ? intval($_SESSION['captcha_fail']) : 0;
	$fail_time = isset($_SESSION['captcha_fail_time']) ? intval($_SESSION['captcha_fail_time']) : 0;
	if($fails >= 10 && $fail_time + 600 > time()){
		return '答错次数过多，请 10 分钟后再试';
	}

	if($answer === null || $time + 600 < time()){
		make_captcha();
		return '计算题已过期，请重新计算';
	}
	$input = trim((string)$input);
	if($input === '' || !preg_match('/^-?[0-9]{1,3}$/', $input)){
		make_captcha();
		return '请填写计算题的答案';
	}
	if(intval($input) !== intval($answer)){
		$_SESSION['captcha_fail'] = $fails + 1;
		$_SESSION['captcha_fail_time'] = time();
		make_captcha();
		return '计算题答案不正确';
	}
	//用过就作废
	unset($_SESSION['captcha_answer'], $_SESSION['captcha_time']);
	$_SESSION['captcha_fail'] = 0;
	return '';
}

/*
 * 算术验证码开关，默认开着
 */
function is_captcha_open(){
	global $conf;
	return !isset($conf['mail_captcha_open']) || intval($conf['mail_captcha_open']) === 1;
}

/*
 * Cloudflare 的官方 IP 段。判断请求是不是真的从 CF 转发过来的，
 * 段有变化时可以照着 cloudflare.com/ips-v4 和 ips-v6 更新这里。
 */
function cloudflare_ranges(){
	return [
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
		'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
		'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
		'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	];
}

/*
 * 判断 IP 是否落在某个网段里，IPv4 和 IPv6 都支持（按二进制比较前缀位）
 */
function ip_in_cidr($ip, $cidr){
	$parts = explode('/', $cidr);
	if(count($parts) !== 2)return false;
	$net = @inet_pton($parts[0]);
	$addr = @inet_pton($ip);
	//两边协议族要一致，长度不同说明一个是 v4 一个是 v6
	if($net === false || $addr === false || strlen($net) !== strlen($addr))return false;
	$bits = intval($parts[1]);
	$bytes = intdiv($bits, 8);
	$rest = $bits % 8;
	if($bytes > 0 && strncmp($net, $addr, $bytes) !== 0)return false;
	if($rest === 0)return true;
	$mask = chr(0xff << (8 - $rest) & 0xff);
	return (isset($addr[$bytes]) && isset($net[$bytes]))
		&& (($addr[$bytes] & $mask) === ($net[$bytes] & $mask));
}

/*
 * 站长在后台填的「可信反向代理地址」：本站前面自己那层反向代理（宿主机上的 Nginx、面板的反向代理、
 * 内网穿透的 HTTP 代理……）的地址。返回单个 IP / 网段的数组，写错的条目直接丢掉。
 * 分隔符不讲究，空格、逗号、分号、竖线、换行都认。
 */
function trusted_proxy_list(){
	global $conf;
	$raw = isset($conf['ip_proxy_trust']) ? trim((string)$conf['ip_proxy_trust']) : '';
	if($raw === '')return [];
	$items = preg_split('/[\s,;|，；]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY);
	if(!is_array($items))return [];
	$list = [];
	foreach($items as $item){
		$parts = explode('/', $item);
		$bin = @inet_pton($parts[0]);
		if($bin === false)continue;
		if(count($parts) === 1){
			$list[] = $item;
		}elseif(count($parts) === 2 && ctype_digit($parts[1]) && intval($parts[1]) <= strlen($bin) * 8){
			$list[] = $item;
		}
	}
	return $list;
}

//$ip 是否命中名单里的某个 IP 或网段。单个 IP 按二进制地址比，IPv6 的不同写法也认得出
function ip_in_list($ip, $list){
	$bin = @inet_pton((string)$ip);
	if($bin === false)return false;
	foreach($list as $entry){
		if(strpos($entry, '/') !== false){
			if(ip_in_cidr($ip, $entry))return true;
		}elseif(@inet_pton($entry) === $bin){
			return true;
		}
	}
	return false;
}

//转发头里的一段地址：去掉空白、IPv6 的方括号和端口号（有的代理会带上），不是合法 IP 返回 null
function forwarded_ip_clean($item){
	$item = trim((string)$item);
	if($item === '')return null;
	if($item[0] === '['){
		$end = strpos($item, ']');
		if($end === false)return null;
		$item = substr($item, 1, $end - 1);
	}elseif(substr_count($item, ':') === 1 && strpos($item, '.') !== false){
		$item = substr($item, 0, strpos($item, ':'));
	}
	return filter_var($item, FILTER_VALIDATE_IP) ? $item : null;
}

/*
 * 连接对端是站长指定的反向代理时，从它带来的请求头里取访客地址；
 * 对端不在名单里、或者它没带来可用的地址，返回 null。
 *
 * X-Forwarded-For 是「访客, 代理1, 代理2」的链，每层代理把自己看到的对端追加在最右边，
 * 所以要从右往左看：跳过同样在名单里的代理，第一个不在名单里的才是访客。
 * 最左边那段是访客自己能随便写的，不能像 real_ip(0) 那样从左边取。链里没有再看 X-Real-IP。
 */
function proxy_forwarded_ip($remote){
	$trust = trusted_proxy_list();
	if(!$trust || !ip_in_list($remote, $trust))return null;
	if(!empty($_SERVER['HTTP_X_FORWARDED_FOR'])){
		foreach(array_reverse(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])) as $item){
			$ip = forwarded_ip_clean($item);
			//写坏的一段：它左边的更不可信，到此为止
			if($ip === null)break;
			if(!ip_in_list($ip, $trust))return $ip;
		}
	}
	if(!empty($_SERVER['HTTP_X_REAL_IP'])){
		$ip = forwarded_ip_clean($_SERVER['HTTP_X_REAL_IP']);
		if($ip !== null && !ip_in_list($ip, $trust))return $ip;
	}
	return null;
}

/*
 * 限流专用的"可信 IP"。
 *
 * 站点的 $clientip 走的是后台配置的 real_ip()，它会无条件相信 X-Forwarded-For
 * 这类请求头——展示用没问题，但拿来做限流就等于没做：伪造一个头就是一个新 IP。
 * 这里只认两种来源传来的地址：站长在后台指定的反向代理（见 proxy_forwarded_ip），
 * 以及"请求确实来自 Cloudflare 的 IP 段"时的 CF-Connecting-IP。
 * 其余一律用 REMOTE_ADDR，这个值是 TCP 连接的对端地址，伪造不了。
 *
 * 注意：前面是纯端口转发（不是反向代理）时，REMOTE_ADDR 就是转发者自己的地址，
 * 请求里也没有任何可信的线索，谁都还原不出访客地址——这种情况只能改转发方式。
 */
function trusted_client_ip(){
	$remote = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
	if($remote === '')return '0.0.0.0';
	//先剥掉站长自己那层反向代理：剩下的才是真正连到最外层的那个地址（代理后面还可以再套 CF）
	$peer = proxy_forwarded_ip($remote);
	if($peer === null)$peer = $remote;
	if(!empty($_SERVER['HTTP_CF_CONNECTING_IP'])){
		foreach(cloudflare_ranges() as $cidr){
			if(ip_in_cidr($peer, $cidr)){
				$cf = trim($_SERVER['HTTP_CF_CONNECTING_IP']);
				if(filter_var($cf, FILTER_VALIDATE_IP))return $cf;
				break;
			}
		}
	}
	return $peer;
}

/*
 * 后台「用户IP地址获取设置」页顶上的提示：按这一次访问的实际情况说明地址是怎么来的。
 * 四个选项都显示同一个内网地址时，站长光看下拉框看不出原因（前面是纯端口转发，地址在到本站之前就丢了）。
 * 返回 ['type'=>'warning|info|success', 'lines'=>[纯文本…]]，没什么可说的返回 null。输出时由页面转义。
 */
function ip_setting_hint(){
	$remote = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
	if($remote === '')return null;
	$xff = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? trim((string)$_SERVER['HTTP_X_FORWARDED_FOR']) : '';
	$xri = isset($_SERVER['HTTP_X_REAL_IP']) ? trim((string)$_SERVER['HTTP_X_REAL_IP']) : '';
	$trust = trusted_proxy_list();
	if($trust && ip_in_list($remote, $trust)){
		$ip = proxy_forwarded_ip($remote);
		if($ip !== null){
			return ['type'=>'success', 'lines'=>[
				'这次访问是可信反向代理 '.$remote.' 转过来的，它带来的访客地址是 '.$ip.'。方式选「3_自动校验来源」就按这个地址算。',
			]];
		}
		return ['type'=>'warning', 'lines'=>[
			'这次访问是可信反向代理 '.$remote.' 转过来的，但它没有带来访客地址（X-Forwarded-For / X-Real-IP 是空的，或者里面只有代理自己的地址）。',
			'请检查代理的配置，让它把访客地址追加进 X-Forwarded-For。如果你现在就是在代理那台机器上访问本站，这条可以忽略。',
		]];
	}
	//不带这两个标志校验不过的，就是内网 / 回环 / 保留地址
	if(filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false)return null;
	if($xff !== '' || $xri !== ''){
		$header = $xff !== '' ? 'X-Forwarded-For: '.$xff : 'X-Real-IP: '.$xri;
		if(strlen($header) > 120)$header = substr($header, 0, 120).'…';
		return ['type'=>'info', 'lines'=>[
			'这次访问到达本站时，连接的对端是内网地址 '.$remote.'，并且带来了转发头（'.$header.'）。',
			'如果 '.$remote.' 是你自己的反向代理，把它填进下面的「可信反向代理地址」，方式选「3_自动校验来源」：这样只认它传来的地址，别人伪造请求头不起作用。',
		]];
	}
	return ['type'=>'warning', 'lines'=>[
		'这次访问到达本站时，连接的对端是内网地址 '.$remote.'，请求里也没有 X-Forwarded-For / X-Real-IP。',
		'这说明本站前面是纯端口转发（比如宿主机把端口转进虚拟机，或者端口映射时改写了来源地址）：访客的真实地址在到达本站之前就已经丢了，下面四种方式取到的都只能是 '.$remote.'，程序没有办法还原。这时所有访客会被当成同一个人，按 IP 的上传限制、禁止访问、登录失败锁定都会失准。',
		'解决办法二选一：① 把前面的端口转发换成反向代理（Nginx、面板里的「反向代理」等），让它带上 X-Forwarded-For，再把代理的地址填进下面的「可信反向代理地址」，方式选 3；② 虚拟机改用桥接网络，或换成不改写来源地址的转发方式，方式选 2。',
		'如果你现在只是在内网里直接访问本站，这条提示可以忽略。',
	]];
}

/*
 * 发信器。后台勾选的通道会按固定顺序依次尝试，前一个失败自动切下一个。
 */
function mailer(){
	return new \lib\Mailer();
}

/*
 * 站点有没有配好发信：勾了通道并且参数齐全。
 * 邮箱注册、找回密码这些功能都要先过这一关，没配好就不该放出入口。
 */
function is_mail_ready(){
	static $ready = null;
	if($ready === null)$ready = mailer()->isReady();
	return $ready;
}

/*
 * 当前可用的支付方式。两种可以只开一个，也可以同时开着让用户自己选：
 *   alipay 支付宝当面付：本站直接生成二维码，用户扫码付
 *   epay   易支付：跳到易支付站点的收银台，回来后靠查单确认
 */
function pay_methods(){
	global $conf;
	$list = [];
	if(!empty($conf['alipay_open']) && !empty($conf['alipay_appid']) && !empty($conf['alipay_private_key']) && !empty($conf['alipay_public_key'])){
		$list['alipay'] = ['name'=>'支付宝当面付', 'desc'=>'页面内扫码支付'];
	}
	if(!empty($conf['epay_open']) && !empty($conf['epay_apiurl']) && !empty($conf['epay_pid']) && !empty($conf['epay_key'])){
		$list['epay'] = ['name'=>'易支付', 'desc'=>'跳转到收银台支付'];
	}
	return $list;
}

function is_pay_method($method){
	$list = pay_methods();
	return isset($list[$method]);
}

function is_buy_open(){
	global $conf;
	static $open = null;
	if($open !== null)return $open;
	$open = false;
	if(empty($conf['userlogin']) || !pay_methods())return $open;
	//要有真正能卖的套餐才算开着：旧版套餐已经停售，不算数
	$open = count(plan_list_for_sale()) > 0;
	return $open;
}

function alipay_client(){
	global $conf;
	return new \lib\Alipay($conf['alipay_appid'], $conf['alipay_private_key'], $conf['alipay_public_key']);
}

/*
 * 易支付开放的支付通道。后台勾选哪几个就返回哪几个，一个都没勾时按三个全开处理，
 * 免得因为漏勾导致前台没有任何可选项。
 */
function epay_channels(){
	global $conf;
	$all = ['alipay'=>'支付宝', 'wxpay'=>'微信支付', 'qqpay'=>'QQ钱包'];
	$raw = isset($conf['epay_type']) ? trim($conf['epay_type']) : '';
	$list = [];
	foreach(explode(',', $raw) as $k){
		$k = trim($k);
		if(isset($all[$k]))$list[$k] = $all[$k];
	}
	return $list ? $list : $all;
}

function epay_client(){
	global $conf;
	return new \lib\Epay($conf['epay_apiurl'], $conf['epay_pid'], $conf['epay_key']);
}

/*
 * 付款时显示给用户、也发给支付渠道的商品名称。
 * 默认用“赞助”这种中性名字：站点标题里带「网盘」「外链」之类的词，
 * 有些易支付站点会按违禁商品直接拦下来。
 */
function pay_subject(){
	global $conf;
	$subject = isset($conf['pay_subject']) ? trim($conf['pay_subject']) : '';
	return $subject === '' ? '赞助' : $subject;
}

/*
 * 订单列表里显示的支付方式名字
 */
function pay_method_name($method){
	if($method === 'epay')return '易支付';
	if($method === 'alipay')return '支付宝当面付';
	return $method === '' ? '-' : $method;
}

/*
 * 内置的推荐会员等级（六个付费等级，从低到高）。后台「一键导入推荐等级和套餐」用的就是这份，导入后随便改。
 * 数值含义同 pre_level：每日数量 / 单文件大小（MB）/ 每月分享流量、每月上传流量（MB）里 -1 是同普通用户，下载速度（KB/s）里 -1 是跟随站点设置，0 都是不限。
 */
function default_levels(){
	return [
		['name'=>'入门会员', 'sort'=>100, 'upload_limit'=>50, 'upload_size'=>200, 'down_speed'=>-1, 'traffic'=>51200, 'upload_traffic'=>10240, 'space'=>-1, 'online_edit'=>0, 'folder'=>1, 'api'=>0, 'storage_all'=>0, 'no_review'=>0, 'remark'=>'轻度使用'],
		['name'=>'基础会员', 'sort'=>200, 'upload_limit'=>100, 'upload_size'=>500, 'down_speed'=>-1, 'traffic'=>102400, 'upload_traffic'=>20480, 'space'=>-1, 'online_edit'=>0, 'folder'=>1, 'api'=>0, 'storage_all'=>0, 'no_review'=>0, 'remark'=>'额度翻倍'],
		['name'=>'标准会员', 'sort'=>300, 'upload_limit'=>300, 'upload_size'=>1024, 'down_speed'=>-1, 'traffic'=>307200, 'upload_traffic'=>51200, 'space'=>-1, 'online_edit'=>1, 'folder'=>1, 'api'=>0, 'storage_all'=>0, 'no_review'=>0, 'remark'=>'日常够用，带在线编辑'],
		['name'=>'进阶会员', 'sort'=>400, 'upload_limit'=>600, 'upload_size'=>2048, 'down_speed'=>0, 'traffic'=>819200, 'upload_traffic'=>102400, 'space'=>-1, 'online_edit'=>1, 'folder'=>1, 'api'=>1, 'storage_all'=>0, 'no_review'=>0, 'remark'=>'下载不限速，可用上传 API'],
		['name'=>'尊享会员', 'sort'=>500, 'upload_limit'=>1500, 'upload_size'=>5120, 'down_speed'=>0, 'traffic'=>2097152, 'upload_traffic'=>204800, 'space'=>-1, 'online_edit'=>1, 'folder'=>1, 'api'=>1, 'storage_all'=>1, 'no_review'=>0, 'remark'=>'可用全部存储'],
		['name'=>'旗舰会员', 'sort'=>600, 'upload_limit'=>0, 'upload_size'=>0, 'down_speed'=>0, 'traffic'=>0, 'upload_traffic'=>0, 'space'=>-1, 'online_edit'=>1, 'folder'=>1, 'api'=>1, 'storage_all'=>1, 'no_review'=>0, 'remark'=>'数量、大小、流量都不限'],
	];
}

/*
 * 内置的推荐套餐：六个等级各有月卡、季卡、年卡、永久四个，另有加量包和在线编辑包两类附加包。
 * 等级套餐用 level 记等级名，导入时换成等级编号（见 seed_default_levels_and_plans）。
 */
function default_plans(){
	$plans = [];
	$prices = [
		'入门会员' => ['2.90', '7.90', '28.00', '68.00'],
		'基础会员' => ['4.90', '12.90', '45.00', '98.00'],
		'标准会员' => ['9.90', '25.00', '88.00', '198.00'],
		'进阶会员' => ['14.90', '39.00', '128.00', '298.00'],
		'尊享会员' => ['19.90', '49.00', '168.00', '398.00'],
		'旗舰会员' => ['29.90', '79.00', '258.00', '598.00'],
	];
	$terms = [['月卡', 30, ''], ['季卡', 90, '三个月，折合每月更便宜'], ['年卡', 365, '整年省心，折合每月最便宜'], ['永久', 0, '一次买断，不再到期']];
	$n = 0;
	foreach($prices as $level => $list){
		$n++;
		foreach($terms as $k => $term){
			$plans[] = ['name'=>$level.$term[0], 'category'=>$level, 'price'=>$list[$k], 'level'=>$level, 'upload_limit'=>-1, 'limit_mode'=>'set', 'upload_size'=>-1, 'days'=>$term[1], 'remark'=>$term[2], 'sort'=>$n * 10 + $k];
		}
	}
	//加量包：每天多传 N 个，叠加在当前等级的每日数量上，有自己的到期时间
	foreach([[50, '3.00'], [100, '5.00'], [200, '8.00'], [500, '18.00'], [1000, '30.00'], [2000, '50.00']] as $k => $pack){
		$plans[] = ['name'=>'加量包 +'.$pack[0], 'category'=>'加量包', 'price'=>$pack[1], 'upload_limit'=>$pack[0], 'limit_mode'=>'add', 'upload_size'=>-1, 'days'=>30, 'remark'=>'30 天内每天多传 '.$pack[0].' 个', 'sort'=>100 + $k];
	}
	//在线编辑包：给等级不带在线编辑的用户单独开通，有效期单独算
	foreach([['月卡', 30, '3.00', '文本、代码文件直接在网页里改'], ['季卡', 90, '8.00', '三个月，折合每月更便宜'], ['年卡', 365, '25.00', '整年可用，经常改文件选它'], ['永久', 0, '48.00', '一次买断，永久可用']] as $k => $pack){
		$plans[] = ['name'=>'在线编辑'.$pack[0], 'category'=>'在线编辑', 'price'=>$pack[2], 'upload_limit'=>-1, 'limit_mode'=>'set', 'upload_size'=>-1, 'online_edit'=>1, 'days'=>$pack[1], 'remark'=>$pack[3], 'sort'=>110 + $k];
	}
	//分享流量包：加 N GB 分享流量，永久有效，本月等级流量用完后才扣（DEC-20261022-001）。
	//原来叫「流量包 +N」，改名后 alias 记旧名，导入时站里已经有旧名的就不再导一份（DEC-20261025-002）
	$packs = [['10GB', 10, '2.00'], ['50GB', 50, '8.00'], ['100GB', 100, '15.00'], ['500GB', 500, '60.00'], ['1TB', 1024, '100.00']];
	foreach($packs as $k => $pack){
		$plans[] = ['name'=>'分享流量包 +'.$pack[0], 'alias'=>'流量包 +'.$pack[0], 'category'=>'分享流量包', 'price'=>$pack[2], 'upload_limit'=>-1, 'limit_mode'=>'set', 'upload_size'=>-1, 'traffic'=>$pack[1] * 1024, 'days'=>0, 'remark'=>'永久有效，本月分享流量用完后才扣', 'sort'=>120 + $k];
	}
	//上传流量包：加 N GB 上传流量，档位、价格和分享流量包一样（DEC-20261025-002）
	foreach($packs as $k => $pack){
		$plans[] = ['name'=>'上传流量包 +'.$pack[0], 'category'=>'上传流量包', 'price'=>$pack[2], 'upload_limit'=>-1, 'limit_mode'=>'set', 'upload_size'=>-1, 'upload_traffic'=>$pack[1] * 1024, 'days'=>0, 'remark'=>'永久有效，本月上传流量用完后才扣', 'sort'=>130 + $k];
	}
	return $plans;
}

/*
 * 一键导入推荐的会员等级和套餐（后台用）。同名的等级跳过；套餐只要已经有同名并且还能卖的就跳过，
 * 不会覆盖站长改过的东西。返回 [新增等级数, 新增套餐数]。
 * 写库的值一律转成字符串：DB->insert 把 == '' 的值写成 NULL，整数 0 在老版本 PHP 上也会中。
 */
function seed_default_levels_and_plans(){
	global $DB;
	$ids = [];
	foreach(level_all(true) as $level)$ids[$level['name']] = intval($level['id']);
	$added_levels = 0;
	foreach(default_levels() as $d){
		if(isset($ids[$d['name']]))continue;
		$row = array_map('strval', $d);
		$row['type'] = '0';
		$row['addtime'] = 'NOW()';
		$id = $DB->insert('level', $row);
		if($id){
			$ids[$d['name']] = intval($id);
			$added_levels++;
		}
	}
	level_all(true);
	$exists = [];
	foreach(plan_list(false) as $p){
		if(plan_kind($p) !== 'legacy')$exists[$p['name']] = true;
	}
	$added_plans = 0;
	foreach(default_plans() as $d){
		if(isset($exists[$d['name']]))continue;
		if(isset($d['alias'])){
			if(isset($exists[$d['alias']]))continue;
			unset($d['alias']);
		}
		if(isset($d['level'])){
			if(!isset($ids[$d['level']]))continue;
			$d['level_id'] = $ids[$d['level']];
			unset($d['level']);
		}
		$row = array_map('strval', $d);
		if($row['remark'] === '')unset($row['remark']);
		$row['enable'] = '1';
		$row['addtime'] = 'NOW()';
		if($DB->insert('plan', $row))$added_plans++;
	}
	return [$added_levels, $added_plans];
}

/*
 * 上架套餐列表，按 sort 再按价格排
 */
function plan_list($only_enabled = true){
	global $DB;
	$where = $only_enabled ? ' WHERE enable=1' : '';
	$rows = $DB->getAll("SELECT * FROM pre_plan{$where} ORDER BY sort ASC, price ASC, id ASC");
	return is_array($rows) ? $rows : [];
}

function plan_get($id){
	global $DB;
	$id = intval($id);
	if($id <= 0)return false;
	return $DB->getRow("SELECT * FROM pre_plan WHERE id=:id LIMIT 1", [':id'=>$id]);
}

/*
 * 把 -1 / 0 / N 这三种取值翻译成人话，套餐卡片和后台列表共用
 */
function plan_limit_text($value, $unit){
	$value = intval($value);
	if($value < 0)return '跟随全站设置';
	if($value === 0)return '不限制';
	return $value.' '.$unit;
}

/*
 * 购买页上的文案一律显示具体数字，不显示“跟随全站设置”这种只有后台才看得懂的说法
 */
function limit_number_text($value, $unit){
	$value = intval($value);
	return $value === 0 ? '不限制' : $value.' '.$unit;
}

/*
 * 下载速度文案。速度一律按 KB/s 存，0 是不限速，满 1 MB/s 的换成 MB/s 显示
 */
function speed_text($kbps){
	$kbps = intval($kbps);
	if($kbps <= 0)return '不限速';
	if($kbps >= 1024){
		$mb = $kbps / 1024;
		return (floor($mb) == $mb ? intval($mb) : round($mb, 1)).' MB/s';
	}
	return $kbps.' KB/s';
}

/*
 * 后台套餐列表、订单列表上的下载限速：-1 表示这个套餐不改动下载速度
 */
function plan_speed_text($value){
	$value = intval($value);
	if($value < 0)return '不改动';
	return speed_text($value);
}

/*
 * 购买页按分类把套餐分组，分类的先后顺序按套餐排序里第一次出现的顺序来，
 * 没填分类的归到最后一组，这样老站点不填分类也能照常显示（全都没填时购买页不显示分组标题）
 */
function plan_group_list($plans, $default_name = '其他套餐'){
	$groups = [];
	$rest = [];
	foreach($plans as $plan){
		$cat = isset($plan['category']) ? trim($plan['category']) : '';
		if($cat === ''){
			$rest[] = $plan;
			continue;
		}
		if(!isset($groups[$cat]))$groups[$cat] = [];
		$groups[$cat][] = $plan;
	}
	if($rest)$groups[$default_name] = $rest;
	return $groups;
}

function plan_days_text($days){
	$days = intval($days);
	return $days > 0 ? ('有效期 '.$days.' 天') : '永久有效';
}

/*
 * 套餐（或订单快照）是否含在线编辑权限。老订单没有这个字段，按不含处理
 */
function plan_has_online_edit($plan){
	return isset($plan['online_edit']) && intval($plan['online_edit']) === 1;
}

/*
 * 纯在线编辑套餐：含在线编辑，同时每日数量、单文件大小、下载限速三项都不改动。
 * 这种套餐只开通在线编辑，不动上传权限的数值和到期时间——
 * 在线编辑的有效期是单独算的，不然买一张在线编辑月卡就把整套上传权限续了 30 天。
 */
function plan_is_edit_only($plan){
	if(!plan_has_online_edit($plan))return false;
	$mode = isset($plan['limit_mode']) ? $plan['limit_mode'] : 'set';
	return $mode !== 'add' && intval($plan['upload_limit']) < 0 && intval($plan['upload_size']) < 0
		&& (isset($plan['down_speed']) ? intval($plan['down_speed']) : -1) < 0;
}

/*
 * 套餐（或订单快照）属于哪一类：
 *   level   卖会员等级（新开、续费、买永久）
 *   upgrade 补差价升级到更高等级，到期时间不变（只出现在订单上，没有对应的套餐）
 *   bonus   加量包：每天多传 N 个，有自己的到期时间
 *   edit    在线编辑包
 *   traffic 分享流量包：加 N MB 分享流量（traffic 字段），永久有效
 *   utraffic 上传流量包：加 N MB 上传流量（upload_traffic 字段），永久有效；键名短是因为 pre_order.kind 只有 10 个字符
 *   legacy  改成会员等级之前按数值发放的旧套餐（时长卡、大文件包、永久卡），已经停售
 */
function plan_kind($plan){
	if(isset($plan['kind']) && in_array($plan['kind'], ['level', 'upgrade', 'bonus', 'edit', 'traffic', 'utraffic', 'space'], true))return $plan['kind'];
	if(isset($plan['space']) && intval($plan['space']) > 0)return 'space';
	if(isset($plan['level_id']) && intval($plan['level_id']) > 0)return 'level';
	if(isset($plan['traffic']) && intval($plan['traffic']) > 0)return 'traffic';
	if(isset($plan['upload_traffic']) && intval($plan['upload_traffic']) > 0)return 'utraffic';
	if((isset($plan['limit_mode']) ? $plan['limit_mode'] : 'set') === 'add')return 'bonus';
	if(plan_is_edit_only($plan))return 'edit';
	return 'legacy';
}

function plan_kind_name($kind){
	$names = ['level'=>'会员等级', 'upgrade'=>'补差价升级', 'bonus'=>'加量包', 'edit'=>'在线编辑包', 'traffic'=>'分享流量包', 'utraffic'=>'上传流量包', 'space'=>'空间包', 'legacy'=>'旧版套餐（已停售）'];
	return isset($names[$kind]) ? $names[$kind] : $kind;
}

/*
 * 一笔订单买的是什么，分几行说清楚，后台订单列表用。返回纯文本数组，输出时自己转义。
 */
function order_grant_lines($order){
	$kind = plan_kind($order);
	$days = plan_days_text($order['days']);
	if($kind === 'level' || $kind === 'upgrade'){
		$level = level_get(isset($order['level_id']) ? $order['level_id'] : 0);
		$name = $level ? $level['name'] : '等级 #'.intval($order['level_id']).'（已删除）';
		return $kind === 'upgrade' ? ['补差价升级到 '.$name, '到期时间不变'] : ['会员等级：'.$name, $days];
	}
	if($kind === 'space')return ['存储空间 +'.traffic_mb_text($order['space']), $days, '每次购买独立到期'];
	if($kind === 'bonus')return ['加量 +'.max(0, intval($order['upload_limit'])).' 个/天', $days];
	if($kind === 'edit')return ['在线编辑', $days];
	if($kind === 'traffic')return ['分享流量 +'.traffic_mb_text(isset($order['traffic']) ? $order['traffic'] : 0), '永久有效'];
	if($kind === 'utraffic')return ['上传流量 +'.traffic_mb_text(isset($order['upload_traffic']) ? $order['upload_traffic'] : 0), '永久有效'];
	$lines = ['旧版套餐', '每日 '.plan_limit_display($order), '单文件 '.plan_limit_text($order['upload_size'], 'MB')];
	if(isset($order['down_speed']) && intval($order['down_speed']) >= 0)$lines[] = '下载 '.plan_speed_text($order['down_speed']);
	if(plan_has_online_edit($order))$lines[] = '在线编辑';
	$lines[] = $days;
	return $lines;
}

/*
 * 购买页上实际在卖的套餐：上架的、不是旧版的；等级套餐对应的等级必须还在；
 * 普通用户本来就能用在线编辑时，在线编辑包买了没有任何作用，不拿出来卖。
 * 顺序：等级套餐在前、按等级从低到高，附加包在后；同一组里再按套餐自己的排序。
 * 不这样排的话，老站点原有的加量包（排序值是以前定的）会插到几个等级中间去。
 */
function plan_list_for_sale(){
	static $list = null;
	if($list !== null)return $list;
	$list = [];
	$edit_sale = online_edit_is_paid_mode();
	foreach(plan_list(true) as $plan){
		$kind = plan_kind($plan);
		if($kind === 'legacy')continue;
		if($kind === 'edit' && !$edit_sale)continue;
		$level = $kind === 'level' ? level_get($plan['level_id']) : null;
		if($kind === 'level' && !level_is_custom($level))continue;
		//排序用的键只在这里用，不写回数据库
		$plan['_group'] = $kind === 'level' ? 0 : 1;
		$plan['_level_sort'] = $level ? intval($level['sort']) : 0;
		$list[] = $plan;
	}
	//plan_list() 已经按 sort、价格、id 排过，这里只把等级套餐提到前面并按等级高低排；键相同的保持原来的先后
	foreach($list as $i => $plan)$list[$i]['_pos'] = $i;
	usort($list, function($a, $b){
		if($a['_group'] !== $b['_group'])return $a['_group'] - $b['_group'];
		if($a['_level_sort'] !== $b['_level_sort'])return $a['_level_sort'] - $b['_level_sort'];
		return $a['_pos'] - $b['_pos'];
	});
	return $list;
}

//单文件大小的写法：0 不限，整 GB 的写成 GB
function size_mb_text($mb){
	$mb = intval($mb);
	if($mb <= 0)return '不限';
	if($mb >= 1024 && $mb % 1024 === 0)return ($mb / 1024).' GB';
	return $mb.' MB';
}

//分享流量（MB）的写法：0 不限，其余按 GB / TB 显示
function traffic_mb_text($mb){
	$mb = intval($mb);
	if($mb <= 0)return '不限';
	return size_format($mb * 1048576);
}

/*
 * 一个等级的权益清单，购买页卡片和个人中心共用。数值填 -1（同普通用户 / 跟随站点设置）的换成现在的实际值；
 * 站点没开的功能（文件夹、上传 API、多存储）不写，免得卖一个用不了的东西。
 */
function level_features($level){
	global $conf;
	$list = [];
	$limit = level_upload_value($level, 'upload_limit');
	$list[] = '每日上传 '.($limit === 0 ? '不限' : $limit.' 个');
	$list[] = '单文件 '.size_mb_text(level_upload_value($level, 'upload_size'));
	$speed = intval($level['down_speed']);
	if($speed < 0)$speed = download_tier_speed_kbps(intval($level['type']) === 1 ? 0 : 1);
	//速度跟着上传者走：这个等级的用户上传的文件，任何人下载都是这个速度
	$list[] = '文件下载 '.speed_text($speed);
	//流量也是算在上传者头上：这个等级的用户的文件，每月最多被取走这么多
	$traffic = level_traffic_mb($level);
	$list[] = '每月分享流量 '.traffic_mb_text($traffic);
	//上传流量算在上传的人自己头上：本站每月最多收他这么多上传数据，没传完、校验失败的也算
	$list[] = '每月上传流量 '.traffic_mb_text(level_upload_traffic_mb($level));
	$list[] = '存储空间 '.traffic_mb_text(level_space_mb($level));
	if(intval($level['online_edit']) === 1)$list[] = '在线编辑文本、代码文件';
	if(intval($level['folder']) === 1 && !empty($conf['folder_open']))$list[] = '用户文件夹';
	if(intval($level['api']) === 1 && !empty($conf['api_open']))$list[] = '上传 API';
	if(intval($level['storage_all']) === 1 && storage_multi_open())$list[] = '可用全部存储';
	return $list;
}

//用户当前等级的说明：「标准会员（2026-11-09 12:00:00 到期）」「旗舰会员（永久）」「普通用户」
function user_level_text($user){
	$level = user_level($user);
	if(!level_is_custom($level) && !level_is_admin($level))return $level['name'];
	return $level['name'].(empty($user['expiretime']) ? '（永久）' : '（'.$user['expiretime'].' 到期）');
}

/*
 * 补差价用的「日价」：这个等级在售的限时套餐里，天数最短那个的 价格 ÷ 天数（同天数取便宜的）。
 * 所有人升级都按它算，买年卡的不会因为年卡日均便宜而多补钱。没有在售的限时套餐时返回 null。
 */
function level_day_price($level_id){
	$best = null;
	foreach(plan_list_for_sale() as $p){
		if(plan_kind($p) !== 'level' || intval($p['level_id']) !== intval($level_id) || intval($p['days']) <= 0)continue;
		if($best === null || intval($p['days']) < intval($best['days'])
			|| (intval($p['days']) === intval($best['days']) && floatval($p['price']) < floatval($best['price'])))$best = $p;
	}
	return $best ? floatval($best['price']) / intval($best['days']) : null;
}

//这个等级在售的永久套餐的价格（有多个取最便宜的），没有返回 null
function level_forever_price($level_id){
	$best = null;
	foreach(plan_list_for_sale() as $p){
		if(plan_kind($p) !== 'level' || intval($p['level_id']) !== intval($level_id) || intval($p['days']) > 0)continue;
		if($best === null || floatval($p['price']) < $best)$best = floatval($p['price']);
	}
	return $best;
}

/*
 * 用户「现在这个等级」值多少钱，升级时拿来抵扣：限时的按日价，永久的按永久套餐价。
 * 这个等级已经没有对应的在售套餐时（站长下架了、或者是升级前迁过来的旧等级），
 * 退一步用他自己最近一笔买这个等级的订单来算；再没有就按 0，不抵扣。
 */
function user_level_worth($user, $level, $forever){
	global $DB;
	$value = $forever ? level_forever_price($level['id']) : level_day_price($level['id']);
	if($value !== null)return $value;
	$row = $DB->getRow("SELECT price, days FROM pre_order WHERE uid=:uid AND status=1 AND kind='level' AND level_id=:lid AND days".($forever ? '=0' : '>0')." ORDER BY id DESC LIMIT 1",
		[':uid'=>intval($user['uid']), ':lid'=>intval($level['id'])]);
	if(!$row)return 0;
	return $forever ? floatval($row['price']) : floatval($row['price']) / max(1, intval($row['days']));
}

//会员还剩多少天（带小数），永久或已过期返回 0
function user_level_days_left($user){
	if(empty($user['expiretime']))return 0;
	return max(0, (strtotime($user['expiretime']) - time()) / 86400);
}

//实付金额：四舍五入到分，最少收 1 分钱（支付渠道不收 0 元的单）
function pay_amount($value){
	return max(0.01, round(floatval($value), 2));
}

/*
 * 这个用户现在买这个套餐：能不能买、实付多少。购买页的显示和下单接口都用它，金额只在这里算。
 * 返回 ['ok'=>能不能买, 'msg'=>不能买的原因, 'kind'=>套餐类型, 'price'=>实付, 'origin'=>标价, 'note'=>要让用户知道的说明]
 *
 * 等级套餐的规则（DEC-20261010-002）：
 *   - 没有会员等级的：按标价买；
 *   - 同一个等级：续费，天数叠加；买永久的话，剩下没用完的天数按日价折抵；
 *   - 更高的等级：限时会员要先补差价升级（见 level_upgrade_quote），不能直接买它的限时套餐；
 *     买它的永久套餐时，限时会员折抵「当前等级日价 × 剩余天数」，永久会员折抵当前等级的永久套餐价；
 *   - 更低的等级：不让买；管理员等级不需要买。
 */
function plan_quote($user, $plan){
	$kind = plan_kind($plan);
	$origin = round(floatval($plan['price']), 2);
	$res = ['ok'=>false, 'msg'=>'', 'kind'=>$kind, 'price'=>$origin, 'origin'=>$origin, 'note'=>''];
	$current = user_level($user);
	if($kind === 'legacy'){
		$res['msg'] = '这个套餐已经停售';
		return $res;
	}
	if(level_is_admin($current)){
		$res['msg'] = '你是管理员等级，不受任何限制，不需要购买';
		return $res;
	}
	if($kind === 'edit'){
		if(intval($current['online_edit']) === 1){
			$res['msg'] = '你的会员等级已经自带在线编辑';
		}elseif(user_online_edit_forever($user)){
			$res['msg'] = '你已经永久开通在线编辑';
		}else{
			$res['ok'] = true;
		}
		return $res;
	}
	if($kind === 'traffic'){
		if(user_traffic_quota_bytes($user) <= 0){
			$res['msg'] = '你的分享流量已经不限，不需要分享流量包';
		}else{
			$res['ok'] = true;
		}
		return $res;
	}
	if($kind === 'utraffic'){
		if(level_upload_traffic_mb($current) <= 0){
			$res['msg'] = '你的上传流量已经不限，不需要上传流量包';
		}else{
			$res['ok'] = true;
		}
		return $res;
	}
	if($kind === 'space'){
		if(intval($plan['space']) <= 0 || intval($plan['days']) <= 0 || intval($plan['days']) > 36500){
			$res['msg'] = '空间包容量和有效天数设置有误';
		}elseif(user_space_mb($user) <= 0){
			$res['msg'] = '你的存储空间已经不限，不需要空间包';
		}else{
			$res['ok'] = true;
			$res['note'] = '到账后生效，每次购买独立到期，有效容量叠加；到期不删除文件';
		}
		return $res;
	}
	if($kind === 'bonus'){
		$active = empty($user['expiretime']) || strtotime($user['expiretime']) > time();
		$base = ($active && intval($user['upload_limit']) >= 0) ? intval($user['upload_limit']) : level_upload_value($current, 'upload_limit');
		if($base === 0){
			$res['msg'] = '你的每日上传数量已经不限，不需要加量包';
		}else{
			$res['ok'] = true;
		}
		return $res;
	}
	//等级套餐
	$target = level_get($plan['level_id']);
	if(!level_is_custom($target)){
		$res['msg'] = '这个套餐对应的会员等级已经不存在';
		return $res;
	}
	$days = intval($plan['days']);
	if(!level_is_custom($current)){
		$res['ok'] = true;
		$active = empty($user['expiretime']) || strtotime($user['expiretime']) > time();
		if($active && (intval($user['upload_limit']) >= 0 || intval($user['upload_size']) >= 0 || intval($user['down_speed']) >= 0)){
			$res['note'] = '购买后按「'.$target['name'].'」的权限，你现在单独设置的额度不再保留';
		}
		return $res;
	}
	$forever = empty($user['expiretime']);
	$left = user_level_days_left($user);
	if(intval($target['id']) === intval($current['id'])){
		if($forever){
			$res['msg'] = '你已经是永久'.$current['name'];
			return $res;
		}
		$res['ok'] = true;
		if($days <= 0){
			$res['price'] = pay_amount($origin - user_level_worth($user, $current, false) * $left);
			$res['note'] = '已折抵你剩余的 '.ceil($left).' 天';
		}else{
			$res['note'] = '续费，天数加在现有到期时间之后';
		}
		return $res;
	}
	if(intval($target['sort']) < intval($current['sort'])){
		$res['msg'] = '你当前是'.$current['name'].'，等级比它高';
		return $res;
	}
	if(intval($target['sort']) === intval($current['sort'])){
		$res['msg'] = '你当前是'.$current['name'].'，和它同级';
		return $res;
	}
	if($days > 0){
		$res['msg'] = $forever
			? '你是永久'.$current['name'].'，升级请购买「'.$target['name'].'」的永久套餐，只需补差价'
			: '请先补差价升级到「'.$target['name'].'」（到期时间不变），再购买它的套餐续费';
		return $res;
	}
	$res['ok'] = true;
	if($forever){
		$res['price'] = pay_amount($origin - user_level_worth($user, $current, true));
		$res['note'] = '已按永久'.$current['name'].'补差价';
	}else{
		$res['price'] = pay_amount($origin - user_level_worth($user, $current, false) * $left);
		$res['note'] = '已折抵你剩余的 '.ceil($left).' 天'.$current['name'];
	}
	return $res;
}

/*
 * 限时会员补差价升级到更高的等级，到期时间不变：
 *   实付 =（目标等级日价 − 当前等级日价）× 剩余天数。
 * 返回 ['ok', 'msg', 'price', 'days'=>剩余天数（向上取整，记在订单上）, 'level'=>目标等级, 'from'=>当前等级, 'expire'=>到期时间]
 */
function level_upgrade_quote($user, $target){
	$current = user_level($user);
	$res = ['ok'=>false, 'msg'=>'', 'price'=>0, 'days'=>0, 'level'=>$target, 'from'=>$current, 'expire'=>isset($user['expiretime']) ? $user['expiretime'] : ''];
	if(!level_is_custom($target)){
		$res['msg'] = '要升级到的会员等级不存在';
	}elseif(!level_is_custom($current) || empty($user['expiretime'])){
		$res['msg'] = '只有限时会员可以补差价升级';
	}elseif(intval($target['sort']) <= intval($current['sort'])){
		$res['msg'] = '只能升级到更高的等级';
	}else{
		$day = level_day_price($target['id']);
		if($day === null){
			$res['msg'] = '「'.$target['name'].'」没有在售的限时套餐，不能补差价升级';
		}else{
			$left = user_level_days_left($user);
			$res['ok'] = true;
			$res['days'] = max(1, intval(ceil($left)));
			$res['price'] = pay_amount(($day - user_level_worth($user, $current, false)) * $left);
		}
	}
	return $res;
}

//这个用户现在可以补差价升级到哪些等级（由低到高），购买页用
function level_upgrade_list($user){
	$list = [];
	foreach(level_all() as $level){
		if(!level_is_custom($level))continue;
		$quote = level_upgrade_quote($user, $level);
		if($quote['ok'])$list[] = $quote;
	}
	return $list;
}

/*
 * 发放一笔订单买到的东西。$order 是订单行（下单时的快照），按订单类型分四种：
 *   level   会员等级：没有等级或换了等级的，从现在起算天数；同一个等级续费的，天数接在到期时间后面；
 *           0 天是永久；已经是永久的再买限时套餐仍然是永久。换等级时把后台「单独调整」的数值清掉，
 *           否则升级前旧套餐留下的额度会一直压在新等级上面；同级续费不动它
 *   upgrade 补差价升级：只换等级，到期时间不变（付款前等级刚好过期的，按订单上记的剩余天数重新起算）
 *   bonus   加量包：额度累加，到期时间单独记在 bonus_expire 上
 *   edit    在线编辑包：见 resolve_plan_online_edit
 *   traffic 分享流量包：余额累加到 traffic_pack（字节），永久有效
 *   utraffic 上传流量包：余额累加到 upload_traffic_pack（字节），永久有效
 * 升级前的旧订单（legacy）走 grant_legacy_plan，规则和原来一样。
 * 管理员等级的用户不发任何等级（不然会把管理员降成买来的等级）。
 */
function grant_plan_to_user($uid, $order, $lock_user = false){
	global $DB;
	$uid = intval($uid);
	$user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1".($lock_user ? ' FOR UPDATE' : ''), [':uid'=>$uid]);
	if(!$user)return false;
	//侧栏“我的权限”卡有 120 秒会话缓存，这里清掉，买完刷新就能看到新的权限
	unset($_SESSION['layout_plan']);
	$kind = plan_kind($order);
	$days = intval($order['days']);
	$now = time();

	if($kind === 'legacy')return grant_legacy_plan($uid, $user, $order);
	if($kind === 'space')return space_grant_pack($uid, $order);
	if($kind === 'traffic'){
		$add = max(0, intval(isset($order['traffic']) ? $order['traffic'] : 0)) * 1048576;
		//直接在库里加：下载结束时可能正在同一行上扣流量包
		return $DB->exec("UPDATE pre_user SET traffic_pack=traffic_pack+{$add} WHERE uid={$uid}") !== false;
	}
	if($kind === 'utraffic'){
		$add = max(0, intval(isset($order['upload_traffic']) ? $order['upload_traffic'] : 0)) * 1048576;
		//同上：上传的时候可能正在同一行上扣上传流量包
		return $DB->exec("UPDATE pre_user SET upload_traffic_pack=upload_traffic_pack+{$add} WHERE uid={$uid}") !== false;
	}
	if($kind === 'edit'){
		$data = resolve_plan_online_edit($user, $order);
		return $data ? $DB->update('user', $data, ['uid'=>$uid]) !== false : false;
	}
	if($kind === 'bonus'){
		$current = user_bonus_limit($user);
		if($days <= 0 || ($current > 0 && empty($user['bonus_expire']))){
			$expire = '';
		}else{
			$base = ($current > 0 && !empty($user['bonus_expire'])) ? strtotime($user['bonus_expire']) : $now;
			$expire = date('Y-m-d H:i:s', $base + $days * 86400);
		}
		$data = ['bonus_limit'=>strval($current + max(0, intval($order['upload_limit']))), 'bonus_expire'=>$expire];
		$edit = resolve_plan_online_edit($user, $order);
		if($edit)$data = array_merge($data, $edit);
		return $DB->update('user', $data, ['uid'=>$uid]) !== false;
	}

	$target = level_get(isset($order['level_id']) ? $order['level_id'] : 0);
	if(!level_is_custom($target))return false;
	$current = user_level($user);
	if(level_is_admin($current))return false;
	$paid = level_is_custom($current);
	$forever = $paid && empty($user['expiretime']);
	$same = $paid && intval($current['id']) === intval($target['id']);
	if($kind === 'upgrade'){
		if($paid){
			$expire = $forever ? '' : $user['expiretime'];
		}else{
			$expire = date('Y-m-d H:i:s', $now + max(1, $days) * 86400);
		}
	}elseif($days <= 0 || ($same && $forever)){
		$expire = '';
	}elseif($same){
		$expire = date('Y-m-d H:i:s', strtotime($user['expiretime']) + $days * 86400);
	}else{
		$expire = date('Y-m-d H:i:s', $now + $days * 86400);
	}
	$data = ['level_id'=>strval(intval($target['id'])), 'expiretime'=>$expire];
	if(!$same){
		$data['upload_limit'] = '-1';
		$data['upload_size'] = '-1';
		$data['down_speed'] = '-1';
		$data['space'] = '-1';
	}
	return $DB->update('user', $data, ['uid'=>$uid]) !== false;
}

/*
 * 升级前的旧套餐订单（按数值发放的时长卡、大文件包、永久卡）的发放，规则和原来一样：
 * 数值写到用户的「单独调整」上，天数叠加在到期时间上，永久用户只取更优值。
 * 只有两种情况会走到这里：升级那一刻还没入账的旧订单付款成功，或者后台对旧订单点「补发权限」。
 */
function grant_legacy_plan($uid, $user, $order){
	global $DB, $conf;
	$days = intval($order['days']);
	$has_forever = user_has_forever_permission($user);
	if($days <= 0 || $has_forever){
		$expiretime = '';
	}else{
		$base = time();
		if(!empty($user['expiretime']) && strtotime($user['expiretime']) > $base)$base = strtotime($user['expiretime']);
		$expiretime = date('Y-m-d H:i:s', $base + $days * 86400);
	}
	$limit = resolve_plan_upload_limit($user, $order);
	$size = resolve_plan_upload_size($user, $order);
	$speed = resolve_plan_down_speed($user, $order);
	if($has_forever){
		//-1 是「按等级」，比较时按他的等级实际值算
		$limit = better_permission($user['upload_limit'], $limit, level_upload_value(user_level($user), 'upload_limit'));
		$size = better_permission($user['upload_size'], $size, level_upload_value(user_level($user), 'upload_size'));
		$speed = better_speed(isset($user['down_speed']) ? $user['down_speed'] : -1, $speed, download_tier_speed_kbps(1));
	}
	$data = ['upload_limit'=>strval(intval($limit)), 'upload_size'=>strval(intval($size)), 'down_speed'=>strval(intval($speed)), 'expiretime'=>$expiretime];
	$edit = resolve_plan_online_edit($user, $order);
	if($edit)$data = array_merge($data, $edit);
	return $DB->update('user', $data, ['uid'=>$uid]) !== false;
}

/*
 * 旧版套餐订单发放后的“每日上传数量”（只有 grant_legacy_plan 用）：直接设成订单里的值。
 * 增加型的现在是加量包，走 grant_plan_to_user 的 bonus 分支，不经过这里。
 */
function resolve_plan_upload_limit($user, $order){
	$value = intval($order['upload_limit']);
	$active = empty($user['expiretime']) || strtotime($user['expiretime']) > time();
	//填 -1 表示这个套餐不改动每日数量，保持用户现在的值；权限已经过期的话就没什么好保持的了
	if($value < 0)return ($active && isset($user['upload_limit'])) ? intval($user['upload_limit']) : -1;
	return $value;
}

/*
 * 比较两个权限值哪个更强。0 表示不限，最强；-1 表示按等级，按传进来的等级实际值算；其余按数值大小。
 */
function permission_weight($value, $site_value){
	$value = intval($value);
	if($value === 0)return PHP_INT_MAX;
	if($value < 0)return intval($site_value);
	return $value;
}

/*
 * 取更优的那个权限值（用于永久用户，避免买了低档套餐反而被降级）
 */
function better_permission($current, $new_value, $site_value){
	return permission_weight($new_value, $site_value) >= permission_weight($current, $site_value) ? $new_value : $current;
}

/*
 * 算出这一单发放后的“单文件大小”。
 * 套餐填 -1 表示这个套餐不改动单文件大小，保持用户现在的设置——
 * 加量包这种只加数量的套餐就该这样，不然会把月卡给的大额度覆盖回默认值。
 */
function resolve_plan_upload_size($user, $order){
	$value = intval($order['upload_size']);
	if($value >= 0)return $value;
	$active = empty($user['expiretime']) || strtotime($user['expiretime']) > time();
	return ($active && isset($user['upload_size'])) ? intval($user['upload_size']) : -1;
}

/*
 * 算出这一单发放后的“下载限速”（KB/s），规则和单文件大小一样：
 * 套餐填了 0 或具体速度就用套餐的；填 -1 表示不改动，保持用户现在的速度，
 * 权限已经过期的话回到 -1，也就是跟随身份档位（游客 / 普通登录用户 / 有效高级用户）的速度。
 * 老订单没有这个字段，按 -1 处理。
 */
function resolve_plan_down_speed($user, $order){
	$value = isset($order['down_speed']) ? intval($order['down_speed']) : -1;
	if($value >= 0)return $value;
	$active = empty($user['expiretime']) || strtotime($user['expiretime']) > time();
	return ($active && isset($user['down_speed'])) ? intval($user['down_speed']) : -1;
}

/*
 * 算出这一单发放后的在线编辑状态。套餐不含在线编辑时返回 null，表示不碰这两个字段。
 * 在线编辑有自己的到期时间 edit_expire，不和上传权限共用 expiretime，叠加规则则是同一套：
 *   - 还没到期就从到期时间往后加，否则从当前时间算起；
 *   - 买到永久套餐直接变永久；已经是永久的再买限时套餐，仍然是永久。
 * edit_expire 返回空字符串表示永久（DB->update 会把它写成 NULL）。
 */
function resolve_plan_online_edit($user, $order){
	if(!plan_has_online_edit($order))return null;
	$days = intval($order['days']);
	if($days <= 0 || user_online_edit_forever($user))return ['online_edit'=>1, 'edit_expire'=>''];
	$base = user_online_edit_active($user) ? strtotime($user['edit_expire']) : time();
	return ['online_edit'=>1, 'edit_expire'=>date('Y-m-d H:i:s', $base + $days * 86400)];
}

/*
 * 用户买到手的在线编辑还能不能用：已开通，并且没有到期时间（永久）或者还没到期
 */
function user_online_edit_active($user){
	if(!$user || !isset($user['online_edit']) || intval($user['online_edit']) !== 1)return false;
	return empty($user['edit_expire']) || strtotime($user['edit_expire']) > time();
}

function user_online_edit_forever($user){
	return $user && isset($user['online_edit']) && intval($user['online_edit']) === 1 && empty($user['edit_expire']);
}

/*
 * 购买页、个人中心上显示的在线编辑开通情况
 */
function user_online_edit_text($user){
	if(!$user || !isset($user['online_edit']) || intval($user['online_edit']) !== 1)return '未开通';
	if(empty($user['edit_expire']))return '永久有效';
	return $user['edit_expire'].(strtotime($user['edit_expire']) > time() ? ' 到期' : ' 已过期');
}

/*
 * 当前登录用户的在线编辑状态文案，购买页「当前权限」和个人中心概览共用
 */
function current_online_edit_text(){
	global $userrow;
	//等级自带的不用另外买，写明是等级带的；等级不带时才看在线编辑包的开通情况
	if(level_can('online_edit'))return '会员等级自带';
	return user_online_edit_text($userrow);
}

/*
 * 没有到期时间、但已经有付费权限的，算永久权限（发放和购买页判断共用）
 */
function user_has_forever_permission($user){
	return empty($user['expiretime']) && (intval($user['upload_limit']) >= 0 || intval($user['upload_size']) >= 0
		|| (isset($user['level_id']) && intval($user['level_id']) > 0)
		|| (isset($user['down_speed']) && intval($user['down_speed']) >= 0));
}

/*
 * 速度的强弱：0 不限速最强，其余数字越大越快；-1 先换算成身份档位的速度再比。
 * 不能复用 permission_weight()：那里 -1 换算出来的 0 会被当成最弱，而速度的 0 是不限速。
 */
function speed_weight($value, $tier_kbps){
	$value = intval($value);
	if($value < 0)$value = intval($tier_kbps);
	return $value === 0 ? PHP_INT_MAX : $value;
}

/*
 * 取更快的那个速度（用于永久用户，避免买了低档套餐反而被降速）
 */
function better_speed($current, $new_value, $tier_kbps){
	return speed_weight($new_value, $tier_kbps) >= speed_weight($current, $tier_kbps) ? intval($new_value) : intval($current);
}

/*
 * 套餐卡片和后台列表上显示的每日数量文案
 */
function plan_limit_display($plan){
	$mode = isset($plan['limit_mode']) ? $plan['limit_mode'] : 'set';
	$value = intval($plan['upload_limit']);
	if($mode === 'add')return '在现有基础上 +'.max(0, $value).' 个/天';
	return plan_limit_text($value, '个/天');
}

/*
 * 确认收款并发货。用带条件的更新做幂等，只有真正把状态改过来的那一次才发权限，
 * 所以前端轮询、异步通知、同步跳转三条路同时到达也不会重复发放。
 *
 * 条件是 status<>1 而不是 status=0：订单可能因为用户换了套餐而被关掉（status=2），
 * 但人家在旧二维码上把钱付了，这种也必须照常发货，不能收了钱不认账。
 */
function finish_order($order, $pay_trade_no){
	global $DB;
	$started = false;
	try{
		if(!$DB->beginTransaction())return false;
		$started = true;
		//重读并锁定订单；不同订单还须锁用户，避免加量/续期互相覆盖。
		$current = $DB->getRow("SELECT * FROM pre_order WHERE id=:id LIMIT 1 FOR UPDATE", [':id'=>intval($order['id'])]);
		if(!$current)throw new \RuntimeException('Order unavailable');
		if(intval($current['status']) !== 1){
			if(!grant_plan_to_user($current['uid'], $current, true))throw new \RuntimeException('Grant failed');
			$stmt = $DB->query("UPDATE pre_order SET status=1, paytime=NOW(), alipay_no=:no WHERE id=:id AND status<>1",
				[':no'=>$pay_trade_no, ':id'=>intval($current['id'])]);
			if(!$stmt || $stmt->rowCount() !== 1)throw new \RuntimeException('Order update failed');
		}
		if(!$DB->commit())throw new \RuntimeException('Commit failed');
		return true;
	}catch(\Throwable $e){
		if($started){try{$DB->rollBack();}catch(\Throwable $ignored){}}
		return false;
	}
}

/*
 * 查一笔订单在支付渠道那边是否已经付款，付了就发货
 */
function check_order_paid($order){
	//1013 之前的老订单没有这个字段，一律按当面付处理
	$pay_type = isset($order['pay_type']) ? $order['pay_type'] : 'alipay';
	if($pay_type === 'epay'){
		$res = epay_client()->query($order['trade_no']);
	}else{
		$res = alipay_client()->query($order['trade_no']);
	}
	if($res['code'] != 0)return ['code'=>-1, 'msg'=>$res['msg']];
	if(empty($res['paid']))return ['code'=>0, 'paid'=>0];

	/*
	 * 说“已支付”还不够，必须确认它说的就是这一笔：
	 *   - 响应里的商户订单号要等于我们问的那个（不绑这一条，别人重放一份真实的已支付
	 *     响应就能把任意未支付订单变成已支付）
	 *   - 到账金额不能少于订单金额，渠道没返回金额的一律不自动发货，留给后台人工确认
	 */
	$echo_no = isset($res['out_trade_no']) ? trim($res['out_trade_no']) : '';
	if($echo_no === '' || $echo_no !== trim($order['trade_no'])){
		return ['code'=>-1, 'msg'=>'支付渠道返回的订单号与本地订单对不上，已停止发放，请联系站长'];
	}
	$amount = isset($res['amount']) ? $res['amount'] : (isset($res['money']) ? $res['money'] : '');
	if($amount === '' || $amount === null){
		return ['code'=>-1, 'msg'=>'支付渠道没有返回金额，无法核对，请联系站长'];
	}
	if(round(floatval($amount), 2) + 0.001 < round(floatval($order['price']), 2)){
		return ['code'=>-1, 'msg'=>'到账金额与订单金额不一致，已停止发放，请联系站长'];
	}
	if(!finish_order($order, isset($res['trade_no']) ? $res['trade_no'] : '')){
		return ['code'=>-1, 'paid'=>0, 'msg'=>'支付已确认，权限发放暂未完成，请稍后重试'];
	}
	return ['code'=>0, 'paid'=>1];
}

/*
 * 兜底：把这个用户最近还没入账的订单拿去支付渠道问一遍，付过的补发。
 *
 * 当面付没有异步通知，用户扫码付完直接关掉页面的话就没人轮询了，订单会一直挂在待支付。
 * 打开购买页和重新下单时各查一次，这种漏单基本就补回来了。
 */
function rescue_pending_orders($uid, $max = 2){
	global $DB;
	$uid = intval($uid);
	$rows = $DB->getAll("SELECT * FROM pre_order WHERE uid=".$uid." AND status<>1
		AND addtime > DATE_SUB(NOW(), INTERVAL 2 HOUR) ORDER BY id DESC LIMIT ".intval($max));
	if(!is_array($rows) || !$rows)return 0;
	$paid = 0;
	foreach($rows as $row){
		$res = check_order_paid($row);
		if($res['code'] == 0 && !empty($res['paid']))$paid++;
	}
	return $paid;
}

/*
 * 商户订单号：日期 + 用户 + 随机，26 位以内，支付宝要求同一 appid 下唯一
 */
function build_trade_no($uid){
	return date('YmdHis').str_pad(intval($uid) % 100000, 5, '0', STR_PAD_LEFT).mt_rand(1000, 9999);
}

/*
 * 默认外观：新装站点、以及配置里没有外观或存了个不认识的值时都用它。
 * 想换默认外观只改这一处，其余地方一律调这个函数。
 */
function default_site_theme(){
	return 'console';
}

/*
 * 站点外观的全部可选值。外观现在是 themes/<id>/ 下的内置主题包（DEC-20261025-003），
 * 列表从主题注册表读；themes/ 没传全、一个都读不到时退回下面这份写死的老名单，保证还能正常显示。
 */
function site_theme_keys(){
	$keys = theme_flag_keys(null);
	return $keys ? $keys : theme_builtin_fallback(null);
}

/*
 * 「工作台家族」：蓝白工作台风和它的几个变体（深空科技风 / 紫韵会员风 / 清爽极简风 / 蓝天白云风……）。
 * 共用同一套结构（分组侧栏 + 顶部搜索条 + 横幅 + 统计卡 + 文件面板 + 右侧数据列），
 * 区别只在配色、横幅表现和几块可选内容，所以 body 上统一挂 studio-layout，结构样式只写一份。
 * 主题包里带 studio 标记（theme.json 的 flags）的就是这一家。
 */
function studio_family_keys(){
	return theme_flag_keys('studio', true);
}

/*
 * 结构型（布局型）外观，body 上要额外挂 layout-theme；主题包里带 layout 标记的就是
 */
function layout_theme_keys(){
	return theme_flag_keys('layout', true);
}

/* 主题注册表读不到时的老名单（themes/ 目录缺失时兜底） */
function theme_builtin_fallback($flag){
	if($flag === 'studio')return ['studio', 'nebula', 'royal', 'crisp', 'azure', 'neo', 'skyline'];
	if($flag === 'layout')return ['dashboard', 'console', 'portal', 'workspace', 'mac', 'cockpit', 'studio', 'nebula', 'royal', 'crisp', 'azure', 'neo', 'skyline'];
	return ['cloud', 'night', 'neon', 'aurora', 'onefour', 'celadon', 'lilac', 'paper',
		'blush', 'sky', 'mint', 'sunset', 'abyss', 'emerald', 'sakura',
		'dashboard', 'console', 'portal', 'workspace', 'mac', 'cockpit', 'studio', 'nebula', 'royal', 'crisp', 'azure', 'neo', 'skyline'];
}

/*
 * 带某个标记的主题 id（$flag 为 null 时是全部，内置的和站长上传的都算）。
 * 标记沿继承链合并：继承了工作台风的上传主题也算工作台家族（结构样式要按 studio-layout 走）。
 * $fallback 为 true 时注册表为空就用老名单。
 */
function theme_flag_keys($flag, $fallback = false){
	$out = [];
	foreach(theme_registry() as $id => $m){
		if($flag === null || in_array($flag, theme_flags($id), true))$out[] = $id;
	}
	if(!$out && $fallback && !theme_registry())return theme_builtin_fallback($flag);
	return $out;
}

/*
 * 每套外观自带的颜色：a=主色，b=副色，deg=渐变角度，
 * mid=三段渐变的中间色（只有渐变仪表盘风的额度卡用），
 * pg/sf/tx/ln=页面底色 / 面板底色 / 正文色 / 边框色，也就是 --page-bg、--surface、
 *   --text、--line 这四个变量的原值：这几个是灰白系，不跟着主色的色相走，单独给出来让人改，
 * bg=整页背景渐变的色标 + 角度（只有本来就铺满渐变背景的外观才有），
 * glass=1 表示这套外观的导航条和大标题本来就是渐变的，跟着一起换。
 * 这里的值全部取自 assets/css/style.css 里各外观现用的颜色，
 * 后台“恢复默认”就是回到这张表，改这里等于改默认落点。
 */
function theme_gradient_specs(){
	return [
		'cloud'     => ['a'=>'#2f86ff', 'b'=>'#6e9eff', 'deg'=>135, 'pg'=>'#eef7ff', 'sf'=>'#ffffff', 'tx'=>'#19304f', 'ln'=>'#e3edf8'],
		'night'     => ['a'=>'#2f86ff', 'b'=>'#7c5cff', 'deg'=>135, 'pg'=>'#070d16', 'sf'=>'#0f1724', 'tx'=>'#dbe8ff', 'ln'=>'#26354f', 'bg'=>['#0b1320', '#060b12'], 'bgdeg'=>180],
		'neon'      => ['a'=>'#2f86ff', 'b'=>'#7b3dff', 'deg'=>135, 'pg'=>'#050917', 'sf'=>'#0b1427', 'tx'=>'#e7efff', 'ln'=>'#24406f', 'bg'=>['#071024', '#050917'], 'bgdeg'=>180, 'glass'=>1],
		'aurora'    => ['a'=>'#5fe7ff', 'b'=>'#b872ff', 'deg'=>135, 'pg'=>'#1a2772', 'sf'=>'#ffffff', 'tx'=>'#eef5ff', 'ln'=>'#ffffff', 'bg'=>['#183d86', '#332980', '#561a82'], 'bgdeg'=>135, 'glass'=>1],
		'onefour'   => ['a'=>'#f5f6f8', 'b'=>'#aeb3bd', 'deg'=>90, 'pg'=>'#040404', 'sf'=>'#070709', 'tx'=>'#e7e8ec', 'ln'=>'#ffffff'],
		'celadon'   => ['a'=>'#2b9c9c', 'b'=>'#1f8080', 'deg'=>135, 'pg'=>'#eef6f5', 'sf'=>'#ffffff', 'tx'=>'#123234', 'ln'=>'#187878'],
		'lilac'     => ['a'=>'#6d5dd3', 'b'=>'#574ab5', 'deg'=>135, 'pg'=>'#f4f3fb', 'sf'=>'#ffffff', 'tx'=>'#211c3d', 'ln'=>'#6052be'],
		'paper'     => ['a'=>'#3f3f3d', 'b'=>'#242423', 'deg'=>135, 'pg'=>'#faf9f6', 'sf'=>'#ffffff', 'tx'=>'#1c1b18', 'ln'=>'#787262'],
		'blush'     => ['a'=>'#e0648a', 'b'=>'#c44f74', 'deg'=>135, 'pg'=>'#fdf4f6', 'sf'=>'#ffffff', 'tx'=>'#3a1c25', 'ln'=>'#be6e87'],
		'sky'       => ['a'=>'#0ea5e9', 'b'=>'#0284c7', 'deg'=>135, 'pg'=>'#eff8fd', 'sf'=>'#ffffff', 'tx'=>'#0b2637', 'ln'=>'#0e78b4'],
		'mint'      => ['a'=>'#22b573', 'b'=>'#17945c', 'deg'=>135, 'pg'=>'#f0faf4', 'sf'=>'#ffffff', 'tx'=>'#0e2c1b', 'ln'=>'#1e9664'],
		'sunset'    => ['a'=>'#ffb057', 'b'=>'#ff6b9d', 'deg'=>135, 'pg'=>'#4a1136', 'sf'=>'#ffffff', 'tx'=>'#fff3ea', 'ln'=>'#ffffff', 'bg'=>['#5a1030', '#96241f', '#c2410c'], 'bgdeg'=>135, 'glass'=>1],
		'abyss'     => ['a'=>'#38e0d8', 'b'=>'#7dd3fc', 'deg'=>135, 'pg'=>'#07293a', 'sf'=>'#ffffff', 'tx'=>'#e8fbff', 'ln'=>'#ffffff', 'bg'=>['#062a3d', '#0b4152', '#0a5f63'], 'bgdeg'=>135, 'glass'=>1],
		'emerald'   => ['a'=>'#4ade80', 'b'=>'#5eead4', 'deg'=>135, 'pg'=>'#083826', 'sf'=>'#ffffff', 'tx'=>'#eafff3', 'ln'=>'#ffffff', 'bg'=>['#07361f', '#0b5137', '#0f6b57'], 'bgdeg'=>135, 'glass'=>1],
		'sakura'    => ['a'=>'#e0648a', 'b'=>'#8b5cf6', 'deg'=>135, 'pg'=>'#fdf2f8', 'sf'=>'#ffffff', 'tx'=>'#3d2030', 'ln'=>'#ffffff', 'bg'=>['#ffe4ef', '#f0e7ff', '#dff1fe'], 'bgdeg'=>135, 'glass'=>1],
		'dashboard' => ['a'=>'#4f6bff', 'b'=>'#22c55e', 'deg'=>90, 'pg'=>'#eef1f8', 'sf'=>'#ffffff', 'tx'=>'#1f2430', 'ln'=>'#e7eaf1'],
		'console'   => ['a'=>'#3867f4', 'b'=>'#7b61ff', 'deg'=>90, 'pg'=>'#f5f7fb', 'sf'=>'#ffffff', 'tx'=>'#151c2d', 'ln'=>'#e7eaf0'],
		'portal'    => ['a'=>'#0d7c57', 'b'=>'#2aa773', 'deg'=>90, 'pg'=>'#f6f8f5', 'sf'=>'#ffffff', 'tx'=>'#17211d', 'ln'=>'#dfe7e2'],
		'workspace' => ['a'=>'#f4c95d', 'b'=>'#5ed6a0', 'deg'=>90, 'pg'=>'#10141b', 'sf'=>'#171c25', 'tx'=>'#edf1f7', 'ln'=>'#2a313d'],
		'mac'       => ['a'=>'#0a84ff', 'b'=>'#5e5ce6', 'deg'=>90, 'pg'=>'#e7e9ee', 'sf'=>'#ffffff', 'tx'=>'#1d1d1f', 'ln'=>'#e6e6ea'],
		'cockpit'   => ['a'=>'#6d5df6', 'b'=>'#b06ae8', 'mid'=>'#8b5cf6', 'deg'=>115, 'pg'=>'#f3f4fa', 'sf'=>'#ffffff', 'tx'=>'#191d33', 'ln'=>'#ecedf6'],
		'studio'    => ['a'=>'#3b7dfb', 'b'=>'#6f8dfd', 'deg'=>135, 'pg'=>'#f2f5fb', 'sf'=>'#ffffff', 'tx'=>'#1f2a44', 'ln'=>'#e8edf7'],
		'nebula'    => ['a'=>'#2f7bff', 'b'=>'#22d3ee', 'deg'=>135, 'pg'=>'#050c1f', 'sf'=>'#0b1730', 'tx'=>'#dce8ff', 'ln'=>'#1b2c50', 'bg'=>['#04091a', '#071433', '#050c1f'], 'bgdeg'=>160, 'glass'=>1],
		'royal'     => ['a'=>'#6366f1', 'b'=>'#a78bfa', 'deg'=>135, 'pg'=>'#eef1fd', 'sf'=>'#ffffff', 'tx'=>'#231d48', 'ln'=>'#e6e6fa'],
		'crisp'     => ['a'=>'#2563eb', 'b'=>'#60a5fa', 'deg'=>135, 'pg'=>'#f7f9fc', 'sf'=>'#ffffff', 'tx'=>'#0f172a', 'ln'=>'#e9eef6'],
		'azure'     => ['a'=>'#3b82f6', 'b'=>'#7dd3fc', 'deg'=>135, 'pg'=>'#eef6ff', 'sf'=>'#ffffff', 'tx'=>'#14314f', 'ln'=>'#dfeafc'],
		//潮酷涂鸦风的边框就是纯黑，ln 保持 #111111，别在配色里被算成"线条色"跟着主色跑
		'neo'       => ['a'=>'#ff6b2c', 'b'=>'#2f6bff', 'deg'=>135, 'pg'=>'#f7f2e8', 'sf'=>'#fffdf8', 'tx'=>'#141414', 'ln'=>'#111111'],
		'skyline'   => ['a'=>'#2563eb', 'b'=>'#38bdf8', 'deg'=>135, 'pg'=>'#f4f7fc', 'sf'=>'#ffffff', 'tx'=>'#1a2540', 'ln'=>'#e6ecf6'],
	];
}

/*
 * #rgb / #rrggbb 都收，其余一律返回空串，交给调用处回退默认色。
 */
function normalize_hex_color($v){
	$v = strtolower(trim((string)$v));
	if(preg_match('/^#([0-9a-f]{3})$/', $v, $m)){
		return '#'.$m[1][0].$m[1][0].$m[1][1].$m[1][1].$m[1][2].$m[1][2];
	}
	return preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : '';
}

/*
 * #rrggbb -> rgba(r,g,b,alpha)，导航条那种半透明渐变要用
 */
function hex_to_rgba($hex, $alpha){
	$hex = normalize_hex_color($hex);
	if($hex === '')return 'transparent';
	return 'rgba('.hexdec(substr($hex, 1, 2)).','.hexdec(substr($hex, 3, 2)).','.hexdec(substr($hex, 5, 2)).','.$alpha.')';
}

/*
 * 把颜色往白（$pct>0）或往黑（$pct<0）推一点，用来生成按钮的 hover 色
 */
function shift_hex_color($hex, $pct){
	$hex = normalize_hex_color($hex);
	if($hex === '')return $hex;
	$out = '#';
	for($i = 1; $i < 7; $i += 2){
		$c = hexdec(substr($hex, $i, 2));
		$c = $pct >= 0 ? $c + (255 - $c) * $pct : $c * (1 + $pct);
		$out .= str_pad(dechex(max(0, min(255, (int)round($c)))), 2, '0', STR_PAD_LEFT);
	}
	return $out;
}

/*
 * 把提交上来的渐变配置洗干净：只留认识的外观、合法的颜色和角度，
 * 并且和默认值一样的整条丢掉——没改过的外观不落库，前台也就一行覆盖样式都不输出。
 * 返回可以直接存进配置表的 JSON 字符串（全是默认值时返回空串）。
 */
function normalize_theme_gradient($raw){
	if(is_string($raw))$raw = json_decode($raw, true);
	if(!is_array($raw))return '';
	$specs = theme_gradient_specs();
	$out = [];
	foreach($raw as $theme => $item){
		if(!isset($specs[$theme]) || !is_array($item))continue;
		$spec = $specs[$theme];
		$one = [];
		foreach(['a', 'b', 'mid', 'pg', 'sf', 'tx', 'ln'] as $k){
			if(!isset($spec[$k]))continue;
			$c = isset($item[$k]) ? normalize_hex_color($item[$k]) : '';
			if($c !== '' && $c !== normalize_hex_color($spec[$k]))$one[$k] = $c;
		}
		if(isset($item['deg'])){
			$deg = max(0, min(360, (int)$item['deg']));
			if($deg !== (int)$spec['deg'])$one['deg'] = $deg;
		}
		if(isset($spec['bg'])){
			$bg = [];
			$changed = false;
			foreach($spec['bg'] as $i => $def){
				$c = isset($item['bg'][$i]) ? normalize_hex_color($item['bg'][$i]) : '';
				if($c === '')$c = $def;
				if($c !== $def)$changed = true;
				$bg[] = $c;
			}
			if($changed)$one['bg'] = $bg;
			if(isset($item['bgdeg'])){
				$bgdeg = max(0, min(360, (int)$item['bgdeg']));
				if($bgdeg !== (int)$spec['bgdeg'])$one['bgdeg'] = $bgdeg;
			}
		}
		if($one)$out[$theme] = $one;
	}
	return $out ? json_encode($out) : '';
}

/*
 * 读出某套外观最终生效的渐变参数（自定义的盖在默认值上）。
 * $only_custom=true 时，没被后台改过的外观返回 false，用来决定要不要输出覆盖样式。
 */
function theme_gradient_of($theme, $only_custom = false){
	global $conf;
	$specs = theme_gradient_specs();
	if(!isset($specs[$theme]))return false;
	$spec = $specs[$theme];
	$saved = isset($conf['theme_gradient']) ? json_decode($conf['theme_gradient'], true) : null;
	$custom = (is_array($saved) && isset($saved[$theme]) && is_array($saved[$theme])) ? $saved[$theme] : [];
	if($only_custom && !$custom)return false;
	$val = [
		'a'   => isset($custom['a']) ? normalize_hex_color($custom['a']) : '',
		'b'   => isset($custom['b']) ? normalize_hex_color($custom['b']) : '',
		'deg' => isset($custom['deg']) ? max(0, min(360, (int)$custom['deg'])) : $spec['deg'],
	];
	if($val['a'] === '')$val['a'] = $spec['a'];
	if($val['b'] === '')$val['b'] = $spec['b'];
	//三段渐变的中间色，以及页面底 / 面板底 / 正文 / 边框这四个界面底色：
	//有自定义就用自定义的，没有就是这套外观原来的值
	foreach(['mid', 'pg', 'sf', 'tx', 'ln'] as $k){
		if(!isset($spec[$k]))continue;
		$c = isset($custom[$k]) ? normalize_hex_color($custom[$k]) : '';
		$val[$k] = $c !== '' ? $c : $spec[$k];
	}
	if(isset($spec['bg'])){
		$bg = [];
		foreach($spec['bg'] as $i => $def){
			$c = isset($custom['bg'][$i]) ? normalize_hex_color($custom['bg'][$i]) : '';
			$bg[] = $c !== '' ? $c : $def;
		}
		$val['bg'] = $bg;
		$val['bgdeg'] = isset($custom['bgdeg']) ? max(0, min(360, (int)$custom['bgdeg'])) : $spec['bgdeg'];
	}
	if(!empty($spec['glass']))$val['glass'] = 1;
	return $val;
}

/*
 * 生成覆盖样式。$scope='front' 给前台页面，'admin' 给后台（后台挂的是 admin-theme-* 类）。
 * 没自定义过的外观返回空串——默认外观一个字节都不多输出。
 */
function theme_gradient_css($theme, $scope = 'front'){
	$val = theme_gradient_of($theme, true);
	if(!$val)return '';
	$a = $val['a'];
	$b = $val['b'];
	$deg = $val['deg'];
	$grad = 'linear-gradient('.$deg.'deg,'.$a.','.$b.')';
	$grad_hover = 'linear-gradient('.$deg.'deg,'.shift_hex_color($a, .14).','.shift_hex_color($b, .14).')';
	$bar = 'linear-gradient(90deg,'.$a.','.$b.')';
	if($scope === 'admin'){
		$s = 'body.admin-theme-'.$theme.'.admin-body ';
		$css  = $s.'.btn-primary{background:'.$grad.'!important;border-color:transparent!important}';
		$css .= $s.'.btn-primary:hover,'.$s.'.btn-primary:focus,'.$s.'.btn-primary:active,'.$s.'.btn-primary:active:focus{background:'.$grad_hover.'!important;border-color:transparent!important}';
		$css .= $s.'.progress-bar{background:'.$bar.'!important}';
		return $css;
	}
	$s = 'body.theme-'.$theme.' ';
	$css  = $s.'.btn-primary,'.$s.'.btn-raised.btn-primary{background:'.$grad.'!important;border-color:transparent!important}';
	$css .= $s.'.btn-primary:hover,'.$s.'.btn-primary:focus,'.$s.'.btn-raised.btn-primary:hover,'.$s.'.btn-raised.btn-primary:focus{background:'.$grad_hover.'!important;border-color:transparent!important}';
	$css .= $s.'.progress-bar{background:'.$bar.'!important}';
	$css .= $s.'.pagination>li>a:hover,'.$s.'.pagination>.active>a,'.$s.'.pagination>.active>a:hover,'.$s.'.pagination>.active>a:focus{background:'.$grad.'!important;border-color:transparent!important;color:#fff!important}';
	$css .= $s.'.file-action:hover{background:'.$grad.'!important;color:#fff!important}';
	$css .= $s.'.searchbox .btn:hover,'.$s.'.searchbox .btn:focus{background:'.$grad.'!important;color:#fff!important}';
	$css .= $s.'.tab-content .input-group-btn .copy-btn:hover,'.$s.'.tab-content .input-group-btn .copy-btn:focus{background:'.$grad.'!important;border-color:transparent!important;color:#fff!important}';
	$css .= $s.'#upload_frame .checkbox input[type="checkbox"]:checked+.checkbox-material .check{background:'.$grad.'!important;border-color:'.$b.'!important}';
	$css .= $s.'.layout-side-bar i{background:'.$bar.'!important}';
	if(isset($val['mid'])){
		//渐变仪表盘风的额度卡整块就是这一条变量
		$css .= 'body.theme-'.$theme.'{--cockpit-grad:linear-gradient('.$deg.'deg,'.$a.' 0,'.$val['mid'].' 46%,'.$b.' 100%)}';
	}
	if(!empty($val['glass'])){
		$css .= $s.'.navbar-default .navbar-nav>li.active>a,'.$s.'.navbar-default .navbar-nav>li>a:hover,'.$s.'.navbar-default .navbar-nav>li>a:focus{background:linear-gradient(135deg,'.hex_to_rgba($a, '.24').','.hex_to_rgba($b, '.26').')!important}';
		$css .= $s.'.well.bs-component h2{background:linear-gradient(92deg,'.$a.','.$b.')!important;-webkit-background-clip:text!important;background-clip:text!important;color:transparent!important}';
		$css .= $s.'.well.bs-component h2:after{background:'.$bar.'!important}';
	}
	if(isset($val['bg'])){
		$stops = [];
		$last = count($val['bg']) - 1;
		foreach($val['bg'] as $i => $c){
			$stops[] = $c.' '.($last > 0 ? round($i * 100 / $last) : 0).'%';
		}
		$page = 'radial-gradient(circle at 15% 9%,'.hex_to_rgba($a, '.26').',transparent 32%),radial-gradient(circle at 84% 61%,'.hex_to_rgba($b, '.26').',transparent 36%),linear-gradient('.$val['bgdeg'].'deg,'.implode(',', $stops).')';
		$css .= 'body.theme-'.$theme.'{background:'.$page.'!important}';
		//窄屏上原样式本来就退成两段纯渐变，覆盖时跟着退，省得手机上糊一片
		$css .= '@media (max-width:767px){body.theme-'.$theme.'{background:linear-gradient('.$val['bgdeg'].'deg,'.$val['bg'][0].','.$val['bg'][$last].')!important}}';
	}
	return $css;
}

/*
 * 直接吐一段 <style>，页面里 echo 一下就行；没自定义就是空串
 */
function theme_gradient_style($theme, $scope = 'front'){
	$css = theme_gradient_css($theme, $scope);
	return $css === '' ? '' : "\n<style id=\"theme-grad\">".$css."</style>\n";
}

/*
 * 把当前外观写进静态的 404.html。
 * 404.html 是纯静态文件，读不到数据库里的外观配置，所以在后台保存外观时
 * 直接改掉它的 <body class="...">，错误页就能跟着当前外观走。
 * 自定义渐变同理，顺手把生成好的那段 <style id="theme-grad"> 也写进去。
 * 文件不存在或没有写权限时静默跳过，页面仍会用它自带的默认配色显示。
 */
function sync_404_theme($theme){
	if(!in_array($theme, site_theme_keys(), true))return false;
	$file = ROOT.'404.html';
	if(!is_file($file) || !is_writable($file))return false;
	$html = @file_get_contents($file);
	//确认是本程序的 404 页再改，避免误伤用户自己换上去的页面
	if($html === false || strpos($html, 'errorpage-card') === false)return false;
	$class = theme_chain_classes($theme, 'theme-').(in_array($theme, layout_theme_keys(), true) ? ' layout-theme' : '');
	$count = 0;
	//打上 data-theme-synced 标记：页面里的兜底脚本看到它就不再用浏览器里存的旧外观覆盖
	$new = preg_replace('/<body class="[^"]*"[^>]*>/', '<body class="'.$class.'" data-theme-synced="1">', $html, 1, $count);
	if(!$count || $new === null)return false;
	//自定义配色同样写死进去：先清掉上一次写的那两段，再按当前配置补上（没自定义就只清不补）
	$new = preg_replace('#\s*<link[^>]*id="theme-recolor"[^>]*>#s', '', $new);
	$new = preg_replace('#\s*<style id="theme-grad">.*?</style>#s', '', $new);
	$new = preg_replace('#\s*<link[^>]*data-theme-style="1"[^>]*>#s', '', $new);
	$new = preg_replace('#\s*<style id="theme-settings">.*?</style>#s', '', $new);
	$extra = '';
	//主题包自己的样式表和主题设置生成的 CSS 变量（DEC-20261025-003；内置外观都没有，这两段为空）
	if(function_exists('theme_asset_list')){
		foreach(theme_asset_list($theme, 'styles', '/') as $st)$extra .= '<link href="'.htmlspecialchars($st['url'], ENT_QUOTES, 'UTF-8').'" rel="stylesheet" data-theme-style="1">'."\n";
		$settings_css = theme_settings_css($theme).theme_settings_bridge_css($theme, 'front');
		if($settings_css !== '')$extra .= '<style id="theme-settings">'.$settings_css.'</style>'."\n";
	}
	//整套换色走生成好的样式文件；生成不出来（目录不可写）就算了，错误页保持原配色
	if(function_exists('theme_recolor_url')){
		$url = theme_recolor_url($theme);
		if($url !== '')$extra .= '<link href="/'.$url.'" rel="stylesheet" id="theme-recolor">'."\n";
	}
	$extra .= rtrim(theme_gradient_style($theme));
	$extra = trim($extra);
	if($extra !== '')$new = str_replace('</head>', $extra."\n</head>", $new);
	if($new === $html)return true;
	return @file_put_contents($file, $new, LOCK_EX) !== false;
}

/*
 * 把 sync_404_theme() 会改写的那几处抹平，剩下的才是 404.html 自己的内容。
 * 在线更新比对文件时用（oupd_plan）：站点上的 404.html 写进了当前外观，直接比永远和仓库里的不一样，
 * 每次核对都把它列成「要更新」，更新完收尾又被写回当前外观，下次核对还在。
 * 上面那个函数改写的地方有增减，这里要跟着改。出错返回 false。
 */
function sync_404_theme_strip($html){
	$html = preg_replace('/<body class="[^"]*"[^>]*>/', '<body>', (string)$html, 1);
	if($html !== null)$html = preg_replace('#\s*<link[^>]*id="theme-recolor"[^>]*>#s', '', $html);
	if($html !== null)$html = preg_replace('#\s*<style id="theme-grad">.*?</style>#s', '', $html);
	if($html !== null)$html = preg_replace('#\s*<link[^>]*data-theme-style="1"[^>]*>#s', '', $html);
	if($html !== null)$html = preg_replace('#\s*<style id="theme-settings">.*?</style>#s', '', $html);
	return $html === null ? false : $html;
}

/*
 * 后台 ajax.php?act=set 允许写入的配置键白名单。
 * 这个接口原来是 foreach($_POST) 全部落库，任何能在后台页面里发请求的脚本
 * （比如以前那个第三方 JSONP）都能顺手改掉 admin_pwd、存储密钥等敏感项。
 * 管理员账号和密码走 set_account.php 自己的表单（要验旧密码），不从这里改。
 */
function admin_setting_keys(){
	return [
		'aliyun_ak', 'aliyun_sk', 'api_open', 'api_referer', 'api_auth_mode',
		'api_key_limit', 'api_key_expire_days',
		'apiurl', 'blackip', 'blackip_list', 'description', 'downfile_domain',
		'downfile_protocol', 'downfile_type', 'down_speed_guest', 'down_speed_guest_unit',
		'down_speed_user', 'down_speed_user_unit', 'down_speed_vip', 'down_speed_vip_unit',
		'filepath', 'filesearch',
		//用户文件夹（虚拟目录）：总开关 + 开放范围，相关决定 DEC-20260928-001
		'folder_open', 'folder_mode', 'folder_uids',
		'forcelogin', 'gg_file', 'gonggao', 'green_check',
		'green_check_porn', 'green_check_region', 'green_check_terrorism', 'green_label_porn',
		'green_self_api', 'green_self_token', 'green_self_block', 'green_self_review',
		'green_self_timeout',
		'green_ai_format', 'green_ai_api', 'green_ai_key', 'green_ai_model', 'green_ai_prompt',
		'green_ai_timeout', 'green_ai_video_timeout', 'green_ai_max_tokens',
		'green_ai_block', 'green_ai_review', 'green_ai_failopen',
		'green_video', 'green_video_block', 'green_video_review', 'green_video_hit',
		'green_video_interval', 'green_video_frames', 'green_video_maxlen',
		'green_video_maxsize', 'green_video_timeout', 'green_video_shot',
		//检测命中后给站长发信：green_notify_last / green_notify_skip 是合并间隔的
		//运行时状态，由 green_notify_send() 自己写，不从表单进来
		'green_notify', 'green_notify_mail', 'green_notify_interval',
		//ip_proxy_trust：可信反向代理地址，只有这些地址传来的转发头才算数
		'green_label_terrorism', 'ip_type', 'ip_proxy_trust', 'keywords', 'login_apiurl',
		'login_appid', 'login_appkey', 'login_qq', 'login_wx',
		//快捷登录按钮外观：底色 / 图标颜色 / 图标，保存时由 login_btn_normalize() 把关
		'login_qq_color', 'login_qq_icon_color', 'login_qq_icon',
		'login_wx_color', 'login_wx_icon_color', 'login_wx_icon',
		'name_block', 'obs_ak', 'obs_bucket', 'obs_endpoint',
		'obs_sk', 'online_edit_mode', 'online_edit_uids', 'oss_ak',
		'oss_bucket', 'oss_endpoint', 'oss_sk', 'qcloud_bucket',
		'qcloud_green_id', 'qcloud_green_key', 'qcloud_id', 'qcloud_key',
		'qcloud_region', 'qiniu_ak', 'qiniu_bucket', 'qiniu_domain',
		'qiniu_sk', 's3_ak', 's3_bucket', 's3_endpoint',
		's3_path_style', 's3_prefix', 's3_region', 's3_sk',
		'webdav_url', 'webdav_user', 'webdav_pass', 'webdav_path',
		//onedrive_refresh_token / access_token 由授权流程自己写，不从表单进来
		'onedrive_type', 'onedrive_client_id', 'onedrive_client_secret', 'onedrive_path',
		//openlist_cache_token / token_expire 由驱动登录后自己写，不从表单进来
		'openlist_url', 'openlist_user', 'openlist_pass', 'openlist_token', 'openlist_path',
		//subtitle：副标题，首页浏览器标签上接在网站标题后面
		'site_theme', 'theme_gradient', 'storage', 'storage_multi', 'storage_pool', 'storagename', 'title', 'subtitle', 'public_contact',
		//tongji 是老的单条「统计代码」，现在由 footer_codes 列表接替，留着只为兼容没保存过新列表的站点
		'tongji', 'footer_codes', 'type_audio', 'type_block', 'type_image',
		//upload_limit / upload_size 已并入会员等级（DEC-20261019-001），不再从设置表单写；库里的旧值留给升级迁移和兜底用
		'type_video', 'upload_per_minute', 'upload_show_default', 'uploadfile_type',
		'upyun_name', 'upyun_pwd', 'upyun_user', 'userlogin',
		'videoreview', 'violation_notice', 'violation_open', 'sponsor_open',
		//页脚「本站已安全运行」：开关与起算时间
		'runtime_open', 'runtime_start',
		'alipay_open', 'alipay_appid', 'alipay_public_key', 'alipay_private_key',
		'epay_open', 'epay_apiurl', 'epay_pid', 'epay_key', 'epay_type', 'epay_charset',
		'pay_subject',
		'buy_notice',
		//赞助页的三个收款码地址：漏在白名单外过，后台点保存会提示成功但值根本没写进去
		'sponsor_img_weixin', 'sponsor_img_qq', 'sponsor_img_alipay',
		//邮件发信：没有默认通道，勾选哪个用哪个，一个都不勾就是关闭
		'mail_from', 'mail_from_name',
		'mail_smtp_open', 'mail_smtp_host', 'mail_smtp_port', 'mail_smtp_secure',
		'mail_smtp_user', 'mail_smtp_pass',
		'mail_resend_open', 'mail_resend_key',
		'mail_brevo_open', 'mail_brevo_key',
		'mail_sendgrid_open', 'mail_sendgrid_key',
		'mail_reg_open', 'mail_code_expire', 'mail_send_interval',
		'mail_daily_limit', 'mail_ip_daily_limit', 'mail_domain_deny', 'mail_domain_mode', 'mail_domain_allow',
		'mail_hour_limit', 'mail_site_daily', 'mail_captcha_open',
	];
}

function is_admin_setting_key($k){
	return in_array($k, admin_setting_keys(), true);
}

function saveSetting($k, $v){
	global $DB;
	$scoped = \lib\StorageInstances::saveScoped($k, $v);
	if($scoped !== null)return $scoped;
	return $DB->exec("REPLACE INTO pre_config SET v=:v,k=:k", [':v'=>$v, ':k'=>$k]);
}

function size_format($size)
{
	if ($size<1024) {
		$size.=' B';
	} else {
		$size/=1024;
		if ($size<1024) {
			$size=round($size, 2).' KB';
		} else {
			$size/=1024;
			if ($size<1024) {
				$size=round($size, 2).' MB';
			} else {
				$size/=1024;
				if ($size<1024) {
					$size=round($size, 2).' GB';
				} else {
					//原来最大只到 GB：满 1024GB 之后一条分支都不命中，返回的是一个没有单位的
					//裸数字（网盘总占用、云盘配额都很容易超过 1TB），这里补上 TB 档
					$size=round($size/1024, 2).' TB';
				}
			}
		}
	}
	return $size;
}

/* ==================== 会员等级 ====================
 *
 * 一个用户能做什么，只看他当前的会员等级（pre_level 里的一行权限表）：
 *   每日上传数量 / 单文件大小（自建等级 -1 同普通用户，0 不限；DEC-20261019-001）/ 下载速度（-1 跟随站点设置，0 不限）、在线编辑、用户文件夹、上传 API、
 *   能否用多存储里限定会员的存储、上传免审核。
 * 三个内置等级靠 type 认：1 游客、2 普通用户（注册默认，会员到期后也回到这里）、3 管理员（不受任何限制，
 * 只能在后台用户管理里手动给，不能卖）。其余 type=0 的是站长自己建的，套餐卖的就是它们。
 * 用户身上记 level_id（0 = 普通用户）和到期时间 expiretime，过了期自动按普通用户算。
 * 相关决定 DEC-20261010-002。
 */

//全部等级，按高低顺序（sort 小的在前）。一次请求只查一遍；后台改完等级要立刻重读时传 true
function level_all($reload = false){
	global $DB;
	static $list = null;
	if($list === null || $reload){
		$list = [];
		$rows = $DB->getAll("SELECT * FROM pre_level ORDER BY sort ASC, id ASC");
		if(is_array($rows)){
			foreach($rows as $row)$list[intval($row['id'])] = $row;
		}
	}
	return $list;
}

function level_get($id){
	$all = level_all();
	$id = intval($id);
	return isset($all[$id]) ? $all[$id] : null;
}

/*
 * 取内置等级：1 游客、2 普通用户、3 管理员。
 * 表里万一没有这一行（比如被人手工删了），给一份兜底的：游客和普通用户数值填 -1（数量、大小按站点原来的设置兜底，速度跟随站点设置）、功能都不开，
 * 管理员全部放开——宁可少给权限，也不能让页面因为取不到等级而报错。
 */
function level_builtin($type){
	$type = intval($type);
	foreach(level_all() as $level){
		if(intval($level['type']) === $type)return $level;
	}
	$admin = $type === 3;
	return [
		'id' => 0, 'type' => $type, 'sort' => $admin ? 100000 : ($type === 2 ? 10 : 0),
		'name' => $admin ? '管理员' : ($type === 2 ? '普通用户' : '游客'),
		'upload_limit' => $admin ? 0 : -1, 'upload_size' => $admin ? 0 : -1, 'down_speed' => $admin ? 0 : -1, 'traffic' => 0, 'upload_traffic' => 0, 'space' => 0,
		'online_edit' => $admin ? 1 : 0, 'folder' => $admin ? 1 : 0, 'api' => $admin ? 1 : 0,
		'storage_all' => $admin ? 1 : 0, 'no_review' => $admin ? 1 : 0, 'remark' => '',
	];
}

function level_is_admin($level){
	return $level && intval($level['type']) === 3;
}

//站长自己建、可以拿来卖的等级（内置的三个不算）
function level_is_custom($level){
	return $level && intval($level['type']) === 0;
}

/*
 * 这个用户当前生效的等级：记了等级并且还没到期就是那个等级，否则是普通用户。
 * 传进来的是 pre_user 的一行；没有到期时间表示永久。
 */
function user_level($user){
	if(!$user)return level_builtin(1);
	$id = isset($user['level_id']) ? intval($user['level_id']) : 0;
	if($id > 0 && (empty($user['expiretime']) || strtotime($user['expiretime']) > time())){
		$level = level_get($id);
		//等级被删了、或者被错设成「游客」的，一律按普通用户
		if($level && intval($level['type']) !== 1)return $level;
	}
	return level_builtin(2);
}

//当前访客的等级：没登录是游客
function current_level(){
	global $islogin2, $userrow;
	return empty($islogin2) ? level_builtin(1) : user_level($userrow);
}

//当前访客的等级有没有某项功能（online_edit / folder / api / storage_all / no_review）；管理员全部都有
function level_can($key){
	$level = current_level();
	return level_is_admin($level) || (isset($level[$key]) && intval($level[$key]) === 1);
}

/*
 * 后台在用户管理里给这个人「单独调整」的数值（upload_limit / upload_size / down_speed）。
 * -1 表示没调，按等级走；调了的话在到期时间之内优先于等级。升级前买过旧套餐的用户，
 * 买到的额度也是记在这几个字段上，所以他们的权益会一直保留到原来的到期时间。
 */
function user_override($key){
	global $islogin2, $userrow;
	if(empty($islogin2) || !is_user_permission_active())return -1;
	return (isset($userrow[$key]) && $userrow[$key] !== null) ? intval($userrow[$key]) : -1;
}

/*
 * 这个用户还有效的加量额度（加量包买的，每天多传几个）。加量包有自己的到期时间 bonus_expire，
 * 不跟着会员到期时间走；有额度但没有到期时间的是永久的。
 */
function user_bonus_limit($user){
	if(!$user || !isset($user['bonus_limit']) || intval($user['bonus_limit']) <= 0)return 0;
	if(!empty($user['bonus_expire']) && strtotime($user['bonus_expire']) <= time())return 0;
	return intval($user['bonus_limit']);
}

/*
 * 上传时按等级放开的限制，上传入口（ajax.php、api.php）在认完身份之后调一次：
 *   等级带「上传免审核」的：不做视频人工审核，不受禁止类型、禁止文件名限制；
 *   管理员：再加上不做内容检测（鉴黄等）、不限每分钟上传次数。
 * 做法是把本次请求里的这几项设置关掉，后面的上传流程不用逐处判断。
 */
function level_apply_upload_exemptions(){
	global $conf;
	$level = current_level();
	$admin = level_is_admin($level);
	if($admin || intval($level['no_review']) === 1){
		$conf['videoreview'] = 0;
		$conf['type_block'] = null;
		$conf['name_block'] = null;
	}
	if($admin){
		$conf['green_check'] = 0;
		$conf['green_video'] = 0;
		$conf['upload_per_minute'] = 0;
	}
}

function is_user_permission_active($row = null){
	global $islogin2, $userrow;
	if($row === null) $row = $userrow;
	if(empty($islogin2) || empty($row)) return false;
	if(empty($row['expiretime'])) return true;
	return strtotime($row['expiretime']) > time();
}

/*
 * 一个等级实际的每日上传数量 / 单文件大小（$key 是 upload_limit / upload_size，0 不限）。
 * 这两项只在会员等级里设（DEC-20261019-001）：自建等级填 -1 表示「同普通用户」；
 * 游客、普通用户必须填具体值，万一还是 -1（站点还没跑 1029 的升级），临时按「文件上传设置」里原来的值算，
 * 升级时会把那个值写进等级。
 */
function level_upload_value($level, $key){
	global $conf;
	if(level_is_admin($level))return 0;
	$value = isset($level[$key]) ? intval($level[$key]) : -1;
	if($value >= 0)return $value;
	if(level_is_custom($level)){
		$normal = level_builtin(2);
		if(intval($normal[$key]) >= 0)return intval($normal[$key]);
	}
	return isset($conf[$key]) ? max(0, intval($conf[$key])) : 0;
}

function get_effective_upload_size_limit(){
	$level = current_level();
	if(level_is_admin($level))return 0;
	$own = user_override('upload_size');
	if($own >= 0)return $own;
	return level_upload_value($level, 'upload_size');
}

function get_effective_upload_count_limit(){
	global $islogin2, $userrow;
	$level = current_level();
	if(level_is_admin($level))return 0;
	//基础数量：单独调整过的用调整值，否则看等级
	$own = user_override('upload_limit');
	$base = $own >= 0 ? $own : level_upload_value($level, 'upload_limit');
	//加量包买的额度加在基础数量上；基础是“不限”时加多少都没意义
	if($base === 0)return 0;
	return $base + (!empty($islogin2) ? user_bonus_limit($userrow) : 0);
}

/* ==================== 多存储上传 ====================
 *
 * 后台可以同时开几个存储让用户上传时自己挑，每个存储再限定谁能用。
 * 配置只有两项，都在 pre_config 里：
 *   storage_multi = 0/1        总开关，关着的时候下面这一整套都不生效
 *   storage_pool  = oss:0|openlist:2   允许上传的存储和各自的门槛，顺序即前台下拉里的排序
 *                                     （当前存储除外，它由 storage_allowed_list() 恒排第一）
 *
 * 门槛（下面的「档位」）：0 所有人（含游客）、1 需登录、2 需要会员等级带「可用全部存储」。
 * 第三档原来叫「仅高级用户」，改成会员等级之后看的是当前等级的 storage_all（管理员恒有）。
 *
 * 「当前存储」($conf['storage']) 永远算在池子里、门槛恒为 0：它是全站兜底，
 * 万一池子配空了、或者访客的档位够不着任何一个，总得有个地方能写进去。
 */

//当前访客的档位：2 等级带「可用全部存储」、1 已登录、0 游客
function storage_user_tier(){
	global $islogin2;
	if(empty($islogin2))return 0;
	return level_can('storage_all') ? 2 : 1;
}

/*
 * 下载限速跟着文件的上传者走（DEC-20261010-003）：一个文件被下载时限多少速，看的是上传它的人，
 * 不看下载的人——上传者不限速，他的文件任何人下载都不限速。下面三个函数统一返回 KB/s，0 表示不限速。
 *
 * 某个用户「名下的文件」的下载速度：管理员等级不限速；后台给他单独调过速度的（有效期内）按调的值；
 * 否则看他当前的会员等级；等级填「跟随站点设置」的按「存储类型设置」里登录用户那一档。
 * 传 null 表示没有上传者（游客上传的文件、上传者账号已经删了），按游客那一档。
 */
function user_download_speed_kbps($user){
	if(!$user)return download_tier_speed_kbps(0);
	$level = user_level($user);
	if(level_is_admin($level))return 0;
	$active = empty($user['expiretime']) || strtotime($user['expiretime']) > time();
	if($active && isset($user['down_speed']) && $user['down_speed'] !== null && intval($user['down_speed']) >= 0){
		return intval($user['down_speed']);
	}
	if(intval($level['down_speed']) >= 0)return intval($level['down_speed']);
	return download_tier_speed_kbps(1);
}

/*
 * 下载某个文件时的速度上限，$owner_uid 是文件记录里的上传者（pre_file.uid，游客上传的是 0）。
 * 下载的人是谁不影响速度，唯一的例外：下载者自己是管理员等级时不限速（管理员等级不受任何限制）。
 */
function file_download_speed_kbps($owner_uid){
	if(level_is_admin(current_level()))return 0;
	return user_download_speed_kbps(file_owner_row($owner_uid));
}

//文件上传者的用户行，游客上传（uid 为 0）或账号已删除的返回 null。限速和分享流量都要查，一个请求只查一次
function file_owner_row($owner_uid){
	global $DB;
	static $cache = [];
	$owner_uid = intval($owner_uid);
	if($owner_uid <= 0)return null;
	if(!array_key_exists($owner_uid, $cache)){
		$row = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid'=>$owner_uid]);
		$cache[$owner_uid] = $row ? $row : null;
	}
	return $cache[$owner_uid];
}

/*
 * ================= 每月分享流量（DEC-20261022-001） =================
 * 一个上传者名下的文件被别人下载、预览、经文件夹分享取走的字节，按自然月累计在 pre_traffic（每月 1 日起重新计）。
 * 额度看上传者当前的会员等级（pre_level.traffic，MB/月：0 不限、自建等级 -1 同普通用户）；
 * 月额度用完后再扣流量包余额（pre_user.traffic_pack，字节，买来永久有效）。两样都用完，前台就不再给他的文件出流量。
 * 游客上传的文件、上传者账号已删除的文件没有人可以记，统一记在 uid 0 名下，共用「游客」等级的额度。
 *
 * 只有限额的上传者才计量：他的文件一律走网站中转，按实际输出的字节记（直链跳走之后本站看不到传了多少）。
 * 不限额的照旧，可以走直链，也不记。后台下载、内容检测回源、下载的人自己是管理员等级时不计也不拦。
 */

//一个等级每月的分享流量（MB），0 不限
function level_traffic_mb($level){
	if(level_is_admin($level))return 0;
	$value = isset($level['traffic']) ? intval($level['traffic']) : -1;
	if($value >= 0)return $value;
	if(level_is_custom($level)){
		$normal = level_builtin(2);
		if(isset($normal['traffic']) && intval($normal['traffic']) >= 0)return intval($normal['traffic']);
	}
	//内置等级还是 -1 只会出现在没跑 1030 升级的站点上，先按不限，免得升级前整站下不了
	return 0;
}

//一个上传者每月的分享流量额度（字节），0 不限；传 null 是游客上传的文件
function user_traffic_quota_bytes($user){
	return level_traffic_mb($user ? user_level($user) : level_builtin(1)) * 1048576;
}

//流量包余额（字节）
function user_traffic_pack_bytes($user){
	return ($user && isset($user['traffic_pack'])) ? max(0, (int)$user['traffic_pack']) : 0;
}

//某个上传者（0 是游客池）这个月已经用掉多少字节
function traffic_used_bytes($uid){
	global $DB;
	$bytes = $DB->getColumn("SELECT bytes FROM pre_traffic WHERE uid=:uid AND month=:m LIMIT 1", [':uid'=>max(0, intval($uid)), ':m'=>date('Ym')]);
	return $bytes ? (int)$bytes : 0;
}

/*
 * 个人中心、购买页显示用：['unlimited'=>不限, 'quota'=>月额度, 'used'=>本月已用, 'pack'=>流量包余额, 'left'=>还能用多少]，单位字节。
 * 本月已用超过月额度的部分已经从流量包里扣过了，所以 left = 月额度剩余 + 流量包余额。
 */
function user_traffic_info($user){
	$quota = user_traffic_quota_bytes($user);
	$pack = user_traffic_pack_bytes($user);
	$used = ($user && $quota > 0) ? traffic_used_bytes($user['uid']) : 0;
	return ['unlimited'=>$quota <= 0, 'quota'=>$quota, 'used'=>$used, 'pack'=>$pack, 'left'=>max(0, $quota - $used) + $pack];
}

//「已用 3.2 GB / 共 100 GB，流量包剩 50 GB」这样的一句话，个人中心和购买页用；不限的返回「不限」
function user_traffic_text($user){
	$info = user_traffic_info($user);
	if($info['unlimited'])return '不限';
	$text = '本月已用 '.size_format($info['used']).' / 共 '.size_format($info['quota']);
	if($info['pack'] > 0)$text .= '，分享流量包剩 '.size_format($info['pack']);
	if($info['left'] <= 0)$text .= '（已用完）';
	return $text;
}

/*
 * 下载某个文件时要不要计量。不计量返回 null；要计量返回 ['uid'=>记在谁名下, 'quota'=>月额度字节, 'left'=>还能用多少字节]。
 */
function file_traffic_state($owner_uid){
	if(level_is_admin(current_level()))return null;
	$owner = file_owner_row($owner_uid);
	if($owner && level_is_admin(user_level($owner)))return null;
	$quota = user_traffic_quota_bytes($owner);
	if($quota <= 0)return null;
	$uid = $owner ? intval($owner['uid']) : 0;
	$left = max(0, $quota - traffic_used_bytes($uid)) + user_traffic_pack_bytes($owner);
	return ['uid'=>$uid, 'quota'=>$quota, 'left'=>$left];
}

//流量用完时的回应：不带任何文件内容，也不能被缓存（下个月或者买了流量包就要恢复）
function traffic_exhausted_exit(){
	if(function_exists('header_remove'))header_remove('ETag');
	header('HTTP/1.1 403 Forbidden');
	header('Cache-Control: private, no-store, no-cache, must-revalidate');
	header('Content-Type: text/html; charset=utf-8');
	exit('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>流量已用完</title></head>'
		.'<body style="font:15px/1.7 -apple-system,BlinkMacSystemFont,\'Microsoft YaHei\',sans-serif;color:#555;text-align:center;padding:60px 16px">'
		.'<p>分享者本月的流量已经用完，暂时无法下载或预览这个文件。</p><p style="color:#999;font-size:13px">下个月 1 日自动恢复，或者等分享者购买分享流量包后再试。</p></body></html>');
}

/*
 * 不经过 file_output()、自己输出文件内容的地方（text.php、文件夹分享的文本预览）用：
 * 流量用完就拦下；要计量的话开始计，之后的内容必须走 download_output_chunk() 输出才记得上。
 */
function file_traffic_guard($owner_uid){
	$traffic = file_traffic_state($owner_uid);
	if(!$traffic)return;
	if($traffic['left'] <= 0)traffic_exhausted_exit();
	traffic_meter_start($traffic);
}

//请求结束时把这次实际输出的字节记到上传者名下（客户端中途断开也会走到这里，只记已经交出去的部分）
function traffic_meter_start($state){
	$GLOBALS['_download_bytes'] = 0;
	register_shutdown_function(function() use ($state){
		$bytes = isset($GLOBALS['_download_bytes']) ? intval($GLOBALS['_download_bytes']) : 0;
		if($bytes > 0)traffic_record($state['uid'], $state['quota'], $bytes);
	});
}

/*
 * 记一笔用量：先加到本月用量上，超出月额度的那一段再从流量包里扣。
 * 用 LAST_INSERT_ID(表达式) 拿到「这一笔加完之后」的累计值，同一上传者的几个下载同时结束也不会重复扣。
 */
function traffic_record($uid, $quota, $bytes){
	global $DB;
	$uid = max(0, intval($uid));
	$bytes = max(0, intval($bytes));
	$quota = max(0, intval($quota));
	if($bytes <= 0)return;
	$month = date('Ym');
	$n = $DB->exec("INSERT INTO pre_traffic (uid,month,bytes) VALUES ({$uid},'{$month}',{$bytes}) ON DUPLICATE KEY UPDATE bytes=LAST_INSERT_ID(bytes+{$bytes})");
	if($n === false)return;
	$after = intval($n) === 1 ? $bytes : (int)$DB->getColumn("SELECT LAST_INSERT_ID()");
	$before = max(0, $after - $bytes);
	$over = max(0, $after - $quota) - max(0, $before - $quota);
	if($over > 0 && $uid > 0){
		//字段是无符号的，不能直接减成负数
		$DB->exec("UPDATE pre_user SET traffic_pack=IF(traffic_pack>{$over}, traffic_pack-{$over}, 0) WHERE uid={$uid}");
	}
}

/*
 * ================= 每月上传流量（DEC-20261025-001） =================
 * 本站实际收到的上传字节，按自然月累计在 pre_upload_traffic（每月 1 日起重新计）。
 * 不管这次上传最后有没有建成文件记录都算：原来只按建成的记录限次数，没传完、重复传同一分块、
 * 故意报错 MD5 的上传都不占额度，有人就这样无限往站里灌数据跑流量，后台一个文件也看不到。
 * 登录用户按账号记（ukey = u:uid），游客按 IP 记（ukey = ip:ipkey）。额度看当前访客的会员等级
 * （pre_level.upload_traffic，MB/月：0 不限、自建等级 -1 同普通用户），管理员不限。
 * 月额度用完后再扣上传流量包余额（pre_user.upload_traffic_pack，字节，买来永久有效，DEC-20261025-002）；
 * 两样都用完只拒绝，下个月恢复。游客没有账号，只有按 IP 的月额度。
 * 请求体在 PHP 开始执行之前就已经收完了，拒绝挡不住已经发过来的数据，只能让它存不下来、也换不来额度。
 */

//一个等级每月的上传流量（MB），0 不限
function level_upload_traffic_mb($level){
	if(level_is_admin($level))return 0;
	$value = isset($level['upload_traffic']) ? intval($level['upload_traffic']) : -1;
	if($value >= 0)return $value;
	if(level_is_custom($level)){
		$normal = level_builtin(2);
		if(isset($normal['upload_traffic']) && intval($normal['upload_traffic']) >= 0)return intval($normal['upload_traffic']);
	}
	//内置等级还是 -1 只会出现在没跑 1032 升级的站点上，先按不限，免得升级前整站传不了
	return 0;
}

//当前访客的用量记在哪一行：登录用户按账号，游客按 IP（IPv6 归并到 /64）
function upload_traffic_key(){
	global $islogin2, $userrow;
	if(!empty($islogin2) && $userrow)return 'u:'.intval($userrow['uid']);
	return 'ip:'.client_ip_key();
}

//当前访客每月的上传流量额度（字节），0 不限
function upload_traffic_quota_bytes(){
	return level_upload_traffic_mb(current_level()) * 1048576;
}

//某一行这个月已经收了多少字节
function upload_traffic_used_bytes($ukey){
	global $DB;
	$bytes = $DB->getColumn("SELECT bytes FROM pre_upload_traffic WHERE ukey=:k AND month=:m LIMIT 1", [':k'=>$ukey, ':m'=>date('Ym')]);
	return $bytes ? (int)$bytes : 0;
}

//当前登录用户的上传流量包余额（字节）；游客没有
function upload_traffic_pack_bytes(){
	global $islogin2, $userrow;
	return (!empty($islogin2) && $userrow && isset($userrow['upload_traffic_pack'])) ? max(0, (int)$userrow['upload_traffic_pack']) : 0;
}

/*
 * 当前访客的上传流量：['unlimited'=>不限, 'quota'=>月额度, 'used'=>本月已用, 'pack'=>上传流量包余额, 'left'=>还剩多少]，单位字节。
 * 本月已用超过月额度的部分已经从上传流量包里扣过了，所以 left = 月额度剩余 + 上传流量包余额。
 */
function upload_traffic_info(){
	$quota = upload_traffic_quota_bytes();
	$pack = upload_traffic_pack_bytes();
	$used = $quota > 0 ? upload_traffic_used_bytes(upload_traffic_key()) : 0;
	return ['unlimited'=>$quota <= 0, 'quota'=>$quota, 'used'=>$used, 'pack'=>$pack, 'left'=>max(0, $quota - $used) + $pack];
}

//「本月已用 3.2 GB / 共 10 GB，上传流量包剩 50 GB」这样的一句话，个人中心和购买页用；不限的返回「不限」
function upload_traffic_text(){
	$info = upload_traffic_info();
	if($info['unlimited'])return '不限';
	$text = '本月已用 '.size_format($info['used']).' / 共 '.size_format($info['quota']);
	if($info['pack'] > 0)$text .= '，上传流量包剩 '.size_format($info['pack']);
	if($info['left'] <= 0)$text .= '（已用完）';
	return $text;
}

/*
 * 还能不能再收 $bytes 字节，不限额的永远可以。
 * 申请上传时传整个文件的大小（剩余不够就别开始）；分块、API 请求到了传 1（只看是不是已经用满，
 * 申请时已经按整个文件判断过，传到一半不会因为这个文件自己的分块被拦）。
 */
function upload_traffic_allows($bytes){
	$info = upload_traffic_info();
	return $info['unlimited'] || $info['left'] >= max(1, intval($bytes));
}

/*
 * 记一笔：本站这次实际收到的上传字节。不限额的不记，省一次写库。
 * 加到本月用量上之后，超出月额度的那一段再从上传流量包里扣（同 traffic_record 的做法）：
 * 用 LAST_INSERT_ID(表达式) 拿到「这一笔加完之后」的累计值，同一个人几个分块同时到也不会重复扣。
 * 这一行是新插入的时候表达式不会执行，所以先把 LAST_INSERT_ID 清成 0，取回来还是 0 就说明是新行。
 */
function upload_traffic_record($bytes){
	global $DB, $islogin2, $userrow;
	$bytes = max(0, intval($bytes));
	$quota = upload_traffic_quota_bytes();
	if($bytes <= 0 || $quota <= 0)return;
	$DB->getColumn("SELECT LAST_INSERT_ID(0)");
	$ok = $DB->exec("INSERT INTO pre_upload_traffic (ukey,month,bytes) VALUES (:k,:m,:b) ON DUPLICATE KEY UPDATE bytes=LAST_INSERT_ID(bytes+:b2)", [':k'=>upload_traffic_key(), ':m'=>date('Ym'), ':b'=>$bytes, ':b2'=>$bytes]);
	if($ok === false || empty($islogin2) || !$userrow)return;
	$after = (int)$DB->getColumn("SELECT LAST_INSERT_ID()");
	if($after <= 0)$after = $bytes;
	$before = max(0, $after - $bytes);
	$over = max(0, $after - $quota) - max(0, $before - $quota);
	if($over <= 0)return;
	$uid = intval($userrow['uid']);
	//字段是无符号的，不能直接减成负数
	$DB->exec("UPDATE pre_user SET upload_traffic_pack=IF(upload_traffic_pack>{$over}, upload_traffic_pack-{$over}, 0) WHERE uid={$uid}");
	//同一个请求后面再算剩余量时要看到扣过的余额
	$userrow['upload_traffic_pack'] = max(0, (int)(isset($userrow['upload_traffic_pack']) ? $userrow['upload_traffic_pack'] : 0) - $over);
}

//上传流量用完时的提示
function upload_traffic_exhausted_msg(){
	return '本月上传流量已用完，下个月 1 日自动恢复';
}

//剩下的不够一个 $bytes 大小的文件时的提示：还剩一点的说清楚剩多少，一点不剩的说用完了
function upload_traffic_deny_msg($bytes){
	$left = upload_traffic_info()['left'];
	return $left > 0 ? '本月上传流量只剩 '.size_format($left).'，不够上传这个文件，下个月 1 日恢复' : upload_traffic_exhausted_msg();
}

/*
 * 没合并的上传分块（系统临时目录里的 <hash>.partN、<hash>.parttmp、<hash>.merge.lock）原来没有人清，
 * 上传中断、或者被人故意只传一部分，就会一直占着磁盘。申请上传时顺手扫一遍，删掉超过 $ttl 秒没动过的。
 * 每小时最多扫一次，用临时目录里的一个标记文件记上次扫的时间；只认这几种文件名，别的东西不碰。
 */
function upload_temp_cleanup($ttl){
	$dir = sys_get_temp_dir();
	$stamp = $dir.'/pan_upload_cleanup.stamp';
	if(is_file($stamp) && filemtime($stamp) > time() - 3600)return;
	@touch($stamp);
	$expire = time() - max(3600, intval($ttl));
	$dh = @opendir($dir);
	if(!$dh)return;
	while(($name = readdir($dh)) !== false){
		if(!preg_match('/^[0-9a-f]{32}\.(part\d+|parttmp|merge\.lock)$/i', $name))continue;
		$file = $dir.'/'.$name;
		$mtime = @filemtime($file);
		if($mtime !== false && $mtime < $expire && is_file($file))@unlink($file);
	}
	closedir($dh);
}

/*
 * 当前访客自己上传的文件会按什么速度被下载，购买页「当前等级」那一条显示用。
 */
function get_effective_download_speed_kbps(){
	global $islogin2, $userrow;
	return user_download_speed_kbps(empty($islogin2) ? null : $userrow);
}

/* 站点设置里某一档的速度上限（KB/s），0 不限速。档位：1 登录用户、0 游客（原来还有一档高级用户，已并入会员等级） */
function download_tier_speed_kbps($tier){
	global $conf;
	$key = intval($tier) >= 1 ? 'user' : 'guest';
	$value = isset($conf['down_speed_'.$key]) ? floatval($conf['down_speed_'.$key]) : 0;
	if($value <= 0 || !is_finite($value))return 0;
	$unit = isset($conf['down_speed_'.$key.'_unit']) ? strtoupper(trim($conf['down_speed_'.$key.'_unit'])) : 'KB';
	if($unit === 'MB')$value *= 1024;
	return max(1, intval(round($value)));
}

/* 初始化当前请求的下载节流状态。 */
function start_download_throttle($kbps){
	$kbps = max(0, intval($kbps));
	$GLOBALS['_download_throttle'] = ['rate'=>$kbps * 1024, 'sent'=>0, 'start'=>microtime(true)];
	if($kbps > 0){
		@ini_set('zlib.output_compression', '0');
		header('X-Accel-Buffering: no');
		//Nginx 直接执行该响应头；Apache/PHP 环境由分块节流兜底。
		header('X-Accel-Limit-Rate: '.($kbps * 1024));
	}
}

/* 所有存储驱动统一通过此函数输出，Range 分段下载同样受限。 */
function download_output_chunk($data){
	if($data === null || $data === false)return 0;
	$data = (string)$data;
	$length = strlen($data);
	if($length === 0)return 0;
	$state = isset($GLOBALS['_download_throttle']) ? $GLOBALS['_download_throttle'] : ['rate'=>0, 'sent'=>0, 'start'=>microtime(true)];
	$rate = intval($state['rate']);
	//分享流量按真正交给客户端的字节记（见 traffic_meter_start），限速和不限速两条路都要累计
	if(!isset($GLOBALS['_download_bytes']))$GLOBALS['_download_bytes'] = 0;
	if($rate <= 0){
		echo $data;
		$GLOBALS['_download_bytes'] += $length;
		return $length;
	}
	$chunkSize = max(1024, min(65536, intval($rate / 4)));
	for($offset = 0; $offset < $length; $offset += $chunkSize){
		$chunk = substr($data, $offset, $chunkSize);
		echo $chunk;
		$state['sent'] += strlen($chunk);
		$GLOBALS['_download_bytes'] += strlen($chunk);
		if(ob_get_level() > 0)@ob_flush();
		@flush();
		$wait = ($state['start'] + $state['sent'] / $rate) - microtime(true);
		while($wait > 0){
			usleep((int)(min($wait, 0.5) * 1000000));
			$wait = ($state['start'] + $state['sent'] / $rate) - microtime(true);
		}
	}
	$GLOBALS['_download_throttle'] = $state;
	return $length;
}

function storage_multi_open(){
	global $conf;
	return isset($conf['storage_multi']) && $conf['storage_multi'] == 1;
}

/*
 * 解析 storage_pool，返回 [存储名 => 门槛]，保持后台配置的先后顺序。
 * 会过滤掉不认识的存储名——后台删过某种存储的支持之后，池子里的残留不能让上传崩掉。
 */
function storage_pool(){
	global $conf;
	$pool = [];
	$names = \lib\StorHelper::names();
	$raw = isset($conf['storage_pool']) ? trim((string)$conf['storage_pool']) : '';
	foreach(explode('|', $raw) as $item){
		$item = trim($item);
		if($item === '')continue;
		$parts = explode(':', $item);
		$key = trim($parts[0]);
		if($key === '' || !isset($names[$key]))continue;
		$tier = isset($parts[1]) ? intval($parts[1]) : 0;
		$pool[$key] = ($tier < 0 || $tier > 2) ? 0 : $tier;
	}
	return $pool;
}

/*
 * 当前访客可以往里传的存储，有序。
 *
 * 当前存储恒排第一，于是「上传框默认选中项」和「用户没选时的兜底」天然是同一个，
 * 不会出现下拉里默认选中 A、但漏传参数时又落到 B 的错位。
 * 多存储没开就只有当前存储一个，调用方据此决定要不要显示下拉。
 */
function storage_allowed_list(){
	global $conf;
	$current = $conf['storage'];
	if(!storage_multi_open())return \lib\StorageInstances::available($current, storage_user_tier()) ? [$current] : ['local'];
	$tier = storage_user_tier();
	$list = \lib\StorageInstances::available($current, $tier) ? [$current] : ['local'];
	foreach(storage_pool() as $key=>$need){
		if($key === $current)continue;
		if($tier >= $need && \lib\StorageInstances::available($key, $tier))$list[] = $key;
	}
	foreach(\lib\StorageInstances::all() as $key=>$instance){
		if($key !== $current && !in_array($key, $list, true) && \lib\StorageInstances::available($key, $tier))$list[] = $key;
	}
	return $list;
}

/*
 * 定下这次上传写到哪个存储。
 * $want 是用户在上传框里选的，来自表单，必须拿允许列表校验一遍——
 * 不校验的话，改个请求参数就能往管理员限定给高级用户的存储里传东西。
 * 空的、不在允许列表里的，一律回落到列表第一项。
 */
function storage_pick($want = null){
	$list = storage_allowed_list();
	$want = is_string($want) ? trim($want) : '';
	if($want !== '' && in_array($want, $list, true))return $want;
	return $list[0];
}

function minetype($type){
	$mime = array (
	//applications
	'ai'  => 'application/postscript',
	'eps'  => 'application/postscript',
	'exe'  => 'application/octet-stream',
	'doc'  => 'application/vnd.ms-word',
	'xls'  => 'application/vnd.ms-excel',
	'ppt'  => 'application/vnd.ms-powerpoint',
	'pps'  => 'application/vnd.ms-powerpoint',
	'pdf'  => 'application/pdf',
	'xml'  => 'application/xml',
	'odt'  => 'application/vnd.oasis.opendocument.text',
	'swf'  => 'application/x-shockwave-flash',
	// archives
	'gz'  => 'application/x-gzip',
	'tgz'  => 'application/x-gzip',
	'bz'  => 'application/x-bzip2',
	'bz2'  => 'application/x-bzip2',
	'tbz'  => 'application/x-bzip2',
	'zip'  => 'application/zip',
	'rar'  => 'application/x-rar',
	'tar'  => 'application/x-tar',
	'7z'  => 'application/x-7z-compressed',
	// texts
	'txt'  => 'text/plain',
	'php'  => 'text/x-php',
	'html' => 'text/html',
	'htm'  => 'text/html',
	'js'  => 'text/javascript',
	'css'  => 'text/css',
	'rtf'  => 'text/rtf',
	'rtfd' => 'text/rtfd',
	'py'  => 'text/x-python',
	'java' => 'text/x-java-source',
	'rb'  => 'text/x-ruby',
	'sh'  => 'text/x-shellscript',
	'pl'  => 'text/x-perl',
	'sql'  => 'text/x-sql',
	// images
	'bmp'  => 'image/x-ms-bmp',
	'jpg'  => 'image/jpeg',
	'jpeg' => 'image/jpeg',
	'gif'  => 'image/gif',
	'png'  => 'image/png',
	'tif'  => 'image/tiff',
	'tiff' => 'image/tiff',
	'tga'  => 'image/x-targa',
	'ico'  => 'image/x-icon',
	'svg'  => 'image/x-svgz',
	'svgz'  => 'image/x-svgz',
	'webp'  => 'image/webp',
	'psd'  => 'image/vnd.adobe.photoshop',
	'heic' => 'image/x-heic',
	'exif' => 'image/jpeg',
	//audio
	'mp3'  => 'audio/mpeg',
	'mid'  => 'audio/midi',
	'ogg'  => 'audio/ogg',
	'mp4a' => 'audio/mp4',
	'm4a' => 'audio/m4a',
	'wav'  => 'audio/wav',
	'wma'  => 'audio/x-ms-wma',
	// video
	'avi'  => 'video/x-msvideo',
	'dv'  => 'video/x-dv',
	'mp4'  => 'video/mp4',
	'f4v'  => 'video/x-flv',
	'mpeg' => 'video/mpeg',
	'mpg'  => 'video/mpeg',
	'mov'  => 'video/quicktime',
	'wmv'  => 'video/x-ms-wmv',
	'flv'  => 'video/x-flv',
	'mkv'  => 'video/x-matroska',
	'ts'  => 'video/x-flv',
	'3gp'  => 'video/3gpp',
	'3gpp'  => 'video/3gpp',
	'webm'  => 'video/webm',
	);
	return isset($mime[$type]) ? $mime[$type] : 'application/octet-stream';
}

function type_to_icon($type){
	global $conf;
	$type_image = explode('|',$conf['type_image']);
	$type_audio = explode('|',$conf['type_audio']);
	$type_video = explode('|',$conf['type_video']);
	$type_image = array_merge($type_image, ['png','jpg','jpeg','gif','bmp','webp','ico','svg','svgz','tif','tiff','heic','psd','exif','pcx','tga','fpx','cdr','pcd','eps','ai','wmf','raw','ufo','jpc','jp2','jpx','xbm','wbmp','avif']);
	$type_audio = array_merge($type_audio, ['mp3','wav','wma','ogg','m4a','flac','ape','aac','ra','cda','midi','mid','aif','au','voc']);
	$type_video = array_merge($type_video, ['mp4','webm','flv','f4v','mov','3gp','3gpp','avi','mpg','mpeg','wmv','mkv','ts','dat','asf','rm','rmvb','ram','divx','vob','qt','fli','flc','mod','m2t','swf','mts','m2ts','mpe','div','lavf','m3u8','m4v','ogm','ogv']);
	$type_text = ['txt','text','log','md','yaml','yml','conf','config','ini'];
	$type_code = ['c','cpp','cxx','rc','php','py','cs','h','htm','html','css','less','js','hdml','dtd','wml','xml','vbs','vb','rtx','xsd','dpr','sql','java','go','jsp','asp','aspx','asa','asax','pl','bat','cmd','rb','reg','sh','json','lua','r','mm','mak','swift','tpl'];
	$type_archive = ['zip','7z','rar','tgz','gz','xz','tar','jar','iso','z','zipx','cab','bz2','arj','lz','lzh'];
	$type_word = ['doc','docx','xps','rtf','wps','odt'];
	$type_excel = ['xls','xlsx','ods'];
	$type_pdf = ['pdf'];
	$type_powerpoint = ['ppt','pptx','pptm'];
	$type_android = ['apk'];
	$type_apple = ['ipa','dmg'];
	$type_windows = ['exe','appx','msi'];
	$type_linux = ['deb','rpm'];
	if(in_array($type, $type_image)){
		return 'fa-file-image-o';
	}elseif(in_array($type, $type_audio)){
		return 'fa-file-audio-o';
	}elseif(in_array($type, $type_video)){
		return 'fa-file-video-o';
	}elseif(in_array($type, $type_text)){
		return 'fa-file-text-o';
	}elseif(in_array($type, $type_code)){
		return 'fa-file-code-o';
	}elseif(in_array($type, $type_archive)){
		return 'fa-file-archive-o';
	}elseif(in_array($type, $type_word)){
		return 'fa-file-word-o';
	}elseif(in_array($type, $type_excel)){
		return 'fa-file-excel-o';
	}elseif(in_array($type, $type_pdf)){
		return 'fa-file-pdf-o';
	}elseif(in_array($type, $type_powerpoint)){
		return 'fa-file-powerpoint-o';
	}elseif(in_array($type, $type_android)){
		return 'fa-android';
	}elseif(in_array($type, $type_apple)){
		return 'fa-apple';
	}elseif(in_array($type, $type_windows)){
		return 'fa-windows';
	}elseif(in_array($type, $type_linux)){
		return 'fa-linux';
	}else{
		return 'fa-file-o';
	}
}

/*
 * 浏览器会当成"可执行文档"解析的类型：SVG 内部允许写 <script>，HTML/XHTML/XML 更不用说。
 * 这些内容只要以 inline 的形式挂在本站域名下，就是一个现成的存储型 XSS，
 * 所以无论后台把它们配成什么，file_output() 都只按附件下载处理。
 */
function is_scriptable_file_type($type){
	return in_array(strtolower(trim((string)$type)), ['svg','svgz','html','htm','xhtml','xht','shtml','xml','mhtml','mht','swf'], true);
}

function is_view($type){
	global $conf;
	$type_image = explode('|',$conf['type_image']);
	$type_audio = explode('|',$conf['type_audio']);
	$type_video = explode('|',$conf['type_video']);
	if (in_array($type, $type_image) || in_array($type, $type_audio) || in_array($type, $type_video)) {
		return true;
	}
	return false;
}

function get_view_type($type){
	global $conf;
	$type_image = explode('|',$conf['type_image']);
	$type_audio = explode('|',$conf['type_audio']);
	$type_video = explode('|',$conf['type_video']);
	$type_office = ['doc','docx','xps','rtf','wps','xls','xlsx','ppt','pptx'];
	if (in_array($type, $type_image)) {
		return 'image';
	}elseif (in_array($type, $type_audio)) {
		return 'audio';
	}elseif (in_array($type, $type_video)) {
		return 'video';
	}elseif (in_array($type, $type_office)) {
		return 'office';
	}
	return false;
}

//列表详情共用预览元数据；沿用公共列表规则，受限文件不发出自动预览地址。
function file_list_preview_data($row){
	$result = ['preview_url'=>'', 'preview_kind'=>''];
	if(!empty($row['pwd']) || intval($row['block']) !== 0)return $result;
	$type = $row['type'];
	if(is_view($type)){
		$kind = get_view_type($type);
		if(in_array($kind, ['image', 'video', 'audio'], true)){
			$result = ['preview_url'=>'./view.php/'.$row['token'].'.'.$type.'?preview=1', 'preview_kind'=>$kind];
		}
	}elseif(is_editable_file_type($type) && intval($row['size']) <= (defined('LAYOUT_TEXT_PREVIEW_MAX') ? LAYOUT_TEXT_PREVIEW_MAX : 256 * 1024)){
		$result = ['preview_url'=>'./text.php?hash='.$row['token'].'&preview=1', 'preview_kind'=>'text'];
	}
	return $result;
}

function get_editable_file_types(){
	return ['txt','text','log','md','markdown','json','js','mjs','css','less','scss','html','htm','xml','svg','csv','ini','conf','config','yaml','yml','sql','vue','ts','tsx','jsx'];
}

function is_editable_file_type($type){
	$type = strtolower(trim((string)$type));
	return $type !== '' && in_array($type, get_editable_file_types(), true);
}

/*
 * 在线编辑包有没有卖的意义：普通用户这个等级不带在线编辑时才有。
 * 普通用户都能用的话，登录就有了，在线编辑包不拿出来卖（函数名是改成会员等级之前起的）
 */
function online_edit_is_paid_mode(){
	$level = level_builtin(2);
	return intval($level['online_edit']) !== 1;
}

/*
 * 后台名称：网站标题 +「管理中心」，已经转义过，可以直接输出。
 * 后台 head.php 的左上角和浏览器标签、后台登录页都用它，改名规则只有这一处。
 */
function admin_brand_html(){
	global $conf;
	$title = (isset($conf['title']) && $conf['title'] !== '') ? $conf['title'] : '彩虹外链网盘';
	return htmlspecialchars($title, ENT_QUOTES, 'UTF-8').'管理中心';
}

/*
 * 首页浏览器标签上的标题：「网站标题 - 副标题」，没填副标题就只有网站标题，和加这项之前一样。
 * 副标题只用在首页：其它页面已经是「页面名 - 网站标题」，再接一段就太长了。
 * 网站标题一直是原样输出的，这里不动它；副标题按纯文字转义。
 */
function site_home_title(){
	global $conf;
	$title = isset($conf['title']) ? $conf['title'] : '';
	$sub = isset($conf['subtitle']) ? trim((string)$conf['subtitle']) : '';
	return $sub === '' ? $title : $title.' - '.htmlspecialchars($sub, ENT_QUOTES, 'UTF-8');
}

/*
 * 上传页「在首页文件列表显示」默认勾不勾。没设置过按勾选算，和加这个开关之前一样。
 * 只管界面上的初始状态，用户上传时仍可以自己改；上传 API 另有自己的默认（私密），不受影响。
 */
function upload_show_default(){
	global $conf;
	return !(isset($conf['upload_show_default']) && (string)$conf['upload_show_default'] === '0');
}

//页脚「本站已安全运行」开关：未设置视为开启
function site_runtime_open(){
	global $conf;
	return !(isset($conf['runtime_open']) && (string)$conf['runtime_open'] === '0');
}

//页脚运行时间的起算时刻（时间戳）。后台存的是 datetime-local 的值，按服务器时区（北京时间）解析；
//没设置或解析不了就用默认的 2024-07-28 16:30:59
function site_runtime_start(){
	global $conf;
	$raw = isset($conf['runtime_start']) ? trim($conf['runtime_start']) : '';
	$ts = $raw === '' ? false : strtotime($raw);
	return $ts === false ? strtotime('2024-07-28 16:30:59') : $ts;
}

/*
 * 页脚代码：原来只有一个「统计代码」文本框，现在像广告位一样一条一条加，每条可以单独关。
 * 存在 footer_codes 里，是 [{enabled, name, code}, ...] 的 JSON。code 是站长自己贴的 HTML/JS，原样输出。
 * 没保存过新列表的老站点，把原来的 tongji 当成一条开启的条目，升级后页脚不会突然少东西。
 */
function footer_codes_normalize($list){
	$result = [];
	if(!is_array($list))return $result;
	foreach($list as $item){
		if(!is_array($item))continue;
		$name = isset($item['name']) ? trim((string)$item['name']) : '';
		$code = isset($item['code']) ? (string)$item['code'] : '';
		if($name === '' && trim($code) === '')continue;
		$result[] = [
			'enabled' => !empty($item['enabled']) ? 1 : 0,
			'name' => mb_substr($name, 0, 50, 'UTF-8'),
			'code' => $code,
		];
		if(count($result) >= 50)break;
	}
	return $result;
}

function footer_codes(){
	global $conf;
	if(isset($conf['footer_codes']) && $conf['footer_codes'] !== ''){
		return footer_codes_normalize(json_decode($conf['footer_codes'], true));
	}
	$old = isset($conf['tongji']) ? (string)$conf['tongji'] : '';
	return trim($old) === '' ? [] : [['enabled'=>1, 'name'=>'原统计代码', 'code'=>$old]];
}

/*
 * 旧的「本站已安全运行」代码：以前都是贴在统计代码里的，一个 id="sitetime" 的 span 加一段更新它的 <script>。
 * 现在运行时间由内置的「页脚运行时间」开关管，这部分一律剥掉：留着的话开关关了它还在显示，
 * 开着又会出现两份，而且同一个 id 会让其中一行一直是空的。
 */
function footer_code_strip_runtime($code){
	$code = preg_replace('~(?:<br\s*/?>\s*)?(?:本站已(?:安全)?运行\s*[：:]\s*)?<span\b[^>]*\bid\s*=\s*["\']?sitetime\b[^>]*>.*?</span>~isu', '', $code);
	$code = preg_replace('~<script\b[^>]*>(?:(?!</script>).)*?\bsitetime\b(?:(?!</script>).)*</script>~isu', '', $code);
	return $code;
}

//这条页脚代码里有没有旧的运行时间片段（后台列表里提示用）
function footer_code_has_runtime($code){
	return preg_match('~\bid\s*=\s*["\']?sitetime\b~i', $code) === 1;
}

/*
 * 禁止访问 IP：原来是一个「多个 IP 用 | 隔开」的文本框，现在像页脚代码一样一条一条加，
 * 每条可以单独停用、写个备注。列表存在 blackip_list（[{enabled, ip, note}, ...] 的 JSON）。
 *
 * 真正拦截看的仍是 blackip 这个 | 分隔的字符串（includes/common.php 的 ip_is_blocked），
 * 保存时由列表里开启的条目重新拼出来，所以老数据、老页面都兼容。
 * 没保存过新列表的老站点，把原来的 blackip 拆成一条条开启的条目显示。
 * 每条可以是单个 IP（v4 / v6），也可以是 CIDR 网段（如 1.2.3.0/24）。
 */
function blackip_entry_valid($ip){
	$ip = trim((string)$ip);
	if($ip === '')return false;
	if(filter_var($ip, FILTER_VALIDATE_IP))return true;
	if(preg_match('#^([0-9a-fA-F:.]+)/(\d{1,3})$#', $ip, $m) && filter_var($m[1], FILTER_VALIDATE_IP)){
		return intval($m[2]) <= (strpos($m[1], ':') !== false ? 128 : 32);
	}
	return false;
}

//整理后台提交的列表：去空行、去重，无效的 IP 收进 $bad 交给调用方报错
function blackip_list_normalize($list, &$bad = null){
	$bad = [];
	$result = [];
	$seen = [];
	if(!is_array($list))return $result;
	foreach($list as $item){
		if(!is_array($item))continue;
		$ip = isset($item['ip']) ? trim((string)$item['ip']) : '';
		$note = isset($item['note']) ? trim((string)$item['note']) : '';
		if($ip === '' && $note === '')continue;
		if(!blackip_entry_valid($ip)){
			$bad[] = $ip === '' ? '（备注「'.mb_substr($note, 0, 20, 'UTF-8').'」那一行没填 IP）' : $ip;
			continue;
		}
		$key = strtolower($ip);
		if(isset($seen[$key]))continue;
		$seen[$key] = 1;
		$result[] = [
			'enabled' => !empty($item['enabled']) ? 1 : 0,
			'ip' => $ip,
			'note' => mb_substr($note, 0, 50, 'UTF-8'),
		];
		if(count($result) >= 1000)break;
	}
	return $result;
}

function blackip_list(){
	global $conf;
	if(isset($conf['blackip_list']) && $conf['blackip_list'] !== ''){
		return blackip_list_normalize(json_decode($conf['blackip_list'], true));
	}
	//老数据原样拆出来：哪怕有不合法的写法也照样列出，站长保存时会被提示改正，而不是悄悄丢掉
	$list = [];
	foreach(explode('|', isset($conf['blackip']) ? (string)$conf['blackip'] : '') as $ip){
		$ip = trim($ip);
		if($ip !== '')$list[] = ['enabled'=>1, 'ip'=>$ip, 'note'=>''];
	}
	return $list;
}

//列表 → 拦截用的 blackip 字符串：只取开启的条目
function blackip_string($list){
	$ips = [];
	foreach($list as $item){
		if(!empty($item['enabled']))$ips[] = $item['ip'];
	}
	return implode('|', $ips);
}

/*
 * 这个访客是否在禁止名单里。单个 IP 按二进制地址比（IPv6 的不同写法也认得出），网段用 ip_in_cidr。
 * 原来是 in_array 精确比字符串，单个 IP 的写法照样命中，行为不变。
 */
function ip_is_blocked($ip, $blackip){
	$ip = trim((string)$ip);
	if($ip === '' || trim((string)$blackip) === '')return false;
	$bin = @inet_pton($ip);
	foreach(explode('|', (string)$blackip) as $entry){
		$entry = trim($entry);
		if($entry === '')continue;
		if(strpos($entry, '/') !== false){
			if($bin !== false && ip_in_cidr($ip, $entry))return true;
		}elseif($entry === $ip || ($bin !== false && @inet_pton($entry) === $bin)){
			return true;
		}
	}
	return false;
}

/*
 * 这条页脚代码是不是「看不见的」：只有 <script> / <style> / 注释（统计代码就是这样）。
 * 页脚里看得见的条目一条占一格排成一行；看不见的要是也占一格，行里就会凭空多出一段间隔。
 */
function footer_code_is_silent($code){
	$rest = preg_replace('~<script\b[^>]*>.*?</script>|<style\b[^>]*>.*?</style>|<noscript\b[^>]*>.*?</noscript>|<!--.*?-->~is', '', (string)$code);
	if($rest === null)return false;
	//不带文字也看得见的元素（徽章图片之类）算可见
	if(preg_match('~<(img|svg|iframe|canvas|video|object|embed|input|button)\b~i', $rest))return false;
	return trim(str_replace('&nbsp;', '', strip_tags($rest))) === '';
}

/*
 * 页脚要输出的代码，分成两组：shown 排进版权那一行，silent 放在页脚末尾单独输出
 * （脚本自己往页面里写徽章的统计代码，写出来的东西就落在那里，不会挤进版权行）。
 * 只取开启的条目，旧的运行时间片段去掉，顺序不变。
 */
function footer_code_groups(){
	$groups = ['shown'=>[], 'silent'=>[]];
	foreach(footer_codes() as $item){
		if(!$item['enabled'])continue;
		$code = footer_code_strip_runtime($item['code']);
		if(trim(preg_replace('~<br\s*/?>|&nbsp;~i', '', $code)) === '')continue;
		$groups[footer_code_is_silent($code) ? 'silent' : 'shown'][] = $code;
	}
	return $groups;
}

/*
 * 首页统计缓存（layout_blocks.php 的 layout_cache_get/set）的「最后变更时间」。
 * 原来缓存只按 5 分钟过期，删文件、封禁、上传之后首页统计卡和筛选计数要等几分钟才变。
 * 现在文件新增、删除、覆盖、改状态 / 公开 / 名字时调 layout_cache_bump()，早于它算出来的缓存一律作废。
 * 放在 functions.php 而不是 layout_blocks.php：改文件的地方（上传接口、后台、检测回调）不一定引了后者。
 */
function layout_cache_stamp_file(){
	$dir = sys_get_temp_dir();
	if(!$dir || !is_dir($dir) || !is_writable($dir)) return null;
	return rtrim($dir, '/\\').'/mpimg_layout_stamp_'.md5(SYSTEM_ROOT).'.txt';
}

function layout_cache_stamp(){
	$file = layout_cache_stamp_file();
	if(!$file || !is_file($file)) return 0.0;
	return floatval(@file_get_contents($file));
}

function layout_cache_bump(){
	$file = layout_cache_stamp_file();
	if($file) @file_put_contents($file, sprintf('%.6F', microtime(true)), LOCK_EX);
	//当前访客自己的「今日已上传」也缓存在会话里（2 分钟），一起清掉
	if(session_status() === PHP_SESSION_ACTIVE) unset($_SESSION['layout_today']);
}

/*
 * 页面用的 csrf 令牌。平时每次打开页面都换一个新的；
 * 但「我的文件」局部刷新（assets/js/filelist-live.js 带 X-Pan-Partial 请求头取整页）时沿用会话里现有的，
 * 否则换回来的列表还没用，当前页面手里的令牌（uc_csrf、replace_csrf_token、PAN_FOLDER.csrf）就全失效了。
 */
function page_csrf_token(){
	if(!empty($_SERVER['HTTP_X_PAN_PARTIAL']) && !empty($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token'])){
		return $_SESSION['csrf_token'];
	}
	$_SESSION['csrf_token'] = bin2hex(random_bytes(16));
	return $_SESSION['csrf_token'];
}

//后台「指定 UID」输入框的解析：中英文逗号、竖线、空白都当分隔符，非数字丢掉。在线编辑和用户文件夹共用
function parse_uid_list($value){
	$value = trim((string)$value);
	if($value === '') return [];
	$value = str_replace(['，', '|'], [',', ','], $value);
	$items = preg_split('/[\s,]+/', $value);
	$uids = [];
	foreach((array)$items as $item){
		$item = trim($item);
		if($item === '' || !ctype_digit($item)) continue;
		$uids[] = intval($item);
	}
	return array_values(array_unique($uids));
}

function can_use_online_edit(){
	global $islogin2, $userrow;
	//会员等级带在线编辑的直接能用（管理员恒有）
	if(level_can('online_edit')){
		return true;
	}
	//等级不带的，买了在线编辑包（或后台单独给开通）且还在有效期内也能用
	return !empty($islogin2) && user_online_edit_active($userrow);
}

function can_edit_file_online($row){
	if(!$row) return false;
	if(!is_editable_file_type(isset($row['type']) ? $row['type'] : null)) return false;
	if(!can_manage_file($row)) return false;
	return can_use_online_edit();
}

/*
 * 现在能不能买到在线编辑：购买功能开着，并且有上架的在线编辑包、或者有带在线编辑的等级在卖。
 * 列表页每一行都会问一次，所以结果在本次请求里记住
 */
function online_edit_purchasable(){
	global $DB;
	static $cache = null;
	if($cache !== null)return $cache;
	$cache = false;
	if(is_buy_open()){
		$cache = intval($DB->getColumn("SELECT count(*) FROM pre_plan WHERE enable=1 AND (online_edit=1 OR level_id IN (SELECT id FROM pre_level WHERE type=0 AND online_edit=1))")) > 0;
	}
	return $cache;
}

/*
 * 文件上要不要显示「在线编辑」入口：能用的当然显示；
 * 不能用但买得到的（已登录、文件归自己管、格式可编辑）也显示，点进去 edit.php 会提示去购买，
 * 不然把在线编辑设成付费之后入口直接消失，用户根本不知道有这个功能可以买
 */
function can_show_online_edit_entry($row){
	global $islogin2;
	if(can_edit_file_online($row))return true;
	if(!$row || empty($islogin2))return false;
	if(!is_editable_file_type(isset($row['type']) ? $row['type'] : null) || !can_manage_file($row))return false;
	return online_edit_purchasable();
}

function get_editable_file_max_size(){
	return 2 * 1024 * 1024;
}

function can_manage_file($row){
	global $islogin2, $uid;
	if(!$row)return false;
	if(!empty($islogin2)){
		return intval($row['uid']) === intval($uid);
	}
	return isset($_SESSION['fileids']) && in_array($row['id'], $_SESSION['fileids']) && strtotime($row['addtime']) > strtotime("-7 days");
}

/*
 * 用户能不能自己删掉这个文件。返回 '' 表示可以删，否则返回给前台看的原因。
 *
 * block=1（封禁）和 block=2（内容检测判为待人工复核）都不许用户删：
 * 封禁的要留着给管理员查；待人工的更不能删——文件还卡在人工复核队列里，
 * 用户一删记录跟着没了，站长回头想看当初到底命中了什么已经无从查起，
 * 等于留了「传违规内容 → 被转人工 → 自己删掉灭迹」这条路。
 * 后台删除不走这里，管理员照样能删。
 */
function file_delete_locked_reason($row){
	if(!is_array($row))return '';
	$block = intval(isset($row['block']) ? $row['block'] : 0);
	if($block === 1)return '文件已被冻结，无法删除';
	if($block === 2)return '文件正在人工审核中，审核完成前无法删除';
	return '';
}

/*
 * 文件访问密码校验。所有对外输出文件内容的入口都必须走这里，别再各写各的。
 *
 * 一定要用 hash_equals 做二进制比较：'=='/'!=' 会把两个纯数字串按数值比，
 * 密码允许字母数字，'0e12345' 这种是合法的科学计数法数字串，输 '0' 就能对上。
 */
function check_file_pwd($row, $pwd){
	if(!is_array($row))return false;
	if(!isset($row['pwd']) || $row['pwd'] === null || $row['pwd'] === '')return true;
	return hash_equals((string)$row['pwd'], (string)$pwd);
}

/*
 * 签发/清除登录态 Cookie。
 *
 * HttpOnly 必须开：admin_token / user_token 有效期 30 天，被 JS 读到就等于账号被永久接管，
 * 站内任何一处 XSS 都会直接升级成后台失陷。SameSite=Lax 再挡一道跨站携带。
 * setcookie 的数组写法要 PHP 7.3+；程序最低已提到 7.4，低版本兼容写法保留无害。
 */
function set_auth_cookie($name, $value, $expire, $path = '/'){
	$secure = is_https();
	if(PHP_VERSION_ID >= 70300){
		return setcookie($name, $value, [
			'expires'  => $expire,
			'path'     => $path,
			'httponly' => true,
			'secure'   => $secure,
			'samesite' => 'Lax',
		]);
	}
	//7.3 以下没有 samesite 参数，只能把它拼在 path 后面，浏览器照样能识别
	return setcookie($name, $value, $expire, $path.'; samesite=Lax', '', $secure, true);
}

function storage_content_to_string($content){
	if($content === false)return false;
	if(is_resource($content)){
		return stream_get_contents($content);
	}
	if(is_object($content)){
		if(method_exists($content, 'getContents')){
			return $content->getContents();
		}
		if(method_exists($content, '__toString')){
			return (string)$content;
		}
	}
	return (string)$content;
}

//$storage 传文件记录里的 storage 字段：换过全站存储之后，老文件要回原存储去读
function get_storage_content($hash, $storage = null){
	return storage_content_to_string(\lib\StorHelper::get($storage)->get($hash));
}

function is_utf8_editable_content($content){
	if(strpos($content, "\0") !== false)return false;
	if(function_exists('mb_check_encoding')){
		return mb_check_encoding($content, 'UTF-8');
	}
	return preg_match('//u', $content) === 1;
}

function convert_content_to_utf8($content, $encoding){
	if(strtoupper($encoding) === 'UTF-8')return $content;
	if(function_exists('mb_convert_encoding')){
		try {
			$result = @mb_convert_encoding($content, 'UTF-8', $encoding);
		} catch(\Throwable $e) {
			$result = false;
		}
		return $result === false ? false : $result;
	}
	if(function_exists('iconv')){
		$result = @iconv($encoding, 'UTF-8', $content);
		return $result === false ? false : $result;
	}
	return false;
}

function is_content_encoding($content, $encoding){
	if(function_exists('mb_check_encoding')){
		try {
			return @mb_check_encoding($content, $encoding);
		} catch(\Throwable $e) {
			return false;
		}
	}
	if(function_exists('iconv')){
		$result = @iconv($encoding, 'UTF-8', $content);
		return $result !== false;
	}
	return false;
}

function decode_editable_content($content){
	if(strpos($content, "\0") !== false){
		return ['code'=>-1, 'msg'=>'该文件像是二进制文件，不能在线编辑'];
	}
	if(is_utf8_editable_content($content)){
		return ['code'=>0, 'content'=>$content, 'encoding'=>'UTF-8', 'converted'=>false];
	}

	$encodings = ['GB18030', 'GBK', 'GB2312', 'BIG5', 'BIG5-HKSCS'];
	foreach($encodings as $encoding){
		if(!is_content_encoding($content, $encoding))continue;
		$converted = convert_content_to_utf8($content, $encoding);
		if($converted !== false && is_utf8_editable_content($converted)){
			return ['code'=>0, 'content'=>$converted, 'encoding'=>$encoding, 'converted'=>true];
		}
	}

	return ['code'=>-1, 'msg'=>'无法识别文件编码，请先转换为 UTF-8 后再编辑'];
}

//在线编辑保留文件的存储引用；未传引用的旧调用继续使用当前默认。
function save_storage_content($hash, $content, $type, $storage = null){
	$target = \lib\StorHelper::get($storage);
	if(!is_object($target))return false;
	$tmpfile = tempnam(sys_get_temp_dir(), 'edit_');
	if($tmpfile === false)return false;
	try{
		if(file_put_contents($tmpfile, $content) === false)return false;
		return $target->savefile($hash, $tmpfile, minetype($type));
	}catch(\Throwable $e){
		return false;
	}finally{
		if(is_file($tmpfile))@unlink($tmpfile);
	}
}


/*
 * 图片违规检测的分发入口。
 * 返回 '' 通过 / 'block' 直接封禁 / 'review' 转人工复核（block=2，前台同样不可下载）。
 * 云接口只有命中和不命中两种结果，所以只会返回 '' 或 'block'；自建模型误判率高得多，
 * 多留一档 review 交给人工看，别一刀切封掉。
 * '' 是假值，原先 if(checkImage(...)) 那种写法依然成立。
 */
function checkImage($hash, $ext, $ctx = []){
	global $conf,$siteurl;
	$started = microtime(true);
	$engine = '';
	$score = 0;
	$detail = '';
	$verdict = '';
	$log_error = false;

	//云接口只能远程抓取，必须给一个公网访问得到的地址；自建服务在本机，路径和地址都行
	$cloud = ($conf['green_check'] == 1 || $conf['green_check'] == 2);
	$src = green_file_source($hash, $ext, $ctx, ['url_only'=>$cloud]);
	$fileurl = isset($src['url']) ? $src['url'] : '';

	if($conf['green_check'] == 1){
		$engine = 'aliyun';
		$verdict = checkImage_aliyun($fileurl) ? 'block' : '';
	}elseif($conf['green_check'] == 2){
		$engine = 'qcloud';
		$verdict = checkImage_qcloud($fileurl) ? 'block' : '';
	}elseif($conf['green_check'] == 3){
		$engine = 'self';
		$res = checkImage_self($hash, $src);
		$verdict = $res['verdict'];
		$score = $res['score'];
		$detail = $res['detail'];
	}elseif($conf['green_check'] == 4 || $conf['green_check'] == 5){
		$engine = pan_ai_request_engine($conf);
		$res = checkImage_ai($hash, $src);
		$verdict = $res['verdict'];
		$score = $res['score'];
		$detail = $res['detail'];
		$log_error = !empty($res['error']);
	}else{
		return '';
	}

	//检测记录：后台「图片检测记录」那一页读的就是这张表。
	//放行的也记，不然没法回头判断阈值定得高了还是低了
	add_green_log([
		'engine' => $engine,
		'score' => $score,
		'detail' => $detail,
		'verdict' => $log_error ? 'error' : ($verdict === '' ? 'pass' : $verdict),
		'ms' => intval((microtime(true) - $started) * 1000),
		'hash' => $hash,
		'type' => $ext,
	] + $ctx);

	return $verdict;
}

/*
 * 写一条检测记录。表是 1019 版新增的，老站点没跑升级也不能因此报错，
 * 所以这里失败了就静默跳过——记录丢了是小事，挡住上传是大事。
 */
function add_green_log($row){
	global $DB, $clientip;
	/*
	 * 这里不能用 $DB->insert()：它把「值等于空」的字段写成 NULL，而 PHP 7 里
	 * 0 == '' 成立，score / ms / uid 这几个为 0 的列就会被写成 NULL，
	 * 撞上 NOT NULL 直接插入失败。所以老老实实自己拼 SQL 绑参数。
	 */
	$sql = "INSERT INTO pre_greenlog (`file_id`,`name`,`type`,`hash`,`engine`,`score`,`detail`,`verdict`,`ms`,`frames`,`hit_at`,`shot`,`uid`,`ip`,`addtime`)"
		." VALUES (:file_id,:name,:type,:hash,:engine,:score,:detail,:verdict,:ms,:frames,:hit_at,:shot,:uid,:ip,:addtime)";
	$ok = @$DB->exec($sql, [
		//视频独有的三列：命中几帧、最高分在第几秒、证据帧存成了哪个文件。图片全是空
		':frames' => isset($row['frames']) ? (string)$row['frames'] : '',
		':hit_at' => isset($row['hit_at']) ? intval($row['hit_at']) : 0,
		':shot' => isset($row['shot']) ? (string)$row['shot'] : '',
		':file_id' => isset($row['id']) ? intval($row['id']) : 0,
		':name' => isset($row['name']) ? mb_substr((string)$row['name'], 0, 250, 'UTF-8') : '',
		':type' => isset($row['type']) ? (string)$row['type'] : '',
		':hash' => isset($row['hash']) ? (string)$row['hash'] : '',
		':engine' => isset($row['engine']) ? (string)$row['engine'] : '',
		':score' => isset($row['score']) ? round(floatval($row['score']), 4) : 0,
		':detail' => isset($row['detail']) ? mb_substr((string)$row['detail'], 0, 250, 'UTF-8') : '',
		':verdict' => isset($row['verdict']) ? (string)$row['verdict'] : 'pass',
		':ms' => isset($row['ms']) ? intval($row['ms']) : 0,
		':uid' => isset($row['uid']) ? intval($row['uid']) : 0,
		':ip' => isset($row['ip']) ? (string)$row['ip'] : (isset($clientip) ? $clientip : ''),
		':addtime' => date('Y-m-d H:i:s'),
	]);
	/*
	 * 失败必须留痕。这条 INSERT 挂掉的典型原因是升级没跑全（frames/hit_at/shot 三个
	 * 字段不存在），而它一挂，后台就是「一条记录都没有」——检测明明跑了，页面上却什么
	 * 都看不见，这种没有任何线索的坏法最难查。记录丢了是小事，不知道丢了才是大事。
	 */
	if($ok === false){
		$err = $DB->error();
		writeLog('检测记录写入失败：'.(is_array($err) && isset($err[2]) ? $err[2] : '未知错误'));
	}
	//命中了就通知站长。写记录失败也照样通知——记录没落库反而更需要有人知道
	green_notify_send($row);
	return $ok;
}


/*
 * 站点根地址（带结尾斜杠）。
 *
 * 不能直接用 $siteurl：它是「当前脚本所在目录」的地址，不是站点根。上传走的是根目录下的
 * ajax.php，看起来一样；但后台页面里也会触发检测收尾（green_log.php 打开时会 poll 一次
 * 视频任务），那时候 $siteurl 是 .../admin/，再拼一次路径就成了 /admin/admin/xxx。
 *
 * 优先用后台填的「检测访问网址」：那是站长自己写死的站点地址，不受 Host 头影响。
 * 没填才按当前请求推算——顺带把脚本比站点根深的那几层目录削掉。
 */
function site_root_url(){
	global $conf, $siteurl;
	if(!empty($conf['apiurl']))return rtrim((string)$conf['apiurl'], '/').'/';
	$root = rtrim((string)$siteurl, '/').'/';
	if(!empty($_SERVER['SCRIPT_FILENAME'])){
		$here = @realpath(dirname($_SERVER['SCRIPT_FILENAME']));
		$base = @realpath(ROOT);
		if($here !== false && $base !== false && strpos($here, $base) === 0){
			$rel = trim(str_replace('\\', '/', substr($here, strlen($base))), '/');
			if($rel !== ''){
				//脚本在站点根下面几层，就从地址尾部削掉几段
				foreach(explode('/', $rel) as $ignore){
					$root = preg_replace('#[^/]+/$#', '', $root);
				}
			}
		}
	}
	return $root;
}

/*
 * 后台页面的完整地址。
 *
 * 后台目录默认叫 admin，但改名是最常见的一种后台隐藏手段，写死 /admin/ 会给出 404 地址。
 * 真实目录名由后台请求自己记下来（见 common.php 里 IN_ADMIN 那段），这里只负责拼；
 * 一次都没记录过（比如刚装完还没进过后台）就退回默认值。
 */
function admin_url($page = ''){
	global $conf;
	$dir = isset($conf['admin_dir']) && trim((string)$conf['admin_dir']) !== '' ? trim((string)$conf['admin_dir'], '/') : 'admin';
	return site_root_url().$dir.'/'.ltrim((string)$page, '/');
}

/*
 * 检测命中后给站长发一封通知邮件。
 *
 * 只有「已拦截」和「待人工」两种结果会发：放行的没人要看；检测失败是服务本身的毛病，
 * 记录页和状态行里都看得见，不值得为它专门发信。
 *
 * 为什么挂在写记录这一步：图片上传、覆盖上传、视频回调、视频轮询四条路都会落一条
 * 检测记录，判定逻辑却各写各的。挂在这里等于跟着记录走，四条路自动都有通知，
 * 以后再多一条也不用记得补。
 *
 * 发信是同步的，会给这次请求多加一次 SMTP 往返——但只在命中时才发生，放行的不受影响。
 * 发不出去只写日志，绝不能让通知失败反过来影响上传。
 */
function green_notify_send($row){
	global $DB, $conf, $siteurl;
	if(empty($conf['green_notify']))return false;

	$verdict = isset($row['verdict']) ? (string)$row['verdict'] : '';
	if($verdict !== 'block' && $verdict !== 'review')return false;

	//没单独填收件人就发给发件邮箱自己，站长填过的那个地址至少是能收信的
	$to = isset($conf['green_notify_mail']) ? trim((string)$conf['green_notify_mail']) : '';
	if($to === '')$to = isset($conf['mail_from']) ? trim((string)$conf['mail_from']) : '';
	if(!filter_var($to, FILTER_VALIDATE_EMAIL))return false;
	if(!is_mail_ready())return false;

	/*
	 * 合并间隔。一次传几十张图、里面十几张命中的场面很常见，一条一封会把信箱刷爆，
	 * 也会把发信通道的日额度烧掉。窗口内的命中不单独发，只累加条数，
	 * 等下一封通知里一起报出来，不会悄悄丢掉。
	 */
	$interval = isset($conf['green_notify_interval']) ? max(0, intval($conf['green_notify_interval'])) : 0;
	$skipped = 0;
	if($interval > 0){
		/*
		 * 这两个值必须现查数据库：$conf 是请求开始时一次性读出来的，同一时刻的并发上传
		 * 各自拿到的都是同一份旧值，照它判断等于没限流。
		 */
		$last = intval($DB->getColumn("SELECT v FROM pre_config WHERE k='green_notify_last' LIMIT 1"));
		if($last > 0 && $last + $interval * 60 > time()){
			$n = intval($DB->getColumn("SELECT v FROM pre_config WHERE k='green_notify_skip' LIMIT 1"));
			saveSetting('green_notify_skip', $n + 1);
			return false;
		}
		$skipped = intval($DB->getColumn("SELECT v FROM pre_config WHERE k='green_notify_skip' LIMIT 1"));
	}
	//先占住窗口再发信：发信要花几秒，这期间并发进来的请求不能也判成「该发」
	saveSetting('green_notify_last', time());
	saveSetting('green_notify_skip', 0);

	$site = isset($conf['title']) && $conf['title'] !== '' ? $conf['title'] : '本站';
	$what = $verdict === 'block' ? '已拦截' : '待人工复核';
	$name = isset($row['name']) && $row['name'] !== '' ? (string)$row['name'] : '（未记录文件名）';
	$engine_text = ['aliyun'=>'阿里云', 'qcloud'=>'腾讯云', 'self'=>'自建模型（图片）', 'self-video'=>'自建模型（视频）', 'ai'=>'AI视觉（图片）', 'ai-video'=>'AI视觉（视频）', 'hybrid'=>'本机+AI双检（图片）', 'hybrid-video'=>'本机+AI双检（视频）'];
	$engine = isset($row['engine']) ? (string)$row['engine'] : '';
	$engine = isset($engine_text[$engine]) ? $engine_text[$engine] : ($engine === '' ? '未知' : $engine);

	$lines = [];
	$lines[] = ['文件名', $name];
	$lines[] = ['类型', isset($row['type']) && $row['type'] !== '' ? (string)$row['type'] : '未知'];
	$lines[] = ['检测引擎', $engine];
	if(isset($row['score']) && floatval($row['score']) > 0)$lines[] = ['评分', (string)round(floatval($row['score']), 4)];
	if(!empty($row['frames']))$lines[] = ['命中帧', (string)$row['frames'].' 帧'];
	if(!empty($row['detail']))$lines[] = ['模型明细', (string)$row['detail']];
	$lines[] = ['上传者', intval(isset($row['uid']) ? $row['uid'] : 0) > 0 ? 'UID '.intval($row['uid']) : '游客'];
	$lines[] = ['来源 IP', isset($row['ip']) && $row['ip'] !== '' ? (string)$row['ip'] : '未记录'];
	$lines[] = ['时间', date('Y-m-d H:i:s')];

	$rows_html = '';
	foreach($lines as $one){
		$rows_html .= '<tr><td style="padding:4px 14px 4px 0;color:#888;white-space:nowrap">'.htmlspecialchars($one[0], ENT_QUOTES, 'UTF-8').'</td>'
			.'<td style="padding:4px 0;word-break:break-all">'.htmlspecialchars($one[1], ENT_QUOTES, 'UTF-8').'</td></tr>';
	}

	$tip = $verdict === 'block'
		? '文件已经自动封禁，前台下载不了，并已留档到违规公示管理等你确认。误伤的话在后台把状态改回正常即可。'
		: '文件已经置成<b>待审核</b>，前台暂时下载不了，<b>需要你人工确认</b>——确认没问题就把状态改成正常，有问题就改成封禁。';
	//后台目录可能被改过名，而且这段代码在后台页面里也会跑到，两件事都不能靠拼 $siteurl 解决
	$link = admin_url('green_log.php');

	$subject = '【'.$site.'】内容检测'.$what.'：'.mb_substr($name, 0, 40, 'UTF-8');
	$html = '<div style="font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Arial,sans-serif;font-size:14px;color:#333;line-height:1.8">'
		.'<p>站点 <b>'.htmlspecialchars($site, ENT_QUOTES, 'UTF-8').'</b> 有一个文件被内容检测判成 <b>'.$what.'</b>：</p>'
		.'<table style="font-size:13px;border-collapse:collapse;margin:14px 0">'.$rows_html.'</table>'
		.'<p>'.$tip.'</p>';
	if($skipped > 0){
		$html .= '<p style="color:#b45309">同一时间窗内还有 <b>'.$skipped.'</b> 条命中没有单独发信（通知合并间隔 '.$interval.' 分钟），一并去后台查看。</p>';
	}
	$html .= '<p style="margin-top:18px"><a href="'.htmlspecialchars($link, ENT_QUOTES, 'UTF-8').'">打开后台「内容检测记录」</a></p>'
		.'<p style="color:#888;font-size:12px;margin-top:20px">这封信由内容检测通知功能自动发出。不想再收可以在后台「内容检测设置」里关掉。</p>'
		.'</div>';

	$mailer = mailer();
	$res = $mailer->send($to, $subject, $html);
	if(empty($res['ok'])){
		/*
		 * 故意不写进 pre_mailcode：那张表兼作发信记录，而验证码的站点级限额
		 * （mail_hour_limit / mail_site_daily）是按这张表的行数算的。通知信一多，
		 * 会把用户注册要用的验证码额度顶掉，那就本末倒置了。
		 */
		log_mail_error($to, 'greennotify', $res['msg'], $mailer->attempts());
		writeLog('内容检测通知发送失败：'.(string)$res['msg']);
		return false;
	}
	return true;
}

/*
 * 给检测服务指一个能读到文件的地方，按「本地绝对路径 → 存储直链 → 站内 view.php」挑。
 * 返回 ['path'=>...] 或 ['url'=>...]，都拿不到返回 null。
 *
 * 本地存储直接给路径，检测服务读盘，省掉一次 HTTP 回环。云存储给带签名的直链，
 * 它支持 Range——视频抽帧靠这个才能只拉需要的那几段，不然一个 2G 的片子每检测一次
 * 就要整个下一遍。最后才退回 view.php。
 *
 * view.php 认的是 token 不是 hash，这里以前拼的是 hash，等于给了个必然查不到记录的
 * 地址，云存储下的图片检测实际上一直没生效（检测服务抓不到图，按放行处理，没人会发现）。
 * 而且它对封禁和带密码的文件一律返回占位图，所以只能给图片兜底：视频检测期间文件是
 * block=2，走 view.php 只会拿到那张占位图，指望不上。
 */
function green_file_source($hash, $ext, $ctx = [], $opt = []){
	global $conf, $siteurl;
	$url_only = !empty($opt['url_only']);
	$no_view = !empty($opt['no_view']);
	//视频检测是异步的，轮询时手上只有任务表里的 hash，$ctx 带不出存储，按 hash 反查一次
	$storage = isset($ctx['storage']) && $ctx['storage'] !== '' ? $ctx['storage'] : file_storage_by_hash($hash, isset($ctx['id']) ? intval($ctx['id']) : 0);
	$stor = \lib\StorHelper::get($storage);

	if(!$url_only && \lib\StorageInstances::baseType($storage) === 'local' && is_object($stor) && method_exists($stor, 'filepath')){
		$path = $stor->filepath($hash);
		if($path !== '' && is_file($path))return ['path'=>$path];
	}
	if(is_object($stor) && method_exists($stor, 'getDownUrl')){
		$name = isset($ctx['name']) && $ctx['name'] !== '' ? $ctx['name'] : $hash.'.'.$ext;
		$url = @$stor->getDownUrl($hash, $name, minetype($ext));
		if($url)return ['url'=>$url];
	}
	if($no_view)return null;
	$token = isset($ctx['token']) ? (string)$ctx['token'] : '';
	if($token === '')return null;
	$apiurl = $conf['apiurl'] ? $conf['apiurl'] : $siteurl;
	//带密码的文件 view.php 同样只给占位图，密码要拼进去（格式和 player.php 用的一致）
	$pwd = isset($ctx['pwd']) && $ctx['pwd'] !== '' && $ctx['pwd'] !== null ? '&'.$ctx['pwd'] : '';
	return ['url'=>$apiurl.'view.php/'.$token.'.'.$ext.$pwd.'?greencheck='.green_check_sign($token)];
}

/*
 * 检测服务回源取文件时带的 greencheck 参数。view.php 见到它就按内部请求处理（不限速、不走缓存校验），
 * 所以必须是本站自己签出来的才认——原来只要带了这个参数就放行，等于谁都能在预览地址后面加一段绕过限速。
 * 值 = 到期时间戳 . 用站点密钥对「文件标识|到期时间」做的 HMAC 前 32 位。有效期一小时就够：
 * 走到 view.php 的只有上传时同步做的图片检测（见 green_file_source 的说明），地址发出去马上就会被取。
 */
function green_check_sign($token, $ttl = 3600){
	$expire = time() + max(60, intval($ttl));
	return $expire.'.'.substr(hash_hmac('sha256', 'greencheck|'.$token.'|'.$expire, SYS_KEY), 0, 32);
}

//校验上面的参数：签的是这个文件、没过期、签名对得上才算数。其余情况调用方按普通请求处理
function green_check_verify($token, $value){
	if(!is_string($value) || !preg_match('/^(\d{10})\.([0-9a-f]{32})$/', $value, $m))return false;
	if(intval($m[1]) < time())return false;
	return hash_equals(substr(hash_hmac('sha256', 'greencheck|'.$token.'|'.$m[1], SYS_KEY), 0, 32), $m[2]);
}

/*
 * 按内容哈希反查这份内容存在哪个存储里，查不到就当作当前存储。
 * 给的是异步流程用的：视频检测任务表里只有 hash，等结果回来时已经拿不到原来那条文件记录了。
 * 同一个 hash 在换过存储的站点上可能有多条记录（新旧存储各一份），任意一条都指向可用的内容。
 */
function file_storage_by_hash($hash, $file_id = 0){
	global $DB, $conf;
	//异步任务优先使用原记录；记录已被编辑为另一hash时才查同内容的其他副本。
	if(intval($file_id) > 0){
		$row = $DB->getRow("SELECT storage FROM pre_file WHERE id=:id AND hash=:hash LIMIT 1", [':id'=>intval($file_id), ':hash'=>$hash]);
		if($row)return $row['storage'] !== '' ? $row['storage'] : $conf['storage'];
	}
	$storage = $DB->getColumn("SELECT storage FROM pre_file WHERE hash=:hash AND storage<>'' LIMIT 1", [':hash'=>$hash]);
	return $storage ? $storage : $conf['storage'];
}

/*
 * 后台填的是 /check 那个完整地址，其它接口（check_video、result、health）在同一个根下面，
 * 所以从配置里把结尾的 /check 摘掉再拼，站长不用为每个接口各填一遍。
 */
function green_self_url($endpoint = 'check'){
	global $conf;
	$api = isset($conf['green_self_api']) && trim($conf['green_self_api']) !== '' ? trim($conf['green_self_api']) : 'http://127.0.0.1:9012/check';
	$base = preg_replace('#/check(_video)?/*$#i', '', $api);
	if($base === '' || $base === null)$base = $api;
	return rtrim($base, '/').'/'.$endpoint;
}

/*
 * 查一下检测功能依赖的表和字段在不在，返回缺的东西（都齐全返回空数组）。
 *
 * 为什么要专门查：install/update.php 是「先合并 SQL 再无条件写版本号」的，万一
 * update_1020.sql 没传上服务器，版本号照样被写成 1020，而表和字段一个都没建。
 * 之后每次写检测记录的 INSERT 都会失败，后台却只显示「共 0 条」——检测跑了、
 * 文件也挂起了，就是什么都看不见。与其让人对着空列表猜，不如直接把话说明白。
 */
function green_schema_missing(){
	global $DB;
	static $cache = null;
	if($cache !== null)return $cache;
	$cache = [];
	if(!$DB->getRow("SHOW TABLES LIKE 'pre_greenjob'")){
		$cache[] = 'pre_greenjob 表（视频检测任务）';
	}
	$cols = $DB->getAll("SHOW COLUMNS FROM `pre_greenlog`");
	if(is_array($cols)){
		$have = [];
		foreach($cols as $c){
			if(isset($c['Field']))$have[] = $c['Field'];
		}
		foreach(['frames'=>'命中帧数', 'hit_at'=>'命中时间点', 'shot'=>'证据帧'] as $f => $label){
			if(!in_array($f, $have, true))$cache[] = 'pre_greenlog.'.$f.' 字段（'.$label.'）';
		}
	}else{
		$cache[] = 'pre_greenlog 表（检测记录）';
	}
	return $cache;
}

/*
 * 静态资源的缓存版本号，用于 style.css?v=xxx 这种后缀。
 *
 * 取文件自身的修改时间，而不是手写一个常量：改完 CSS 忘了改版本号，浏览器和 CDN
 * 就会一直拿旧文件——「明明改了却没生效」十次有九次是这么来的，而且套了 CDN 之后
 * 连强刷都救不回来（请求根本到不了源站）。用 mtime 的话，文件一变地址就变，
 * 传上去自动生效，不用记着改任何东西。
 * 拿不到时间（文件不存在等）就退回 VERSION，至少还有个固定值。
 */
function asset_ver($file){
	$t = @filemtime(ROOT.ltrim($file, '/'));
	return $t ? $t : VERSION;
}

/*
 * 轮询入口 green_cb.php?poll=1 用的钥匙。从站点密钥推出来，不单独存一个配置项，
 * 后台设置页把整条 crontab 命令打出来给站长复制。
 */
function green_poll_key(){
	return substr(hash_hmac('sha256', 'greenpoll', SYS_KEY), 0, 32);
}

/*
 * 跟自建检测服务说话的统一出口。$payload 传 null 就是 GET。
 * 连不上、超时、返回看不懂都返回 null，由调用方决定怎么兜底——这个服务挂了不能
 * 反过来把网站的上传卡死。
 */
function green_self_request($endpoint, $payload = null, $timeout = 5){
	global $conf;
	if(!function_exists('curl_init')){
		writeLog('self green check: 服务器没开启 curl 扩展');
		return null;
	}
	$url = green_self_url($endpoint);
	$headers = ['Content-Type: application/json'];
	if(!empty($conf['green_self_token']))$headers[] = 'X-Auth-Token: '.$conf['green_self_token'];

	$ch = curl_init($url);
	if($payload !== null){
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}
	curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
	curl_setopt($ch, CURLOPT_TIMEOUT, $timeout > 0 ? $timeout : 5);
	$body = curl_exec($ch);
	$status = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
	$error = curl_error($ch);
	curl_close($ch);

	if($body === false){
		writeLog(pan_ai_redact('检测服务连不上（'.$url.'）：'.$error, $conf));
		return null;
	}
	$json = json_decode($body, true);
	if(!is_array($json)){
		writeLog(pan_ai_redact('检测服务返回异常（HTTP '.$status.'）：'.substr((string)$body, 0, 200), $conf));
		return null;
	}
	//404 之类也要把 body 带回去，调用方靠它区分「任务不存在」和「服务挂了」
	$json['_status'] = $status;
	return $json;
}

/*
 * 视频检测入口：只建任务、提交，然后立刻返回。
 *
 * 和图片最大的区别是它必须异步——一个视频要抽几十帧、跑两套模型，十几秒起步，
 * 卡在上传请求里必然超时。站点策略是「先挂起再放行」：调用方在调这里之前已经把文件
 * 置成 block=2，检测跑完由回调或轮询决定放行还是封禁。
 *
 * 所以这里提交失败也不用做补偿：任务记录已经落库了，轮询会重试，实在不行按超时放行。
 */
function checkVideo($hash, $ext, $ctx = []){
	global $conf, $DB;
	//视频只有自建服务支持。云厂商的视频审核是另一套按量计费的异步接口，没接
	if(!pan_ai_video_enabled($conf))return false;
	$request_engine = pan_ai_request_engine($conf);
	$is_ai = $request_engine !== 'self';
	$release_error = $request_engine === 'self' || ($request_engine === 'ai' && pan_ai_value($conf, 'green_ai_failopen', '0') === '1');

	$base = ['engine'=>$request_engine.'-video', 'hash'=>$hash, 'type'=>$ext] + $ctx;
	$maxsize = isset($conf['green_video_maxsize']) ? intval($conf['green_video_maxsize']) : 2048;
	$size = isset($ctx['size']) ? intval($ctx['size']) : 0;
	if($maxsize > 0 && $size > $maxsize * 1024 * 1024){
		//太大的片子抽帧要拉很多数据，跑完可能好几分钟，与其占住队列不如直接交给人工。
		//文件保持 block=2，也就是待审核
		add_green_log(['verdict'=>'review', 'detail'=>'超过 '.$maxsize.'MB，未自动检测'] + $base);
		return false;
	}

	$src = green_file_source($hash, $ext, $ctx, ['no_view'=>true]);
	if(!$src){
		/*
		 * 取不到文件源是配置问题（比如 WebDAV 不支持直链），不是这个文件的问题，
		 * 而且它对每一个视频都会发生。这种情况下继续挂起等于全站视频永远卡在待审，
		 * 所以放行并留下日志，让站长在检测记录里看得见——除非站长本来就要求人工审所有视频。
		 */
		add_green_log(['verdict'=>'error', 'detail'=>'当前存储方式取不到文件地址'] + $base);
		if($conf['videoreview'] != 1 && $release_error){
			$DB->exec("UPDATE `pre_file` SET `block`=0 WHERE `hash`=:hash AND `block`=2", [':hash'=>$hash]);
			layout_cache_bump();
		}
		return false;
	}

	//回调地址里带一把一次性钥匙：检测服务原样 POST 回来，认钥匙不认来源 IP。
	//没有它的话，任何人都能往 green_cb.php 打一个「合规」结果，把待审的文件放出来
	$cbkey = bin2hex(random_bytes(16));
	$ok = $DB->exec("INSERT INTO `pre_greenjob` (`file_id`,`hash`,`name`,`type`,`job`,`cbkey`,`status`,`tries`,`uid`,`ip`,`addtime`,`updatetime`)"
		." VALUES (:file_id,:hash,:name,:type,:job,:cbkey,0,0,:uid,:ip,NOW(),NOW())", [
		':file_id' => isset($ctx['id']) ? intval($ctx['id']) : 0,
		':hash' => $hash,
		':name' => isset($ctx['name']) ? mb_substr((string)$ctx['name'], 0, 250, 'UTF-8') : '',
		':type' => $ext,
		':cbkey' => $cbkey,
		':job' => pan_ai_job_store('', $request_engine),
		':uid' => isset($ctx['uid']) ? intval($ctx['uid']) : 0,
		':ip' => isset($ctx['ip']) ? (string)$ctx['ip'] : '',
	]);
	if($ok === false){
		//1020 版才有这张表，没跑升级的站点就当视频检测没开，别把上传拖下水
		writeLog('video green check: pre_greenjob 写入失败，可能没执行数据库升级');
		if($conf['videoreview'] != 1 && $release_error){
			$DB->exec("UPDATE `pre_file` SET `block`=0 WHERE `hash`=:hash AND `block`=2", [':hash'=>$hash]);
			layout_cache_bump();
		}
		return false;
	}
	$id = $DB->lastInsertId();

	$res = checkVideo_submit($hash, $ext, $src, $cbkey);
	if(is_array($res) && !empty($res['job'])){
		$DB->exec("UPDATE `pre_greenjob` SET `job`=:job,`updatetime`=NOW() WHERE `id`=:id LIMIT 1", [':job'=>pan_ai_job_store($res['job'], $request_engine), ':id'=>$id]);
		return true;
	}
	if(is_array($res) && !empty($res['unsupported'])){
		/*
		 * 服务端明说了做不了（多半是没装 ffmpeg）。这是个不会自己好的状态，
		 * 每个视频都要先挂 30 分钟等超时太蠢，直接放行并把原因记下来。
		 * 后台设置页那行「检测服务状态」会同时显示成红字。
		 */
		green_video_give_up($id, $hash, $ext, $ctx, isset($res['msg']) ? (string)$res['msg'] : '服务端不支持视频检测', $base['engine']);
		return false;
	}
	//没提交上去（服务没起来、队列满了），任务留在库里，交给轮询重试
	writeLog(pan_ai_redact('video green check 提交失败：'.(is_array($res) && isset($res['msg']) ? $res['msg'] : '检测服务无响应'), $conf));
	return false;
}

/*
 * 检测服务明确表示做不了（没装 ffmpeg 之类）时的收尾：任务标成失败，文件放行。
 * 这类问题不会自己好，每个视频都挂到超时才放没有任何意义，还会让站长以为在审核。
 */
function green_video_give_up($job_id, $hash, $ext, $ctx, $msg, $engine = 'self-video'){
	global $DB, $conf;
	$DB->exec("UPDATE `pre_greenjob` SET `status`=2,`updatetime`=NOW() WHERE `id`=:id LIMIT 1", [':id'=>$job_id]);
	$msg = pan_ai_redact($msg, $conf);
	add_green_log(['engine'=>$engine, 'hash'=>$hash, 'type'=>$ext,
		'verdict'=>'error', 'detail'=>$msg] + $ctx);
	$release = $engine === 'self-video' || ($engine === 'ai-video' && pan_ai_value($conf, 'green_ai_failopen', '0') === '1');
	if($conf['videoreview'] != 1 && $release){
		$DB->exec("UPDATE `pre_file` SET `block`=0 WHERE `hash`=:hash AND `block`=2", [':hash'=>$hash]);
		layout_cache_bump();
	}
	writeLog('video green check 不可用，'.($release && $conf['videoreview'] != 1 ? '按配置放行' : '保留人工审核').'：'.$msg);
}

//把一个视频任务丢给检测服务。阈值和抽帧参数每次都随请求发过去，后台改完立刻生效
function checkVideo_submit($hash, $ext, $src, $cbkey, $engine = null){
	global $conf, $siteurl;
	$apiurl = $conf['apiurl'] ? $conf['apiurl'] : $siteurl;
	$payload = $src + [
		'block' => isset($conf['green_video_block']) && $conf['green_video_block'] !== '' ? floatval($conf['green_video_block']) : 0.85,
		'review' => isset($conf['green_video_review']) && $conf['green_video_review'] !== '' ? floatval($conf['green_video_review']) : 0.60,
		'hit_frames' => isset($conf['green_video_hit']) ? intval($conf['green_video_hit']) : 2,
		'interval' => isset($conf['green_video_interval']) ? intval($conf['green_video_interval']) : 5,
		'max_frames' => isset($conf['green_video_frames']) ? intval($conf['green_video_frames']) : 40,
		'max_duration' => isset($conf['green_video_maxlen']) ? intval($conf['green_video_maxlen']) : 7200,
		'callback' => $apiurl.'green_cb.php?k='.$cbkey,
	];
	$request_engine = $engine === null ? pan_ai_request_engine($conf) : $engine;
	if(in_array($request_engine, ['ai','hybrid'], true)){
		try{
			$ai = pan_ai_payload($conf);
			// 视频保留原来的视频阈值、采样间隔和最大帧数。
			$payload['engine'] = $request_engine; $payload['ai'] = $ai['ai'];
		}catch(Exception $e){
			return ['ok'=>false, 'unsupported'=>true, 'engine'=>$request_engine, 'msg'=>pan_ai_redact($e->getMessage(), $conf)];
		}
	}
	$res = green_self_request('check_video', $payload, 10);
	if(is_array($res) && isset($res['job']) && (!is_string($res['job']) || !preg_match('/\A[a-zA-Z0-9_-]{1,61}\z/', $res['job'])))return ['ok'=>false, 'msg'=>'检测服务返回的任务号无效'];
	return $res;
}

//证据帧存哪儿。目录里带 .htaccess 和空 index.html，别让人直接从 URL 翻这些图
function green_shot_dir(){
	$dir = ROOT.'data/greenshot/';
	if(!is_dir($dir)){
		@mkdir($dir, 0755, true);
		@file_put_contents($dir.'.htaccess', "Order Deny,Allow\nDeny from all\n");
		@file_put_contents($dir.'index.html', '');
	}
	return $dir;
}

//把回调带回来的证据帧写到磁盘，返回文件名。失败返回空串，不影响判定落地
function green_shot_save($b64){
	$raw = base64_decode((string)$b64, true);
	//再小的 jpeg 也不止 200 字节，太小的必然不是图；上限挡住异常的大包
	if($raw === false || strlen($raw) < 200 || strlen($raw) > 2 * 1024 * 1024)return '';
	if(substr($raw, 0, 2) !== "\xFF\xD8")return '';   //不是 JPEG 就不收
	/*
	 * 文件名整段随机，不掺文件 hash：Nginx 不认 .htaccess，那道防线在一部分站点上
	 * 是不生效的，名字要是能从文件 hash 推出来，等于把命中的画面挂在公网上。
	 * 前面的日期只是为了目录里好按时间清理。
	 */
	$name = date('Ymd').'_'.bin2hex(random_bytes(16)).'.jpg';
	$dir = green_shot_dir();
	if(@file_put_contents($dir.$name, $raw) === false)return '';
	return $name;
}

/*
 * 把检测结果落到文件上。回调和轮询都走这里，两条路不能各写一份判定逻辑。
 *
 * 一定要按 hash 而不是 file_id 更新：秒传是按 hash 命中的，待检那段时间里别人秒传
 * 同一个文件会生成新记录（继承 block=2）。只处理原始那条的话，放行时秒传出来的几条
 * 会永远卡在待审，封禁时它们又照样能下——这是这套流程最容易破的地方。
 */
function apply_video_verdict($job, $res){
	global $DB, $conf;
	$hash = (string)$job['hash'];
	$engine = pan_ai_video_engine($job, $res);
	$ai_error = $engine === 'ai-video' && !pan_ai_video_valid($res);
	if($engine === 'hybrid-video'){
		$res = pan_ai_hybrid_result($res, $conf, true);
		$ai_error = !empty($res['error']) && $res['verdict'] !== 'block';
	}
	if($ai_error && $engine !== 'hybrid-video'){
		$res['verdict'] = pan_ai_value($conf, 'green_ai_failopen', '0') === '1' ? 'pass' : 'review';
		$res['msg'] = pan_ai_redact('AI 检测未取得有效结果：'.(isset($res['msg']) && is_scalar($res['msg']) ? $res['msg'] : '评分、依据或服务版本不正确'), $conf);
	}
	$verdict = isset($res['verdict']) ? (string)$res['verdict'] : 'pass';
	if(!in_array($verdict, ['pass', 'review', 'block'], true))$verdict = 'review';

	$shot = '';
	if(!empty($res['shot']) && !empty($conf['green_video_shot']))$shot = green_shot_save($res['shot']);

	$parts = $engine === 'hybrid-video' ? [$res['detail_text']] : [];
	if($engine !== 'hybrid-video' && isset($res['detail']) && is_array($res['detail'])){
		foreach($res['detail'] as $name => $value){
			if(is_numeric($value))$parts[] = $name.'='.round(floatval($value), 4);
		}
		if($engine === 'ai-video' && isset($res['detail']['ai']) && is_array($res['detail']['ai'])){
			$ai = $res['detail']['ai'];
			if(isset($ai['model']) && is_scalar($ai['model']))$parts[] = 'AI '.$ai['model'];
			if(isset($ai['reason']) && is_scalar($ai['reason']))$parts[] = $ai['reason'];
		}
	}
	if($engine === 'ai-video' && isset($res['reason']) && is_scalar($res['reason']))$parts[] = $res['reason'];
	if(!empty($res['duration']))$parts[] = '时长'.intval($res['duration']).'秒';
	if(!empty($res['msg']))$parts[] = (string)$res['msg'];

	$frames = (isset($res['hits']) ? intval($res['hits']) : 0).'/'.(isset($res['scored']) ? intval($res['scored']) : 0);
	add_green_log([
		'id' => intval($job['file_id']),
		'name' => $job['name'],
		'type' => $job['type'],
		'hash' => $hash,
		'engine' => $engine,
		'score' => isset($res['score']) ? floatval($res['score']) : 0,
		'detail' => in_array($engine, ['ai-video','hybrid-video'], true) ? pan_ai_redact(implode('  ', $parts), $conf) : implode('  ', $parts),
		'verdict' => $ai_error ? 'error' : $verdict,
		'ms' => isset($res['ms']) ? intval($res['ms']) : 0,
		'frames' => $frames,
		'hit_at' => isset($res['hit_at']) ? intval($res['hit_at']) : 0,
		'shot' => $shot,
		'uid' => intval($job['uid']),
		'ip' => $job['ip'],
	]);

	if($verdict === 'block'){
		//先把要封的记录捞出来再更新，不然更新完就分不清哪些是这次封的了
		$rows = $DB->getAll("SELECT * FROM `pre_file` WHERE `hash`=:hash AND `block`<>1", [':hash'=>$hash]);
		$DB->exec("UPDATE `pre_file` SET `block`=1 WHERE `hash`=:hash AND `block`<>1", [':hash'=>$hash]);
		layout_cache_bump();
		if(is_array($rows)){
			foreach($rows as $row){
				//机器判定可能误伤，先留档但不公示，等后台在违规公示管理里确认后再放出
				add_violation_log($row, 'green', '视频自动检测命中（'.$frames.' 帧）', 0);
			}
		}
	}elseif($verdict === 'pass'){
		//videoreview 是站长主动要求「所有视频都人工过一遍」，机器说没问题也不能替他放行
		if($conf['videoreview'] != 1){
			$DB->exec("UPDATE `pre_file` SET `block`=0 WHERE `hash`=:hash AND `block`=2", [':hash'=>$hash]);
			layout_cache_bump();
		}
	}
	//review 就是保持 block=2 不动，等人工在文件管理里筛「待审核文件」确认
	return true;
}

/*
 * 轮询兜底。回调走不通（反代拦了、内网不通、地址填错）时，视频会永远停在待审——
 * 先挂起的策略下这不是漏检而是文件永久卡死，用户会直接找上门，所以这条路是必需的，
 * 不是锦上添花。
 *
 * 三种收尾：查到结果就落地；反复报错的判给人工（反复解不开的文件本身可疑）；
 * 超过设定时间还没下文的直接放行——检测服务出什么事都不该让正常文件永远出不来。
 */
function green_video_poll($limit = 10){
	global $DB, $conf;
	if(!pan_ai_video_enabled($conf))return 0;
	$rows = $DB->getAll("SELECT * FROM `pre_greenjob` WHERE `status`=0 ORDER BY `id` ASC LIMIT ".intval($limit));
	if(!is_array($rows) || !$rows)return 0;

	$timeout = isset($conf['green_video_timeout']) ? intval($conf['green_video_timeout']) : 30;
	if($timeout < 1)$timeout = 30;
	$done = 0;
	foreach($rows as $job){
		$expired = (time() - strtotime($job['addtime'])) > $timeout * 60;
		$res = null;
		$job_engine = pan_ai_video_engine($job);
		$request_engine = substr($job_engine, 0, -6);
		$is_ai = in_array($job_engine, ['ai-video','hybrid-video'], true);
		// AI jobs may incur a paid call for every frame. Check the deadline before
		// retrying submission or polling a missing result, so repeated service restarts
		// cannot keep an expired job alive (and repeatedly charge for the same video).
		if($is_ai && $expired){
			apply_video_verdict($job, ['verdict'=>'review', 'msg'=>'超过 '.$timeout.' 分钟没有检测结果，按 AI 异常策略处理']);
			$DB->exec("UPDATE `pre_greenjob` SET `status`=3,`updatetime`=NOW() WHERE `id`=:id LIMIT 1", [':id'=>$job['id']]);
			$done++;
			continue;
		}
		if(pan_ai_job_id($job['job']) === ''){
			//当初就没提交上去，重试一次
			$src = green_file_source($job['hash'], $job['type'], ['id'=>intval($job['file_id']), 'name'=>$job['name']], ['no_view'=>true]);
			if($src){
				$sub = checkVideo_submit($job['hash'], $job['type'], $src, $job['cbkey'], $request_engine);
				if(is_array($sub) && !empty($sub['job'])){
					$DB->exec("UPDATE `pre_greenjob` SET `job`=:job,`tries`=`tries`+1,`updatetime`=NOW() WHERE `id`=:id LIMIT 1", [':job'=>pan_ai_job_store($sub['job'], $request_engine), ':id'=>$job['id']]);
					continue;
				}
				if(is_array($sub) && !empty($sub['unsupported'])){
					//服务端做不了，别再挂着等超时了
					green_video_give_up($job['id'], $job['hash'], $job['type'],
						['id'=>$job['file_id'], 'name'=>$job['name'], 'uid'=>$job['uid'], 'ip'=>$job['ip']],
						isset($sub['msg']) ? (string)$sub['msg'] : '服务端不支持视频检测', $job_engine);
					$done++;
					continue;
				}
			}
		}else{
			$res = green_self_request('result?job='.urlencode(pan_ai_job_id($job['job'])), null, 5);
		}

		if(is_array($res) && isset($res['status'])){
			if($res['status'] === 'done' || ($job_engine === 'hybrid-video' && pan_ai_hybrid_video_block($res, $conf))){
				apply_video_verdict($job, $res);
				$DB->exec("UPDATE `pre_greenjob` SET `status`=1,`updatetime`=NOW() WHERE `id`=:id LIMIT 1", [':id'=>$job['id']]);
				$done++;
				continue;
			}
			if($res['status'] === 'error' && $job['tries'] >= 2){
				//试了三次都解不开：交给人工，别放行。文件保持 block=2
				apply_video_verdict($job, ['verdict'=>'review', 'msg'=>'检测失败：'.pan_ai_redact(isset($res['msg']) ? $res['msg'] : '', $conf), 'engine'=>isset($res['engine']) ? $res['engine'] : 'self']);
				$DB->exec("UPDATE `pre_greenjob` SET `status`=2,`updatetime`=NOW() WHERE `id`=:id LIMIT 1", [':id'=>$job['id']]);
				continue;
			}
			//queued / running：还在跑，下次再来看
		}elseif(is_array($res) && intval($res['_status']) === 404){
			//结果过期了，或者检测服务重启过，任务丢了。下一轮当没提交过重新排队
			$DB->exec("UPDATE `pre_greenjob` SET `job`=:job,`tries`=`tries`+1,`updatetime`=NOW() WHERE `id`=:id LIMIT 1", [':job'=>pan_ai_job_store('', $request_engine), ':id'=>$job['id']]);
			continue;
		}

		if($expired){
			//超时兜底：宁可漏检也不能让文件永远出不来，这是先挂起策略必须配的安全阀
			apply_video_verdict($job, ['verdict'=>$is_ai ? 'review' : 'pass', 'msg'=>'超过 '.$timeout.' 分钟没有检测结果，'.($is_ai ? '按 AI 异常策略处理' : '自动放行')]);
			$DB->exec("UPDATE `pre_greenjob` SET `status`=3,`updatetime`=NOW() WHERE `id`=:id LIMIT 1", [':id'=>$job['id']]);
			$done++;
			continue;
		}
		$DB->exec("UPDATE `pre_greenjob` SET `tries`=`tries`+1,`updatetime`=NOW() WHERE `id`=:id LIMIT 1", [':id'=>$job['id']]);
	}
	return $done;
}

/*
 * 顺手轮询：每分钟最多一次，蹭正常请求把待处理的任务推进一下。
 * $conf 是整表读进来的，判断这个时间戳不额外查库；真要轮询时才写一次。
 * 有 crontab 的站点靠 green_cb.php?poll=1 更及时，这里只是没配 cron 时的保底。
 */
function green_video_poll_tick(){
	global $DB, $conf;
	if(!pan_ai_video_enabled($conf))return;
	$last = isset($conf['green_poll_time']) ? intval($conf['green_poll_time']) : 0;
	if(time() - $last < 60)return;
	$conf['green_poll_time'] = time();
	$DB->exec("REPLACE INTO `pre_config` (`k`,`v`) VALUES ('green_poll_time',:v)", [':v'=>(string)time()]);
	green_video_poll(5);
}

/*
 * 自建检测服务：把图片交给本机跑的模型服务打分（tools/nsfw/server.py）。
 * 本地存储直接给绝对路径，省掉一次 HTTP 回环；云存储只能给 URL 让服务自己去抓。
 * 阈值以后台设置为准，随请求一起发过去，改完不用重启检测服务。
 *
 * 服务连不上、超时、返回看不懂，一律当没命中放行——不能因为检测服务挂了就把正常
 * 上传卡死，宁可漏检也不能误伤，出了什么事日志里有记录。
 */
function checkImage_ai($hash, $src){
	global $conf;
	$hybrid = pan_ai_request_engine($conf) === 'hybrid';
	if(!is_array($src))return $hybrid ? pan_ai_hybrid_image_result(null, $conf) : pan_ai_image_failure('取不到文件地址', $conf);
	try{
		$payload = $hybrid ? pan_ai_hybrid_payload($conf) : pan_ai_payload($conf);
		$timeout = (int)$payload['ai']['timeout'] + 10 + ($hybrid ? max(1, (int)pan_ai_value($conf, 'green_self_timeout', '5')) : 0);
		$json = green_self_request('check', $src + $payload, $timeout);
		if($hybrid)return pan_ai_hybrid_image_result($json, $conf);
		if(!is_array($json) || empty($json['ok'])){
			$message = is_array($json) && isset($json['msg']) && is_scalar($json['msg']) ? $json['msg'] : '检测服务无响应';
			return pan_ai_image_failure(pan_ai_redact($message, $conf), $conf);
		}
		return pan_ai_image_result($json, $conf);
	}catch(Exception $e){
		return $hybrid ? pan_ai_hybrid_image_result(null, $conf) : pan_ai_image_failure(pan_ai_redact($e->getMessage(), $conf), $conf);
	}
}

function checkImage_self($hash, $src){
	global $conf;
	if(!is_array($src)){
		writeLog('self green check: 取不到文件地址，已放行');
		return ['verdict'=>'', 'score'=>0, 'detail'=>'取不到文件地址'];
	}
	$block = isset($conf['green_self_block']) && $conf['green_self_block'] !== '' ? floatval($conf['green_self_block']) : 0.85;
	$review = isset($conf['green_self_review']) && $conf['green_self_review'] !== '' ? floatval($conf['green_self_review']) : 0.60;
	$timeout = isset($conf['green_self_timeout']) && intval($conf['green_self_timeout']) > 0 ? intval($conf['green_self_timeout']) : 5;

	$json = green_self_request('check', $src + ['block'=>$block, 'review'=>$review], $timeout);
	if(!is_array($json) || empty($json['ok']) || !isset($json['score'])){
		return ['verdict'=>'', 'score'=>0, 'detail'=>'检测失败'];
	}
	$score = floatval($json['score']);
	//每个模型各打了多少分，记进日志方便回头判断是哪个模型误判
	$parts = [];
	if(isset($json['detail']) && is_array($json['detail'])){
		foreach($json['detail'] as $name => $info){
			if(!is_array($info))continue;
			if(isset($info['nsfw'])){
				$parts[] = $name.'='.round(floatval($info['nsfw']), 4);
			}elseif(isset($info['explicit'])){
				$parts[] = $name.'=explicit '.round(floatval($info['explicit']), 4).'/questionable '.round(floatval(isset($info['questionable'])?$info['questionable']:0), 4);
			}elseif(isset($info['error'])){
				$parts[] = $name.'=出错';
			}
		}
	}
	$verdict = '';
	if($score >= $block){
		$verdict = 'block';
	}elseif($score >= $review){
		$verdict = 'review';
	}
	return ['verdict'=>$verdict, 'score'=>$score, 'detail'=>implode('  ', $parts)];
}
function checkImage_aliyun($fileurl){
	global $conf;
	$scenes = [];
	if ($conf['green_check_porn']==1) {
		$scenes[] = 'porn';
		$label_porn = explode(',', $conf['green_label_porn']);
	}
	if ($conf['green_check_terrorism']==1) {
		$scenes[] = 'terrorism';
		$label_terrorism = explode(',', $conf['green_label_terrorism']);
	}
	if(count($scenes)==0)return false;

	$client = new \lib\AliyunGreen($conf['aliyun_ak'], $conf['aliyun_sk'], $conf['green_check_region']);
	$task1 = array('dataId' => uniqid(), 'url' => $fileurl);
	$request = array("tasks" => array($task1), "scenes" => $scenes);

try {
	$response = $client->doCheck($request);
	//print_r($response);
	if(200 == $response->code){
		$taskResults = $response->data;
		foreach ($taskResults as $taskResult) {
			if(200 == $taskResult->code){
				$sceneResults = $taskResult->results;
				foreach ($sceneResults as $sceneResult) {
					$scene = $sceneResult->scene;
					$label = $sceneResult->label;
					$suggestion = $sceneResult->suggestion;
					if($scene == 'porn' && (in_array($label, $label_porn) || $suggestion == 'block')){
						return true;
					}elseif($scene == 'terrorism' && (in_array($label, $label_terrorism) || $suggestion == 'block')){
						return true;
					}
				}
			}else{
				writeLog("task process fail:" . $taskResult->code . ' ' . $taskResult->msg);
			}
		}
	}else{
		writeLog("detect not success. code:" . $response->code . ' ' . $response->msg);
	}
} catch (Exception $e) {
	print_r($e);
}
return false;
}
function checkImage_qcloud($fileurl){
	global $conf;
	$client = new \lib\QcloudGreen($conf['qcloud_green_id'], $conf['qcloud_green_key'], $conf['green_check_region']);
	$result = $client->ImageModeration($fileurl);
	if(isset($result['Suggestion'])){
		if($result['Suggestion'] == 'Block'){
			return true;
		}
	}else{
		writeLog('detect not success.['.$result['Error']['Code'].']'.$result['Error']['Message']);
	}
	return false;
}
function writeLog($text) {
	file_put_contents ( SYSTEM_ROOT."log.txt", date ( "Y-m-d H:i:s" ) . "  " . $text . "\r\n", FILE_APPEND );
}

/**
 * 后台登录限速
 * 原来只有 $_SESSION['pass_error'] 一个计数器，攻击者不带Cookie请求就能重置，等于没有限制。
 * 这里把失败次数按IP记在服务端文件里，跟客户端会话无关。
 */
function login_throttle_file(){
	return sys_get_temp_dir().'/pan_loginfail_'.substr(md5(SYS_KEY.'|loginthrottle'), 0, 16).'.json';
}

function login_throttle_load(){
	$file = login_throttle_file();
	if(!is_file($file))return [];
	$raw = @file_get_contents($file);
	if($raw === false || $raw === '')return [];
	$data = json_decode($raw, true);
	return is_array($data) ? $data : [];
}

function login_throttle_save($data){
	@file_put_contents(login_throttle_file(), json_encode($data), LOCK_EX);
}

//返回还需要锁定的秒数，0表示可以继续尝试
function login_throttle_locked($ip, $max = 5, $lock = 900){
	$key = md5((string)$ip);
	$data = login_throttle_load();
	if(!isset($data[$key]) || !is_array($data[$key]))return 0;
	$count = isset($data[$key]['count']) ? intval($data[$key]['count']) : 0;
	$last = isset($data[$key]['last']) ? intval($data[$key]['last']) : 0;
	if($count < $max)return 0;
	$remain = $last + $lock - time();
	return $remain > 0 ? $remain : 0;
}

function login_throttle_fail($ip, $lock = 900){
	$key = md5((string)$ip);
	$now = time();
	$data = login_throttle_load();
	//顺手清掉已过期的记录：文件不会无限增长，锁定期满的IP计数也自然归零
	foreach($data as $k => $v){
		if(!is_array($v) || (isset($v['last']) && intval($v['last']) + $lock < $now))unset($data[$k]);
	}
	$count = isset($data[$key]['count']) ? intval($data[$key]['count']) : 0;
	$data[$key] = ['count' => $count + 1, 'last' => $now];
	login_throttle_save($data);
}

function login_throttle_reset($ip){
	$key = md5((string)$ip);
	$data = login_throttle_load();
	if(isset($data[$key])){
		unset($data[$key]);
		login_throttle_save($data);
	}
}

function generate_file_token(){
	global $DB;
	do{
		$token = bin2hex(random_bytes(16));
	}while($DB->getColumn("SELECT id FROM pre_file WHERE token=:token", [':token'=>$token]));
	return $token;
}

/*
 * 仅当没有其它记录仍引用该 hash 对应的物理文件时才删除，避免误删被去重共享的存储文件。
 *
 * 引用要按「存储」分开算：换过全站存储之后，同一份内容可能在旧存储和新存储里各有一份，
 * 数据库里也就有 hash 相同、storage 不同的两批记录。不区分存储的话，删掉旧存储那批的
 * 最后一条时会看见新存储那批还在，于是跳过删除——旧存储里那个对象就永远没人清了。
 */
//连接级命名锁保持到请求结束，涵盖存储写入/删除及其数据库引用变更。
//同一数据库内按内容摘要串行；锁失败必须停止变更，不能降级为无锁执行。
function lock_file_blobs($hashes){
	global $DB;
	static $held = [];
	$hashes = array_unique(array_map('strtolower', (array)$hashes));
	sort($hashes, SORT_STRING);
	foreach($hashes as $hash){
		if(!preg_match('/^[a-f0-9]{32}$/D', $hash))return false;
		if(isset($held[$hash]))continue;
		$name = $DB->getColumn("SELECT CONCAT('pan:blob:', MD5(CONCAT(DATABASE(), ':', :hash)))", [':hash'=>$hash]);
		if(!is_string($name) || strpos($name, 'pan:blob:') !== 0)return false;
		$locked = $DB->getColumn("SELECT GET_LOCK(:name, 10)", [':name'=>$name]);
		if($locked !== 1 && $locked !== '1')return false;
		$held[$hash] = true;
		register_shutdown_function(function() use ($DB, $name){
			try{$DB->getColumn("SELECT RELEASE_LOCK(:name)", [':name'=>$name]);}catch(\Throwable $ignored){}
		});
	}
	return true;
}

//用于自动提交的删除入口：先删除记录，清理失败只留下孤儿对象，不恢复记录。
function delete_file_record($row, $log_violation = false){
	global $DB;
	if(!is_array($row) || empty($row['id']) || !lock_file_blobs([$row['hash']]))return false;
	$current = $DB->getRow("SELECT * FROM pre_file WHERE id=:id LIMIT 1", [':id'=>$row['id']]);
	//调用方已对该快照做权限/冻结检查；等待锁期间发生变化则要求重试。
	if(!$current || $current !== $row)return false;
	if($log_violation && $current['block'] == 1)add_violation_log($current);
	//PdoHelper::exec 的参数化分支只返回 execute 布尔值，必须用 rowCount 确认删行。
	$stmt = $DB->query("DELETE FROM pre_file WHERE id=:id AND hash=:hash AND storage=:storage AND uid=:uid AND block=:block",
		[':id'=>$current['id'], ':hash'=>$current['hash'], ':storage'=>$current['storage'], ':uid'=>$current['uid'], ':block'=>$current['block']]);
	if(!$stmt || $stmt->rowCount() !== 1)return false;
	layout_cache_bump();
	try{
		//记录已经删除，不能再排除某条记录；计数失败必须保留对象。
		delete_file_blob_if_orphaned($current['hash'], null, $current['storage']);
	}catch(\Throwable $ignored){}
	return true;
}

function delete_file_blob_if_orphaned($hash, $exclude_id = null, $storage = null){
	global $DB, $conf;
	if(!lock_file_blobs([$hash]))return false;
	//空字段是升级前建的老记录，它和当前存储指的是同一个地方，要算成同一批
	$storage = ($storage === null || $storage === '') ? $conf['storage'] : $storage;
	$params = [':hash'=>$hash, ':stor'=>$storage];
	$sql = "SELECT COUNT(*) FROM pre_file WHERE hash=:hash AND (storage=:stor".($storage === $conf['storage'] ? " OR storage=''" : "").")";
	if($exclude_id){
		$sql .= " AND id!=:id";
		$params[':id'] = $exclude_id;
	}
	$count = $DB->getColumn($sql, $params);
	//COUNT 成功时必有一行；失败的 false/null 绝不能当作零引用。
	if($count !== 0 && $count !== '0'){
		return false;
	}
	return \lib\StorHelper::get($storage)->delete($hash);
}

//覆盖上传审计：记下这次覆盖的前后内容，管理员在后台“覆盖记录”里复查有没有换成违规内容
function add_replace_log($old, $new, $uid, $ip, $source = 'replace'){
	global $DB;
	if(!is_array($old) || empty($old['id']))return false;
	$data = [
		':file_id' => intval($old['id']),
		':token' => isset($old['token']) ? $old['token'] : '',
		':old_name' => isset($old['name']) ? $old['name'] : '',
		':old_type' => isset($old['type']) ? $old['type'] : '',
		':old_size' => isset($old['size']) ? intval($old['size']) : 0,
		':old_hash' => isset($old['hash']) ? $old['hash'] : '',
		':new_name' => isset($new['name']) ? $new['name'] : '',
		':new_type' => isset($new['type']) ? $new['type'] : '',
		':new_size' => isset($new['size']) ? intval($new['size']) : 0,
		':new_hash' => isset($new['hash']) ? $new['hash'] : '',
		':uid' => intval($uid),
		':ip' => $ip,
		':source' => $source,
	];
	return $DB->exec("INSERT INTO `pre_replace_log` (`file_id`,`token`,`old_name`,`old_type`,`old_size`,`old_hash`,`new_name`,`new_type`,`new_size`,`new_hash`,`uid`,`ip`,`source`,`checked`,`addtime`) VALUES (:file_id,:token,:old_name,:old_type,:old_size,:old_hash,:new_name,:new_type,:new_size,:new_hash,:uid,:ip,:source,0,NOW())", $data) !== false;
}

//覆盖上传：把已有记录的内容换成新文件，token（也就是对外链接）保持不变。
//换了内容必须重新过审并留审计记录，否则可以先传一个正常文件、事后覆盖成违规内容绕过检测。
//$storage 是新内容所在的存储，传 null 表示就在当前存储里。
//记录的 storage 要跟着内容一起换：老内容在旧存储、新内容在新存储，字段不改的话新内容就找不着了
function replace_file_record($old, $name, $hash, $size, $ext, $uid, $ip, $source = 'replace', $storage = null){
	global $DB, $conf;
	if(!is_array($old) || empty($old['id']))return false;
	if(!lock_file_blobs([$old['hash'], $hash]))return false;
	$current = $DB->getRow("SELECT * FROM pre_file WHERE id=:id LIMIT 1", [':id'=>$old['id']]);
	if(!$current || $current['hash'] !== $old['hash'] || $current['storage'] !== $old['storage'])return false;
	$old = $current;
	$id = intval($old['id']);
	$old_hash = isset($old['hash']) ? $old['hash'] : '';
	$old_storage = isset($old['storage']) ? $old['storage'] : null;
	$storage = ($storage === null || $storage === '') ? $conf['storage'] : $storage;
	$ok = space_write(intval($old['uid']), $old['ipkey'], $size, $id, function() use ($DB, $name, $ext, $size, $hash, $storage, $id){
		return $DB->exec("UPDATE `pre_file` SET `name`=:name,`type`=:type,`size`=:size,`hash`=:hash,`storage`=:storage,`block`=0,`lasttime`=NOW() WHERE `id`=:id LIMIT 1", [':name'=>$name, ':type'=>$ext, ':size'=>$size, ':hash'=>$hash, ':storage'=>$storage, ':id'=>$id]);
	});
	if($ok === false)return false;

	//旧内容如果没有别的记录再引用，把物理文件清掉，别留垃圾。
	//要按它原来所在的存储去删，这条记录的 storage 上面刚被改成新内容的了
	if($old_hash !== '' && $old_hash !== $hash)delete_file_blob_if_orphaned($old_hash, $id, $old_storage);

	$type_image = explode('|',$conf['type_image']);
	$type_video = explode('|',$conf['type_video']);
	$ctx = ['id'=>$id, 'name'=>$name, 'uid'=>$uid, 'ip'=>$ip, 'token'=>(isset($old['token'])?$old['token']:''), 'size'=>$size, 'pwd'=>(isset($old['pwd'])?$old['pwd']:''), 'storage'=>$storage];
	if($conf['green_check']>0 && in_array($ext,$type_image)){
		$verdict = checkImage($hash, $ext, $ctx);
		if($verdict === 'block'){
			$DB->exec("UPDATE `pre_file` SET `block`=1 WHERE `id`=:id LIMIT 1", [':id'=>$id]);
			add_violation_log(['id'=>$id, 'name'=>$name, 'type'=>$ext, 'size'=>$size, 'hash'=>$hash, 'ip'=>$ip, 'uid'=>$uid], 'green', '覆盖上传后图片自动检测命中', 0);
		}elseif($verdict === 'review'){
			//分数落在中间档：先按待审处理，前台下不下来，等后台人工看过再放行
			$DB->exec("UPDATE `pre_file` SET `block`=2 WHERE `id`=:id LIMIT 1", [':id'=>$id]);
		}
	}
	if(in_array($ext,$type_video)){
		//覆盖上传换的是内容，必须和新上传一样重新过一遍审，否则先传正常视频、事后覆盖成
		//违规内容就能绕过检测
		$video_check = pan_ai_video_enabled($conf);
		if($conf['videoreview']==1 || $video_check){
			$DB->exec("UPDATE `pre_file` SET `block`=2 WHERE `id`=:id LIMIT 1", [':id'=>$id]);
		}
		if($video_check)checkVideo($hash, $ext, $ctx);
	}

	add_replace_log($old, ['name'=>$name, 'type'=>$ext, 'size'=>$size, 'hash'=>$hash], $uid, $ip, $source);
	layout_cache_bump();
	return true;
}

//秒传：内容已经在存储里了，物理文件不用再传，但仍要为这次上传建一条独立记录，
//否则上传者在“我的文件”里看不到，文件只挂在最早那个上传者名下。
//另外已被封禁的内容要继承封禁状态，不然换个人重传一遍就能绕过封禁。
//$storage 传 null 表示这次没有真的传文件（纯秒传），新记录只能跟着老记录指向同一个存储；
//调用方要是刚把内容原样写进了当前存储，就把当前存储传进来，免得在新存储里留下没人引用的对象
function create_file_record_from_existing($existing, $name, $size, $ext, $hide, $pwd, $uid, $ip, $storage = null){
	global $DB;
	if(!lock_file_blobs([$existing['hash']]))return false;
	$current = $DB->getRow("SELECT * FROM pre_file WHERE id=:id AND hash=:hash LIMIT 1", [':id'=>$existing['id'], ':hash'=>$existing['hash']]);
	if(!$current || $current['storage'] !== $existing['storage'])return false;
	$existing = $current;
	//秒传大小必须取已有内容，不能信浏览器声明，否则能少报空间占用。
	$size = (int)$existing['size'];
	if($storage === null)$storage = isset($existing['storage']) ? $existing['storage'] : null;
	$record = create_file_record($name, $existing['hash'], $size, $ext, $hide, $pwd, $uid, $ip, false, $storage);
	if(!$record)return false;
	$block = isset($existing['block']) ? intval($existing['block']) : 0;
	if($block >= 1){
		$DB->exec("UPDATE `pre_file` SET `block`=:block WHERE `id`=:id LIMIT 1", [':block'=>$block, ':id'=>$record['id']]);
		layout_cache_bump();
	}
	return $record;
}

//违规公示留档：文件被封禁时记一份快照，原文件记录被删掉后公示仍然保留
function add_violation_log($file, $source = 'admin', $remark = null, $is_show = 1){
	global $DB;
	if(!is_array($file) || empty($file['id']))return false;
	$data = [
		':file_id' => intval($file['id']),
		':name' => isset($file['name']) ? $file['name'] : '',
		':type' => isset($file['type']) ? $file['type'] : '',
		':size' => isset($file['size']) ? intval($file['size']) : 0,
		':hash' => isset($file['hash']) ? $file['hash'] : '',
		':ip' => isset($file['ip']) ? $file['ip'] : '',
		':uid' => isset($file['uid']) ? intval($file['uid']) : 0,
		':source' => $source,
		':remark' => $remark,
		':is_show' => intval($is_show) == 1 ? 1 : 0,
	];
	//同一个文件重复封禁时只更新原记录，公示页不会出现重复条目
	$exists = $DB->getColumn("SELECT `id` FROM pre_violation WHERE `file_id`=:file_id LIMIT 1", [':file_id'=>$data[':file_id']]);
	if($exists){
		unset($data[':file_id']);
		$data[':id'] = $exists;
		return $DB->exec("UPDATE `pre_violation` SET `name`=:name,`type`=:type,`size`=:size,`hash`=:hash,`ip`=:ip,`uid`=:uid,`source`=:source,`remark`=:remark,`is_show`=:is_show WHERE `id`=:id", $data) !== false;
	}
	return $DB->exec("INSERT INTO `pre_violation` (`file_id`,`name`,`type`,`size`,`hash`,`ip`,`uid`,`source`,`remark`,`is_show`,`addtime`) VALUES (:file_id,:name,:type,:size,:hash,:ip,:uid,:source,:remark,:is_show,NOW())", $data) !== false;
}

//文件解封说明是误判，撤下公示但保留记录，方便后台复查
function revoke_violation_log($file_id){
	global $DB;
	$file_id = intval($file_id);
	if(!$file_id)return false;
	return $DB->exec("UPDATE `pre_violation` SET `is_show`=0 WHERE `file_id`=:file_id", [':file_id'=>$file_id]) !== false;
}

//公示页脱敏：文件名只保留首尾若干字符和扩展名
function violation_mask_name($name){
	$name = (string)$name;
	if($name === '')return '未命名文件';
	$ext = '';
	$pos = strrpos($name, '.');
	if($pos !== false && $pos > 0){
		$ext = substr($name, $pos);
		$name = substr($name, 0, $pos);
	}
	$len = mb_strlen($name, 'UTF-8');
	if($len <= 1){
		$base = '*';
	}elseif($len <= 4){
		$base = mb_substr($name, 0, 1, 'UTF-8').'***';
	}else{
		$base = mb_substr($name, 0, 2, 'UTF-8').'***'.mb_substr($name, -2, 2, 'UTF-8');
	}
	return $base.$ext;
}

//公示页脱敏：IP只保留前两段
function violation_mask_ip($ip){
	$ip = (string)$ip;
	if($ip === '')return '未知';
	if(strpos($ip, ':') !== false){
		$parts = explode(':', $ip);
		return $parts[0].':'.(isset($parts[1]) ? $parts[1] : '').':*:*';
	}
	$parts = explode('.', $ip);
	if(count($parts) == 4)return $parts[0].'.'.$parts[1].'.*.*';
	return '***';
}

//插入一条新的文件记录（每次上传都会生成独立的记录和链接，即使内容与已有文件相同也不会互相覆盖）
//$review 传 false 用于秒传：内容此前已经审核过，审核状态由调用方继承，不必再花一次云端检测的钱和时间
//$storage 传空表示这次内容就写在当前存储里（新上传都是这样）；秒传要传出内容实际所在的存储
function create_file_record($name, $hash, $size, $ext, $hide, $pwd, $uid, $ip, $review = true, $storage = null){
	global $DB, $conf;
	if(!lock_file_blobs([$hash]))return false;
	$token = generate_file_token();
	$storage = ($storage === null || $storage === '') ? $conf['storage'] : $storage;
	//ipkey 是限流用的维度（IPv6 归并到 /64），和展示用的 ip 分开存
	$sds = space_write(intval($uid), client_ip_key($ip), $size, 0, function() use ($DB, $name, $ext, $size, $hash, $storage, $token, $ip, $hide, $pwd, $uid){
		$ok = $DB->exec("INSERT INTO `pre_file` (`name`,`type`,`size`,`hash`,`storage`,`token`,`addtime`,`ip`,`ipkey`,`hide`,`pwd`,`uid`) values (:name,:type,:size,:hash,:storage,:token,NOW(),:ip,:ipkey,:hide,:pwd,:uid)", [':name'=>$name, ':type'=>$ext, ':size'=>$size, ':hash'=>$hash, ':storage'=>$storage, ':token'=>$token, ':ip'=>$ip, ':ipkey'=>client_ip_key($ip), ':hide'=>$hide, ':pwd'=>$pwd, ':uid'=>($uid?$uid:0)]);
		return $ok ? $DB->lastInsertId() : false;
	});
	if(!$sds)return false;
	$id = $sds;
	layout_cache_bump();
	if(!$review)return ['id'=>$id, 'token'=>$token, 'storage'=>$storage];

	$type_image = explode('|',$conf['type_image']);
	$type_video = explode('|',$conf['type_video']);
	$ctx = ['id'=>$id, 'name'=>$name, 'uid'=>($uid?$uid:0), 'ip'=>$ip, 'token'=>$token, 'size'=>$size, 'pwd'=>$pwd, 'storage'=>$storage];
	if($conf['green_check']>0 && in_array($ext,$type_image)){
		$verdict = checkImage($hash, $ext, $ctx);
		if($verdict === 'block'){
			$DB->exec("UPDATE `pre_file` SET `block`=1 WHERE `id`='{$id}' LIMIT 1");
			//机器判定可能误伤，先留档但不公示，等后台在违规公示管理里确认后再放出
			add_violation_log(['id'=>$id, 'name'=>$name, 'type'=>$ext, 'size'=>$size, 'hash'=>$hash, 'ip'=>$ip, 'uid'=>($uid?$uid:0)], 'green', '图片自动检测命中', 0);
		}elseif($verdict === 'review'){
			//分数落在中间档：先按待审处理，前台下不下来，等后台人工看过再放行
			$DB->exec("UPDATE `pre_file` SET `block`=2 WHERE `id`='{$id}' LIMIT 1");
		}
	}
	if(in_array($ext,$type_video)){
		/*
		 * 视频是先挂起再放行：这里只把文件置成 block=2 并把任务提交出去，抽帧打分在
		 * 检测服务里异步跑，跑完由 green_cb.php 的回调或轮询来放行/封禁。
		 * 挂起期间前台下载不了，file.php 会显示「需审核通过后才能在线播放和下载」。
		 */
		$video_check = pan_ai_video_enabled($conf);
		if($conf['videoreview']==1 || $video_check){
			$DB->exec("UPDATE `pre_file` SET `block`=2 WHERE `id`='{$id}' LIMIT 1");
		}
		if($video_check){
			checkVideo($hash, $ext, $ctx);
			//蹭这次上传把积压的任务推一下，没配 crontab 的站点也能转起来
			green_video_poll_tick();
		}
	}
	//上面图片 / 视频审核可能把状态改成封禁或待审，首页统计要按改后的算
	layout_cache_bump();
	return ['id'=>$id, 'token'=>$token, 'storage'=>$storage];
}

function get_file_ext($name){
	$extension=explode('.',$name);
	if (($length = count($extension)) > 1) {
		$ext = strtolower($extension[$length - 1]);
	}
	if(strlen($ext)>6)$ext='';
	return $ext;
}

function file_part_merge($hash, $chunks){
	$tmp_dir = sys_get_temp_dir();
	$savePathTemp = $tmp_dir . '/' . $hash. '.parttmp';
	$tempFilePre = $tmp_dir . '/' . $hash. '.part';
	if(file_exists($savePathTemp)){
		unlink($savePathTemp);
	}
	if(!$out = fopen($savePathTemp, "wb")){
		exit('{"code":-1,"msg":"文件合并失败，临时文件夹无写入权限"}');
	}
	for( $index = 1; $index <= $chunks; $index++ ) {
		$chunk_file = $tempFilePre.$index;
		if (!$fp_in = @fopen($chunk_file,"rb")){
			fclose($out);
			unlink($savePathTemp);
			exit('{"code":-1,"msg":"文件合并失败，第'.$index.'分块读取失败"}');
		}
		while (!feof($fp_in)) {
			fwrite($out, fread($fp_in,1024*200));
		}
		fclose($fp_in);
		unlink($chunk_file);
	}
	fclose($out);
	return $savePathTemp;
}

function get_file_range($size){
	//单范围返回[start, end]；无效/多范围忽略；合法但无可用字节返回null，由输出端响应416。
	$size = max(0, intval($size));
	$header = isset($_SERVER['HTTP_RANGE']) && is_string($_SERVER['HTTP_RANGE']) ? trim($_SERVER['HTTP_RANGE']) : '';
	if(!preg_match('/^bytes=(\d*)-(\d*)$/iD', $header, $match) || ($match[1] === '' && $match[2] === ''))return false;
	if($match[1] === ''){
		//后缀范围：bytes=-2取最后两字节；后缀为0没有可返回的字节。
		$suffix = intval($match[2]);
		if($suffix <= 0 || $size === 0)return null;
		return [max(0, $size - $suffix), $size - 1];
	}
	$start = intval($match[1]);
	$end = $match[2] === '' ? $size - 1 : intval($match[2]);
	//反向范围本身不合法，和暂不支持的多范围一样忽略，按完整文件响应。
	if($match[2] !== '' && $end < $start)return false;
	if($size === 0 || $start >= $size)return null;
	return [$start, min($end, $size - 1)];
}

//$storage 传文件记录里的 storage 字段，换过全站存储之后老文件要回原存储去取；
//$owner_uid 传文件记录里的 uid：限速按上传者算（见 file_download_speed_kbps），后台下载（$is_admin）不限速、不用传
function file_output($hash, $type, $size, $name, $is_view = false, $is_admin = false, $storage = null, $owner_uid = 0, $protected = false){
	global $conf;
	$stor = \lib\StorHelper::get($storage);
	//直链/断点续传这些能力要按这个文件所在的存储来判断，不能按当前存储：
	//旧文件在支持直链的 OSS 上、当前存储换成了不支持的 WebDAV，照样可以走直链
	$storage = ($storage === null || $storage === '') ? $conf['storage'] : $storage;
	$download_speed = $is_admin ? 0 : file_download_speed_kbps($owner_uid);
	//上传者有每月分享流量限额时要计量（DEC-20261022-001），null 表示不计
	$traffic = $is_admin ? null : file_traffic_state($owner_uid);

	@set_time_limit(0);
	$size = intval($size);
	if($is_admin || $protected){
		header("Pragma: no-cache");
		header("Cache-Control: private, no-store, no-cache, must-revalidate");
		$etag = '"'.$hash.'"';
	}else{
		//链接可能通过“替换文件”指向新内容，不能无条件长期缓存，改为用hash做校验的强制revalidate，
		//这样同一个文件重复访问依然能省流量（304），但替换后能立刻拿到新内容
		$etag = '"'.$hash.'"';
		header("ETag: $etag");
		//限速响应不能被 CDN 缓存，否则后续命中 CDN 会绕开 PHP 节流，直接按 CDN 带宽下载。
		//计分享流量的同理：CDN 拿 304 回源确认后直接从自己的缓存出内容，这部分流量就记不上了
		header(($download_speed > 0 || $traffic) ? "Cache-Control: private, no-store, no-cache, must-revalidate" : "Cache-Control: no-cache");
		$client_etag = isset($_SERVER['HTTP_IF_NONE_MATCH']) ? trim($_SERVER['HTTP_IF_NONE_MATCH']) : '';
		if($client_etag !== '' && $client_etag === $etag){
			header("HTTP/1.1 304 Not Modified");
			exit;
		}
	}

	$filename = '"'.$name.'"; filename*=utf-8\'\''.rawurlencode($name);

	//不给浏览器猜类型的机会：猜错一次就是本站域名下的存储型 XSS
	header("X-Content-Type-Options: nosniff");
	//SVG 里可以写 <script>，HTML/XML 同理。这类内容一律不能带 inline 送出去，
	//哪怕后台把 svg 加进了"可预览类型"，也只能当附件下载
	if($is_view && is_scriptable_file_type($type))$is_view = false;

	/*
	 * 「文件下载域名」全站只有一个值，而这几家存储的驱动会拿它去替换直链里的域名。
	 * 站点换过存储之后，旧文件在旧存储、域名却是给新存储绑的，直链拼出来必然是坏的。
	 * 这种组合下旧文件改走网站中转：多耗一点本站带宽，但内容一定对；
	 * 域名留空时各家用自己的默认域名，两边都没问题，不必降级。
	 */
	$domain_mismatch = !\lib\StorageInstances::isReference($storage) && $storage !== $conf['storage']
		&& !empty($conf['downfile_domain'])
		&& \lib\StorHelper::uses_down_domain($storage);

	//流量用完就不再出内容；304 在上面已经返回了，那种不耗流量
	if($traffic && $traffic['left'] <= 0)traffic_exhausted_exit();

	//要计量的一律走中转：直链跳走之后本站拿不到实际传了多少
	if(!$protected && !$traffic && $download_speed <= 0 && \lib\StorHelper::is_direct_down($storage) && $conf['downfile_type'] == 1 && !$domain_mismatch){
		$redirect = $stor->getDownUrl($hash, $name, $is_view ? minetype($type) : null);
		if($redirect){
			//浏览器跟随跳转时按这个头决定带不带来源页：上游按 Referer 防盗链的存储，带着本站地址去取会被拒
			if(\lib\StorHelper::direct_no_referer($storage))header("Referrer-Policy: no-referrer");
			header("Location: ".$redirect);
		}else{
			ob_clean();
			exit('Error:'.$stor->errmsg());
		}
	}else{
		start_download_throttle($download_speed);
		if($traffic)traffic_meter_start($traffic);
		if($is_view){
			header("Content-Type: ".minetype($type));
			header("Content-Disposition: inline; filename={$filename}");
		}else{
			header("Content-Description: File Transfer");
        	header("Content-Type: application/force-download");
        	header("Content-Disposition: attachment; filename={$filename}");
		}

		$range = false;
		if(\lib\StorHelper::is_range($storage)){
			header("Accept-Ranges: bytes");
			//先校验If-Range；旧缓存即使请求了越界范围，也必须返回完整新文件而非416。
			if($is_admin || !isset($_SERVER['HTTP_IF_RANGE']) || trim($_SERVER['HTTP_IF_RANGE']) === $etag){
				$range = get_file_range($size);
			}
			if($range === null){
				http_response_code(416);
				header("Content-Range: bytes */{$size}");
				header("Content-Length: 0");
				return;
			}
		}

		if($range){
			header("HTTP/1.1 206 Partial Content");
			header("Content-Length: ".($range[1] - $range[0] + 1));
			header("Content-Range: bytes {$range[0]}-{$range[1]}/{$size}");
			$stor->downfile($hash, $range);
		}else{
			header("Content-Length: {$size}");
			$stor->downfile($hash, $storage=='local'?[0, $size-1]:false);
		}
	}
}

/*
 * ================= 用户头像 =================
 * pre_user.faceimg 原来只放快捷登录带回来的第三方头像地址。用户自己上传的头像也记在这一列，
 * 值是站内相对路径 assets/avatar/{uid}_{16 位随机串}.{jpg|png|gif|webp}，靠这个形状区分两种来源，
 * 所以不用加字段、不用升级数据库。
 *
 * 文件名完全由服务端生成，扩展名只会是这四种图片。assets/avatar/ 是运行时目录：
 * 不进版本库、不进更新包，在线更新也不碰它。每个用户只留一个文件，换头像时删掉旧的。
 */
function user_avatar_is_custom($faceimg){
	return is_string($faceimg) && preg_match('#^assets/avatar/\d+_[a-f0-9]{16}\.(?:jpg|png|gif|webp)$#', $faceimg) === 1;
}

/**
 * 头像的可用地址，没有头像返回空串。
 * $base 是当前页面到站点根目录的相对前缀，后台页面传 '../'。
 */
function user_avatar_url($row, $base = './'){
	$face = is_array($row) ? (isset($row['faceimg']) ? (string)$row['faceimg'] : '') : (string)$row;
	if($face === '')return '';
	if(user_avatar_is_custom($face))return $base.$face;
	//第三方头像只认 http(s) 地址
	return preg_match('#^(?:https?:)?//#i', $face) ? $face : '';
}

/**
 * 头像的 <img>，没有头像返回空串。它是盖在首字 / 图标上面的：加载失败（文件丢了、第三方头像失效）
 * 就把自己去掉，露出下面的字，所以调用方要先输出首字或图标。
 */
function user_avatar_img($row, $base = './'){
	$url = user_avatar_url($row, $base);
	if($url === '')return '';
	return '<img class="user-face" src="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'" alt="" onerror="this.parentNode.removeChild(this)">';
}

//头像目录的绝对路径（带结尾斜杠），建不出来或不可写返回空串
function user_avatar_dir(){
	$dir = ROOT.'assets/avatar/';
	if(!is_dir($dir)){
		if(!@mkdir($dir, 0755, true) && !is_dir($dir))return '';
	}
	//放个空首页，免得服务器开了目录浏览时能把所有人的头像列出来
	if(!is_file($dir.'index.html'))@file_put_contents($dir.'index.html', '');
	return is_writable($dir) ? $dir : '';
}

//删掉自定义头像的文件。只认 user_avatar_is_custom() 那个形状，第三方地址和别的路径一律不碰
function user_avatar_delete_file($faceimg){
	if(!user_avatar_is_custom($faceimg))return;
	$file = ROOT.$faceimg;
	if(is_file($file))@unlink($file);
}

/**
 * 用 GD 把图片居中裁成正方形、缩到 256×256，重新编码成 JPEG，返回图片内容。
 * 重新编码之后，图片文件里夹带的任何额外数据都不会留下。
 * 返回 null = 这台服务器处理不了（没装 GD，或 GD 不支持这种格式）；false = 图片本身读不出来。
 */
function user_avatar_gd_square($file, $type){
	$loaders = [IMAGETYPE_JPEG=>'imagecreatefromjpeg', IMAGETYPE_PNG=>'imagecreatefrompng', IMAGETYPE_GIF=>'imagecreatefromgif', IMAGETYPE_WEBP=>'imagecreatefromwebp'];
	if(!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg'))return null;
	if(!isset($loaders[$type]) || !function_exists($loaders[$type]))return null;
	$src = @call_user_func($loaders[$type], $file);
	if(!$src)return false;
	$w = imagesx($src);
	$h = imagesy($src);
	$side = min($w, $h);
	$size = 256;
	$dst = imagecreatetruecolor($size, $size);
	if(!$dst)return false;
	//透明的地方垫白底：JPEG 没有透明，不垫会变成黑的
	imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
	imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $size, $size, $side, $side);
	ob_start();
	$ok = imagejpeg($dst, null, 90);
	$data = ob_get_clean();
	return ($ok && is_string($data) && $data !== '') ? $data : false;
}

/**
 * 保存用户上传的头像，$file 是上传的临时文件。
 * 成功返回新的 faceimg 值（站内相对路径），失败返回 false，原因写在 $err。
 */
function user_avatar_save($uid, $file, &$err = null){
	global $DB;
	$err = '';
	$uid = intval($uid);
	if($uid <= 0 || !is_string($file) || $file === '' || !is_file($file)){
		$err = '没有收到图片';
		return false;
	}
	$bytes = filesize($file);
	if($bytes <= 0){
		$err = '图片是空的';
		return false;
	}
	if($bytes > 5 * 1024 * 1024){
		$err = '图片不能超过 5MB';
		return false;
	}
	//按文件内容认类型，不看用户给的文件名和 Content-Type
	$exts = [IMAGETYPE_JPEG=>'jpg', IMAGETYPE_PNG=>'png', IMAGETYPE_GIF=>'gif', IMAGETYPE_WEBP=>'webp'];
	$info = @getimagesize($file);
	if(!$info || !isset($exts[$info[2]]) || $info[0] < 1 || $info[1] < 1){
		$err = '只支持 JPG、PNG、GIF、WebP 图片';
		return false;
	}
	//解码前先卡尺寸：GD 解码是按像素数吃内存的，一张几千万像素的图能直接把内存限制撑爆
	if($info[0] > 4096 || $info[1] > 4096 || $info[0] * $info[1] > 12000000){
		$err = '图片尺寸太大，请缩小后再上传';
		return false;
	}
	if(user_avatar_dir() === ''){
		$err = '头像目录不可写，请联系管理员检查 assets/avatar/ 的权限';
		return false;
	}

	$data = user_avatar_gd_square($file, $info[2]);
	if($data === false){
		$err = '图片读取失败，可能已损坏，换一张试试';
		return false;
	}
	if($data !== null){
		$ext = 'jpg';
	}else{
		//服务器处理不了图片（没装 GD）：只收小图，原样保存。浏览器端已经裁成 256×256 了，正常都能过
		if($bytes > 1024 * 1024 || $info[0] > 2048 || $info[1] > 2048){
			$err = '图片太大，请裁剪到 2048 像素、1MB 以内再上传';
			return false;
		}
		$ext = $exts[$info[2]];
		$data = file_get_contents($file);
		if(!is_string($data) || $data === ''){
			$err = '图片读取失败，请重试';
			return false;
		}
	}

	$rel = 'assets/avatar/'.$uid.'_'.bin2hex(random_bytes(8)).'.'.$ext;
	if(file_put_contents(ROOT.$rel, $data, LOCK_EX) === false){
		$err = '头像保存失败，请联系管理员检查 assets/avatar/ 的权限';
		return false;
	}
	$old = $DB->getColumn("SELECT faceimg FROM pre_user WHERE uid=:uid LIMIT 1", [':uid'=>$uid]);
	if($DB->exec("UPDATE pre_user SET faceimg=:face WHERE uid=:uid", [':face'=>$rel, ':uid'=>$uid]) === false){
		@unlink(ROOT.$rel);
		$err = '保存失败['.$DB->error().']';
		return false;
	}
	user_avatar_delete_file($old);
	return $rel;
}

/**
 * 去掉自定义头像（文件一起删）。第三方头像不动：那不是用户传的，也没有文件可删。
 */
function user_avatar_reset($uid){
	global $DB;
	$uid = intval($uid);
	$old = $DB->getColumn("SELECT faceimg FROM pre_user WHERE uid=:uid LIMIT 1", [':uid'=>$uid]);
	if(!user_avatar_is_custom($old))return true;
	if($DB->exec("UPDATE pre_user SET faceimg='' WHERE uid=:uid", [':uid'=>$uid]) === false)return false;
	user_avatar_delete_file($old);
	return true;
}

/*
 * ================= 网站图标 =================
 * 浏览器标签上的图标原来只有站点根目录那个 favicon.ico：它是程序自带的文件，
 * 覆盖上传更新包、后台在线更新都会把它盖回默认图标，站长换上去的图标更新一次丢一次。
 *
 * 现在站长在后台「网站信息设置」上传的图标存到 assets/siteicon/icon_{16 位随机串}.{ico|png|jpg|gif|webp}，
 * 路径记在 pre_config.site_icon。assets/siteicon/ 和头像目录一样是运行时目录：
 * 不进版本库、不进更新包，在线更新也不碰它。各页面 <head> 里用 site_icon_tags() 输出它。
 *
 * 只靠 <link> 还不够：直接打开一张图片、一段视频的直链时没有 HTML，浏览器只会去要根目录的
 * /favicon.ico（静态的 404.html 也是）。所以上传时同时把图标写一份到根目录 favicon.ico；
 * 那一份之后被更新包盖掉也没关系，管理员下次打开后台时 site_icon_sync_root() 会照着存档重写。
 */
function site_icon_is_custom($v){
	return is_string($v) && preg_match('#^assets/siteicon/icon_[a-f0-9]{16}\.(?:ico|png|jpg|gif|webp)$#', $v) === 1;
}

//站长上传的图标（站内相对路径）；没上传过、或者文件已经不在了返回空串
function site_icon_custom(){
	global $conf;
	if(!defined('ROOT'))return '';
	$v = isset($conf['site_icon']) ? (string)$conf['site_icon'] : '';
	return (site_icon_is_custom($v) && is_file(ROOT.$v)) ? $v : '';
}

/**
 * 图标地址。$base 是当前页面到站点根目录的前缀，后台页面传 '../'。
 * 上传的图标文件名里带随机串，换了图标地址就变，不用再拼版本号让浏览器丢缓存。
 */
function site_icon_url($base = './'){
	$icon = site_icon_custom();
	return $base.($icon !== '' ? $icon : 'favicon.ico');
}

//放在 <head> 里的那段 <link>。没上传过图标时指向程序自带的 favicon.ico
function site_icon_tags($base = './'){
	$icon = site_icon_custom();
	$href = htmlspecialchars($base.($icon !== '' ? $icon : 'favicon.ico'), ENT_QUOTES, 'UTF-8');
	$html = '<link rel="icon" href="'.$href.'">';
	//添加到手机主屏幕时用的图标，系统只认 PNG / JPG
	if(preg_match('/\.(?:png|jpg)$/', $icon))$html .= '<link rel="apple-touch-icon" href="'.$href.'">';
	return $html."\n";
}

//图标目录的绝对路径（带结尾斜杠），建不出来或不可写返回空串
function site_icon_dir(){
	$dir = ROOT.'assets/siteicon/';
	if(!is_dir($dir)){
		if(!@mkdir($dir, 0755, true) && !is_dir($dir))return '';
	}
	//放个空首页，免得服务器开了目录浏览时把目录内容列出来
	if(!is_file($dir.'index.html'))@file_put_contents($dir.'index.html', '');
	return is_writable($dir) ? $dir : '';
}

//删掉上传的图标文件。只认 site_icon_is_custom() 那个形状，别的路径一律不碰
function site_icon_delete_file($v){
	if(!site_icon_is_custom($v))return;
	if(is_file(ROOT.$v))@unlink(ROOT.$v);
}

/**
 * 按文件内容认图标类型，返回 [扩展名, 宽, 高]，认不出来返回 false。不看用户给的文件名和 Content-Type。
 * ICO 自己看文件头：getimagesize 要 PHP 7.3 才认得它。
 */
function site_icon_probe($file){
	$head = (string)@file_get_contents($file, false, null, 0, 22);
	if(strlen($head) === 22 && substr($head, 0, 4) === "\x00\x00\x01\x00"){
		$num = unpack('v', substr($head, 4, 2));
		$ent = unpack('Cw/Ch/Ccolors/Creserved/vplanes/vbpp/Vsize/Voffset', substr($head, 6, 16));
		//目录里第一张图要完整落在文件里面，否则不是正经的 ICO
		if($num[1] < 1 || $num[1] > 64 || $ent['size'] < 1 || $ent['offset'] < 6 + 16 * $num[1] || $ent['offset'] + $ent['size'] > filesize($file))return false;
		//宽高各占一个字节，0 表示 256
		return ['ico', $ent['w'] ? $ent['w'] : 256, $ent['h'] ? $ent['h'] : 256];
	}
	$exts = [IMAGETYPE_JPEG=>'jpg', IMAGETYPE_PNG=>'png', IMAGETYPE_GIF=>'gif', IMAGETYPE_WEBP=>'webp'];
	$info = @getimagesize($file);
	if(!$info || !isset($exts[$info[2]]) || $info[0] < 1 || $info[1] < 1)return false;
	return [$exts[$info[2]], $info[0], $info[1]];
}

/**
 * 要写到根目录 favicon.ico 的内容，读不出来返回 false。那个地址的扩展名是固定的，所以尽量给它真正的 ICO：
 * 本来就是 ICO 的原样用；PNG（边长不超过 256）外面包一层 ICO 文件头——ICO 里本来就允许直接放 PNG；
 * 其余的原样写进去，浏览器是按内容认图的，照样能显示。
 */
function site_icon_root_data($icon){
	$data = @file_get_contents(ROOT.$icon);
	if(!is_string($data) || $data === '')return false;
	if(substr($icon, -4) !== '.png')return $data;
	$info = @getimagesize(ROOT.$icon);
	if(!$info || $info[0] > 256 || $info[1] > 256)return $data;
	//6 字节文件头 + 16 字节的一条目录，后面紧跟图片；宽高 256 按规定写 0
	return pack('vvv', 0, 1, 1).pack('CCCCvvVV', $info[0] & 255, $info[1] & 255, 0, 0, 1, 32, strlen($data), 22).$data;
}

/**
 * 让根目录的 favicon.ico 和站长上传的图标保持一致，返回现在是否一致。没上传过图标时什么都不做。
 * 上传图标时调一次；之后覆盖上传更新包会把根目录那份盖回默认图标，所以后台每次打开页面
 * 也调一次（admin/head.php），不一致就重写。图标只有几 KB，比对一次的开销可以忽略。
 */
function site_icon_sync_root(){
	$icon = site_icon_custom();
	if($icon === '')return true;
	$data = site_icon_root_data($icon);
	if($data === false)return false;
	$file = ROOT.'favicon.ico';
	if(is_file($file) && filesize($file) === strlen($data) && md5_file($file) === md5($data))return true;
	return @file_put_contents($file, $data, LOCK_EX) !== false;
}

/**
 * 保存站长上传的图标，$file 是上传的临时文件。
 * 成功返回新的图标路径（站内相对路径），失败返回 false，原因写在 $err。
 * 图片不在服务端重新编码：后台页面已经把它缩成 256×256 的 PNG 了，GD 也写不了 ICO，
 * 重新编码还会丢掉 ICO 里的多个尺寸。上传的人是管理员，这里把住类型、大小和文件名就够了。
 */
function site_icon_save($file, &$err = null){
	global $DB, $conf;
	$err = '';
	if(!is_string($file) || $file === '' || !is_file($file)){
		$err = '没有收到图片';
		return false;
	}
	$bytes = filesize($file);
	if($bytes <= 0){
		$err = '图片是空的';
		return false;
	}
	if($bytes > 1024 * 1024){
		$err = '图标不能超过 1MB';
		return false;
	}
	$probe = site_icon_probe($file);
	if(!$probe){
		$err = '只支持 ICO、PNG、JPG、GIF、WebP 图片';
		return false;
	}
	if($probe[1] > 1024 || $probe[2] > 1024){
		$err = '图标尺寸太大，请缩小到 1024 像素以内再上传';
		return false;
	}
	if(site_icon_dir() === ''){
		$err = '图标目录不可写，请检查 assets/siteicon/ 的权限';
		return false;
	}
	$data = file_get_contents($file);
	if(!is_string($data) || $data === ''){
		$err = '图片读取失败，请重试';
		return false;
	}

	$rel = 'assets/siteicon/icon_'.bin2hex(random_bytes(8)).'.'.$probe[0];
	if(file_put_contents(ROOT.$rel, $data, LOCK_EX) === false){
		$err = '图标保存失败，请检查 assets/siteicon/ 的权限';
		return false;
	}
	$old = isset($conf['site_icon']) ? (string)$conf['site_icon'] : '';
	if(saveSetting('site_icon', $rel) === false){
		@unlink(ROOT.$rel);
		$err = '保存失败['.$DB->error().']';
		return false;
	}
	$conf['site_icon'] = $rel;
	site_icon_delete_file($old);
	site_icon_sync_root();
	return $rel;
}

/**
 * 恢复默认图标：去掉站长上传的那张（文件一起删），根目录的 favicon.ico 用程序自带的默认图标还原。
 */
function site_icon_reset(){
	global $conf;
	$old = isset($conf['site_icon']) ? (string)$conf['site_icon'] : '';
	if($old === '')return true;
	if(saveSetting('site_icon', '') === false)return false;
	$conf['site_icon'] = '';
	site_icon_delete_file($old);
	//assets/img/favicon.ico 是默认图标的副本，留着就是给这里还原用的：根目录那份已经被上传的图标盖掉了
	$default = ROOT.'assets/img/favicon.ico';
	if(is_file($default))@copy($default, ROOT.'favicon.ico');
	return true;
}
