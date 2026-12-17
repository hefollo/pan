<?php
// 真实请求门禁会直接 exit，提前终止必须使回归失败，不能把退出码 0 当作放行。
if(PHP_SAPI !== 'cli')exit;
$finished = false;
$label = '';
register_shutdown_function(function() use (&$finished, &$label){
    if(!$finished){
        fwrite(STDERR, "FAIL: ".$label." 请求被终止\n");
        exit(1);
    }
});
$nosecu = false;
$_SESSION = ['txprotectblock'=>false];
$_SERVER['HTTP_REFERER'] = '';
$_SERVER['HTTP_ACCEPT'] = 'text/html,application/xhtml+xml,*/*;q=0.8';
$desktop = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/139.0';
$cases = [
    '中文'=>[$desktop, 'zh-CN'],
    '英文'=>[$desktop, 'en-US,en;q=0.9'],
    '未指定语言'=>[$desktop, null],
    '多语言'=>[$desktop, 'de-DE,en;q=0.8'],
    'iPhone 内嵌语言'=>['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X; en-US) Mobile', 'zh-CN'],
    '移动端'=>['Mozilla/5.0 (Linux; Android 14) Mobile', 'en-GB'],
];
foreach($cases as $label => [$agent, $language]){
    $_SERVER['HTTP_USER_AGENT'] = $agent;
    if($language === null)unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
    else $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $language;
    require dirname(__DIR__, 2).'/includes/txprotect.php';
}
$finished = true;
echo 'PASS: '.count($cases)." 种语言与浏览器组合通过访问检查\n";
