<?php
if(!defined('IN_CRONLITE'))exit();

// 只显示站长主动公开的渠道，不从登录、发信或内容检测的私人配置中取值。
function pan_public_contact($conf){
	return isset($conf['public_contact']) && is_string($conf['public_contact']) ? trim($conf['public_contact']) : '';
}

// 目录和公开站点地图使用同一组页面，不包含用户文件。
function pan_help_topics(){
	return [
		'guide' => ['icon'=>'fa-cloud-upload', 'label'=>'上传与管理', 'title'=>'上传文件，设置谁能看', 'description'=>'先选公开范围和访问密码，再上传、核对结果和管理文件。', 'editorial'=>true],
		'links' => ['icon'=>'fa-picture-o', 'label'=>'图片外链', 'title'=>'在文章和论坛中插入图片', 'description'=>'区分分享页、图片链接和下载链接，按编辑器选择 Markdown、HTML 或 UBB。', 'editorial'=>true],
		'sharing' => ['icon'=>'fa-folder-open-o', 'label'=>'文件夹分享', 'title'=>'分享文件夹，控制访问范围', 'description'=>'设置密码与有效期，验证接收人能看到的文件，必要时重置链接或停止分享。', 'editorial'=>true],
		'privacy' => ['icon'=>'fa-shield', 'label'=>'隐私政策', 'title'=>'隐私政策', 'description'=>'了解本站处理的数据、第三方服务和你可以选择的隐私设置。'],
		'terms' => ['icon'=>'fa-file-text-o', 'label'=>'关于与条款', 'title'=>'关于本站与使用条款', 'description'=>'本站提供文件存储、在线预览和外链分享服务。请在上传前确认内容来源和分享权限。'],
		'report' => ['icon'=>'fa-flag-o', 'noindex'=>true, 'label'=>'举报与联系', 'title'=>'违规举报与版权投诉', 'description'=>'请通过下方渠道联系站点管理员。打开本页不会自动提交举报。'],
	];
}

function pan_help_path($topic){
	return $topic === 'guide' ? 'help.php' : 'help.php?topic='.$topic;
}
