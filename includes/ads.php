<?php
$nosession = true;
include __DIR__.'/common.php';
include SYSTEM_ROOT.'script_manager.php';
mpimg_output_script(isset($_GET['notice_only']) ? 'notice' : 'ads', $conf);
?>
