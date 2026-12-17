<?php
// Isolated config, real Mustache templates and real admin POST handler; no DB or Google requests.
define('ROOT', dirname(__DIR__, 2).'/');
define('SYSTEM_ROOT', ROOT.'includes/');
define('IN_CRONLITE', true);
require SYSTEM_ROOT.'adsense.php';
require SYSTEM_ROOT.'mustache/autoload.php';
require SYSTEM_ROOT.'script_manager.php';
$checks = 0;
function verify_adsense($condition, $label){
	global $checks;
	if(!$condition)throw new RuntimeException($label);
	$checks++;
}
$valid = ['adsense_enabled'=>'1', 'adsense_client'=>'ca-pub-1234567890123456', 'adsense_a_enabled'=>'1', 'adsense_slot_a'=>'1234567890', 'adsense_anchor_mode'=>'bottom'];
verify_adsense(!pan_adsense_config([])['enabled'] && !pan_adsense_config([])['a_enabled'], 'Unconfigured site requests no ads');
verify_adsense(pan_adsense_config([])['client'] === 'ca-pub-6112564004010114' && pan_adsense_config([])['slot_a'] === '6094417742', 'Unsaved settings prefill the selected publisher and slot');
verify_adsense(pan_adsense_config($valid)['client'] === $valid['adsense_client'] && pan_adsense_config($valid)['slot_a'] === $valid['adsense_slot_a'], 'Saved account overrides defaults');
verify_adsense(pan_adsense_post_settings($valid)['errors'] === [], 'Valid input accepted');
foreach(['adsense_client'=>['', '<script>bad</script>', 'ca-pub-123', ['invalid']], 'adsense_slot_a'=>['', '123abc', ['invalid']], 'adsense_enabled'=>['yes', ['invalid']], 'adsense_anchor_mode'=>['side', ['invalid']]] as $key=>$values){
	foreach($values as $value){
		$bad = $valid; $bad[$key] = $value;
		verify_adsense((bool)pan_adsense_post_settings($bad)['errors'], 'Invalid '.$key.' rejected');
	}
}
$disabled = $valid; $disabled['adsense_enabled'] = '0';
verify_adsense(pan_adsense_config($disabled)['client'] === $valid['adsense_client'] && !pan_adsense_config($disabled)['enabled'], 'Disabled ads retain verification account');
$empty = ['adsense_enabled'=>'0', 'adsense_client'=>'', 'adsense_slot_a'=>''];
verify_adsense(pan_adsense_post_settings($empty)['errors'] === [], 'Blank disabled input accepted');
verify_adsense(pan_adsense_config($empty)['client'] === '' && pan_adsense_config($empty)['slot_a'] === '', 'Explicitly cleared settings stay empty');
$aOff = $valid; $aOff['adsense_a_enabled'] = '0'; $aOff['adsense_slot_a'] = '';
verify_adsense(pan_adsense_post_settings($aOff)['errors'] === [] && !pan_adsense_config($aOff)['a_enabled'], 'Automatic ads work without A slot');
$engine = new \Mustache\Engine(['entity_flags'=>ENT_QUOTES]);
foreach(['includes/templates/shell/head.mustache', 'themes/folio/templates/shell/head.mustache'] as $path){
	$template = file_get_contents(ROOT.$path);
	$on = $engine->render($template, ['adsense'=>pan_adsense_config($valid)]);
	verify_adsense(substr_count($on, 'pagead/js/adsbygoogle.js?client=') === 1, $path.' loader once');
	verify_adsense(strpos($on, 'data-overlays="bottom"') !== false && strpos($on, 'data-ad-slot="1234567890"') !== false, $path.' bottom and A config');
	verify_adsense(strpos($on, 'pagead/js/adsbygoogle.js?client=') < strpos($on, '</head>'), $path.' loader in head');
	$auth = $engine->render($template, ['adsense'=>pan_adsense_config($valid), 'is_auth_page'=>true]);
	verify_adsense(strpos($auth, 'adsbygoogle') === false && strpos($auth, 'google-adsense-account') === false && strpos($auth, 'pan-adsense-unit') === false, $path.' auth excluded');
	$off = $engine->render($template, ['adsense'=>pan_adsense_config($disabled)]);
	verify_adsense(strpos($off, 'google-adsense-account') !== false && strpos($off, 'adsbygoogle') === false, $path.' disabled meta only');
	$prefill = $engine->render($template, ['adsense'=>pan_adsense_config([])]);
	verify_adsense(strpos($prefill, 'ca-pub-6112564004010114') !== false && strpos($prefill, 'adsbygoogle') === false, $path.' default verification without ad requests');
	$blank = $engine->render($template, ['adsense'=>pan_adsense_config($empty)]);
	verify_adsense(strpos($blank, 'google-adsense-account') === false && strpos($blank, 'adsense.js') === false, $path.' empty output');
	$google = $valid; $google['adsense_anchor_mode'] = 'google'; $google['adsense_a_enabled'] = '0';
	$googleHtml = $engine->render($template, ['adsense'=>pan_adsense_config($google)]);
	verify_adsense(strpos($googleHtml, 'data-overlays') === false && strpos($googleHtml, 'pan-adsense-unit') === false, $path.' Google-managed position without A');
	$changed = $valid; $changed['adsense_client'] = 'ca-pub-9876543210987654'; $changed['adsense_slot_a'] = '9876543210';
	$changedHtml = $engine->render($template, ['adsense'=>pan_adsense_config($changed)]);
	verify_adsense(strpos($changedHtml, $valid['adsense_client']) === false && substr_count($changedHtml, $changed['adsense_client']) === 3 && strpos($changedHtml, 'data-ad-slot="9876543210"') !== false, $path.' IDs replace together');
}
verify_adsense(strpos(file_get_contents(ROOT.'includes/templates/shell/tail.mustache'), 'adsbygoogle') === false, 'No duplicate tail loader');
// Execute the real save handler with only the persistence boundary replaced.
$writes = [];
function checkRefererHost(){ return true; }
function saveSetting($key, $value){ global $writes; $writes[$key] = $value; }
function getAllSetting(){ global $writes; return $writes; }
$source = file_get_contents(ROOT.'admin/set_script.php');
$begin = strpos($source, '$saved = false;');
$end = strpos($source, '$title = ', $begin);
$handler = substr($source, $begin, $end - $begin);
function run_adsense_handler($post){
	global $writes; $writes = []; $conf = [];
	$_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = $post;
	global $handler; eval($handler);
	return ['writes'=>$writes, 'errors'=>$save_errors, 'saved'=>$saved, 'form'=>$adsense_post];
}
$post = $valid + ['do'=>'save', 'adsense_settings_present'=>'1'];
$result = run_adsense_handler($post);
verify_adsense($result['saved'] && $result['writes']['adsense_slot_a'] === $valid['adsense_slot_a'], 'Real handler persists A slot');
verify_adsense(count(array_intersect_key($result['writes'], $valid)) === 5, 'Real handler persists all five settings');
$post['adsense_client'] = 'bad';
$result = run_adsense_handler($post);
verify_adsense(!$result['saved'] && $result['writes'] === [] && $result['form']['settings']['adsense_client'] === 'bad', 'Invalid input saves nothing and remains editable');
$result = run_adsense_handler(['do'=>'save']);
verify_adsense($result['saved'] && !array_intersect_key($result['writes'], $valid), 'Old admin forms preserve new settings');
// Exercise the actual shell entry point, including its preview suppression.
require SYSTEM_ROOT.'theme_shell.php';
$preview = false;
function layout_preview_active(){ global $preview; return $preview; }
function asset_ver($path){ return 'test'; }
function theme_chain($id){ return [$id]; }
function theme_get($id){ return ['_source'=>'builtin', 'flags'=>[], 'body_class'=>'', 'styles'=>[], 'scripts'=>[]]; }
function theme_chain_classes($id, $prefix){ return $prefix.$id; }
function theme_vars($id){ return []; }
function site_icon_tags(){ return ''; }
function theme_recolor_tag($id){ return ''; }
function theme_gradient_style($id){ return ''; }
function theme_settings_css($id){ return ''; }
function theme_settings_bridge_css($id, $scope){ return ''; }
function theme_render_layout($page, $data, $scope, $id){ return theme_shell_marker(); }
function theme_tpl_render($name, $data, $id){
	global $engine;
	$path = $id === 'folio' && $name === 'shell/head' ? 'themes/folio/templates/shell/head.mustache' : 'includes/templates/'.$name.'.mustache';
	return $engine->render(file_get_contents(ROOT.$path), $data);
}
$conf = $valid; $title = 'AdSense regression';
// 只有教程页本身可以开启脚本，列表参数或任意查询参数均不能让操作页投放广告。
foreach(['folio', 'cloud'] as $theme){
	foreach(['index.php', 'user.php', 'file.php', 'upload.php', 'buy.php', 'help.php'] as $path){
		$_SERVER['SCRIPT_NAME'] = '/pan/'.$path;
		$_GET = ['topic'=>'guide', '_pan_editorial_page'=>'1'];
		$html = theme_shell_open($theme);
		verify_adsense(strpos($html, 'google-adsense-account') !== false && strpos($html, 'adsbygoogle') === false && strpos($html, 'pan-adsense-unit') === false, $theme.' '.$path.' verification only');
	}
	$GLOBALS['_pan_editorial_page'] = true;
	$html = theme_shell_open($theme);
	verify_adsense(strpos($html, 'data-ad-slot="1234567890"') !== false && substr_count($html, 'adsbygoogle.js') === 1, $theme.' guide uses saved settings');
	unset($GLOBALS['_pan_editorial_page']);
}
$GLOBALS['_pan_editorial_page'] = true;
$preview = true;
$html = theme_shell_open('folio');
verify_adsense(strpos($html, 'adsbygoogle') === false && strpos($html, 'pan-adsense-unit') === false, 'Real shell preview suppresses Google and manual requests');
$preview = false; $GLOBALS['_theme_auth_page'] = true;
$html = theme_shell_open('folio');
verify_adsense(strpos($html, 'google-adsense-account') === false && strpos($html, 'adsbygoogle') === false, 'Real shell auth suppresses verification and ads');
echo "PASS: $checks AdSense configuration/template/POST checks; no database or Google requests.\n";
