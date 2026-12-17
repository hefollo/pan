<?php
require __DIR__.'/includes/common.php';
require_once SYSTEM_ROOT.'public_help.php';

// 模板由本站选定。查询参数不能指定模板路径或控制广告开关。
$topics = pan_help_topics();
$topic = $_GET['topic'] ?? 'guide';
if(!is_string($topic) || !isset($topics[$topic])){
	http_response_code(404);
	$topic = 'missing';
	$page = ['title'=>'没有找到这篇帮助', 'description'=>'链接可能有误，请从帮助目录选择一篇文章。'];
}else{
	$page = $topics[$topic];
}

$menu = [];
foreach($topics as $key=>$item){
	$menu[] = [
		'label'=>$item['label'], 'href'=>'./'.pan_help_path($key), 'current'=>$topic === $key,
		'icon'=>$item['icon'], 'start_guides'=>$key === 'guide', 'start_support'=>$key === 'privacy',
	];
}
// 顶部目录和 Folio 侧栏共用服务端栏目，不携带举报编号或原网址。
$GLOBALS['_pan_help_nav'] = ['items'=>$menu];

// 只展示合法的文件编号，不查询文件，也不把私密分享地址传给其他站点。
$report_file = $_GET['file'] ?? '';
if($topic !== 'report' || !is_string($report_file) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $report_file) || $report_file > 4294967295){
	$report_file = '';
}
header('Referrer-Policy: no-referrer');
if(!empty($page['noindex']) || $topic === 'missing')header('X-Robots-Tag: noindex');
$GLOBALS['_pan_editorial_page'] = !empty($page['editorial']);
$title = $page['title'].' - 帮助中心 - '.htmlspecialchars($conf['title'], ENT_QUOTES, 'UTF-8');
$conf['description'] = $page['description'];
$contact = pan_public_contact($conf);
$email = !preg_match('/[\r\n]/', $contact) && filter_var($contact, FILTER_VALIDATE_EMAIL);
include SYSTEM_ROOT.'header.php';
echo theme_tpl_render('help/style', ['css_ver'=>asset_ver('assets/css/pan-help.css')], $site_theme);
$help_html = theme_tpl_render('help/index', [
	'menu'=>$menu,
	'page'=>$page,
	'topic'=>[$topic=>true],
	'contact'=>$contact,
	'mailto'=>$email ? 'mailto:'.str_replace('%40', '@', rawurlencode($contact)) : '',
	'report_file'=>$report_file,
], $site_theme);
echo $topic === 'missing' ? $help_html : theme_front_region($help_html, $site_theme, layout_preview_active());
include SYSTEM_ROOT.'footer.php';
echo theme_deferred_html();
?></body>
</html>
