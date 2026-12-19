<?php
/**
 * 退出登录
 */
require_once __DIR__ . '/inc/admin-core.php';

mt_log_event('login', 'logout');
$_SESSION = array();
@session_write_close();
@session_destroy();
header("Location: login.php");
exit;
