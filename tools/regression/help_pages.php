<?php
// 以真实入口和 Mustache 模板验证帮助中心，替换依赖数据库的站点外壳。
if(PHP_SAPI !== 'cli')exit;
define('ROOT', dirname(__DIR__, 2).'/');
define('SYSTEM_ROOT', ROOT.'includes/');
define('IN_CRONLITE', true);
chdir(ROOT);
require SYSTEM_ROOT.'functions.php';
require SYSTEM_ROOT.'mustache/autoload.php';
require SYSTEM_ROOT.'theme_engine.php';

function theme_shell_open($id){
	return !empty($GLOBALS['_pan_editorial_page']) ? '<!--editorial-->' : '';
}
function theme_shell_close($id){ return ''; }

function help_page_test($query, $status = 200, $tutorial = false, $theme = 'folio', $channel = '站长 <b>服务台</b>'){
	global $conf;
	$conf = ['site_theme'=>$theme, 'title'=>'本地网盘', 'public_contact'=>$channel];
	unset($GLOBALS['_pan_editorial_page'], $GLOBALS['_folio_dynamic_page'], $GLOBALS['_pan_help_nav']);
	$_GET = $query;
	http_response_code(200);
	ob_start();
	include ROOT.'help.php';
	$html = ob_get_clean();
	help_check(http_response_code() === $status, '页面状态');
	help_check(substr_count($html, '<!--editorial-->') === (int)$tutorial, '前台广告范围');
	help_check(substr_count($html, 'data-pan-guide-ad') === (int)$tutorial, '文章末尾广告位');
	$dynamic = $theme === 'folio' && $status === 200;
	foreach(['<!--folio-page:start-->','<!--folio-page:end-->','data-folio-page-scripts'] as $marker){
		help_check(substr_count($html, $marker) === (int)$dynamic, 'Folio 帮助页正文与脚本边界 '.$marker);
	}
	help_check(substr_count($html, 'data-pan-help-style') === 1, '可提前加载帮助样式');
	help_check(substr_count($html, '<h1') === 1, '一级标题');
	return $html;
}

function help_check($condition, $label){
	global $checks;
	if(!$condition)throw new RuntimeException($label.' '.json_encode($_GET));
	$checks++;
}

$checks = 0;
help_check(theme_front_region('body', 'folio', true) === 'body' && empty($GLOBALS['_folio_dynamic_page']), '布局预览不启用局部导航');
help_check(theme_front_region('body', 'console', false) === 'body' && empty($GLOBALS['_folio_dynamic_page']), '其他主题保持原导航');
foreach(['folio', 'console'] as $theme){
	foreach(['guide', 'links', 'sharing', 'privacy', 'terms', 'report'] as $topic){
		$html = help_page_test(['topic'=>$topic], 200, in_array($topic, ['guide', 'links', 'sharing'], true), $theme);
		help_check(substr_count($html, 'aria-current="page"') === 1, '当前栏目');
		if($theme === 'folio'){
			$navbar = require SYSTEM_ROOT.'blocks/shell/navbar.php';
			$cfg = block_config($navbar, ['sidebar_guides_label'=>'帮助 <指南>']);
			$nav = theme_tpl_render('blocks/shell/navbar', ['help_nav'=>$GLOBALS['_pan_help_nav'], 'cfg'=>$cfg], $theme);
			help_check(strpos($nav, '帮助 &lt;指南&gt;') !== false && strpos($nav, '服务与支持') !== false, '分组标签可配置并转义');
			help_check(substr_count($nav, 'data-folio-help-link') === 6, '桌面侧栏六个入口');
			help_check(substr_count($nav, 'aria-current="page"') === 1, '栏目唯一高亮');
			help_check(strpos($nav,'href="./'.pan_help_path($topic).'" aria-current="page"') !== false, '左栏与当前主题一致');
		}
		help_check(strpos($html, '<b>服务台</b>') === false, '联系信息必须转义');
	}
}
$home = help_page_test([], 200, true);
help_check(strpos($home, './upload.php') !== false && strpos($home, './?m=mine') !== false, '上传和管理入口');
$privacy = help_page_test(['topic'=>'privacy']);
help_check(strpos($privacy, 'Cookie') !== false && strpos($privacy, 'https://myadcenter.google.com/') !== false, 'Cookie 披露和个性化设置');
help_check(strpos($privacy, 'https://adssettings.google.com/partnerads') !== false, '合作伙伴网站广告设置');
$id = '1234567890';
$report = help_page_test(['topic'=>'report','file'=>$id]);
help_check(strpos($report, $id) !== false && strpos($report, '服务台') !== false, '文件编号和公开联系渠道');
$report = help_page_test(['topic'=>'report'], 200, false, 'folio', 'service+rights@example.org');
help_check(strpos($report, 'href="mailto:service%2Brights@example.org"') !== false, '打开邮件应用');
$report = help_page_test(['topic'=>'report'], 200, false, 'folio', "help@example.org\r\nBcc: test@example.org");
help_check(strpos($report, 'mailto:') === false, '多行联系信息不生成邮件地址');
$report = help_page_test(['topic'=>'report'], 200, false, 'folio', '');
help_check(strpos($report, '公告') !== false && strpos($report, 'mailto:') === false, '未配置的联系渠道按公告提示');
foreach(['<img src=x>', $id.'x', [$id], '0', '0042', '-1', '1e2', '4294967296'] as $bad){
	$report = help_page_test(['topic'=>'report','file'=>$bad,'hash'=>$id]);
	help_check(strpos($report, 'data-pan-report-file') === false && strpos($report, $id) === false, '拒绝非规范编号和分享凭证');
}
foreach(['', '../shell/head', ['links']] as $bad)help_page_test(['topic'=>$bad], 404);
echo "PASS: $checks help checks, no database or network.\n";
