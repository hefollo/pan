<?php
/* AdSense settings shared by the admin form and public page shell. */
if(!defined('IN_CRONLITE'))exit();

function pan_adsense_value($values, $key, $default = ''){
	return isset($values[$key]) && is_scalar($values[$key]) ? trim((string)$values[$key]) : $default;
}

function pan_adsense_defaults(){
	return ['adsense_enabled'=>'0', 'adsense_client'=>'ca-pub-6112564004010114', 'adsense_a_enabled'=>'1', 'adsense_slot_a'=>'6094417742', 'adsense_anchor_mode'=>'bottom'];
}

function pan_adsense_config($conf){
	$defaults = pan_adsense_defaults();
	$client = pan_adsense_value($conf, 'adsense_client', $defaults['adsense_client']);
	$slot = pan_adsense_value($conf, 'adsense_slot_a', $defaults['adsense_slot_a']);
	if(!preg_match('/\Aca-pub-[0-9]{16}\z/', $client))$client = '';
	if(!preg_match('/\A[0-9]{1,20}\z/', $slot))$slot = '';
	$enabled = pan_adsense_value($conf, 'adsense_enabled', '0') === '1' && $client !== '';
	$anchor = pan_adsense_value($conf, 'adsense_anchor_mode', 'bottom');
	if(!in_array($anchor, ['bottom', 'google'], true))$anchor = 'bottom';
	return [
		'enabled' => $enabled,
		'client' => $client,
		'slot_a' => $slot,
		'a_enabled' => $enabled && pan_adsense_value($conf, 'adsense_a_enabled', '1') === '1' && $slot !== '',
		'anchor_mode' => $anchor,
		'bottom_only' => $anchor === 'bottom',
	];
}

function pan_adsense_post_settings($post){
	$defaults = ['adsense_enabled'=>'0', 'adsense_client'=>'', 'adsense_a_enabled'=>'1', 'adsense_slot_a'=>'', 'adsense_anchor_mode'=>'bottom'];
	$labels = ['adsense_enabled'=>'AdSense 总开关', 'adsense_client'=>'发布商 ID', 'adsense_a_enabled'=>'A 区开关', 'adsense_slot_a'=>'A 区广告位 ID', 'adsense_anchor_mode'=>'C 区锚定位置'];
	$settings = [];
	$errors = [];
	foreach($defaults as $key=>$default){
		if(isset($post[$key]) && !is_scalar($post[$key]))$errors[] = $labels[$key].'格式不正确。';
		$settings[$key] = pan_adsense_value($post, $key, $default);
	}
	foreach(['adsense_enabled', 'adsense_a_enabled'] as $key){
		if(!in_array($settings[$key], ['0', '1'], true)){
			$errors[] = $labels[$key].'请选择开启或关闭。';
			$settings[$key] = '0';
		}
	}
	if($settings['adsense_client'] !== '' && !preg_match('/\Aca-pub-[0-9]{16}\z/', $settings['adsense_client'])){
		$errors[] = '发布商 ID 应为 ca-pub- 加 16 位数字，请勿粘贴整段脚本。';
	}elseif($settings['adsense_enabled'] === '1' && $settings['adsense_client'] === ''){
		$errors[] = '开启 AdSense 前，请填写发布商 ID。';
	}
	if($settings['adsense_slot_a'] !== '' && !preg_match('/\A[0-9]{1,20}\z/', $settings['adsense_slot_a'])){
		$errors[] = 'A 区广告位 ID 应为 1 至 20 位数字，对应广告代码中的 data-ad-slot。';
	}elseif($settings['adsense_enabled'] === '1' && $settings['adsense_a_enabled'] === '1' && $settings['adsense_slot_a'] === ''){
		$errors[] = '开启 A 区横幅前，请填写 A 区广告位 ID。';
	}
	if(!in_array($settings['adsense_anchor_mode'], ['bottom', 'google'], true)){
		$errors[] = 'C 区锚定位置请选择仅底部或跟随 AdSense 设置。';
		$settings['adsense_anchor_mode'] = 'bottom';
	}
	return ['settings'=>$settings, 'errors'=>$errors];
}
