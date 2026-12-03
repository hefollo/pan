<?php
include("./includes/common.php");

if(!$conf['userlogin']){
    @header('Content-Type: text/html; charset=UTF-8');
	exit("<script language='javascript'>alert('未开启登录');window.location.href='./';</script>");
}
/*
 * 绑定快捷登录用的是同一套 oauth 流程，而 lib\Oauth 把回调地址写死成了 login.php，
 * 所以已登录的用户也必须能走到下面的 connect 和回调两个分支，否则会被"您已登录"挡回首页。
 * 只放行这两步：请求跳转地址时要显式带 bind=1，回调时要有前一步种下的会话标记。
 */
$is_bind_flow = false;
if($islogin2 == 1){
	if(isset($_GET['act']) && $_GET['act'] == 'connect' && isset($_POST['bind']) && $_POST['bind'] == '1'){
		$is_bind_flow = true;
	}elseif(isset($_GET['code']) && isset($_GET['type']) && isset($_GET['state']) && !empty($_SESSION['oauth_bind'])){
		$is_bind_flow = true;
	}
}

if(isset($_GET['logout'])){
	if(!checkRefererHost())exit();
	unset($_SESSION['user_block']);
	set_auth_cookie("user_token", "", time() - 1, '/');
	@header('Content-Type: text/html; charset=UTF-8');
	exit("<script language='javascript'>alert('您已成功注销本次登录！');window.location.href='./login.php';</script>");
}elseif($islogin2==1 && !$is_bind_flow){
	@header('Content-Type: text/html; charset=UTF-8');
	exit("<script language='javascript'>alert('您已登录！');window.location.href='./';</script>");
}elseif(isset($_GET['act']) && $_GET['act']=='connect'){
    @header('Content-Type: application/json; charset=UTF-8');
    $type = isset($_POST['type'])?$_POST['type']:exit('{"code":-1,"msg":"no type"}');
    if(!$conf['login_apiurl'] || !$conf['login_appid'] || !$conf['login_appkey'])exit('{"code":-1,"msg":"未配置好快捷登录接口信息"}');
    //绑定标记只在这一步种下，回调用完立刻清掉，避免它一直留在会话里
    //把之后某次正常的快捷登录也变成绑定
    if($is_bind_flow){
        $_SESSION['oauth_bind'] = 1;
    }else{
        unset($_SESSION['oauth_bind']);
    }
    //接口连不通时每次点击都要等一次超时，还会占住 PHP 进程；失败后 60 秒内直接返回错误，不再去连
    $oauth_fail_file = sys_get_temp_dir().'/pan_oauthfail_'.substr(md5(SYS_KEY.'|oauthconnect'), 0, 16);
    if(is_file($oauth_fail_file) && filemtime($oauth_fail_file) + 60 > time()){
        exit(json_encode(['code'=>-1, 'msg'=>'快捷登录接口暂时无法访问，请稍后再试']));
    }
    $Oauth = new \lib\Oauth($conf['login_apiurl'], $conf['login_appid'], $conf['login_appkey']);
    $res = $Oauth->login($type);
    if(isset($res['code']) && $res['code']==0){
        @unlink($oauth_fail_file);
        $result = ['code'=>0, 'url'=>$res['url']];
    }elseif(isset($res['code'])){
        $result = ['code'=>-1, 'msg'=>$res['msg']];
    }else{
        //请求没拿到任何结果：接口地址不对、对方挂了或者超时
        @touch($oauth_fail_file);
        $result = ['code'=>-1, 'msg'=>'快捷登录接口连接失败或超时，请检查后台“用户登录设置”里的接口地址'];
    }
    exit(json_encode($result));
}elseif(isset($_GET['act']) && $_GET['act'] === 'captcha'){
	//换一题：不校验令牌，因为它不做任何有代价的事，只是重新出题
	@header('Content-Type: application/json; charset=UTF-8');
	if(!checkRefererHost())exit('{"code":-1,"msg":"来源校验失败"}');
	exit(json_encode(['code'=>0, 'question'=>make_captcha()], JSON_UNESCAPED_UNICODE));

}elseif(isset($_GET['act']) && in_array($_GET['act'], ['sendcode', 'register', 'maillogin', 'sendresetcode', 'resetpwd'], true)){
	@header('Content-Type: application/json; charset=UTF-8');
	if(!checkRefererHost())exit('{"code":-1,"msg":"来源校验失败"}');
	$act = $_GET['act'];
	/*
	 * 会话令牌：必须先正常打开登录页拿到令牌，才能调这三个接口。
	 * Referer 谁都能伪造，令牌绑在会话上，抓包工具直接重放单个请求会被挡在这里。
	 */
	$token = isset($_POST['token']) ? (string)$_POST['token'] : '';
	if(empty($_SESSION['mail_token']) || !hash_equals($_SESSION['mail_token'], $token)){
		exit('{"code":-1,"msg":"页面已失效，请刷新登录页后重试"}');
	}
	$email = normalize_email(isset($_POST['email']) ? $_POST['email'] : '');
	if(!filter_var($email, FILTER_VALIDATE_EMAIL))exit('{"code":-1,"msg":"邮箱格式不正确"}');

	if($act === 'sendcode'){
		//这一支只管注册；找回密码在下面的 sendresetcode 里，两边共用同一组会话配额
		if(!is_mail_reg_open())exit('{"code":-1,"msg":"站点未开启邮箱注册"}');
		/*
		 * 会话级频率：令牌逼着调用方维持会话，这两道限制才真正拦得住。
		 * 间隔那道顺便也管住了下面"这个邮箱注册过没有"的查询——它不消耗发信配额，
		 * 不限速的话可以拿来无成本地枚举站里有哪些邮箱。
		 */
		if(isset($_SESSION['sendcode_time']) && $_SESSION['sendcode_time'] + 60 > time()){
			$wait = $_SESSION['sendcode_time'] + 60 - time();
			exit(json_encode(['code'=>-1, 'msg'=>'操作太频繁了，请 '.$wait.' 秒后再试']));
		}
		$today = date('Y-m-d');
		if(!isset($_SESSION['sendcode_day']) || $_SESSION['sendcode_day'] !== $today){
			$_SESSION['sendcode_day'] = $today;
			$_SESSION['sendcode_num'] = 0;
		}
		if(intval($_SESSION['sendcode_num']) >= 5){
			exit('{"code":-1,"msg":"今天获取验证码的次数已用完，请明天再试"}');
		}
		/*
		 * 算术题放在发信之前、也放在会话计数之后：
		 * 答错不消耗发信配额，但要占掉一次会话间隔，脚本没法零成本地一直试。
		 */
		if(is_captcha_open()){
			$err = check_captcha(isset($_POST['captcha']) ? $_POST['captcha'] : '');
			if($err !== ''){
				exit(json_encode(['code'=>-1, 'msg'=>$err, 'question'=>make_captcha()], JSON_UNESCAPED_UNICODE));
			}
		}
		$_SESSION['sendcode_time'] = time();
		$_SESSION['sendcode_num'] = intval($_SESSION['sendcode_num']) + 1;
		if(mail_domain_denied($email))exit('{"code":-1,"msg":"该邮箱域名不被支持，请换一个邮箱"}');
		//主身份和绑定表都要查：邮箱也可能是某个快捷登录账号后来绑上去的，
		//只查 pre_user 会让同一个邮箱落到两个账号上，被绑的那个就再也用邮箱登不进来了
		if(identity_owner_uid('mail', $email)){
			exit(json_encode(['code'=>-1, 'msg'=>'该邮箱已经注册过了，请直接登录']));
		}
		$res = send_mail_code($email, 'register');
		//每次都换一个令牌：抓到的旧令牌用不了第二次
		$_SESSION['mail_token'] = md5(uniqid('', true).mt_rand());
		exit(json_encode([
			'code' => $res['code'],
			'msg' => $res['msg'],
			'token' => $_SESSION['mail_token'],
			'question' => is_captcha_open() ? make_captcha() : '',
		], JSON_UNESCAPED_UNICODE));
	}


	/*
	 * 找回密码：发验证码。
	 *
	 * 口径是「不泄露这个邮箱在不在站里」（DEC-20260919-003 方案 A1）：不管账号存不存在，
	 * 都消耗同一份会话配额、返回同一句话，只有真存在的账号才会收到信。
	 * 未登录状态下能改密码的入口只有这一个，下面每一道限制都不能省。
	 */
	if($act === 'sendresetcode'){
		if(!is_mail_reset_open())exit('{"code":-1,"msg":"站点暂时无法使用找回密码"}');
		/*
		 * 会话级频率：和注册**共用**同一组计数键。各记各的话，同一个会话在注册接口刷 5 次、
		 * 再来这边刷 5 次，等于把每天的配额翻倍。
		 */
		if(isset($_SESSION['sendcode_time']) && $_SESSION['sendcode_time'] + 60 > time()){
			$wait = $_SESSION['sendcode_time'] + 60 - time();
			exit(json_encode(['code'=>-1, 'msg'=>'操作太频繁了，请 '.$wait.' 秒后再试']));
		}
		$today = date('Y-m-d');
		if(!isset($_SESSION['sendcode_day']) || $_SESSION['sendcode_day'] !== $today){
			$_SESSION['sendcode_day'] = $today;
			$_SESSION['sendcode_num'] = 0;
		}
		if(intval($_SESSION['sendcode_num']) >= 5){
			exit('{"code":-1,"msg":"今天获取验证码的次数已用完，请明天再试"}');
		}
		if(is_captcha_open()){
			$err = check_captcha(isset($_POST['captcha']) ? $_POST['captcha'] : '');
			if($err !== ''){
				exit(json_encode(['code'=>-1, 'msg'=>$err, 'question'=>make_captcha()], JSON_UNESCAPED_UNICODE));
			}
		}
		//配额在查账号之前就扣掉：存在和不存在两条路消耗一样，免得靠"哪次没扣配额"反推
		$_SESSION['sendcode_time'] = time();
		$_SESSION['sendcode_num'] = intval($_SESSION['sendcode_num']) + 1;
		//找回密码保留原黑名单限制，但不受新注册白名单影响。
		if(mail_domain_denied($email, false))exit('{"code":-1,"msg":"该邮箱域名不被支持，请换一个邮箱"}');

		$_SESSION['mail_token'] = md5(uniqid('', true).mt_rand());
		$sent_msg = '如果该邮箱已注册，验证码已经发出，请查收（也看一下垃圾箱）。';
		$row = find_user_by_identity('mail', $email);
		/*
		 * 没这个账号、或者账号根本没设过密码（纯 QQ/微信登录）时：什么都不做，
		 * 但要返回和成功完全一样的那句话。
		 */
		if(!$row || $row['password'] === ''){
			exit(json_encode([
				'code' => 0,
				'msg' => $sent_msg,
				'token' => $_SESSION['mail_token'],
				'question' => is_captcha_open() ? make_captcha() : '',
			], JSON_UNESCAPED_UNICODE));
		}
		$res = send_mail_code($email, 'reset', $row['uid']);
		/*
		 * 发信本身失败或撞上站点级限额时，照实回报。
		 * 这一处严格说会泄露"账号存在"，但要触发它，攻击者得先把某个邮箱的发信额度打满，
		 * 而上面的会话配额每天只有 5 次，根本够不到；换来的是正常用户能看懂为什么没收到信。
		 */
		exit(json_encode([
			'code' => $res['code'],
			'msg' => $res['code'] === 0 ? $sent_msg : $res['msg'],
			'token' => $_SESSION['mail_token'],
			'question' => is_captcha_open() ? make_captcha() : '',
		], JSON_UNESCAPED_UNICODE));
	}

	/*
	 * 找回密码：校验验证码并改密码。
	 * 改完不自动登录（DEC-20260919-003 方案 B2），让用户拿新密码真登一次，自己确认改对了。
	 */
	if($act === 'resetpwd'){
		if(!is_mail_reset_open())exit('{"code":-1,"msg":"站点暂时无法使用找回密码"}');
		$pwd = isset($_POST['password']) ? (string)$_POST['password'] : '';
		$err = check_password_rule($pwd);
		if($err !== '')exit(json_encode(['code'=>-1, 'msg'=>$err], JSON_UNESCAPED_UNICODE));

		/*
		 * 先只校验、不作废：下面还有「账号还在不在」「新密码是不是和当前的一样」两道，
		 * 那两道失败时这张码必须还能用——否则用户换个密码重新提交，就会撞上
		 * 「请先获取验证码」，因为码在上一次失败里已经被吃掉了。
		 */
		$check = verify_mail_code($email, isset($_POST['code']) ? $_POST['code'] : '', 'reset', false);
		if($check['code'] != 0)exit(json_encode(['code'=>-1, 'msg'=>$check['msg']], JSON_UNESCAPED_UNICODE));

		//验证码是几分钟前发的，这中间账号可能被删、被改，落库前重新查一次
		$row = find_user_by_identity('mail', $email);
		if(!$row || $row['password'] === ''){
			exit('{"code":-1,"msg":"该邮箱当前无法重置密码，请联系站长"}');
		}
		if(password_verify($pwd, $row['password'])){
			exit('{"code":-1,"msg":"新密码不能和当前密码相同"}');
		}
		$hash = password_hash($pwd, PASSWORD_DEFAULT);
		if(!$DB->exec("UPDATE pre_user SET password=:p WHERE uid=:uid", [':p'=>$hash, ':uid'=>intval($row['uid'])])){
			exit('{"code":-1,"msg":"保存失败，请稍后重试"}');
		}
		/*
		 * 把登录失败锁解掉。来找回密码的人十有八九就是先密码试错被锁了 15 分钟才来的
		 * （见下面 maillogin 那支的 pan_loginfail 文件），不清掉的话他刚改完还是登不进去，
		 * 只会以为"重置根本没生效"。
		 */
		//密码已经落库，这时候才把验证码作废
		if(isset($check['row']['id']))consume_mail_code($check['row']['id']);
		@unlink(sys_get_temp_dir().'/pan_loginfail_'.substr(md5(SYS_KEY.'|'.$email), 0, 24));
		/*
		 * 不在这里签发登录态：user_session_hash() 把密码哈希算了进去，密码一改，
		 * 所有设备上的旧 cookie 立刻失效——这正是找回密码该有的效果，本机也不例外。
		 */
		exit('{"code":0,"msg":"密码已重置，请用新密码登录"}');
	}

	if($act === 'register'){
		if(!is_mail_reg_open())exit('{"code":-1,"msg":"站点未开启邮箱注册"}');
		if(mail_domain_denied($email))exit('{"code":-1,"msg":"该邮箱域名不被支持，请换一个邮箱"}');
		$pwd = isset($_POST['password']) ? (string)$_POST['password'] : '';
		$err = check_password_rule($pwd);
		if($err !== '')exit(json_encode(['code'=>-1, 'msg'=>$err]));

		$check = verify_mail_code($email, isset($_POST['code']) ? $_POST['code'] : '', 'register');
		if($check['code'] != 0)exit(json_encode(['code'=>-1, 'msg'=>$check['msg']], JSON_UNESCAPED_UNICODE));

		//验证码过了再查一次重复：中间可能已经有人用同一个邮箱注册了
		//主身份和绑定表都要查：邮箱也可能是某个快捷登录账号后来绑上去的，
		//只查 pre_user 会让同一个邮箱落到两个账号上，被绑的那个就再也用邮箱登不进来了
		if(identity_owner_uid('mail', $email)){
			exit(json_encode(['code'=>-1, 'msg'=>'该邮箱已经注册过了，请直接登录']));
		}

		$nickname = trim(htmlspecialchars(isset($_POST['nickname']) ? $_POST['nickname'] : '', ENT_QUOTES, 'UTF-8'));
		if($nickname === '')$nickname = substr($email, 0, strpos($email, '@'));
		if(mb_strlen($nickname, 'UTF-8') > 20)$nickname = mb_substr($nickname, 0, 20, 'UTF-8');

		$hash = password_hash($pwd, PASSWORD_DEFAULT);
		if(!$DB->insert('user', [
			'type' => 'mail',
			'openid' => $email,
			'password' => $hash,
			'nickname' => $nickname,
			'faceimg' => '',
			'enable' => 1,
			'regip' => $clientip,
			'loginip' => $clientip,
			'addtime' => 'NOW()',
			'lasttime' => 'NOW()',
		])){
			//唯一索引挡住并发重复注册时也会走到这里
			exit(json_encode(['code'=>-1, 'msg'=>'注册失败，该邮箱可能已被注册']));
		}
		$uid = $DB->lastInsertId();
		user_login_session($uid, ['type'=>'mail', 'openid'=>$email, 'password'=>$hash]);
		exit('{"code":0,"msg":"注册成功"}');
	}

	//act=maillogin
	if(empty($conf['userlogin']))exit('{"code":-1,"msg":"未开启登录"}');
	$pwd = isset($_POST['password']) ? (string)$_POST['password'] : '';
	//同一个邮箱连续输错就锁一会儿，防止拿字典硬撞。记在临时文件里，
	//清 cookie 换 session 也绕不开（快捷登录接口的失败冷却也是这么做的）
	$lock_file = sys_get_temp_dir().'/pan_loginfail_'.substr(md5(SYS_KEY.'|'.$email), 0, 24);
	$fail = @json_decode(@file_get_contents($lock_file), true);
	if(is_array($fail) && intval($fail['count']) >= 5 && intval($fail['time']) + 900 > time()){
		$wait = ceil((intval($fail['time']) + 900 - time()) / 60);
		exit(json_encode(['code'=>-1, 'msg'=>'密码错误次数过多，请 '.$wait.' 分钟后再试']));
	}

	//主身份是邮箱的、以及快捷登录账号后来绑上邮箱的，都要能用这个邮箱登进来
	$row = find_user_by_identity('mail', $email);
	if(!$row || empty($row['password']) || !password_verify($pwd, $row['password'])){
		$count = (is_array($fail) && intval($fail['time']) + 900 > time()) ? intval($fail['count']) + 1 : 1;
		@file_put_contents($lock_file, json_encode(['count'=>$count, 'time'=>time()]));
		//不区分"邮箱不存在"和"密码错误"，避免被用来枚举站点里有哪些邮箱
		exit('{"code":-1,"msg":"邮箱或密码不正确"}');
	}
	if(intval($row['enable']) === 0){
		$_SESSION['user_block'] = true;
		//邮箱登录走 AJAX，只能给一句话，但也要说清是被停用而不是密码不对，以及上哪去解决
		exit(json_encode(['code'=>-1, 'msg'=>'该账号（UID '.intval($row['uid']).'）已被管理员停用，无法登录。如认为是误判，请联系站点管理员申诉并提供该 UID。'], JSON_UNESCAPED_UNICODE));
	}
	@unlink($lock_file);
	$DB->update('user', ['loginip'=>$clientip, 'lasttime'=>'NOW()'], ['uid'=>$row['uid']]);
	user_login_session($row['uid'], $row);
	exit('{"code":0,"msg":"登录成功"}');

}elseif($_GET['code'] && $_GET['type'] && $_GET['state']){
	if($_GET['state'] != $_SESSION['Oauth_state']){
		sysmsg("<h2>The state does not match. You may be a victim of CSRF.</h2>");
	}
	$type = $_GET['type'];
    $typename = $type=='wx'?'微信':'QQ';
	$Oauth = new \lib\Oauth($conf['login_apiurl'], $conf['login_appid'], $conf['login_appkey']);
	$arr = $Oauth->callback();
	if(isset($arr['code']) && $arr['code']==0){
		$openid=$arr['social_uid'];
		$access_token=$arr['access_token'];
		$nickname=trim($arr['nickname']);
        if(empty($nickname) || $nickname=='-') $nickname = $typename.'用户';
		$faceimg=$arr['faceimg'];
	}elseif(isset($arr['code'])){
		sysmsg('<h3>error:</h3>'.$arr['errcode'].'<h3>msg  :</h3>'.$arr['msg']);
	}else{
		sysmsg('获取登录数据失败');
	}

    /*
     * 从个人中心点"绑定"过来的：这一趟不是登录，是把这个社交身份挂到当前账号上。
     * 标记用完立刻清掉，避免它留在会话里把之后某次正常登录也变成绑定。
     */
    if($is_bind_flow){
        unset($_SESSION['oauth_bind']);
        $owner = identity_owner_uid($type, $openid);
        if($owner && $owner !== intval($uid)){
            sysmsg('这个'.$typename.'已经绑定在另一个账号上了，请先在那个账号里解绑。');
        }
        if($owner === intval($uid)){
            ob_clean();
            exit("<script language='javascript'>alert('该".$typename."已经绑定过了');window.location.href='./user.php?tab=account';</script>");
        }
        //一个账号同种方式只留一个，换绑要先解绑
        if(user_has_login_type($userrow, $type)){
            sysmsg('当前账号已经绑定过'.$typename.'了，要换一个请先解绑。');
        }
        if(!$DB->insert('user_bind', [
            'uid' => intval($uid),
            'type' => $type,
            'openid' => $openid,
            'addtime' => 'NOW()',
        ]))sysmsg('绑定失败 '.$DB->error());
        ob_clean();
        exit("<script language='javascript'>alert('".$typename."绑定成功');window.location.href='./user.php?tab=account';</script>");
    }

    //主身份和绑定表都要查：绑过来的 QQ/微信也得能直接登录
    $userrow = find_user_by_identity($type, $openid);
	if(!$userrow){
        if(!$DB->insert('user', [
            'type' => $type,
            'openid' => $openid,
            'nickname' => $nickname,
            'faceimg' => $faceimg,
            'enable' => 1,
            'regip' => $clientip,
            'loginip' => $clientip,
            'addtime' => 'NOW()',
            'lasttime' => 'NOW()',
        ]))sysmsg('用户注册失败 '.$DB->error());
        $uid = $DB->lastInsertId();
        unset($_SESSION['user_block']);
        $userrow = $DB->getRow("SELECT * FROM pre_user WHERE uid=:u LIMIT 1", [':u'=>intval($uid)]);
	}else{
        if($userrow['enable']==0){
            $_SESSION['user_block'] = true;
            user_blocked_msg($userrow);
        }
        unset($_SESSION['user_block']);
        $uid = $userrow['uid'];
        $DB->update('user', ['loginip' => $clientip, 'lasttime'=>'NOW()'], ['uid'=>$uid]);
        //账号现在没有头像（一直没有，或者传过自己的又恢复默认了）就用这次快捷登录带回来的补上；已经有的不动
        if(empty($userrow['faceimg']) && is_string($faceimg) && strlen($faceimg) <= 255 && preg_match('#^https?://#i', $faceimg)){
            $DB->exec("UPDATE pre_user SET faceimg=:face WHERE uid=:uid", [':face'=>$faceimg, ':uid'=>intval($uid)]);
            $userrow['faceimg'] = $faceimg;
        }
    }
    /*
     * 签发登录态要用 pre_user 里那一行本身：会话串只认主身份的 type/openid，
     * 而且账号可能已经设过密码。原来这里是拿本次登录用的 type/openid 加空密码现拼一个数组，
     * 现在从绑定的身份登进来、或者账号设过密码，那样拼出来的串和 common.php 校验时算的对不上。
     */
    user_login_session($uid, $userrow);
    ob_clean();
    exit("<script language='javascript'>window.location.href='./';</script>");
}

