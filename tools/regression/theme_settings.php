<?php
// 不连接真实数据库：走原设置读写与CSS生成链，锁定同请求保存后仍读到旧值的问题。
define('ROOT', dirname(__DIR__, 2).'/');
define('SYSTEM_ROOT', ROOT.'includes/');
define('IN_CRONLITE', true);
$conf = ['version'=>1037];
require SYSTEM_ROOT.'mustache/autoload.php';
require SYSTEM_ROOT.'theme_engine.php';
class ThemeSettingsMemoryDb {
    public $settings = '{}';
    public $fail = false;
    public function getRow($sql, $params) { return ['settings'=>$this->settings]; }
    public function exec($sql, $params) { if($this->fail)return false; $this->settings=$params[':s']; return 1; }
    public function error() { return 'test failure'; }
}
$DB = new ThemeSettingsMemoryDb();
$original = theme_settings('folio');
$input = $original;
$input['primary'] = '#123456';
$input['buy_all_label'] = '立即生效测试';
if(theme_settings_save('folio', $input)!==true)throw new RuntimeException('save failed');
$saved = theme_settings('folio');
if($saved['buy_all_label']!==$input['buy_all_label'])throw new RuntimeException('Saved theme text remains stale in same request');
if(strpos(theme_settings_css('folio'), '#123456')===false)throw new RuntimeException('Saved theme CSS remains stale in same request');
$DB->fail = true;
if(theme_settings_save('folio', ['primary'=>'#654321'])===true)throw new RuntimeException('Failed write reported success');
if(theme_settings('folio')!==$saved)throw new RuntimeException('Failed write corrupted cached values');
$DB->fail = false;
if(theme_settings_save('folio', [])!==true || theme_settings('folio')!==$original)throw new RuntimeException('Reset defaults not immediately applied');
echo "5 theme setting save/read/CSS/failure/reset checks passed\n";
