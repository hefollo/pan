<?php
/* 列表预览元数据回归；无需数据库，不读取或修改实际文件。 */
if(PHP_SAPI !== 'cli')exit;
require dirname(__DIR__, 2).'/includes/functions.php';
$conf = ['type_image'=>'jpg|png', 'type_video'=>'mp4', 'type_audio'=>'mp3'];
$base = ['pwd'=>'', 'block'=>0, 'type'=>'jpg', 'size'=>100, 'token'=>str_repeat('a', 32)];
$checks = 0;
function preview_check($ok, $label){
	global $checks;
	if(!$ok)throw new RuntimeException($label);
	$checks++;
}
foreach(['jpg'=>'image', 'png'=>'image', 'mp4'=>'video', 'mp3'=>'audio', 'txt'=>'text', 'html'=>'text'] as $type=>$kind){
	$result = file_list_preview_data(array_replace($base, ['type'=>$type]));
	preview_check($result['preview_kind'] === $kind, $type.' preview kind');
	preview_check(strpos($result['preview_url'], 'preview=1') !== false, $type.' no download counter');
}
foreach([['pwd'=>'secret'], ['block'=>1], ['block'=>2], ['type'=>'zip'], ['type'=>'pdf'], ['type'=>'txt', 'size'=>256 * 1024 + 1]] as $changes){
	preview_check(file_list_preview_data(array_replace($base, $changes)) === ['preview_url'=>'', 'preview_kind'=>''], 'Restricted or unsupported file has no preview URL');
}
preview_check(file_list_preview_data(array_replace($base, ['type'=>'txt', 'size'=>256 * 1024]))['preview_kind'] === 'text', 'Text size boundary');
$conf['type_image'] = '';
preview_check(file_list_preview_data($base)['preview_url'] === '', 'Disabled image type follows site configuration');
echo $checks." file list preview checks passed\n";
