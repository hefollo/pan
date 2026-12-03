<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('ROOT', dirname(__DIR__, 2).'/');
define('SYSTEM_ROOT', ROOT.'includes/');
define('IN_CRONLITE', true);
$conf = ['version'=>0, 'title'=>'Admin preview regression'];
$DB = null;
require SYSTEM_ROOT.'mustache/autoload.php';
require SYSTEM_ROOT.'theme_engine.php';
$checks = 0;
theme_panel_begin('server', '服务器信息');
echo '<section class="panel"><label for="test-field">服务器信息</label><input id="test-field" name="setting" value="saved"></section>';
theme_panel_end();
foreach(theme_registry() as $id=>$theme){
    $ctx = ['page'=>'admin/index','scope'=>'admin','theme_id'=>$id,'theme_vars'=>theme_vars($id),'site_vars'=>theme_site_vars(),'data'=>[],'preview'=>true,'depth'=>0];
    $html = block_render_node(['id'=>'server','block'=>'admin.panel','config'=>['panel'=>'server']], $ctx);
    if(strpos($html, 'id="test-field"') === false || strpos($html, 'value="saved"') === false){
        throw new RuntimeException($id.': preview lost captured panel or its form');
    }
    $checks++;
}
// 展示文字仍可内联编辑；只排除用于查找后台面板的内部编号。
$def = block_get('common.hero');
$marked = layout_inline_edit_mark(['title'=>'Example title'], $def, 'hero');
if(strpos($marked['title'], "\u{2063}") === false)throw new RuntimeException('Display text lost inline editing');
echo ($checks + 1)." admin preview checks passed\n";
