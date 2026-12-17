<?php
// 验证站点设置和两套公共模板，不连接数据库或外部服务。
if(PHP_SAPI !== 'cli')exit;
define('ROOT', dirname(__DIR__, 2).'/');
define('SYSTEM_ROOT', ROOT.'includes/');
define('IN_CRONLITE', true);
define('VERSION', 'test');
require SYSTEM_ROOT.'functions.php';
require SYSTEM_ROOT.'mustache/autoload.php';
require SYSTEM_ROOT.'theme_engine.php';
require SYSTEM_ROOT.'theme_shell.php';
function public_block_cfg($name){
    $def = require SYSTEM_ROOT.'blocks/'.$name.'.php';
    return block_config($def, []);
}
// 隔离分享页的路由和操作区，保留真实卡片的数据回调。
function share_url($args){return './share.php?token=fixture';}
function share_actions($file){}
function share_name($name){return htmlspecialchars($name, ENT_QUOTES, 'UTF-8');}
function check_public_link($ok, $label){
    if(!$ok)throw new RuntimeException($label);
}
foreach(['file.php','includes/script_manager.php','help.php','sitemap.php'] as $entry){
    check_public_link(file_get_contents(ROOT.$entry, false, null, 0, 5) === '<?php', $entry.' 不得在响应头前输出内容');
}
check_public_link(is_admin_setting_key('public_contact'), '公开联系方式应可通过网站设置保存');
require SYSTEM_ROOT.'public_help.php';
check_public_link(pan_public_contact(['mail_name'=>'private@example.org','green_notify_email'=>'private@example.org']) === '', '不自动公开内部邮箱');
check_public_link(pan_public_contact(['public_contact'=>' support@example.org ']) === 'support@example.org', '公开联系信息');
check_public_link(pan_public_contact(['public_contact'=>['wrong']]) === '', '忽略非字符串配置');
$engine = new \Mustache\Engine(['entity_flags'=>ENT_QUOTES]);
$footerTpl = file_get_contents(SYSTEM_ROOT.'templates/blocks/shell/footer.mustache');
$footerCfg = public_block_cfg('shell/footer');
$footer = $engine->render($footerTpl, ['cfg'=>$footerCfg]);
$footerCfg['privacy_text'] = '隐私 <test>';
$footerCfg['terms_text'] = '';
$custom = $engine->render($footerTpl, ['cfg'=>$footerCfg]);
check_public_link(strpos($custom, '隐私 &lt;test&gt;') !== false && strpos($custom, 'topic=terms') === false, '页脚文字可改、可隐藏并转义');
foreach(['./help.php"', './help.php?topic=privacy"', './help.php?topic=terms"', './help.php?topic=report"'] as $url){
    check_public_link(strpos($footer, 'href="'.$url) !== false, '页脚缺少 '.$url);
}
$share = require SYSTEM_ROOT.'blocks/share/file.php';
$ctx = ['data'=>['view'=>'password']];
$shareCfg = block_config($share, []);
check_public_link($share['data']($shareCfg, $ctx) === null, '未解锁分享不得暴露文件');
$ctx['data'] = ['view'=>'file', 'file_id'=>73, 'file'=>['type'=>'jpg', 'folder_id'=>0, 'name'=>'pic', 'size'=>10, 'addtime'=>'test']];
$shareData = $share['data']($shareCfg, $ctx);
foreach(['includes', 'themes/folio'] as $dir){
    $blocks = ROOT.$dir.'/templates/blocks/';
    $title = $engine->render(file_get_contents($blocks.'index/title.mustache'), ['search'=>true, 'cfg'=>public_block_cfg('index/title')]);
    check_public_link(strpos($title,'./help.php') !== false && strpos($title,'name="kw"') !== false, '文件列表的教程和搜索入口');
    foreach(['file/tabs'=>['id'=>73, 'hash_html'=>'not-a-report-id'], 'share/file'=>$shareData] as $name=>$data){
        $tpl = file_get_contents($blocks.$name.'.mustache');
        $data['cfg'] = public_block_cfg($name);
        $html = $engine->render($tpl, $data);
        check_public_link(strpos($html,'href="./help.php?topic=report&amp;file=73" referrerpolicy="no-referrer"') !== false, $name.' 只传数字编号，不转发文件网址');
        $data['cfg']['report_text'] = '';
        check_public_link(strpos($engine->render($tpl, $data),'topic=report') === false, $name.' 可隐藏举报按钮');
    }
}
foreach(['shell/ads','common/ads_banner'] as $block){
    $ad = require SYSTEM_ROOT.'blocks/'.$block.'.php';
    foreach(['upload.php','edit.php','user.php','buy.php','login.php','help.php'] as $script){
        $_SERVER['SCRIPT_NAME'] = '/pan/'.$script;
        http_response_code($script === 'help.php' ? 404 : 200);
        $result = $ad['data']([], $ctx);
        check_public_link($result === null || !empty($result['notice_only']), $block.' 应排除操作和错误页 '.$script);
    }
}
http_response_code(200);
$_SERVER['SCRIPT_NAME'] = '/pan/index.php';
check_public_link(theme_banner_allowed(), '保留首页站内广告位');
require_once SYSTEM_ROOT.'script_manager.php';
$noticeCfg = ['ads_enable'=>1, 'ads_notice_text'=>'public-notice-test', 'ads_json'=>json_encode([['enabled'=>1,'text'=>'banner-test','href'=>'https://example.org/']])];
foreach(['ads','notice'] as $type){
    ob_start();
    mpimg_output_script($type, $noticeCfg);
    $output = ob_get_clean();
    check_public_link(strpos($output,'public-notice-test') !== false, '不丢失站内公告');
    check_public_link((strpos($output,'banner-test') !== false) === ($type === 'ads'), '站内图文广告独立于公告');
}
$menu = nav_menu_clean([['type'=>'builtin', 'key'=>'help']]);
check_public_link(strpos($menu, '"key":"help"') !== false, '布局编辑器能保存帮助中心菜单');
$conf = ['apiurl'=>'https://internal.example.test/'];
$siteurl = 'https://files.example.org/pan/';
$_GET = ['topic'=>'report', 'file'=>'7'];
ob_start();
require ROOT.'sitemap.php';
$map = ob_get_clean();
$xml = simplexml_load_string($map);
$locations = array_map('strval', $xml->xpath('//*[local-name()="loc"]'));
$expected = array_map(function($page) use ($siteurl){ return $siteurl.$page; },
    ['', 'help.php', 'help.php?topic=links', 'help.php?topic=sharing', 'help.php?topic=privacy', 'help.php?topic=terms']);
check_public_link($locations === $expected, '地图只列出本站公开网页，支持子目录，不带用户参数或内部检测地址');
echo "PASS: public contact, navigation, file reports and sitemap\n";
