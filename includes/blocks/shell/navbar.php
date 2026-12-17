<?php
/*
 * 导航栏。布局型外观靠 CSS 把它变成左侧侧栏，所以侧栏底部的卡片（今日上传、我的权限、升级卡）
 * 都是它的子卡片，渲染在 navbar-collapse 的末尾。
 */
if(!defined('IN_CRONLITE'))exit();
return [
	'name' => '导航栏',
	'group' => '外壳',
	'scope' => 'front',
	'pages' => ['_shell'],
	'container' => true,
	/*
	 * 菜单项可以在「页面布局 → 前台公共外壳 → 导航栏」里配置（DEC-20261026-001）：内置项排序、隐藏、改名、换图标，
	 * 加自定义页面和链接。没配置过（空串）就是下面的默认顺序，输出和原来一模一样。
	 */
	'schema' => [
		['key'=>'menu', 'type'=>'menu', 'label'=>'菜单项', 'default'=>'', 'help'=>'菜单全站共用，换外观不变；拖动排序；内置项的开关（赞助名单、购买、违规公示）关掉时不显示'],
		['key'=>'show_mine', 'type'=>'switch', 'label'=>'右侧显示「我的文件」', 'default'=>1],
		['key'=>'mine_text', 'type'=>'text', 'label'=>'「我的文件」文字', 'default'=>'我的文件'],
		['key'=>'login_text', 'type'=>'text', 'label'=>'没登录时右侧的文字', 'default'=>'未登录'],
		['key'=>'sidebar_help_label', 'type'=>'text', 'label'=>'侧栏帮助目录名称（Folio）', 'default'=>'帮助目录'],
		['key'=>'sidebar_guides_label', 'type'=>'text', 'label'=>'侧栏教程分组标题（Folio）', 'default'=>'使用指南'],
		['key'=>'sidebar_support_label', 'type'=>'text', 'label'=>'侧栏服务分组标题（Folio）', 'default'=>'服务与支持'],
		['key'=>'mobile_nav_label', 'type'=>'text', 'label'=>'手机导航说明', 'default'=>'手机导航'],
		['key'=>'mobile_files_text', 'type'=>'text', 'label'=>'手机文件标签', 'default'=>'文件'],
		['key'=>'mobile_upload_text', 'type'=>'text', 'label'=>'手机上传标签', 'default'=>'上传'],
		['key'=>'mobile_mine_text', 'type'=>'text', 'label'=>'手机个人标签', 'default'=>'我的'],
		['key'=>'mobile_more_text', 'type'=>'text', 'label'=>'手机更多标签', 'default'=>'更多'],
		['key'=>'mobile_more_title', 'type'=>'text', 'label'=>'手机更多面板标题', 'default'=>'更多功能'],
		['key'=>'mobile_close_text', 'type'=>'text', 'label'=>'关闭手机面板文字', 'default'=>'关闭更多功能'],
		['key'=>'mobile_account_text', 'type'=>'text', 'label'=>'手机账号入口', 'default'=>'账号设置'],
		['key'=>'mobile_login_text', 'type'=>'text', 'label'=>'手机登录入口', 'default'=>'登录账号'],
	],
	'data' => function($cfg, &$ctx){
		global $conf, $islogin2, $userrow, $is_file;
		$layout = in_array($ctx['theme_id'], layout_theme_keys(), true);
		//当前是哪个自定义页面（page.php 设的；网站入口显示首页时也算），网站入口页
		$cur_page = isset($GLOBALS['custom_page_current']) ? (string)$GLOBALS['custom_page_current'] : '';
		$home = home_page_slug();
		//内置项：能不能显示、地址、当前页判断
		$avail = [];
		$files_cls = $cur_page !== '' ? null : checkIfActive('index,');
		if($home !== '' && $cur_page === '' && basename($_SERVER['SCRIPT_NAME']) === 'index.php')$files_cls = 'active';
		//设了网站入口以后 / 显示首页，文件列表要带个参数才进得去
		$avail['files'] = ['has_class'=>true, 'cls'=>$files_cls, 'href'=>$home !== '' ? './?list=1' : './', 'icon'=>'fa-list', 'label'=>'文件列表'];
		$avail['upload'] = ['has_class'=>true, 'cls'=>checkIfActive('upload'), 'href'=>'./upload.php', 'icon'=>'fa-upload', 'label'=>'上传文件'];
		$builtins = nav_menu_builtins();
		[$label, $icon, $href] = $builtins['help'];
		$avail['help'] = ['has_class'=>true, 'cls'=>checkIfActive('help'), 'href'=>$href, 'icon'=>$icon, 'label'=>$label];
		//赞助名单可以在「网站信息设置」里整个关掉；布局型外观用站内的赞助页，其它外观跳原来的独立赞助页
		if(!isset($conf['sponsor_open']) || $conf['sponsor_open'] == 1){
			$avail['sponsor'] = $layout
				? ['has_class'=>true, 'cls'=>checkIfActive('sponsor'), 'href'=>'./sponsor.php', 'icon'=>'fa-money', 'label'=>'赞助名单']
				: ['has_class'=>false, 'cls'=>'', 'href'=>'./includes/sponsor/', 'icon'=>'fa-money', 'label'=>'赞助名单'];
		}
		if(function_exists('is_buy_open') && is_buy_open()){
			$avail['buy'] = ['has_class'=>true, 'cls'=>checkIfActive('buy'), 'href'=>'./buy.php', 'icon'=>'fa-shopping-cart', 'label'=>'购买权限'];
		}
		if(!isset($conf['violation_open']) || $conf['violation_open'] == 1){
			$avail['violation'] = ['has_class'=>true, 'cls'=>checkIfActive('violation'), 'href'=>'./violation.php', 'icon'=>'fa-gavel', 'label'=>'违规公示'];
		}
		//菜单是网站级的（换外观不变，见 nav_menu_site()；预览时用草稿）；网站没配置过时才看主题默认布局里给的
		$menu_json = nav_menu_site(layout_preview_active());
		if($menu_json === '')$menu_json = $cfg['menu'];
		$menu = $menu_json !== '' ? json_decode($menu_json, true) : null;
		if(!is_array($menu)){
			$menu = [];
			foreach(array_keys($builtins) as $k)$menu[] = ['type'=>'builtin', 'key'=>$k];
		}
		$left = [];
		$mobile_main = []; $mobile_extra = [];
		foreach($menu as $it){
			if(!empty($it['hidden']))continue;
			if($it['type'] === 'builtin'){
				if(empty($avail[$it['key']]))continue;
				$row = $avail[$it['key']];
			}elseif($it['type'] === 'page'){
				//删掉的页面不显示
				$p = custom_page_get($it['slug']);
				if(!$p)continue;
				$row = ['has_class'=>true, 'cls'=>$cur_page === $p['slug'] ? 'active' : null, 'href'=>'./page.php?p='.$p['slug'], 'icon'=>'fa-file-text-o', 'label'=>$p['title']];
			}else{
				$row = ['has_class'=>false, 'cls'=>'', 'href'=>$it['href'], 'icon'=>'fa-link', 'label'=>$it['label']];
				if(!empty($it['blank']))$row['blank'] = true;
			}
			if(isset($it['label']))$row['label'] = $it['label'];
			if(isset($it['icon']))$row['icon'] = $it['icon'];
			$left[] = $row;
			// 手机主导航只选已配置且可见的核心入口，其余原链接留在更多面板。
			$key = $it['type'] === 'builtin' ? $it['key'] : '';
			if($key === 'files' || $key === 'upload'){
				$mobile_main[] = ['key'=>$key, 'is_files'=>$key === 'files', 'is_upload'=>$key === 'upload', 'href'=>$row['href'],
					'label'=>$cfg[$key === 'files' ? 'mobile_files_text' : 'mobile_upload_text'], 'full_label'=>$row['label'],
					'active'=>$row['cls'] === 'active' || ($key === 'files' && !empty($is_file)), 'blank'=>!empty($row['blank'])];
			}elseif($row['href'] !== ''){
				$mobile_extra[] = $row;
			}
		}
		if(!empty($is_file)){
			$left[] = ['has_class'=>true, 'cls'=>checkIfActive('file'), 'href'=>'', 'icon'=>'fa-file', 'label'=>'文件查看'];
		}
		$data = [
			'brand_html' => $conf['title'],
			'nav_left' => $left,
			'help_nav' => $GLOBALS['_pan_help_nav'] ?? null,
			'logged_in' => !empty($islogin2),
			'mine_user_cls' => checkIfActive('user'),
			'mine_guest_cls' => checkIfActive('mine'),
			'userlogin' => !empty($conf['userlogin']),
			'login_cls' => checkIfActive('login'),
		];
		if(!empty($cfg['show_mine'])){
			$mine_active = (!empty($islogin2) ? $data['mine_user_cls'] : $data['mine_guest_cls']) === 'active';
			if($mine_active)foreach($mobile_main as &$item)$item['active'] = false;
			unset($item);
			$mobile_main[] = ['key'=>'mine', 'is_mine'=>true, 'label'=>$cfg['mobile_mine_text'], 'full_label'=>$cfg['mobile_mine_text'],
				'href'=>!empty($islogin2) ? './user.php?tab=overview' : './?m=mine',
				'active'=>$mine_active];
		}
		$more_active = $data['userlogin'] && empty($islogin2) && $data['login_cls'] === 'active';
		foreach($mobile_extra as $item)if($item['cls'] === 'active')$more_active = true;
		$data['mobile_main'] = $mobile_main;
		$data['mobile_extra'] = $mobile_extra;
		$data['mobile_more_active'] = $more_active;
		$data['mobile_has_more'] = count($mobile_extra) > 0 || !empty($cfg['show_mine']) || $data['userlogin'];
		$data['mobile_columns'] = count($mobile_main) + ($data['mobile_has_more'] ? 1 : 0);
		$data['mobile_visible'] = $data['mobile_columns'] > 0;
		if(!empty($islogin2)){
			//有头像就盖在登录方式图标上；图标的盒子不动，所以各外观的导航排版都不受影响
			$face = user_avatar_url($userrow);
			$data['nav_icon'] = $userrow['type']=='qq' ? 'qq' : ($userrow['type']=='mail' ? 'envelope' : 'wechat');
			$data['nav_face'] = $face;
			$data['has_face'] = $face !== '';
			//昵称在旧代码里就是原样输出的
			$data['nickname_html'] = $userrow['nickname'];
		}
		return $data;
	},
];
