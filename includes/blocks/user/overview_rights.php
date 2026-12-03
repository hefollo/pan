<?php
/* 个人中心概览：权限与额度（会员等级、每日上传、单文件、分享 / 上传流量、有效期、在线编辑）+ 购买入口 */
if(!defined('IN_CRONLITE'))exit();
return [
	'name' => '权限与额度',
	'group' => '个人中心',
	'scope' => 'front',
	'pages' => ['user'],
	'schema' => [
		['key'=>'title', 'type'=>'text', 'label'=>'标题', 'default'=>'权限与额度'],
		['key'=>'show_traffic', 'type'=>'switch', 'label'=>'显示分享流量', 'default'=>1],
		['key'=>'show_upload', 'type'=>'switch', 'label'=>'显示上传流量', 'default'=>1],
		['key'=>'show_space', 'type'=>'switch', 'label'=>'显示存储空间', 'default'=>1],
		['key'=>'space_label', 'type'=>'text', 'label'=>'存储空间文字', 'default'=>'存储空间'],
		['key'=>'packs_label', 'type'=>'text', 'label'=>'空间包文字', 'default'=>'有效空间包'],
		['key'=>'pack_text', 'type'=>'text', 'label'=>'空间包明细', 'default'=>'+{size}，{expire} 到期', 'help'=>'{size} 容量，{expire} 到期时间'],
		['key'=>'show_expire', 'type'=>'switch', 'label'=>'显示有效期', 'default'=>1],
		['key'=>'show_edit', 'type'=>'switch', 'label'=>'显示在线编辑', 'default'=>1],
		['key'=>'show_buy', 'type'=>'switch', 'label'=>'显示购买按钮', 'default'=>1],
		['key'=>'member_label', 'type'=>'text', 'label'=>'会员卡标签', 'default'=>'会员等级'],
		['key'=>'limits_label', 'type'=>'text', 'label'=>'上传限制标题', 'default'=>'上传权限'],
		['key'=>'daily_label', 'type'=>'text', 'label'=>'每日上传标签', 'default'=>'每日上传'],
		['key'=>'file_label', 'type'=>'text', 'label'=>'单文件标签', 'default'=>'单文件大小'],
		['key'=>'expire_label', 'type'=>'text', 'label'=>'有效期标签', 'default'=>'有效期'],
		['key'=>'edit_label', 'type'=>'text', 'label'=>'在线编辑标签', 'default'=>'在线编辑'],
		['key'=>'traffic_label', 'type'=>'text', 'label'=>'分享流量标题', 'default'=>'分享流量'],
		['key'=>'upload_label', 'type'=>'text', 'label'=>'上传流量标题', 'default'=>'上传流量'],
		['key'=>'used_label', 'type'=>'text', 'label'=>'用量标签', 'default'=>'已使用'],
		['key'=>'quota_label', 'type'=>'text', 'label'=>'总额标签', 'default'=>'总额度'],
		['key'=>'pack_label', 'type'=>'text', 'label'=>'流量包标签', 'default'=>'加量包剩余'],
		['key'=>'bonus_label', 'type'=>'text', 'label'=>'上传加量包标签', 'default'=>'含加量包'],
		['key'=>'monthly_label', 'type'=>'text', 'label'=>'月度流量标签', 'default'=>'本月'],
		['key'=>'unlimited_label', 'type'=>'text', 'label'=>'不限额文字', 'default'=>'不限额度'],
		['key'=>'unavailable_label', 'type'=>'text', 'label'=>'读取异常文字', 'default'=>'暂时无法读取'],
	],
	'data' => function($cfg, &$ctx){
		global $DB, $userrow;
		$limit = get_effective_upload_count_limit();
		$expire = isset($userrow['expiretime']) ? $userrow['expiretime'] : '';
		$plan = layout_user_plan($DB);
		$bonus = (user_bonus_limit($userrow) > 0 && $limit > 0) ? user_bonus_limit($userrow) : 0;
		$data = [
			'level_name' => user_level($userrow)['name'],
			'limit_text_html' => limit_number_text($limit, '个/天'),
			'bonus' => $bonus,
			'bonus_expire_text' => empty($userrow['bonus_expire']) ? '永久' : $userrow['bonus_expire'].' 到期',
			'size_text_html' => size_mb_text(get_effective_upload_size_limit()),
			'traffic_text' => user_traffic_text($userrow),
			'upload_text' => upload_traffic_text(),
			'space_text' => space_text(),
			'space_meter' => space_meter_data(space_info()),
			'space_meter_css_html' => !empty($cfg['show_space']) ? space_meter_style() : '',
			'space_claim_notice' => isset($_SESSION['space_claim_notice']) ? $_SESSION['space_claim_notice'] : '',
			'space_packs' => space_pack_view($userrow['uid'], $cfg['pack_text']),
			'expire_text' => empty($expire) ? '永久有效' : $expire.(is_user_permission_active() ? ' 到期' : ' 已过期'),
			'edit_text' => current_online_edit_text(),
		];
		if(function_exists('is_buy_open') && is_buy_open()){
			$data['buy_text'] = ($plan && $plan['bought']) ? '续费 / 升级会员' : '购买会员';
		}
		// 展示卡使用真实计量结果，不从已格式化文案反推数值；原字段继续供其他主题使用。
		$usage = function($info, $track_unlimited = false){
			if(!$info)return ['available'=>false];
			$finite = !$info['unlimited'];
			$percent = $finite && $info['quota'] > 0 ? round($info['used'] / $info['quota'] * 100, 1) : 0;
			$exhausted = $finite && isset($info['left']) ? $info['left'] <= 0 : ($finite && $info['used'] >= $info['quota']);
			return ['available'=>true, 'finite'=>$finite, 'show_used'=>$finite || $track_unlimited, 'used'=>size_format($info['used']), 'quota'=>size_format($info['quota']),
				'percent'=>number_format($percent, 1, '.', ''), 'width'=>number_format(min(100, max(0, $percent)), 1, '.', ''),
				'state'=>$exhausted ? 'danger' : ($percent >= 90 ? 'warning' : 'normal'),
				'pack'=>!empty($info['pack']) ? size_format($info['pack']) : ''];
		};
		$data['traffic_usage'] = $usage(user_traffic_info($userrow));
		$data['upload_usage'] = $usage(upload_traffic_info());
		$data['storage_usage'] = $usage(space_info(), true);
		$data['member_expired'] = !is_user_permission_active();
		$data['level_display_name'] = $data['level_name'];
		// 仅纠正可严格往返验证的 UTF-8 被 Windows-1252 误解码；不改等级原值。
		if(function_exists('iconv')){
			$decoded = @iconv('UTF-8', 'Windows-1252', $data['level_name']);
			if($decoded !== false && $decoded !== '' && preg_match('//u', $decoded) && @iconv('Windows-1252', 'UTF-8', $decoded) === $data['level_name'])$data['level_display_name'] = $decoded;
		}
		return $data;
	},
];