//下发会话令牌，登录/注册接口都要带上它（用独立的键，不和上传页的 csrf_token 互相覆盖）
$mail_token = md5(uniqid('', true).mt_rand());
$_SESSION['mail_token'] = $mail_token;
$captcha_question = is_captcha_open() ? make_captcha() : '';

$title = '用户登录 - ' . $conf['title'];
// 认证页面只输出登录内容；不改站点公告/广告配置或认证接口。
$GLOBALS['_theme_auth_page'] = true;
include SYSTEM_ROOT.'header.php';
?>
<?php
//快捷登录：配了接口并且至少开了一个平台
$has_oauth = !empty($conf['login_apiurl']) && (!empty($conf['login_qq']) || !empty($conf['login_wx']));
//邮箱登录入口：开着注册就一定显示；关掉注册后，只要站里已经有邮箱账号也要留着入口，
//否则老用户会登不进来。这个统计缓存 5 分钟，不用每次打开登录页都查一遍
//绑定表里的邮箱同样要算：快捷登录账号绑了邮箱之后，也得留着邮箱登录入口给他用
//（查询和 5 分钟会话缓存抽到了 functions.php 的 has_mail_user()，找回密码那边也要用同一份判断）
$has_mail_user = (!is_mail_reg_open() && !empty($conf['userlogin'])) ? has_mail_user() : false;
$show_mail = is_mail_reg_open() || $has_mail_user;
$show_reg = is_mail_reg_open();
//找回密码的入口：发信可用 + 站里有邮箱账号就给，关掉注册也不影响老用户找回（DEC-20260919-003）
$show_forget = $show_mail && is_mail_reset_open();
/*
 * 页面内容是布局 login（DEC-20261025-003）：系统默认在 includes/layouts/login.json，卡片在 includes/blocks/login/。
 * 登录 / 注册 / 找回密码的脚本（带会话令牌）是整页的，由这里登记。
 */
theme_defer('login.scripts', theme_tpl_render('blocks/login/scripts', ['mail_token_html'=>$mail_token], $site_theme), 10);
echo theme_render_layout('login', [
	'has_oauth' => $has_oauth,
	'show_mail' => $show_mail,
	'show_reg' => $show_reg,
	'show_forget' => $show_forget,
	'captcha_question' => $captcha_question,
], 'front', $site_theme);
include SYSTEM_ROOT.'footer.php';
echo theme_deferred_html();
?></body>
</html>
