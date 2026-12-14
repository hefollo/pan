<?php
// php tools/regression/mail_code.php。跑真实登录入口，只替换数据库与发信通道。
namespace lib {
	class Mailer {
		public static $sent = 0;
		public static $sessionLocked = false;
		function isReady(){ return true; }
		function send($to, $subject, $html){
			self::$sent++;
			self::$sessionLocked = session_status() === PHP_SESSION_ACTIVE;
			return ['ok'=>true, 'sender'=>'local'];
		}
	}
}

namespace {
	if(PHP_SAPI !== 'cli')exit;
	chdir(dirname(__DIR__, 2));
	if(!isset($argv[1])){
		$failed = [];
		// login.php 以 exit 返回 JSON，每个场景用一个独立进程和会话。
		foreach(['reset', 'unknown', 'captcha', 'interval', 'account', 'locked', 'limits', 'update', 'insert', 'register'] as $case){
			$proc = proc_open([PHP_BINARY, __FILE__, $case], [], $pipes);
			if(!$proc || proc_close($proc) !== 0)$failed[] = $case;
		}
		if($failed){
			fwrite(STDERR, 'Failed: '.implode(', ', $failed).PHP_EOL);
			exit(1);
		}
		echo "Mail code regression passed\n";
		exit;
	}

	class MailCodeDB {
		public $bounded = false;
		public $inserted = false;
		function getRow($sql, $params = []){
			global $case;
			if(strpos($sql, 'pre_user') !== false)
				return in_array($case, ['unknown','register','account'], true) ? false : ['uid'=>7, 'password'=>'set'];
			if($case === 'limits')return false;
			return ['email_count'=>0, 'ip_count'=>0, 'hour_count'=>0, 'day_count'=>0];
		}
		function getColumn($sql, $params = []){
			if(strpos($sql, 'pre_user_bind') !== false)return false;
			if(strpos($sql, 'pre_user') !== false)return 7;
			return $GLOBALS['case'] === 'locked' ? false : null;
		}
		function exec($sql, $params = []){
			if(stripos($sql, 'SET SESSION') === 0){
				$this->bounded = preg_match('/\block_wait_timeout\s*=\s*[1-5]\b/i', $sql)
					&& preg_match('/innodb_lock_wait_timeout\s*=\s*[1-5]\b/i', $sql);
			}
			return !($GLOBALS['case'] === 'update' && strpos($sql, 'SET used=1') !== false);
		}
		function insert($table, $data){
			if($GLOBALS['case'] === 'insert')return false;
			$this->inserted = true;
			return 1;
		}
		function error(){
			return in_array($GLOBALS['case'], ['account','locked','limits','update','insert'], true) ? '[1205] test lock timeout' : null;
		}
	}

	define('IN_CRONLITE', true);
	require 'includes/functions.php';
	$case = $argv[1];
	$conf = ['userlogin'=>1, 'mail_reg_open'=>1];
	$DB = new MailCodeDB;
	$islogin2 = 0;
	$_SERVER['HTTP_HOST'] = 'localhost';
	$_SERVER['HTTP_REFERER'] = 'http://localhost/login.php';
	session_start(['use_cookies'=>0, 'save_path'=>sys_get_temp_dir()]);
	$sessionFile = session_save_path().'/sess_'.session_id();
	$token = bin2hex(random_bytes(16));
	$_SESSION = ['mail_token'=>$token, 'captcha_answer'=>12, 'captcha_time'=>time()];
	if($case === 'interval')$_SESSION['sendcode_time'] = time();
	$_GET['act'] = $case === 'register' ? 'sendcode' : 'sendresetcode';
	$_POST = ['token'=>$token, 'email'=>'qa@example.invalid', 'captcha'=>$case === 'captcha' ? '0' : '12'];
	ob_start();
	register_shutdown_function(function() use ($case, $DB, $token, $sessionFile){
		$res = json_decode(ob_get_clean(), true);
		if(session_status() === PHP_SESSION_ACTIVE)session_write_close();
		@unlink($sessionFile);
		$send = $case === 'reset' || $case === 'register';
		$success = $send || $case === 'unknown';
		$ok = isset($res['code']) && $res['code'] === ($success ? 0 : -1)
			&& \lib\Mailer::$sent === (int)$send && !\lib\Mailer::$sessionLocked && $DB->inserted === $send;
		if($case === 'locked')$ok = $ok && $DB->bounded;
		if($case === 'reset' || $case === 'unknown')$ok = $ok && strpos($res['msg'], '如果该邮箱已注册') === 0;
		if($case !== 'captcha' && $case !== 'interval'){
			$ok = $ok && $_SESSION['sendcode_num'] === 1 && !empty($res['question'])
				&& $res['token'] !== $token && $res['token'] === $_SESSION['mail_token'];
		}
		echo $case.($ok ? ' OK' : ' FAIL').PHP_EOL;
		if(!$ok)exit(1);
	});
	require 'login.php';
}
