<?php
/**
 * 模板片段直接访问守卫。
 *
 * inc/ 下的文件只应由 index.php / list.php / detail.php 等入口 include。
 * 每个模板在开头 require 本文件；如果浏览器直接请求 inc/ 中的 PHP，
 * 真实入口 SCRIPT_FILENAME 会落在 inc/ 目录，此时统一返回 404。
 *
 * 伪静态 /detail/2 的 SCRIPT_FILENAME 是 detail.php，不会误伤。
 */

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])) {
    $entry = realpath($_SERVER['SCRIPT_FILENAME']);
    $inc_dir = realpath(__DIR__);
    if ($entry !== false && $inc_dir !== false
        && strpos($entry, $inc_dir . DIRECTORY_SEPARATOR) === 0) {
        http_response_code(404);
        exit;
    }
}
