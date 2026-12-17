<?php
$nosession = true;
require __DIR__.'/includes/common.php';
require_once SYSTEM_ROOT.'public_help.php';

// 本入口位于站点根目录。仅使用访客请求的公开地址，不能向外暴露内容检测专用的回源地址。
if(!filter_var($siteurl, FILTER_VALIDATE_URL) || parse_url($siteurl, PHP_URL_USER) !== null){
	http_response_code(400);
	exit;
}
header('Content-Type: application/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>'."\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
$locations = [$siteurl];
foreach(pan_help_topics() as $key=>$topic){
	if(empty($topic['noindex']))$locations[] = $siteurl.pan_help_path($key);
}
foreach($locations as $url){
	echo '  <url><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8')."</loc></url>\n";
}
echo "</urlset>\n";
